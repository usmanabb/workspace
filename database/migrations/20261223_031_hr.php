<?php
declare(strict_types=1);

return [
    'description' => 'HR employee records, protected documents and payroll',
    'up' => static function (PDO $pdo): void {
        $tables = [
            'hr_employees' => "employee_code VARCHAR(60) NOT NULL UNIQUE, full_name VARCHAR(200) NOT NULL,
                nationality VARCHAR(100) NOT NULL, passport_number VARCHAR(80) NOT NULL,
                job_title VARCHAR(160) NOT NULL, department VARCHAR(120) NOT NULL,
                employment_type ENUM('Full time','Part time','Contractor','Intern') NOT NULL,
                join_date DATE NOT NULL, status ENUM('Active','Terminated','Resigned','On leave') NOT NULL,
                deployment_location VARCHAR(180) NOT NULL",
            'hr_banks' => "employee_id INT UNSIGNED NOT NULL, bank_name VARCHAR(180) NOT NULL,
                account_holder VARCHAR(200) NOT NULL, iban VARCHAR(80) NOT NULL,
                swift VARCHAR(30) NOT NULL, account_type VARCHAR(50) NOT NULL, active BOOLEAN NOT NULL,
                FOREIGN KEY(employee_id) REFERENCES hr_employees(id) ON DELETE CASCADE",
            'hr_salaries' => "employee_id INT UNSIGNED NOT NULL, basic DECIMAL(10,2) NOT NULL,
                housing DECIMAL(10,2) NOT NULL, transport DECIMAL(10,2) NOT NULL, other DECIMAL(10,2) NOT NULL,
                effective_from DATE NOT NULL, effective_to DATE NULL,
                UNIQUE KEY(employee_id,effective_from),
                FOREIGN KEY(employee_id) REFERENCES hr_employees(id) ON DELETE CASCADE",
            'hr_documents' => "employee_id INT UNSIGNED NOT NULL, document_type VARCHAR(100) NOT NULL,
                filename VARCHAR(200) NOT NULL, expiry DATE NULL, mime VARCHAR(60) NOT NULL, content MEDIUMBLOB NOT NULL,
                FOREIGN KEY(employee_id) REFERENCES hr_employees(id) ON DELETE CASCADE",
            'hr_runs' => "year SMALLINT UNSIGNED NOT NULL, month TINYINT UNSIGNED NOT NULL,
                status ENUM('Draft','Processing','Completed') NOT NULL DEFAULT 'Draft', UNIQUE KEY(year,month)",
            'hr_payslips' => "employee_id INT UNSIGNED NOT NULL, run_id INT UNSIGNED NOT NULL,
                net_salary DECIMAL(12,2) NOT NULL, pdf MEDIUMBLOB NOT NULL,
                UNIQUE KEY(run_id,employee_id), FOREIGN KEY(employee_id) REFERENCES hr_employees(id),
                FOREIGN KEY(run_id) REFERENCES hr_runs(id) ON DELETE CASCADE",
            'hr_certificates' => "employee_id INT UNSIGNED NOT NULL, reference VARCHAR(100) NOT NULL UNIQUE,
                purpose VARCHAR(200) NOT NULL, issue_date DATE NOT NULL, pdf MEDIUMBLOB NOT NULL,
                FOREIGN KEY(employee_id) REFERENCES hr_employees(id)",
        ];
        foreach ($tables as $table => $columns) {
            $pdo->exec("CREATE TABLE IF NOT EXISTS {$table} (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, {$columns}
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        }

        $pdo->exec("INSERT IGNORE INTO roles(role_key,name,description,system_role,active,created_at,updated_at)
            VALUES('hr','HR','Manage employees, payroll and employee documents.',1,1,NOW(),NOW())");
        $permission = $pdo->prepare("INSERT IGNORE INTO permissions
            (permission_key,module_key,action_key,description,is_sensitive,created_at) VALUES(?,'hr',?,?,1,NOW())");
        $permission->execute(['hr.view', 'view', 'View employee records and download HR documents.']);
        $permission->execute(['hr.manage', 'manage', 'Manage employees, documents, certificates and payroll.']);
        $pdo->exec("INSERT IGNORE INTO role_permissions(role_id,permission_id,visibility_scope)
            SELECT r.id,p.id,'all' FROM roles r CROSS JOIN permissions p
            WHERE (r.role_key IN ('admin','hr') AND p.module_key='hr')
                OR (r.role_key='hr' AND p.permission_key='workspace.view')");
    },
    'down' => static function (PDO $pdo): void {
        foreach (['hr_employees', 'hr_runs'] as $table) {
            if ($pdo->query("SELECT COUNT(*) FROM {$table}")->fetchColumn() > 0) {
                throw new RuntimeException('Preserve HR records before rolling back.');
            }
        }
        $pdo->exec("DELETE FROM permissions WHERE module_key='hr'");
        $pdo->exec("DELETE FROM roles WHERE role_key='hr'");
        $pdo->exec('DROP TABLE hr_certificates, hr_payslips, hr_runs, hr_documents, hr_salaries, hr_banks, hr_employees');
    },
];
