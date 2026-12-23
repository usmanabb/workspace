<?php
declare(strict_types=1);

return [
    'description'=>'Add finance-only labour rates and immutable cost snapshots for recorded site visits.',
    'up'=>static function(PDO $pdo): void {
        $pdo->exec("CREATE TABLE engineering_labour_rates (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            engineer_id INT UNSIGNED NOT NULL,
            effective_date DATE NOT NULL,
            hourly_aed DECIMAL(12,2) NOT NULL,
            reason VARCHAR(500) NOT NULL,
            created_by INT UNSIGNED NOT NULL,
            created_at DATETIME NOT NULL,
            INDEX idx_labour_rate_lookup(engineer_id,effective_date,id),
            FOREIGN KEY(engineer_id) REFERENCES auth_users(id),
            FOREIGN KEY(created_by) REFERENCES auth_users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE engineering_visit_costs (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            visit_id BIGINT UNSIGNED NOT NULL,
            engineer_id INT UNSIGNED NOT NULL,
            rate_id BIGINT UNSIGNED NOT NULL,
            started_at DATETIME NOT NULL,
            ended_at DATETIME NOT NULL,
            minutes INT UNSIGNED NOT NULL,
            hourly_aed DECIMAL(12,2) NOT NULL,
            cost_aed DECIMAL(15,2) NOT NULL,
            active_slot TINYINT NULL DEFAULT 1,
            created_by INT UNSIGNED NOT NULL,
            created_at DATETIME NOT NULL,
            reversed_by INT UNSIGNED NULL,
            reversed_at DATETIME NULL,
            reversal_reason VARCHAR(500) NULL,
            UNIQUE KEY uq_visit_active_cost(visit_id,active_slot),
            INDEX idx_labour_overlap(engineer_id,active_slot,started_at,ended_at),
            FOREIGN KEY(visit_id) REFERENCES service_visits(id),
            FOREIGN KEY(engineer_id) REFERENCES auth_users(id),
            FOREIGN KEY(rate_id) REFERENCES engineering_labour_rates(id),
            FOREIGN KEY(created_by) REFERENCES auth_users(id),
            FOREIGN KEY(reversed_by) REFERENCES auth_users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $permission=$pdo->prepare("INSERT INTO permissions(permission_key,module_key,action_key,description,is_sensitive,created_at)
            VALUES(?,'finance',?,?,1,NOW())");
        $grant=$pdo->prepare("INSERT INTO role_permissions(role_id,permission_id,visibility_scope)
            SELECT id,?,'all' FROM roles WHERE role_key IN ('admin','accountant')");
        foreach (['view'=>'View engineering labour rates and recorded visit costs',
            'manage'=>'Record dated rates, cost service visits and reverse visit cost entries'] as $action=>$description) {
            $permission->execute(['finance.labour.'.$action,$action.'_engineering_labour',$description]);
            $grant->execute([(int)$pdo->lastInsertId()]);
        }
    },
    'down'=>static function(PDO $pdo): void {
        if ((int)$pdo->query('SELECT (SELECT COUNT(*) FROM engineering_labour_rates)+(SELECT COUNT(*) FROM engineering_visit_costs)')->fetchColumn()>0) {
            throw new RuntimeException('Preserve labour costing records before rolling back.');
        }
        $pdo->exec('DROP TABLE engineering_visit_costs, engineering_labour_rates');
        $pdo->exec("DELETE FROM permissions WHERE permission_key IN ('finance.labour.view','finance.labour.manage')");
    },
];
