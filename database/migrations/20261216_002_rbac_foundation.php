<?php

declare(strict_types=1);

return [
    'description' => 'Create database-driven roles, permissions, scopes, teams and transitional user mappings.',
    'up' => static function (PDO $pdo): void {
        $pdo->exec("CREATE TABLE IF NOT EXISTS roles (
            id SMALLINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            role_key VARCHAR(50) NOT NULL UNIQUE,
            name VARCHAR(100) NOT NULL,
            description VARCHAR(500) NOT NULL DEFAULT '',
            system_role TINYINT NOT NULL DEFAULT 0,
            active TINYINT NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS permissions (
            id SMALLINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            permission_key VARCHAR(120) NOT NULL UNIQUE,
            module_key VARCHAR(50) NOT NULL,
            action_key VARCHAR(50) NOT NULL,
            description VARCHAR(500) NOT NULL DEFAULT '',
            is_sensitive TINYINT NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            INDEX idx_permissions_module(module_key,permission_key)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS role_permissions (
            role_id SMALLINT UNSIGNED NOT NULL,
            permission_id SMALLINT UNSIGNED NOT NULL,
            visibility_scope VARCHAR(10) NOT NULL DEFAULT 'none',
            PRIMARY KEY(role_id,permission_id),
            CONSTRAINT fk_role_permissions_role FOREIGN KEY(role_id) REFERENCES roles(id) ON DELETE CASCADE,
            CONSTRAINT fk_role_permissions_permission FOREIGN KEY(permission_id) REFERENCES permissions(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS user_roles (
            user_id INT UNSIGNED NOT NULL,
            role_id SMALLINT UNSIGNED NOT NULL,
            assigned_by INT UNSIGNED NULL,
            assigned_at DATETIME NOT NULL,
            PRIMARY KEY(user_id,role_id),
            INDEX idx_user_roles_role(role_id,user_id),
            CONSTRAINT fk_user_roles_user FOREIGN KEY(user_id) REFERENCES auth_users(id) ON DELETE CASCADE,
            CONSTRAINT fk_user_roles_role FOREIGN KEY(role_id) REFERENCES roles(id) ON DELETE CASCADE,
            CONSTRAINT fk_user_roles_actor FOREIGN KEY(assigned_by) REFERENCES auth_users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS teams (
            id SMALLINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(100) NOT NULL UNIQUE,
            active TINYINT NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS team_members (
            team_id SMALLINT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NOT NULL,
            added_at DATETIME NOT NULL,
            PRIMARY KEY(team_id,user_id),
            INDEX idx_team_members_user(user_id,team_id),
            CONSTRAINT fk_team_members_team FOREIGN KEY(team_id) REFERENCES teams(id) ON DELETE CASCADE,
            CONSTRAINT fk_team_members_user FOREIGN KEY(user_id) REFERENCES auth_users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $now = date('Y-m-d H:i:s');
        $roles = [
            ['admin', 'Admin', 'Full authorised business access and administration.', 1],
            ['sales', 'Sales', 'Sales and CRM access configured through scoped permissions.', 1],
            ['engineer', 'Engineer / Technician', 'Assigned operational and customer-contact access without commercial data.', 1],
            ['legacy_staff', 'Legacy Staff', 'Compatibility role preserving Phase 1 staff access until an administrator reviews assignments.', 1],
        ];
        $roleStatement = $pdo->prepare(
            'INSERT INTO roles(role_key,name,description,system_role,active,created_at,updated_at) VALUES(?,?,?,?,1,?,?) ' .
            'ON DUPLICATE KEY UPDATE name=VALUES(name),description=VALUES(description),system_role=VALUES(system_role),active=1,updated_at=VALUES(updated_at)'
        );
        foreach ($roles as [$key, $name, $description, $system]) {
            $roleStatement->execute([$key, $name, $description, $system, $now, $now]);
        }

        $permissions = [
            ['workspace.view', 'workspace', 'view', 'Open the company dashboard.', 0],
            ['global.search', 'workspace', 'search', 'Use permission-filtered global search.', 0],
            ['crm.customers.view', 'crm', 'view', 'View customer and lead records.', 0],
            ['crm.customers.create', 'crm', 'create', 'Create customer and lead records.', 0],
            ['crm.customers.update', 'crm', 'update', 'Update customer and lead records.', 0],
            ['crm.activities.view', 'crm', 'view_activities', 'View calls, activities and follow-ups.', 0],
            ['crm.activities.create', 'crm', 'create_activities', 'Create calls, activities and follow-ups.', 0],
            ['crm.activities.update', 'crm', 'update_activities', 'Update calls, activities and follow-ups.', 0],
            ['crm.activities.assign', 'crm', 'assign_activities', 'Assign activity ownership to another user.', 1],
            ['sales.quotations.view', 'sales', 'view_quotations', 'View customer quotations.', 0],
            ['sales.quotations.create', 'sales', 'create_quotations', 'Create and duplicate customer quotations.', 0],
            ['sales.quotations.update', 'sales', 'update_quotations', 'Update customer quotations and create revisions.', 0],
            ['sales.costs.view', 'sales', 'view_costs', 'View and enter internal item and other costs.', 1],
            ['sales.profit.view', 'sales', 'view_profit', 'View estimated profit and margin.', 1],
            ['procurement.vendors.view', 'procurement', 'view_vendors', 'View vendors.', 1],
            ['procurement.vendors.create', 'procurement', 'create_vendors', 'Create vendors.', 1],
            ['procurement.vendors.update', 'procurement', 'update_vendors', 'Update vendors and terms.', 1],
            ['procurement.supplier_quotes.view', 'procurement', 'view_supplier_quotes', 'View supplier quotations and supplier pricing.', 1],
            ['procurement.supplier_quotes.create', 'procurement', 'create_supplier_quotes', 'Create supplier quotations.', 1],
            ['procurement.supplier_quotes.update', 'procurement', 'update_supplier_quotes', 'Update supplier quotations.', 1],
            ['procurement.vendor_payments.record', 'procurement', 'record_vendor_payments', 'Record and void vendor payment tracking records.', 1],
            ['reports.calls.export', 'reports', 'export_calls', 'Export call reports to CSV.', 1],
            ['admin.users.manage', 'administration', 'manage_users', 'Create, reset, enable and disable users.', 1],
            ['admin.roles.manage', 'administration', 'manage_roles', 'Assign roles and configure permission scopes.', 1],
            ['admin.audit.view', 'administration', 'view_audit', 'View application audit history.', 1],
        ];
        $permissionStatement = $pdo->prepare(
            'INSERT INTO permissions(permission_key,module_key,action_key,description,is_sensitive,created_at) VALUES(?,?,?,?,?,?) ' .
            'ON DUPLICATE KEY UPDATE module_key=VALUES(module_key),action_key=VALUES(action_key),description=VALUES(description),is_sensitive=VALUES(is_sensitive)'
        );
        foreach ($permissions as [$key, $module, $action, $description, $sensitive]) {
            $permissionStatement->execute([$key, $module, $action, $description, $sensitive, $now]);
        }

        $roleIds = [];
        foreach ($pdo->query('SELECT id,role_key FROM roles')->fetchAll() as $row) {
            $roleIds[$row['role_key']] = (int) $row['id'];
        }
        $permissionIds = [];
        foreach ($pdo->query('SELECT id,permission_key FROM permissions')->fetchAll() as $row) {
            $permissionIds[$row['permission_key']] = (int) $row['id'];
        }

        $grants = [
            'admin' => array_fill_keys(array_keys($permissionIds), 'all'),
            'legacy_staff' => [
                'workspace.view' => 'all', 'global.search' => 'all',
                'crm.customers.view' => 'all', 'crm.customers.create' => 'all', 'crm.customers.update' => 'own',
                'crm.activities.view' => 'all', 'crm.activities.create' => 'all', 'crm.activities.update' => 'own',
                'sales.quotations.view' => 'all', 'sales.quotations.create' => 'all', 'sales.quotations.update' => 'own',
                'sales.costs.view' => 'own', 'sales.profit.view' => 'own',
                'procurement.vendors.view' => 'all', 'procurement.vendors.create' => 'all', 'procurement.vendors.update' => 'all',
                'procurement.supplier_quotes.view' => 'all', 'procurement.supplier_quotes.create' => 'all',
                'procurement.supplier_quotes.update' => 'own', 'procurement.vendor_payments.record' => 'own',
                'reports.calls.export' => 'all',
            ],
            'sales' => [
                'workspace.view' => 'all', 'global.search' => 'all',
                'crm.customers.view' => 'all', 'crm.customers.create' => 'all', 'crm.customers.update' => 'own',
                'crm.activities.view' => 'all', 'crm.activities.create' => 'all', 'crm.activities.update' => 'own',
                'sales.quotations.view' => 'all', 'sales.quotations.create' => 'all', 'sales.quotations.update' => 'own',
                'sales.costs.view' => 'own', 'sales.profit.view' => 'own',
                'reports.calls.export' => 'all',
            ],
            'engineer' => [
                'workspace.view' => 'all', 'global.search' => 'assigned',
                'crm.customers.view' => 'assigned', 'crm.activities.view' => 'assigned',
            ],
        ];
        $grantStatement = $pdo->prepare(
            'INSERT INTO role_permissions(role_id,permission_id,visibility_scope) VALUES(?,?,?) ' .
            'ON DUPLICATE KEY UPDATE visibility_scope=VALUES(visibility_scope)'
        );
        foreach ($grants as $roleKey => $permissionScopes) {
            foreach ($permissionScopes as $permissionKey => $scope) {
                $grantStatement->execute([$roleIds[$roleKey], $permissionIds[$permissionKey], $scope]);
            }
        }

        $assign = $pdo->prepare('INSERT IGNORE INTO user_roles(user_id,role_id,assigned_by,assigned_at) VALUES(?,?,NULL,?)');
        foreach ($pdo->query("SELECT id,role FROM auth_users WHERE active=1")->fetchAll() as $user) {
            $roleKey = $user['role'] === 'owner' ? 'admin' : 'legacy_staff';
            $assign->execute([(int) $user['id'], $roleIds[$roleKey], $now]);
        }
    },
    'down' => static function (PDO $pdo): void {
        $pdo->exec('DROP TABLE IF EXISTS team_members');
        $pdo->exec('DROP TABLE IF EXISTS teams');
        $pdo->exec('DROP TABLE IF EXISTS user_roles');
        $pdo->exec('DROP TABLE IF EXISTS role_permissions');
        $pdo->exec('DROP TABLE IF EXISTS permissions');
        $pdo->exec('DROP TABLE IF EXISTS roles');
    },
];
