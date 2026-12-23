<?php
require 'business.php';
auth_require_permission('finance.receipts.create');
$p=business_db();
$invoiceId=(int)($_GET['invoice_id']??$_POST['invoice_id']??0);
$q=$p->prepare('SELECT i.*,o.assigned_to,o.team_id FROM customer_invoices i JOIN sales_orders o ON o.id=i.order_id WHERE i.id=?');$q->execute([$invoiceId]);$invoice=$q->fetch();
if(!$invoice){http_response_code(404);exit('Invoice not found.');}
if(!in_array($invoice['status'],['Issued','Part-paid'],true)){http_response_code(422);exit('Only an Issued or Part-paid invoice can receive a receipt.');}
$snapshot=json_decode($invoice['snapshot_json'],true,512,JSON_THROW_ON_ERROR);$outstanding=CustomerReceiptService::invoiceOutstanding($p,$invoiceId);$error='';
if($_SERVER['REQUEST_METHOD']==='POST'){
    csrf();
    try{
        $allocation=(string)($_POST['source_allocation']??'0');
        $p->beginTransaction();
        $id=CustomerReceiptService::create($p,$invoiceId,$_POST,[$invoiceId=>$allocation],(int)auth_user()['id']);
        activity($p,'customer_receipt',$id,'Created',null,['invoice_id'=>$invoiceId,'amount'=>$_POST['amount']??'']);
        $p->commit();header('Location: customer-receipt-view.php?id='.$id);exit;
    }catch(Throwable $e){if($p->inTransaction())$p->rollBack();$error=$e->getMessage();}
}
head('New customer receipt');?>
<div class="page-title"><div><p class="eyebrow">CUSTOMER RECEIPT</p><h1>Record payment from <?=h($snapshot['customer'])?></h1><p>Source invoice <?=h($invoice['invoice_number'])?> · outstanding <?=h($invoice['currency'].' '.$outstanding)?></p></div><a href="customer-receipts.php">Back</a></div>
<?php if($error):?><p class="alert"><?=h($error)?></p><?php endif?>
<form method="post"><input type="hidden" name="csrf" value="<?=h(token())?>"><input type="hidden" name="invoice_id" value="<?=$invoiceId?>"><section class="card"><div class="grid"><label>Payment date<input type="date" name="receipt_date" value="<?=h($_POST['receipt_date']??date('Y-m-d'))?>" max="<?=date('Y-m-d')?>" required></label><label>Payment method<select name="payment_method" required><?php foreach(['Bank Transfer','Cash','Card','Cheque','Online Gateway','Other'] as $method):?><option<?=($_POST['payment_method']??'Bank Transfer')===$method?' selected':''?>><?=h($method)?></option><?php endforeach?></select></label><label>Currency<input value="<?=h($invoice['currency'])?>" disabled></label><label>Amount received<input name="amount" inputmode="decimal" value="<?=h($_POST['amount']??$outstanding)?>" required></label><label>Allocate to <?=h($invoice['invoice_number'])?><input name="source_allocation" inputmode="decimal" value="<?=h($_POST['source_allocation']??$outstanding)?>" required></label><label>Bank / cheque / gateway reference<input name="external_reference" maxlength="200" value="<?=h($_POST['external_reference']??'')?>" required></label></div><label>Notes<textarea name="notes" maxlength="4000"><?=h($_POST['notes']??'')?></textarea></label><p class="hint">The receipt remains Draft until posted. For cheques, post only after clearance. Future-dated funds cannot be recorded as posted receipts. Any unallocated amount is retained as customer credit.</p><button class="button primary">Create Draft receipt</button></section></form><?php foot();
