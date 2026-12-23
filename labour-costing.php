<?php
require 'business.php';
require_once __DIR__.'/app/Operations/EngineeringLabourCosts.php';

$user=auth_require_permission('finance.labour.view');
if (auth_permission_scope('finance.labour.view')!=='all') { auth_denied(); }
$pdo=business_db();
$manage=auth_permission_scope('finance.labour.manage')==='all';
$visitId=(int)($_GET['visit']??0);
$tab=($_GET['tab']??'')==='rates'?'rates':'visits';
$error='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    csrf();
    if (!$manage) { auth_denied(); }
    try {
        $pdo->beginTransaction();
        switch ($_POST['action']??'') {
            case 'rate':
                EngineeringLabourCosts::addRate($pdo,$user,$_POST);
                $destination='?tab=rates&engineer='.(int)$_POST['engineer_id'];
                break;
            case 'record':
                EngineeringLabourCosts::record($pdo,$user,$visitId,(int)($_POST['rate_id']??0));
                $destination='?visit='.$visitId;
                break;
            case 'reverse':
                $id=(int)($_POST['cost_id']??0);
                $query=$pdo->prepare('SELECT id FROM engineering_visit_costs WHERE id=? AND visit_id=?');
                $query->execute([$id,$visitId]);
                if (!$query->fetchColumn()) { throw new DomainException('The visit cost entry is unavailable.'); }
                EngineeringLabourCosts::reverse($pdo,$user,$id,$_POST['reason']??'');
                $destination='?visit='.$visitId;
                break;
            default:
                throw new DomainException('Unknown labour-costing action.');
        }
        $pdo->commit();
        header('Location: labour-costing.php'.$destination,true,303);
        exit;
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        if (!$exception instanceof DomainException) { error_log($exception->getMessage()); }
        http_response_code(422);
        $error=$exception instanceof DomainException?$exception->getMessage():'Could not save the labour-costing change.';
    }
}
header('Cache-Control: no-store');

