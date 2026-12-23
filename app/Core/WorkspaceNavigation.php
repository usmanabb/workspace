<?php

function dt_visible_features(array $features): array
{
    return array_filter($features, static function (array $feature): bool {
        foreach (explode('|', $feature[2]) as $permission) {
            if ($permission === 'hr.view:all' && dt_module_dashboard_preview() && !dt_hr_dashboard_role()) {
                continue;
            }
            if (str_ends_with($permission, ':all')
                ? auth_permission_scope(substr($permission, 0, -4)) === 'all'
                : auth_can($permission)) {
                return true;
            }
        }
        return false;
    });
}

function dt_module_groups(): array
{
    return [
        'crm' => ['CRM', '◎', [
            ['Organisations','organizations.php','crm.organizations.view',['organization-view.php','organization-edit.php','contact-edit.php','location-edit.php','organization-timeline.php','interaction-edit.php']],
            ['Tasks','tasks.php','crm.tasks.view',['task-edit.php']],
            ['Customer register','customers.php','crm.customers.view',['customer-view.php','customer-edit.php']],
            ['Activities & follow-ups','calls.php','crm.activities.view',['call-edit.php']],
        ]],
        'sales' => ['Sales', '↗', [
            ['Opportunities','opportunities.php','sales.opportunities.view',['opportunity-view.php','opportunity-edit.php']],
            ['Quotations','index.php','sales.quotations.view',['edit.php','view.php','revisions.php','profit.php']],
            ['Sales orders','sales-orders.php','sales.orders.view',['sales-order-view.php','sales-order-edit.php']],
            ['Sales reports','sales-report.php','sales.orders.view|sales.opportunities.view'],
        ]],
        'catalogue' => ['Catalogue', '▤', [
            ['Products & services','catalog.php','catalog.items.view',['catalog-item-edit.php']],
            ['Price lists','price-lists.php','catalog.prices.view'],
        ]],
        'procurement' => ['Procurement', '⇄', [
            ['Vendors','vendors.php','procurement.vendors.view:all',['vendor-edit.php']],
            ['Supplier quotations','vendor-quotes.php','procurement.supplier_quotes.view',['vendor-quote-view.php','vendor-quote-edit.php']],
            ['Purchase orders','purchase-orders.php','procurement.orders.view',['purchase-order-view.php','purchase-order-edit.php']],
            ['Procurement report','operations-report.php?report=procurement','procurement.orders.view'],
        ]],
        'finance' => ['Finance', '≡', [
            ['Customer invoices','customer-invoices.php','finance.invoices.view',['customer-invoice-view.php','customer-invoice-edit.php','customer-credit-note-view.php','customer-credit-note-create.php']],
            ['Customer receipts','customer-receipts.php','finance.receipts.view',['customer-receipt-view.php','customer-receipt-edit.php','customer-receipt-allocation.php']],
            ['Vendor bills','vendor-bills.php','finance.vendor_bills.view',['vendor-bill-view.php','vendor-bill-edit.php','vendor-credit-note-view.php','vendor-credit-note-create.php','vendor-credit-allocation.php']],
            ['Supplier payments','supplier-payments.php','finance.vendor_payments.view',['supplier-payment-view.php','supplier-payment-edit.php','supplier-payment-allocation.php']],
            ['Expenses','expenses.php','finance.expenses.view',['expense-edit.php','expense-view.php','expense-reimbursement-edit.php','expense-credit-edit.php']],
            ['Employee advances','employee-advances.php','finance.advances.view',['employee-advance-edit.php','employee-advance-view.php']],
            ['Recognized gross profit','profit-recognition.php','finance.recognition.view'],
            ['Engineering labour costing','labour-costing.php','finance.labour.view:all'],
            ['AMC billing','amc-billing.php','finance.amc.prepare:all|operations.amc.manage:all'],
        ]],
        'engineering' => ['Engineering', '⚙', [
            ['Service desk','service-tickets.php','operations.tickets.view',['service-visits.php','service-sla.php','service-addenda.php']],
            ['Service performance','operations-report.php?report=service','operations.tickets.view'],
            ['Projects','engineering-projects.php','operations.projects.view'],
            ['Customer assets','customer-assets.php','operations.projects.view'],
            ['AMC contracts','amc-contracts.php','operations.amc.manage',['amc-usage.php']],
        ]],
        'hr' => ['Human resources', '♙', [
            ['Employees','hr.php?section=employees','hr.view:all'],
            ['Payroll runs','hr.php?section=payroll','hr.view:all'],
            ['Salary certificates','hr.php?section=certificates','hr.view:all'],
        ]],
    ];
}

