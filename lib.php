<?php
require_once __DIR__.'/app/Core/Database.php';
require_once __DIR__.'/app/Core/WorkspaceNavigation.php';
require_once __DIR__.'/app/Core/CompanyProfile.php';
require_once __DIR__.'/vendor/autoload.php';
require_once __DIR__.'/app/Core/Notifications.php';
require_once __DIR__.'/app/Sales/DocumentNumberService.php';
require_once __DIR__.'/app/Sales/QuotationWorkflow.php';
require_once __DIR__.'/app/Sales/QuotationPdfService.php';
require_once __DIR__.'/app/Sales/SalesOrderService.php';
require_once __DIR__.'/app/Finance/Decimal.php';
require_once __DIR__.'/app/Finance/FinancePolicyService.php';
require_once __DIR__.'/app/Finance/CustomerInvoicePdfService.php';
require_once __DIR__.'/app/Finance/CustomerInvoiceService.php';
require_once __DIR__.'/app/Finance/CustomerReceiptPdfService.php';
require_once __DIR__.'/app/Finance/CustomerReceiptService.php';
require_once __DIR__.'/app/Finance/VendorFinanceService.php';
require_once __DIR__.'/app/Finance/ExpenseAdvanceService.php';
require_once __DIR__.'/app/Procurement/SupplierQuoteWorkflow.php';
require_once __DIR__.'/app/Procurement/PurchaseOrderService.php';
date_default_timezone_set('Asia/Dubai');
$dtConfig=require __DIR__.'/config.php';
$dtSecure=(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off')||!empty($dtConfig['force_https']);
ini_set('display_errors','0');
ini_set('log_errors','1');
if(!empty($dtConfig['log_path']))ini_set('error_log',$dtConfig['log_path']);
session_name($dtConfig['session_name']);
ini_set('session.use_strict_mode','1');
ini_set('session.use_only_cookies','1');
session_set_cookie_params(['lifetime'=>0,'path'=>'/','secure'=>$dtSecure,'httponly'=>true,'samesite'=>'Lax']);
session_start();
header_remove('X-Powered-By');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Cache-Control: no-store');
header('Referrer-Policy: same-origin');
$dtStyleNonce=base64_encode(random_bytes(18));
header("Content-Security-Policy: default-src 'self'; base-uri 'self'; frame-ancestors 'none'; form-action 'self'; object-src 'none'; script-src 'self'; style-src 'self' 'nonce-{$dtStyleNonce}'; img-src 'self' data:; font-src 'self'; connect-src 'self'");
header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=(), usb=()');
header('Cross-Origin-Opener-Policy: same-origin');
header('X-Permitted-Cross-Domain-Policies: none');
if($dtSecure)header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
function h($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
function token(){if(empty($_SESSION['csrf']))$_SESSION['csrf']=bin2hex(random_bytes(32));return $_SESSION['csrf'];}
function csrf(){if(!hash_equals(token(),$_POST['csrf']??'')){http_response_code(403);exit('Session expired. Reload the page and try again.');}}
function db($server=false){global $dtConfig;return Database::connect($dtConfig,$server);}
function connection(){try{return db();}catch(Throwable $e){error_log($e->getMessage());http_response_code(503);exit('<h2>Service temporarily unavailable</h2><p>The workspace could not connect to its database. Contact the administrator.</p>');}}
function defaults(){return ['number'=>'','reference'=>'','date'=>date('Y-m-d'),'expiry'=>date('Y-m-d',strtotime('+7 days')),'status'=>'Draft','currency'=>'AED','company'=>'DT IT Solutions and Services FZE','company_email'=>'vishal@dubaitech.ae','company_phone'=>'+971 50 490 1227','company_address'=>'Block B, Office B18-153, University City, Sharjah, United Arab Emirates','company_trn'=>'104142370600003','customer'=>'','contact'=>'','address'=>'','email'=>'','phone'=>'','trn'=>'','title'=>'Commercial Proposal','vat'=>5,'discount'=>0,'payment'=>'50% advance payment upon order confirmation, with the remaining 50% payable upon delivery.','warranty'=>'1 Year Warranty','notes'=>"Structured network cabling work is subject to a site survey to assess the scope and requirements. Installation charges are excluded from this quotation and will be quoted separately following the site survey.\n\nThe client shall arrange and issue the necessary gate passes for our personnel and material delivery prior to site access.",'prepared_by'=>'Vishal Saravanan','items'=>[['part'=>'','description'=>'','qty'=>1,'price'=>0]]];}
function totals($d){$subtotal=0;$lines=[];foreach($d['items'] as $i){$v=round($i['qty']*$i['price'],2);$lines[]=$v;$subtotal+=$v;}$net=round(max(0,$subtotal-$d['discount']),2);$tax=round($net*$d['vat']/100,2);return ['lines'=>$lines,'subtotal'=>$subtotal,'net'=>$net,'tax'=>$tax,'total'=>round($net+$tax,2)];}
function loadquote($pdo,$id){$s=$pdo->prepare('SELECT * FROM quotations WHERE id=?');$s->execute([$id]);$r=$s->fetch();if(!$r){http_response_code(404);exit('Quotation not found.');}return $r;}
function default_assignment($pdo){$u=auth_user();if(!$u)return ['assigned_to'=>null,'team_id'=>null];$q=$pdo->prepare('SELECT t.id FROM team_members tm JOIN teams t ON t.id=tm.team_id AND t.active=1 WHERE tm.user_id=? ORDER BY t.name LIMIT 1');$q->execute([$u['id']]);return ['assigned_to'=>(int)$u['id'],'team_id'=>($team=$q->fetchColumn())?(int)$team:null];}
function render_pagination($page,$pages,$query=[]){$page=max(1,(int)$page);$pages=max(1,(int)$pages);if($pages<=1)return '';$html='<nav class="pagination" aria-label="Pagination">';if($page>1){$query['page']=$page-1;$html.='<a class="button" href="?'.h(http_build_query($query)).'">Previous</a>';}$html.='<span>Page '.$page.' of '.$pages.'</span>';if($page<$pages){$query['page']=$page+1;$html.='<a class="button" href="?'.h(http_build_query($query)).'">Next</a>';}$html.='</nav>';return $html;}
function dt_module_dashboard_preview(): bool {
    global $dtConfig;
    $setting = getenv('DT_MODULE_DASHBOARD_PREVIEW');
    if ($setting === false) {
        $setting = getenv('DT_CRM_DASHBOARD_PREVIEW');
    }
    return $dtConfig['app_env'] === 'local' && $setting === '1';
}

function dt_dashboard_record_filter(): ?int {
    if (!dt_module_dashboard_preview() || !isset($_GET['record'])) {
        return null;
    }
    $id = filter_var($_GET['record'], FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
    if ($id === false) {
        http_response_code(400);
        exit('Invalid record reference.');
    }
    return $id;
}

function dt_hr_dashboard_role(): bool {
    return (bool) array_intersect(['admin','hr'], array_column(auth_roles(),'role_key'));
}
function head($title){
global $dtShellAuthenticated;
$u=auth_user();$dtShellAuthenticated=(bool)$u;
try {
    $branding=CompanyProfile::revision(db()) ?? [];
} catch (PDOException $e) {
    $branding=[];
    if ($u) error_log('Company branding unavailable: ' . $e->getCode());
}
$details=$branding['details']??[];
$brandingName=$details['display_name']??'DubaiTech';
echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="color-scheme" content="light"><title>'.h($title).' &#183; '.h($brandingName).'</title><link rel="stylesheet" href="assets/vendor/tabler-1.8.4/tabler.min.css"><link rel="stylesheet" href="assets/style.css?v=12"><link rel="stylesheet" href="assets/workspace-theme.css?v='.(dt_module_dashboard_preview() ? '2' : '1').'"></head>';
if(!$u){echo '<body class="d-flex flex-column bg-light"><div class="page page-center"><main class="container container-tight py-4">';return;}
$roles=auth_roles();$roleNames=$roles?implode(', ',array_column($roles,'name')):'No active role';
$current=basename($_SERVER['SCRIPT_NAME']??'');
$breadcrumbs=dt_render_navigation($current,$brandingName,!empty($branding['logo_mime']) ? (int)$branding['id'] : null);
echo '<div class="page-wrapper"><header class="navbar navbar-expand-md d-print-none dt-topbar"><div class="container-xl"><button class="navbar-toggler d-lg-none me-2" type="button" data-bs-toggle="collapse" data-bs-target="#dt-sidebar-menu" aria-controls="dt-sidebar-menu" aria-expanded="false" aria-label="Toggle sidebar"><span class="navbar-toggler-icon"></span></button>';
if(auth_can('global.search'))echo '<form class="dt-global-search" action="search.php" method="get" role="search"><label class="visually-hidden" for="global-search">Search workspace</label><input id="global-search" class="form-control" name="q" value="'.h($_GET['q']??'').'" placeholder="Search organisations, opportunities and records" autocomplete="off"></form>';
echo '<div class="navbar-nav flex-row order-md-last ms-auto"><div class="nav-item dropdown me-2"><button class="btn btn-primary dropdown-toggle" data-bs-toggle="dropdown" type="button">Quick create</button><div class="dropdown-menu dropdown-menu-end">';if(auth_can('crm.organizations.create'))echo '<a class="dropdown-item" href="organization-edit.php">Organisation</a>';if(auth_can('crm.tasks.create'))echo '<a class="dropdown-item" href="task-edit.php">Task</a>';if(auth_can('crm.customers.create'))echo '<a class="dropdown-item" href="customer-edit.php">Customer / lead</a>';if(auth_can('crm.activities.create'))echo '<a class="dropdown-item" href="call-edit.php">Activity / call</a>';if(auth_can('sales.opportunities.create'))echo '<a class="dropdown-item" href="opportunity-edit.php">Opportunity</a>';if(auth_can('sales.quotations.create'))echo '<a class="dropdown-item" href="edit.php">Customer quotation</a>';if(auth_can('catalog.items.create'))echo '<a class="dropdown-item" href="catalog-item-edit.php">Catalogue item</a>';if(auth_can('procurement.vendors.create'))echo '<a class="dropdown-item" href="vendor-edit.php">Vendor</a>';if(auth_can('procurement.supplier_quotes.create'))echo '<a class="dropdown-item" href="vendor-quote-edit.php">Supplier quotation</a>';if(auth_permission_scope('hr.view')==='all'&&auth_permission_scope('hr.manage')==='all'&&(!dt_module_dashboard_preview()||dt_hr_dashboard_role()))echo '<a class="dropdown-item" href="hr.php?section=employees&amp;new=1">Employee</a>';echo '</div></div><div class="nav-item dropdown"><a href="#" class="nav-link d-flex lh-1 text-reset p-0" data-bs-toggle="dropdown" aria-label="Open user menu"><span class="avatar avatar-sm">'.h(strtoupper(substr($u['display_name'],0,1))).'</span><div class="d-none d-xl-block ps-2"><div>'.h($u['display_name']).'</div><div class="mt-1 small text-secondary">'.h($roleNames).'</div></div></a><div class="dropdown-menu dropdown-menu-end"><a class="dropdown-item" href="profile.php">My account</a><div class="dropdown-divider"></div><form method="post" action="logout.php"><input type="hidden" name="csrf" value="'.h(token()).'"><button class="dropdown-item" type="submit">Log out</button></form></div></div></div></div></header><main class="page-body dt-main"><div class="container-xl">'.($current==='workspace.php'?'':'<nav aria-label="Breadcrumb"><ol class="breadcrumb breadcrumb-arrows mb-3">'.$breadcrumbs.($current==='workspace.php'?'':'<li class="breadcrumb-item active" aria-current="page">'.h($title).'</li>').'</ol></nav>');}
function foot(){global $dtShellAuthenticated;if($dtShellAuthenticated){echo '</div></main><footer class="footer footer-transparent d-print-none"><div class="container-xl"><div class="text-secondary">DT IT Solutions and Services · Internal workspace</div></div></footer></div></div>';}else{echo '</main></div>';}echo '<script src="assets/vendor/tabler-1.8.4/tabler.min.js"></script><script src="assets/common.js?v=2"></script></body></html>';}

require_once __DIR__.'/auth.php';
require_once __DIR__.'/advanced.php';
auth_guard();
