<?php
require 'lib.php';
auth_require_permission('admin.teams.manage');
$p = connection();
$error = '';
$message = (string) ($_GET['message'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf();
    try {
        $action = (string) ($_POST['action'] ?? '');
        $p->beginTransaction();
        if ($action === 'create') {
            $name = trim((string) ($_POST['name'] ?? ''));
            if ($name === '' || mb_strlen($name) > 100) throw new Exception('Enter a team name up to 100 characters.');
            $now = date('Y-m-d H:i:s');
            $q = $p->prepare('INSERT INTO teams(name,active,created_at,updated_at) VALUES(?,1,?,?)');
            $q->execute([$name, $now, $now]);
            $teamId = (int) $p->lastInsertId();
            activity($p, 'team', $teamId, 'Created', null, ['name' => $name]);
            $message = 'Team created.';
        } elseif ($action === 'members') {
            $teamId = (int) ($_POST['team_id'] ?? 0);
            $q = $p->prepare('SELECT * FROM teams WHERE id=? FOR UPDATE');
            $q->execute([$teamId]);
            $team = $q->fetch();
            if (!$team) throw new Exception('Team not found.');
            $requested = array_values(array_unique(array_map('intval', $_POST['members'] ?? [])));
            if ($requested) {
                $in = implode(',', array_fill(0, count($requested), '?'));
                $q = $p->prepare('SELECT id FROM auth_users WHERE active=1 AND id IN (' . $in . ')');
                $q->execute($requested);
                if (count($q->fetchAll()) !== count($requested)) throw new Exception('One or more selected users are unavailable.');
            }
            $q = $p->prepare('SELECT user_id FROM team_members WHERE team_id=?');
            $q->execute([$teamId]);
            $before = array_map('intval', $q->fetchAll(PDO::FETCH_COLUMN));
            $p->prepare('DELETE FROM team_members WHERE team_id=?')->execute([$teamId]);
            $insert = $p->prepare('INSERT INTO team_members(team_id,user_id,added_at) VALUES(?,?,?)');
            foreach ($requested as $userId) {
                $insert->execute([$teamId, $userId, date('Y-m-d H:i:s')]);
                if (!in_array($userId, $before, true)) Notifications::create($p, $userId, 'team.added', 'Added to ' . $team['name'], 'Your team-scoped records may have changed.', 'workspace.php');
            }
            $affected = array_unique(array_merge($before, $requested));
            if ($affected) {
                $in = implode(',', array_fill(0, count($affected), '?'));
                $p->prepare('UPDATE auth_users SET session_version=session_version+1 WHERE id IN (' . $in . ')')->execute($affected);
            }
            activity($p, 'team', $teamId, 'Membership updated', $before, $requested);
            $message = 'Team membership updated. Affected users must sign in again.';
        } elseif ($action === 'status') {
            $teamId = (int) ($_POST['team_id'] ?? 0);
            $active = isset($_POST['active']) ? 1 : 0;
            $p->prepare('UPDATE teams SET active=?,updated_at=? WHERE id=?')->execute([$active, date('Y-m-d H:i:s'), $teamId]);
            activity($p, 'team', $teamId, $active ? 'Enabled' : 'Disabled');
            $message = $active ? 'Team enabled.' : 'Team disabled.';
        } else throw new Exception('Invalid team action.');
        $p->commit();
        header('Location: teams.php?message=' . urlencode($message));
        exit;
    } catch (Throwable $e) {
        if ($p->inTransaction()) $p->rollBack();
        $error = $e instanceof PDOException ? 'The team change could not be saved. The name may already exist.' : $e->getMessage();
    }
}

$teams = $p->query('SELECT * FROM teams ORDER BY active DESC,name')->fetchAll();
$users = $p->query('SELECT id,display_name,username FROM auth_users WHERE active=1 ORDER BY display_name')->fetchAll();
$members = [];
foreach ($p->query('SELECT team_id,user_id FROM team_members')->fetchAll() as $row) $members[(int) $row['team_id']][] = (int) $row['user_id'];
head('Teams');
?>
<div class="page-title"><div><p class="eyebrow">ADMINISTRATION</p><h1>Teams</h1><p>Team membership drives Team visibility scope. Membership changes revoke affected sessions.</p></div><a class="button" href="assignments.php">Manage record assignments</a></div>
<?php if($message):?><p class="success"><?=h($message)?></p><?php endif ?><?php if($error):?><p class="alert"><?=h($error)?></p><?php endif ?>
<section class="card narrow"><h2>Create team</h2><form method="post"><input type="hidden" name="csrf" value="<?=h(token())?>"><input type="hidden" name="action" value="create"><label>Team name<input name="name" maxlength="100" required placeholder="Example: Sales UAE"></label><button class="primary">Create team</button></form></section>
<?php foreach($teams as $team):?><section class="card"><div class="section-title"><div><h2><?=h($team['name'])?></h2><span class="badge"><?=$team['active']?'Active':'Disabled'?></span></div><form method="post"><input type="hidden" name="csrf" value="<?=h(token())?>"><input type="hidden" name="action" value="status"><input type="hidden" name="team_id" value="<?=$team['id']?>"><label class="check"><input type="checkbox" name="active" <?=$team['active']?'checked':''?>> Active</label><button>Save status</button></form></div><form method="post"><input type="hidden" name="csrf" value="<?=h(token())?>"><input type="hidden" name="action" value="members"><input type="hidden" name="team_id" value="<?=$team['id']?>"><div class="dt-member-grid"><?php foreach($users as $user):?><label class="check"><input type="checkbox" name="members[]" value="<?=$user['id']?>" <?=in_array((int)$user['id'],$members[(int)$team['id']]??[],true)?'checked':''?>> <span><?=h($user['display_name'])?><small><?=h($user['username'])?></small></span></label><?php endforeach ?></div><button class="primary">Save members</button></form></section><?php endforeach ?>
<?php if(!$teams):?><section class="card empty">No teams exist yet. Create the first team above.</section><?php endif ?>
<?php foot(); ?>
