<?php

declare(strict_types=1);

return [
    'description' => 'Add controlled catalogue, sales price lists and concurrency-safe document numbering.',
    'up' => static function (PDO $pdo): void {
        $pdo->exec("CREATE TABLE IF NOT EXISTS catalog_categories (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            parent_id INT UNSIGNED NULL,
            name VARCHAR(120) NOT NULL UNIQUE,
            description VARCHAR(1000) NOT NULL DEFAULT '',
            active TINYINT NOT NULL DEFAULT 1,
            sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 100,
            created_by INT UNSIGNED NOT NULL,
            version INT NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            INDEX idx_catalog_category_parent(parent_id,active,sort_order),
            CONSTRAINT fk_catalog_category_parent FOREIGN KEY(parent_id) REFERENCES catalog_categories(id) ON DELETE RESTRICT
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS catalog_items (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            category_id INT UNSIGNED NULL,
            item_type VARCHAR(20) NOT NULL,
            item_code VARCHAR(80) NOT NULL UNIQUE,
            name VARCHAR(200) NOT NULL,
            description TEXT NOT NULL,
            unit VARCHAR(30) NOT NULL DEFAULT 'each',
            default_cost DECIMAL(15,2) NULL,
            taxable TINYINT NOT NULL DEFAULT 1,
            active TINYINT NOT NULL DEFAULT 1,
            created_by INT UNSIGNED NOT NULL,
            version INT NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            INDEX idx_catalog_item_category(category_id,active,item_type),
            INDEX idx_catalog_item_name(name),
            CONSTRAINT fk_catalog_item_category FOREIGN KEY(category_id) REFERENCES catalog_categories(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS sales_price_lists (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            code VARCHAR(40) NOT NULL UNIQUE,
            name VARCHAR(120) NOT NULL,
            currency CHAR(3) NOT NULL,
            valid_from DATE NULL,
            valid_until DATE NULL,
            is_default TINYINT NOT NULL DEFAULT 0,
            active TINYINT NOT NULL DEFAULT 1,
            created_by INT UNSIGNED NOT NULL,
            version INT NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            INDEX idx_price_list_currency(currency,active,is_default)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS sales_price_list_items (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            price_list_id INT UNSIGNED NOT NULL,
            catalog_item_id BIGINT UNSIGNED NOT NULL,
            unit_price DECIMAL(15,2) NOT NULL,
            min_quantity DECIMAL(12,3) NOT NULL DEFAULT 1.000,
            active TINYINT NOT NULL DEFAULT 1,
            version INT NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            UNIQUE KEY uq_price_list_item_tier(price_list_id,catalog_item_id,min_quantity),
            INDEX idx_price_item_catalog(catalog_item_id,price_list_id),
            CONSTRAINT fk_price_item_list FOREIGN KEY(price_list_id) REFERENCES sales_price_lists(id) ON DELETE CASCADE,
            CONSTRAINT fk_price_item_catalog FOREIGN KEY(catalog_item_id) REFERENCES catalog_items(id) ON DELETE RESTRICT
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS document_number_sequences (
            id SMALLINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            sequence_key VARCHAR(50) NOT NULL UNIQUE,
            name VARCHAR(100) NOT NULL,
            prefix VARCHAR(40) NOT NULL DEFAULT '',
            next_number BIGINT UNSIGNED NOT NULL DEFAULT 1,
            padding TINYINT UNSIGNED NOT NULL DEFAULT 5,
            suffix VARCHAR(40) NOT NULL DEFAULT '',
            reset_policy VARCHAR(10) NOT NULL DEFAULT 'none',
            last_reset_key VARCHAR(10) NULL,
            active TINYINT NOT NULL DEFAULT 1,
            version INT NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS document_numbers (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            sequence_id SMALLINT UNSIGNED NOT NULL,
            document_number VARCHAR(120) NOT NULL UNIQUE,
            document_type VARCHAR(40) NOT NULL,
            document_id BIGINT UNSIGNED NULL,
            reserved_by INT UNSIGNED NOT NULL,
            reserved_at DATETIME NOT NULL,
            committed_at DATETIME NULL,
            voided_at DATETIME NULL,
            INDEX idx_document_number_link(document_type,document_id),
            CONSTRAINT fk_document_number_sequence FOREIGN KEY(sequence_id) REFERENCES document_number_sequences(id) ON DELETE RESTRICT,
            CONSTRAINT fk_document_number_user FOREIGN KEY(reserved_by) REFERENCES auth_users(id) ON DELETE RESTRICT
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $max = 0;
        foreach ($pdo->query('SELECT number FROM quotations')->fetchAll(PDO::FETCH_COLUMN) as $number) {
            if (preg_match('/^#S([0-9]+)$/', (string) $number, $match)) $max = max($max, (int) $match[1]);
        }
        $now = date('Y-m-d H:i:s');
        $sequence = $pdo->prepare("INSERT INTO document_number_sequences(sequence_key,name,prefix,next_number,padding,suffix,reset_policy,active,version,created_at,updated_at) VALUES('customer_quotation','Customer quotation','#S',?,5,'','none',1,1,?,?) ON DUPLICATE KEY UPDATE name=VALUES(name),updated_at=VALUES(updated_at)");
        $sequence->execute([$max + 1, $now, $now]);

        $permissions = [
            ['catalog.items.view','catalogue','view_items','View active product and service catalogue records.',0],
            ['catalog.items.create','catalogue','create_items','Create product and service catalogue records.',1],
            ['catalog.items.update','catalogue','update_items','Update product and service catalogue records.',1],
            ['catalog.categories.manage','catalogue','manage_categories','Create and maintain catalogue categories.',1],
            ['catalog.prices.view','catalogue','view_prices','View sales price lists and current selling prices.',0],
            ['catalog.prices.manage','catalogue','manage_prices','Create and maintain sales price lists.',1],
            ['admin.number_sequences.manage','administration','manage_number_sequences','Configure automatic document-number sequences.',1],
        ];
        $permission=$pdo->prepare('INSERT INTO permissions(permission_key,module_key,action_key,description,is_sensitive,created_at) VALUES(?,?,?,?,?,?) ON DUPLICATE KEY UPDATE module_key=VALUES(module_key),action_key=VALUES(action_key),description=VALUES(description),is_sensitive=VALUES(is_sensitive)');
        foreach($permissions as [$key,$module,$action,$description,$sensitive])$permission->execute([$key,$module,$action,$description,$sensitive,$now]);
        $roleIds=[];foreach($pdo->query('SELECT id,role_key FROM roles')->fetchAll() as $row)$roleIds[$row['role_key']]=(int)$row['id'];
        $grant=$pdo->prepare('INSERT INTO role_permissions(role_id,permission_id,visibility_scope) SELECT ?,id,? FROM permissions WHERE permission_key=? ON DUPLICATE KEY UPDATE visibility_scope=VALUES(visibility_scope)');
        foreach(array_column($permissions,0) as $key)$grant->execute([$roleIds['admin'],'all',$key]);
        foreach(['catalog.items.view','catalog.prices.view'] as $key){$grant->execute([$roleIds['sales'],'all',$key]);$grant->execute([$roleIds['legacy_staff'],'all',$key]);}
    },
    'down' => static function (PDO $pdo): void {
        $pdo->exec('DROP TABLE IF EXISTS document_numbers');
        $pdo->exec('DROP TABLE IF EXISTS document_number_sequences');
        $pdo->exec('DROP TABLE IF EXISTS sales_price_list_items');
        $pdo->exec('DROP TABLE IF EXISTS sales_price_lists');
        $pdo->exec('DROP TABLE IF EXISTS catalog_items');
        $pdo->exec('DROP TABLE IF EXISTS catalog_categories');
        $keys=['catalog.items.view','catalog.items.create','catalog.items.update','catalog.categories.manage','catalog.prices.view','catalog.prices.manage','admin.number_sequences.manage'];$delete=$pdo->prepare('DELETE FROM permissions WHERE permission_key=?');foreach($keys as $key)$delete->execute([$key]);
    },
];
