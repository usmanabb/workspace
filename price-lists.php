<?php
require 'business.php';auth_require_permission('catalog.prices.view');$p=business_db();catalogue_require_ready($p);
$record = dt_dashboard_record_filter();
$filter = $record === null ? '' : 'WHERE pl.id=? ';
$query = $p->prepare('SELECT pl.*,(SELECT COUNT(*) FROM sales_price_list_items pli WHERE pli.price_list_id=pl.id AND pli.active=1) item_count '
    . 'FROM sales_price_lists pl ' . $filter . 'ORDER BY pl.active DESC,pl.currency,pl.is_default DESC,pl.name');
$query->execute($record === null ? [] : [$record]);
$rows = $query->fetchAll();
head('Price lists');?>
<div class="page-title"><div><p class="eyebrow">CATALOGUE</p><h1>Sales price lists</h1><p>Currency-specific selling prices with validity dates and controlled activation.</p></div><?php if(auth_can('catalog.prices.manage')):?><a class="button primary" href="price-list-edit.php">+ New price list</a><?php endif ?></div><section class="card"><table><thead><tr><th>Code / name</th><th>Currency</th><th>Validity</th><th>Items</th><th>Default</th><th>Status</th><th></th></tr></thead><tbody><?php foreach($rows as $r):?><tr><td><b><?=h($r['code'])?> · <?=h($r['name'])?></b></td><td><?=h($r['currency'])?></td><td><?=h($r['valid_from']??'Open')?> – <?=h($r['valid_until']??'Open')?></td><td><?=$r['item_count']?></td><td><?=$r['is_default']?'Yes':'No'?></td><td><?=$r['active']?'Active':'Inactive'?></td><td><?php if(auth_can('catalog.prices.manage')):?><a href="price-list-edit.php?id=<?=$r['id']?>">Edit</a><?php endif ?></td></tr><?php endforeach ?><?php if(!$rows):?><tr><td colspan="7" class="empty">No price lists have been created.</td></tr><?php endif ?></tbody></table></section><?php foot();
