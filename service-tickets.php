<?php
require 'business.php';
require_once __DIR__.'/app/Operations/ServiceTickets.php';
require_once __DIR__.'/app/Operations/AmcContracts.php';

$user=auth_require_permission('operations.tickets.view');
$pdo=business_db();
$id=(int)($_GET['id']??0);
$new=isset($_GET['new']);
$error='';
$ticket=null;
if ($id) {
    $query=$pdo->prepare('SELECT t.*,o.legal_name AS customer,u.display_name AS engineer
        FROM service_tickets t JOIN crm_organizations o ON o.id=t.organization_id
        LEFT JOIN auth_users u ON u.id=t.assigned_to WHERE t.id=?');
    $query->execute([$id]);
    $ticket=$query->fetch();
    if (!$ticket) { http_response_code(404); exit('Ticket not found.'); }
    auth_require_permission('operations.tickets.view',$ticket);
} elseif ($new) {
    auth_require_permission('operations.tickets.create');
}

if ($_SERVER['REQUEST_METHOD']==='POST') {
    csrf();
    try {
        $pdo->beginTransaction();
        if ($ticket) {
            ServiceTickets::transition($pdo,$user,$id,(int)($_POST['version']??0),(string)($_POST['action']??''),$_POST);
        } elseif ($new) {
            $id=ServiceTickets::create($pdo,$user,$_POST);
        } else {
            throw new DomainException('Open a ticket or the intake form to submit changes.');
        }
        $pdo->commit();
        header('Location: service-tickets.php?id='.$id,true,303);
        exit;
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        if (!$exception instanceof DomainException) { error_log($exception->getMessage()); }
        http_response_code(422);
        $error=$exception instanceof DomainException?$exception->getMessage():'Could not save the service ticket.';
    }
}

$now=date('Y-m-d H:i:s');
if ($ticket) {
    $sla=ServiceSla::state($pdo,$id);
    $amcCoverage=AmcContracts::ticketCoverage($pdo,$user,$id);
    $query=$pdo->prepare('SELECT e.*,u.display_name,b.display_name previous_engineer,a.display_name next_engineer
        FROM service_ticket_events e JOIN auth_users u ON u.id=e.actor_id
        LEFT JOIN auth_users b ON b.id=e.assignee_before LEFT JOIN auth_users a ON a.id=e.assignee_after
        WHERE e.ticket_id=? ORDER BY e.id DESC');
    $query->execute([$id]);
    $history=$query->fetchAll();
    $status=$ticket['status'];
    $dispatch=auth_can('operations.tickets.assign',$ticket)&&in_array($status,['New','Assigned','In progress'],true);
    if ($dispatch) {
        $engineers=$pdo->query("SELECT DISTINCT u.id,u.display_name FROM auth_users u JOIN user_roles ur ON ur.user_id=u.id
            JOIN roles r ON r.id=ur.role_id WHERE u.active=1 AND r.active=1 AND r.role_key='engineer' ORDER BY u.display_name")->fetchAll();
    }
    $actions=[];
    if ($dispatch) { $actions['escalate']='Record escalation'; }
    if (auth_can('operations.tickets.work',$ticket)) {
        if ($status==='Assigned') { $actions['start']='Acknowledge and start'; }
        if ($status==='In progress') { $actions['resolve']='Resolve'; }
        if (in_array($status,['Assigned','In progress','Resolved'],true)) { $actions['note']='Add work note'; }
    }
    if (auth_can('operations.tickets.close',$ticket) && in_array($status,['Resolved','Closed'],true)) {
        if ($status==='Resolved') { $actions['close']='Close'; }
        $actions['reopen']='Reopen';
    }
} elseif ($new) {
    [$scope,$args]=auth_scope('crm.organizations.view','o.created_by','o.account_manager_id','o.team_id');
    $query=$pdo->prepare('SELECT o.id,o.legal_name FROM crm_organizations o WHERE '.$scope.' ORDER BY o.legal_name');
    $query->execute($args);
    $organizations=$query->fetchAll();
} else {
    [$scope,$args]=auth_scope('operations.tickets.view','t.created_by','t.assigned_to');
    $state=(string)($_GET['status']??'');
    $search=trim((string)($_GET['q']??''));
    $overdue=isset($_GET['overdue']);
    $page=max(1,min(10000,(int)($_GET['page']??1)));
    $offset=($page-1)*30;
    if (in_array($state,ServiceTickets::STATES,true)) {
        $scope.=' AND t.status=?';
        $args[]=$state;
    }
    if ($search!=='') {
        $scope.=' AND (t.title LIKE ? OR o.legal_name LIKE ? OR CAST(t.id AS CHAR)=?)';
        array_push($args,'%'.$search.'%','%'.$search.'%',ltrim($search,'#'));
    }
    if ($overdue) {
        $scope.=" AND t.status NOT IN ('Resolved','Closed')
            AND ((t.first_response_at IS NULL AND t.response_due_at<?) OR (t.resolution_due_at<? AND s.paused_at IS NULL))";
        array_push($args,$now,$now);
    }
    $query=$pdo->prepare("SELECT t.id,t.title,t.site,t.priority,t.status,t.assigned_to,t.response_due_at,t.resolution_due_at,t.first_response_at,t.resolved_at,
        o.legal_name AS customer,u.display_name AS engineer,s.paused_at FROM service_tickets t JOIN crm_organizations o ON o.id=t.organization_id
        LEFT JOIN service_sla_tickets s ON s.ticket_id=t.id
        LEFT JOIN auth_users u ON u.id=t.assigned_to WHERE $scope ORDER BY t.updated_at DESC,t.id DESC LIMIT 31 OFFSET $offset");
    $query->execute($args);
    $rows=$query->fetchAll();
}

head($ticket?'Service ticket #'.$id:($new?'New service ticket':'Service desk'));
?>
<div class="page-title"><div><h1><?=$ticket?'#'.$id.' · '.h($ticket['title']):($new?'New service ticket':'Service desk')?></h1></div>
<?php if ($new || $ticket): ?><a href="service-tickets.php">Back to tickets</a>
<?php elseif (auth_can('operations.tickets.create')): ?><a class="button primary" href="?new=1">New ticket</a><?php endif ?></div>
<?php if ($error): ?><p class="alert" role="alert"><?=h($error)?></p><?php endif ?>

<?php if ($ticket): ?>
<section class="card">
    <div class="grid">
        <div><h2>Service request</h2><p><?=h($ticket['customer'])?><?php if ($ticket['site']!==''): ?><br><?=h($ticket['site'])?><?php endif ?>
            <?php if ($ticket['contact']!==''): ?><br><?=h($ticket['contact'])?><?php endif ?></p></div>
        <div><h2>Dispatch</h2><p><?=h($status.' · '.$ticket['priority'])?><br><?=h($ticket['engineer']??'Unassigned')?></p></div>
        <div><h2>Targets (Dubai time)</h2>
            <p>Acknowledgement <?=h($ticket['response_due_at']??'—')?> · <?=h(ServiceTickets::targetState($ticket['response_due_at'],$ticket['first_response_at'],$now))?>
            <br>Resolution <?=h($ticket['resolution_due_at']??'—')?> · <?=h(!empty($sla['paused_at'])?'Paused':ServiceTickets::targetState($ticket['resolution_due_at'],$ticket['resolved_at'],$now))?></p></div>
    </div>
    <p><?=nl2br(h($ticket['description']))?></p>
    <a class="button" href="service-visits.php?ticket_id=<?=$id?>">Site visits and reports</a>
    <?php if ($sla || $dispatch): ?><a class="button" href="service-sla.php?ticket=<?=$id?>">Contract SLA</a><?php endif ?>
</section>
<?php if ($amcCoverage): ?>
<section class="card"><h2>Current organisation-wide AMC coverage</h2>
    <?php foreach ($amcCoverage as $coverage): ?><p><strong><?=h($coverage['contract_reference'])?></strong> · Through <?=h($coverage['ends_on'])?><br>
        <?=nl2br(h($coverage['service_scope']))?></p><?php endforeach ?>
</section>
<?php endif ?>
<?php if ($dispatch): ?>
<section class="card"><h2>Assign Engineer</h2>
    <?php if ($engineers): ?><form method="post">
        <input type="hidden" name="csrf" value="<?=h(token())?>"><input type="hidden" name="version" value="<?=$ticket['version']?>">
        <label>Engineer<select name="assigned_to" required><option value="">Select an Engineer</option>
            <?php foreach ($engineers as $engineer): if ((int)$engineer['id']===(int)$ticket['assigned_to']) { continue; } ?>
            <option value="<?=$engineer['id']?>"><?=h($engineer['display_name'])?></option><?php endforeach ?>
        </select></label><button name="action" value="assign">Save assignment</button>
    </form><?php else: ?><p>No active Engineers are available for assignment.</p><?php endif ?>
</section>
<?php endif ?>
<?php if ($actions): ?>
<section class="card"><h2>Ticket actions</h2>
    <form method="post"><input type="hidden" name="csrf" value="<?=h(token())?>"><input type="hidden" name="version" value="<?=$ticket['version']?>">
        <label>Work or review note<textarea name="note" maxlength="2000"></textarea></label>
        <p class="hint">A note is required to resolve, reopen or escalate a ticket.</p>
        <div class="actions"><?php foreach ($actions as $key=>$label): ?><button name="action" value="<?=h($key)?>"><?=h($label)?></button><?php endforeach ?></div>
    </form>
</section>
<?php endif ?>
<section class="card"><h2>Ticket history</h2>
    <?php foreach ($history as $event): ?>
    <p><strong><?=h(ucfirst($event['action_key']))?></strong> · <?=h($event['recorded_at'].' · '.$event['display_name'].' · '.$event['to_status'])?>
        <?php if ($event['previous_engineer']!==$event['next_engineer']): ?><br><?=h(($event['previous_engineer']??'Unassigned').' → '.($event['next_engineer']??'Unassigned'))?><?php endif ?>
        <?php if ($event['note']!==''): ?><br><?=nl2br(h($event['note']))?><?php endif ?></p>
    <?php endforeach ?>
</section>
<?php elseif ($new): ?>
<form method="post"><input type="hidden" name="csrf" value="<?=h(token())?>">
<section class="card"><div class="grid">
    <label>Organisation<select name="organization_id" required><option value="">Select an organisation</option>
        <?php foreach ($organizations as $org): ?><option value="<?=$org['id']?>" <?=((int)($_POST['organization_id']??0)===(int)$org['id'])?'selected':''?>><?=h($org['legal_name'])?></option><?php endforeach ?>
    </select></label>
    <label>Title<input name="title" maxlength="200" value="<?=h($_POST['title']??'')?>" required></label>
    <label>Site<input name="site" maxlength="255" value="<?=h($_POST['site']??'')?>"></label>
    <label>Site contact<input name="contact" maxlength="200" value="<?=h($_POST['contact']??'')?>"></label>
    <label>Priority<select name="priority">
        <?php foreach (ServiceTickets::PRIORITIES as $priority): ?><option <?=($_POST['priority']??'Normal')===$priority?'selected':''?>><?=h($priority)?></option><?php endforeach ?>
    </select></label>
    <label>Acknowledgement target (Dubai time)<input type="datetime-local" name="response_due_at" value="<?=h($_POST['response_due_at']??'')?>"></label>
    <label>Resolution target (Dubai time)<input type="datetime-local" name="resolution_due_at" value="<?=h($_POST['resolution_due_at']??'')?>"></label>
</div><label>Service request<textarea name="description" maxlength="5000" required><?=h($_POST['description']??'')?></textarea></label>
<button class="button primary">Log ticket</button></section></form>
<?php else: ?>
<section class="card">
    <form method="get" class="search">
        <input name="q" aria-label="Search tickets" placeholder="Ticket number, title or organisation" value="<?=h($search)?>">
        <select name="status" aria-label="Status"><option value="">All statuses</option>
            <?php foreach (ServiceTickets::STATES as $option): ?><option <?=$state===$option?'selected':''?>><?=h($option)?></option><?php endforeach ?>
        </select>
        <label><input type="checkbox" name="overdue" value="1" <?=$overdue?'checked':''?>> Overdue only</label><button>Filter</button>
    </form>
    <div class="table-responsive"><table><thead><tr><th>Ticket</th><th>Organisation / Site</th><th>Engineer</th><th>Status</th><th>Acknowledgement</th><th>Resolution</th></tr></thead><tbody>
    <?php foreach (array_slice($rows,0,30) as $row): ?><tr>
        <td><a href="?id=<?=$row['id']?>"><?=h('#'.$row['id'].' · '.$row['title'])?></a><small><?=h($row['priority'])?></small></td>
        <td><?=h($row['customer'])?><small><?=h($row['site'])?></small></td><td><?=h($row['engineer']??'Unassigned')?></td>
        <td><?=h($row['status'])?></td>
        <td><?=h(ServiceTickets::targetState($row['response_due_at'],$row['first_response_at'],$now))?></td>
        <td><?=h($row['paused_at']?'Paused':ServiceTickets::targetState($row['resolution_due_at'],$row['resolved_at'],$now))?></td>
    </tr><?php endforeach ?>
    <?php if (!$rows): ?><tr><td colspan="6">No tickets match your filters.</td></tr><?php endif ?>
    </tbody></table></div>
    <?=render_pagination($page,$page+(count($rows)>30?1:0),array_intersect_key($_GET,array_flip(['q','status','overdue'])))?>
</section>
<?php endif; foot(); ?>
