<?php
require 'lib.php';
auth_require_permission('sales.quotations.view');
$p = connection();
$query = trim((string) ($_GET['q'] ?? ''));
if (strlen($query) > 100) { http_response_code(400); exit('Search term is too long.'); }
[$scope, $scopeParams] = auth_scope('sales.quotations.view', 'created_by');
$where = $scope . ' AND (number LIKE ? OR customer LIKE ? OR reference LIKE ?)';
$args = array_merge($scopeParams, array_fill(0, 3, '%' . $query . '%'));
$count = $p->prepare('SELECT COUNT(*) FROM quotations WHERE ' . $where);
$count->execute($args);
$total = (int) $count->fetchColumn();
$perPage = 30;
$pages = max(1, (int) ceil($total / $perPage));
$page = min(max(1, (int) ($_GET['page'] ?? 1)), $pages);
$s = $p->prepare('SELECT * FROM quotations WHERE ' . $where . ' ORDER BY updated_at DESC LIMIT ' . $perPage . ' OFFSET ' . (($page - 1) * $perPage));
$s->execute($args);
$rows = $s->fetchAll();
$workflows=[];if($rows){$ids=array_map('intval',array_column($rows,'id'));$q=$p->query('SELECT * FROM quotation_workflows WHERE quote_id IN ('.implode(',',$ids).')');foreach($q->fetchAll() as $workflow)$workflows[$workflow['quote_id']]=$workflow;}
head('Quotations');
?>
<div class="page-title"><div><p class="eyebrow">SALES</p><h1>Customer quotations</h1><p><?=$total?> permitted quotation<?=$total===1?'':'s'?>.</p></div><?php if(auth_can('sales.quotations.create')):?><a class="button primary" href="edit.php">New quotation</a><?php endif ?></div>
<section class="card"><form class="search" method="get"><input name="q" value="<?=h($query)?>" maxlength="100" placeholder="Search quotation, reference or customer" aria-label="Search quotations"><button>Search</button></form><div class="table-wrap"><table><thead><tr><th>Quotation / Reference</th><th>Created by</th><th>Customer</th><th>Date</th><th>Revision</th><th>Status</th><th>Total</th><th>Actions</th></tr></thead><tbody><?php foreach($rows as $r):$d=json_decode($r['payload'],true);$workflow=$workflows[$r['id']]??null;?><tr><td><b><?=h($r['number'])?></b><small><?=h($r['reference'])?></small></td><td><?=h(auth_creator($p,$r['created_by']))?></td><td><?=h($r['customer'])?></td><td><?=h($r['quote_date'])?></td><td><a href="revisions.php?id=<?=$r['id']?>">Rev <?=$r['revision_no']?></a></td><td><span class="badge"><?=h($workflow['workflow_state']??$r['status'])?></span><?=$workflow===null?'<small>Legacy</small>':''?></td><td><?=h($d['currency'])?> <?=number_format($r['total'],2)?></td><td class="actions"><a href="view.php?id=<?=$r['id']?>">Preview</a><?php if(auth_can('sales.quotations.update',$r)&&QuotationWorkflow::editable($workflow)):?><a href="edit.php?id=<?=$r['id']?>">Edit</a><?php endif ?><?php if(auth_can('sales.profit.view',$r)):?><a href="profit.php?id=<?=$r['id']?>">Profit</a><?php endif ?><?php if(auth_can('sales.quotations.create')):?><a href="edit.php?duplicate=<?=$r['id']?>">Duplicate</a><?php endif ?></td></tr><?php endforeach ?><?php if(!$rows):?><tr><td colspan="8" class="empty">No permitted quotations matched your search.</td></tr><?php endif ?></tbody></table></div><?=render_pagination($page,$pages,$_GET)?></section>
<?php foot(); ?>
