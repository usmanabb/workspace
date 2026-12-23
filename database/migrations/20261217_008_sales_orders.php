<?php

declare(strict_types=1);

return [
    'description' => 'Add immutable sales orders generated from accepted approved quotation revisions.',
    'up' => static function(PDO $pdo): void {
        $pdo->exec("CREATE TABLE IF NOT EXISTS sales_orders (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            order_number VARCHAR(120) NOT NULL UNIQUE,
            source_quote_id INT UNSIGNED NOT NULL,
            source_revision_no INT NOT NULL,
            source_key VARCHAR(80) NULL UNIQUE,
            replaces_order_id BIGINT UNSIGNED NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'Draft',
            order_date DATE NOT NULL,
            expected_delivery_date DATE NULL,
            customer_po_reference VARCHAR(200) NOT NULL DEFAULT '',
            internal_notes TEXT NOT NULL,
            currency CHAR(3) NOT NULL,
            total DECIMAL(15,2) NOT NULL,
            snapshot_json LONGTEXT NOT NULL,
            created_by INT UNSIGNED NOT NULL,
            assigned_to INT UNSIGNED NULL,
            team_id SMALLINT UNSIGNED NULL,
            confirmed_by INT UNSIGNED NULL,
            confirmed_at DATETIME NULL,
            started_by INT UNSIGNED NULL,
            started_at DATETIME NULL,
            completed_by INT UNSIGNED NULL,
            completed_at DATETIME NULL,
            cancelled_by INT UNSIGNED NULL,
            cancelled_at DATETIME NULL,
            cancellation_reason VARCHAR(2000) NOT NULL DEFAULT '',
            version INT NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            INDEX idx_sales_order_status(status,order_date),
            INDEX idx_sales_order_quote(source_quote_id,source_revision_no),
            INDEX idx_sales_order_assignment(assigned_to,team_id),
            CONSTRAINT fk_sales_order_quote FOREIGN KEY(source_quote_id) REFERENCES quotations(id) ON DELETE RESTRICT,
            CONSTRAINT fk_sales_order_replacement FOREIGN KEY(replaces_order_id) REFERENCES sales_orders(id) ON DELETE RESTRICT,
            CONSTRAINT fk_sales_order_creator FOREIGN KEY(created_by) REFERENCES auth_users(id) ON DELETE RESTRICT,
            CONSTRAINT fk_sales_order_assignee FOREIGN KEY(assigned_to) REFERENCES auth_users(id) ON DELETE SET NULL,
            CONSTRAINT fk_sales_order_team FOREIGN KEY(team_id) REFERENCES teams(id) ON DELETE SET NULL,
            CONSTRAINT fk_sales_order_confirmer FOREIGN KEY(confirmed_by) REFERENCES auth_users(id) ON DELETE SET NULL,
            CONSTRAINT fk_sales_order_starter FOREIGN KEY(started_by) REFERENCES auth_users(id) ON DELETE SET NULL,
            CONSTRAINT fk_sales_order_completer FOREIGN KEY(completed_by) REFERENCES auth_users(id) ON DELETE SET NULL,
            CONSTRAINT fk_sales_order_canceller FOREIGN KEY(cancelled_by) REFERENCES auth_users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS sales_order_events (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            order_id BIGINT UNSIGNED NOT NULL,
            from_status VARCHAR(20) NULL,
            to_status VARCHAR(20) NOT NULL,
            action_key VARCHAR(40) NOT NULL,
            note VARCHAR(2000) NOT NULL DEFAULT '',
            actor_id INT UNSIGNED NULL,
            recorded_at DATETIME NOT NULL,
            INDEX idx_sales_order_event(order_id,id),
            CONSTRAINT fk_sales_order_event_order FOREIGN KEY(order_id) REFERENCES sales_orders(id) ON DELETE CASCADE,
            CONSTRAINT fk_sales_order_event_actor FOREIGN KEY(actor_id) REFERENCES auth_users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $now=date('Y-m-d H:i:s');
        $sequence=$pdo->prepare("INSERT INTO document_number_sequences(sequence_key,name,prefix,next_number,padding,suffix,reset_policy,active,version,created_at,updated_at) VALUES('sales_order','Sales order','SO-',1,5,'','none',1,1,?,?) ON DUPLICATE KEY UPDATE name=VALUES(name),updated_at=VALUES(updated_at)");$sequence->execute([$now,$now]);
        $permissions=[
            ['sales.orders.view','sales','view_orders','View permitted sales orders.',0],
            ['sales.orders.create','sales','create_orders','Create a sales order from an accepted approved quotation revision.',1],
            ['sales.orders.update','sales','update_draft_orders','Update Draft sales-order operational details.',1],
            ['sales.orders.control','sales','control_orders','Confirm, start and complete sales orders.',1],
            ['sales.orders.cancel','sales','cancel_orders','Cancel sales orders and release their source revision for replacement.',1],
        ];$permission=$pdo->prepare('INSERT INTO permissions(permission_key,module_key,action_key,description,is_sensitive,created_at) VALUES(?,?,?,?,?,?) ON DUPLICATE KEY UPDATE module_key=VALUES(module_key),action_key=VALUES(action_key),description=VALUES(description),is_sensitive=VALUES(is_sensitive)');foreach($permissions as [$key,$module,$action,$description,$sensitive])$permission->execute([$key,$module,$action,$description,$sensitive,$now]);$roles=[];foreach($pdo->query('SELECT id,role_key FROM roles')->fetchAll() as $r)$roles[$r['role_key']]=(int)$r['id'];$grant=$pdo->prepare('INSERT INTO role_permissions(role_id,permission_id,visibility_scope) SELECT ?,id,? FROM permissions WHERE permission_key=? ON DUPLICATE KEY UPDATE visibility_scope=VALUES(visibility_scope)');foreach(array_column($permissions,0) as $key)$grant->execute([$roles['admin'],'all',$key]);foreach(['sales.orders.view','sales.orders.create','sales.orders.update'] as $key)$grant->execute([$roles['sales'],'team',$key]);foreach(['sales.orders.view','sales.orders.create','sales.orders.update'] as $key)$grant->execute([$roles['legacy_staff'],'own',$key]);
    },
    'down' => static function(PDO $pdo): void {
        $pdo->exec('DROP TABLE IF EXISTS sales_order_events');$pdo->exec('DROP TABLE IF EXISTS sales_orders');$pdo->exec("DELETE dn FROM document_numbers dn JOIN document_number_sequences ds ON ds.id=dn.sequence_id WHERE ds.sequence_key='sales_order'");$pdo->exec("DELETE FROM document_number_sequences WHERE sequence_key='sales_order'");$delete=$pdo->prepare('DELETE FROM permissions WHERE permission_key=?');foreach(['sales.orders.view','sales.orders.create','sales.orders.update','sales.orders.control','sales.orders.cancel'] as $key)$delete->execute([$key]);
    },
];
