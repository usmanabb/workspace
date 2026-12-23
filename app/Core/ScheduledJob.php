<?php

declare(strict_types=1);

final class ScheduledJob
{
    private const MAX_ATTEMPTS = 3;
    private const RETRY_DELAY = 300;
    private const HISTORY_LIMIT = 100;
    private string $path;

    public function __construct(string $directory, string $webRoot, string $job)
    {
        $private = realpath($directory);
        $root = realpath($webRoot);
        if ($private === false || $root === false || !is_dir($private)) {
            throw new InvalidArgumentException('DT_JOB_STATE_DIR must name an existing private directory.');
        }
        $normalized = static function (string $path): string {
            $path = rtrim(str_replace('\\', '/', $path), '/').'/';
            return PHP_OS_FAMILY === 'Windows' ? strtolower($path) : $path;
        };
        if (str_starts_with($normalized($private), $normalized($root))) {
            throw new InvalidArgumentException('The job state directory must be outside the workspace web root.');
        }
        $this->path = $private.DIRECTORY_SEPARATOR.$job;
    }

    public function status(): array
    {
        $file = $this->path.'.json';
        clearstatcache(true, $file);
        if (!is_file($file)) {
            return ['consecutive_failures' => 0, 'retry_after' => null, 'last_success' => null, 'runs' => []];
        }
        $contents = file_get_contents($file);
        if ($contents === false) {
            throw new RuntimeException('Unable to read job history.');
        }
        $state = json_decode($contents, true, 32, JSON_THROW_ON_ERROR);
        if (!is_int($state['consecutive_failures'] ?? null) || $state['consecutive_failures'] < 0
            || !is_array($state['runs'] ?? null) || !array_is_list($state['runs'])
            || !array_key_exists('last_success', $state) || !array_key_exists('retry_after', $state)
            || ($state['last_success'] !== null && !is_int($state['last_success']))
            || ($state['retry_after'] !== null && !is_int($state['retry_after']))) {
            throw new RuntimeException('Invalid job history.');
        }
        if ($state['runs']) {
            $last = $state['runs'][array_key_last($state['runs'])];
            if (!is_int($last['started_at'] ?? null)
                || !in_array($last['status'] ?? null, ['running', 'succeeded', 'failed', 'interrupted'], true)) {
                throw new RuntimeException('Invalid latest attempt in job history.');
            }
        }
        return $state;
    }

    public function health(int $maxAgeSeconds): array
    {
        if ($maxAgeSeconds < 1) {
            throw new InvalidArgumentException('The success age threshold must be positive.');
        }
        $state = $this->status();
        $now = time();
        $lastSuccess = $state['last_success'];
        $lastRun = $state['runs'][array_key_last($state['runs'])] ?? null;
        $startedAt = $lastRun['started_at'] ?? null;
        $retryAfter = $state['retry_after'];
        $failures = $state['consecutive_failures'];
        $lastStatus = $lastRun['status'] ?? null;
        $age = $lastSuccess === null ? null : $now - $lastSuccess;
        $status = match (true) {
            ($age !== null && $age < 0) || ($startedAt !== null && $startedAt > $now) => 'future_timestamp',
            $failures >= self::MAX_ATTEMPTS => 'retry_limit',
            $lastStatus === 'running' && $now - $startedAt > $maxAgeSeconds => 'run_overdue',
            $failures > 0 => 'retry_needed',
            $age === null => 'never_succeeded',
            $age > $maxAgeSeconds => 'success_overdue',
            default => 'healthy',
        };
        return [
            'status' => $status,
            'checked_at' => gmdate(DATE_ATOM, $now),
            'max_age_seconds' => $maxAgeSeconds,
            'last_success_at' => $lastSuccess === null ? null : gmdate(DATE_ATOM, $lastSuccess),
            'last_success_age_seconds' => $age,
            'latest_attempt_status' => $lastStatus,
            'latest_attempt_started_at' => $startedAt === null ? null : gmdate(DATE_ATOM, $startedAt),
            'consecutive_failures' => $failures,
            'retry_after' => $retryAfter !== null && $failures < self::MAX_ATTEMPTS ? gmdate(DATE_ATOM, $retryAfter) : null,
        ];
    }

