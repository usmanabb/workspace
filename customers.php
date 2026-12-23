<?php
require 'business.php';
auth_require_permission('crm.customers.view');
$p = business_db();
$q = trim((string) ($_GET['q'] ?? ''));
if (strlen($q) > 100) { http_response_code(400); exit('Search term is too long.'); }
$stage = (string) ($_GET['stage'] ?? '');
if ($stage) bchoice($stage, lead_stages());
[$scope, $args] = auth_scope('crm.customers.view', 'created_by');
$where = $scope . ' AND (company LIKE ? OR contact LIKE ? OR phone LIKE ? OR industry LIKE ?)';
$args = array_merge($args, array_fill(0, 4, '%' . $q . '%'));
if ($stage) { $where .= ' AND stage=?'; $args[] = $stage; }
$count = $p->prepare('SELECT COUNT(*) FROM customers WHERE ' . $where);
$count->execute($args);
$total = (int) $count->fetchColumn();
$perPage = 30;
$pages = max(1, (int) ceil($total / $perPage));
$page = min(max(1, (int) ($_GET['page'] ?? 1)), $pages);
$s = $p->prepare('SELECT * FROM customers WHERE ' . $where . ' ORDER BY updated_at DESC LIMIT ' . $perPage . ' OFFSET ' . (($page - 1) * $perPage));
$s->execute($args);
$rows = $s->fetchAll();
head('Customers & leads');
?>
<div class="page-title"><div><p class="eyebrow">CRM</p><h1>Customers & leads</h1><p><?=$total?> permitted record<?=$total===1?'':'s'?>.</p></div><?php if(auth_can('crm.customers.create')):?><a class="button primary" href="customer-edit.php">+ Add customer / lead</a><?php endif ?></div><section class="card"><form class="search"><input name="q" value="<?=h($q)?>" maxlength="100" placeholder="Search company, contact, phone or industry" aria-label="Search customers"><select name="stage"><option value="">All stages</option><?php foreach(lead_stages() as $v):?><option <?=$stage===$v?'selected':''?>><?=h($v)?></option><?php endforeach ?></select><button>Search</button></form><div class="table-wrap"><table><thead><tr><th>Company / Industry</th><th>Contact</th><th>Emirate</th><th>Stage</th><th>Created by</th><th>Actions</th></tr></thead><tbody><?php foreach($rows as $r):?><tr><td><b><?=h($r['company'])?></b><small><?=h($r['industry'])?></small></td><td><?=h($r['contact'])?><small><?=h($r['phone'])?><br><?=h($r['email'])?></small></td><td><?=h($r['emirate'])?></td><td><span class="badge"><?=h($r['stage'])?></span></td><td><?=h(auth_creator($p,$r['created_by']))?></td><td class="actions"><a href="customer-view.php?id=<?=$r['id']?>">Profile</a><?php if(auth_can('crm.customers.update',$r)):?><a href="customer-edit.php?id=<?=$r['id']?>">Edit</a><?php endif ?><?php if(auth_can('sales.quotations.create')):?><a href="edit.php?customer=<?=$r['id']?>">New quote</a><?php endif ?><?php if(auth_can('crm.activities.create')):?><a href="call-edit.php?customer=<?=$r['id']?>">Log activity</a><?php endif ?></td></tr><?php endforeach ?><?php if(!$rows):?><tr><td colspan="6" class="empty">No permitted customers matched your filters.</td></tr><?php endif ?></tbody></table></div><?=render_pagination($page,$pages,$_GET)?></section>
<?php foot(); ?>
