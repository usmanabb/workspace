<?php
declare(strict_types=1);

return [
    'description'=>'Add confirmed AMC calendars, ticket SLA clocks and escalation audit records.',
    'up'=>static function(PDO $pdo): void {
        $pdo->exec("CREATE TABLE service_sla_policies (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            contract_id BIGINT UNSIGNED NOT NULL, policy_json LONGTEXT NOT NULL,
            created_by INT UNSIGNED NOT NULL, created_at DATETIME NOT NULL,
            INDEX idx_sla_contract(contract_id,id),
            FOREIGN KEY(contract_id) REFERENCES amc_contracts(id),
            FOREIGN KEY(created_by) REFERENCES auth_users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE service_sla_tickets (
            ticket_id BIGINT UNSIGNED PRIMARY KEY, policy_id BIGINT UNSIGNED NOT NULL,
            asset_id BIGINT UNSIGNED NULL, applied_by INT UNSIGNED NOT NULL, applied_at DATETIME NOT NULL,
            original_response_due DATETIME NOT NULL, original_resolution_due DATETIME NOT NULL,
            paused_at DATETIME NULL, remaining_seconds INT UNSIGNED NULL,
            FOREIGN KEY(ticket_id) REFERENCES service_tickets(id),
            FOREIGN KEY(policy_id) REFERENCES service_sla_policies(id),
            FOREIGN KEY(asset_id) REFERENCES customer_assets(id),
            FOREIGN KEY(applied_by) REFERENCES auth_users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE service_sla_alerts (
            ticket_id BIGINT UNSIGNED NOT NULL, target VARCHAR(16) NOT NULL,
            due_at DATETIME NOT NULL, processed_at DATETIME NOT NULL, recipients_json TEXT NOT NULL,
            PRIMARY KEY(ticket_id,target), FOREIGN KEY(ticket_id) REFERENCES service_sla_tickets(ticket_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    },
    'down'=>static function(PDO $pdo): void {
        if ((int)$pdo->query('SELECT COUNT(*) FROM service_sla_policies')->fetchColumn()>0) {
            throw new RuntimeException('Preserve SLA policies and history before rolling back.');
        }
        $pdo->exec('DROP TABLE service_sla_alerts, service_sla_tickets, service_sla_policies');
    },
];
