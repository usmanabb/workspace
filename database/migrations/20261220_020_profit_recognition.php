<?php
declare(strict_types=1);

return [
    'description' => 'Add evidence-backed gross profit recognition and independent review.',
    'up' => static function(PDO $pdo): void {
        $pdo->exec("CREATE TABLE profit_recognitions (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            invoice_id BIGINT UNSIGNED NOT NULL,
            active_slot TINYINT NULL DEFAULT 1,
            status VARCHAR(24) NOT NULL DEFAULT 'Submitted',
            recognized_date DATE NOT NULL,
            evidence_reference VARCHAR(255) NOT NULL,
            rationale VARCHAR(2000) NOT NULL,
            evidence_sha256 CHAR(64) NOT NULL,
            evidence_pdf LONGBLOB NOT NULL,
            revenue_aed DECIMAL(20,2) NOT NULL,
            direct_cost_aed DECIMAL(20,2) NOT NULL,
            created_by INT UNSIGNED NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_recognition_active_invoice(invoice_id,active_slot),
            INDEX idx_recognition_date(recognized_date,id),
            FOREIGN KEY(invoice_id) REFERENCES customer_invoices(id),
            FOREIGN KEY(created_by) REFERENCES auth_users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE profit_recognition_costs (
            recognition_id BIGINT UNSIGNED NOT NULL,
            source_kind VARCHAR(12) NOT NULL,
            source_id BIGINT UNSIGNED NOT NULL,
            source_reference VARCHAR(120) NOT NULL,
            amount_aed DECIMAL(20,2) NOT NULL,
            active_slot TINYINT NULL DEFAULT 1,
            PRIMARY KEY(recognition_id,source_kind,source_id),
            UNIQUE KEY uq_recognition_active_cost(source_kind,source_id,active_slot),
            FOREIGN KEY(recognition_id) REFERENCES profit_recognitions(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE profit_recognition_events (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            recognition_id BIGINT UNSIGNED NOT NULL,
            action_key VARCHAR(32) NOT NULL,
            note VARCHAR(2000) NOT NULL,
            actor_id INT UNSIGNED NOT NULL,
            recorded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_recognition_event(recognition_id,id),
            FOREIGN KEY(recognition_id) REFERENCES profit_recognitions(id),
            FOREIGN KEY(actor_id) REFERENCES auth_users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $permission = $pdo->prepare("INSERT INTO permissions(permission_key,module_key,action_key,description,is_sensitive,created_at)
            VALUES(?,'finance',?,?,1,NOW())");
        $grant = $pdo->prepare("INSERT INTO role_permissions(role_id,permission_id,visibility_scope)
            SELECT id,?,'all' FROM roles WHERE role_key IN (?,?)");
        foreach ([
            ['view','View recognized gross profit and exceptions','admin','accountant'],
            ['prepare','Prepare recognition and request corrections','accountant','accountant'],
            ['approve','Independently approve recognition and corrections','admin','accountant'],
        ] as [$action,$description,$role,$other]) {
            $permission->execute(['finance.recognition.'.$action,$action.'_recognition',$description]);
            $grant->execute([(int)$pdo->lastInsertId(),$role,$other]);
        }
    },
    'down' => static function(PDO $pdo): void {
        if ((int)$pdo->query('SELECT COUNT(*) FROM profit_recognitions')->fetchColumn() > 0) {
            throw new RuntimeException('Export recognition records and plan a data-preserving rollback before removing this migration.');
        }
        $pdo->exec('DROP TABLE profit_recognition_events, profit_recognition_costs, profit_recognitions');
        $pdo->exec("DELETE FROM permissions WHERE permission_key IN ('finance.recognition.view','finance.recognition.prepare','finance.recognition.approve')");
    },
];
