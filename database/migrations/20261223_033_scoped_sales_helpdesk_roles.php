<?php
declare(strict_types=1);

return [
    'description' => 'Add own-record Sales and assigned-ticket Helpdesk roles with direct own-quotation issuance.',
    'up' => static function (PDO $pdo): void {
        $pdo->prepare("INSERT IGNORE INTO permissions
            (permission_key,module_key,action_key,description,is_sensitive,created_at)
            VALUES ('sales.quotations.release_own','sales','release_own_quotation','Issue a customer quotation you created and generate its PDF without an approval request.',1,NOW())")
            ->execute();
        $role = $pdo->prepare('INSERT IGNORE INTO roles(role_key,name,description,system_role,active,created_at,updated_at)
            VALUES(?,?,?,1,1,NOW(),NOW())');
        $role->execute(['sales_own','Sales (own records)','Manage your own customers, leads, opportunities, quotations and sales orders. Issue your own quotations.']);
        $role->execute(['helpdesk_assigned','Helpdesk / Engineering (assigned tickets)','View and work on tickets assigned to you.']);

        $sales = array_fill_keys([
            'crm.customers.view','crm.customers.update',
            'crm.organizations.view','crm.organizations.update',
            'crm.contacts.view','crm.contacts.update','crm.locations.view','crm.locations.update',
            'crm.activities.view','crm.activities.update','crm.tasks.view','crm.tasks.update',
            'sales.opportunities.view','sales.opportunities.update',
            'sales.quotations.view','sales.quotations.update','sales.quotations.release_own','sales.quotations.transition','sales.quotations.amend',
            'sales.orders.view','sales.orders.create','sales.orders.update',
        ],'own') + array_fill_keys([
            'workspace.view','global.search','notifications.view','catalog.items.view','catalog.prices.view',
            'crm.customers.create','crm.organizations.create','crm.contacts.create','crm.locations.create',
            'crm.activities.create','crm.tasks.create','sales.opportunities.create','sales.quotations.create',
        ],'all');

        $grant = $pdo->prepare('INSERT IGNORE INTO role_permissions(role_id,permission_id,visibility_scope)
            SELECT r.id,p.id,? FROM roles r CROSS JOIN permissions p WHERE r.role_key=? AND p.permission_key=?');
        foreach ($sales as $permission => $scope) {
            $grant->execute([$scope,'sales_own',$permission]);
        }
        $grant->execute(['all','admin','sales.quotations.release_own']);
        $grant->execute(['all','helpdesk_assigned','workspace.view']);
        $grant->execute(['assigned','helpdesk_assigned','operations.tickets.view']);
        $grant->execute(['assigned','helpdesk_assigned','operations.tickets.work']);
    },
    'down' => static function (PDO $pdo): void {
        if ($pdo->query("SELECT 1 FROM user_roles ur JOIN roles r ON r.id=ur.role_id
            WHERE r.role_key IN ('sales_own','helpdesk_assigned') LIMIT 1")->fetchColumn()) {
            throw new RuntimeException('Reassign users before removing these roles.');
        }
        $pdo->exec("DELETE FROM roles WHERE role_key IN ('sales_own','helpdesk_assigned')");
        $pdo->exec("DELETE FROM permissions WHERE permission_key='sales.quotations.release_own'");
    },
];
