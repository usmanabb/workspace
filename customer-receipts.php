<?php
require 'business.php';
auth_require_permission('finance.receipts.view');
$p=business_db();
$term=trim((string)($_GET['q']??''));
[$scope,$args]=auth_scope('finance.receipts.view','r.created_by','r.assigned_to','r.team_id');
$sql="SELECT r.*,u.display_name creator_name FROM customer_receipts r LEFT JOIN auth_users u ON u.id=r.created_by WHERE {$scope} AND (COALESCE(r.receipt_number,r.draft_reference) LIKE ? OR r.customer_name LIKE ? OR r.external_reference LIKE ?) ORDER BY r.updated_at DESC,r.id DESC";
$args=array_merge($args,['%'.$term.'%','%'.$term.'%','%'.$term.'%']);
$q=$p->prepare($sql);$q->execute($args);$rows=$q->fetchAll();
$eligible=[];
if(auth_can('finance.receipts.create')){
    $q=$p->query("SELECT i.id,i.invoice_number,i.currency,i.total_amount,i.status,JSON_UNQUOTE(JSON_EXTRACT(i.snapshot_json,'$.customer')) customer FROM customer_invoices i WHERE i.status IN ('Issued','Part-paid') ORDER BY i.issue_date DESC,i.id DESC LIMIT 100");
    $eligible=$q->fetchAll();
}
head('Customer receipts');?>
<div class="page-title"><div><p class="eyebrow">FINANCE</p><h1>Customer receipts</h1><p>Posted collections, invoice allocations and unapplied customer credit.</p></div></div>
<?php if($eligible):?><section class="card"><h2>Record a receipt</h2><p class="hint">Start from an open invoice. Any amount not initially allocated remains customer credit.</p><div class="actions"><?php foreach($eligible as $i):?><a class="button" href="customer-receipt-edit.php?invoice_id=<?=$i['id']?>"><?=h($i['invoice_number'].' · '.$i['customer'].' · '.$i['currency'].' '.$i['total_amount'])?></a><?php endforeach?></div></section><?php endif?>
<section class="card"><form class="search"><input name="q" value="<?=h($term)?>" placeholder="Search receipt, customer or reference"><button>Search</button></form><table><thead><tr><th>Receipt</th><th>Customer</th><th>Date / method</th><th>Reference</th><th>Status</th><th>Amount</th><th>Unapplied</th><th></th></tr></thead><tbody><?php foreach($rows as $r):$unapplied=CustomerReceiptService::unapplied($p,(int)$r['id']);?><tr><td><b><?=h($r['receipt_number']?:$r['draft_reference'])?></b></td><td><?=h($r['customer_name'])?></td><td><?=h($r['receipt_date'])?><small><?=h($r['payment_method'])?></small></td><td><?=h($r['external_reference'])?></td><td><span class="badge"><?=h($r['status'])?></span></td><td><?=h($r['currency'].' '.$r['amount'])?></td><td><?=h($r['currency'].' '.$unapplied)?></td><td><a href="customer-receipt-view.php?id=<?=$r['id']?>">View</a></td></tr><?php endforeach?><?php if(!$rows):?><tr><td colspan="8" class="empty">No customer receipts.</td></tr><?php endif?></tbody></table></section><?php foot();
