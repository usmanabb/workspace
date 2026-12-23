<?php
// Included by the authenticated module and HR controllers.
$pdo = connection();
$panels = [];

$addPanel = static function (
    string $label,
    string $listUrl,
    string $recordUrl,
    array $scope,
    string $source,
    string $fields,
    string $order,
    string $filter = '1=1'
) use ($pdo, &$panels): void {
    [$where, $parameters] = $scope;
    $records = "FROM $source WHERE ($where) AND ($filter)";
    $query = $pdo->prepare("SELECT COUNT(*) $records");
    $query->execute($parameters);
    $count = (int) $query->fetchColumn();

    $query = $pdo->prepare("SELECT $fields $records ORDER BY $order LIMIT 5");
    $query->execute($parameters);
    $panels[] = [
        'label' => $label, 'count' => $count, 'list' => $listUrl,
        'detail' => $recordUrl, 'rows' => $query->fetchAll(),
    ];
};

$actions = [];
$all = ['1=1', []];

switch ($dashboard) {
    case 'sales':
        if (auth_can('sales.opportunities.view')) {
            $addPanel('Open opportunities', 'opportunities.php?open=1', 'opportunity-view.php?id=',
                auth_scope('sales.opportunities.view','o.created_by','o.assigned_to','o.team_id'),
                'sales_opportunities o JOIN sales_opportunity_stages s ON s.id=o.stage_id
                    JOIN crm_organizations g ON g.id=o.organization_id',
                'o.id,o.title AS title,g.legal_name AS detail,s.name AS state',
                'o.updated_at DESC,o.id DESC', 's.is_won=0 AND s.is_lost=0');
        }
        if (auth_can('sales.quotations.view')) {
            $addPanel('Customer quotations', 'index.php', 'view.php?id=',
                auth_scope('sales.quotations.view','q.created_by'),
                'quotations q LEFT JOIN quotation_workflows w ON w.quote_id=q.id',
                'q.id,q.number AS title,q.customer AS detail,COALESCE(w.workflow_state,q.status) AS state',
                'q.updated_at DESC,q.id DESC');
        }
        if (auth_can('sales.orders.view')) {
            $addPanel('Sales orders', 'sales-orders.php', 'sales-order-view.php?id=',
                auth_scope('sales.orders.view','o.created_by','o.assigned_to','o.team_id'),
                'sales_orders o JOIN quotations q ON q.id=o.source_quote_id',
                'o.id,o.order_number AS title,q.customer AS detail,o.status AS state',
                'o.created_at DESC,o.id DESC');
        }
        if (auth_can('sales.opportunities.create')) $actions['New opportunity'] = 'opportunity-edit.php';
        if (auth_can('sales.quotations.create')) $actions['New quotation'] = 'edit.php';
        break;

    case 'catalogue':
        if (auth_can('catalog.items.view')) {
            $addPanel('Active products and services', 'catalog.php?active=1', 'catalog.php?active=all&record=', $all,
                'catalog_items i LEFT JOIN catalog_categories c ON c.id=i.category_id',
                'i.id,i.name AS title,i.item_code AS detail,COALESCE(c.name,i.item_type) AS state',
                'i.updated_at DESC,i.id DESC', 'i.active=1');
        }
        if (auth_can('catalog.prices.view')) {
            $addPanel('Price lists', 'price-lists.php', 'price-lists.php?record=', $all,
                'sales_price_lists pl',
                "pl.id,pl.name AS title,CONCAT(pl.code,' / ',pl.currency) AS detail,IF(pl.active,'Active','Inactive') AS state",
                'pl.active DESC,pl.currency,pl.is_default DESC,pl.name,pl.id');
        }
        if (auth_can('catalog.items.create')) $actions['New item'] = 'catalog-item-edit.php';
        if (auth_can('catalog.prices.manage')) $actions['New price list'] = 'price-list-edit.php';
        break;

    case 'procurement':
        if (auth_permission_scope('procurement.vendors.view') === 'all') {
            $addPanel('Active vendors', 'vendors.php?active=1', 'vendors.php?record=', $all,
                'vendors v', 'v.id,v.company AS title,COALESCE(NULLIF(v.contact,\'\'),v.phone) AS detail,v.category AS state',
                'v.id DESC', 'v.active=1');
        }
        if (auth_can('procurement.supplier_quotes.view')) {
            $addPanel('Supplier quotations', 'vendor-quotes.php', 'vendor-quote-view.php?id=',
                auth_scope('procurement.supplier_quotes.view','q.created_by'),
                'vendor_quotes q JOIN vendors v ON v.id=q.vendor_id',
                'q.id,q.number AS title,v.company AS detail,q.status AS state', 'q.updated_at DESC,q.id DESC');
        }
        if (auth_can('procurement.orders.view')) {
            $addPanel('Purchase orders', 'purchase-orders.php', 'purchase-order-view.php?id=',
                auth_scope('procurement.orders.view','o.created_by'),
                'purchase_orders o JOIN vendor_quotes q ON q.id=o.source_quote_id JOIN vendors v ON v.id=q.vendor_id',
                'o.id,o.order_number AS title,v.company AS detail,o.status AS state', 'o.updated_at DESC,o.id DESC');
        }
        if (auth_can('procurement.vendors.create')) $actions['Register vendor'] = 'vendor-edit.php';
        if (auth_can('procurement.supplier_quotes.create')) $actions['Add supplier quotation'] = 'vendor-quote-edit.php';
        break;

    case 'finance':
        if (auth_can('finance.invoices.view')) {
            $addPanel('Customer invoices', 'customer-invoices.php', 'customer-invoice-view.php?id=',
                auth_scope('finance.invoices.view','i.created_by','o.assigned_to','o.team_id'),
                'customer_invoices i JOIN sales_orders o ON o.id=i.order_id',
                'i.id,COALESCE(i.invoice_number,i.draft_reference) AS title,o.order_number AS detail,i.status AS state',
                'i.updated_at DESC,i.id DESC');
        }
        if (auth_can('finance.receipts.view')) {
            $addPanel('Customer receipts', 'customer-receipts.php', 'customer-receipt-view.php?id=',
                auth_scope('finance.receipts.view','r.created_by','r.assigned_to','r.team_id'),
                'customer_receipts r', 'r.id,COALESCE(r.receipt_number,r.draft_reference) AS title,r.customer_name AS detail,r.status AS state',
                'r.updated_at DESC,r.id DESC');
        }
        if (auth_can('finance.vendor_bills.view')) {
            $addPanel('Vendor bills', 'vendor-bills.php', 'vendor-bill-view.php?id=',
                auth_scope('finance.vendor_bills.view','b.created_by'),
                'vendor_bills b JOIN vendors v ON v.id=b.vendor_id JOIN purchase_orders o ON o.id=b.purchase_order_id',
                'b.id,COALESCE(b.bill_number,b.draft_reference) AS title,v.company AS detail,b.status AS state',
                'b.updated_at DESC,b.id DESC');
        }
        if (auth_can('finance.vendor_payments.view')) {
            $addPanel('Supplier payments', 'supplier-payments.php', 'supplier-payment-view.php?id=',
                auth_scope('finance.vendor_payments.view','p.created_by'),
                'supplier_payments p JOIN vendors v ON v.id=p.vendor_id',
                'p.id,COALESCE(p.payment_number,p.draft_reference) AS title,v.company AS detail,p.status AS state',
                'p.updated_at DESC,p.id DESC');
        }
        if (auth_can('finance.expenses.view')) {
            $addPanel('Expenses', 'expenses.php', 'expense-view.php?id=',
                auth_scope('finance.expenses.view','e.created_by'),
                'finance_expenses e JOIN auth_users u ON u.id=e.claimant_id',
                'e.id,COALESCE(e.expense_number,e.draft_reference) AS title,e.supplier_name AS detail,e.status AS state',
                'e.updated_at DESC,e.id DESC');
        }
        if (auth_can('finance.advances.view')) {
            $addPanel('Employee advances', 'employee-advances.php', 'employee-advance-view.php?id=',
                auth_scope('finance.advances.view','a.created_by'),
                'employee_advances a JOIN auth_users u ON u.id=a.employee_id',
                'a.id,COALESCE(a.advance_number,a.draft_reference) AS title,u.display_name AS detail,a.status AS state',
                'a.updated_at DESC,a.id DESC');
        }
        if (auth_can('finance.expenses.create')) $actions['New expense'] = 'expense-edit.php';
        if (auth_can('finance.advances.create')) $actions['Request advance'] = 'employee-advance-edit.php';
        break;

    case 'engineering':
        if (auth_can('operations.tickets.view')) {
            $addPanel('Service tickets', 'service-tickets.php', 'service-tickets.php?id=',
                auth_scope('operations.tickets.view','t.created_by','t.assigned_to'),
                'service_tickets t JOIN crm_organizations o ON o.id=t.organization_id',
                't.id,t.title,o.legal_name AS detail,t.status AS state', 't.id DESC');
        }
        if (auth_can('operations.projects.view')) {
            require_once __DIR__ . '/../Operations/EngineeringProjects.php';
            $addPanel('Projects', 'engineering-projects.php', 'engineering-projects.php?id=',
                EngineeringProjects::projectScope($pdo,auth_user()),
                'engineering_projects p JOIN crm_organizations o ON o.id=p.organization_id',
                'p.id,p.name AS title,o.legal_name AS detail,p.status AS state', 'p.id DESC');
            $addPanel('Customer assets', 'customer-assets.php', 'customer-assets.php?id=',
                EngineeringProjects::assetScope($pdo,auth_user()),
                'customer_assets a JOIN crm_organizations o ON o.id=a.organization_id',
                "a.id,a.name AS title,CONCAT(a.asset_tag,' / ',o.legal_name) AS detail,IF(a.retired_at IS NULL,'Active','Retired') AS state",
                'a.id DESC');
        }
        if (auth_permission_scope('operations.amc.manage') === 'all') {
            $addPanel('AMC contracts', 'amc-contracts.php', 'amc-contracts.php?id=', $all,
                'amc_contracts c JOIN crm_organizations o ON o.id=c.organization_id',
                'c.id,c.title,o.legal_name AS detail,c.status AS state', 'c.ends_on,c.id DESC');
        }
        if (auth_can('operations.tickets.create')) $actions['New ticket'] = 'service-tickets.php?new=1';
        if (auth_permission_scope('operations.projects.manage') === 'all') $actions['New project'] = 'engineering-projects.php?new=1';
        break;

    case 'hr':
        $addPanel('Employees', 'hr.php?section=employees', 'hr.php?section=employees&employee=', $all,
            'hr_employees e', 'e.id,e.full_name AS title,e.job_title AS detail,e.status AS state', 'e.id DESC');
        $addPanel('Payroll runs', 'hr.php?section=payroll', 'hr.php?section=payroll&run=', $all,
            'hr_runs r', "r.id,CONCAT(r.year,'-',LPAD(r.month,2,'0')) AS title,'' AS detail,r.status AS state",
            'r.year DESC,r.month DESC,r.id DESC');
        $addPanel('Salary certificates', 'hr.php?section=certificates', 'hr.php?download=certificate&id=', $all,
            'hr_certificates c JOIN hr_employees e ON e.id=c.employee_id',
            'c.id,c.reference AS title,e.full_name AS detail,c.issue_date AS state', 'c.issue_date DESC,c.id DESC');
        if (auth_permission_scope('hr.manage') === 'all') $actions['Add employee'] = 'hr.php?section=employees&new=1';
        break;
}

