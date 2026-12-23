<?php
declare(strict_types=1);
return [
    'description'=>'Add governed vendor bills, supplier credit notes, payments, allocations and retained source documents.',
    'up'=>static function(PDO $pdo):void{
        $pdo->exec("CREATE TABLE IF NOT EXISTS vendor_bills (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, bill_number VARCHAR(120) NULL UNIQUE, draft_reference VARCHAR(80) NOT NULL UNIQUE,
            purchase_order_id BIGINT UNSIGNED NOT NULL, purchase_order_revision_no INT NOT NULL, vendor_id INT UNSIGNED NOT NULL,
            supplier_invoice_number VARCHAR(160) NOT NULL, status VARCHAR(20) NOT NULL DEFAULT 'Draft', invoice_date DATE NOT NULL,
            supply_date DATE NOT NULL, due_date DATE NOT NULL, currency CHAR(3) NOT NULL, exchange_rate_to_aed DECIMAL(20,10) NOT NULL,
            net_amount DECIMAL(15,2) NOT NULL, tax_amount DECIMAL(15,2) NOT NULL, total_amount DECIMAL(15,2) NOT NULL,
            net_aed DECIMAL(15,2) NOT NULL, tax_aed DECIMAL(15,2) NOT NULL, total_aed DECIMAL(15,2) NOT NULL,
            match_exception_reason VARCHAR(2000) NOT NULL DEFAULT '', input_vat_treatment VARCHAR(24) NOT NULL DEFAULT 'Pending review',
            vat_review_note VARCHAR(2000) NOT NULL DEFAULT '', snapshot_json LONGTEXT NOT NULL,
            created_by INT UNSIGNED NOT NULL, submitted_by INT UNSIGNED NULL, submitted_at DATETIME NULL,
            posted_by INT UNSIGNED NULL, posted_at DATETIME NULL, returned_by INT UNSIGNED NULL, returned_at DATETIME NULL,
            return_note VARCHAR(2000) NOT NULL DEFAULT '', vat_reviewed_by INT UNSIGNED NULL, vat_reviewed_at DATETIME NULL,
            version INT NOT NULL DEFAULT 1, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL,
            UNIQUE KEY uq_vendor_supplier_invoice(vendor_id,supplier_invoice_number), INDEX idx_vendor_bill_po(purchase_order_id,status),
            INDEX idx_vendor_bill_due(vendor_id,status,due_date),
            CONSTRAINT fk_vendor_bill_po FOREIGN KEY(purchase_order_id) REFERENCES purchase_orders(id) ON DELETE RESTRICT,
            CONSTRAINT fk_vendor_bill_vendor FOREIGN KEY(vendor_id) REFERENCES vendors(id) ON DELETE RESTRICT,
            CONSTRAINT fk_vendor_bill_creator FOREIGN KEY(created_by) REFERENCES auth_users(id) ON DELETE RESTRICT,
            CONSTRAINT fk_vendor_bill_submitter FOREIGN KEY(submitted_by) REFERENCES auth_users(id) ON DELETE SET NULL,
            CONSTRAINT fk_vendor_bill_poster FOREIGN KEY(posted_by) REFERENCES auth_users(id) ON DELETE SET NULL,
            CONSTRAINT fk_vendor_bill_returner FOREIGN KEY(returned_by) REFERENCES auth_users(id) ON DELETE SET NULL,
            CONSTRAINT fk_vendor_bill_vat_reviewer FOREIGN KEY(vat_reviewed_by) REFERENCES auth_users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS vendor_bill_lines (
            bill_id BIGINT UNSIGNED NOT NULL, line_no SMALLINT UNSIGNED NOT NULL, source_order_line_no SMALLINT UNSIGNED NOT NULL,
            part_number VARCHAR(200) NOT NULL DEFAULT '', description TEXT NOT NULL, match_mode VARCHAR(20) NOT NULL,
            quantity DECIMAL(15,3) NOT NULL, unit_price DECIMAL(15,6) NOT NULL, discount_amount DECIMAL(15,2) NOT NULL,
            tax_code_id SMALLINT UNSIGNED NOT NULL, tax_rate DECIMAL(9,6) NOT NULL,
            net_amount DECIMAL(15,2) NOT NULL, tax_amount DECIMAL(15,2) NOT NULL, total_amount DECIMAL(15,2) NOT NULL,
            net_aed DECIMAL(15,2) NOT NULL, tax_aed DECIMAL(15,2) NOT NULL, total_aed DECIMAL(15,2) NOT NULL,
            PRIMARY KEY(bill_id,line_no), INDEX idx_vendor_bill_source(bill_id,source_order_line_no),
            CONSTRAINT fk_vendor_bill_line_bill FOREIGN KEY(bill_id) REFERENCES vendor_bills(id) ON DELETE CASCADE,
            CONSTRAINT fk_vendor_bill_line_tax FOREIGN KEY(tax_code_id) REFERENCES finance_tax_codes(id) ON DELETE RESTRICT
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS vendor_bill_documents (
            bill_id BIGINT UNSIGNED PRIMARY KEY, original_name VARCHAR(255) NOT NULL, mime_type VARCHAR(80) NOT NULL,
            sha256 CHAR(64) NOT NULL, byte_size INT UNSIGNED NOT NULL, document_blob LONGBLOB NOT NULL,
            uploaded_by INT UNSIGNED NOT NULL, uploaded_at DATETIME NOT NULL,
            CONSTRAINT fk_vendor_bill_document_bill FOREIGN KEY(bill_id) REFERENCES vendor_bills(id) ON DELETE CASCADE,
            CONSTRAINT fk_vendor_bill_document_actor FOREIGN KEY(uploaded_by) REFERENCES auth_users(id) ON DELETE RESTRICT
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS vendor_bill_events (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, bill_id BIGINT UNSIGNED NOT NULL, from_status VARCHAR(20) NULL,
            to_status VARCHAR(20) NOT NULL, action_key VARCHAR(40) NOT NULL, note VARCHAR(2000) NOT NULL DEFAULT '',
            actor_id INT UNSIGNED NULL, recorded_at DATETIME NOT NULL, INDEX idx_vendor_bill_event(bill_id,id),
            CONSTRAINT fk_vendor_bill_event_bill FOREIGN KEY(bill_id) REFERENCES vendor_bills(id) ON DELETE CASCADE,
            CONSTRAINT fk_vendor_bill_event_actor FOREIGN KEY(actor_id) REFERENCES auth_users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $pdo->exec("CREATE TABLE IF NOT EXISTS vendor_credit_notes (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, credit_number VARCHAR(120) NULL UNIQUE, draft_reference VARCHAR(80) NOT NULL UNIQUE,
            source_bill_id BIGINT UNSIGNED NOT NULL, vendor_id INT UNSIGNED NOT NULL, supplier_credit_number VARCHAR(160) NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'Draft', credit_date DATE NOT NULL, reason VARCHAR(2000) NOT NULL,
            currency CHAR(3) NOT NULL, exchange_rate_to_aed DECIMAL(20,10) NOT NULL,
            net_amount DECIMAL(15,2) NOT NULL, tax_amount DECIMAL(15,2) NOT NULL, total_amount DECIMAL(15,2) NOT NULL,
            net_aed DECIMAL(15,2) NOT NULL, tax_aed DECIMAL(15,2) NOT NULL, total_aed DECIMAL(15,2) NOT NULL,
            snapshot_json LONGTEXT NOT NULL, created_by INT UNSIGNED NOT NULL, submitted_by INT UNSIGNED NULL, submitted_at DATETIME NULL,
            posted_by INT UNSIGNED NULL, posted_at DATETIME NULL, returned_by INT UNSIGNED NULL, returned_at DATETIME NULL,
            return_note VARCHAR(2000) NOT NULL DEFAULT '', version INT NOT NULL DEFAULT 1, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL,
            UNIQUE KEY uq_vendor_supplier_credit(vendor_id,supplier_credit_number), INDEX idx_vendor_credit_source(source_bill_id,status),
            CONSTRAINT fk_vendor_credit_bill FOREIGN KEY(source_bill_id) REFERENCES vendor_bills(id) ON DELETE RESTRICT,
            CONSTRAINT fk_vendor_credit_vendor FOREIGN KEY(vendor_id) REFERENCES vendors(id) ON DELETE RESTRICT,
            CONSTRAINT fk_vendor_credit_creator FOREIGN KEY(created_by) REFERENCES auth_users(id) ON DELETE RESTRICT,
            CONSTRAINT fk_vendor_credit_submitter FOREIGN KEY(submitted_by) REFERENCES auth_users(id) ON DELETE SET NULL,
            CONSTRAINT fk_vendor_credit_poster FOREIGN KEY(posted_by) REFERENCES auth_users(id) ON DELETE SET NULL,
            CONSTRAINT fk_vendor_credit_returner FOREIGN KEY(returned_by) REFERENCES auth_users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS vendor_credit_note_lines (
            credit_id BIGINT UNSIGNED NOT NULL, line_no SMALLINT UNSIGNED NOT NULL, source_bill_line_no SMALLINT UNSIGNED NOT NULL,
            description TEXT NOT NULL, quantity DECIMAL(15,3) NOT NULL, net_amount DECIMAL(15,2) NOT NULL,
            tax_amount DECIMAL(15,2) NOT NULL, total_amount DECIMAL(15,2) NOT NULL, net_aed DECIMAL(15,2) NOT NULL,
            tax_aed DECIMAL(15,2) NOT NULL, total_aed DECIMAL(15,2) NOT NULL,
            PRIMARY KEY(credit_id,line_no), INDEX idx_vendor_credit_source_line(credit_id,source_bill_line_no),
            CONSTRAINT fk_vendor_credit_line_note FOREIGN KEY(credit_id) REFERENCES vendor_credit_notes(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS vendor_credit_note_documents (
            credit_id BIGINT UNSIGNED PRIMARY KEY, original_name VARCHAR(255) NOT NULL, mime_type VARCHAR(80) NOT NULL,
            sha256 CHAR(64) NOT NULL, byte_size INT UNSIGNED NOT NULL, document_blob LONGBLOB NOT NULL,
            uploaded_by INT UNSIGNED NOT NULL, uploaded_at DATETIME NOT NULL,
            CONSTRAINT fk_vendor_credit_document_note FOREIGN KEY(credit_id) REFERENCES vendor_credit_notes(id) ON DELETE CASCADE,
            CONSTRAINT fk_vendor_credit_document_actor FOREIGN KEY(uploaded_by) REFERENCES auth_users(id) ON DELETE RESTRICT
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS vendor_credit_note_events (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, credit_id BIGINT UNSIGNED NOT NULL, from_status VARCHAR(20) NULL,
            to_status VARCHAR(20) NOT NULL, action_key VARCHAR(40) NOT NULL, note VARCHAR(2000) NOT NULL DEFAULT '',
            actor_id INT UNSIGNED NULL, recorded_at DATETIME NOT NULL, INDEX idx_vendor_credit_event(credit_id,id),
            CONSTRAINT fk_vendor_credit_event_note FOREIGN KEY(credit_id) REFERENCES vendor_credit_notes(id) ON DELETE CASCADE,
            CONSTRAINT fk_vendor_credit_event_actor FOREIGN KEY(actor_id) REFERENCES auth_users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS vendor_credit_allocations (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, credit_id BIGINT UNSIGNED NOT NULL, bill_id BIGINT UNSIGNED NOT NULL,
            amount DECIMAL(15,2) NOT NULL, allocated_by INT UNSIGNED NOT NULL, allocated_at DATETIME NOT NULL,
            INDEX idx_vendor_credit_allocation(credit_id,bill_id), INDEX idx_vendor_credit_bill(bill_id,id),
            CONSTRAINT fk_vendor_credit_allocation_credit FOREIGN KEY(credit_id) REFERENCES vendor_credit_notes(id) ON DELETE RESTRICT,
            CONSTRAINT fk_vendor_credit_allocation_bill FOREIGN KEY(bill_id) REFERENCES vendor_bills(id) ON DELETE RESTRICT,
            CONSTRAINT fk_vendor_credit_allocation_actor FOREIGN KEY(allocated_by) REFERENCES auth_users(id) ON DELETE RESTRICT
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $pdo->exec("CREATE TABLE IF NOT EXISTS supplier_payments (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, payment_number VARCHAR(120) NULL UNIQUE, draft_reference VARCHAR(80) NOT NULL UNIQUE,
            vendor_id INT UNSIGNED NOT NULL, currency CHAR(3) NOT NULL, payment_method VARCHAR(30) NOT NULL,
            amount DECIMAL(15,2) NOT NULL, payment_date DATE NOT NULL, external_reference VARCHAR(200) NOT NULL,
            notes TEXT NOT NULL, status VARCHAR(20) NOT NULL DEFAULT 'Draft', created_by INT UNSIGNED NOT NULL,
            posted_by INT UNSIGNED NULL, posted_at DATETIME NULL, reversed_by INT UNSIGNED NULL, reversed_at DATETIME NULL,
            reversal_reason VARCHAR(2000) NOT NULL DEFAULT '', version INT NOT NULL DEFAULT 1, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL,
            INDEX idx_supplier_payment_vendor(vendor_id,currency,status), INDEX idx_supplier_payment_date(status,payment_date),
            CONSTRAINT fk_supplier_payment_vendor FOREIGN KEY(vendor_id) REFERENCES vendors(id) ON DELETE RESTRICT,
            CONSTRAINT fk_supplier_payment_creator FOREIGN KEY(created_by) REFERENCES auth_users(id) ON DELETE RESTRICT,
            CONSTRAINT fk_supplier_payment_poster FOREIGN KEY(posted_by) REFERENCES auth_users(id) ON DELETE SET NULL,
            CONSTRAINT fk_supplier_payment_reverser FOREIGN KEY(reversed_by) REFERENCES auth_users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS supplier_payment_allocations (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, payment_id BIGINT UNSIGNED NOT NULL, bill_id BIGINT UNSIGNED NOT NULL,
            amount DECIMAL(15,2) NOT NULL, allocated_by INT UNSIGNED NOT NULL, allocated_at DATETIME NOT NULL,
            INDEX idx_supplier_payment_allocation(payment_id,bill_id), INDEX idx_supplier_payment_bill(bill_id,id),
            CONSTRAINT fk_supplier_allocation_payment FOREIGN KEY(payment_id) REFERENCES supplier_payments(id) ON DELETE RESTRICT,
            CONSTRAINT fk_supplier_allocation_bill FOREIGN KEY(bill_id) REFERENCES vendor_bills(id) ON DELETE RESTRICT,
            CONSTRAINT fk_supplier_allocation_actor FOREIGN KEY(allocated_by) REFERENCES auth_users(id) ON DELETE RESTRICT
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS supplier_payment_events (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, payment_id BIGINT UNSIGNED NOT NULL, from_status VARCHAR(20) NULL,
            to_status VARCHAR(20) NOT NULL, action_key VARCHAR(40) NOT NULL, note VARCHAR(2000) NOT NULL DEFAULT '',
            actor_id INT UNSIGNED NULL, recorded_at DATETIME NOT NULL, INDEX idx_supplier_payment_event(payment_id,id),
            CONSTRAINT fk_supplier_payment_event_payment FOREIGN KEY(payment_id) REFERENCES supplier_payments(id) ON DELETE CASCADE,
            CONSTRAINT fk_supplier_payment_event_actor FOREIGN KEY(actor_id) REFERENCES auth_users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $now=date('Y-m-d H:i:s');foreach([['vendor_bill','Vendor bill','BILL-'],['vendor_credit_note','Vendor credit note','VCN-'],['supplier_payment','Supplier payment','VPM-']] as [$key,$name,$prefix]){$q=$pdo->prepare("INSERT INTO document_number_sequences(sequence_key,name,prefix,next_number,padding,suffix,reset_policy,active,version,created_at,updated_at) VALUES(?,?,?,1,5,'','none',1,1,?,?) ON DUPLICATE KEY UPDATE name=VALUES(name),updated_at=VALUES(updated_at)");$q->execute([$key,$name,$prefix,$now,$now]);}
        $permissions=[
            ['finance.vendor_bills.view','finance','view_vendor_bills','View permitted vendor bills, supplier credits and balances.',1],
            ['finance.vendor_bills.create','finance','create_vendor_bills','Create Draft vendor bills from eligible purchase orders.',1],
            ['finance.vendor_bills.submit','finance','submit_vendor_bills','Submit vendor bills and supplier credits for posting.',1],
            ['finance.vendor_bills.post','finance','post_vendor_bills','Post vendor bills with VAT review and four-eyes control.',1],
            ['finance.vendor_bills.credit','finance','credit_vendor_bills','Record and post supplier-issued credit notes.',1],
            ['finance.vendor_payments.view','finance','view_vendor_payments','View supplier payment details and allocations.',1],
            ['finance.vendor_payments.create','finance','create_vendor_payments','Create Draft supplier payments.',1],
            ['finance.vendor_payments.post','finance','post_vendor_payments','Post cleared supplier payments using four-eyes control.',1],
            ['finance.vendor_payments.allocate','finance','allocate_vendor_payments','Allocate unapplied payments and supplier credits.',1],
            ['finance.vendor_payments.reverse','finance','reverse_vendor_payments','Reverse posted supplier payments with a reason.',1],
        ];$ins=$pdo->prepare('INSERT INTO permissions(permission_key,module_key,action_key,description,is_sensitive,created_at) VALUES(?,?,?,?,?,?) ON DUPLICATE KEY UPDATE description=VALUES(description),is_sensitive=VALUES(is_sensitive)');foreach($permissions as $x)$ins->execute([...$x,$now]);$roles=[];foreach($pdo->query('SELECT id,role_key FROM roles')->fetchAll() as $r)$roles[$r['role_key']]=(int)$r['id'];$grant=$pdo->prepare('INSERT INTO role_permissions(role_id,permission_id,visibility_scope) SELECT ?,id,? FROM permissions WHERE permission_key=? ON DUPLICATE KEY UPDATE visibility_scope=VALUES(visibility_scope)');foreach(array_column($permissions,0) as $key){$grant->execute([$roles['admin'],'all',$key]);$grant->execute([$roles['accountant'],'all',$key]);}foreach(['finance.vendor_bills.view','finance.vendor_bills.create','finance.vendor_bills.submit'] as $key)$grant->execute([$roles['procurement'],'all',$key]);
    },
    'down'=>static function(PDO $pdo):void{
        foreach(['supplier_payment_events','supplier_payment_allocations','supplier_payments','vendor_credit_allocations','vendor_credit_note_events','vendor_credit_note_documents','vendor_credit_note_lines','vendor_credit_notes','vendor_bill_events','vendor_bill_documents','vendor_bill_lines','vendor_bills'] as $table)$pdo->exec("DROP TABLE IF EXISTS `{$table}`");
        $pdo->exec("DELETE dn FROM document_numbers dn JOIN document_number_sequences ds ON ds.id=dn.sequence_id WHERE ds.sequence_key IN ('vendor_bill','vendor_credit_note','supplier_payment')");$pdo->exec("DELETE FROM document_number_sequences WHERE sequence_key IN ('vendor_bill','vendor_credit_note','supplier_payment')");
        $q=$pdo->prepare('DELETE FROM permissions WHERE permission_key=?');foreach(['finance.vendor_bills.view','finance.vendor_bills.create','finance.vendor_bills.submit','finance.vendor_bills.post','finance.vendor_bills.credit','finance.vendor_payments.view','finance.vendor_payments.create','finance.vendor_payments.post','finance.vendor_payments.allocate','finance.vendor_payments.reverse'] as $key)$q->execute([$key]);
    },
];
