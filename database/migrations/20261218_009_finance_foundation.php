<?php

declare(strict_types=1);

return [
    'description' => 'Add approved Phase 4 currency, exchange-rate, VAT and finance-policy foundations.',
    'up' => static function (PDO $pdo): void {
        $pdo->exec("CREATE TABLE IF NOT EXISTS finance_currencies (
            code CHAR(3) PRIMARY KEY,
            name VARCHAR(100) NOT NULL,
            symbol VARCHAR(12) NOT NULL DEFAULT '',
            minor_units TINYINT UNSIGNED NOT NULL DEFAULT 2,
            is_base TINYINT NOT NULL DEFAULT 0,
            active TINYINT NOT NULL DEFAULT 1,
            version INT NOT NULL DEFAULT 1,
            created_by INT UNSIGNED NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            CONSTRAINT fk_finance_currency_creator FOREIGN KEY(created_by) REFERENCES auth_users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS finance_exchange_rates (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            base_currency CHAR(3) NOT NULL,
            quote_currency CHAR(3) NOT NULL,
            rate DECIMAL(20,10) NOT NULL,
            effective_date DATE NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'Draft',
            source_note VARCHAR(500) NOT NULL DEFAULT '',
            created_by INT UNSIGNED NOT NULL,
            approved_by INT UNSIGNED NULL,
            approved_at DATETIME NULL,
            version INT NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            UNIQUE KEY uq_finance_rate(base_currency,quote_currency,effective_date),
            INDEX idx_finance_rate_lookup(base_currency,quote_currency,status,effective_date),
            CONSTRAINT fk_finance_rate_base FOREIGN KEY(base_currency) REFERENCES finance_currencies(code) ON DELETE RESTRICT,
            CONSTRAINT fk_finance_rate_quote FOREIGN KEY(quote_currency) REFERENCES finance_currencies(code) ON DELETE RESTRICT,
            CONSTRAINT fk_finance_rate_creator FOREIGN KEY(created_by) REFERENCES auth_users(id) ON DELETE RESTRICT,
            CONSTRAINT fk_finance_rate_approver FOREIGN KEY(approved_by) REFERENCES auth_users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS finance_tax_codes (
            id SMALLINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            code VARCHAR(30) NOT NULL UNIQUE,
            name VARCHAR(100) NOT NULL,
            treatment VARCHAR(20) NOT NULL,
            rate DECIMAL(9,6) NOT NULL,
            valid_from DATE NOT NULL,
            valid_until DATE NULL,
            active TINYINT NOT NULL DEFAULT 1,
            version INT NOT NULL DEFAULT 1,
            created_by INT UNSIGNED NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            INDEX idx_finance_tax_valid(active,valid_from,valid_until),
            CONSTRAINT fk_finance_tax_creator FOREIGN KEY(created_by) REFERENCES auth_users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS finance_policy_events (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            entity_type VARCHAR(40) NOT NULL,
            entity_key VARCHAR(100) NOT NULL,
            action_key VARCHAR(40) NOT NULL,
            before_json LONGTEXT NULL,
            after_json LONGTEXT NULL,
            actor_id INT UNSIGNED NULL,
            recorded_at DATETIME NOT NULL,
            INDEX idx_finance_policy_event(entity_type,entity_key,id),
            CONSTRAINT fk_finance_policy_actor FOREIGN KEY(actor_id) REFERENCES auth_users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $now = date('Y-m-d H:i:s');
        $role = $pdo->prepare("INSERT INTO roles(role_key,name,description,system_role,active,created_at,updated_at) VALUES('accountant','Accountant','Controls approved finance master data and future financial documents.',1,1,?,?) ON DUPLICATE KEY UPDATE name=VALUES(name),description=VALUES(description),system_role=1,active=1,updated_at=VALUES(updated_at)");
        $role->execute([$now, $now]);
        $permissions = [
            ['finance.settings.view','finance','view_settings','View currencies, VAT codes and approved exchange rates.',1],
            ['finance.settings.manage','finance','manage_settings','Create and update Draft finance master data.',1],
            ['finance.rates.approve','finance','approve_rates','Approve and lock exchange rates for financial use.',1],
            ['finance.audit.view','finance','view_audit','View immutable finance-policy events.',1],
        ];
        $permission = $pdo->prepare('INSERT INTO permissions(permission_key,module_key,action_key,description,is_sensitive,created_at) VALUES(?,?,?,?,?,?) ON DUPLICATE KEY UPDATE module_key=VALUES(module_key),action_key=VALUES(action_key),description=VALUES(description),is_sensitive=VALUES(is_sensitive)');
        foreach ($permissions as [$key,$module,$action,$description,$sensitive]) {
            $permission->execute([$key,$module,$action,$description,$sensitive,$now]);
        }
        $roles = [];
        foreach ($pdo->query('SELECT id,role_key FROM roles')->fetchAll() as $row) $roles[$row['role_key']] = (int) $row['id'];
        $grant = $pdo->prepare('INSERT INTO role_permissions(role_id,permission_id,visibility_scope) SELECT ?,id,? FROM permissions WHERE permission_key=? ON DUPLICATE KEY UPDATE visibility_scope=VALUES(visibility_scope)');
        foreach (array_column($permissions,0) as $key) {
            $grant->execute([$roles['admin'],'all',$key]);
            $grant->execute([$roles['accountant'],'all',$key]);
        }

        // Approved policy master data only; no financial transactions or balances are created.
        $currency = $pdo->prepare('INSERT INTO finance_currencies(code,name,symbol,minor_units,is_base,active,version,created_by,created_at,updated_at) VALUES(?,?,?,?,?,1,1,NULL,?,?) ON DUPLICATE KEY UPDATE name=VALUES(name),symbol=VALUES(symbol),minor_units=VALUES(minor_units),is_base=VALUES(is_base),active=1,updated_at=VALUES(updated_at)');
        foreach ([['AED','UAE Dirham','AED',2,1],['USD','US Dollar','$',2,0],['EUR','Euro','EUR',2,0],['GBP','Pound Sterling','GBP',2,0]] as $row) $currency->execute([...$row,$now,$now]);
        $tax = $pdo->prepare('INSERT INTO finance_tax_codes(code,name,treatment,rate,valid_from,active,version,created_by,created_at,updated_at) VALUES(?,?,?,?,?,1,1,NULL,?,?) ON DUPLICATE KEY UPDATE name=VALUES(name),treatment=VALUES(treatment),rate=VALUES(rate),active=1,updated_at=VALUES(updated_at)');
        foreach ([['VAT5','Standard rate 5%','standard','5.000000'],['ZERO','Zero-rated 0%','zero','0.000000'],['EXEMPT','Exempt','exempt','0.000000'],['OUT','Out of scope','out_of_scope','0.000000']] as $row) $tax->execute([...$row,'2018-01-01',$now,$now]);
    },
    'down' => static function (PDO $pdo): void {
        $pdo->exec('DROP TABLE IF EXISTS finance_policy_events');
        $pdo->exec('DROP TABLE IF EXISTS finance_exchange_rates');
        $pdo->exec('DROP TABLE IF EXISTS finance_tax_codes');
        $pdo->exec('DROP TABLE IF EXISTS finance_currencies');
        $delete = $pdo->prepare('DELETE FROM permissions WHERE permission_key=?');
        foreach (['finance.settings.view','finance.settings.manage','finance.rates.approve','finance.audit.view'] as $key) $delete->execute([$key]);
        $pdo->exec("DELETE FROM roles WHERE role_key='accountant' AND NOT EXISTS (SELECT 1 FROM user_roles WHERE user_roles.role_id=roles.id)");
    },
];
