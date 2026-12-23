<?php
declare(strict_types=1);

return [
    'description'=>'Record and reverse completed visits used against an AMC term allowance.',
    'up'=>static function(PDO $pdo): void {
        $pdo->exec("CREATE TABLE amc_visit_usage (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            contract_id BIGINT UNSIGNED NOT NULL,
            visit_id BIGINT UNSIGNED NOT NULL,
            asset_id BIGINT UNSIGNED NULL,
            active_slot TINYINT NULL DEFAULT 1,
            evidence_note VARCHAR(500) NOT NULL,
            recorded_by INT UNSIGNED NOT NULL, recorded_at DATETIME NOT NULL,
            reversed_by INT UNSIGNED NULL, reversed_at DATETIME NULL, reversal_reason VARCHAR(500) NULL,
            UNIQUE KEY uq_amc_active_visit(visit_id,active_slot),
            INDEX idx_amc_usage_term(contract_id,active_slot,id),
            FOREIGN KEY(contract_id) REFERENCES amc_contracts(id),
            FOREIGN KEY(visit_id) REFERENCES service_visits(id),
            FOREIGN KEY(contract_id,asset_id) REFERENCES amc_contract_assets(contract_id,asset_id),
            FOREIGN KEY(recorded_by) REFERENCES auth_users(id),
            FOREIGN KEY(reversed_by) REFERENCES auth_users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    },
    'down'=>static function(PDO $pdo): void {
        if ((int)$pdo->query('SELECT COUNT(*) FROM amc_visit_usage')->fetchColumn()>0) {
            throw new RuntimeException('Preserve the AMC usage history before rolling back.');
        }
        $pdo->exec('DROP TABLE amc_visit_usage');
    },
];
