<?php
require 'business.php';
auth_require_permission('crm.organizations.view');
$p=business_db();phase3_require_ready($p);
$search=trim((string)($_GET['q']??''));if(strlen($search)>100){http_response_code(400);exit('Search term is too long.');}
$page=max(1,(int)($_GET['page']??1));$perPage=25;
[$scope,$params]=auth_scope('crm.organizations.view','o.created_by','o.account_manager_id','o.team_id');
$where=$scope;$args=$params;
if($search!==''){$where.=' AND (o.legal_name LIKE ? OR o.industry LIKE ? OR o.tax_registration_number LIKE ?)';$like='%'.$search.'%';array_push($args,$like,$like,$like);}
$q=$p->prepare('SELECT COUNT(*) FROM crm_organizations o WHERE '.$where);$q->execute($args);$total=(int)$q->fetchColumn();$pages=max(1,(int)ceil($total/$perPage));$page=min($page,$pages);
$q=$p->prepare('SELECT o.*,u.display_name account_manager,t.name team_name,(SELECT COUNT(*) FROM crm_contacts c WHERE c.organization_id=o.id AND c.active=1) contact_count,(SELECT COUNT(*) FROM sales_opportunities x WHERE x.organization_id=o.id) opportunity_count FROM crm_organizations o LEFT JOIN auth_users u ON u.id=o.account_manager_id LEFT JOIN teams t ON t.id=o.team_id WHERE '.$where.' ORDER BY o.legal_name LIMIT '.$perPage.' OFFSET '.(($page-1)*$perPage));$q->execute($args);$rows=$q->fetchAll();
head('Organisations');
?>
<div class="page-title"><div><p class="eyebrow">PHASE 3 CRM</p><h1>Organisations</h1><p>Normalized company profiles linked to the existing customer register.</p></div><?php if(auth_can('crm.organizations.create')):?><a class="button primary" href="organization-edit.php">New organisation</a><?php endif ?></div>
<section class="card"><form class="search" method="get"><input name="q" maxlength="100" value="<?=h($search)?>" placeholder="Company, industry or TRN"><button>Search</button></form><p class="hint"><?=number_format($total)?> permitted organisation<?=($total===1?'':'s')?>.</p></section>
<section class="card"><div class="table-wrap"><table><thead><tr><th>Organisation</th><th>Lifecycle</th><th>Account manager / team</th><th>Contacts</th><th>Opportunities</th></tr></thead><tbody><?php foreach($rows as $r):?><tr><td><a href="organization-view.php?id=<?=$r['id']?>"><b><?=h($r['legal_name'])?></b></a><small><?=h($r['industry'])?><?=$r['legacy_customer_id']?' · Legacy #'.(int)$r['legacy_customer_id']:' · Native Phase 3'?></small></td><td><span class="badge"><?=h($r['lifecycle_stage'])?></span></td><td><?=h($r['account_manager']?:'Unassigned')?><small><?=h($r['team_name']?:'No team')?></small></td><td><?=number_format($r['contact_count'])?></td><td><?=number_format($r['opportunity_count'])?></td></tr><?php endforeach ?><?php if(!$rows):?><tr><td colspan="5">No permitted organisations match this view.</td></tr><?php endif ?></tbody></table></div><?=render_pagination($page,$pages,['q'=>$search])?></section>
<?php foot(); ?>
