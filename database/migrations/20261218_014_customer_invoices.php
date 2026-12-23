<?php
declare(strict_types=1);
return [
    'description'=>'Add governed sales-order invoices, immutable issued PDFs and full tax-credit-note corrections.',
    'up'=>static function(PDO $pdo):void{
        $pdo->exec("CREATE TABLE IF NOT EXISTS customer_invoices (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, invoice_number VARCHAR(120) NULL UNIQUE, draft_reference VARCHAR(80) NOT NULL UNIQUE,
            order_id BIGINT UNSIGNED NOT NULL, order_revision_no INT NOT NULL, invoice_type VARCHAR(20) NOT NULL, status VARCHAR(20) NOT NULL DEFAULT 'Draft',
            supply_date DATE NOT NULL, issue_date DATE NULL, due_date DATE NOT NULL, currency CHAR(3) NOT NULL,
            exchange_rate_to_aed DECIMAL(20,10) NOT NULL, net_amount DECIMAL(15,2) NOT NULL, tax_amount DECIMAL(15,2) NOT NULL, total_amount DECIMAL(15,2) NOT NULL,
            net_aed DECIMAL(15,2) NOT NULL, tax_aed DECIMAL(15,2) NOT NULL, total_aed DECIMAL(15,2) NOT NULL,
            snapshot_json LONGTEXT NOT NULL, compliance_override_reason VARCHAR(2000) NOT NULL DEFAULT '',
            created_by INT UNSIGNED NOT NULL, submitted_by INT UNSIGNED NULL, submitted_at DATETIME NULL,
            issued_by INT UNSIGNED NULL, issued_at DATETIME NULL, returned_by INT UNSIGNED NULL, returned_at DATETIME NULL,
            return_note VARCHAR(2000) NOT NULL DEFAULT '', abandoned_by INT UNSIGNED NULL, abandoned_at DATETIME NULL, abandonment_reason VARCHAR(2000) NOT NULL DEFAULT '',
            version INT NOT NULL DEFAULT 1, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL,
            INDEX idx_customer_invoice_order(order_id,status), INDEX idx_customer_invoice_due(status,due_date),
            CONSTRAINT fk_customer_invoice_order FOREIGN KEY(order_id) REFERENCES sales_orders(id) ON DELETE RESTRICT,
            CONSTRAINT fk_customer_invoice_creator FOREIGN KEY(created_by) REFERENCES auth_users(id) ON DELETE RESTRICT,
            CONSTRAINT fk_customer_invoice_submitter FOREIGN KEY(submitted_by) REFERENCES auth_users(id) ON DELETE SET NULL,
            CONSTRAINT fk_customer_invoice_issuer FOREIGN KEY(issued_by) REFERENCES auth_users(id) ON DELETE SET NULL,
            CONSTRAINT fk_customer_invoice_returner FOREIGN KEY(returned_by) REFERENCES auth_users(id) ON DELETE SET NULL,
            CONSTRAINT fk_customer_invoice_abandoner FOREIGN KEY(abandoned_by) REFERENCES auth_users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS customer_invoice_lines (
            invoice_id BIGINT UNSIGNED NOT NULL, line_no SMALLINT UNSIGNED NOT NULL, source_order_line_no SMALLINT UNSIGNED NOT NULL,
            part_number VARCHAR(200) NOT NULL DEFAULT '', description TEXT NOT NULL, quantity DECIMAL(15,3) NOT NULL, unit_price DECIMAL(15,6) NOT NULL,
            discount_amount DECIMAL(15,2) NOT NULL, tax_code_id SMALLINT UNSIGNED NOT NULL, tax_rate DECIMAL(9,6) NOT NULL,
            net_amount DECIMAL(15,2) NOT NULL, tax_amount DECIMAL(15,2) NOT NULL, total_amount DECIMAL(15,2) NOT NULL,
            net_aed DECIMAL(15,2) NOT NULL, tax_aed DECIMAL(15,2) NOT NULL, total_aed DECIMAL(15,2) NOT NULL,
            PRIMARY KEY(invoice_id,line_no), INDEX idx_customer_invoice_source(invoice_id,source_order_line_no),
            CONSTRAINT fk_customer_invoice_line_invoice FOREIGN KEY(invoice_id) REFERENCES customer_invoices(id) ON DELETE CASCADE,
            CONSTRAINT fk_customer_invoice_line_tax FOREIGN KEY(tax_code_id) REFERENCES finance_tax_codes(id) ON DELETE RESTRICT
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS customer_invoice_events (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, invoice_id BIGINT UNSIGNED NOT NULL, from_status VARCHAR(20) NULL, to_status VARCHAR(20) NOT NULL,
            action_key VARCHAR(40) NOT NULL, note VARCHAR(2000) NOT NULL DEFAULT '', actor_id INT UNSIGNED NULL, recorded_at DATETIME NOT NULL,
            INDEX idx_customer_invoice_event(invoice_id,id), CONSTRAINT fk_customer_invoice_event_invoice FOREIGN KEY(invoice_id) REFERENCES customer_invoices(id) ON DELETE CASCADE,
            CONSTRAINT fk_customer_invoice_event_actor FOREIGN KEY(actor_id) REFERENCES auth_users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS customer_invoice_pdfs (
            invoice_id BIGINT UNSIGNED PRIMARY KEY, verification_code VARCHAR(64) NOT NULL UNIQUE, sha256 CHAR(64) NOT NULL, byte_size INT UNSIGNED NOT NULL,
            pdf_blob LONGBLOB NOT NULL, generated_by INT UNSIGNED NULL, generated_at DATETIME NOT NULL,
            CONSTRAINT fk_customer_invoice_pdf_invoice FOREIGN KEY(invoice_id) REFERENCES customer_invoices(id) ON DELETE CASCADE,
            CONSTRAINT fk_customer_invoice_pdf_actor FOREIGN KEY(generated_by) REFERENCES auth_users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS customer_credit_notes (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, credit_number VARCHAR(120) NULL UNIQUE, draft_reference VARCHAR(80) NOT NULL UNIQUE,
            invoice_id BIGINT UNSIGNED NOT NULL, status VARCHAR(20) NOT NULL DEFAULT 'Draft', reason VARCHAR(2000) NOT NULL,
            issue_date DATE NULL, currency CHAR(3) NOT NULL, net_amount DECIMAL(15,2) NOT NULL, tax_amount DECIMAL(15,2) NOT NULL, total_amount DECIMAL(15,2) NOT NULL,
            net_aed DECIMAL(15,2) NOT NULL, tax_aed DECIMAL(15,2) NOT NULL, total_aed DECIMAL(15,2) NOT NULL, snapshot_json LONGTEXT NOT NULL,
            created_by INT UNSIGNED NOT NULL, submitted_by INT UNSIGNED NULL, submitted_at DATETIME NULL, issued_by INT UNSIGNED NULL, issued_at DATETIME NULL,
            returned_by INT UNSIGNED NULL, returned_at DATETIME NULL, return_note VARCHAR(2000) NOT NULL DEFAULT '', version INT NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, UNIQUE KEY uq_customer_credit_invoice(invoice_id),
            CONSTRAINT fk_customer_credit_invoice FOREIGN KEY(invoice_id) REFERENCES customer_invoices(id) ON DELETE RESTRICT,
            CONSTRAINT fk_customer_credit_creator FOREIGN KEY(created_by) REFERENCES auth_users(id) ON DELETE RESTRICT,
            CONSTRAINT fk_customer_credit_submitter FOREIGN KEY(submitted_by) REFERENCES auth_users(id) ON DELETE SET NULL,
            CONSTRAINT fk_customer_credit_issuer FOREIGN KEY(issued_by) REFERENCES auth_users(id) ON DELETE SET NULL,
            CONSTRAINT fk_customer_credit_returner FOREIGN KEY(returned_by) REFERENCES auth_users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS customer_credit_note_events (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, credit_note_id BIGINT UNSIGNED NOT NULL, from_status VARCHAR(20) NULL, to_status VARCHAR(20) NOT NULL,
            action_key VARCHAR(40) NOT NULL, note VARCHAR(2000) NOT NULL DEFAULT '', actor_id INT UNSIGNED NULL, recorded_at DATETIME NOT NULL,
            INDEX idx_credit_note_event(credit_note_id,id), CONSTRAINT fk_credit_event_note FOREIGN KEY(credit_note_id) REFERENCES customer_credit_notes(id) ON DELETE CASCADE,
            CONSTRAINT fk_credit_event_actor FOREIGN KEY(actor_id) REFERENCES auth_users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS customer_credit_note_pdfs (
            credit_note_id BIGINT UNSIGNED PRIMARY KEY, verification_code VARCHAR(64) NOT NULL UNIQUE, sha256 CHAR(64) NOT NULL, byte_size INT UNSIGNED NOT NULL,
            pdf_blob LONGBLOB NOT NULL, generated_by INT UNSIGNED NULL, generated_at DATETIME NOT NULL,
            CONSTRAINT fk_credit_pdf_note FOREIGN KEY(credit_note_id) REFERENCES customer_credit_notes(id) ON DELETE CASCADE,
            CONSTRAINT fk_credit_pdf_actor FOREIGN KEY(generated_by) REFERENCES auth_users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $now=date('Y-m-d H:i:s');foreach([['customer_invoice','Customer invoice','INV-'],['customer_credit_note','Customer credit note','CN-']] as [$key,$name,$prefix]){$q=$pdo->prepare("INSERT INTO document_number_sequences(sequence_key,name,prefix,next_number,padding,suffix,reset_policy,active,version,created_at,updated_at) VALUES(?,?,?,1,5,'','none',1,1,?,?) ON DUPLICATE KEY UPDATE name=VALUES(name),updated_at=VALUES(updated_at)");$q->execute([$key,$name,$prefix,$now,$now]);}
        $permissions=[
            ['finance.invoices.view','finance','view_invoices','View permitted customer invoices and credit notes.',1],
            ['finance.invoices.create','finance','create_invoices','Create Draft invoices from eligible sales orders.',1],
            ['finance.invoices.update','finance','update_invoices','Update or abandon Draft/Returned invoices.',1],
            ['finance.invoices.submit','finance','submit_invoices','Submit customer invoices for issue review.',1],
            ['finance.invoices.issue','finance','issue_invoices','Issue immutable tax invoices and PDFs.',1],
            ['finance.invoices.credit','finance','credit_invoices','Create and issue tax credit-note corrections.',1],
        ];$ins=$pdo->prepare('INSERT INTO permissions(permission_key,module_key,action_key,description,is_sensitive,created_at) VALUES(?,?,?,?,?,?) ON DUPLICATE KEY UPDATE description=VALUES(description),is_sensitive=VALUES(is_sensitive)');foreach($permissions as $x)$ins->execute([...$x,$now]);$roles=[];foreach($pdo->query('SELECT id,role_key FROM roles')->fetchAll() as $r)$roles[$r['role_key']]=(int)$r['id'];$grant=$pdo->prepare('INSERT INTO role_permissions(role_id,permission_id,visibility_scope) SELECT ?,id,? FROM permissions WHERE permission_key=? ON DUPLICATE KEY UPDATE visibility_scope=VALUES(visibility_scope)');foreach(array_column($permissions,0) as $key){$grant->execute([$roles['admin'],'all',$key]);$grant->execute([$roles['accountant'],'all',$key]);}foreach(['finance.invoices.view','finance.invoices.create','finance.invoices.update','finance.invoices.submit'] as $key)$grant->execute([$roles['sales'],'team',$key]);
    },
    'down'=>static function(PDO $pdo):void{
        foreach(['customer_credit_note_pdfs','customer_credit_note_events','customer_credit_notes','customer_invoice_pdfs','customer_invoice_events','customer_invoice_lines','customer_invoices'] as $table)$pdo->exec("DROP TABLE IF EXISTS `{$table}`");$pdo->exec("DELETE dn FROM document_numbers dn JOIN document_number_sequences ds ON ds.id=dn.sequence_id WHERE ds.sequence_key IN ('customer_invoice','customer_credit_note')");$pdo->exec("DELETE FROM document_number_sequences WHERE sequence_key IN ('customer_invoice','customer_credit_note')");$q=$pdo->prepare('DELETE FROM permissions WHERE permission_key=?');foreach(['finance.invoices.view','finance.invoices.create','finance.invoices.update','finance.invoices.submit','finance.invoices.issue','finance.invoices.credit'] as $key)$q->execute([$key]);
    },
];
