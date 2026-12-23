<?php

declare(strict_types=1);

final class OperationalReports
{
    public static function procurement(PDO $pdo, array $visibility, string $start, string $end, string $runAt): array
    {
        [$scope, $args] = $visibility;
        $statement = $pdo->prepare("SELECT r.receipt_number, r.received_date, r.order_revision_no, o.id, o.order_number
            FROM goods_receipts r JOIN purchase_orders o ON o.id = r.order_id
            WHERE ($scope) AND r.received_date >= ? AND r.received_date < ?
            ORDER BY r.received_date, r.id");
        $statement->execute([...$args, substr($start, 0, 10), substr($end, 0, 10)]);
        $receipts = [];
        foreach ($statement as $record) {
            $receipts[] = ['purchase-order-view.php?id='.$record['id'], [
                $record['receipt_number'], $record['received_date'], $record['order_number'], $record['order_revision_no'],
            ]];
        }

        $open = "o.status IN ('Issued', 'Partially Delivered')";
        $statement = $pdo->prepare("SELECT o.id, o.order_number, o.revision_no, o.snapshot_json
            FROM purchase_orders o WHERE ($scope) AND $open ORDER BY o.order_number");
        $statement->execute($args);
        $orders = $statement->fetchAll();
        $statement = $pdo->prepare("SELECT r.order_id, l.line_no, SUM(l.quantity) AS received
            FROM purchase_orders o JOIN goods_receipts r ON r.order_id = o.id
            JOIN goods_receipt_lines l ON l.receipt_id = r.id
            WHERE ($scope) AND $open GROUP BY r.order_id, l.line_no");
        $statement->execute($args);
        $delivered = [];
        foreach ($statement as $record) {
            $delivered[$record['order_id']][$record['line_no']] = (string)$record['received'];
        }

        $backlog = [];
        $issues = [];
        foreach ($orders as $order) {
            $url = 'purchase-order-view.php?id='.$order['id'];
            $snapshot = json_decode($order['snapshot_json'], true);
            $items = $snapshot['quotation']['items'] ?? null;
            if (!is_array($items) || !array_is_list($items) || !$items) {
                $issues[] = [$url, [$order['order_number'], 'Missing issued lines']];
                continue;
            }
            $received = $delivered[$order['id']] ?? [];
            if (array_diff_key($received, array_fill(1, count($items), true))) {
                $issues[] = [$url, [$order['order_number'], 'Receipt references a missing order line']];
                continue;
            }
            foreach ($items as $index => $item) {
                $line = $index + 1;
                $quantity = $item['qty'] ?? null;
                $actual = $received[$line] ?? '0.000';
                if (!is_numeric($quantity) || !preg_match('/\A\d+(?:\.\d+)?\z/', (string)$quantity)) {
                    $issues[] = [$url, [$order['order_number'], 'Missing or invalid quantity on line '.$line]];
                    continue;
                }
                $ordered = Decimal::normalize((string)$quantity, 3);
                if (Decimal::compare($actual, '0', 3) < 0 || Decimal::compare($actual, $ordered, 3) > 0) {
                    $issues[] = [$url, [$order['order_number'], 'Receipt quantities need review on line '.$line]];
                    continue;
                }
                $remaining = Decimal::subtract($ordered, $actual, 3);
                if (Decimal::compare($remaining, '0', 3) > 0) {
                    $backlog[] = [$url, [$order['order_number'], $order['revision_no'], $line,
                        (string)($item['description'] ?? ''), (string)($item['unit'] ?? ''),
                        $ordered, $actual, $remaining, $runAt]];
                }
            }
        }

        $sections = [
            'receipts' => ['Goods receipts', count($receipts).' receipts by received date (Dubai).',
                ['Receipt', 'Received date (Dubai)', 'Purchase order', 'Receipt PO revision'], $receipts],
            'backlog' => ['Undelivered purchase order lines', 'Current as of '.$runAt.' (Dubai).',
                ['Purchase order', 'Revision', 'Line', 'Item', 'Unit', 'Ordered', 'Received', 'Undelivered', 'As of (Dubai)'], $backlog],
        ];
        if ($issues) {
            $sections['exceptions'] = ['Delivery exceptions', 'Affected orders or lines are excluded from the delivery backlog.',
                ['Purchase order', 'Issue'], $issues];
        }
        return $sections;
    }

    public static function service(PDO $pdo, array $visibility, string $start, string $end, string $runAt): array
    {
        [$scope, $args] = $visibility;
        $open = "t.status IN ('New', 'Assigned', 'In progress')";
        $statement = $pdo->prepare("SELECT t.id, t.created_at, t.first_response_at, t.response_due_at,
            t.resolved_at, t.resolution_due_at, s.paused_at, ($open) AS is_open
            FROM service_tickets t LEFT JOIN service_sla_tickets s ON s.ticket_id = t.id
            WHERE ($scope) AND ((t.created_at >= ? AND t.created_at < ?)
                OR (t.first_response_at >= ? AND t.first_response_at < ?)
                OR (t.resolved_at >= ? AND t.resolved_at < ?) OR ($open)) ORDER BY t.id");
        $statement->execute([...$args, $start, $end, $start, $end, $start, $end]);
        $targets = [
            'acknowledgements' => ['Acknowledgements', 'first_response_at', 'response_due_at'],
            'resolutions' => ['Resolutions', 'resolved_at', 'resolution_due_at'],
        ];
        $intake = $openWork = $completed = $visits = $issues = [];
        $met = $eligible = array_fill_keys(array_keys($targets), 0);
        foreach ($statement as $ticket) {
            $id = $ticket['id'];
            $url = 'service-tickets.php?id='.$id;
            if ($ticket['created_at'] >= $start && $ticket['created_at'] < $end) {
                $intake[] = [$url, [$id, $ticket['created_at']]];
            }
            foreach ($targets as $key => [$label, $actualColumn, $dueColumn]) {
                $actual = $ticket[$actualColumn];
                $due = $ticket[$dueColumn];
                $paused = $key === 'resolutions' && $ticket['paused_at'];
                if ($ticket['is_open'] && !$actual && ($paused || !$due)) {
                    $openWork[] = [$url, [$id, $label, $paused ? 'Paused' : 'No target', $due ?? '', $runAt]];
                }
                if ($actual === null || $actual < $start || $actual >= $end) {
                    continue;
                }
                $result = ServiceTickets::targetState($due, $actual, $runAt);
                $completed[$key][] = [$url, [$id, $actual, $due ?? '', $result]];
                $eligible[$key] += (int)($due !== null);
                $met[$key] += (int)($result === 'Met');
            }
        }

        $statement = $pdo->prepare("SELECT v.id, v.ticket_id, v.started_at, v.ended_at,
                (v.pdf_blob IS NOT NULL AND v.pdf_sha256 <> '') AS issued,
                TIMESTAMPDIFF(SECOND, v.started_at, v.ended_at) AS seconds
            FROM service_visits v JOIN service_tickets t ON t.id = v.ticket_id
            WHERE ($scope) AND v.started_at >= ? AND v.started_at < ? ORDER BY v.started_at, v.id");
        $statement->execute([...$args, $start, $end]);
        $seconds = 0;
        foreach ($statement as $visit) {
            $url = 'service-visits.php?ticket_id='.$visit['ticket_id'];
            if (!$visit['issued'] || (int)$visit['seconds'] <= 0) {
                $issues[] = [$url, [$visit['id'], $visit['ticket_id'], $visit['started_at'],
                    $visit['issued'] ? 'Invalid elapsed time' : 'Report is missing']];
                continue;
            }
            $seconds += (int)$visit['seconds'];
            $visits[] = [$url, [$visit['id'], $visit['ticket_id'], $visit['started_at'], $visit['ended_at'], $visit['seconds']]];
        }

        $sections = ['intake' => ['Ticket intake', count($intake).' tickets by creation time (Dubai).',
            ['Ticket', 'Created at (Dubai)'], $intake]];
        foreach ($targets as $key => [$label]) {
            $rate = $eligible[$key] === 0 ? 'Rate unavailable' : Decimal::divide($met[$key]*100, $eligible[$key], 2).'% met';
            $sections[$key] = [$label, $rate.' ('.$met[$key].' of '.$eligible[$key].' completed targets).',
                ['Ticket', 'Completed at (Dubai)', 'Target (Dubai)', 'Result'], $completed[$key] ?? []];
        }
        $sections['open-work'] = ['Paused or unconfigured open targets', 'Current as of '.$runAt.' (Dubai).',
            ['Ticket', 'Measure', 'State', 'Target (Dubai)', 'As of (Dubai)'], $openWork];
        $sections['visits'] = ['Issued visit reports', count($visits).' visits · '.Decimal::divide($seconds, 60, 2).' elapsed minutes.',
            ['Visit', 'Ticket', 'Started at (Dubai)', 'Ended at (Dubai)', 'Elapsed seconds'], $visits];
        if ($issues) {
            $sections['exceptions'] = ['Visit exceptions', 'These visits are excluded from the issued visit count and elapsed time.',
                ['Visit', 'Ticket', 'Started at (Dubai)', 'Issue'], $issues];
        }
        return $sections;
    }
}