function dt_settings_groups(): array
{
    return [
        'general' => ['General', [
            ['Company profile','company-settings.php','admin.company.manage:all'],
            ['Manage users','users.php','admin.users.manage'],
            ['Roles & permissions','roles.php','admin.roles.manage'],
            ['Teams & assignments','teams.php','admin.teams.manage',['assignments.php']],
            ['Administrator MFA recovery','mfa-admin.php','admin.users.manage'],
            ['Document numbering','number-sequences.php','admin.number_sequences.manage'],
            ['Audit logs','activity.php','admin.audit.view'],
        ]],
        'crm' => ['CRM', [
            ['Opportunity pipeline','pipeline.php','admin.pipeline.manage'],
            ['CRM reconciliation','reconciliation.php','admin.crm_reconciliation.manage'],
        ]],
        'sales' => ['Sales', [
            ['Catalogue categories','catalog-categories.php','catalog.categories.manage'],
            ['Price list administration','price-lists.php','catalog.prices.manage',['price-list-edit.php']],
        ]],
        'procurement' => ['Procurement', [
            ['Purchase document numbering','number-sequences.php','admin.number_sequences.manage'],
        ]],
        'finance' => ['Finance', [
            ['Taxes, currencies & exchange rates','finance-settings.php','finance.settings.view'],
        ]],
        'engineering' => ['Engineering', [
            ['AMC contracts and SLA policies','amc-contracts.php','operations.amc.manage:all'],
            ['Engineering labour rate controls','labour-costing.php','finance.labour.manage:all'],
        ]],
    ];
}

function dt_module_home(string $key): string
{
    return $key === 'hr' ? 'hr.php' : 'module.php?module=' . $key;
}

function dt_feature_matches(array $feature, string $script): bool
{
    $route = parse_url($feature[1], PHP_URL_PATH);
    if (in_array($script, $feature[3] ?? [], true)) return true;
    if ($route !== $script) return false;
    parse_str((string)parse_url($feature[1], PHP_URL_QUERY), $query);
    if ($script === 'operations-report.php') {
        return ($query['report'] ?? '') === ($_GET['report'] ?? (auth_can('procurement.orders.view') ? 'procurement' : 'service'));
    }
    foreach ($query as $key => $value) {
        if (($_GET[$key] ?? null) !== $value) return false;
    }
    return true;
}

function dt_navigation_item(string $href, string $label, string $icon, string $current = ''): void
{
    echo '<li class="nav-item"><a class="nav-link' . ($current ? ' active' : '') . '" href="' . h($href) . '"'
        . ($current ? ' aria-current="' . h($current) . '"' : '')
        . ' title="' . h($label) . '" aria-label="' . h($label) . '"><span class="dt-nav-icon" aria-hidden="true">'
        . h($icon) . '</span><span class="nav-link-title">' . h($label) . '</span></a></li>';
}

