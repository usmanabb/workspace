<?php
require 'lib.php';
if($_SERVER['REQUEST_METHOD']!=='POST'){header('Location: index.php');exit;}
csrf();$p=connection();
try{
    $id=(int)($_POST['id']??0);$existing=$id?loadquote($p,$id):null;if($existing&&!QuotationWorkflow::editable(QuotationWorkflow::get($p,$id)))throw new Exception('This quotation is locked by its approval workflow. Open an amendment or return it to Draft before editing.');$d=defaults();
    $source = $existing;
    if (!$source && !empty($_POST['source_quote_id'])) {
        $source = loadquote($p,(int)$_POST['source_quote_id']);
        auth_require_permission('sales.quotations.view',$source);
    }
    $companyProfileId = null;
    if ($source) {
        $sourceData = json_decode($source['payload'],true,512,JSON_THROW_ON_ERROR);
        $companyProfileId = $sourceData['company_profile_revision'] ?? null;
        $companyKeys = ['company','company_email','company_phone','company_address','company_trn'];
        $d = array_replace($d,array_intersect_key($sourceData,array_flip($companyKeys)));
    } else {
        $version = isset($_POST['company_profile_revision']) ? (int)$_POST['company_profile_revision'] : null;
        $companyRevision = CompanyProfile::revision($p,$version);
        if (!$companyRevision) throw new DomainException('Company settings are unavailable. Reload the quotation editor.');
        $d = array_replace($d,CompanyProfile::quotationFields($companyRevision));
        $companyProfileId = (int)$companyRevision['id'];
    }
    foreach($d as $k=>$v){if($k==='items')continue;$d[$k]=trim((string)($_POST[$k]??$v));if(strlen($d[$k])>15000)throw new Exception('A text field is too long.');}
    if ($companyProfileId) $d['company_profile_revision'] = (int)$companyProfileId;
    if(($id&&$d['number']==='')||strlen($d['number'])>120||!$d['customer']||strlen($d['customer'])>200||strlen($d['reference'])>200)throw new Exception('Enter a customer (up to 200 characters) and reference (up to 200). Existing quotations also require a number.');
    foreach(['date','expiry'] as $k){$v=DateTime::createFromFormat('!Y-m-d',$d[$k]);if(!$v||$v->format('Y-m-d')!==$d[$k])throw new Exception('Enter valid dates.');}
    if($d['expiry']<$d['date'])throw new Exception('Expiry cannot precede the quotation date.');
    $d['status']='Draft';if(!in_array($d['currency'],['AED','USD','EUR','CAD','INR'],true))throw new Exception('Invalid currency.');
    foreach(['vat','discount'] as $k){if(!is_numeric($d[$k])||!is_finite((float)$d[$k])||$d[$k]<0||$d[$k]>($k==='vat'?100:999999999))throw new Exception('Invalid VAT or discount.');$d[$k]=round((float)$d[$k],2);}
    $items=json_decode($_POST['items_json']??'',true);if(!is_array($items)||count($items)<1||count($items)>200)throw new Exception('Add between 1 and 200 items.');$d['items']=[];
    $catalogCheck=$p->prepare('SELECT COUNT(*) FROM catalog_items WHERE id=?');
    foreach($items as $i){$desc=trim((string)($i['description']??''));$part=trim((string)($i['part']??''));$unit=trim((string)($i['unit']??''));$catalogId=empty($i['catalog_item_id'])?null:(int)$i['catalog_item_id'];$qty=$i['qty']??null;$price=$i['price']??null;if(!$desc||strlen($desc)>10000||strlen($part)>200||strlen($unit)>30||!is_numeric($qty)||!is_numeric($price)||!is_finite((float)$qty)||!is_finite((float)$price)||$qty<=0||$qty>100000||$price<0||$price>99999999)throw new Exception('Each item needs a description, positive quantity and valid non-negative unit price.');if($catalogId){$catalogCheck->execute([$catalogId]);if(!(int)$catalogCheck->fetchColumn())throw new Exception('A selected catalogue item no longer exists. Reload the quotation editor.');}$d['items'][]=['catalog_item_id'=>$catalogId,'part'=>$part,'description'=>$desc,'unit'=>$unit,'qty'=>round((float)$qty,3),'price'=>round((float)$price,2)];if(end($d['items'])['qty']<=0)throw new Exception('Quantity must be at least 0.001.');}
    $d['customer_id']=(int)($_POST['customer_id']??0);if($d['customer_id'])customer_record($p,$d['customer_id']);
    $d['internal_expenses']=(float)($_POST['internal_expenses']??0);if(!is_numeric($_POST['internal_expenses']??0)||!is_finite($d['internal_expenses'])||$d['internal_expenses']<0||$d['internal_expenses']>999999999)throw new Exception('Enter valid internal costs.');$d['internal_expenses']=round($d['internal_expenses'],2);
    foreach($d['items'] as $i=>&$item){$cost=$items[$i]['cost']??null;if($cost===null||$cost==='')$item['cost']=null;else{if(!is_numeric($cost)||!is_finite((float)$cost)||$cost<0||$cost>99999999)throw new Exception('Enter valid item cost prices.');$item['cost']=round((float)$cost,2);}}unset($item);
    $t=totals($d);if($d['discount']>$t['subtotal'])throw new Exception('Discount cannot exceed the subtotal.');if($id)auth_edit(loadquote($p,$id));$note=trim((string)($_POST['revision_note']??''));if(strlen($note)>1000)throw new Exception('Revision note is too long.');if($t['total']>9999999999999.99)throw new Exception('Quotation total is too large.');
    $p->beginTransaction();$old=null;$rev=1;$reservationId=null;
    if($id){$q=$p->prepare('SELECT * FROM quotations WHERE id=? FOR UPDATE');$q->execute([$id]);$old=$q->fetch();auth_edit($old);if($old['version']!=(int)($_POST['version']??0))throw new Exception('This quotation changed in another tab. Reopen it before saving.');$rev=(int)$old['revision_no']+1;}
    elseif($d['number']===''){$reservation=DocumentNumberService::reserve($p,'customer_quotation',(int)auth_user()['id'],'customer_quotation');$d['number']=$reservation['number'];$reservationId=$reservation['reservation_id'];}
    $payload=json_encode($d,JSON_THROW_ON_ERROR);$values=[$d['number'],$d['reference'],$d['customer'],$d['status'],$d['date'],$t['total'],$payload,$d['customer_id']?:null,$rev];
    if($id){$q=$p->prepare('UPDATE quotations SET number=?,reference=?,customer=?,status=?,quote_date=?,total=?,payload=?,customer_id=?,revision_no=?,version=version+1 WHERE id=?');$q->execute(array_merge($values,[$id]));}
    else{$q=$p->prepare('INSERT INTO quotations(number,reference,customer,status,quote_date,total,payload,customer_id,revision_no,created_by) VALUES(?,?,?,?,?,?,?,?,?,?)');$q->execute(array_merge($values,[auth_user()['id']]));$id=(int)$p->lastInsertId();if($reservationId!==null)DocumentNumberService::commit($p,$reservationId,$id);}
    $q=$p->prepare('INSERT INTO quotation_revisions(quote_id,revision_no,payload,total,actor_id,note,recorded_at) VALUES(?,?,?,?,?,?,?)');$q->execute([$id,$rev,$payload,$t['total'],auth_user()['id'],$note,date('Y-m-d H:i:s')]);QuotationWorkflow::ensureDraft($p,$id,$rev,(int)auth_user()['id']);activity($p,'quotation',$id,$old?'Revised':'Created',$old?json_decode($old['payload'],true):null,$d);$p->commit();header('Location: '.(($_POST['action']??'')==='preview'?'view.php?id='.$id:'index.php'));exit;
}catch(Throwable $e){if($p->inTransaction())$p->rollBack();http_response_code(422);$message=$e instanceof PDOException?($e->getCode()==='23000'?'That quotation number already exists. Choose a unique number.':'The quotation could not be saved. Check the database connection.'): $e->getMessage();head('Check quotation');echo '<section class="card narrow"><h1>Check your quotation</h1><p class="alert">'.h($message).'</p><button type="button" data-history-back>Return to form</button></section>';foot();}
