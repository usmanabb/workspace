<?php
declare(strict_types=1);
return [
    'description'=>'Add governed customer receipts, allocations, unapplied credit, reversals and retained PDFs.',
    'up'=>static function(PDO $pdo):void{
        $exists=(int)$pdo->query("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='customer_invoices' AND column_name='customer_key'")->fetchColumn();if(!$exists)$pdo->exec("ALTER TABLE customer_invoices ADD COLUMN customer_key CHAR(64) NOT NULL DEFAULT '' AFTER draft_reference, ADD INDEX idx_customer_invoice_customer(customer_key,currency,status)");
        $pdo->exec("CREATE TABLE IF NOT EXISTS customer_receipts (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, receipt_number VARCHAR(120) NULL UNIQUE, draft_reference VARCHAR(80) NOT NULL UNIQUE,
            customer_key CHAR(64) NOT NULL, customer_name VARCHAR(200) NOT NULL, currency CHAR(3) NOT NULL,
            payment_method VARCHAR(30) NOT NULL, amount DECIMAL(15,2) NOT NULL, receipt_date DATE NOT NULL,
            external_reference VARCHAR(200) NOT NULL, notes TEXT NOT NULL, status VARCHAR(20) NOT NULL DEFAULT 'Draft',
            assigned_to INT UNSIGNED NULL, team_id SMALLINT UNSIGNED NULL, created_by INT UNSIGNED NOT NULL,
            posted_by INT UNSIGNED NULL, posted_at DATETIME NULL, reversed_by INT UNSIGNED NULL, reversed_at DATETIME NULL,
            reversal_reason VARCHAR(2000) NOT NULL DEFAULT '', version INT NOT NULL DEFAULT 1, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL,
            INDEX idx_customer_receipt_customer(customer_key,currency,status), INDEX idx_customer_receipt_date(status,receipt_date),
            CONSTRAINT fk_customer_receipt_assignee FOREIGN KEY(assigned_to) REFERENCES auth_users(id) ON DELETE SET NULL,
            CONSTRAINT fk_customer_receipt_team FOREIGN KEY(team_id) REFERENCES teams(id) ON DELETE SET NULL,
            CONSTRAINT fk_customer_receipt_creator FOREIGN KEY(created_by) REFERENCES auth_users(id) ON DELETE RESTRICT,
            CONSTRAINT fk_customer_receipt_poster FOREIGN KEY(posted_by) REFERENCES auth_users(id) ON DELETE SET NULL,
            CONSTRAINT fk_customer_receipt_reverser FOREIGN KEY(reversed_by) REFERENCES auth_users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS customer_receipt_allocations (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, receipt_id BIGINT UNSIGNED NOT NULL, invoice_id BIGINT UNSIGNED NOT NULL,
            amount DECIMAL(15,2) NOT NULL, allocated_by INT UNSIGNED NOT NULL, allocated_at DATETIME NOT NULL,
            INDEX idx_receipt_invoice(receipt_id,invoice_id), INDEX idx_receipt_allocation_invoice(invoice_id,id),
            CONSTRAINT fk_receipt_allocation_receipt FOREIGN KEY(receipt_id) REFERENCES customer_receipts(id) ON DELETE RESTRICT,
            CONSTRAINT fk_receipt_allocation_invoice FOREIGN KEY(invoice_id) REFERENCES customer_invoices(id) ON DELETE RESTRICT,
            CONSTRAINT fk_receipt_allocation_actor FOREIGN KEY(allocated_by) REFERENCES auth_users(id) ON DELETE RESTRICT
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS customer_receipt_allocation_releases (
            allocation_id BIGINT UNSIGNED PRIMARY KEY, released_by INT UNSIGNED NULL, released_at DATETIME NOT NULL, reason VARCHAR(2000) NOT NULL,
            CONSTRAINT fk_allocation_release_allocation FOREIGN KEY(allocation_id) REFERENCES customer_receipt_allocations(id) ON DELETE RESTRICT,
            CONSTRAINT fk_allocation_release_actor FOREIGN KEY(released_by) REFERENCES auth_users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS customer_receipt_events (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, receipt_id BIGINT UNSIGNED NOT NULL, from_status VARCHAR(20) NULL, to_status VARCHAR(20) NOT NULL,
            action_key VARCHAR(40) NOT NULL, note VARCHAR(2000) NOT NULL DEFAULT '', actor_id INT UNSIGNED NULL, recorded_at DATETIME NOT NULL,
            INDEX idx_customer_receipt_event(receipt_id,id), CONSTRAINT fk_customer_receipt_event_receipt FOREIGN KEY(receipt_id) REFERENCES customer_receipts(id) ON DELETE CASCADE,
            CONSTRAINT fk_customer_receipt_event_actor FOREIGN KEY(actor_id) REFERENCES auth_users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS customer_receipt_pdfs (
            receipt_id BIGINT UNSIGNED PRIMARY KEY, verification_code VARCHAR(64) NOT NULL UNIQUE, sha256 CHAR(64) NOT NULL, byte_size INT UNSIGNED NOT NULL,
            pdf_blob LONGBLOB NOT NULL, generated_by INT UNSIGNED NULL, generated_at DATETIME NOT NULL,
            CONSTRAINT fk_customer_receipt_pdf_receipt FOREIGN KEY(receipt_id) REFERENCES customer_receipts(id) ON DELETE CASCADE,
            CONSTRAINT fk_customer_receipt_pdf_actor FOREIGN KEY(generated_by) REFERENCES auth_users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $now=date('Y-m-d H:i:s');$q=$pdo->prepare("INSERT INTO document_number_sequences(sequence_key,name,prefix,next_number,padding,suffix,reset_policy,active,version,created_at,updated_at) VALUES('customer_receipt','Customer receipt','RCT-',1,5,'','none',1,1,?,?) ON DUPLICATE KEY UPDATE name=VALUES(name),updated_at=VALUES(updated_at)");$q->execute([$now,$now]);$permissions=[
            ['finance.receipts.view','finance','view_receipts','View permitted customer receipts and allocations.',1],
            ['finance.receipts.create','finance','create_receipts','Create Draft customer receipts.',1],
            ['finance.receipts.post','finance','post_receipts','Post customer receipts and initial allocations.',1],
            ['finance.receipts.allocate','finance','allocate_receipts','Allocate posted unapplied customer credit.',1],
            ['finance.receipts.reverse','finance','reverse_receipts','Reverse posted receipts with a reason.',1],
        ];$ins=$pdo->prepare('INSERT INTO permissions(permission_key,module_key,action_key,description,is_sensitive,created_at) VALUES(?,?,?,?,?,?) ON DUPLICATE KEY UPDATE description=VALUES(description),is_sensitive=VALUES(is_sensitive)');foreach($permissions as $x)$ins->execute([...$x,$now]);$roles=[];foreach($pdo->query('SELECT id,role_key FROM roles')->fetchAll() as $r)$roles[$r['role_key']]=(int)$r['id'];$grant=$pdo->prepare('INSERT INTO role_permissions(role_id,permission_id,visibility_scope) SELECT ?,id,? FROM permissions WHERE permission_key=? ON DUPLICATE KEY UPDATE visibility_scope=VALUES(visibility_scope)');foreach(array_column($permissions,0) as $key){$grant->execute([$roles['admin'],'all',$key]);$grant->execute([$roles['accountant'],'all',$key]);}$grant->execute([$roles['sales'],'team','finance.receipts.view']);
    },
    'down'=>static function(PDO $pdo):void{
        foreach(['customer_receipt_pdfs','customer_receipt_events','customer_receipt_allocation_releases','customer_receipt_allocations','customer_receipts'] as $table)$pdo->exec("DROP TABLE IF EXISTS `{$table}`");$exists=(int)$pdo->query("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='customer_invoices' AND column_name='customer_key'")->fetchColumn();if($exists)$pdo->exec('ALTER TABLE customer_invoices DROP INDEX idx_customer_invoice_customer, DROP COLUMN customer_key');$pdo->exec("DELETE dn FROM document_numbers dn JOIN document_number_sequences ds ON ds.id=dn.sequence_id WHERE ds.sequence_key='customer_receipt'");$pdo->exec("DELETE FROM document_number_sequences WHERE sequence_key='customer_receipt'");$q=$pdo->prepare('DELETE FROM permissions WHERE permission_key=?');foreach(['finance.receipts.view','finance.receipts.create','finance.receipts.post','finance.receipts.allocate','finance.receipts.reverse'] as $key)$q->execute([$key]);
    },
];