function dt_render_navigation(string $script, string $companyName, ?int $logoRevision): string
{
    $settings = dt_settings_groups();
    $settingsKey = '';
    $moduleKey = '';
    $moduleName = '';
    $moduleHome = '';
    $subpage = '';
    $hasSettings = false;
    foreach ($settings as $key => [$label, $features]) {
        $features = dt_visible_features($features);
        if ($features) $hasSettings = true;
        foreach ($features as $feature) {
            if ($script !== 'price-lists.php' && $script !== 'amc-contracts.php'
                && $script !== 'labour-costing.php' && dt_feature_matches($feature, $script)) {
                $settingsKey = $key;
                break 2;
            }
        }
    }
    if ($script === 'settings.php') $settingsKey = (string) ($_GET['section'] ?? 'general');
    $modules = dt_module_groups();
    if (!$settingsKey) {
        foreach ($modules as $key => [$name, $icon, $features]) {
            if (($script === 'module.php' && ($_GET['module'] ?? '') === $key) || ($script === 'hr.php' && $key === 'hr')) {
                $moduleKey = $key;
                $moduleName = $name;
                $moduleHome = dt_module_home($key);
                break;
            }
            foreach ($features as $feature) {
                if (!dt_feature_matches($feature, $script)) continue;
                $moduleKey = $key;
                $moduleName = $name;
                $moduleHome = dt_module_home($key);
                if ($script !== parse_url($feature[1], PHP_URL_PATH) && dt_visible_features([$feature])) $subpage = $feature;
                break 2;
            }
        }
    }
    if ($script === 'hr.php') {
        foreach ($modules['hr'][2] as $feature) {
            if (dt_feature_matches($feature, $script)) $subpage = $feature;
        }
    }

    echo '<body class="layout-fluid dt-app"><div class="page"><aside class="navbar navbar-vertical navbar-expand-lg dt-sidebar" data-bs-theme="dark"><div class="container-fluid">'
        . '<div class="dt-sidebar-brand"><a class="navbar-brand" href="workspace.php">'
        . ($logoRevision
            ? '<img src="company-logo.php?revision=' . $logoRevision . '" alt="' . h($companyName) . '" class="navbar-brand-image">'
            : '<span class="dt-sidebar-name">' . h($companyName) . '</span>')
        . '</a>'
        . '<button type="button" class="dt-sidebar-toggle" data-sidebar-toggle aria-controls="dt-sidebar-menu" aria-expanded="true" aria-label="Collapse sidebar" title="Collapse sidebar">&#8249;</button></div>'
        . '<nav class="collapse navbar-collapse" id="dt-sidebar-menu" aria-label="Workspace"><ul class="navbar-nav pt-lg-2">';
    if (auth_can('workspace.view')) dt_navigation_item('workspace.php', 'Dashboard', '▦', $script === 'workspace.php' ? 'page' : '');
    foreach ($modules as $key => [$name, $icon, $features]) {
        $features = dt_visible_features($features);
        if (!$features) continue;
        $active = $moduleKey === $key;
        $atHome = $script === 'module.php' || ($script === 'hr.php' && !$subpage);
        dt_navigation_item(dt_module_home($key), $name, $icon, $active ? ($atHome ? 'page' : 'location') : '');
        if (!$active) continue;
        echo '<li class="dt-sidebar-submenu"><ul>';
        foreach ($features as $feature) {
            $exact = parse_url($feature[1], PHP_URL_PATH) === $script && dt_feature_matches($feature, $script);
            dt_navigation_item($feature[1], $feature[0], '', $exact ? 'page' : (dt_feature_matches($feature,$script) ? 'location' : ''));
        }
        echo '</ul></li>';
    }
    if (auth_can('notifications.view')) dt_navigation_item('notifications.php', 'Notifications', '◷', $script === 'notifications.php' ? 'page' : '');
    if ($hasSettings) dt_navigation_item('settings.php', 'Settings', '⚙', $settingsKey ? ($script === 'settings.php' ? 'page' : 'location') : '');
    echo '</ul></nav></div></aside>';

    $trail = ['Dashboard' => 'workspace.php'];
    if ($script === 'workspace.php') return '<li class="breadcrumb-item active" aria-current="page">Dashboard</li>';
    if ($settingsKey && $script !== 'settings.php') {
        $trail['Settings'] = 'settings.php';
        $trail[$settings[$settingsKey][0]] = 'settings.php?section=' . $settingsKey;
        if ($script === 'users.php' && !empty($_GET['id'])) $trail['Manage users'] = 'users.php';
    } elseif ($moduleKey && $script !== 'module.php' && ($script !== 'hr.php' || $subpage)) {
        $trail[$moduleName] = $moduleHome;
    }
    if ($subpage && $script !== 'hr.php') $trail[$subpage[0]] = $subpage[1];
    $html = '';
    foreach ($trail as $label => $url) $html .= '<li class="breadcrumb-item"><a href="' . h($url) . '">' . h($label) . '</a></li>';
    return $html;
}
