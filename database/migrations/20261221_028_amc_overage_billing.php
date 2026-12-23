<?php
declare(strict_types=1);

return [
    'description'=>'Track customer-authorized billable visits and prevent double classification.',
    'up'=>static function(PDO $pdo): void {
        $pdo->exec("CREATE TABLE amc_overage_visits (
            item_id BIGINT UNSIGNED PRIMARY KEY, visit_id BIGINT UNSIGNED NOT NULL,
            active_slot TINYINT NULL DEFAULT 1,
            billing_basis VARCHAR(24) NOT NULL,
            evidence_note VARCHAR(500) NOT NULL, customer_authorization VARCHAR(500) NOT NULL,
            UNIQUE KEY uq_amc_active_overage(visit_id,active_slot),
            FOREIGN KEY(item_id) REFERENCES amc_billing_items(id),
            FOREIGN KEY(visit_id) REFERENCES service_visits(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    },
    'down'=>static function(PDO $pdo): void {
        if ((int)$pdo->query('SELECT COUNT(*) FROM amc_overage_visits')->fetchColumn()>0) {
            throw new RuntimeException('Preserve AMC overage records before rolling back.');
        }
        $pdo->exec('DROP TABLE amc_overage_visits');
    },
];
