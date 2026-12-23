<?php
require 'business.php';
require_once __DIR__.'/app/Operations/EngineeringProjects.php';

$user=auth_require_permission('operations.projects.view');
$pdo=business_db();
$manage=auth_permission_scope('operations.projects.manage')==='all';
$id=(int)($_GET['id']??0);
$new=isset($_GET['new']);
$project=$id?EngineeringProjects::project($pdo,$user,$id):null;
if ($id && !$project) { http_response_code(404); exit('Project not found.'); }
if ($new && !$manage) { auth_denied(); }
$error='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    csrf();
    try {
        $action=(string)($_POST['action']??'');
        $pdo->beginTransaction();
        if ($id && in_array($action,['start','finish','reassign','reopen_task'],true)) {
            EngineeringProjects::taskAction($pdo,$user,$id,(int)($_POST['task_id']??0),$action,$_POST);
        } elseif ($id) {
            EngineeringProjects::manageProject($pdo,$user,$id,$action,$_POST);
        } elseif ($new && $action==='create') {
            $id=EngineeringProjects::createProject($pdo,$user,$_POST);
        } else {
            throw new DomainException('Open a project or the project form.');
        }
        $pdo->commit();
        header('Location: engineering-projects.php?id='.$id,true,303);
        exit;
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        http_response_code(422);
        $error=$exception instanceof DomainException?$exception->getMessage():'Could not save the project change.';
        if (!$exception instanceof DomainException) { error_log($exception->getMessage()); }
    }
}

