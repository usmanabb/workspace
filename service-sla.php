<?php
require 'business.php';
require_once __DIR__.'/app/Operations/ServiceTickets.php';

$user=auth_require_permission('operations.tickets.view');
$pdo=business_db();
$id=(int)($_GET['ticket']??0);
$termId=(int)($_GET['term']??0);
$manage=auth_permission_scope('operations.amc.manage')==='all' && auth_permission_scope('operations.tickets.assign')==='all';
$ticket=null;
$term=null;
if ($id) {
    $query=$pdo->prepare('SELECT * FROM service_tickets WHERE id=?');
    $query->execute([$id]);
    $ticket=$query->fetch();
    if (!$ticket) { http_response_code(404); exit('Ticket not found.'); }
    auth_require_permission('operations.tickets.view',$ticket);
} elseif ($termId) {
    if (!$manage) { auth_denied(); }
    $query=$pdo->prepare('SELECT * FROM amc_contracts WHERE id=?');
    $query->execute([$termId]);
    $term=$query->fetch();
    if (!$term) { http_response_code(404); exit('AMC term not found.'); }
} else {
    http_response_code(404);
    exit('Open an AMC term or service ticket.');
}
$error='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    csrf();
    if (!$manage) { auth_denied(); }
    try {
        $pdo->beginTransaction();
        if ($ticket) {
            ServiceSla::control($pdo,$user,$id,(int)($_POST['version']??0),(string)($_POST['action']??''),$_POST);
        } else {
            ServiceSla::configure($pdo,$user,$termId,$_POST);
        }
        $pdo->commit();
        header('Location: service-sla.php?'.($ticket?'ticket='.$id:'term='.$termId),true,303);
        exit;
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        if (!$exception instanceof DomainException) { error_log($exception->getMessage()); }
        http_response_code(422);
        $error=$exception instanceof DomainException?$exception->getMessage():'The SLA change could not be saved.';
    }
}
if ($ticket) {
    $state=ServiceSla::state($pdo,$id);
    $editable=$manage && in_array($ticket['status'],['New','Assigned','In progress'],true);
    if ($editable && !$state) {
        $query=$pdo->prepare("SELECT p.id,c.contract_reference,c.coverage_type FROM service_sla_policies p JOIN amc_contracts c ON c.id=p.contract_id
            WHERE c.organization_id=? AND c.status='Confirmed' AND c.starts_on<=? AND c.ends_on>=?
            AND p.id=(SELECT MAX(n.id) FROM service_sla_policies n WHERE n.contract_id=c.id) ORDER BY p.id DESC");
        $query->execute([$ticket['organization_id'],substr($ticket['created_at'],0,10),date('Y-m-d')]);
        $policies=$query->fetchAll();
        $query=$pdo->prepare('SELECT DISTINCT a.id,a.asset_tag,a.name FROM customer_assets a JOIN amc_contract_assets l ON l.asset_id=a.id
            WHERE a.organization_id=? AND a.retired_at IS NULL ORDER BY a.asset_tag');
        $query->execute([$ticket['organization_id']]);
        $assets=$query->fetchAll();
    }
    $query=$pdo->prepare('SELECT target,due_at,processed_at,recipients_json FROM service_sla_alerts WHERE ticket_id=? ORDER BY processed_at');
    $query->execute([$id]);
    $alerts=$query->fetchAll();
} else {
    $query=$pdo->prepare('SELECT id,policy_json,created_at FROM service_sla_policies WHERE contract_id=? ORDER BY id DESC');
    $query->execute([$termId]);
    $versions=$query->fetchAll();
    $latest=$versions?json_decode($versions[0]['policy_json'],true,512,JSON_THROW_ON_ERROR):null;
    $dispatch=ServiceSla::dispatchers($pdo);
}
$csrfField=static function(): void { echo '<input type="hidden" name="csrf" value="'.h(token()).'">'; };
head('Contract SLA');
?>
<div class="page-title"><div><h1>Contract SLA</h1><p><?=h($ticket?'Ticket #'.$id.' · '.$ticket['title']:$term['contract_reference'])?></p></div>
    <a href="<?=$ticket?'service-tickets.php?id='.$id:'amc-contracts.php?id='.$termId?>">Back</a></div>
<?php if ($error): ?><p class="alert" role="alert"><?=h($error)?></p><?php endif ?>
<?php if ($ticket): ?>
<section class="card"><h2>Applied policy</h2>
    <?php if ($state): ?>
        <p>Policy #<?=$state['policy_id']?> · Applied <?=h($state['applied_at'])?></p>
        <p>Acknowledgement due <?=h($ticket['response_due_at'])?> · Resolution <?=h($state['paused_at']?'paused since '.$state['paused_at']:'due '.$ticket['resolution_due_at'])?></p>
        <?php if ($editable): ?><form method="post"><?php $csrfField(); ?><input type="hidden" name="version" value="<?=$ticket['version']?>">
            <label><?=$state['paused_at']?'Resume reason':'Reason for waiting for the customer'?><input name="note" maxlength="500" required></label>
            <button name="action" value="<?=$state['paused_at']?'resume':'pause'?>"><?=$state['paused_at']?'Resume resolution clock':'Pause resolution clock'?></button>
        </form><?php endif ?>
    <?php else: ?><p>This ticket uses its manual targets.</p>
        <?php if ($editable && $policies): ?><form method="post"><?php $csrfField(); ?><input type="hidden" name="version" value="<?=$ticket['version']?>">
            <label>Policy<select name="policy_id" required><option value="">Choose an effective policy</option>
            <?php foreach ($policies as $policy): ?><option value="<?=$policy['id']?>"><?=h('#'.$policy['id'].' · '.$policy['contract_reference'].' · '.$policy['coverage_type'])?></option><?php endforeach ?>
            </select></label><label>Covered asset for asset-only policies<select name="asset_id"><option value="">No asset</option>
            <?php foreach ($assets as $asset): ?><option value="<?=$asset['id']?>"><?=h($asset['asset_tag'].' · '.$asset['name'])?></option><?php endforeach ?>
            </select></label><button name="action" value="apply">Apply from ticket intake</button>
        </form><?php endif ?>
    <?php endif ?>
</section>
<?php if ($alerts): ?><section class="card"><h2>Escalation history</h2><ul>
    <?php foreach ($alerts as $alert): ?><li><?=h(ucfirst($alert['target']).' due '.$alert['due_at'].' · processed '.$alert['processed_at'])?>
        · <?=count(json_decode($alert['recipients_json'],true,512,JSON_THROW_ON_ERROR))?> recipient(s)</li><?php endforeach ?>
</ul></section><?php endif ?>
<?php else: ?>
<section class="card"><h2>Confirmed policy versions</h2>
    <?php if (!$versions): ?><p>No policy confirmed.</p><?php endif ?>
    <ul><?php foreach ($versions as $version): ?><li>#<?=$version['id']?> · <?=h($version['created_at'])?></li><?php endforeach ?></ul>
</section>
<?php if ($term['status']==='Confirmed' && $term['ends_on']>=date('Y-m-d')): ?>
<section class="card"><h2>Confirm a policy version</h2>
    <p>The new version is available for future SLA assignments. Existing ticket targets retain their version.</p>
    <form method="post"><?php $csrfField(); ?>
        <fieldset><legend>Working days in Dubai time</legend>
            <?php foreach ([1=>'Mon',2=>'Tue',3=>'Wed',4=>'Thu',5=>'Fri',6=>'Sat',7=>'Sun'] as $n=>$name): ?>
                <label><input type="checkbox" name="days[]" value="<?=$n?>" <?=in_array($n,$latest['days']??[1,2,3,4,5],true)?'checked':''?>> <?=h($name)?></label>
            <?php endforeach ?>
        </fieldset>
        <div class="grid"><label>Opens<input name="opens" type="time" value="<?=h($latest['opens']??'09:00')?>" required></label>
            <label>Closes<input name="closes" type="time" value="<?=h($latest['closes']??'18:00')?>" required></label></div>
        <label>Holiday dates (YYYY-MM-DD, one per line)<textarea name="holidays"><?=h(implode("\n",$latest['holidays']??[]))?></textarea></label>
        <table><thead><tr><th>Priority</th><th>Acknowledgement (business minutes)</th><th>Resolution (business minutes)</th></tr></thead><tbody>
            <?php foreach (ServiceTickets::PRIORITIES as $priority): ?><tr><th><?=h($priority)?></th>
                <td><input aria-label="<?=h($priority.' acknowledgement minutes')?>" name="response[<?=h($priority)?>]" type="number" min="1" max="525600" value="<?=h($latest['targets'][$priority][0]??'')?>" required></td>
                <td><input aria-label="<?=h($priority.' resolution minutes')?>" name="resolution[<?=h($priority)?>]" type="number" min="1" max="525600" value="<?=h($latest['targets'][$priority][1]??'')?>" required></td></tr><?php endforeach ?>
        </tbody></table>
        <label>Dispatch recipients<select name="dispatch[]" multiple required>
            <?php foreach ($dispatch as $recipient): ?><option value="<?=$recipient['id']?>" <?=in_array((int)$recipient['id'],$latest['dispatch']??[],true)?'selected':''?>><?=h($recipient['display_name'])?></option><?php endforeach ?>
        </select></label>
        <button class="button primary">Confirm SLA policy</button>
    </form>
</section><?php endif ?>
<?php endif; foot(); ?>
