<?php

declare(strict_types=1);

require __DIR__.'/lib.php';

auth_require();
$permissions = ['orders' => 'sales.orders.view', 'pipeline' => 'sales.opportunities.view'];
$report = $_GET['report'] ?? (auth_can($permissions['orders']) ? 'orders' : 'pipeline');
if (!is_string($report) || !isset($permissions[$report])) {
    http_response_code(400);
    exit('Choose a valid sales report.');
}
auth_require_permission($permissions[$report]);

$pdo = connection();
[$scope, $scopeParams] = auth_scope($permissions[$report], 'o.created_by', 'o.assigned_to', 'o.team_id');
$today = new DateTimeImmutable('today', new DateTimeZone('Asia/Dubai'));
$runAt = (new DateTimeImmutable('now', $today->getTimezone()))->format('Y-m-d H:i:s');
$summary = [];
$query = ['report' => $report];

if ($report === 'orders') {
    $period = [];
    foreach (['from' => $today->format('Y-m-01'), 'to' => $today->format('Y-m-d')] as $field => $default) {
        $value = $_GET[$field] ?? $default;
        $date = is_string($value) && preg_match('/\A[1-9]\d{3}-\d{2}-\d{2}\z/', $value)
            ? DateTimeImmutable::createFromFormat('!Y-m-d', $value, $today->getTimezone())
            : false;
        if (!$date || $date->format('Y-m-d') !== $value || $value > '9999-12-30') {
            http_response_code(400);
            exit('Enter valid start and end dates.');
        }
        $period[$field] = $date;
        $query[$field] = $value;
    }
    if ($period['from'] > $period['to']) {
        http_response_code(400);
        exit('The start date must be on or before the end date.');
    }
    $start = $period['from']->format('Y-m-d H:i:s');
    $end = $period['to']->modify('+1 day')->format('Y-m-d H:i:s');
    $statement = $pdo->prepare("SELECT o.id, o.order_number, o.currency, o.total,
            o.confirmed_at AS event_at, 'Confirmed' AS event_type
        FROM sales_orders o WHERE ($scope) AND o.confirmed_at >= ? AND o.confirmed_at < ?
        UNION ALL
        SELECT o.id, o.order_number, o.currency, o.total,
            o.cancelled_at AS event_at, 'Cancelled' AS event_type
        FROM sales_orders o WHERE ($scope) AND o.confirmed_at IS NOT NULL
            AND o.cancelled_at >= ? AND o.cancelled_at < ?
        ORDER BY event_at, id, event_type DESC");
    $filters = array_merge($scopeParams, [$start, $end]);
    $statement->execute(array_merge($filters, $filters));
    $rows = $statement->fetchAll();
    foreach ($rows as $row) {
        $currency = $row['currency'];
        $event = $row['event_type'];
        $total = $summary[$currency][$event] ?? ['count' => 0, 'amount' => '0.00'];
        $summary[$currency][$event] = [
            'count' => $total['count'] + 1,
            'amount' => Decimal::add($total['amount'], (string)$row['total'], 2),
        ];
    }
    ksort($summary);
    $columns = ['order_number' => 'Order', 'event_type' => 'Event', 'event_at' => 'Event time (Dubai)',
        'currency' => 'Currency', 'total' => 'Gross value'];
    $sourcePath = 'sales-order-view.php';
    $filename = 'sales-orders-'.$query['from'].'-to-'.$query['to'].'.csv';
} else {
    $statement = $pdo->prepare("SELECT o.id, o.title, s.id AS stage_id, s.name AS stage
        FROM sales_opportunities o JOIN sales_opportunity_stages s ON s.id = o.stage_id
        WHERE ($scope) AND s.is_won = 0 AND s.is_lost = 0
        ORDER BY s.sort_order, o.id");
    $statement->execute($scopeParams);
    $rows = $statement->fetchAll();
    foreach ($rows as $row) {
        $key = $row['stage_id'];
        $summary[$key] ??= ['stage' => $row['stage'], 'count' => 0];
        $summary[$key]['count']++;
    }
    $columns = ['title' => 'Opportunity', 'stage' => 'Stage'];
    $sourcePath = 'opportunity-view.php';
    $filename = 'open-pipeline-'.$today->format('Y-m-d').'.csv';
}

if (($_GET['format'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="'.$filename.'"');
    header('Cache-Control: private, no-store');
    $output = fopen('php://output', 'wb');
    $headers = ['Record ID', ...array_values($columns)];
    if ($report === 'pipeline') {
        $headers[] = 'Current as of (Dubai)';
    }
    fputcsv($output, $headers, ',', '"', '');
    foreach ($rows as $row) {
        $cells = [(int)$row['id']];
        foreach (array_keys($columns) as $column) {
            $value = (string)$row[$column];
            if (in_array($column, ['order_number', 'title', 'stage', 'currency'], true)
                && preg_match('/^(?:[\s\p{Cf}]*[=+@\x{FF1D}\x{FF0B}\x{FF0D}\x{FF20}-]|[\t\r\n])/u', $value)) {
                $value = "'".$value;
            }
            $cells[] = $value;
        }
        if ($report === 'pipeline') {
            $cells[] = $runAt;
        }
        fputcsv($output, $cells, ',', '"', '');
    }
    fclose($output);
    exit;
}

head('Sales reports');
?>
<div class="page-title">
    <div><h1>Sales reports</h1></div>
    <div><a class="button" href="sales-report.php?<?=h(http_build_query($query + ['format' => 'csv']))?>">Export CSV</a></div>
</div>
<section class="card">
    <nav aria-label="Sales reports">
        <?php if (auth_can($permissions['orders'])): ?>
            <a class="button" href="sales-report.php?report=orders"<?=$report === 'orders' ? ' aria-current="page"' : ''?>>Order activity</a>
        <?php endif; ?>
        <?php if (auth_can($permissions['pipeline'])): ?>
            <a class="button" href="sales-report.php?report=pipeline"<?=$report === 'pipeline' ? ' aria-current="page"' : ''?>>Open pipeline</a>
        <?php endif; ?>
    </nav>
    <?php if ($report === 'orders'): ?>
        <h2>Order activity</h2>
        <p>Confirmation and cancellation dates in Dubai, inclusive. Totals include VAT and are shown by currency.</p>
        <form method="get" class="search">
            <input type="hidden" name="report" value="orders">
            <label>From <input type="date" name="from" value="<?=h($query['from'])?>" required></label>
            <label>To <input type="date" name="to" value="<?=h($query['to'])?>" required></label>
            <button>Apply</button>
        </form>
        <?php if ($summary): ?>
            <div class="table-wrap"><table>
                <thead><tr><th>Currency</th><th>Confirmations</th><th>Confirmed value</th><th>Cancellations</th><th>Cancelled value</th></tr></thead>
                <tbody>
                <?php foreach ($summary as $currency => $events): ?>
                    <tr><td><?=h($currency)?></td><td><?=$events['Confirmed']['count'] ?? 0?></td><td><?=h($events['Confirmed']['amount'] ?? '0.00')?></td>
                        <td><?=$events['Cancelled']['count'] ?? 0?></td><td><?=h($events['Cancelled']['amount'] ?? '0.00')?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
        <?php endif; ?>
    <?php else: ?>
        <h2>Open pipeline</h2>
        <p>Current as of <?=h($runAt)?> (Dubai)</p>
        <?php if ($summary): ?>
            <div class="table-wrap"><table>
                <thead><tr><th>Stage</th><th>Open opportunities</th></tr></thead>
                <tbody>
                <?php foreach ($summary as $stage): ?>
                    <tr><td><?=h($stage['stage'])?></td><td><?=$stage['count']?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
        <?php endif; ?>
    <?php endif; ?>
</section>
<section class="card">
    <h2>Source records</h2>
    <?php if (!$rows): ?>
        <p>No permitted records matched this report.</p>
    <?php else: ?>
        <div class="table-wrap"><table>
            <thead><tr><?php foreach ($columns as $label): ?><th><?=h($label)?></th><?php endforeach; ?></tr></thead>
            <tbody>
            <?php foreach ($rows as $row): ?>
                <tr>
                    <?php foreach (array_keys($columns) as $i => $column): ?>
                        <td><?php if ($i === 0): ?><a href="<?=h($sourcePath)?>?id=<?=(int)$row['id']?>"><?=h($row[$column])?></a>
                        <?php else: ?><?=h($row[$column])?><?php endif; ?></td>
                    <?php endforeach; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    <?php endif; ?>
</section>
<?php foot();
