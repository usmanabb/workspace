<?php
require __DIR__.'/lib.php';
auth_require();

$module = $_GET['module'] ?? '';
$modules = dt_module_groups();
if (!is_string($module) || !isset($modules[$module])) {
    http_response_code(404);
    exit('Module not found.');
}
[$name, $icon, $features] = $modules[$module];
$features = dt_visible_features($features);
if (!$features) auth_denied();
if ($module === 'hr') {
    header('Location: hr.php');
    exit;
}

if ($module === 'crm' && dt_module_dashboard_preview()) {
    require __DIR__ . '/app/Core/CrmDashboard.php';
    return;
}

if (dt_module_dashboard_preview()) {
    $dashboard = $module;
    require __DIR__ . '/app/Core/ModuleDashboard.php';
    return;
}

$metrics = [
    'crm'=>['Organisations','crm.organizations.view','crm_organizations o','1=1',['o.created_by','o.account_manager_id','o.team_id'],'organizations.php'],
    'sales'=>['Open opportunities','sales.opportunities.view','sales_opportunities o JOIN sales_opportunity_stages s ON s.id=o.stage_id',
        's.is_won=0 AND s.is_lost=0',['o.created_by','o.assigned_to','o.team_id'],'opportunities.php?open=1'],
    'catalogue'=>['Active products & services','catalog.items.view','catalog_items i','i.active=1',[],'catalog.php'],
    'procurement'=>['Purchase orders','procurement.orders.view','purchase_orders o','1=1',['o.created_by'],'purchase-orders.php'],
    'finance'=>['Customer invoices','finance.invoices.view','customer_invoices i JOIN sales_orders o ON o.id=i.order_id',
        '1=1',['i.created_by','o.assigned_to','o.team_id'],'customer-invoices.php'],
    'engineering'=>['Service tickets','operations.tickets.view','service_tickets t','1=1',['t.created_by','t.assigned_to'],'service-tickets.php'],
];
[$metricName, $permission, $source, $where, $columns, $metricUrl] = $metrics[$module];
$count = null;
if (auth_can($permission)) {
    [$scope,$args] = $columns ? auth_scope($permission, ...$columns) : ['1=1', []];
    $statement = connection()->prepare("SELECT COUNT(*) FROM {$source} WHERE ({$scope}) AND ({$where})");
    $statement->execute($args);
    $count = (int)$statement->fetchColumn();
}
head($name);
?>
<div class="page-title"><h1><?=h($name)?></h1></div>
<?php if ($count !== null): ?>
<section class="stats dt-dashboard-metrics" aria-label="<?=h($name)?> metrics">
    <a class="card dt-dashboard-metric" href="<?=h($metricUrl)?>"><small><?=h($metricName)?></small><strong><?=number_format($count)?></strong></a>
</section>
<?php endif ?>
<section class="card dt-dashboard-modules">
    <h2>Features</h2><div class="dt-module-grid">
    <?php foreach ($features as [$label,$url]): ?>
        <a href="<?=h($url)?>"><strong><?=h($label)?></strong></a>
    <?php endforeach ?>
    </div>
</section>
<?php foot(); ?>
