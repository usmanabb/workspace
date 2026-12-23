<?php

declare(strict_types=1);

final class MigrationRunner
{
    public static function migrate(PDO $pdo, string $directory): array
    {
        self::ensureTable($pdo);
        $applied = [];
        foreach ($pdo->query('SELECT id, checksum FROM schema_migrations')->fetchAll() as $row) {
            $applied[$row['id']] = $row['checksum'];
        }

        $files = glob(rtrim($directory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . '*.php') ?: [];
        sort($files, SORT_STRING);
        $batch = (int) $pdo->query('SELECT COALESCE(MAX(batch),0)+1 FROM schema_migrations')->fetchColumn();
        $result = [];

        foreach ($files as $file) {
            $id = pathinfo($file, PATHINFO_FILENAME);
            $checksum = hash_file('sha256', $file);
            if (isset($applied[$id])) {
                if (!hash_equals($applied[$id], $checksum)) {
                    throw new RuntimeException("Applied migration {$id} has been modified.");
                }
                $result[] = ['id' => $id, 'status' => 'already_applied'];
                continue;
            }

            $migration = require $file;
            if (!is_array($migration) || !isset($migration['up']) || !is_callable($migration['up'])) {
                throw new RuntimeException("Migration {$id} does not define a callable up action.");
            }
            $migration['up']($pdo);
            $statement = $pdo->prepare(
                'INSERT INTO schema_migrations(id,checksum,batch,applied_at) VALUES(?,?,?,?)'
            );
            $statement->execute([$id, $checksum, $batch, date('Y-m-d H:i:s')]);
            $result[] = ['id' => $id, 'status' => 'applied'];
        }

        return $result;
    }

    public static function rollbackLastBatch(PDO $pdo, string $directory): array
    {
        self::ensureTable($pdo);
        $batch = (int) $pdo->query('SELECT COALESCE(MAX(batch),0) FROM schema_migrations')->fetchColumn();
        if ($batch === 0) {
            return [];
        }

        $statement = $pdo->prepare('SELECT id, checksum FROM schema_migrations WHERE batch=? ORDER BY id DESC');
        $statement->execute([$batch]);
        $result = [];
        foreach ($statement->fetchAll() as $row) {
            $file = rtrim($directory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $row['id'] . '.php';
            if (!is_file($file) || !hash_equals($row['checksum'], hash_file('sha256', $file))) {
                throw new RuntimeException("Cannot safely roll back {$row['id']}: migration file is missing or changed.");
            }
            $migration = require $file;
            if (!isset($migration['down']) || !is_callable($migration['down'])) {
                throw new RuntimeException("Migration {$row['id']} has no rollback action.");
            }
            $migration['down']($pdo);
            $delete = $pdo->prepare('DELETE FROM schema_migrations WHERE id=?');
            $delete->execute([$row['id']]);
            $result[] = ['id' => $row['id'], 'status' => 'rolled_back'];
        }
        return $result;
    }

    public static function addIndex(PDO $pdo, string $table, string $name, array $columns): void
    {
        self::assertIdentifier($table);
        self::assertIdentifier($name);
        foreach ($columns as $column) {
            self::assertIdentifier($column);
        }
        if (self::indexExists($pdo, $table, $name)) {
            return;
        }
        $columnList = implode(',', array_map(static fn(string $column): string => "`{$column}`", $columns));
        $pdo->exec("ALTER TABLE `{$table}` ADD INDEX `{$name}` ({$columnList})");
    }

    public static function dropIndex(PDO $pdo, string $table, string $name): void
    {
        self::assertIdentifier($table);
        self::assertIdentifier($name);
        if (!self::indexExists($pdo, $table, $name)) {
            return;
        }
        $pdo->exec("ALTER TABLE `{$table}` DROP INDEX `{$name}`");
    }

    private static function ensureTable(PDO $pdo): void
    {
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS schema_migrations (' .
            'id VARCHAR(190) PRIMARY KEY,' .
            'checksum CHAR(64) NOT NULL,' .
            'batch INT UNSIGNED NOT NULL,' .
            'applied_at DATETIME NOT NULL' .
            ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );
    }

    private static function indexExists(PDO $pdo, string $table, string $name): bool
    {
        $statement = $pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.statistics ' .
            'WHERE table_schema=DATABASE() AND table_name=? AND index_name=?'
        );
        $statement->execute([$table, $name]);
        return (int) $statement->fetchColumn() > 0;
    }

    private static function assertIdentifier(string $value): void
    {
        if (!preg_match('/^[A-Za-z0-9_]+$/', $value)) {
            throw new InvalidArgumentException('Unsafe database identifier.');
        }
    }
}
