<?php
require 'business.php';
require_once __DIR__.'/app/Operations/ServiceVisits.php';

$user=auth_require_permission('operations.tickets.view');
$pdo=business_db();
$ticketId=(int)($_GET['ticket_id']??0);
$query=$pdo->prepare('SELECT id,title,status,assigned_to,created_by FROM service_tickets WHERE id=?');
$query->execute([$ticketId]);
$ticket=$query->fetch();
if (!$ticket) { http_response_code(404); exit('Ticket not found.'); }
auth_require_permission('operations.tickets.view',$ticket);
$recording=ServiceVisits::mayRecord($pdo,$user,$ticket);

if (isset($_GET['report']) || isset($_GET['photo'])) {
    $report=isset($_GET['report']);
    $downloadId=(int)($_GET[$report?'report':'photo']);
    $query=$pdo->prepare($report
        ? "SELECT pdf_blob AS content,pdf_sha256 AS sha256,'application/pdf' AS mime_type FROM service_visits WHERE ticket_id=? AND id=?"
        : 'SELECT p.image_blob AS content,p.sha256,p.mime_type FROM service_visit_photos p JOIN service_visits v ON v.id=p.visit_id WHERE v.ticket_id=? AND p.id=?');
    $query->execute([$ticketId,$downloadId]);
    $download=$query->fetch();
    if (!$download || !is_string($download['content'])) { http_response_code(404); exit('File not found.'); }
    if (!hash_equals($download['sha256'],hash('sha256',$download['content']))) {
        http_response_code(409);
        exit('The stored file failed verification.');
    }
    $extension=match($download['mime_type']) {'application/pdf'=>'pdf','image/jpeg'=>'jpg','image/png'=>'png'};
    header('Content-Type: '.$download['mime_type']);
    header('Content-Disposition: attachment; filename="'.($report?'service-report':'site-photo').'-'.$downloadId.'.'.$extension.'"');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo $download['content'];
    exit;
}

$error='';
$submission=bin2hex(random_bytes(16));
if ($_SERVER['REQUEST_METHOD']==='POST') {
    csrf();
    try {
        $photos=[];
        $files=$_FILES['photos']??null;
        if ($files) {
            if (!is_array($files['error']) || count($files['error'])>3) {
                throw new DomainException('Select up to three photos.');
            }
            foreach ($files['error'] as $index=>$code) {
                if ($code===UPLOAD_ERR_NO_FILE) { continue; }
                if ($code!==UPLOAD_ERR_OK || $files['size'][$index]>2097152 || !is_uploaded_file($files['tmp_name'][$index])) {
                    throw new DomainException('Each photo must upload successfully and be at most 2 MB.');
                }
                $photos[]=file_get_contents($files['tmp_name'][$index]);
            }
        }
        $pdo->beginTransaction();
        $visitId=ServiceVisits::record($pdo,$user,$ticketId,$_POST,$photos);
        $pdo->commit();
        header('Location: service-visits.php?ticket_id='.$ticketId.'#visit-'.$visitId,true,303);
        exit;
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        if (!$exception instanceof DomainException) { error_log($exception->getMessage()); }
        http_response_code(422);
        $error=$exception instanceof DomainException?$exception->getMessage():'Could not record the visit and issue its report.';
    }
}

$query=$pdo->prepare('SELECT v.id,v.started_at,v.ended_at,v.work_notes,v.materials,v.acknowledgement_name,v.acknowledgement_reference,u.display_name
    FROM service_visits v JOIN auth_users u ON u.id=v.recorded_by WHERE v.ticket_id=? ORDER BY v.started_at DESC,v.id DESC');
$query->execute([$ticketId]);
$visits=$query->fetchAll();
$query=$pdo->prepare('SELECT p.id,p.visit_id FROM service_visit_photos p JOIN service_visits v ON v.id=p.visit_id WHERE v.ticket_id=? ORDER BY p.id');
$query->execute([$ticketId]);
$photoIds=[];
foreach ($query->fetchAll() as $photo) { $photoIds[$photo['visit_id']][]=$photo['id']; }
head('Site visits');
?>
<div class="page-title"><div><h1>Site visits</h1><p><?=h('#'.$ticketId.' · '.$ticket['title'])?></p></div>
    <a href="service-tickets.php?id=<?=$ticketId?>">Back to ticket</a></div>
<?php if ($error): ?><p class="alert" role="alert"><?=h($error)?></p><?php endif ?>
<?php if ($recording): ?>
<section class="card">
    <h2>Record a completed visit</h2>
    <form method="post" enctype="multipart/form-data">
        <input type="hidden" name="csrf" value="<?=h(token())?>">
        <input type="hidden" name="submission_key" value="<?=h($submission)?>">
        <div class="grid">
            <label>Started (Dubai time)<input type="datetime-local" name="started_at" value="<?=h($_POST['started_at']??'')?>" required></label>
            <label>Finished (Dubai time)<input type="datetime-local" name="ended_at" value="<?=h($_POST['ended_at']??'')?>" required></label>
        </div>
        <label>Work performed and outcome<textarea name="work_notes" maxlength="4000" required><?=h($_POST['work_notes']??'')?></textarea></label>
        <label>Materials and quantities<textarea name="materials" maxlength="2000"><?=h($_POST['materials']??'')?></textarea></label>
        <div class="grid">
            <label>Customer representative<input name="acknowledgement_name" maxlength="160" value="<?=h($_POST['acknowledgement_name']??'')?>"></label>
            <label>Confirmation method or reference<input name="acknowledgement_reference" maxlength="255" value="<?=h($_POST['acknowledgement_reference']??'')?>"></label>
        </div>
        <p class="hint">Record the representative and confirmation only if received. Blank fields appear as pending on the report.</p>
        <label>Photos (up to 3 JPEG or PNG files, 2 MB each)<input type="file" name="photos[]" accept="image/jpeg,image/png" multiple></label>
        <p class="hint">Saving issues a permanent copy of the report.</p>
        <button class="button primary">Save visit and issue report</button>
    </form>
</section>
<?php endif ?>
<?php foreach ($visits as $visit): ?>
<section class="card" id="visit-<?=$visit['id']?>">
    <div class="page-title"><div><h2>Visit #<?=$visit['id']?></h2><p><?=h($visit['display_name'].' · '.$visit['started_at'].' to '.$visit['ended_at'])?> (Dubai time)</p></div>
    <div class="actions"><a class="button" href="?ticket_id=<?=$ticketId?>&amp;report=<?=$visit['id']?>">Download service report</a>
    <a class="button" href="service-addenda.php?ticket=<?=$ticketId?>&amp;visit=<?=$visit['id']?>">Report addenda</a></div></div>
    <h3>Work performed</h3><p><?=nl2br(h($visit['work_notes']))?></p>
    <h3>Materials</h3><p><?=nl2br(h($visit['materials']?:'None recorded'))?></p>
    <h3>Customer acknowledgement</h3><p><?=h($visit['acknowledgement_name']?($visit['acknowledgement_name'].' · '.$visit['acknowledgement_reference']):'Pending')?></p>
    <?php if (!empty($photoIds[$visit['id']])): ?><div class="actions">
        <?php foreach ($photoIds[$visit['id']] as $index=>$photoId): ?>
            <a class="button" href="?ticket_id=<?=$ticketId?>&amp;photo=<?=$photoId?>">Download photo <?=$index+1?></a>
        <?php endforeach ?>
    </div><?php endif ?>
</section>
<?php endforeach ?>
<?php if (!$visits): ?><section class="card"><p>No site visits recorded.</p></section><?php endif ?>
<?php foot(); ?>
