<?php
require 'business.php';
auth_require_permission('procurement.vendors.view');
if (auth_permission_scope('procurement.vendors.view') !== 'all') auth_denied('Vendor records require All scope because supplier identity and pricing are sensitive.');
$p = business_db();
$q = trim((string) ($_GET['q'] ?? ''));
if (strlen($q) > 100) { http_response_code(400); exit('Search term is too long.'); }
$where = 'company LIKE ? OR contact LIKE ? OR category LIKE ? OR phone LIKE ?';
$args = array_fill(0, 4, '%' . $q . '%');
$activeOnly = ($_GET['active'] ?? '') === '1';
if ($activeOnly) $where = '(' . $where . ') AND active=1';
if (($record = dt_dashboard_record_filter()) !== null) {
    $where = '(' . $where . ') AND id=?';
    $args[] = $record;
}
$count = $p->prepare('SELECT COUNT(*) FROM vendors WHERE ' . $where);
$count->execute($args);
$total = (int) $count->fetchColumn();
$perPage = 30;
$pages = max(1, (int) ceil($total / $perPage));
$page = min(max(1, (int) ($_GET['page'] ?? 1)), $pages);
$s = $p->prepare('SELECT * FROM vendors WHERE ' . $where . ' ORDER BY active DESC,company LIMIT ' . $perPage . ' OFFSET ' . (($page - 1) * $perPage));
$s->execute($args);
$rows = $s->fetchAll();
head('Vendors');
?>
<div class="page-title"><div><p class="eyebrow">PROCUREMENT</p><h1>Vendors</h1><p><?=$total?> vendor<?=$total===1?'':'s'?>.</p></div><?php if(auth_can('procurement.vendors.create')):?><a class="button primary" href="vendor-edit.php">+ Register vendor</a><?php endif ?></div><section class="card"><form class="search"><input name="q" value="<?=h($q)?>" maxlength="100" placeholder="Search company, contact, category or phone" aria-label="Search vendors"><label class="check"><input type="checkbox" name="active" value="1" <?=$activeOnly?'checked':''?>> Active only</label><button>Search</button></form><div class="table-wrap"><table><thead><tr><th>Company</th><th>Contact</th><th>Category</th><th>Default payment terms</th><th>Actions</th></tr></thead><tbody><?php foreach($rows as $r):?><tr><td><b><?=h($r['company'])?></b><small><?=$r['active']?'Active':'Inactive'?></small></td><td><?=h($r['contact'])?><small><?=h($r['phone'])?><br><?=h($r['email'])?></small></td><td><?=h($r['category'])?></td><td><?=h(term_sentence(json_decode($r['terms'],true)))?></td><td class="actions"><?php if(auth_can('procurement.vendors.update',$r)):?><a href="vendor-edit.php?id=<?=$r['id']?>">Edit</a><?php endif ?><?php if(auth_can('procurement.supplier_quotes.create')):?><a href="vendor-quote-edit.php?vendor=<?=$r['id']?>">Add quote</a><?php endif ?><?php if(auth_can('crm.activities.create')):?><a href="call-edit.php?vendor=<?=$r['id']?>">Log activity</a><?php endif ?></td></tr><?php endforeach ?><?php if(!$rows):?><tr><td class="empty" colspan="5">No vendors matched your search.</td></tr><?php endif ?></tbody></table></div><?=render_pagination($page,$pages,$_GET)?></section>
<?php foot(); ?>
