<?php
declare(strict_types=1);

return [
    'description'=>'Add engineering projects, assigned project tasks and a customer asset register.',
    'up'=>static function(PDO $pdo): void {
        $pdo->exec("CREATE TABLE engineering_projects (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            organization_id BIGINT UNSIGNED NOT NULL,
            name VARCHAR(180) NOT NULL, summary TEXT NOT NULL, site VARCHAR(255) NOT NULL,
            status VARCHAR(16) NOT NULL DEFAULT 'Active', due_date DATE NULL,
            assigned_to INT UNSIGNED NULL, created_by INT UNSIGNED NOT NULL,
            created_at DATETIME NOT NULL, completed_at DATETIME NULL,
            INDEX idx_project_lead(assigned_to,status,id),
            UNIQUE KEY uq_project_org(id,organization_id),
            FOREIGN KEY(organization_id) REFERENCES crm_organizations(id),
            FOREIGN KEY(assigned_to) REFERENCES auth_users(id),
            FOREIGN KEY(created_by) REFERENCES auth_users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE engineering_project_tasks (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            project_id BIGINT UNSIGNED NOT NULL, title VARCHAR(180) NOT NULL, instructions TEXT NOT NULL,
            assigned_to INT UNSIGNED NOT NULL, status VARCHAR(16) NOT NULL DEFAULT 'Open',
            due_date DATE NULL, created_by INT UNSIGNED NOT NULL, created_at DATETIME NOT NULL,
            version INT UNSIGNED NOT NULL DEFAULT 1,
            INDEX idx_project_task_assignee(assigned_to,project_id),
            INDEX idx_project_tasks(project_id,status,id),
            FOREIGN KEY(project_id) REFERENCES engineering_projects(id),
            FOREIGN KEY(assigned_to) REFERENCES auth_users(id),
            FOREIGN KEY(created_by) REFERENCES auth_users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE engineering_task_events (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            task_id BIGINT UNSIGNED NOT NULL, action_key VARCHAR(16) NOT NULL,
            assigned_to INT UNSIGNED NOT NULL, note VARCHAR(2000) NOT NULL,
            actor_id INT UNSIGNED NOT NULL, recorded_at DATETIME NOT NULL,
            INDEX idx_engineering_task_events(task_id,id),
            FOREIGN KEY(task_id) REFERENCES engineering_project_tasks(id),
            FOREIGN KEY(assigned_to) REFERENCES auth_users(id),
            FOREIGN KEY(actor_id) REFERENCES auth_users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE customer_assets (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            organization_id BIGINT UNSIGNED NOT NULL, asset_tag VARCHAR(80) NOT NULL,
            name VARCHAR(180) NOT NULL, category VARCHAR(100) NOT NULL,
            model VARCHAR(160) NOT NULL, serial_number VARCHAR(160) NOT NULL, site VARCHAR(255) NOT NULL,
            commissioned_date DATE NULL, retired_at DATETIME NULL, retired_by INT UNSIGNED NULL,
            created_by INT UNSIGNED NOT NULL, created_at DATETIME NOT NULL,
            UNIQUE KEY uq_customer_asset_tag(organization_id,asset_tag),
            UNIQUE KEY uq_customer_asset_org(id,organization_id),
            FOREIGN KEY(organization_id) REFERENCES crm_organizations(id),
            FOREIGN KEY(created_by) REFERENCES auth_users(id),
            FOREIGN KEY(retired_by) REFERENCES auth_users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE engineering_project_assets (
            project_id BIGINT UNSIGNED NOT NULL, asset_id BIGINT UNSIGNED NOT NULL,
            organization_id BIGINT UNSIGNED NOT NULL, linked_by INT UNSIGNED NOT NULL, linked_at DATETIME NOT NULL,
            PRIMARY KEY(project_id,asset_id), INDEX idx_project_asset_reverse(asset_id,project_id),
            FOREIGN KEY(project_id,organization_id) REFERENCES engineering_projects(id,organization_id),
            FOREIGN KEY(asset_id,organization_id) REFERENCES customer_assets(id,organization_id),
            FOREIGN KEY(linked_by) REFERENCES auth_users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $permission=$pdo->prepare("INSERT INTO permissions(permission_key,module_key,action_key,description,is_sensitive,created_at)
            VALUES(?,'operations',?,?,0,NOW())");
        $grant=$pdo->prepare("INSERT INTO role_permissions(role_id,permission_id,visibility_scope)
            SELECT id,?,? FROM roles WHERE role_key=?");
        foreach (['view'=>'View permitted engineering projects, tasks and assets',
            'manage'=>'Manage engineering projects, assignments and assets',
            'work'=>'Update assigned engineering project tasks'] as $action=>$description) {
            $permission->execute(['operations.projects.'.$action,$action.'_engineering_projects',$description]);
            $id=(int)$pdo->lastInsertId();
            $grant->execute([$id,'all','admin']);
            if ($action!=='manage') { $grant->execute([$id,'assigned','engineer']); }
        }
    },
    'down'=>static function(PDO $pdo): void {
        if ((int)$pdo->query('SELECT (SELECT COUNT(*) FROM engineering_projects)+(SELECT COUNT(*) FROM customer_assets)')->fetchColumn()>0) {
            throw new RuntimeException('Preserve operational records before rolling back.');
        }
        $pdo->exec('DROP TABLE engineering_project_assets, engineering_task_events, engineering_project_tasks, customer_assets, engineering_projects');
        $pdo->exec("DELETE FROM permissions WHERE permission_key IN ('operations.projects.view','operations.projects.manage','operations.projects.work')");
    },
];