    public function run(callable $work, bool $resume = false): array
    {
        $lock = fopen($this->path.'.lock', 'c');
        if ($lock === false) {
            throw new RuntimeException('Unable to open the scheduled job lock.');
        }
        try {
            $wouldBlock = 0;
            if (!flock($lock, LOCK_EX | LOCK_NB, $wouldBlock)) {
                if (!$wouldBlock) {
                    throw new RuntimeException('Unable to acquire the scheduled job lock.');
                }
                return ['status' => 'busy'];
            }
            $state = $this->status();
            $now = time();
            $last = array_key_last($state['runs']);
            if ($last !== null && $state['runs'][$last]['status'] === 'running') {
                $state['runs'][$last]['status'] = 'interrupted';
                $state['runs'][$last]['recovered_at'] = $now;
                $state['consecutive_failures']++;
                $state['retry_after'] = $state['runs'][$last]['started_at'] + self::RETRY_DELAY;
                $this->save($state);
            }
            if ($resume && $state['consecutive_failures'] < self::MAX_ATTEMPTS) {
                throw new RuntimeException('Manual resume is only available after the retry limit.');
            }
            if ($resume) {
                $state['consecutive_failures'] = 0;
                $state['retry_after'] = null;
            }
            if ($state['consecutive_failures'] >= self::MAX_ATTEMPTS) {
                return ['status' => 'retry_limit', 'consecutive_failures' => $state['consecutive_failures']];
            }
            if ($state['retry_after'] !== null && $now < $state['retry_after']) {
                return ['status' => 'waiting', 'retry_after' => gmdate(DATE_ATOM, $state['retry_after'])];
            }

            $run = ['id' => bin2hex(random_bytes(8)), 'started_at' => $now, 'status' => 'running',
                'attempt' => $state['consecutive_failures'] + 1, 'manual_resume' => $resume];
            $state['runs'][] = $run;
            $state['runs'] = array_slice($state['runs'], -self::HISTORY_LIMIT);
            $this->save($state);
            try {
                $result = $work();
                $run['status'] = $result['failed'] > 0 ? 'failed' : 'succeeded';
                $run['result'] = $result;
            } catch (Throwable $error) {
                $run['status'] = 'failed';
                $run['error_type'] = get_class($error);
            }
            $run['finished_at'] = time();
            if ($run['status'] === 'succeeded') {
                $state['last_success'] = $run['finished_at'];
                $state['consecutive_failures'] = 0;
                $state['retry_after'] = null;
            } else {
                $state['consecutive_failures']++;
                $state['retry_after'] = $run['finished_at'] + self::RETRY_DELAY;
            }
            $state['runs'][array_key_last($state['runs'])] = $run;
            $this->save($state);
            return $run;
        } finally {
            fclose($lock);
        }
    }

    private function save(array $state): void
    {
        $file = $this->path.'.json';
        $temp = tempnam(dirname($file), '.job-');
        if ($temp === false) {
            throw new RuntimeException('Unable to stage job history.');
        }
        try {
            $document = json_encode($state, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT).PHP_EOL;
            if (dirname($temp) !== dirname($file)) {
                throw new RuntimeException('Unable to stage job history in the configured directory.');
            }
            $stream = fopen($temp, 'wb');
            if ($stream === false) {
                throw new RuntimeException('Unable to write job history.');
            }
            try {
                if (fwrite($stream, $document) !== strlen($document) || !fsync($stream)) {
                    throw new RuntimeException('Unable to flush job history.');
                }
            } finally {
                fclose($stream);
            }
            if (!rename($temp, $file)) {
                throw new RuntimeException('Unable to save job history.');
            }
        } finally {
            if (is_file($temp)) {
                unlink($temp);
            }
        }
    }
}
