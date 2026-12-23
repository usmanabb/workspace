<?php
declare(strict_types=1);

return [
    'description'=>'Add AMC terms, organisation or asset coverage and linked renewals.',
    'up'=>static function(PDO $pdo): void {
        $pdo->exec("CREATE TABLE amc_contracts (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            organization_id BIGINT UNSIGNED NOT NULL,
            contract_reference VARCHAR(120) NOT NULL,
            title VARCHAR(180) NOT NULL,
            starts_on DATE NOT NULL, ends_on DATE NOT NULL, renewal_review_on DATE NULL,
            coverage_type VARCHAR(16) NOT NULL, service_scope TEXT NOT NULL, included_visits INT UNSIGNED NULL,
            status VARCHAR(16) NOT NULL DEFAULT 'Draft',
            predecessor_id BIGINT UNSIGNED NULL, successor_slot TINYINT NULL DEFAULT 1,
            created_by INT UNSIGNED NOT NULL, created_at DATETIME NOT NULL,
            confirmed_by INT UNSIGNED NULL, confirmed_at DATETIME NULL,
            cancelled_by INT UNSIGNED NULL, cancelled_at DATETIME NULL, cancellation_reason VARCHAR(500) NULL,
            version INT UNSIGNED NOT NULL DEFAULT 1,
            UNIQUE KEY uq_amc_org_term(organization_id,contract_reference,starts_on,successor_slot),
            UNIQUE KEY uq_amc_successor(predecessor_id,successor_slot),
            UNIQUE KEY uq_amc_id_org(id,organization_id),
            INDEX idx_amc_coverage(organization_id,status,starts_on,ends_on),
            FOREIGN KEY(organization_id) REFERENCES crm_organizations(id),
            FOREIGN KEY(predecessor_id,organization_id) REFERENCES amc_contracts(id,organization_id),
            FOREIGN KEY(created_by) REFERENCES auth_users(id),
            FOREIGN KEY(confirmed_by) REFERENCES auth_users(id),
            FOREIGN KEY(cancelled_by) REFERENCES auth_users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE amc_contract_assets (
            contract_id BIGINT UNSIGNED NOT NULL, asset_id BIGINT UNSIGNED NOT NULL, organization_id BIGINT UNSIGNED NOT NULL,
            PRIMARY KEY(contract_id,asset_id), INDEX idx_amc_asset(asset_id,contract_id),
            FOREIGN KEY(contract_id,organization_id) REFERENCES amc_contracts(id,organization_id),
            FOREIGN KEY(asset_id,organization_id) REFERENCES customer_assets(id,organization_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE amc_contract_events (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, contract_id BIGINT UNSIGNED NOT NULL,
            action_key VARCHAR(20) NOT NULL, note VARCHAR(500) NOT NULL, actor_id INT UNSIGNED NOT NULL, recorded_at DATETIME NOT NULL,
            INDEX idx_amc_event(contract_id,id),
            FOREIGN KEY(contract_id) REFERENCES amc_contracts(id),
            FOREIGN KEY(actor_id) REFERENCES auth_users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("INSERT INTO permissions(permission_key,module_key,action_key,description,is_sensitive,created_at)
            VALUES('operations.amc.manage','operations','manage_amc','Manage AMC terms, covered assets and renewals',1,NOW())");
        $id=(int)$pdo->lastInsertId();
        $pdo->prepare("INSERT INTO role_permissions(role_id,permission_id,visibility_scope)
            SELECT id,?,'all' FROM roles WHERE role_key='admin'")->execute([$id]);
    },
    'down'=>static function(PDO $pdo): void {
        if ((int)$pdo->query('SELECT COUNT(*) FROM amc_contracts')->fetchColumn()>0) {
            throw new RuntimeException('Preserve AMC contract records before rolling back.');
        }
        $pdo->exec('DROP TABLE amc_contract_events, amc_contract_assets, amc_contracts');
        $pdo->exec("DELETE FROM permissions WHERE permission_key='operations.amc.manage'");
    },
];
