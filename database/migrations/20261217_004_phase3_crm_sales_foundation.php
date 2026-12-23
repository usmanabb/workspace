<?php

declare(strict_types=1);

return [
    'description' => 'Add the Phase 3 CRM organisation, opportunity pipeline and assigned-task foundation without replacing legacy customer records.',
    'up' => static function (PDO $pdo): void {
        $pdo->exec("CREATE TABLE IF NOT EXISTS crm_organizations (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            legacy_customer_id INT UNSIGNED NULL,
            legal_name VARCHAR(200) NOT NULL,
            industry VARCHAR(200) NOT NULL DEFAULT '',
            tax_registration_number VARCHAR(100) NOT NULL DEFAULT '',
            lifecycle_stage VARCHAR(40) NOT NULL DEFAULT 'Prospect',
            requirement TEXT NOT NULL,
            notes TEXT NOT NULL,
            created_by INT UNSIGNED NOT NULL,
            account_manager_id INT UNSIGNED NULL,
            team_id SMALLINT UNSIGNED NULL,
            source_updated_at DATETIME NULL,
            version INT NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            UNIQUE KEY uq_crm_org_legacy_customer(legacy_customer_id),
            INDEX idx_crm_org_name(legal_name),
            INDEX idx_crm_org_manager(account_manager_id),
            INDEX idx_crm_org_team(team_id),
            CONSTRAINT fk_crm_org_legacy FOREIGN KEY(legacy_customer_id) REFERENCES customers(id) ON DELETE RESTRICT,
            CONSTRAINT fk_crm_org_manager FOREIGN KEY(account_manager_id) REFERENCES auth_users(id) ON DELETE SET NULL,
            CONSTRAINT fk_crm_org_team FOREIGN KEY(team_id) REFERENCES teams(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $pdo->exec("CREATE TABLE IF NOT EXISTS crm_contacts (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            organization_id BIGINT UNSIGNED NOT NULL,
            source_key VARCHAR(30) NULL,
            full_name VARCHAR(200) NOT NULL DEFAULT '',
            job_title VARCHAR(150) NOT NULL DEFAULT '',
            email VARCHAR(200) NOT NULL DEFAULT '',
            phone VARCHAR(100) NOT NULL DEFAULT '',
            whatsapp VARCHAR(100) NOT NULL DEFAULT '',
            is_primary TINYINT NOT NULL DEFAULT 0,
            active TINYINT NOT NULL DEFAULT 1,
            created_by INT UNSIGNED NOT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            UNIQUE KEY uq_crm_contact_source(organization_id,source_key),
            INDEX idx_crm_contact_org(organization_id,active,is_primary),
            INDEX idx_crm_contact_email(email),
            CONSTRAINT fk_crm_contact_org FOREIGN KEY(organization_id) REFERENCES crm_organizations(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $pdo->exec("CREATE TABLE IF NOT EXISTS crm_locations (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            organization_id BIGINT UNSIGNED NOT NULL,
            source_key VARCHAR(30) NULL,
            label VARCHAR(100) NOT NULL DEFAULT 'Primary',
            address_text TEXT NOT NULL,
            emirate VARCHAR(100) NOT NULL DEFAULT '',
            location_type VARCHAR(30) NOT NULL DEFAULT 'general',
            is_primary TINYINT NOT NULL DEFAULT 0,
            active TINYINT NOT NULL DEFAULT 1,
            created_by INT UNSIGNED NOT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            UNIQUE KEY uq_crm_location_source(organization_id,source_key),
            INDEX idx_crm_location_org(organization_id,active,is_primary),
            CONSTRAINT fk_crm_location_org FOREIGN KEY(organization_id) REFERENCES crm_organizations(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $pdo->exec("CREATE TABLE IF NOT EXISTS sales_opportunity_stages (
            id SMALLINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            stage_key VARCHAR(50) NOT NULL UNIQUE,
            name VARCHAR(100) NOT NULL,
            sort_order SMALLINT UNSIGNED NOT NULL,
            probability_percent TINYINT UNSIGNED NOT NULL DEFAULT 0,
            active TINYINT NOT NULL DEFAULT 1,
            is_won TINYINT NOT NULL DEFAULT 0,
            is_lost TINYINT NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            UNIQUE KEY uq_opportunity_stage_order(sort_order)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $pdo->exec("CREATE TABLE IF NOT EXISTS sales_opportunities (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            organization_id BIGINT UNSIGNED NOT NULL,
            title VARCHAR(200) NOT NULL,
            stage_id SMALLINT UNSIGNED NOT NULL,
            estimated_value DECIMAL(15,2) NULL,
            currency CHAR(3) NOT NULL DEFAULT 'AED',
            expected_close_date DATE NULL,
            description TEXT NOT NULL,
            created_by INT UNSIGNED NOT NULL,
            assigned_to INT UNSIGNED NULL,
            team_id SMALLINT UNSIGNED NULL,
            closed_at DATETIME NULL,
            version INT NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            INDEX idx_opportunity_org(organization_id),
            INDEX idx_opportunity_stage(stage_id,expected_close_date),
            INDEX idx_opportunity_assigned(assigned_to),
            INDEX idx_opportunity_team(team_id),
            CONSTRAINT fk_opportunity_org FOREIGN KEY(organization_id) REFERENCES crm_organizations(id) ON DELETE RESTRICT,
            CONSTRAINT fk_opportunity_stage FOREIGN KEY(stage_id) REFERENCES sales_opportunity_stages(id) ON DELETE RESTRICT,
            CONSTRAINT fk_opportunity_assigned FOREIGN KEY(assigned_to) REFERENCES auth_users(id) ON DELETE SET NULL,
            CONSTRAINT fk_opportunity_team FOREIGN KEY(team_id) REFERENCES teams(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $pdo->exec("CREATE TABLE IF NOT EXISTS sales_opportunity_stage_history (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            opportunity_id BIGINT UNSIGNED NOT NULL,
            from_stage_id SMALLINT UNSIGNED NULL,
            to_stage_id SMALLINT UNSIGNED NOT NULL,
            changed_by INT UNSIGNED NOT NULL,
            changed_at DATETIME NOT NULL,
            note VARCHAR(500) NOT NULL DEFAULT '',
            INDEX idx_opportunity_history(opportunity_id,changed_at),
            CONSTRAINT fk_opportunity_history_opportunity FOREIGN KEY(opportunity_id) REFERENCES sales_opportunities(id) ON DELETE CASCADE,
            CONSTRAINT fk_opportunity_history_from FOREIGN KEY(from_stage_id) REFERENCES sales_opportunity_stages(id) ON DELETE RESTRICT,
            CONSTRAINT fk_opportunity_history_to FOREIGN KEY(to_stage_id) REFERENCES sales_opportunity_stages(id) ON DELETE RESTRICT
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $pdo->exec("CREATE TABLE IF NOT EXISTS crm_tasks (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            organization_id BIGINT UNSIGNED NULL,
            opportunity_id BIGINT UNSIGNED NULL,
            title VARCHAR(200) NOT NULL,
            description TEXT NOT NULL,
            due_date DATE NULL,
            priority VARCHAR(10) NOT NULL DEFAULT 'Normal',
            status VARCHAR(20) NOT NULL DEFAULT 'Open',
            created_by INT UNSIGNED NOT NULL,
            assigned_to INT UNSIGNED NULL,
            team_id SMALLINT UNSIGNED NULL,
            completed_at DATETIME NULL,
            version INT NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            INDEX idx_crm_task_due(status,due_date),
            INDEX idx_crm_task_org(organization_id),
            INDEX idx_crm_task_opportunity(opportunity_id),
            INDEX idx_crm_task_assigned(assigned_to),
            INDEX idx_crm_task_team(team_id),
            CONSTRAINT fk_crm_task_org FOREIGN KEY(organization_id) REFERENCES crm_organizations(id) ON DELETE SET NULL,
            CONSTRAINT fk_crm_task_opportunity FOREIGN KEY(opportunity_id) REFERENCES sales_opportunities(id) ON DELETE SET NULL,
            CONSTRAINT fk_crm_task_assigned FOREIGN KEY(assigned_to) REFERENCES auth_users(id) ON DELETE SET NULL,
            CONSTRAINT fk_crm_task_team FOREIGN KEY(team_id) REFERENCES teams(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $now = date('Y-m-d H:i:s');
        $stage = $pdo->prepare(
            'INSERT INTO sales_opportunity_stages(stage_key,name,sort_order,probability_percent,active,is_won,is_lost,created_at,updated_at) VALUES(?,?,?,?,1,?,?,?,?) ' .
            'ON DUPLICATE KEY UPDATE name=VALUES(name),probability_percent=VALUES(probability_percent),is_won=VALUES(is_won),is_lost=VALUES(is_lost),updated_at=VALUES(updated_at)'
        );
        foreach ([
            ['discovery', 'Discovery', 10, 10, 0, 0],
            ['qualified', 'Qualified', 20, 25, 0, 0],
            ['proposal', 'Proposal', 30, 50, 0, 0],
            ['negotiation', 'Negotiation', 40, 75, 0, 0],
            ['won', 'Won', 50, 100, 1, 0],
            ['lost', 'Lost', 60, 0, 0, 1],
        ] as [$key, $name, $order, $probability, $won, $lost]) {
            $stage->execute([$key, $name, $order, $probability, $won, $lost, $now, $now]);
        }

        $pdo->exec("INSERT INTO crm_organizations(
                legacy_customer_id,legal_name,industry,tax_registration_number,lifecycle_stage,requirement,notes,
                created_by,account_manager_id,team_id,source_updated_at,version,created_at,updated_at
            )
            SELECT c.id,c.company,c.industry,c.trn,c.stage,c.requirement,c.notes,c.created_by,c.assigned_to,c.team_id,c.updated_at,c.version,'{$now}','{$now}'
            FROM customers c
            ON DUPLICATE KEY UPDATE
                legal_name=VALUES(legal_name),industry=VALUES(industry),tax_registration_number=VALUES(tax_registration_number),
                lifecycle_stage=VALUES(lifecycle_stage),requirement=VALUES(requirement),notes=VALUES(notes),created_by=VALUES(created_by),
                account_manager_id=VALUES(account_manager_id),team_id=VALUES(team_id),source_updated_at=VALUES(source_updated_at),version=VALUES(version),updated_at=VALUES(updated_at)");

        $pdo->exec("INSERT INTO crm_contacts(organization_id,source_key,full_name,email,phone,whatsapp,is_primary,active,created_by,created_at,updated_at)
            SELECT o.id,'legacy-primary',c.contact,c.email,c.phone,c.whatsapp,1,1,c.created_by,'{$now}','{$now}'
            FROM customers c JOIN crm_organizations o ON o.legacy_customer_id=c.id
            WHERE TRIM(c.contact)<>'' OR TRIM(c.email)<>'' OR TRIM(c.phone)<>'' OR TRIM(c.whatsapp)<>''
            ON DUPLICATE KEY UPDATE full_name=VALUES(full_name),email=VALUES(email),phone=VALUES(phone),whatsapp=VALUES(whatsapp),created_by=VALUES(created_by),updated_at=VALUES(updated_at)");

        $pdo->exec("INSERT INTO crm_locations(organization_id,source_key,label,address_text,emirate,location_type,is_primary,active,created_by,created_at,updated_at)
            SELECT o.id,'legacy-primary','Primary',c.address,c.emirate,'general',1,1,c.created_by,'{$now}','{$now}'
            FROM customers c JOIN crm_organizations o ON o.legacy_customer_id=c.id
            WHERE TRIM(c.address)<>'' OR TRIM(c.emirate)<>''
            ON DUPLICATE KEY UPDATE address_text=VALUES(address_text),emirate=VALUES(emirate),created_by=VALUES(created_by),updated_at=VALUES(updated_at)");

        $permissions = [
            ['crm.organizations.view', 'crm', 'view_organizations', 'View normalized organisation records.', 0],
            ['crm.organizations.create', 'crm', 'create_organizations', 'Create organisation records.', 0],
            ['crm.organizations.update', 'crm', 'update_organizations', 'Update organisation records.', 0],
            ['crm.contacts.view', 'crm', 'view_contacts', 'View organisation contacts.', 0],
            ['crm.contacts.create', 'crm', 'create_contacts', 'Create organisation contacts.', 0],
            ['crm.contacts.update', 'crm', 'update_contacts', 'Update organisation contacts.', 0],
            ['crm.locations.view', 'crm', 'view_locations', 'View organisation locations.', 0],
            ['crm.locations.create', 'crm', 'create_locations', 'Create organisation locations.', 0],
            ['crm.locations.update', 'crm', 'update_locations', 'Update organisation locations.', 0],
            ['crm.tasks.view', 'crm', 'view_tasks', 'View CRM tasks.', 0],
            ['crm.tasks.create', 'crm', 'create_tasks', 'Create CRM tasks.', 0],
            ['crm.tasks.update', 'crm', 'update_tasks', 'Update CRM tasks.', 0],
            ['crm.tasks.assign', 'crm', 'assign_tasks', 'Assign CRM tasks to another user or team.', 1],
            ['sales.opportunities.view', 'sales', 'view_opportunities', 'View sales opportunities.', 0],
            ['sales.opportunities.create', 'sales', 'create_opportunities', 'Create sales opportunities.', 0],
            ['sales.opportunities.update', 'sales', 'update_opportunities', 'Update sales opportunities.', 0],
            ['sales.opportunities.assign', 'sales', 'assign_opportunities', 'Assign opportunities to another user or team.', 1],
            ['admin.pipeline.manage', 'administration', 'manage_pipeline', 'Configure sales opportunity stages.', 1],
        ];
        $permission = $pdo->prepare(
            'INSERT INTO permissions(permission_key,module_key,action_key,description,is_sensitive,created_at) VALUES(?,?,?,?,?,?) ' .
            'ON DUPLICATE KEY UPDATE module_key=VALUES(module_key),action_key=VALUES(action_key),description=VALUES(description),is_sensitive=VALUES(is_sensitive)'
        );
        foreach ($permissions as [$key, $module, $action, $description, $sensitive]) {
            $permission->execute([$key, $module, $action, $description, $sensitive, $now]);
        }

        $roleIds = [];
        foreach ($pdo->query('SELECT id,role_key FROM roles')->fetchAll() as $row) $roleIds[$row['role_key']] = (int) $row['id'];
        $grant = $pdo->prepare('INSERT INTO role_permissions(role_id,permission_id,visibility_scope) SELECT ?,id,? FROM permissions WHERE permission_key=? ON DUPLICATE KEY UPDATE visibility_scope=VALUES(visibility_scope)');
        $keys = array_column($permissions, 0);
        foreach ($keys as $key) $grant->execute([$roleIds['admin'], 'all', $key]);
        foreach ([
            'crm.organizations.view'=>'all','crm.organizations.create'=>'all','crm.organizations.update'=>'own',
            'crm.contacts.view'=>'all','crm.contacts.create'=>'all','crm.contacts.update'=>'own',
            'crm.locations.view'=>'all','crm.locations.create'=>'all','crm.locations.update'=>'own',
            'crm.tasks.view'=>'all','crm.tasks.create'=>'all','crm.tasks.update'=>'own',
            'sales.opportunities.view'=>'all','sales.opportunities.create'=>'all','sales.opportunities.update'=>'own',
        ] as $key => $scope) $grant->execute([$roleIds['legacy_staff'], $scope, $key]);
        foreach ([
            'crm.organizations.view'=>'team','crm.organizations.create'=>'all','crm.organizations.update'=>'team',
            'crm.contacts.view'=>'team','crm.contacts.create'=>'all','crm.contacts.update'=>'team',
            'crm.locations.view'=>'team','crm.locations.create'=>'all','crm.locations.update'=>'team',
            'crm.tasks.view'=>'team','crm.tasks.create'=>'all','crm.tasks.update'=>'team',
            'sales.opportunities.view'=>'team','sales.opportunities.create'=>'all','sales.opportunities.update'=>'team',
        ] as $key => $scope) $grant->execute([$roleIds['sales'], $scope, $key]);
        foreach (['crm.organizations.view','crm.contacts.view','crm.locations.view','crm.tasks.view','crm.tasks.update'] as $key) {
            $grant->execute([$roleIds['engineer'], 'assigned', $key]);
        }
    },
    'down' => static function (PDO $pdo): void {
        $pdo->exec('DROP TABLE IF EXISTS crm_tasks');
        $pdo->exec('DROP TABLE IF EXISTS sales_opportunity_stage_history');
        $pdo->exec('DROP TABLE IF EXISTS sales_opportunities');
        $pdo->exec('DROP TABLE IF EXISTS sales_opportunity_stages');
        $pdo->exec('DROP TABLE IF EXISTS crm_locations');
        $pdo->exec('DROP TABLE IF EXISTS crm_contacts');
        $pdo->exec('DROP TABLE IF EXISTS crm_organizations');
        $keys = [
            'crm.organizations.view','crm.organizations.create','crm.organizations.update',
            'crm.contacts.view','crm.contacts.create','crm.contacts.update',
            'crm.locations.view','crm.locations.create','crm.locations.update',
            'crm.tasks.view','crm.tasks.create','crm.tasks.update','crm.tasks.assign',
            'sales.opportunities.view','sales.opportunities.create','sales.opportunities.update','sales.opportunities.assign',
            'admin.pipeline.manage',
        ];
        $delete = $pdo->prepare('DELETE FROM permissions WHERE permission_key=?');
        foreach ($keys as $key) $delete->execute([$key]);
    },
];