$page=max(1,min(10000,(int)($_GET['page']??1)));
$offset=($page-1)*30;
$visit=null;
if ($visitId) {
    $query=$pdo->prepare('SELECT v.id,v.ticket_id,v.recorded_by,v.started_at,v.ended_at,u.display_name,t.title,t.assigned_to,t.created_by,o.legal_name AS customer,
        TIMESTAMPDIFF(MINUTE,v.started_at,v.ended_at) AS minutes FROM service_visits v
        JOIN service_tickets t ON t.id=v.ticket_id JOIN crm_organizations o ON o.id=t.organization_id
        JOIN auth_users u ON u.id=v.recorded_by WHERE v.id=?');
    $query->execute([$visitId]);
    $visit=$query->fetch();
    if (!$visit) { http_response_code(404); exit('Visit not found.'); }
    $query=$pdo->prepare('SELECT c.*,u.display_name AS recorder,rev.display_name AS reverser,r.effective_date
        FROM engineering_visit_costs c JOIN auth_users u ON u.id=c.created_by
        LEFT JOIN auth_users rev ON rev.id=c.reversed_by JOIN engineering_labour_rates r ON r.id=c.rate_id
        WHERE c.visit_id=? ORDER BY c.id DESC');
    $query->execute([$visitId]);
    $history=$query->fetchAll();
    $active=array_filter($history,static fn($cost)=>$cost['active_slot']!==null);
    $query=$pdo->prepare('SELECT id,hourly_aed,effective_date FROM engineering_labour_rates WHERE engineer_id=? AND effective_date<=?
        ORDER BY effective_date DESC,id DESC LIMIT 1');
    $query->execute([$visit['recorded_by'],substr($visit['started_at'],0,10)]);
    $rate=$query->fetch();
} elseif ($tab==='rates') {
    $engineerId=(int)($_GET['engineer']??0);
    $engineers=$pdo->query("SELECT u.id,u.display_name,u.active FROM auth_users u WHERE
        EXISTS(SELECT 1 FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=u.id AND r.role_key='engineer' AND r.active=1)
        OR EXISTS(SELECT 1 FROM service_visits v WHERE v.recorded_by=u.id) ORDER BY u.display_name")->fetchAll();
    $query=$pdo->prepare("SELECT r.*,u.display_name,actor.display_name AS recorder FROM engineering_labour_rates r
        JOIN auth_users u ON u.id=r.engineer_id JOIN auth_users actor ON actor.id=r.created_by
        WHERE (?=0 OR r.engineer_id=?) ORDER BY r.effective_date DESC,r.id DESC LIMIT 31 OFFSET $offset");
    $query->execute([$engineerId,$engineerId]);
    $rates=$query->fetchAll();
} else {
    $filter=(string)($_GET['state']??'');
    $state=match($filter) {
        'recorded'=>'c.id IS NOT NULL',
        'pending'=>'c.id IS NULL AND r.id IS NOT NULL',
        'missing'=>'c.id IS NULL AND r.id IS NULL',
        default=>'1=1',
    };
    $visits=$pdo->query("SELECT v.id,v.ticket_id,v.started_at,u.display_name,t.title,c.cost_aed,
        TIMESTAMPDIFF(MINUTE,v.started_at,v.ended_at) AS minutes,r.id AS applicable_rate
        FROM service_visits v JOIN auth_users u ON u.id=v.recorded_by JOIN service_tickets t ON t.id=v.ticket_id
        LEFT JOIN engineering_visit_costs c ON c.visit_id=v.id AND c.active_slot=1
        LEFT JOIN engineering_labour_rates r ON r.id=(SELECT r2.id FROM engineering_labour_rates r2
            WHERE r2.engineer_id=v.recorded_by AND r2.effective_date<=DATE(v.started_at)
            ORDER BY r2.effective_date DESC,r2.id DESC LIMIT 1)
        WHERE $state ORDER BY v.started_at DESC,v.id DESC LIMIT 31 OFFSET $offset")->fetchAll();
}
$csrfField=static function(): void { echo '<input type="hidden" name="csrf" value="'.h(token()).'">'; };
head('Engineering labour costing');
?>
<div class="page-title"><h1>Engineering labour costing</h1><div class="actions">
    <a class="button" href="labour-costing.php">Visit costs</a><a class="button" href="?tab=rates">Hourly rates</a>
</div></div>
<?php if ($error): ?><p class="alert" role="alert"><?=h($error)?></p><?php endif ?>
<?php if ($visit): ?>
<section class="card">
    <h2>Visit #<?=$visit['id']?> · <?=h($visit['title'])?></h2>
    <p><?=h($visit['customer'].' · '.$visit['display_name'].' · '.$visit['started_at'].' to '.$visit['ended_at'])?> (Dubai time)</p>
    <p><?=h($visit['minutes'])?> minutes<?php if (auth_can('operations.tickets.view',$visit)): ?> · <a href="service-visits.php?ticket_id=<?=$visit['ticket_id']?>#visit-<?=$visit['id']?>">Service visit record</a><?php endif ?></p>
    <?php if (!$active): ?>
        <?php if ($rate): ?>
            <p>Applicable rate AED <?=h($rate['hourly_aed'])?> per hour, effective <?=h($rate['effective_date'])?>.</p>
            <?php if ($manage): ?><form method="post"><?php $csrfField(); ?><input type="hidden" name="rate_id" value="<?=$rate['id']?>"><button name="action" value="record">Record visit cost</button></form><?php endif ?>
        <?php else: ?><p>Missing hourly rate for the visit start date.</p><?php endif ?>
    <?php endif ?>
</section>
<section class="card"><h2>Cost history</h2>
    <?php if (!$history): ?><p>No cost has been recorded for this visit.</p><?php endif ?>
    <?php foreach ($history as $cost): ?>
        <p><strong>AED <?=h($cost['cost_aed'])?></strong> · <?=h($cost['minutes'].' minutes at AED '.$cost['hourly_aed'].' per hour')?> · Rate #<?=$cost['rate_id']?></p>
        <p>Recorded by <?=h($cost['recorder'].' · '.$cost['created_at'])?></p>
        <?php if ($cost['reversed_at']): ?><p>Reversed by <?=h($cost['reverser'].' · '.$cost['reversed_at'].' · '.$cost['reversal_reason'])?></p>
        <?php elseif ($manage): ?><form method="post"><?php $csrfField(); ?>
            <input type="hidden" name="cost_id" value="<?=$cost['id']?>">
            <label>Reversal reason<input name="reason" maxlength="500" required></label>
            <button name="action" value="reverse">Reverse recorded cost</button>
        </form><?php endif ?>
    <?php endforeach ?>
</section>
<?php elseif ($tab==='rates'): ?>
<?php if ($manage): ?><section class="card"><h2>Record hourly rate</h2>
    <p>The rate in effect on the visit start date applies to the full visit. A later entry for the same effective date supersedes the earlier rate for future costing.</p>
    <?php if (!$engineers): ?><p>Assign the Engineer role to a user or record a site visit to enable rate entry.</p>
    <?php else: ?><form method="post"><?php $csrfField(); ?><div class="grid">
        <label>Engineer<select name="engineer_id" required><option value="">Select an Engineer</option>
            <?php foreach ($engineers as $engineer): ?><option value="<?=$engineer['id']?>" <?=$engineerId===(int)$engineer['id']?'selected':''?>><?=h($engineer['display_name'].($engineer['active']?'':' (inactive)'))?></option><?php endforeach ?>
        </select></label>
        <label>Effective date<input type="date" name="effective_date" required></label>
        <label>Hourly rate (AED)<input name="hourly_aed" inputmode="decimal" required></label>
    </div><label>Reason or rate approval reference<input name="reason" maxlength="500" required></label>
    <button class="button primary" name="action" value="rate">Save new rate</button></form><?php endif ?>
</section><?php endif ?>
<section class="card"><h2>Rate history</h2>
    <form method="get" class="search"><input type="hidden" name="tab" value="rates">
        <select name="engineer" aria-label="Filter by Engineer"><option value="">All Engineers</option>
        <?php foreach ($engineers as $engineer): ?><option value="<?=$engineer['id']?>" <?=$engineerId===(int)$engineer['id']?'selected':''?>><?=h($engineer['display_name'])?></option><?php endforeach ?>
        </select><button>Filter</button></form>
    <div class="table-responsive"><table><thead><tr><th>Engineer</th><th>Effective</th><th>AED per hour</th><th>Reason</th><th>Recorded</th></tr></thead><tbody>
        <?php foreach (array_slice($rates,0,30) as $row): ?><tr><td><?=h($row['display_name'])?></td><td><?=h($row['effective_date'])?></td>
            <td><?=h($row['hourly_aed'])?></td><td><?=h($row['reason'])?></td><td><?=h($row['recorder'].' · '.$row['created_at'])?></td></tr><?php endforeach ?>
        <?php if (!$rates): ?><tr><td colspan="5">No rates recorded.</td></tr><?php endif ?>
    </tbody></table></div><?=render_pagination($page,$page+(count($rates)>30?1:0),['tab'=>'rates','engineer'=>$engineerId])?>
</section>
<?php else: ?>
<section class="card">
    <p>Internal costing for completed site visits.</p>
    <form method="get" class="search"><select name="state" aria-label="Cost status">
        <?php foreach ([''=>'All visits','recorded'=>'Cost recorded','pending'=>'Awaiting costing','missing'=>'Missing rate'] as $key=>$label): ?>
            <option value="<?=h($key)?>" <?=$key===$filter?'selected':''?>><?=h($label)?></option><?php endforeach ?>
    </select><button>Filter</button></form>
    <div class="table-responsive"><table><thead><tr><th>Visit / Ticket</th><th>Engineer</th><th>Started (Dubai)</th><th>Minutes</th><th>Labour cost</th></tr></thead><tbody>
        <?php foreach (array_slice($visits,0,30) as $row): ?><tr>
            <td><a href="?visit=<?=$row['id']?>"><?=h('#'.$row['id'].' · '.$row['title'])?></a></td>
            <td><?=h($row['display_name'])?></td><td><?=h($row['started_at'])?></td><td><?=h($row['minutes'])?></td>
            <td><?=h($row['cost_aed']!==null?'AED '.$row['cost_aed']:($row['applicable_rate']?'Awaiting costing':'Missing rate'))?></td>
        </tr><?php endforeach ?>
        <?php if (!$visits): ?><tr><td colspan="5">No visits match this filter.</td></tr><?php endif ?>
    </tbody></table></div><?=render_pagination($page,$page+(count($visits)>30?1:0),['state'=>$filter])?>
</section>
<?php endif; foot(); ?>
