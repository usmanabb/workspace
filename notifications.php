<?php
require 'lib.php';
auth_require_permission('notifications.view');
$p = connection();
$u = auth_user();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf();
    $p->prepare('UPDATE notifications SET read_at=? WHERE user_id=? AND read_at IS NULL')->execute([date('Y-m-d H:i:s'), $u['id']]);
    header('Location: notifications.php');
    exit;
}
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 30;
$q = $p->prepare('SELECT COUNT(*) FROM notifications WHERE user_id=?');
$q->execute([$u['id']]);
$total = (int) $q->fetchColumn();
$pages = max(1, (int) ceil($total / $perPage));
$page = min($page, $pages);
$q = $p->prepare('SELECT * FROM notifications WHERE user_id=? ORDER BY created_at DESC,id DESC LIMIT ' . $perPage . ' OFFSET ' . (($page - 1) * $perPage));
$q->execute([$u['id']]);
$rows = $q->fetchAll();
head('Notifications');
?>
<div class="page-title"><div><p class="eyebrow">MY WORKSPACE</p><h1>Notifications</h1><p>Assignment, team and account-security updates addressed to you.</p></div><?php if(Notifications::unreadCount($p,(int)$u['id'])):?><form method="post"><input type="hidden" name="csrf" value="<?=h(token())?>"><button>Mark all read</button></form><?php endif ?></div>
<section class="card"><div class="dt-notification-list"><?php foreach($rows as $row):?><article class="dt-notification <?=$row['read_at']?'':'is-unread'?>"><div><b><?=h($row['title'])?></b><small><?=h($row['created_at'])?> · <?=h($row['notification_type'])?></small><?php if($row['message']):?><p><?=h($row['message'])?></p><?php endif ?></div><?php if($row['link']):?><a class="button" href="<?=h($row['link'])?>">Open</a><?php endif ?></article><?php endforeach ?><?php if(!$rows):?><p class="empty">You have no notifications.</p><?php endif ?></div><?=render_pagination($page,$pages,$_GET)?></section>
<?php foot(); ?>
