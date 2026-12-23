<?php
declare(strict_types=1);

return [
    'description' => 'Add assigned service tickets, operational targets and dispatch history.',
    'up' => static function (PDO $pdo): void {
        $pdo->exec("CREATE TABLE service_tickets (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            organization_id BIGINT UNSIGNED NOT NULL,
            title VARCHAR(200) NOT NULL,
            description TEXT NOT NULL,
            site VARCHAR(255) NOT NULL,
            contact VARCHAR(200) NOT NULL,
            priority VARCHAR(16) NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'New',
            assigned_to INT UNSIGNED NULL,
            created_by INT UNSIGNED NOT NULL,
            response_due_at DATETIME NULL,
            resolution_due_at DATETIME NULL,
            first_response_at DATETIME NULL,
            resolved_at DATETIME NULL,
            version INT UNSIGNED NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_service_assignee(assigned_to,status,id),
            INDEX idx_service_status(status,updated_at),
            FOREIGN KEY(organization_id) REFERENCES crm_organizations(id),
            FOREIGN KEY(assigned_to) REFERENCES auth_users(id),
            FOREIGN KEY(created_by) REFERENCES auth_users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE service_ticket_events (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            ticket_id BIGINT UNSIGNED NOT NULL,
            action_key VARCHAR(24) NOT NULL,
            from_status VARCHAR(20) NULL,
            to_status VARCHAR(20) NOT NULL,
            assignee_before INT UNSIGNED NULL,
            assignee_after INT UNSIGNED NULL,
            note TEXT NOT NULL,
            actor_id INT UNSIGNED NOT NULL,
            recorded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_service_event(ticket_id,id),
            FOREIGN KEY(ticket_id) REFERENCES service_tickets(id),
            FOREIGN KEY(actor_id) REFERENCES auth_users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $permission=$pdo->prepare("INSERT INTO permissions(permission_key,module_key,action_key,description,is_sensitive,created_at)
            VALUES(?,'operations',?,?,0,NOW())");
        $grant=$pdo->prepare("INSERT INTO role_permissions(role_id,permission_id,visibility_scope)
            SELECT id,?,? FROM roles WHERE role_key=?");
        foreach ([
            'view'=>'View permitted service tickets and history',
            'create'=>'Log service tickets',
            'assign'=>'Dispatch and escalate service tickets',
            'work'=>'Acknowledge and resolve service tickets',
            'close'=>'Close and reopen service tickets',
        ] as $action=>$description) {
            $permission->execute(['operations.tickets.'.$action,$action.'_ticket',$description]);
            $id=(int)$pdo->lastInsertId();
            $grant->execute([$id,'all','admin']);
            if (in_array($action,['view','work'],true)) {
                $grant->execute([$id,'assigned','engineer']);
            }
        }
    },
    'down' => static function (PDO $pdo): void {
        if ((int)$pdo->query('SELECT COUNT(*) FROM service_tickets')->fetchColumn()>0) {
            throw new RuntimeException('Preserve service ticket history before rolling back this migration.');
        }
        $pdo->exec('DROP TABLE service_ticket_events, service_tickets');
        $pdo->exec("DELETE FROM permissions WHERE permission_key IN ('operations.tickets.view','operations.tickets.create','operations.tickets.assign','operations.tickets.work','operations.tickets.close')");
    },
];
