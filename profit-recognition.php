<?php
require 'business.php';
require_once __DIR__.'/app/Finance/ProfitRecognitionService.php';

auth_require_permission('finance.recognition.view');
$pdo=business_db();
$actor=(int)auth_user()['id'];
$id=(int)($_GET['id']??0);
$error='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    csrf();
    $action=(string)($_POST['action']??'');
    $permission=in_array($action,['prepare','request_reversal'],true)?'prepare':'approve';
    auth_require_permission('finance.recognition.'.$permission);
    try {
        $pdo->beginTransaction();
        if ($action==='prepare') {
            $selection=$_POST['costs']??[];
            if (!is_array($selection) || array_filter($selection,static fn($value)=>!is_string($value))) {
                throw new DomainException('Select valid direct costs.');
            }
            $id=ProfitRecognitionService::prepare($pdo,(int)($_POST['invoice_id']??0),$selection,$_POST,supplier_pdf_upload(),$actor);
        } else {
            ProfitRecognitionService::transition($pdo,$id,$action,(string)($_POST['note']??''),$actor);
        }
        $pdo->commit();
        header('Location: profit-recognition.php?id='.$id, true, 303);
        exit;
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        http_response_code(422);
        $error=($exception instanceof DomainException || $exception instanceof InvalidArgumentException)
            ? $exception->getMessage() : 'Could not save the entry. Check your evidence and whether an invoice or cost is already in use.';
        if ($exception instanceof PDOException && $exception->getCode()!=='23000') {
            error_log($exception->getMessage());
        }
    }
}

