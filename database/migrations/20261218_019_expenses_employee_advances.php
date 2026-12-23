<?php
declare(strict_types=1);

return [
    'description'=>'Add governed operating expenses, employee reimbursements, expense credits, employee advances and advance returns.',
    'up'=>static function(PDO $pdo):void{
        $pdo->exec("CREATE TABLE IF NOT EXISTS finance_expenses (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, expense_number VARCHAR(120) NULL UNIQUE, draft_reference VARCHAR(80) NOT NULL UNIQUE,
            claimant_id INT UNSIGNED NOT NULL, category VARCHAR(100) NOT NULL, supplier_name VARCHAR(200) NOT NULL,
            supplier_trn VARCHAR(40) NOT NULL DEFAULT '', supplier_invoice_number VARCHAR(160) NOT NULL, expense_date DATE NOT NULL,
            purpose VARCHAR(2000) NOT NULL, payment_source VARCHAR(30) NOT NULL, advance_id BIGINT UNSIGNED NULL,
            currency CHAR(3) NOT NULL, exchange_rate_to_aed DECIMAL(20,10) NOT NULL, tax_code_id SMALLINT UNSIGNED NOT NULL,
            tax_rate DECIMAL(9,6) NOT NULL, net_amount DECIMAL(15,2) NOT NULL, tax_amount DECIMAL(15,2) NOT NULL,
            total_amount DECIMAL(15,2) NOT NULL, net_aed DECIMAL(15,2) NOT NULL, tax_aed DECIMAL(15,2) NOT NULL,
            total_aed DECIMAL(15,2) NOT NULL, input_vat_treatment VARCHAR(24) NOT NULL DEFAULT 'Pending review',
            vat_review_note VARCHAR(2000) NOT NULL DEFAULT '', status VARCHAR(20) NOT NULL DEFAULT 'Draft', snapshot_json LONGTEXT NOT NULL,
            created_by INT UNSIGNED NOT NULL, submitted_by INT UNSIGNED NULL, submitted_at DATETIME NULL,
            approved_by INT UNSIGNED NULL, approved_at DATETIME NULL, posted_by INT UNSIGNED NULL, posted_at DATETIME NULL,
            returned_by INT UNSIGNED NULL, returned_at DATETIME NULL, return_note VARCHAR(2000) NOT NULL DEFAULT '',
            reversed_by INT UNSIGNED NULL, reversed_at DATETIME NULL, reversal_reason VARCHAR(2000) NOT NULL DEFAULT '',
            version INT NOT NULL DEFAULT 1, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL,
            UNIQUE KEY uq_expense_supplier_invoice(supplier_name,supplier_invoice_number),
            INDEX idx_expense_claimant(claimant_id,status,expense_date), INDEX idx_expense_advance(advance_id,status),
            CONSTRAINT fk_expense_claimant FOREIGN KEY(claimant_id) REFERENCES auth_users(id) ON DELETE RESTRICT,
            CONSTRAINT fk_expense_tax FOREIGN KEY(tax_code_id) REFERENCES finance_tax_codes(id) ON DELETE RESTRICT,
            CONSTRAINT fk_expense_creator FOREIGN KEY(created_by) REFERENCES auth_users(id) ON DELETE RESTRICT,
            CONSTRAINT fk_expense_submitter FOREIGN KEY(submitted_by) REFERENCES auth_users(id) ON DELETE SET NULL,
            CONSTRAINT fk_expense_approver FOREIGN KEY(approved_by) REFERENCES auth_users(id) ON DELETE SET NULL,
            CONSTRAINT fk_expense_poster FOREIGN KEY(posted_by) REFERENCES auth_users(id) ON DELETE SET NULL,
            CONSTRAINT fk_expense_returner FOREIGN KEY(returned_by) REFERENCES auth_users(id) ON DELETE SET NULL,
            CONSTRAINT fk_expense_reverser FOREIGN KEY(reversed_by) REFERENCES auth_users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS finance_expense_documents (
            expense_id BIGINT UNSIGNED PRIMARY KEY, original_name VARCHAR(255) NOT NULL, mime_type VARCHAR(80) NOT NULL,
            sha256 CHAR(64) NOT NULL, byte_size INT UNSIGNED NOT NULL, document_blob LONGBLOB NOT NULL,
            uploaded_by INT UNSIGNED NOT NULL, uploaded_at DATETIME NOT NULL,
            CONSTRAINT fk_expense_document FOREIGN KEY(expense_id) REFERENCES finance_expenses(id) ON DELETE CASCADE,
            CONSTRAINT fk_expense_document_actor FOREIGN KEY(uploaded_by) REFERENCES auth_users(id) ON DELETE RESTRICT
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS finance_expense_events (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, expense_id BIGINT UNSIGNED NOT NULL, from_status VARCHAR(20) NULL,
            to_status VARCHAR(20) NOT NULL, action_key VARCHAR(40) NOT NULL, note VARCHAR(2000) NOT NULL DEFAULT '',
            actor_id INT UNSIGNED NULL, recorded_at DATETIME NOT NULL, INDEX idx_expense_event(expense_id,id),
            CONSTRAINT fk_expense_event FOREIGN KEY(expense_id) REFERENCES finance_expenses(id) ON DELETE CASCADE,
            CONSTRAINT fk_expense_event_actor FOREIGN KEY(actor_id) REFERENCES auth_users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $pdo->exec("CREATE TABLE IF NOT EXISTS expense_reimbursements (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, reimbursement_number VARCHAR(120) NULL UNIQUE, draft_reference VARCHAR(80) NOT NULL UNIQUE,
            expense_id BIGINT UNSIGNED NOT NULL, employee_id INT UNSIGNED NOT NULL, currency CHAR(3) NOT NULL,
            amount DECIMAL(15,2) NOT NULL, payment_date DATE NOT NULL, payment_method VARCHAR(30) NOT NULL,
            external_reference VARCHAR(200) NOT NULL, notes VARCHAR(2000) NOT NULL DEFAULT '', status VARCHAR(20) NOT NULL DEFAULT 'Draft',
            created_by INT UNSIGNED NOT NULL, posted_by INT UNSIGNED NULL, posted_at DATETIME NULL,
            reversed_by INT UNSIGNED NULL, reversed_at DATETIME NULL, reversal_reason VARCHAR(2000) NOT NULL DEFAULT '',
            version INT NOT NULL DEFAULT 1, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL,
            INDEX idx_reimbursement_expense(expense_id,status), INDEX idx_reimbursement_employee(employee_id,status,payment_date),
            CONSTRAINT fk_reimbursement_expense FOREIGN KEY(expense_id) REFERENCES finance_expenses(id) ON DELETE RESTRICT,
            CONSTRAINT fk_reimbursement_employee FOREIGN KEY(employee_id) REFERENCES auth_users(id) ON DELETE RESTRICT,
            CONSTRAINT fk_reimbursement_creator FOREIGN KEY(created_by) REFERENCES auth_users(id) ON DELETE RESTRICT,
            CONSTRAINT fk_reimbursement_poster FOREIGN KEY(posted_by) REFERENCES auth_users(id) ON DELETE SET NULL,
            CONSTRAINT fk_reimbursement_reverser FOREIGN KEY(reversed_by) REFERENCES auth_users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $pdo->exec("CREATE TABLE IF NOT EXISTS finance_expense_credits (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, credit_number VARCHAR(120) NULL UNIQUE, draft_reference VARCHAR(80) NOT NULL UNIQUE,
            expense_id BIGINT UNSIGNED NOT NULL, supplier_credit_number VARCHAR(160) NOT NULL, credit_date DATE NOT NULL,
            reason VARCHAR(2000) NOT NULL, net_amount DECIMAL(15,2) NOT NULL, tax_amount DECIMAL(15,2) NOT NULL,
            total_amount DECIMAL(15,2) NOT NULL, status VARCHAR(20) NOT NULL DEFAULT 'Draft',
            created_by INT UNSIGNED NOT NULL, submitted_by INT UNSIGNED NULL, submitted_at DATETIME NULL,
            approved_by INT UNSIGNED NULL, approved_at DATETIME NULL, posted_by INT UNSIGNED NULL, posted_at DATETIME NULL,
            returned_by INT UNSIGNED NULL, returned_at DATETIME NULL, return_note VARCHAR(2000) NOT NULL DEFAULT '',
            reversed_by INT UNSIGNED NULL, reversed_at DATETIME NULL, reversal_reason VARCHAR(2000) NOT NULL DEFAULT '',
            version INT NOT NULL DEFAULT 1, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL,
            UNIQUE KEY uq_expense_supplier_credit(expense_id,supplier_credit_number), INDEX idx_expense_credit(expense_id,status),
            CONSTRAINT fk_expense_credit_expense FOREIGN KEY(expense_id) REFERENCES finance_expenses(id) ON DELETE RESTRICT,
            CONSTRAINT fk_expense_credit_creator FOREIGN KEY(created_by) REFERENCES auth_users(id) ON DELETE RESTRICT,
            CONSTRAINT fk_expense_credit_submitter FOREIGN KEY(submitted_by) REFERENCES auth_users(id) ON DELETE SET NULL,
            CONSTRAINT fk_expense_credit_approver FOREIGN KEY(approved_by) REFERENCES auth_users(id) ON DELETE SET NULL,
            CONSTRAINT fk_expense_credit_poster FOREIGN KEY(posted_by) REFERENCES auth_users(id) ON DELETE SET NULL,
            CONSTRAINT fk_expense_credit_returner FOREIGN KEY(returned_by) REFERENCES auth_users(id) ON DELETE SET NULL,
            CONSTRAINT fk_expense_credit_reverser FOREIGN KEY(reversed_by) REFERENCES auth_users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS finance_expense_credit_documents (
            credit_id BIGINT UNSIGNED PRIMARY KEY, original_name VARCHAR(255) NOT NULL, mime_type VARCHAR(80) NOT NULL,
            sha256 CHAR(64) NOT NULL, byte_size INT UNSIGNED NOT NULL, document_blob LONGBLOB NOT NULL,
            uploaded_by INT UNSIGNED NOT NULL, uploaded_at DATETIME NOT NULL,
            CONSTRAINT fk_expense_credit_document FOREIGN KEY(credit_id) REFERENCES finance_expense_credits(id) ON DELETE CASCADE,
            CONSTRAINT fk_expense_credit_document_actor FOREIGN KEY(uploaded_by) REFERENCES auth_users(id) ON DELETE RESTRICT
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $pdo->exec("CREATE TABLE IF NOT EXISTS employee_advances (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, advance_number VARCHAR(120) NULL UNIQUE, draft_reference VARCHAR(80) NOT NULL UNIQUE,
            employee_id INT UNSIGNED NOT NULL, purpose VARCHAR(2000) NOT NULL, currency CHAR(3) NOT NULL,
            exchange_rate_to_aed DECIMAL(20,10) NOT NULL, amount DECIMAL(15,2) NOT NULL, amount_aed DECIMAL(15,2) NOT NULL,
            expected_completion_date DATE NOT NULL, settlement_due_date DATE NOT NULL, exception_reason VARCHAR(2000) NOT NULL DEFAULT '',
            status VARCHAR(20) NOT NULL DEFAULT 'Draft', payment_date DATE NULL, payment_method VARCHAR(30) NOT NULL DEFAULT '',
            external_reference VARCHAR(200) NOT NULL DEFAULT '', created_by INT UNSIGNED NOT NULL,
            submitted_by INT UNSIGNED NULL, submitted_at DATETIME NULL, approved_by INT UNSIGNED NULL, approved_at DATETIME NULL,
            paid_by INT UNSIGNED NULL, paid_at DATETIME NULL, returned_by INT UNSIGNED NULL, returned_at DATETIME NULL,
            return_note VARCHAR(2000) NOT NULL DEFAULT '', reversed_by INT UNSIGNED NULL, reversed_at DATETIME NULL,
            reversal_reason VARCHAR(2000) NOT NULL DEFAULT '', version INT NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL,
            INDEX idx_advance_employee(employee_id,status,settlement_due_date),
            CONSTRAINT fk_advance_employee FOREIGN KEY(employee_id) REFERENCES auth_users(id) ON DELETE RESTRICT,
            CONSTRAINT fk_advance_creator FOREIGN KEY(created_by) REFERENCES auth_users(id) ON DELETE RESTRICT,
            CONSTRAINT fk_advance_submitter FOREIGN KEY(submitted_by) REFERENCES auth_users(id) ON DELETE SET NULL,
            CONSTRAINT fk_advance_approver FOREIGN KEY(approved_by) REFERENCES auth_users(id) ON DELETE SET NULL,
            CONSTRAINT fk_advance_payer FOREIGN KEY(paid_by) REFERENCES auth_users(id) ON DELETE SET NULL,
            CONSTRAINT fk_advance_returner FOREIGN KEY(returned_by) REFERENCES auth_users(id) ON DELETE SET NULL,
            CONSTRAINT fk_advance_reverser FOREIGN KEY(reversed_by) REFERENCES auth_users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("ALTER TABLE finance_expenses ADD CONSTRAINT fk_expense_advance FOREIGN KEY(advance_id) REFERENCES employee_advances(id) ON DELETE RESTRICT");
        $pdo->exec("CREATE TABLE IF NOT EXISTS employee_advance_payment_documents (
            advance_id BIGINT UNSIGNED PRIMARY KEY, original_name VARCHAR(255) NOT NULL, mime_type VARCHAR(80) NOT NULL,
            sha256 CHAR(64) NOT NULL, byte_size INT UNSIGNED NOT NULL, document_blob LONGBLOB NOT NULL,
            uploaded_by INT UNSIGNED NOT NULL, uploaded_at DATETIME NOT NULL,
            CONSTRAINT fk_advance_payment_document FOREIGN KEY(advance_id) REFERENCES employee_advances(id) ON DELETE CASCADE,
            CONSTRAINT fk_advance_payment_document_actor FOREIGN KEY(uploaded_by) REFERENCES auth_users(id) ON DELETE RESTRICT
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS employee_advance_returns (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, return_number VARCHAR(120) NULL UNIQUE, draft_reference VARCHAR(80) NOT NULL UNIQUE,
            advance_id BIGINT UNSIGNED NOT NULL, amount DECIMAL(15,2) NOT NULL, return_date DATE NOT NULL,
            payment_method VARCHAR(30) NOT NULL, external_reference VARCHAR(200) NOT NULL, notes VARCHAR(2000) NOT NULL DEFAULT '',
            status VARCHAR(20) NOT NULL DEFAULT 'Draft', created_by INT UNSIGNED NOT NULL, posted_by INT UNSIGNED NULL,
            posted_at DATETIME NULL, reversed_by INT UNSIGNED NULL, reversed_at DATETIME NULL,
            reversal_reason VARCHAR(2000) NOT NULL DEFAULT '', version INT NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, INDEX idx_advance_return(advance_id,status),
            CONSTRAINT fk_advance_return_advance FOREIGN KEY(advance_id) REFERENCES employee_advances(id) ON DELETE RESTRICT,
            CONSTRAINT fk_advance_return_creator FOREIGN KEY(created_by) REFERENCES auth_users(id) ON DELETE RESTRICT,
            CONSTRAINT fk_advance_return_poster FOREIGN KEY(posted_by) REFERENCES auth_users(id) ON DELETE SET NULL,
            CONSTRAINT fk_advance_return_reverser FOREIGN KEY(reversed_by) REFERENCES auth_users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS employee_advance_events (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, advance_id BIGINT UNSIGNED NOT NULL, from_status VARCHAR(20) NULL,
            to_status VARCHAR(20) NOT NULL, action_key VARCHAR(40) NOT NULL, note VARCHAR(2000) NOT NULL DEFAULT '',
            actor_id INT UNSIGNED NULL, recorded_at DATETIME NOT NULL, INDEX idx_advance_event(advance_id,id),
            CONSTRAINT fk_advance_event FOREIGN KEY(advance_id) REFERENCES employee_advances(id) ON DELETE CASCADE,
            CONSTRAINT fk_advance_event_actor FOREIGN KEY(actor_id) REFERENCES auth_users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $now=date('Y-m-d H:i:s');
        foreach([['expense','Operating expense','EXP-'],['expense_credit','Expense credit','ECR-'],['expense_reimbursement','Expense reimbursement','ERM-'],['employee_advance','Employee advance','ADV-'],['advance_return','Advance return','AVR-']] as [$key,$name,$prefix]){
            $q=$pdo->prepare("INSERT INTO document_number_sequences(sequence_key,name,prefix,next_number,padding,suffix,reset_policy,active,version,created_at,updated_at) VALUES(?,?,?,1,5,'','none',1,1,?,?) ON DUPLICATE KEY UPDATE name=VALUES(name),updated_at=VALUES(updated_at)");$q->execute([$key,$name,$prefix,$now,$now]);
        }
        $permissions=[
            ['finance.expenses.view','finance','view_expenses','View permitted operating expenses and balances.',1],
            ['finance.expenses.create','finance','create_expenses','Create own Draft operating expenses.',1],
            ['finance.expenses.submit','finance','submit_expenses','Submit own operating expenses.',1],
            ['finance.expenses.approve','finance','approve_expenses','Approve or return submitted operating expenses.',1],
            ['finance.expenses.post','finance','post_expenses','Post approved operating expenses and VAT review.',1],
            ['finance.expenses.reverse','finance','reverse_expenses','Reverse posted operating expenses with a reason.',1],
            ['finance.expense_credits.create','finance','create_expense_credits','Create and submit linked expense credits.',1],
            ['finance.expense_credits.approve','finance','approve_expense_credits','Approve or return linked expense credits.',1],
            ['finance.expense_credits.post','finance','post_expense_credits','Post linked expense credits.',1],
            ['finance.expense_credits.reverse','finance','reverse_expense_credits','Reverse posted expense credits with a reason.',1],
            ['finance.reimbursements.create','finance','create_reimbursements','Prepare employee reimbursements.',1],
            ['finance.reimbursements.post','finance','post_reimbursements','Post employee reimbursements with four-eyes control.',1],
            ['finance.advances.view','finance','view_advances','View permitted employee advances and settlements.',1],
            ['finance.advances.create','finance','create_advances','Create own Draft employee advances.',1],
            ['finance.advances.submit','finance','submit_advances','Submit own employee advances.',1],
            ['finance.advances.approve','finance','approve_advances','Approve or return employee advances.',1],
            ['finance.advances.pay','finance','pay_advances','Post approved employee advance payments.',1],
            ['finance.advances.settle_create','finance','create_advance_returns','Prepare employee advance cash returns.',1],
            ['finance.advances.settle_post','finance','post_advance_returns','Post employee advance cash returns.',1],
            ['finance.advances.reverse','finance','reverse_advances','Reverse advance payments and returns with a reason.',1],
        ];
        $ins=$pdo->prepare('INSERT INTO permissions(permission_key,module_key,action_key,description,is_sensitive,created_at) VALUES(?,?,?,?,?,?) ON DUPLICATE KEY UPDATE description=VALUES(description),is_sensitive=VALUES(is_sensitive)');foreach($permissions as $x)$ins->execute([...$x,$now]);
        $roles=[];foreach($pdo->query('SELECT id,role_key FROM roles')->fetchAll() as $r)$roles[$r['role_key']]=(int)$r['id'];
        $grant=$pdo->prepare('INSERT INTO role_permissions(role_id,permission_id,visibility_scope) SELECT ?,id,? FROM permissions WHERE permission_key=? ON DUPLICATE KEY UPDATE visibility_scope=VALUES(visibility_scope)');
        $own=['finance.expenses.view','finance.expenses.create','finance.expenses.submit','finance.advances.view','finance.advances.create','finance.advances.submit'];foreach($roles as $roleKey=>$roleId)foreach($own as $key)$grant->execute([$roleId,in_array($roleKey,['admin','accountant'],true)?'all':'own',$key]);
        foreach(['finance.expenses.approve','finance.expense_credits.approve','finance.expense_credits.create','finance.reimbursements.create','finance.advances.approve','finance.advances.settle_create'] as $key)$grant->execute([$roles['admin'],'all',$key]);
        foreach(['finance.expenses.post','finance.expenses.reverse','finance.expense_credits.create','finance.expense_credits.post','finance.expense_credits.reverse','finance.reimbursements.create','finance.reimbursements.post','finance.advances.pay','finance.advances.settle_create','finance.advances.settle_post','finance.advances.reverse'] as $key)$grant->execute([$roles['accountant'],'all',$key]);
    },
    'down'=>static function(PDO $pdo):void{
        $pdo->exec('ALTER TABLE finance_expenses DROP FOREIGN KEY fk_expense_advance');
        foreach(['employee_advance_events','employee_advance_returns','employee_advance_payment_documents','finance_expense_credit_documents','finance_expense_credits','expense_reimbursements','finance_expense_events','finance_expense_documents','finance_expenses','employee_advances'] as $table)$pdo->exec("DROP TABLE IF EXISTS `{$table}`");
        $pdo->exec("DELETE dn FROM document_numbers dn JOIN document_number_sequences ds ON ds.id=dn.sequence_id WHERE ds.sequence_key IN ('expense','expense_credit','expense_reimbursement','employee_advance','advance_return')");
        $pdo->exec("DELETE FROM document_number_sequences WHERE sequence_key IN ('expense','expense_credit','expense_reimbursement','employee_advance','advance_return')");
        $keys=['finance.expenses.view','finance.expenses.create','finance.expenses.submit','finance.expenses.approve','finance.expenses.post','finance.expenses.reverse','finance.expense_credits.create','finance.expense_credits.approve','finance.expense_credits.post','finance.expense_credits.reverse','finance.reimbursements.create','finance.reimbursements.post','finance.advances.view','finance.advances.create','finance.advances.submit','finance.advances.approve','finance.advances.pay','finance.advances.settle_create','finance.advances.settle_post','finance.advances.reverse'];$q=$pdo->prepare('DELETE FROM permissions WHERE permission_key=?');foreach($keys as $key)$q->execute([$key]);
    },
];