$today = new DateTimeImmutable('today');
head($name);
?>
<div class="dashboard-redesign module-dashboard">
    <header class="dashboard-welcome">
        <div>
            <time datetime="<?=h($today->format('Y-m-d'))?>"><?=h($today->format('l, j F Y'))?></time>
            <h1><?=h($name)?> dashboard</h1>
        </div>
        <?php if ($actions): ?>
        <div class="dashboard-welcome-actions">
            <?php foreach ($actions as $label => $url): ?>
                <a class="button dashboard-hero-<?=($label === array_key_last($actions)) ? 'primary' : 'outline'?>" href="<?=h($url)?>">+ <?=h($label)?></a>
            <?php endforeach ?>
        </div>
        <?php endif ?>
    </header>

    <?php if ($panels): ?>
    <section class="dashboard-kpis" aria-label="<?=h($name)?> metrics">
        <?php foreach ($panels as $panel): ?>
            <a class="dashboard-panel dashboard-kpi" href="<?=h($panel['list'])?>">
                <span><?=h($panel['label'])?></span>
                <strong><?=number_format($panel['count'])?></strong>
            </a>
        <?php endforeach ?>
    </section>
    <div class="dashboard-panels module-dashboard-panels">
        <?php foreach ($panels as $panel): ?>
        <section class="dashboard-panel">
            <div class="dashboard-panel-heading">
                <h2><?=h($panel['label'])?></h2>
                <a href="<?=h($panel['list'])?>" aria-label="<?=h('View all ' . strtolower($panel['label']))?>">View all</a>
            </div>
            <?php if ($panel['rows']): ?>
            <ul class="dashboard-rows dashboard-record-rows">
                <?php foreach ($panel['rows'] as $row): ?>
                <li>
                    <a class="dashboard-record-link dashboard-short-row" href="<?=h($panel['detail'] . (int)$row['id'])?>">
                        <span><strong><?=h($row['title'] ?: '#' . (int)$row['id'])?></strong>
                            <?php if ($row['detail'] !== null && $row['detail'] !== ''): ?><small><?=h($row['detail'])?></small><?php endif ?>
                        </span>
                        <?php if ($row['state'] !== null && $row['state'] !== ''): ?><small class="module-dashboard-status"><?=h($row['state'])?></small><?php endif ?>
                    </a>
                </li>
                <?php endforeach ?>
            </ul>
            <?php else: ?>
                <p class="dashboard-empty">No <?=h(strtolower($panel['label']))?> to show.</p>
            <?php endif ?>
        </section>
        <?php endforeach ?>
    </div>
    <?php elseif (!empty($features)): ?>
    <section class="dashboard-kpis" aria-label="<?=h($name)?> features">
        <?php foreach ($features as [$label,$url]): ?>
            <a class="dashboard-panel dashboard-kpi" href="<?=h($url)?>"><span><?=h($label)?></span></a>
        <?php endforeach ?>
    </section>
    <?php endif ?>
</div>
<?php foot(); ?>
