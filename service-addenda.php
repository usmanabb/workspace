<?php
require 'business.php';
require_once __DIR__.'/app/Operations/ServiceAddenda.php';

$user=auth_require_permission('operations.tickets.view');
$pdo=business_db();
$ticketId=(int)($_GET['ticket']??0);
$visitId=(int)($_GET['visit']??0);
$query=$pdo->prepare("SELECT t.id,t.title,t.created_by,t.assigned_to,v.id AS visit_id FROM service_tickets t
    JOIN service_visits v ON v.ticket_id=t.id WHERE t.id=? AND v.id=? AND v.pdf_sha256<>''");
$query->execute([$ticketId,$visitId]);
$ticket=$query->fetch();
if (!$ticket) { http_response_code(404); exit('Issued visit report not found.'); }
auth_require_permission('operations.tickets.view',$ticket);
$maySubmit=ServiceAddenda::maySubmit($pdo,$user,$ticket);
$mayDecide=auth_can('operations.tickets.assign',$ticket);
header('Cache-Control: no-store');
$uri='service-addenda.php?ticket='.$ticketId.'&visit='.$visitId;

if (isset($_GET['pdf']) || isset($_GET['evidence'])) {
    $pdf=isset($_GET['pdf']);
    $download=(int)($_GET[$pdf?'pdf':'evidence']??0);
    $query=$pdo->prepare($pdf
        ? "SELECT pdf_blob AS bytes,pdf_sha256 AS digest FROM service_visit_addenda WHERE id=? AND visit_id=? AND status='Issued'"
        : 'SELECT evidence_blob AS bytes,evidence_sha256 AS digest FROM service_visit_addenda WHERE id=? AND visit_id=?');
    $query->execute([$download,$visitId]);
    $row=$query->fetch();
    if (!$row || $row['bytes']===null) { http_response_code(404); exit('File not found.'); }
    if (!hash_equals($row['digest'],hash('sha256',$row['bytes']))) { http_response_code(409); exit('File verification failed.'); }
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="'.($pdf?'service-addendum-':'addendum-evidence-').$download.'.pdf"');
    header('X-Content-Type-Options: nosniff');
    echo $row['bytes'];
    exit;
}

$error='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    csrf();
    try {
        $pdo->beginTransaction();
        $action=(string)($_POST['action']??'');
        if ($action==='submit') {
            $evidence=null;
            $file=$_FILES['evidence']??null;
            if ($file && ($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE) {
                if ($file['error']!==UPLOAD_ERR_OK || $file['size']>2097152 || !is_uploaded_file($file['tmp_name'])) {
                    throw new DomainException('Upload a readable PDF up to 2 MB.');
                }
                $evidence=file_get_contents($file['tmp_name']);
                if ($evidence===false) { throw new DomainException('The evidence could not be read.'); }
            }
            ServiceAddenda::submit($pdo,$user,$ticketId,$visitId,$_POST,$evidence);
        } else {
            ServiceAddenda::decide($pdo,$user,$ticketId,$visitId,(int)($_POST['addendum_id']??0),$action,$_POST['decision_note']??'');
        }
        $pdo->commit();
        header('Location: '.$uri,true,303);
        exit;
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        if (!$exception instanceof DomainException) { error_log($exception->getMessage()); }
        http_response_code(422);
        $error=$exception instanceof DomainException?$exception->getMessage():'The addendum change could not be recorded.';
    }
}
$query=$pdo->prepare('SELECT a.id,a.kind,a.status,a.supersedes_id,a.customer_representative,a.acknowledged_on,a.evidence_reference,
    a.evidence_sha256,a.explanation,a.correction_reason,a.submitted_at,a.decided_at,a.decision_note,u.display_name,reviewer.display_name AS reviewer
    FROM service_visit_addenda a JOIN auth_users u ON u.id=a.submitted_by LEFT JOIN auth_users reviewer ON reviewer.id=a.decided_by
    WHERE a.visit_id=? ORDER BY a.id DESC');
$query->execute([$visitId]);
$addenda=$query->fetchAll();
$issued=array_filter($addenda,static fn($row)=>$row['status']==='Issued');
$csrfField=static function(): void { echo '<input type="hidden" name="csrf" value="'.h(token()).'">'; };
head('Report addenda');
?>
<div class="page-title"><div><h1>Report addenda</h1><p><?=h('Visit #'.$visitId.' · '.$ticket['title'])?></p></div>
    <a href="service-visits.php?ticket_id=<?=$ticketId?>#visit-<?=$visitId?>">Back to visit</a></div>
<?php if ($error): ?><p class="alert" role="alert"><?=h($error)?></p><?php endif ?>
<?php if ($maySubmit): ?>
<section class="card"><h2>Submit addendum for review</h2>
    <form method="post" enctype="multipart/form-data"><?php $csrfField(); ?>
        <input type="hidden" name="submission_key" value="<?=h(bin2hex(random_bytes(16)))?>">
        <div class="grid">
            <label>Type<select name="kind"><option>Acknowledgement</option><option>Correction</option></select></label>
            <label>Customer representative (acknowledgement)<input name="representative" maxlength="160"></label>
            <label>Acknowledged on<input name="acknowledged_on" type="date" max="<?=date('Y-m-d')?>"></label>
            <label>Supporting reference<input name="reference" maxlength="255"></label>
            <label>Evidence PDF (up to 2 MB)<input type="file" name="evidence" accept=".pdf,application/pdf"></label>
            <label>Supersedes (correction only)<select name="supersedes_id"><option value="">Original service report</option>
                <?php foreach ($issued as $row): ?><option value="<?=$row['id']?>">Addendum #<?=$row['id']?></option><?php endforeach ?>
            </select></label>
        </div>
        <label>Reason for correction<input name="correction_reason" maxlength="500"></label>
        <label>Details or corrected text<textarea name="explanation" maxlength="3000"></textarea></label>
        <button class="button primary" name="action" value="submit">Submit addendum</button>
    </form>
</section><?php endif ?>
<section class="card"><h2>Addendum history</h2>
    <?php if (!$addenda): ?><p>No addenda recorded.</p><?php endif ?>
    <?php foreach ($addenda as $row): ?><section class="card">
        <h3><?=h('#'.$row['id'].' · '.$row['kind'].' · '.$row['status'])?></h3>
        <p>Submitted by <?=h($row['display_name'].' · '.$row['submitted_at'])?>
            <?php if ($row['supersedes_id']): ?> · Supersedes #<?=$row['supersedes_id']?><?php endif ?></p>
        <?php if ($row['customer_representative']): ?><p><?=h($row['customer_representative'].' · '.$row['acknowledged_on'])?></p><?php endif ?>
        <?php if ($row['explanation']!==''): ?><p><?=nl2br(h($row['explanation']))?></p><?php endif ?>
        <?php if ($row['correction_reason']!==''): ?><p>Correction reason <?=h($row['correction_reason'])?></p><?php endif ?>
        <?php if ($row['evidence_reference']!==''): ?><p>Supporting reference <?=h($row['evidence_reference'])?></p><?php endif ?>
        <?php if ($row['evidence_sha256']): ?><a href="<?=h($uri.'&evidence='.$row['id'])?>">Download evidence</a><?php endif ?>
        <?php if ($row['status']==='Issued'): ?><a class="button" href="<?=h($uri.'&pdf='.$row['id'])?>">Download addendum PDF</a><?php endif ?>
        <?php if ($row['decided_at']): ?><p>Reviewed by <?=h($row['reviewer'].' · '.$row['decided_at'].' · '.$row['decision_note'])?></p><?php endif ?>
        <?php if ($mayDecide && $row['status']==='Submitted'): ?><form method="post"><?php $csrfField(); ?>
            <input type="hidden" name="addendum_id" value="<?=$row['id']?>">
            <label>Review or rejection reason<input name="decision_note" maxlength="500" required></label>
            <button name="action" value="issue">Approve and issue PDF</button><button name="action" value="reject">Reject</button>
        </form><?php endif ?>
    </section><?php endforeach ?>
</section>
<?php foot(); ?>
