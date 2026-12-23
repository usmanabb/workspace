<?php
require 'lib.php';
$p = connection();
$r = loadquote($p, (int) ($_GET['id'] ?? 0));
auth_require_permission('sales.profit.view', $r);
$d = json_decode($r['payload'], true);
$profit = quote_profit($d);
head('Internal profit estimate');
?>
<div class="page-title"><div><p class="eyebrow">INTERNAL USE · NOT ON CLIENT QUOTATIONS</p><h1>Profit estimate · <?=h($r['number'])?></h1></div><?php if(auth_can('sales.quotations.update',$r)&&auth_can('sales.costs.view',$r)&&QuotationWorkflow::editable(QuotationWorkflow::get($p,(int)$r['id']))):?><a class="button" href="edit.php?id=<?=$r['id']?>">Edit prices / costs</a><?php endif ?></div>
<section class="card"><div class="stats"><div><small>Revenue after discount, excluding VAT</small><strong><?=h($d['currency'])?> <?=number_format($profit['revenue'],2)?></strong></div><div><small>Estimated profit</small><strong><?=$profit['complete']?h($d['currency']).' '.number_format($profit['profit'],2):'Item costs incomplete'?></strong></div><div><small>Profit margin</small><strong><?=$profit['margin']===null?'Unavailable':number_format($profit['margin'],2).'%'?></strong></div></div></section>
<section class="card"><table><thead><tr><th>Part / Description</th><th>Qty</th><th>Selling price / unit</th><th>Cost / unit</th><th>Total cost</th></tr></thead><tbody><?php foreach($d['items'] as $item):$known=isset($item['cost'])&&$item['cost']!=='';?><tr><td><?=h($item['part'])?><small><?=h($item['description'])?></small></td><td><?=h($item['qty'])?></td><td><?=number_format($item['price'],2)?></td><td><?=$known?number_format($item['cost'],2):'Not entered'?></td><td><?=$known?number_format(round($item['qty']*$item['cost'],2),2):'Not entered'?></td></tr><?php endforeach ?></tbody></table><p>Known item costs: <?=number_format($profit['cost'],2)?></p><p>Other internal costs: <?=number_format($profit['extra'],2)?></p><p class="hint">Margin = profit ÷ selling revenue after discount × 100. Recoverable VAT is excluded. Unknown costs prevent a complete estimate.</p></section>
<?php foot(); ?>
