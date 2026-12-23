<?php

declare(strict_types=1);

return [
    'description' => 'Add approved supplier-quote revisions, purchase orders and goods-receipt commitment tracking.',
    'up' => static function(PDO $pdo): void {
        $column=$pdo->query("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='vendor_quotes' AND column_name='revision_no'")->fetchColumn();
        if(!(int)$column)$pdo->exec('ALTER TABLE vendor_quotes ADD COLUMN revision_no INT NOT NULL DEFAULT 1 AFTER payload');
        $pdo->exec("CREATE TABLE IF NOT EXISTS supplier_quote_revisions (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, quote_id INT UNSIGNED NOT NULL, revision_no INT NOT NULL,
            payload LONGTEXT NOT NULL, total DECIMAL(15,2) NOT NULL, actor_id INT UNSIGNED NULL,
            note VARCHAR(1000) NOT NULL DEFAULT '', recorded_at DATETIME NOT NULL,
            UNIQUE KEY uq_supplier_quote_revision(quote_id,revision_no),
            CONSTRAINT fk_supplier_revision_quote FOREIGN KEY(quote_id) REFERENCES vendor_quotes(id) ON DELETE CASCADE,
            CONSTRAINT fk_supplier_revision_actor FOREIGN KEY(actor_id) REFERENCES auth_users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS supplier_quote_workflows (
            quote_id INT UNSIGNED PRIMARY KEY, revision_no INT NOT NULL, workflow_state VARCHAR(24) NOT NULL DEFAULT 'Draft',
            submitted_by INT UNSIGNED NULL, submitted_at DATETIME NULL, approved_by INT UNSIGNED NULL, approved_at DATETIME NULL,
            returned_by INT UNSIGNED NULL, returned_at DATETIME NULL, return_note VARCHAR(2000) NOT NULL DEFAULT '', version INT NOT NULL DEFAULT 1,
            CONSTRAINT fk_supplier_workflow_quote FOREIGN KEY(quote_id) REFERENCES vendor_quotes(id) ON DELETE CASCADE,
            CONSTRAINT fk_supplier_workflow_submitter FOREIGN KEY(submitted_by) REFERENCES auth_users(id) ON DELETE SET NULL,
            CONSTRAINT fk_supplier_workflow_approver FOREIGN KEY(approved_by) REFERENCES auth_users(id) ON DELETE SET NULL,
            CONSTRAINT fk_supplier_workflow_returner FOREIGN KEY(returned_by) REFERENCES auth_users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS supplier_quote_workflow_events (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, quote_id INT UNSIGNED NOT NULL, revision_no INT NOT NULL,
            from_state VARCHAR(24) NULL, to_state VARCHAR(24) NOT NULL, action_key VARCHAR(40) NOT NULL,
            note VARCHAR(2000) NOT NULL DEFAULT '', actor_id INT UNSIGNED NULL, recorded_at DATETIME NOT NULL,
            INDEX idx_supplier_workflow_event(quote_id,id),
            CONSTRAINT fk_supplier_event_quote FOREIGN KEY(quote_id) REFERENCES vendor_quotes(id) ON DELETE CASCADE,
            CONSTRAINT fk_supplier_event_actor FOREIGN KEY(actor_id) REFERENCES auth_users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("INSERT IGNORE INTO supplier_quote_revisions(quote_id,revision_no,payload,total,actor_id,note,recorded_at) SELECT id,revision_no,payload,total,created_by,'Legacy baseline preserved before governed procurement workflow',updated_at FROM vendor_quotes");
        $pdo->exec("INSERT IGNORE INTO supplier_quote_workflows(quote_id,revision_no,workflow_state,version) SELECT id,revision_no,'Draft',1 FROM vendor_quotes");

        $pdo->exec("CREATE TABLE IF NOT EXISTS purchase_orders (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, order_number VARCHAR(120) NOT NULL UNIQUE,
            source_quote_id INT UNSIGNED NOT NULL, source_revision_no INT NOT NULL, source_key VARCHAR(80) NULL UNIQUE,
            replaces_order_id BIGINT UNSIGNED NULL, revision_no INT NOT NULL DEFAULT 1, status VARCHAR(24) NOT NULL DEFAULT 'Draft',
            order_date DATE NOT NULL, expected_delivery_date DATE NULL, delivery_location TEXT NOT NULL, internal_notes TEXT NOT NULL,
            currency CHAR(3) NOT NULL, total DECIMAL(15,2) NOT NULL, snapshot_json LONGTEXT NOT NULL,
            created_by INT UNSIGNED NOT NULL, submitted_by INT UNSIGNED NULL, submitted_at DATETIME NULL,
            approved_by INT UNSIGNED NULL, approved_at DATETIME NULL, issued_by INT UNSIGNED NULL, issued_at DATETIME NULL,
            closed_by INT UNSIGNED NULL, closed_at DATETIME NULL, cancelled_by INT UNSIGNED NULL, cancelled_at DATETIME NULL,
            cancellation_reason VARCHAR(2000) NOT NULL DEFAULT '', version INT NOT NULL DEFAULT 1, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL,
            INDEX idx_purchase_order_status(status,order_date), INDEX idx_purchase_order_source(source_quote_id,source_revision_no),
            CONSTRAINT fk_purchase_order_source FOREIGN KEY(source_quote_id) REFERENCES vendor_quotes(id) ON DELETE RESTRICT,
            CONSTRAINT fk_purchase_order_replacement FOREIGN KEY(replaces_order_id) REFERENCES purchase_orders(id) ON DELETE RESTRICT,
            CONSTRAINT fk_purchase_order_creator FOREIGN KEY(created_by) REFERENCES auth_users(id) ON DELETE RESTRICT,
            CONSTRAINT fk_purchase_order_submitter FOREIGN KEY(submitted_by) REFERENCES auth_users(id) ON DELETE SET NULL,
            CONSTRAINT fk_purchase_order_approver FOREIGN KEY(approved_by) REFERENCES auth_users(id) ON DELETE SET NULL,
            CONSTRAINT fk_purchase_order_issuer FOREIGN KEY(issued_by) REFERENCES auth_users(id) ON DELETE SET NULL,
            CONSTRAINT fk_purchase_order_closer FOREIGN KEY(closed_by) REFERENCES auth_users(id) ON DELETE SET NULL,
            CONSTRAINT fk_purchase_order_canceller FOREIGN KEY(cancelled_by) REFERENCES auth_users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS purchase_order_revisions (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, order_id BIGINT UNSIGNED NOT NULL, revision_no INT NOT NULL,
            snapshot_json LONGTEXT NOT NULL, operational_json LONGTEXT NOT NULL, actor_id INT UNSIGNED NULL,
            note VARCHAR(2000) NOT NULL DEFAULT '', recorded_at DATETIME NOT NULL,
            UNIQUE KEY uq_purchase_order_revision(order_id,revision_no),
            CONSTRAINT fk_po_revision_order FOREIGN KEY(order_id) REFERENCES purchase_orders(id) ON DELETE CASCADE,
            CONSTRAINT fk_po_revision_actor FOREIGN KEY(actor_id) REFERENCES auth_users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS purchase_order_events (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, order_id BIGINT UNSIGNED NOT NULL, revision_no INT NOT NULL,
            from_status VARCHAR(24) NULL, to_status VARCHAR(24) NOT NULL, action_key VARCHAR(40) NOT NULL,
            note VARCHAR(2000) NOT NULL DEFAULT '', actor_id INT UNSIGNED NULL, recorded_at DATETIME NOT NULL,
            INDEX idx_purchase_order_event(order_id,id),
            CONSTRAINT fk_po_event_order FOREIGN KEY(order_id) REFERENCES purchase_orders(id) ON DELETE CASCADE,
            CONSTRAINT fk_po_event_actor FOREIGN KEY(actor_id) REFERENCES auth_users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS goods_receipts (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, receipt_number VARCHAR(120) NOT NULL UNIQUE,
            order_id BIGINT UNSIGNED NOT NULL, order_revision_no INT NOT NULL, received_date DATE NOT NULL,
            delivery_reference VARCHAR(200) NOT NULL, recipient VARCHAR(200) NOT NULL, notes TEXT NOT NULL,
            created_by INT UNSIGNED NOT NULL, created_at DATETIME NOT NULL,
            INDEX idx_goods_receipt_order(order_id,id),
            CONSTRAINT fk_goods_receipt_order FOREIGN KEY(order_id) REFERENCES purchase_orders(id) ON DELETE RESTRICT,
            CONSTRAINT fk_goods_receipt_creator FOREIGN KEY(created_by) REFERENCES auth_users(id) ON DELETE RESTRICT
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS goods_receipt_lines (
            receipt_id BIGINT UNSIGNED NOT NULL, line_no SMALLINT UNSIGNED NOT NULL, quantity DECIMAL(15,3) NOT NULL,
            PRIMARY KEY(receipt_id,line_no),
            CONSTRAINT fk_goods_receipt_line_receipt FOREIGN KEY(receipt_id) REFERENCES goods_receipts(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $now=date('Y-m-d H:i:s');
        $role=$pdo->prepare("INSERT INTO roles(role_key,name,description,system_role,active,created_at,updated_at) VALUES('procurement','Procurement','Prepares governed supplier quotations, purchase orders and goods receipts.',1,1,?,?) ON DUPLICATE KEY UPDATE name=VALUES(name),description=VALUES(description),active=1,updated_at=VALUES(updated_at)");$role->execute([$now,$now]);
        $permissions=[
            ['procurement.supplier_quotes.submit','procurement','submit_supplier_quotes','Submit and resubmit supplier quotations for approval.',1],
            ['procurement.supplier_quotes.approve','procurement','approve_supplier_quotes','Approve or return supplier quotation revisions.',1],
            ['procurement.orders.view','procurement','view_orders','View permitted purchase orders and goods receipts.',1],
            ['procurement.orders.create','procurement','create_orders','Create a purchase order from an approved supplier quotation revision.',1],
            ['procurement.orders.update','procurement','update_draft_orders','Update Draft purchase-order operational details.',1],
            ['procurement.orders.submit','procurement','submit_orders','Submit purchase orders for approval.',1],
            ['procurement.orders.approve','procurement','approve_orders','Approve or return purchase orders.',1],
            ['procurement.orders.issue','procurement','issue_orders','Issue approved purchase orders.',1],
            ['procurement.orders.deliver','procurement','record_deliveries','Record immutable partial or full goods receipts.',1],
            ['procurement.orders.close','procurement','close_orders','Close fully delivered purchase orders.',1],
            ['procurement.orders.cancel','procurement','cancel_orders','Cancel purchase orders with an audited reason.',1],
            ['procurement.orders.amend','procurement','amend_orders','Open an issued purchase order as a new governed revision.',1],
        ];$ins=$pdo->prepare('INSERT INTO permissions(permission_key,module_key,action_key,description,is_sensitive,created_at) VALUES(?,?,?,?,?,?) ON DUPLICATE KEY UPDATE description=VALUES(description),is_sensitive=VALUES(is_sensitive)');foreach($permissions as $x)$ins->execute([...$x,$now]);
        $roles=[];foreach($pdo->query('SELECT id,role_key FROM roles')->fetchAll() as $r)$roles[$r['role_key']]=(int)$r['id'];$grant=$pdo->prepare('INSERT INTO role_permissions(role_id,permission_id,visibility_scope) SELECT ?,id,? FROM permissions WHERE permission_key=? ON DUPLICATE KEY UPDATE visibility_scope=VALUES(visibility_scope)');
        foreach(array_column($permissions,0) as $key){$grant->execute([$roles['admin'],'all',$key]);if(isset($roles['accountant']))$grant->execute([$roles['accountant'],'all',$key]);}
        foreach(['procurement.supplier_quotes.submit','procurement.orders.view','procurement.orders.create','procurement.orders.update','procurement.orders.submit','procurement.orders.deliver'] as $key)$grant->execute([$roles['procurement'],'all',$key]);
        foreach([['purchase_order','Purchase order','PO-',1,5],['goods_receipt','Goods receipt','GRN-',1,5]] as [$key,$name,$prefix,$next,$padding]){$q=$pdo->prepare("INSERT INTO document_number_sequences(sequence_key,name,prefix,next_number,padding,suffix,reset_policy,active,version,created_at,updated_at) VALUES(?,?,?,?,?,'','none',1,1,?,?) ON DUPLICATE KEY UPDATE name=VALUES(name),updated_at=VALUES(updated_at)");$q->execute([$key,$name,$prefix,$next,$padding,$now,$now]);}
    },
    'down' => static function(PDO $pdo): void {
        foreach(['goods_receipt_lines','goods_receipts','purchase_order_events','purchase_order_revisions','purchase_orders','supplier_quote_workflow_events','supplier_quote_workflows','supplier_quote_revisions'] as $table)$pdo->exec("DROP TABLE IF EXISTS `{$table}`");
        $column=$pdo->query("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='vendor_quotes' AND column_name='revision_no'")->fetchColumn();if((int)$column)$pdo->exec('ALTER TABLE vendor_quotes DROP COLUMN revision_no');
        $pdo->exec("DELETE dn FROM document_numbers dn JOIN document_number_sequences ds ON ds.id=dn.sequence_id WHERE ds.sequence_key IN ('purchase_order','goods_receipt')");$pdo->exec("DELETE FROM document_number_sequences WHERE sequence_key IN ('purchase_order','goods_receipt')");
        $keys=['procurement.supplier_quotes.submit','procurement.supplier_quotes.approve','procurement.orders.view','procurement.orders.create','procurement.orders.update','procurement.orders.submit','procurement.orders.approve','procurement.orders.issue','procurement.orders.deliver','procurement.orders.close','procurement.orders.cancel','procurement.orders.amend'];$q=$pdo->prepare('DELETE FROM permissions WHERE permission_key=?');foreach($keys as $key)$q->execute([$key]);$pdo->exec("DELETE FROM roles WHERE role_key='procurement' AND NOT EXISTS (SELECT 1 FROM user_roles WHERE user_roles.role_id=roles.id)");
    },
];
