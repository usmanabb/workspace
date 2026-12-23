<?php
require 'business.php';
auth_require_permission('admin.teams.manage');
$p = connection();
$entities = [
    'customers' => ['label' => 'Customers & leads', 'title' => "CONCAT(company,' — ',contact)", 'link' => 'customer-view.php?id='],
    'call_reports' => ['label' => 'Activities', 'title' => "CONCAT(company,' — ',call_date,' — ',outcome)", 'link' => 'call-edit.php?id='],
    'quotations' => ['label' => 'Customer quotations', 'title' => "CONCAT(number,' — ',customer)", 'link' => 'view.php?id='],
];
$entity = (string) ($_GET['entity'] ?? $_POST['entity'] ?? 'customers');
if (!isset($entities[$entity])) { http_response_code(400); exit('Invalid assignment type.'); }
$message = (string) ($_GET['message'] ?? '');
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf();
    try {
        $id = (int) ($_POST['record_id'] ?? 0);
        $assignedTo = (int) ($_POST['assigned_to'] ?? 0) ?: null;
        $teamId = (int) ($_POST['team_id'] ?? 0) ?: null;
        if ($assignedTo) {
            $q = $p->prepare('SELECT id,display_name FROM auth_users WHERE id=? AND active=1');
            $q->execute([$assignedTo]);
            $assignee = $q->fetch();
            if (!$assignee) throw new Exception('Select an active assignee.');
        }
        if ($teamId) {
            $q = $p->prepare('SELECT id,name FROM teams WHERE id=? AND active=1');
            $q->execute([$teamId]);
            $team = $q->fetch();
            if (!$team) throw new Exception('Select an active team.');
        }
        $p->beginTransaction();
        $q = $p->prepare('SELECT * FROM ' . $entity . ' WHERE id=? FOR UPDATE');
        $q->execute([$id]);
        $before = $q->fetch();
        if (!$before) throw new Exception('Record not found.');
        $p->prepare('UPDATE ' . $entity . ' SET assigned_to=?,team_id=? WHERE id=?')->execute([$assignedTo, $teamId, $id]);
        if ($entity === 'customers') phase3_sync_customer($p, $id);
        $after = ['assigned_to' => $assignedTo, 'team_id' => $teamId];
        activity($p, 'assignment.' . $entity, $id, 'Assignment updated', ['assigned_to'=>$before['assigned_to'],'team_id'=>$before['team_id']], $after);
        if ($assignedTo && (int) $before['assigned_to'] !== $assignedTo) Notifications::create($p, $assignedTo, 'record.assigned', 'A ' . strtolower($entities[$entity]['label']) . ' record was assigned to you', '', $entities[$entity]['link'] . $id);
        $p->commit();
        header('Location: assignments.php?entity=' . urlencode($entity) . '&message=' . urlencode('Assignment updated.'));
        exit;
    } catch (Throwable $e) {
        if ($p->inTransaction()) $p->rollBack();
        $error = $e instanceof PDOException ? 'The assignment could not be saved.' : $e->getMessage();
    }
}

$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 40;
$total = (int) $p->query('SELECT COUNT(*) FROM ' . $entity)->fetchColumn();
$pages = max(1, (int) ceil($total / $perPage));
$page = min($page, $pages);
$offset = ($page - 1) * $perPage;
$rows = $p->query('SELECT id,' . $entities[$entity]['title'] . ' AS record_title,assigned_to,team_id FROM ' . $entity . ' ORDER BY id DESC LIMIT ' . $perPage . ' OFFSET ' . $offset)->fetchAll();
$users = $p->query('SELECT id,display_name FROM auth_users WHERE active=1 ORDER BY display_name')->fetchAll();
$teams = $p->query('SELECT id,name FROM teams WHERE active=1 ORDER BY name')->fetchAll();
head('Record assignments');
?>
<div class="page-title"><div><p class="eyebrow">ADMINISTRATION</p><h1>Record assignments</h1><p>Assign current CRM and quotation records to a person and/or team.</p></div><a class="button" href="teams.php">Manage teams</a></div>
<?php if($message):?><p class="success"><?=h($message)?></p><?php endif ?><?php if($error):?><p class="alert"><?=h($error)?></p><?php endif ?>
<section class="card"><form method="get" class="search"><label>Record type<select name="entity" data-auto-submit><?php foreach($entities as $key=>$meta):?><option value="<?=h($key)?>" <?=$entity===$key?'selected':''?>><?=h($meta['label'])?></option><?php endforeach ?></select></label></form><div class="table-wrap"><table><thead><tr><th>Record</th><th>Assigned person</th><th>Assigned team</th><th></th></tr></thead><tbody><?php foreach($rows as $row):?><tr><td><a href="<?=h($entities[$entity]['link'].$row['id'])?>"><?=h($row['record_title'])?></a><small>#<?=$row['id']?></small></td><td colspan="3"><form method="post" class="dt-assignment-form"><input type="hidden" name="csrf" value="<?=h(token())?>"><input type="hidden" name="entity" value="<?=h($entity)?>"><input type="hidden" name="record_id" value="<?=$row['id']?>"><select name="assigned_to"><option value="0">Not assigned</option><?php foreach($users as $user):?><option value="<?=$user['id']?>" <?=$row['assigned_to']==$user['id']?'selected':''?>><?=h($user['display_name'])?></option><?php endforeach ?></select><select name="team_id"><option value="0">No team</option><?php foreach($teams as $team):?><option value="<?=$team['id']?>" <?=$row['team_id']==$team['id']?'selected':''?>><?=h($team['name'])?></option><?php endforeach ?></select><button>Save</button></form></td></tr><?php endforeach ?><?php if(!$rows):?><tr><td colspan="4" class="empty">No records found.</td></tr><?php endif ?></tbody></table></div><?=render_pagination($page,$pages,$_GET)?></section>
<?php foot(); ?>