$record=null;
$recognitionCandidate=null;
if ($id) {
    $query=$pdo->prepare('SELECT r.id,r.invoice_id,r.status,r.recognized_date,r.evidence_reference,r.rationale,r.revenue_aed,r.direct_cost_aed,r.created_by,i.invoice_number
        FROM profit_recognitions r JOIN customer_invoices i ON i.id=r.invoice_id WHERE r.id=?');
    $query->execute([$id]);
    $record=$query->fetch();
    if (!$record) {
        http_response_code(404);
        exit('Recognition record was not found.');
    }
    if (isset($_GET['evidence'])) {
        $query=$pdo->prepare('SELECT evidence_pdf,evidence_sha256 FROM profit_recognitions WHERE id=?');
        $query->execute([$id]);
        $file=$query->fetch();
        if (!hash_equals($file['evidence_sha256'],hash('sha256',$file['evidence_pdf']))) {
            http_response_code(409);
            exit('The stored evidence failed its integrity check.');
        }
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="transfer-evidence-'.$id.'.pdf"');
        header('Cache-Control: no-store');
        echo $file['evidence_pdf'];
        exit;
    }
    $sources=ProfitRecognitionService::sources($pdo,$id);
    $issues=ProfitRecognitionService::issues($pdo,$record);
    $query=$pdo->prepare('SELECT e.*,u.display_name FROM profit_recognition_events e JOIN auth_users u ON u.id=e.actor_id WHERE e.recognition_id=? ORDER BY e.id DESC');
    $query->execute([$id]);
    $events=$query->fetchAll();
} else {
    $page=max(1,min(100000,(int)($_GET['page']??1)));
    $offset=($page-1)*30;
    $records=$pdo->query("SELECT r.id,r.invoice_id,r.status,r.recognized_date,r.revenue_aed,r.direct_cost_aed,i.invoice_number
        FROM profit_recognitions r JOIN customer_invoices i ON i.id=r.invoice_id ORDER BY r.id DESC LIMIT 31 OFFSET $offset")->fetchAll();
    $queue=$pdo->query("SELECT i.id,i.invoice_number,i.status,i.invoice_type,o.status order_status
        FROM customer_invoices i JOIN sales_orders o ON o.id=i.order_id
        LEFT JOIN profit_recognitions r ON r.invoice_id=i.id AND r.active_slot=1
        WHERE r.id IS NULL AND i.status IN ('Issued','Part-paid','Paid','Credited') ORDER BY i.id DESC LIMIT 31 OFFSET $offset")->fetchAll();
    $invoiceId=(int)($_GET['invoice_id']??$_POST['invoice_id']??0);
    if ($invoiceId && auth_can('finance.recognition.prepare')) {
        $query=$pdo->prepare("SELECT i.id,i.invoice_number,i.net_aed FROM customer_invoices i JOIN sales_orders o ON o.id=i.order_id
            WHERE i.id=? AND i.invoice_type='Final' AND i.status IN ('Issued','Part-paid','Paid') AND o.status='Completed'");
        $query->execute([$invoiceId]);
        $recognitionCandidate=$query->fetch();
        $filter=trim((string)($_GET['cost_ref']??''));
        if ($recognitionCandidate) {
            $query=$pdo->prepare("SELECT 'bill' kind,b.id,b.bill_number reference,b.net_aed,b.tax_aed,b.total_aed,b.input_vat_treatment
                FROM vendor_bills b WHERE b.status IN ('Posted','Part-paid','Paid') AND b.bill_number LIKE ?
                  AND NOT EXISTS(SELECT 1 FROM profit_recognition_costs c WHERE c.source_kind='bill' AND c.source_id=b.id AND c.active_slot=1)
                UNION ALL
                SELECT 'expense',e.id,e.expense_number,e.net_aed,e.tax_aed,e.total_aed,e.input_vat_treatment
                FROM finance_expenses e WHERE e.status='Posted' AND e.expense_number LIKE ?
                  AND NOT EXISTS(SELECT 1 FROM profit_recognition_costs c WHERE c.source_kind='expense' AND c.source_id=e.id AND c.active_slot=1)
                ORDER BY id DESC LIMIT 100");
            $query->execute(['%'.$filter.'%','%'.$filter.'%']);
            $costs=$query->fetchAll();
        }
    }
}
head('Recognized gross profit');
?>
<div class="page-title"><div><p class="eyebrow">FINANCE</p><h1>Recognized gross profit</h1></div>
<?php if ($record): ?><a href="profit-recognition.php">Back to recognition</a><?php endif ?></div>
<?php if ($error): ?><p class="alert"><?=h($error)?></p><?php endif ?>

<?php if ($record): ?>
<section class="card">
    <h2><?=h($record['invoice_number'])?> · <?=h($record['status'])?></h2>
    <p>Transfer date <?=h($record['recognized_date'])?> · <?=h($record['evidence_reference'])?></p>
    <p><?=h($record['rationale'])?></p>
    <p>Revenue AED <?=h($record['revenue_aed'])?> · Direct cost AED <?=h($record['direct_cost_aed'])?>
        · Recorded gross profit AED <?=h(Decimal::subtract($record['revenue_aed'],$record['direct_cost_aed'],2))?></p>
    <p><a href="customer-invoice-view.php?id=<?=$record['invoice_id']?>">View invoice</a> · <a href="?id=<?=$id?>&amp;evidence=1">Download transfer evidence</a></p>
    <?php foreach ($issues as $issue): ?><p class="alert"><?=h($issue)?></p><?php endforeach ?>
    <h3>Direct cost sources</h3>
    <ul><?php foreach ($sources as $source): ?>
        <li><a href="<?=$source['source_kind']==='bill'?'vendor-bill-view.php':'expense-view.php'?>?id=<?=$source['source_id']?>"><?=h($source['source_reference'])?></a> · AED <?=h($source['amount_aed'])?></li>
    <?php endforeach ?></ul>
    <?php
    $actions=match($record['status']) {
        'Submitted'=>auth_can('finance.recognition.approve') && (int)$record['created_by']!==$actor
            ? ($issues?['reject'=>'Return submission']:['approve'=>'Approve recognition','reject'=>'Return submission']):[],
        'Recognized'=>auth_can('finance.recognition.prepare')?['request_reversal'=>'Request reversal']:[],
        'Reversal requested'=>auth_can('finance.recognition.approve')?['approve_reversal'=>'Approve reversal','decline_reversal'=>'Decline reversal']:[],
        default=>[],
    };
    ?>
    <?php if ($actions): ?>
    <form method="post"><input type="hidden" name="csrf" value="<?=h(token())?>">
        <label>Review note (required for returns and reversals)<input name="note" maxlength="2000"></label>
        <?php foreach ($actions as $key=>$label): ?><button name="action" value="<?=h($key)?>"><?=h($label)?></button><?php endforeach ?>
    </form>
    <?php endif ?>
</section>
<section class="card"><h2>Audit trail</h2><ul>
    <?php foreach ($events as $event): ?><li><?=h($event['recorded_at'].' · '.$event['display_name'].' · '.str_replace('_',' ',$event['action_key']).' · '.$event['note'])?></li><?php endforeach ?>
</ul></section>
<?php else: ?>
<?php if ($recognitionCandidate): ?>
<section class="card">
    <h2>Prepare recognition for <?=h($recognitionCandidate['invoice_number'])?></h2>
    <p>Invoice net revenue AED <?=h($recognitionCandidate['net_aed'])?>. Select posted costs that belong entirely to this invoice.</p>
    <form method="get" class="search">
        <input type="hidden" name="invoice_id" value="<?=$invoiceId?>">
        <label>Find cost reference<input name="cost_ref" value="<?=h($filter)?>"></label><button>Filter</button>
    </form>
    <form method="post" enctype="multipart/form-data">
        <input type="hidden" name="csrf" value="<?=h(token())?>">
        <input type="hidden" name="invoice_id" value="<?=$invoiceId?>">
        <div class="grid">
            <label>Transfer date<input type="date" name="recognized_date" max="<?=date('Y-m-d')?>" value="<?=h($_POST['recognized_date']??'')?>" required></label>
            <label>Evidence reference<input name="reference" maxlength="255" value="<?=h($_POST['reference']??'')?>" required></label>
            <label>Delivery or acceptance evidence (PDF)<input type="file" name="document" accept="application/pdf,.pdf" required></label>
        </div>
        <label>Basis for point-in-time recognition and cost assignment<textarea name="rationale" maxlength="2000" required><?=h($_POST['rationale']??'')?></textarea></label>
        <fieldset><legend>Posted direct costs</legend>
        <?php foreach ($costs as $cost):
            $key=$cost['kind'].':'.$cost['id'];
            $review=$cost['input_vat_treatment']==='Pending review' && Decimal::compare($cost['tax_aed'],'0',2)>0;
            $amount=$cost['input_vat_treatment']==='Blocked'?$cost['total_aed']:$cost['net_aed'];
        ?>
            <label class="form-check"><input class="form-check-input" type="checkbox" name="costs[]" value="<?=h($key)?>" <?=$review?'disabled':''?>>
                <?=h($cost['reference'].' · AED '.$amount.($review?' · VAT review pending':''))?></label>
        <?php endforeach ?>
        <?php if (!$costs): ?><p>No matching source documents. This invoice stays in the review queue.</p><?php endif ?>
        </fieldset>
        <button class="button primary" name="action" value="prepare" <?=$costs?'':'disabled'?>>Submit for approval</button>
    </form>
</section>
<?php endif ?>
<section class="card"><h2>Recognition records</h2>
<div class="table-responsive"><table><thead><tr><th>Invoice</th><th>Transfer date</th><th>Status</th><th>Recognized gross profit (AED)</th><th>Reconciliation</th></tr></thead><tbody>
<?php foreach (array_slice($records,0,30) as $entry):
    $active=in_array($entry['status'],['Recognized','Reversal requested'],true);
    $issues=$active || $entry['status']==='Submitted'?ProfitRecognitionService::issues($pdo,$entry):[];
?>
<tr><td><a href="?id=<?=$entry['id']?>"><?=h($entry['invoice_number'])?></a></td><td><?=h($entry['recognized_date'])?></td>
    <td><?=h($entry['status'])?></td><td><?=h($active&&!$issues?Decimal::subtract($entry['revenue_aed'],$entry['direct_cost_aed'],2):'—')?></td>
    <td><?=h($issues?implode(' ',$issues):($active?'Reconciled':'—'))?></td></tr>
<?php endforeach ?>
<?php if (!$records): ?><tr><td colspan="5">No recognition entries.</td></tr><?php endif ?>
</tbody></table></div></section>
<section class="card"><h2>Invoices awaiting review</h2>
<div class="table-responsive"><table><thead><tr><th>Invoice</th><th>Status</th><th>Review</th></tr></thead><tbody>
<?php foreach (array_slice($queue,0,30) as $invoice):
    $eligible=$invoice['status']!=='Credited' && $invoice['invoice_type']==='Final' && $invoice['order_status']==='Completed';
?>
<tr><td><a href="customer-invoice-view.php?id=<?=$invoice['id']?>"><?=h($invoice['invoice_number'])?></a></td>
    <td><?=h($invoice['status'])?></td><td>
    <?php if ($eligible && auth_can('finance.recognition.prepare')): ?><a href="?invoice_id=<?=$invoice['id']?>">Review evidence and costs</a>
    <?php elseif ($invoice['status']==='Credited'): ?>Credit note review
    <?php elseif (!$eligible): ?>Advance, progress or incomplete order review
    <?php else: ?>Awaiting Accountant review<?php endif ?></td></tr>
<?php endforeach ?>
<?php if (!$queue): ?><tr><td colspan="3">No invoices awaiting review.</td></tr><?php endif ?>
</tbody></table></div>
<?=render_pagination($page,$page+(count($records)>30||count($queue)>30?1:0))?>
</section>
<?php endif; foot(); ?>
