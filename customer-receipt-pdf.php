<?php
require 'business.php';$p=business_db();$id=(int)($_GET['id']??0);
$q=$p->prepare('SELECT r.*,p.pdf_blob FROM customer_receipts r JOIN customer_receipt_pdfs p ON p.receipt_id=r.id WHERE r.id=?');$q->execute([$id]);$r=$q->fetch();if(!$r){http_response_code(404);exit('Posted receipt PDF not found.');}auth_require_permission('finance.receipts.view',$r);header('Content-Type: application/pdf');header('Content-Disposition: attachment; filename="'.preg_replace('/[^A-Za-z0-9._-]/','_',$r['receipt_number']).'.pdf"');header('Content-Length: '.strlen($r['pdf_blob']));echo$r['pdf_blob'];
