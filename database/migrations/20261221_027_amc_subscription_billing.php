<?php
declare(strict_types=1);

return [
    'description'=>'Add reviewed AMC subscription schedules and source-linked invoice preparation.',
    'up'=>static function(PDO $pdo): void {
        $pdo->exec("CREATE TABLE amc_subscriptions (
            contract_id BIGINT UNSIGNED PRIMARY KEY,
            cadence_months TINYINT UNSIGNED NOT NULL,
            created_by INT UNSIGNED NOT NULL, created_at DATETIME NOT NULL,
            FOREIGN KEY(contract_id) REFERENCES amc_contracts(id),
            FOREIGN KEY(created_by) REFERENCES auth_users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE amc_billing_items (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            contract_id BIGINT UNSIGNED NOT NULL, kind VARCHAR(16) NOT NULL,
            period_no INT UNSIGNED NULL, starts_on DATE NULL, ends_on DATE NULL,
            source_order_id BIGINT UNSIGNED NULL, source_line_no INT UNSIGNED NULL,
            active_slot TINYINT NULL DEFAULT 1,
            release_reason VARCHAR(500) NULL, released_by INT UNSIGNED NULL, released_at DATETIME NULL,
            created_by INT UNSIGNED NOT NULL, created_at DATETIME NOT NULL,
            UNIQUE KEY uq_amc_billing_period(contract_id,period_no),
            UNIQUE KEY uq_amc_billing_line(source_order_id,source_line_no,active_slot),
            INDEX idx_amc_billing_contract(contract_id,kind,id),
            FOREIGN KEY(contract_id) REFERENCES amc_contracts(id),
            FOREIGN KEY(source_order_id) REFERENCES sales_orders(id),
            FOREIGN KEY(created_by) REFERENCES auth_users(id),
            FOREIGN KEY(released_by) REFERENCES auth_users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE amc_billing_invoices (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, item_id BIGINT UNSIGNED NOT NULL,
            invoice_id BIGINT UNSIGNED NOT NULL UNIQUE,
            approval_reference VARCHAR(500) NOT NULL,
            prepared_by INT UNSIGNED NOT NULL, prepared_at DATETIME NOT NULL,
            INDEX idx_amc_billing_history(item_id,id),
            FOREIGN KEY(item_id) REFERENCES amc_billing_items(id),
            FOREIGN KEY(invoice_id) REFERENCES customer_invoices(id),
            FOREIGN KEY(prepared_by) REFERENCES auth_users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("INSERT INTO permissions(permission_key,module_key,action_key,description,is_sensitive,created_at)
            VALUES('finance.amc.prepare','finance','prepare_amc_invoice','Review AMC billing and prepare draft invoices',1,NOW())");
        $pdo->prepare("INSERT INTO role_permissions(role_id,permission_id,visibility_scope)
            SELECT id,?,'all' FROM roles WHERE role_key='accountant'")->execute([(int)$pdo->lastInsertId()]);
    },
    'down'=>static function(PDO $pdo): void {
        if ((int)$pdo->query('SELECT COUNT(*) FROM amc_billing_items')->fetchColumn()>0) {
            throw new RuntimeException('Preserve AMC billing records before rolling back.');
        }
        $pdo->exec('DROP TABLE amc_billing_invoices, amc_billing_items, amc_subscriptions');
        $pdo->exec("DELETE FROM permissions WHERE permission_key='finance.amc.prepare'");
    },
];