$engineers=$manage&&($new||$project)?EngineeringProjects::engineers($pdo):[];
$engineerOptions=static function(array $engineers,mixed $selected=null,bool $optional=false): void {
    echo '<option value="">'.($optional?'Unassigned':'Select an Engineer').'</option>';
    foreach ($engineers as $engineer) {
        echo '<option value="'.(int)$engineer['id'].'" '.((int)$selected===(int)$engineer['id']?'selected':'').'>'.h($engineer['display_name']).'</option>';
    }
};
if ($project) {
    $active=$project['status']==='Active';
    $tasks=EngineeringProjects::tasks($pdo,$user,$id);
    $history=[];
    if ($tasks) {
        $keys=array_column($tasks,'id');
        $marks=implode(',',array_fill(0,count($keys),'?'));
        $query=$pdo->prepare("SELECT e.task_id,e.action_key,e.note,e.recorded_at,u.display_name,a.display_name AS engineer
            FROM engineering_task_events e JOIN auth_users u ON u.id=e.actor_id JOIN auth_users a ON a.id=e.assigned_to
            WHERE e.task_id IN ($marks) ORDER BY e.id DESC");
        $query->execute($keys);
        foreach ($query->fetchAll() as $event) { $history[$event['task_id']][]=$event; }
    }
    $query=$pdo->prepare('SELECT a.id,a.asset_tag,a.name,a.retired_at FROM customer_assets a
        JOIN engineering_project_assets pa ON pa.asset_id=a.id WHERE pa.project_id=? ORDER BY a.asset_tag');
    $query->execute([$id]);
    $assets=$query->fetchAll();
    $eligibleAssets=[];
    if ($manage && $active) {
        $query=$pdo->prepare('SELECT a.id,a.asset_tag,a.name FROM customer_assets a WHERE a.organization_id=? AND a.retired_at IS NULL
            AND NOT EXISTS(SELECT 1 FROM engineering_project_assets pa WHERE pa.asset_id=a.id AND pa.project_id=?) ORDER BY a.asset_tag');
        $query->execute([$project['organization_id'],$id]);
        $eligibleAssets=$query->fetchAll();
    }
} elseif ($new) {
    [$scope,$args]=auth_scope('crm.organizations.view','o.created_by','o.account_manager_id','o.team_id');
    $query=$pdo->prepare('SELECT o.id,o.legal_name FROM crm_organizations o WHERE '.$scope.' ORDER BY o.legal_name');
    $query->execute($args);
    $organizations=$query->fetchAll();
} else {
    [$scope,$args]=EngineeringProjects::projectScope($pdo,$user);
    $page=max(1,min(10000,(int)($_GET['page']??1)));
    $offset=($page-1)*30;
    $query=$pdo->prepare("SELECT p.id,p.name,p.status,p.site,p.due_date,o.legal_name AS customer,u.display_name AS engineer
        FROM engineering_projects p JOIN crm_organizations o ON o.id=p.organization_id LEFT JOIN auth_users u ON u.id=p.assigned_to
        WHERE $scope ORDER BY p.id DESC LIMIT 31 OFFSET $offset");
    $query->execute($args);
    $projects=$query->fetchAll();
}

$csrfField=static function(): void { echo '<input type="hidden" name="csrf" value="'.h(token()).'">'; };
head($project?$project['name']:($new?'New project':'Engineering projects'));
?>
<div class="page-title"><h1><?=h($project['name']??($new?'New project':'Engineering projects'))?></h1>
    <?php if ($project||$new): ?><a href="engineering-projects.php">Back to projects</a>
    <?php elseif ($manage): ?><a class="button primary" href="?new=1">New project</a><?php endif ?></div>
<?php if ($error): ?><p class="alert" role="alert"><?=h($error)?></p><?php endif ?>
<?php if ($project): ?>
<section class="card">
    <p><strong><?=h($project['status'])?></strong> · <?=h($project['customer'])?> · <?=h($project['site']?:'No site recorded')?></p>
    <p>Lead <?=h($project['engineer']??'Unassigned')?> · Due <?=h($project['due_date']??'—')?></p>
    <p><?=nl2br(h($project['summary']))?></p>
    <?php if ($manage): ?><form method="post"><?php $csrfField(); ?>
        <?php if ($active): ?><label>Project lead<select name="assigned_to"><?php $engineerOptions($engineers,$project['assigned_to'],true); ?></select></label>
            <button name="action" value="lead">Save lead</button><button name="action" value="complete">Complete project</button>
        <?php else: ?><button name="action" value="reopen">Reopen project</button><?php endif ?>
    </form><?php endif ?>
</section>
<section class="card"><h2>Project tasks</h2>
    <?php if ($manage && $active): ?>
        <?php if ($engineers): ?><details><summary>Add task</summary><form method="post"><?php $csrfField(); ?>
            <div class="grid"><label>Task title<input name="title" maxlength="180" required></label>
                <label>Assigned Engineer<select name="assigned_to" required><?php $engineerOptions($engineers); ?></select></label>
                <label>Due date<input type="date" name="due_date"></label></div>
            <label>Instructions<textarea name="instructions" maxlength="4000"></textarea></label>
            <button name="action" value="new_task">Add task</button>
        </form></details><?php else: ?><p>Assign the Engineer role to a user to add project tasks.</p><?php endif ?>
    <?php endif ?>
    <?php if (!$tasks): ?><p>No tasks in your view.</p><?php endif ?>
    <?php foreach ($tasks as $task): ?>
        <section class="card"><h3><?=h($task['title'])?></h3><p><?=h($task['status'].' · '.$task['engineer'].' · Due '.($task['due_date']??'—'))?></p>
            <p><?=nl2br(h($task['instructions']))?></p>
            <?php if ($active && auth_can('operations.projects.work',$task)): ?>
                <?php if ($task['status']!=='Done' || $manage): ?>
                <form method="post"><?php $csrfField(); ?>
                    <input type="hidden" name="task_id" value="<?=$task['id']?>"><input type="hidden" name="version" value="<?=$task['version']?>">
                    <label>Progress or completion note<input name="note" maxlength="2000"></label>
                    <?php if ($task['status']==='Open'): ?><button name="action" value="start">Start</button>
                    <?php elseif ($task['status']==='In progress'): ?><button name="action" value="finish">Mark done</button>
                    <?php elseif ($manage): ?><button name="action" value="reopen_task">Reopen task</button><?php endif ?>
                </form><?php endif ?>
            <?php endif ?>
            <?php if ($active&&$manage&&$task['status']!=='Done'&&$engineers): ?>
                <form method="post"><?php $csrfField(); ?>
                    <input type="hidden" name="task_id" value="<?=$task['id']?>"><input type="hidden" name="version" value="<?=$task['version']?>">
                    <label>Reassign Engineer<select name="assigned_to" required><?php $engineerOptions($engineers,$task['assigned_to']); ?></select></label>
                    <button name="action" value="reassign">Reassign</button>
                </form>
            <?php endif ?>
            <?php if (!empty($history[$task['id']])): ?><details><summary>Task history</summary><ul>
                <?php foreach ($history[$task['id']] as $event): ?>
                    <li><?=h($event['recorded_at'].' · '.$event['display_name'].' · '.str_replace('_',' ',$event['action_key']).' · '.$event['engineer'])?>
                        <?php if ($event['note']!==''): ?><br><?=h($event['note'])?><?php endif ?></li>
                <?php endforeach ?>
            </ul></details><?php endif ?>
        </section>
    <?php endforeach ?>
</section>
<section class="card"><h2>Linked customer assets</h2>
    <?php if ($assets): ?><ul><?php foreach ($assets as $asset): ?>
        <li><a href="customer-assets.php?id=<?=$asset['id']?>"><?=h($asset['asset_tag'].' · '.$asset['name'])?></a><?=$asset['retired_at']?' · Retired':''?></li>
    <?php endforeach ?></ul><?php else: ?><p>No linked assets.</p><?php endif ?>
    <?php if ($eligibleAssets): ?><form method="post"><?php $csrfField(); ?>
        <label>Asset<select name="asset_id" required><option value="">Select an asset</option>
        <?php foreach ($eligibleAssets as $asset): ?><option value="<?=$asset['id']?>"><?=h($asset['asset_tag'].' · '.$asset['name'])?></option><?php endforeach ?>
        </select></label><button name="action" value="link_asset">Link asset</button>
    </form><?php endif ?>
</section>
<?php elseif ($new): ?>
<section class="card"><form method="post"><?php $csrfField(); ?>
    <div class="grid">
        <label>Organisation<select name="organization_id" required><option value="">Select an organisation</option>
        <?php foreach ($organizations as $org): ?><option value="<?=$org['id']?>" <?=((int)($_POST['organization_id']??0)===(int)$org['id'])?'selected':''?>><?=h($org['legal_name'])?></option><?php endforeach ?></select></label>
        <label>Project name<input name="name" maxlength="180" value="<?=h($_POST['name']??'')?>" required></label>
        <label>Site<input name="site" maxlength="255" value="<?=h($_POST['site']??'')?>"></label>
        <label>Project lead<select name="assigned_to"><?php $engineerOptions($engineers,$_POST['assigned_to']??null,true); ?></select></label>
        <label>Due date<input type="date" name="due_date" value="<?=h($_POST['due_date']??'')?>"></label>
    </div>
    <label>Operational scope<textarea name="summary" maxlength="4000"><?=h($_POST['summary']??'')?></textarea></label>
    <button class="button primary" name="action" value="create">Create project</button>
</form></section>
<?php else: ?>
<section class="card"><div class="table-responsive"><table>
    <thead><tr><th>Project</th><th>Organisation / Site</th><th>Lead</th><th>Status</th><th>Due</th></tr></thead>
    <tbody><?php foreach (array_slice($projects,0,30) as $row): ?><tr>
        <td><a href="?id=<?=$row['id']?>"><?=h($row['name'])?></a></td><td><?=h($row['customer'])?><small><?=h($row['site'])?></small></td>
        <td><?=h($row['engineer']??'Unassigned')?></td><td><?=h($row['status'])?></td><td><?=h($row['due_date']??'—')?></td>
    </tr><?php endforeach ?>
    <?php if (!$projects): ?><tr><td colspan="5">No projects in your view.</td></tr><?php endif ?></tbody>
</table></div><?=render_pagination($page,$page+(count($projects)>30?1:0))?></section>
<?php endif; foot(); ?>
