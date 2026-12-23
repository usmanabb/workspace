<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

date_default_timezone_set('Asia/Dubai');

require_once __DIR__ . '/../app/Core/Database.php';
require_once __DIR__ . '/../app/Core/Reconciler.php';

$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures[] = $message;
    }
};

$configSource = file_get_contents(__DIR__ . '/../config.php');
$assert(strpos($configSource, 'DT_CONFIG_FILE') !== false, 'configuration supports an external private file');
$assert(strpos($configSource, 'DT_DB_PASSWORD') !== false, 'configuration supports environment credentials');
$assert(!preg_match("/'password'\s*=>\s*'[^']+'\s*,/", $configSource), 'repository configuration contains no literal password');
$assert(strpos(file_get_contents(__DIR__ . '/../.htaccess'), '\\.(?:sql|log|ini|bak|dist|md|ps1|sh)') !== false, 'sensitive file extensions are denied by Apache');
$assert(!is_file(__DIR__ . '/../.codex-db-check.php'), 'temporary diagnostic file is absent');

$config = require __DIR__ . '/../config.php';
$pdo = Database::connect($config);
$report = Reconciler::run($pdo);
$assert((int) $pdo->query("SELECT COUNT(*) FROM schema_migrations WHERE id='20261216_001_foundation_indexes'")->fetchColumn() === 1, 'foundation migration is recorded once');
$assert($report['customer_quotations']['invalid_json_ids'] === [], 'customer quotation JSON is valid');
$assert($report['customer_quotations']['total_mismatches'] === [], 'customer quotation totals reconcile');
$assert($report['supplier_quotations']['invalid_json_ids'] === [], 'supplier quotation JSON is valid');
$assert($report['supplier_quotations']['total_mismatches'] === [], 'supplier quotation totals reconcile');
$assert($report['revision_history']['invalid_json_ids'] === [], 'revision JSON is valid');
$assert($report['revision_history']['total_mismatches'] === [], 'revision totals reconcile');
$assert($report['revision_history']['sequence_issues'] === [], 'revision sequences are complete');
$assert($report['revision_history']['latest_snapshot_mismatches'] === [], 'latest revision snapshots match current quotations');
$assert(array_sum($report['relationships']) === 0, 'all recorded foreign-key-style relationships resolve');
$assert($report['document_references']['duplicate_customer_quotation_numbers'] === [], 'customer quotation numbers are unique');
$assert($report['document_references']['duplicate_supplier_numbers_per_vendor'] === [], 'supplier quotation numbers are unique per vendor');
$assert($report['vendor_payments']['over_allocations'] === [], 'vendor payments do not exceed scheduled stages');
$assert($report['vendor_payments']['supplier_quotes_with_payments_but_not_ordered'] === [], 'payments exist only on ordered supplier quotations');
$assert($report['vendor_payments']['future_dated_active_payments'] === 0, 'active vendor payments are not future dated');

if ($failures !== []) {
    fwrite(STDERR, count($failures) . " Phase 1 test(s) failed.\n");
    exit(1);
}
echo "All Phase 1 checks passed.\n";
