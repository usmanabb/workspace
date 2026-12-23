<?php

declare(strict_types=1);

return [
    'description' => 'Add normalized CRM interactions and an owner-reviewed legacy reconciliation decision queue.',
    'up' => static function (PDO $pdo): void {
        $columnExists = static function (string $table, string $column) use ($pdo): bool {
            $q = $pdo->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name=?');
            $q->execute([$table, $column]);
            return (int) $q->fetchColumn() > 0;
        };
        if (!$columnExists('crm_contacts', 'version')) $pdo->exec('ALTER TABLE crm_contacts ADD COLUMN version INT NOT NULL DEFAULT 1 AFTER created_by');
        if (!$columnExists('crm_locations', 'version')) $pdo->exec('ALTER TABLE crm_locations ADD COLUMN version INT NOT NULL DEFAULT 1 AFTER created_by');
        $pdo->exec("CREATE TABLE IF NOT EXISTS crm_interactions (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            organization_id BIGINT UNSIGNED NOT NULL,
            contact_id BIGINT UNSIGNED NULL,
            opportunity_id BIGINT UNSIGNED NULL,
            activity_type VARCHAR(30) NOT NULL,
            happened_at DATETIME NOT NULL,
            subject VARCHAR(200) NOT NULL,
            details TEXT NOT NULL,
            outcome VARCHAR(500) NOT NULL DEFAULT '',
            created_by INT UNSIGNED NOT NULL,
            assigned_to INT UNSIGNED NULL,
            team_id SMALLINT UNSIGNED NULL,
            version INT NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            INDEX idx_interaction_org_time(organization_id,happened_at),
            INDEX idx_interaction_contact(contact_id),
            INDEX idx_interaction_opportunity(opportunity_id),
            INDEX idx_interaction_assigned(assigned_to),
            INDEX idx_interaction_team(team_id),
            CONSTRAINT fk_interaction_org FOREIGN KEY(organization_id) REFERENCES crm_organizations(id) ON DELETE RESTRICT,
            CONSTRAINT fk_interaction_contact FOREIGN KEY(contact_id) REFERENCES crm_contacts(id) ON DELETE SET NULL,
            CONSTRAINT fk_interaction_opportunity FOREIGN KEY(opportunity_id) REFERENCES sales_opportunities(id) ON DELETE SET NULL,
            CONSTRAINT fk_interaction_assigned FOREIGN KEY(assigned_to) REFERENCES auth_users(id) ON DELETE SET NULL,
            CONSTRAINT fk_interaction_team FOREIGN KEY(team_id) REFERENCES teams(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $pdo->exec("CREATE TABLE IF NOT EXISTS crm_reconciliation_cases (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            case_key VARCHAR(80) NOT NULL UNIQUE,
            case_type VARCHAR(40) NOT NULL,
            subject_type VARCHAR(40) NOT NULL,
            subject_id BIGINT UNSIGNED NULL,
            summary VARCHAR(500) NOT NULL,
            details_json LONGTEXT NOT NULL,
            detected_active TINYINT NOT NULL DEFAULT 1,
            decision_status VARCHAR(30) NOT NULL DEFAULT 'pending',
            decision_note VARCHAR(2000) NOT NULL DEFAULT '',
            decided_by INT UNSIGNED NULL,
            decided_at DATETIME NULL,
            first_detected_at DATETIME NOT NULL,
            last_detected_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            INDEX idx_reconciliation_state(detected_active,decision_status,case_type),
            INDEX idx_reconciliation_subject(subject_type,subject_id),
            CONSTRAINT fk_reconciliation_decider FOREIGN KEY(decided_by) REFERENCES auth_users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $now = date('Y-m-d H:i:s');
        $permission = $pdo->prepare(
            'INSERT INTO permissions(permission_key,module_key,action_key,description,is_sensitive,created_at) VALUES(?,?,?,?,?,?) ' .
            'ON DUPLICATE KEY UPDATE module_key=VALUES(module_key),action_key=VALUES(action_key),description=VALUES(description),is_sensitive=VALUES(is_sensitive)'
        );
        $permission->execute(['admin.crm_reconciliation.manage', 'administration', 'manage_crm_reconciliation', 'Review and record decisions for ambiguous or unlinked legacy CRM records.', 1, $now]);
        $adminId = (int) $pdo->query("SELECT id FROM roles WHERE role_key='admin'")->fetchColumn();
        $grant = $pdo->prepare('INSERT INTO role_permissions(role_id,permission_id,visibility_scope) SELECT ?,id,? FROM permissions WHERE permission_key=? ON DUPLICATE KEY UPDATE visibility_scope=VALUES(visibility_scope)');
        $grant->execute([$adminId, 'all', 'admin.crm_reconciliation.manage']);
    },
    'down' => static function (PDO $pdo): void {
        $pdo->exec('DROP TABLE IF EXISTS crm_reconciliation_cases');
        $pdo->exec('DROP TABLE IF EXISTS crm_interactions');
        $pdo->prepare('DELETE FROM permissions WHERE permission_key=?')->execute(['admin.crm_reconciliation.manage']);
        $columnExists = static function (string $table, string $column) use ($pdo): bool {
            $q = $pdo->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name=?');
            $q->execute([$table, $column]);
            return (int) $q->fetchColumn() > 0;
        };
        if ($columnExists('crm_locations', 'version')) $pdo->exec('ALTER TABLE crm_locations DROP COLUMN version');
        if ($columnExists('crm_contacts', 'version')) $pdo->exec('ALTER TABLE crm_contacts DROP COLUMN version');
    },
];
