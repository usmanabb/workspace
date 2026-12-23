<?php
require 'business.php';
if($_SERVER['REQUEST_METHOD']!=='POST'){header('Location: customer-receipts.php');exit;}
csrf();$p=business_db();$id=(int)($_POST['id']??0);$action=(string)($_POST['receipt_action']??'');$reason=trim((string)($_POST['reason']??''));
$q=$p->prepare('SELECT * FROM customer_receipts WHERE id=?');$q->execute([$id]);$record=$q->fetch();if(!$record){http_response_code(404);exit('Receipt not found.');}
try{
    if($action==='post')auth_require_permission('finance.receipts.post',$record);elseif($action==='reverse')auth_require_permission('finance.receipts.reverse',$record);else throw new RuntimeException('Invalid receipt action.');
    $p->beginTransaction();
    if($action==='post')CustomerReceiptService::post($p,$id,(int)auth_user()['id']);else CustomerReceiptService::reverse($p,$id,$reason,(int)auth_user()['id']);
    activity($p,'customer_receipt',$id,$action,null,['reason'=>$reason]);$p->commit();header('Location: customer-receipt-view.php?id='.$id);exit;
}catch(Throwable $e){if($p->inTransaction())$p->rollBack();http_response_code(422);head('Receipt action');echo'<section class="card narrow"><h1>Action could not be completed</h1><p class="alert">'.h($e->getMessage()).'</p><a class="button" href="customer-receipt-view.php?id='.$id.'">Back to receipt</a></section>';foot();}
