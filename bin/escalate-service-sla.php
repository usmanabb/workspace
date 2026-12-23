<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
$arguments = array_slice($argv, 1);
$mode = $arguments[0] ?? '';
$usage = "Usage: php bin/escalate-service-sla.php [--dry-run|--scheduled|--status|--resume|--health MINUTES]\n";
if ($arguments === ['--help']) {
    echo $usage;
    exit(0);
}
$health = $mode === '--health';
$maxMinutes = $health && count($arguments) === 2 ? filter_var($arguments[1], FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1, 'max_range' => intdiv(PHP_INT_MAX, 60)],
]) : false;
if (($health && $maxMinutes === false) || (!$health && (count($arguments) > 1
    || !in_array($mode, ['', '--dry-run', '--scheduled', '--status', '--resume'], true)))) {
    fwrite(STDERR, $usage);
    exit(2);
}
date_default_timezone_set('Asia/Dubai');
require_once __DIR__.'/../app/Core/Database.php';
require_once __DIR__.'/../app/Authentication/Authorization.php';
require_once __DIR__.'/../app/Core/Notifications.php';
require_once __DIR__.'/../app/Operations/ServiceSla.php';

$runEscalation = static function (bool $dryRun = false): array {
    $pdo = Database::connect(require __DIR__.'/../config.php');
    $now = date('Y-m-d H:i:s');
    $query = $pdo->prepare("SELECT t.id FROM service_sla_tickets s JOIN service_tickets t ON t.id=s.ticket_id
        WHERE (COALESCE(t.first_response_at,?)>t.response_due_at AND NOT EXISTS(
            SELECT 1 FROM service_sla_alerts a WHERE a.ticket_id=t.id AND a.target='acknowledgement'))
           OR (s.paused_at IS NULL AND COALESCE(t.resolved_at,?)>t.resolution_due_at AND NOT EXISTS(
            SELECT 1 FROM service_sla_alerts a WHERE a.ticket_id=t.id AND a.target='resolution'))
        ORDER BY t.id LIMIT 1000");
    $query->execute([$now, $now]);
    $ticketIds = $query->fetchAll(PDO::FETCH_COLUMN);
    $result = ['eligible_tickets' => count($ticketIds), 'processed_targets' => 0, 'failed' => 0];
    if ($dryRun) {
        return $result + ['as_of_dubai' => $now];
    }
    foreach ($ticketIds as $id) {
        try {
            $pdo->beginTransaction();
            $processed = ServiceSla::escalate($pdo, (int)$id, $now);
            $pdo->commit();
            $result['processed_targets'] += $processed;
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $result['failed']++;
            error_log('SLA escalation failed for ticket #'.(int)$id.': '.$exception->getMessage());
        }
    }
    return $result;
};

if ($health || in_array($mode, ['--scheduled', '--status', '--resume'], true)) {
    require_once __DIR__.'/../app/Core/ScheduledJob.php';
    try {
        $directory = getenv('DT_JOB_STATE_DIR');
        if (!is_string($directory) || $directory === '') {
            throw new InvalidArgumentException('Set DT_JOB_STATE_DIR to an existing private directory.');
        }
        $job = new ScheduledJob($directory, __DIR__.'/..', 'sla-escalation');
        $result = match ($mode) {
            '--health' => $job->health($maxMinutes * 60),
            '--status' => $job->status(),
            default => $job->run($runEscalation, $mode === '--resume'),
        };
        echo json_encode($result, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT).PHP_EOL;
        if ($health) {
            exit($result['status'] === 'healthy' ? 0 : 1);
        }
        exit(in_array($result['status'] ?? '', ['failed', 'retry_limit'], true) ? 1 : 0);
    } catch (Throwable $exception) {
        fwrite(STDERR, 'SLA scheduled job: '.$exception->getMessage().PHP_EOL);
        exit($health ? 2 : 1);
    }
}

$result = $runEscalation($mode === '--dry-run');
if ($mode === '--dry-run') {
    echo 'SLA escalation preflight at '.$result['as_of_dubai'].' (Dubai). Tickets eligible for the next batch: '.$result['eligible_tickets'].".\n";
    exit(0);
}
echo 'Missed targets processed: '.$result['processed_targets'].'. Tickets with errors: '.$result['failed'].".\n";
exit($result['failed'] ? 1 : 0);
