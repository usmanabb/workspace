<?php
require 'business.php';
auth_require_permission('catalog.items.view');
$p=business_db();catalogue_require_ready($p);$search=trim((string)($_GET['q']??''));$active=$_GET['active']??'1';$where=[];$args=[];
if($search!==''){$where[]='(i.item_code LIKE ? OR i.name LIKE ? OR i.description LIKE ?)';$like='%'.$search.'%';array_push($args,$like,$like,$like);}if($active!=='all'){$where[]='i.active=?';$args[]=$active==='0'?0:1;}
if (($record = dt_dashboard_record_filter()) !== null) {
    $where[] = 'i.id=?';
    $args[] = $record;
}
$sql="SELECT i.*,c.name category_name,(SELECT GROUP_CONCAT(CONCAT(pl.currency,' ',FORMAT(pli.unit_price,2),' · ',pl.name) ORDER BY pl.currency SEPARATOR ' | ') FROM sales_price_list_items pli JOIN sales_price_lists pl ON pl.id=pli.price_list_id WHERE pli.catalog_item_id=i.id AND pli.active=1 AND pl.active=1 AND pli.min_quantity=1.000) prices FROM catalog_items i LEFT JOIN catalog_categories c ON c.id=i.category_id".($where?' WHERE '.implode(' AND ',$where):'').' ORDER BY i.active DESC,i.name';$q=$p->prepare($sql);$q->execute($args);$rows=$q->fetchAll();$canCost=auth_can('sales.costs.view');
head('Catalogue');?>
<div class="page-title"><div><p class="eyebrow">CATALOGUE</p><h1>Products and services</h1><p>Controlled records for consistent quotation descriptions and selling prices.</p></div><?php if(auth_can('catalog.items.create')):?><a class="button primary" href="catalog-item-edit.php">+ New item</a><?php endif ?></div>
<form class="search" method="get"><input name="q" value="<?=h($search)?>" placeholder="Search code, name or description"><select name="active"><option value="1" <?=$active==='1'?'selected':''?>>Active</option><option value="0" <?=$active==='0'?'selected':''?>>Inactive</option><option value="all" <?=$active==='all'?'selected':''?>>All</option></select><button>Filter</button></form>
<section class="card"><div class="table-wrap"><table><thead><tr><th>Code / item</th><th>Type</th><th>Category</th><th>Unit</th><th>Selling prices</th><?php if($canCost):?><th>Default cost</th><?php endif ?><th>Status</th><th></th></tr></thead><tbody><?php foreach($rows as $r):?><tr><td><b><?=h($r['item_code'])?> · <?=h($r['name'])?></b><small><?=h($r['description'])?></small></td><td><?=h($r['item_type'])?></td><td><?=h($r['category_name']??'Uncategorised')?></td><td><?=h($r['unit'])?></td><td><?=h($r['prices']??'No current price')?></td><?php if($canCost):?><td><?=$r['default_cost']===null?'Unknown':h(number_format((float)$r['default_cost'],2))?></td><?php endif ?><td><span class="badge"><?=$r['active']?'Active':'Inactive'?></span></td><td><?php if(auth_can('catalog.items.update')):?><a href="catalog-item-edit.php?id=<?=$r['id']?>">Edit</a><?php endif ?></td></tr><?php endforeach ?><?php if(!$rows):?><tr><td colspan="8" class="empty">No catalogue items match this filter.</td></tr><?php endif ?></tbody></table></div></section>
<?php foot();
