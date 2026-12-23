<?php

declare(strict_types=1);

return [
    'description' => 'Complete Phase 2 assignments, team administration, administrator MFA and notifications.',
    'up' => static function (PDO $pdo): void {
        $columnExists = static function (string $table, string $column) use ($pdo): bool {
            $q = $pdo->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name=?');
            $q->execute([$table, $column]);
            return (int) $q->fetchColumn() > 0;
        };
        foreach (['customers', 'call_reports', 'quotations'] as $table) {
            if (!$columnExists($table, 'assigned_to')) $pdo->exec("ALTER TABLE `{$table}` ADD COLUMN assigned_to INT UNSIGNED NULL");
            if (!$columnExists($table, 'team_id')) $pdo->exec("ALTER TABLE `{$table}` ADD COLUMN team_id SMALLINT UNSIGNED NULL");
            MigrationRunner::addIndex($pdo, $table, 'idx_' . $table . '_assigned_to', ['assigned_to']);
            MigrationRunner::addIndex($pdo, $table, 'idx_' . $table . '_team_id', ['team_id']);
        }

        $constraints = [
            ['customers', 'fk_customers_assigned_to', 'assigned_to', 'auth_users', 'id'],
            ['customers', 'fk_customers_team', 'team_id', 'teams', 'id'],
            ['call_reports', 'fk_calls_assigned_to', 'assigned_to', 'auth_users', 'id'],
            ['call_reports', 'fk_calls_team', 'team_id', 'teams', 'id'],
            ['quotations', 'fk_quotations_assigned_to', 'assigned_to', 'auth_users', 'id'],
            ['quotations', 'fk_quotations_team', 'team_id', 'teams', 'id'],
        ];
        $hasConstraint = static function (string $name) use ($pdo): bool {
            $q = $pdo->prepare('SELECT COUNT(*) FROM information_schema.table_constraints WHERE constraint_schema=DATABASE() AND constraint_name=?');
            $q->execute([$name]);
            return (int) $q->fetchColumn() > 0;
        };
        foreach ($constraints as [$table, $name, $column, $parent, $parentColumn]) {
            if (!$hasConstraint($name)) $pdo->exec("ALTER TABLE `{$table}` ADD CONSTRAINT `{$name}` FOREIGN KEY (`{$column}`) REFERENCES `{$parent}` (`{$parentColumn}`) ON DELETE SET NULL");
        }

        $pdo->exec("CREATE TABLE IF NOT EXISTS auth_user_mfa (
            user_id INT UNSIGNED PRIMARY KEY,
            secret_encrypted TEXT NOT NULL,
            enabled TINYINT NOT NULL DEFAULT 0,
            confirmed_at DATETIME NULL,
            last_used_step BIGINT NULL,
            updated_at DATETIME NOT NULL,
            CONSTRAINT fk_auth_user_mfa_user FOREIGN KEY(user_id) REFERENCES auth_users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS auth_recovery_codes (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            user_id INT UNSIGNED NOT NULL,
            code_hash VARCHAR(255) NOT NULL,
            used_at DATETIME NULL,
            created_at DATETIME NOT NULL,
            INDEX idx_recovery_user_unused(user_id,used_at),
            CONSTRAINT fk_recovery_user FOREIGN KEY(user_id) REFERENCES auth_users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS notifications (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            user_id INT UNSIGNED NOT NULL,
            notification_type VARCHAR(50) NOT NULL,
            title VARCHAR(200) NOT NULL,
            message VARCHAR(1000) NOT NULL DEFAULT '',
            link VARCHAR(255) NOT NULL DEFAULT '',
            read_at DATETIME NULL,
            created_at DATETIME NOT NULL,
            INDEX idx_notifications_user_read(user_id,read_at,created_at),
            CONSTRAINT fk_notifications_user FOREIGN KEY(user_id) REFERENCES auth_users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $now = date('Y-m-d H:i:s');
        $permission = $pdo->prepare(
            'INSERT INTO permissions(permission_key,module_key,action_key,description,is_sensitive,created_at) VALUES(?,?,?,?,?,?) ' .
            'ON DUPLICATE KEY UPDATE module_key=VALUES(module_key),action_key=VALUES(action_key),description=VALUES(description),is_sensitive=VALUES(is_sensitive)'
        );
        $permission->execute(['admin.teams.manage', 'administration', 'manage_teams', 'Create teams, manage membership and assign current records.', 1, $now]);
        $permission->execute(['notifications.view', 'workspace', 'view_notifications', 'View and mark personal notifications.', 0, $now]);

        $adminId = (int) $pdo->query("SELECT id FROM roles WHERE role_key='admin'")->fetchColumn();
        $salesId = (int) $pdo->query("SELECT id FROM roles WHERE role_key='sales'")->fetchColumn();
        $engineerId = (int) $pdo->query("SELECT id FROM roles WHERE role_key='engineer'")->fetchColumn();
        $legacyId = (int) $pdo->query("SELECT id FROM roles WHERE role_key='legacy_staff'")->fetchColumn();
        $grant = $pdo->prepare('INSERT INTO role_permissions(role_id,permission_id,visibility_scope) SELECT ?,id,? FROM permissions WHERE permission_key=? ON DUPLICATE KEY UPDATE visibility_scope=VALUES(visibility_scope)');
        foreach (['admin.teams.manage', 'notifications.view'] as $key) $grant->execute([$adminId, 'all', $key]);
        $grant->execute([$legacyId, 'all', 'notifications.view']);
        $grant->execute([$salesId, 'all', 'notifications.view']);
        $grant->execute([$engineerId, 'all', 'notifications.view']);

        $scopedSales = [
            'global.search', 'crm.customers.view', 'crm.customers.update', 'crm.activities.view',
            'crm.activities.update', 'sales.quotations.view', 'sales.quotations.update',
            'sales.costs.view', 'sales.profit.view', 'reports.calls.export',
        ];
        foreach ($scopedSales as $key) $grant->execute([$salesId, 'team', $key]);
        foreach (['crm.activities.update'] as $key) $grant->execute([$engineerId, 'assigned', $key]);
    },
    'down' => static function (PDO $pdo): void {
        foreach (['customers' => ['fk_customers_assigned_to','fk_customers_team'], 'call_reports' => ['fk_calls_assigned_to','fk_calls_team'], 'quotations' => ['fk_quotations_assigned_to','fk_quotations_team']] as $table => $constraints) {
            foreach ($constraints as $constraint) {
                $q = $pdo->prepare('SELECT COUNT(*) FROM information_schema.table_constraints WHERE constraint_schema=DATABASE() AND constraint_name=?');
                $q->execute([$constraint]);
                if ((int) $q->fetchColumn()) $pdo->exec("ALTER TABLE `{$table}` DROP FOREIGN KEY `{$constraint}`");
            }
            MigrationRunner::dropIndex($pdo, $table, 'idx_' . $table . '_assigned_to');
            MigrationRunner::dropIndex($pdo, $table, 'idx_' . $table . '_team_id');
            $pdo->exec("ALTER TABLE `{$table}` DROP COLUMN assigned_to, DROP COLUMN team_id");
        }
        $pdo->exec('DROP TABLE IF EXISTS notifications');
        $pdo->exec('DROP TABLE IF EXISTS auth_recovery_codes');
        $pdo->exec('DROP TABLE IF EXISTS auth_user_mfa');
        $keys = ['admin.teams.manage', 'notifications.view'];
        $q = $pdo->prepare('DELETE FROM permissions WHERE permission_key=?');
        foreach ($keys as $key) $q->execute([$key]);
    },
];
