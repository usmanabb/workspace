<?php
require 'business.php';
if($_SERVER['REQUEST_METHOD']!=='POST'){header('Location: customer-receipts.php');exit;}
csrf();$p=business_db();$id=(int)($_POST['id']??0);$invoiceId=(int)($_POST['invoice_id']??0);$amount=(string)($_POST['amount']??'');
$q=$p->prepare('SELECT * FROM customer_receipts WHERE id=?');$q->execute([$id]);$record=$q->fetch();if(!$record){http_response_code(404);exit('Receipt not found.');}
try{auth_require_permission('finance.receipts.allocate',$record);$p->beginTransaction();CustomerReceiptService::allocate($p,$id,$invoiceId,$amount,(int)auth_user()['id']);activity($p,'customer_receipt',$id,'allocate',null,['invoice_id'=>$invoiceId,'amount'=>$amount]);$p->commit();header('Location: customer-receipt-view.php?id='.$id);exit;}catch(Throwable $e){if($p->inTransaction())$p->rollBack();http_response_code(422);head('Receipt allocation');echo'<section class="card narrow"><h1>Allocation could not be completed</h1><p class="alert">'.h($e->getMessage()).'</p><a class="button" href="customer-receipt-view.php?id='.$id.'">Back to receipt</a></section>';foot();}
