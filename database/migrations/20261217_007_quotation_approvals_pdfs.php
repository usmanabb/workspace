<?php

declare(strict_types=1);

return [
    'description' => 'Add controlled quotation approvals, immutable accepted state and retained revision PDFs.',
    'up' => static function (PDO $pdo): void {
        $pdo->exec("CREATE TABLE IF NOT EXISTS quotation_workflows (
            quote_id INT UNSIGNED PRIMARY KEY,
            revision_no INT NOT NULL,
            workflow_state VARCHAR(30) NOT NULL DEFAULT 'Draft',
            source_revision_no INT NULL,
            submitted_by INT UNSIGNED NULL,
            submitted_at DATETIME NULL,
            approved_by INT UNSIGNED NULL,
            approved_at DATETIME NULL,
            sent_by INT UNSIGNED NULL,
            sent_at DATETIME NULL,
            accepted_by INT UNSIGNED NULL,
            accepted_at DATETIME NULL,
            decision_note VARCHAR(2000) NOT NULL DEFAULT '',
            version INT NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            INDEX idx_quote_workflow_state(workflow_state,updated_at),
            CONSTRAINT fk_quote_workflow_quote FOREIGN KEY(quote_id) REFERENCES quotations(id) ON DELETE CASCADE,
            CONSTRAINT fk_quote_workflow_submitter FOREIGN KEY(submitted_by) REFERENCES auth_users(id) ON DELETE SET NULL,
            CONSTRAINT fk_quote_workflow_approver FOREIGN KEY(approved_by) REFERENCES auth_users(id) ON DELETE SET NULL,
            CONSTRAINT fk_quote_workflow_sender FOREIGN KEY(sent_by) REFERENCES auth_users(id) ON DELETE SET NULL,
            CONSTRAINT fk_quote_workflow_accepter FOREIGN KEY(accepted_by) REFERENCES auth_users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS quotation_workflow_events (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            quote_id INT UNSIGNED NOT NULL,
            revision_no INT NOT NULL,
            from_state VARCHAR(30) NULL,
            to_state VARCHAR(30) NOT NULL,
            action_key VARCHAR(40) NOT NULL,
            note VARCHAR(2000) NOT NULL DEFAULT '',
            actor_id INT UNSIGNED NULL,
            recorded_at DATETIME NOT NULL,
            INDEX idx_quote_workflow_events(quote_id,revision_no,id),
            CONSTRAINT fk_quote_workflow_event_quote FOREIGN KEY(quote_id) REFERENCES quotations(id) ON DELETE CASCADE,
            CONSTRAINT fk_quote_workflow_event_actor FOREIGN KEY(actor_id) REFERENCES auth_users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS quotation_pdfs (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            quote_id INT UNSIGNED NOT NULL,
            revision_no INT NOT NULL,
            verification_code VARCHAR(40) NOT NULL UNIQUE,
            file_name VARCHAR(180) NOT NULL,
            mime_type VARCHAR(60) NOT NULL DEFAULT 'application/pdf',
            sha256 CHAR(64) NOT NULL,
            byte_size INT UNSIGNED NOT NULL,
            pdf_data LONGBLOB NOT NULL,
            generated_by INT UNSIGNED NULL,
            generated_at DATETIME NOT NULL,
            UNIQUE KEY uq_quotation_pdf_revision(quote_id,revision_no),
            CONSTRAINT fk_quotation_pdf_quote FOREIGN KEY(quote_id) REFERENCES quotations(id) ON DELETE RESTRICT,
            CONSTRAINT fk_quotation_pdf_generator FOREIGN KEY(generated_by) REFERENCES auth_users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $now=date('Y-m-d H:i:s');
        $permissions=[
            ['sales.quotations.submit','sales','submit_quotation','Submit a quotation revision for approval.',1],
            ['sales.quotations.approve','sales','approve_quotation','Approve or return a submitted quotation revision.',1],
            ['sales.quotations.transition','sales','transition_quotation','Mark an approved quotation sent, accepted, declined or expired.',1],
            ['sales.quotations.amend','sales','amend_quotation','Open a controlled amendment from a locked quotation revision.',1],
        ];
        $permission=$pdo->prepare('INSERT INTO permissions(permission_key,module_key,action_key,description,is_sensitive,created_at) VALUES(?,?,?,?,?,?) ON DUPLICATE KEY UPDATE module_key=VALUES(module_key),action_key=VALUES(action_key),description=VALUES(description),is_sensitive=VALUES(is_sensitive)');
        foreach($permissions as [$key,$module,$action,$description,$sensitive])$permission->execute([$key,$module,$action,$description,$sensitive,$now]);
        $roles=[];foreach($pdo->query('SELECT id,role_key FROM roles')->fetchAll() as $row)$roles[$row['role_key']]=(int)$row['id'];
        $grant=$pdo->prepare('INSERT INTO role_permissions(role_id,permission_id,visibility_scope) SELECT ?,id,? FROM permissions WHERE permission_key=? ON DUPLICATE KEY UPDATE visibility_scope=VALUES(visibility_scope)');
        foreach(array_column($permissions,0) as $key)$grant->execute([$roles['admin'],'all',$key]);
        foreach(['sales','legacy_staff'] as $role){$scope=$role==='sales'?'team':'own';foreach(['sales.quotations.submit','sales.quotations.transition','sales.quotations.amend'] as $key)$grant->execute([$roles[$role],$scope,$key]);}
    },
    'down' => static function (PDO $pdo): void {
        $pdo->exec('DROP TABLE IF EXISTS quotation_pdfs');
        $pdo->exec('DROP TABLE IF EXISTS quotation_workflow_events');
        $pdo->exec('DROP TABLE IF EXISTS quotation_workflows');
        $delete=$pdo->prepare('DELETE FROM permissions WHERE permission_key=?');
        foreach(['sales.quotations.submit','sales.quotations.approve','sales.quotations.transition','sales.quotations.amend'] as $key)$delete->execute([$key]);
    },
];
