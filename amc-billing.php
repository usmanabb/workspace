<?php
require 'business.php';
require_once __DIR__.'/app/Operations/AmcContracts.php';
require_once __DIR__.'/app/Operations/AmcBilling.php';

$user=auth_require();
$manage=auth_permission_scope('operations.amc.manage')==='all';
$finance=auth_permission_scope('finance.amc.prepare')==='all';
if (!$manage&&!$finance) { auth_denied(); }
header('Cache-Control: no-store');
$pdo=business_db();
$id=(int)($_GET['id']??0);
$itemId=(int)($_GET['item']??0);
$term=null;
$item=null;
$error='';
if ($id) {
    $query=$pdo->prepare('SELECT c.*,o.legal_name AS customer,o.legacy_customer_id,s.cadence_months
        FROM amc_contracts c JOIN crm_organizations o ON o.id=c.organization_id
        LEFT JOIN amc_subscriptions s ON s.contract_id=c.id WHERE c.id=?');
    $query->execute([$id]);
    $term=$query->fetch();
    if (!$term) { http_response_code(404); exit('AMC term not found.'); }
}
if ($itemId && $term) {
    $query=$pdo->prepare('SELECT b.*,v.visit_id,v.billing_basis,v.evidence_note,v.customer_authorization,sv.ticket_id
        FROM amc_billing_items b LEFT JOIN amc_overage_visits v ON v.item_id=b.id
        LEFT JOIN service_visits sv ON sv.id=v.visit_id WHERE b.id=? AND b.contract_id=?');
    $query->execute([$itemId,$id]);
    $item=$query->fetch();
    if (!$item) { http_response_code(404); exit('Billing item not found.'); }
}
if ($_SERVER['REQUEST_METHOD']==='POST') {
    csrf();
    try {
        $pdo->beginTransaction();
        $action=$_POST['action']??'';
        if (!$term) { throw new DomainException('Open an AMC term first.'); }
        switch ($action) {
            case 'schedule':
                AmcBilling::schedule($pdo,$user,$id,(int)($_POST['cadence']??0));
                break;
            case 'overage':
                $itemId=AmcBilling::queueOverage($pdo,$user,$id,$_POST);
                break;
            case 'draft':
                $line=(string)($_POST['order_line']??'');
                if (!preg_match('/^([1-9][0-9]*):([1-9][0-9]*)$/D',$line,$parts)) {
                    throw new DomainException('Select the approved order line.');
                }
                AmcBilling::draft($pdo,$user,$id,$itemId,array_replace($_POST,['order_id'=>$parts[1],'line_no'=>$parts[2]]));
                break;
            case 'release':
                AmcBilling::releaseOverage($pdo,$user,$id,$itemId,$_POST['reason']??'');
                break;
            default:
                throw new DomainException('Choose an AMC billing action.');
        }
        $pdo->commit();
        header('Location: amc-billing.php?id='.$id.($itemId?'&item='.$itemId:''),true,303);
        exit;
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        http_response_code(422);
        if ($exception instanceof PDOException) {
            error_log($exception->getMessage());
            $error='The billing change could not be recorded. Reload and check the source line and invoice history.';
        } elseif ($exception instanceof DomainException || $exception instanceof InvalidArgumentException || $exception instanceof RuntimeException) {
            $error=$exception->getMessage();
        } else {
            error_log($exception->getMessage());
            $error='The billing change could not be recorded.';
        }
    }
}
$today=date('Y-m-d');
$page=max(1,min(10000,(int)($_GET['page']??1)));
$offset=($page-1)*30;
$canPrepare=false;
$orderLines=[];
if ($item) {
    $query=$pdo->prepare('SELECT i.id,i.invoice_number,i.draft_reference,i.status,i.currency,i.total_amount,b.approval_reference,b.prepared_at,u.display_name
        FROM amc_billing_invoices b JOIN customer_invoices i ON i.id=b.invoice_id JOIN auth_users u ON u.id=b.prepared_by
        WHERE b.item_id=? ORDER BY b.id DESC');
    $query->execute([$itemId]);
    $history=$query->fetchAll();
    $openInvoice=$history&&!in_array($history[0]['status'],['Abandoned','Credited'],true);
    $canPrepare=$finance&&$item['active_slot']!==null&&!$openInvoice&&$term['status']==='Confirmed'&&(!$item['starts_on']||$item['starts_on']<=$today);
    if ($canPrepare && $term['legacy_customer_id']) {
        $query=$pdo->prepare("SELECT id,order_number,currency,snapshot_json FROM sales_orders
            WHERE status IN ('Confirmed','In Progress','Completed')
            AND JSON_UNQUOTE(JSON_EXTRACT(snapshot_json,'$.quotation.customer_id'))=?
            AND (?=0 OR id=?) ORDER BY id DESC LIMIT 100");
        $source=(int)$item['source_order_id'];
        $query->execute([$term['legacy_customer_id'],$source,$source]);
        foreach ($query->fetchAll() as $order) {
            $snapshot=json_decode($order['snapshot_json'],true,512,JSON_THROW_ON_ERROR);
            foreach ($snapshot['quotation']['items']??[] as $index=>$line) {
                if ($source && $index+1!==(int)$item['source_line_no']) { continue; }
                $orderLines[]=['value'=>$order['id'].':'.($index+1),
                    'label'=>$order['order_number'].' / line '.($index+1).' · '.$line['description'].' · '.$line['qty'].' × '.$order['currency'].' '.$line['price']];
            }
        }
    }
} elseif ($term) {
    $query=$pdo->prepare("SELECT b.*,v.visit_id,i.status AS invoice_status FROM amc_billing_items b
        LEFT JOIN amc_overage_visits v ON v.item_id=b.id
        LEFT JOIN amc_billing_invoices h ON h.id=(SELECT MAX(h2.id) FROM amc_billing_invoices h2 WHERE h2.item_id=b.id)
        LEFT JOIN customer_invoices i ON i.id=h.invoice_id
        WHERE b.contract_id=? ORDER BY b.kind,b.period_no,b.id LIMIT 31 OFFSET $offset");
    $query->execute([$id]);
    $items=$query->fetchAll();
    $visits=[];
    if ($manage&&$term['status']==='Confirmed') {
        $visitSearch=trim((string)($_GET['visit_q']??''));
        $query=$pdo->prepare("SELECT v.id,v.started_at,t.title FROM service_visits v JOIN service_tickets t ON t.id=v.ticket_id
            WHERE t.organization_id=? AND DATE(v.started_at)>=? AND DATE(v.ended_at)<=? AND v.pdf_blob IS NOT NULL AND v.pdf_sha256<>''
              AND (CAST(v.id AS CHAR)=? OR t.title LIKE ?)
              AND NOT EXISTS(SELECT 1 FROM amc_visit_usage u WHERE u.visit_id=v.id AND u.active_slot=1)
              AND NOT EXISTS(SELECT 1 FROM amc_overage_visits o WHERE o.visit_id=v.id AND o.active_slot=1)
            ORDER BY v.started_at DESC,v.id DESC LIMIT 100");
        $query->execute([$term['organization_id'],$term['starts_on'],$term['ends_on'],ltrim($visitSearch,'#'),'%'.$visitSearch.'%']);
        $visits=$query->fetchAll();
    }
} else {
    $terms=$pdo->query("SELECT c.id,c.contract_reference,c.title,c.status,c.starts_on,c.ends_on,o.legal_name AS customer
        FROM amc_contracts c JOIN crm_organizations o ON o.id=c.organization_id WHERE c.status IN ('Confirmed','Cancelled')
        ORDER BY c.id DESC LIMIT 31 OFFSET $offset")->fetchAll();
}
$csrf=static function(): void { echo '<input type="hidden" name="csrf" value="'.h(token()).'">'; };
head('AMC billing');
?>
<div class="page-title"><div><h1>AMC billing</h1><?php if ($term): ?><p><?=h($term['contract_reference'].' · '.$term['customer'])?></p><?php endif ?></div>
    <?php if ($item): ?><a href="?id=<?=$id?>">Back to billing items</a>
    <?php elseif ($term): ?><a href="amc-billing.php">Back to AMC billing</a><?php endif ?></div>
<?php if ($error): ?><p class="alert" role="alert"><?=h($error)?></p><?php endif ?>
<?php if ($item): ?>
<section class="card">
    <h2><?=h($item['kind']==='Subscription'?'Period '.$item['period_no']:'Visit #'.$item['visit_id'].' overage')?></h2>
    <?php if ($item['starts_on']): ?><p><?=h($item['starts_on'].' to '.$item['ends_on'])?> · Billing in advance</p>
    <?php else: ?><p><?=h($item['billing_basis'].' · '.$item['evidence_note'])?></p><p>Customer authorization <?=h($item['customer_authorization'])?></p><?php endif ?>
    <?php if ($item['release_reason']): ?><p>Released <?=h($item['released_at'].' · '.$item['release_reason'])?></p><?php endif ?>
    <?php if ($term['status']==='Cancelled'): ?><p class="alert">Term cancelled. Review any open draft for abandonment.</p><?php endif ?>
    <?php if ($item['source_order_id']): ?><p>Source order #<?=$item['source_order_id']?> · Line <?=$item['source_line_no']?></p><?php endif ?>
    <?php if ($canPrepare && $orderLines): ?><form method="post"><?php $csrf(); ?>
        <div class="grid">
            <label>Approved service line<select name="order_line" required><option value="">Select an eligible order line</option>
                <?php foreach ($orderLines as $line): ?><option value="<?=h($line['value'])?>"><?=h($line['label'])?></option><?php endforeach ?></select></label>
            <label>Reviewed date of supply<input name="supply_date" type="date" required></label>
            <label>Payment due date<input name="due_date" type="date" required></label>
        </div>
        <label>Line mapping and tax review reference<input name="approval_reference" maxlength="500" required></label>
        <button class="button primary" name="action" value="draft">Prepare draft invoice</button>
    </form><?php elseif ($canPrepare): ?><p>No eligible source order line for this customer. Finance needs a linked accepted quotation and eligible sales order.</p><?php endif ?>
    <?php if ($finance&&$item['kind']==='Overage'&&$item['active_slot']!==null&&!$openInvoice): ?>
        <form method="post"><?php $csrf(); ?><label>Release reason<input name="reason" maxlength="500" required></label>
            <button name="action" value="release">Release overage classification</button></form>
    <?php endif ?>
</section>
<section class="card"><h2>Invoice history</h2>
    <?php if (!$history): ?><p>No draft has been prepared.</p><?php endif ?>
    <ul><?php foreach ($history as $invoice): ?><li><a href="customer-invoice-view.php?id=<?=$invoice['id']?>"><?=h($invoice['invoice_number']?:$invoice['draft_reference'])?></a>
        · <?=h($invoice['status'].' · '.$invoice['currency'].' '.$invoice['total_amount'].' · '.$invoice['display_name'].' · '.$invoice['prepared_at'])?>
        <br><?=h($invoice['approval_reference'])?></li><?php endforeach ?></ul>
</section>
<?php elseif ($term): ?>
<section class="card"><h2><?=h($term['title'])?></h2>
    <p><?=h($term['starts_on'].' to '.$term['ends_on'].' · '.AmcContracts::status($term,$today))?></p>
    <?php if ($term['cadence_months']): ?><p>Billing in advance every <?=h($term['cadence_months'])?> month(s).</p><?php endif ?>
    <?php if ($manage&&$term['status']==='Confirmed'&&!$term['cadence_months']): ?><form method="post"><?php $csrf(); ?>
        <label>Cadence<select name="cadence"><option value="1">Monthly</option><option value="3">Quarterly</option><option value="12">Annual</option></select></label>
        <button name="action" value="schedule">Set cadence and create schedule</button>
    </form><?php endif ?>
</section>
<?php if ($manage&&$term['status']==='Confirmed'): ?><section class="card"><h2>Queue billable visit review</h2>
    <form method="get" class="search"><input type="hidden" name="id" value="<?=$id?>">
        <label>Find unused visit<input name="visit_q" value="<?=h($visitSearch)?>" placeholder="Visit number or ticket title"></label><button>Search</button>
    </form>
    <?php if ($visits): ?><form method="post"><?php $csrf(); ?>
        <div class="grid"><label>Completed visit<select name="visit_id" required><option value="">Select a visit</option>
            <?php foreach ($visits as $visit): ?><option value="<?=$visit['id']?>"><?=h('#'.$visit['id'].' · '.$visit['started_at'].' · '.$visit['title'])?></option><?php endforeach ?></select></label>
            <label>Billing basis<select name="basis"><option>Allowance exhausted</option><option>Outside scope</option></select></label></div>
        <label>Coverage decision and report evidence<input name="evidence" maxlength="500" required></label>
        <label>Customer authorization reference<input name="authorization" maxlength="500" required></label>
        <button name="action" value="overage">Add to billing review</button>
    </form><?php else: ?><p>No unused completed visits match the term and search.</p><?php endif ?>
</section><?php endif ?>
<section class="card"><h2>Billing items</h2><div class="table-responsive"><table>
    <thead><tr><th>Item</th><th>Service period</th><th>Invoice status</th></tr></thead><tbody>
    <?php foreach (array_slice($items,0,30) as $row): ?><tr>
        <td><a href="?id=<?=$id?>&amp;item=<?=$row['id']?>"><?=h($row['kind']==='Subscription'?'Period '.$row['period_no']:'Visit #'.$row['visit_id'].' overage')?></a></td>
        <td><?=h($row['starts_on']?$row['starts_on'].' to '.$row['ends_on']:'—')?></td>
        <td><?=h($row['released_at']?'Released':($row['invoice_status']??($term['status']==='Cancelled'?'Term cancelled':($row['starts_on']&&$row['starts_on']>$today?'Scheduled':'Review due'))))?></td>
    </tr><?php endforeach ?>
    <?php if (!$items): ?><tr><td colspan="3">No billing items recorded.</td></tr><?php endif ?>
    </tbody></table></div><?=render_pagination($page,$page+(count($items)>30?1:0),['id'=>$id])?></section>
<?php else: ?>
<section class="card"><h2>Terms for billing review</h2><div class="table-responsive"><table>
<thead><tr><th>Term</th><th>Customer</th><th>Effective dates</th><th>Status</th></tr></thead><tbody>
<?php foreach (array_slice($terms,0,30) as $row): ?><tr>
    <td><a href="?id=<?=$row['id']?>"><?=h($row['contract_reference'].' · '.$row['title'])?></a></td><td><?=h($row['customer'])?></td>
    <td><?=h($row['starts_on'].' to '.$row['ends_on'])?></td><td><?=h(AmcContracts::status($row,$today))?></td>
</tr><?php endforeach ?>
<?php if (!$terms): ?><tr><td colspan="4">No confirmed or cancelled AMC terms.</td></tr><?php endif ?>
</tbody></table></div><?=render_pagination($page,$page+(count($terms)>30?1:0))?></section>
<?php endif; foot(); ?>
