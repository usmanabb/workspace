<?php

declare(strict_types=1);

require __DIR__.'/business.php';
require_once __DIR__.'/app/Operations/ServiceTickets.php';
require_once __DIR__.'/app/Operations/OperationalReports.php';

auth_require();
$reports = [
    'procurement' => ['procurement.orders.view', 'Procurement report'],
    'service' => ['operations.tickets.view', 'Service performance'],
];
$report = $_GET['report'] ?? (auth_can($reports['procurement'][0]) ? 'procurement' : 'service');
if (!is_string($report) || !isset($reports[$report])) {
    http_response_code(400);
    exit('Choose a valid report.');
}
[$permission, $title] = $reports[$report];
auth_require_permission($permission);

$now = new DateTimeImmutable('now', new DateTimeZone('Asia/Dubai'));
$runAt = $now->format('Y-m-d H:i:s');
$dates = [];
foreach (['from' => $now->format('Y-m-01'), 'to' => $now->format('Y-m-d')] as $field => $default) {
    $value = $_GET[$field] ?? $default;
    $date = is_string($value) && preg_match('/\A[1-9]\d{3}-\d{2}-\d{2}\z/', $value)
        ? DateTimeImmutable::createFromFormat('!Y-m-d', $value, $now->getTimezone()) : false;
    if (!$date || $date->format('Y-m-d') !== $value || $value > '9999-12-30') {
        http_response_code(400);
        exit('Enter valid start and end dates.');
    }
    $dates[$field] = $date;
}
if ($dates['from'] > $dates['to']) {
    http_response_code(400);
    exit('The start date must be on or before the end date.');
}
$from = $dates['from']->format('Y-m-d');
$to = $dates['to']->format('Y-m-d');
$start = $dates['from']->format('Y-m-d H:i:s');
$end = $dates['to']->modify('+1 day')->format('Y-m-d H:i:s');

$pdo = business_db();
$scope = $report === 'procurement' ? auth_scope($permission, 'o.created_by')
    : auth_scope($permission, 't.created_by', 't.assigned_to');
$pdo->beginTransaction();
try {
    $sections = $report === 'procurement'
        ? OperationalReports::procurement($pdo, $scope, $start, $end, $runAt)
        : OperationalReports::service($pdo, $scope, $start, $end, $runAt);
    $pdo->commit();
} catch (Throwable $error) {
    $pdo->rollBack();
    throw $error;
}

$download = $_GET['download'] ?? null;
if ($download !== null) {
    if (!is_string($download) || !isset($sections[$download])) {
        http_response_code(400);
        exit('Choose a valid CSV export.');
    }
    [, , $columns, $rows] = $sections[$download];
    $filename = $report.'-'.$download.'-'.$from.'-to-'.$to.'.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="'.$filename.'"');
    header('Cache-Control: private, no-store');
    $output = fopen('php://output', 'wb');
    fputcsv($output, $columns, ',', '"', '');
    foreach ($rows as [, $cells]) {
        foreach ($cells as &$cell) {
            if (is_string($cell) && preg_match('/^(?:[\s\p{Cf}]*[=+@\x{FF1D}\x{FF0B}\x{FF0D}\x{FF20}-]|[\t\r\n])/u', $cell)) {
                $cell = "'".$cell;
            }
        }
        unset($cell);
        fputcsv($output, $cells, ',', '"', '');
    }
    fclose($output);
    exit;
}

head($title);
?>
<div class="page-title"><div><h1><?=h($title)?></h1></div></div>
<section class="card">
    <form method="get" class="search">
        <input type="hidden" name="report" value="<?=h($report)?>">
        <label>From <input type="date" name="from" value="<?=h($from)?>" required></label>
        <label>To <input type="date" name="to" value="<?=h($to)?>" required></label>
        <button>Apply</button>
    </form>
    <p>Period dates are inclusive in Dubai. Current sections show their report time.</p>
</section>
<?php foreach ($sections as $key => [$heading, $description, $columns, $rows]): ?>
    <section class="card">
        <div class="page-title">
            <div><h2><?=h($heading)?></h2><p><?=h($description)?></p></div>
            <div><a class="button" href="operations-report.php?<?=h(http_build_query([
                'report' => $report, 'from' => $from, 'to' => $to, 'download' => $key,
            ]))?>" aria-label="Export <?=h($heading)?> as CSV">Export CSV</a></div>
        </div>
        <?php if (!$rows): ?>
            <p>No permitted records matched.</p>
        <?php else: ?>
            <div class="table-wrap"><table>
                <thead><tr><?php foreach ($columns as $column): ?><th scope="col"><?=h($column)?></th><?php endforeach; ?></tr></thead>
                <tbody>
                <?php foreach ($rows as [$url, $cells]): ?>
                    <tr><?php foreach ($cells as $index => $cell): ?>
                        <td><?php if ($index === 0): ?><a href="<?=h($url)?>"><?=h($cell)?></a><?php else: ?><?=h($cell)?><?php endif; ?></td>
                    <?php endforeach; ?></tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
        <?php endif; ?>
    </section>
<?php endforeach; ?>
<?php foot();
