<?php
require 'business.php';
require_once __DIR__.'/app/Operations/AmcContracts.php';

$user=auth_require_permission('operations.amc.manage');
if (auth_permission_scope('operations.amc.manage')!=='all') { auth_denied(); }
$pdo=business_db();
$id=(int)($_GET['id']??0);
$renew=(int)($_GET['renew']??0);
$new=isset($_GET['new']);
$contract=null;
$previous=null;
if ($id || $renew) {
    $query=$pdo->prepare('SELECT c.*,o.legal_name AS customer FROM amc_contracts c
        JOIN crm_organizations o ON o.id=c.organization_id WHERE c.id=?');
    $query->execute([$id?:$renew]);
    $row=$query->fetch();
    if (!$row) { http_response_code(404); exit('AMC term not found.'); }
    if ($id) { $contract=$row; }
    elseif ($row['status']==='Confirmed') { $previous=$row; }
    else { http_response_code(422); exit('Only confirmed terms can be renewed.'); }
}
$error='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    csrf();
    try {
        $pdo->beginTransaction();
        $action=(string)($_POST['action']??'');
        if ($action==='save' && ($contract || $previous || $new)) {
            $id=AmcContracts::save($pdo,$user,$id,$renew,$_POST);
        } elseif ($id) {
            AmcContracts::change($pdo,$user,$id,(int)($_POST['version']??0),$action,$_POST);
        } else {
            throw new DomainException('Open an AMC term or the registration form.');
        }
        $pdo->commit();
        header('Location: amc-contracts.php?id='.$id,true,303);
        exit;
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        http_response_code(422);
        if ($exception instanceof DomainException) { $error=$exception->getMessage(); }
        elseif ($exception instanceof PDOException && $exception->getCode()==='23000') {
            $error='This term or a linked renewal already exists. Check the contract register.';
        } else {
            error_log($exception->getMessage());
            $error='Could not save the AMC change.';
        }
    }
}
header('Cache-Control: no-store');
$today=date('Y-m-d');
$form=$new||$previous||($contract&&$contract['status']==='Draft');
$org=(int)($contract['organization_id']??$previous['organization_id']??$_GET['organization']??0);
$assets=[];
$covered=[];
if ($contract || $previous) {
    $query=$pdo->prepare('SELECT a.id,a.asset_tag,a.name,a.retired_at FROM amc_contract_assets l
        JOIN customer_assets a ON a.id=l.asset_id WHERE l.contract_id=? ORDER BY a.asset_tag');
    $query->execute([$id?:$renew]);
    $covered=$query->fetchAll();
}
if ($form) {
    [$scope,$args]=auth_scope('crm.organizations.view','o.created_by','o.account_manager_id','o.team_id');
    $query=$pdo->prepare('SELECT o.id,o.legal_name FROM crm_organizations o WHERE '.$scope.' ORDER BY o.legal_name');
    $query->execute($args);
    $organizations=$query->fetchAll();
    if (!in_array($org,array_map('intval',array_column($organizations,'id')),true)) { $org=0; }
    if ($org) {
        $query=$pdo->prepare('SELECT id,asset_tag,name FROM customer_assets WHERE organization_id=? AND retired_at IS NULL ORDER BY asset_tag');
        $query->execute([$org]);
        $assets=$query->fetchAll();
    }
    $defaults=$contract??$previous??[];
    if ($previous) {
        $defaults['starts_on']=(new DateTimeImmutable($previous['ends_on']))->modify('+1 day')->format('Y-m-d');
        $defaults['ends_on']=$defaults['renewal_review_on']='';
    }
    $data=array_replace($defaults,$_POST);
    $selected=array_map('intval',is_array($_POST['assets']??null)?$_POST['assets']:array_column($covered,'id'));
}
if ($contract) {
    $query=$pdo->prepare('SELECT id,status FROM amc_contracts WHERE predecessor_id=? AND successor_slot=1');
    $query->execute([$id]);
    $next=$query->fetch();
    $query=$pdo->prepare('SELECT e.action_key,e.note,e.recorded_at,u.display_name FROM amc_contract_events e
        JOIN auth_users u ON u.id=e.actor_id WHERE e.contract_id=? ORDER BY e.id DESC');
    $query->execute([$id]);
    $history=$query->fetchAll();
} elseif (!$form) {
    $due=isset($_GET['due']);
    $clause=$due?"WHERE c.status='Confirmed' AND COALESCE(c.renewal_review_on,c.ends_on)<=? AND (n.id IS NULL OR n.status='Draft')":'';
    $page=max(1,min(10000,(int)($_GET['page']??1)));
    $offset=($page-1)*30;
    $query=$pdo->prepare("SELECT c.*,o.legal_name AS customer,n.status AS renewal_status FROM amc_contracts c
        JOIN crm_organizations o ON o.id=c.organization_id LEFT JOIN amc_contracts n ON n.predecessor_id=c.id AND n.successor_slot=1
        $clause ORDER BY c.ends_on,c.id DESC LIMIT 31 OFFSET $offset");
    $query->execute($due?[date('Y-m-d',strtotime('+60 days'))]:[]);
    $terms=$query->fetchAll();
}
$csrfField=static function(): void { echo '<input type="hidden" name="csrf" value="'.h(token()).'">'; };
head('AMC contracts');
?>
<div class="page-title"><h1><?=h($contract['title']??($previous?'Prepare AMC renewal':($new?'New AMC term':'AMC contracts')))?></h1>
    <div class="actions"><?php if ($form||$contract): ?><a href="amc-contracts.php">Back to contracts</a>
    <?php else: ?><a class="button primary" href="?new=1">New AMC term</a><?php endif ?></div></div>
<?php if ($error): ?><p class="alert" role="alert"><?=h($error)?></p><?php endif ?>
<?php if ($form): ?>
    <?php if (!$contract&&!$previous): ?><section class="card"><form method="get" class="search">
        <input type="hidden" name="new" value="1"><label>Organisation<select name="organization" required><option value="">Select an organisation</option>
        <?php foreach ($organizations as $option): ?><option value="<?=$option['id']?>" <?=$org===(int)$option['id']?'selected':''?>><?=h($option['legal_name'])?></option><?php endforeach ?>
        </select></label><button>Continue</button>
    </form></section><?php endif ?>
    <?php if ($org): ?><section class="card"><form method="post"><?php $csrfField(); ?>
        <input type="hidden" name="organization_id" value="<?=$org?>">
        <input type="hidden" name="version" value="<?=$contract['version']??0?>">
        <div class="grid">
            <label>Contract reference<input name="contract_reference" maxlength="120" value="<?=h($data['contract_reference']??'')?>" required></label>
            <label>Term title<input name="title" maxlength="180" value="<?=h($data['title']??'')?>" required></label>
            <label>Starts<input type="date" name="starts_on" value="<?=h($data['starts_on']??'')?>" required></label>
            <label>Ends<input type="date" name="ends_on" value="<?=h($data['ends_on']??'')?>" required></label>
            <label>Renewal review date<input type="date" name="renewal_review_on" value="<?=h($data['renewal_review_on']??'')?>"></label>
            <label>Included visits<input type="number" name="included_visits" min="0" max="999999" value="<?=h($data['included_visits']??'')?>"></label>
            <label>Coverage<select name="coverage_type">
                <?php foreach (['Organisation'=>'Whole organisation','Assets'=>'Selected assets'] as $key=>$label): ?>
                <option value="<?=h($key)?>" <?=($data['coverage_type']??'Assets')===$key?'selected':''?>><?=h($label)?></option><?php endforeach ?>
            </select></label>
            <label>Assets for selected-asset coverage<select name="assets[]" multiple size="5">
                <?php foreach ($assets as $asset): ?><option value="<?=$asset['id']?>" <?=in_array((int)$asset['id'],$selected,true)?'selected':''?>>
                <?=h($asset['asset_tag'].' · '.$asset['name'])?></option><?php endforeach ?>
            </select></label>
        </div>
        <label>Operational services covered<textarea name="service_scope" maxlength="4000" required><?=h($data['service_scope']??'')?></textarea></label>
        <p class="hint">Use service instructions suitable for Engineers. The included visit count records the contract allowance for review.</p>
        <button class="button primary" name="action" value="save">Save draft</button>
    </form></section><?php endif ?>
<?php endif ?>
<?php if ($contract): ?>
<section class="card">
    <h2><?=h($contract['contract_reference'].' · '.AmcContracts::status($contract,$today))?></h2>
    <p><?=h($contract['customer'].' · '.$contract['starts_on'].' to '.$contract['ends_on'])?></p>
    <p>Coverage <?=h($contract['coverage_type'])?> · Included visits <?=h($contract['included_visits']??'Unspecified')?>
        · Renewal review <?=h($contract['renewal_review_on']??$contract['ends_on'])?></p>
    <p><?=nl2br(h($contract['service_scope']))?></p>
    <?php if ($covered): ?><ul><?php foreach ($covered as $asset): ?>
        <li><a href="customer-assets.php?id=<?=$asset['id']?>"><?=h($asset['asset_tag'].' · '.$asset['name'])?></a><?=$asset['retired_at']?' · Retired':''?></li>
    <?php endforeach ?></ul><?php endif ?>
    <div class="actions">
        <?php if ($contract['status']==='Confirmed'): ?><a class="button" href="service-sla.php?term=<?=$id?>">Contract SLA policy</a><?php endif ?>
        <?php if ($contract['status']!=='Draft'): ?><a class="button" href="amc-usage.php?id=<?=$id?>">Visit allowance and usage</a><?php endif ?>
        <?php if ($contract['status']!=='Draft'): ?><a class="button" href="amc-billing.php?id=<?=$id?>">Subscription and billable visits</a><?php endif ?>
        <?php if ($contract['predecessor_id']): ?><a class="button" href="?id=<?=$contract['predecessor_id']?>">Predecessor term</a><?php endif ?>
        <?php if ($next): ?><a class="button" href="?id=<?=$next['id']?>">Linked renewal</a>
        <?php elseif ($contract['status']==='Confirmed'): ?><a class="button" href="?renew=<?=$id?>">Prepare renewal</a><?php endif ?>
    </div>
    <?php if ($contract['status']==='Draft'): ?><form method="post"><?php $csrfField(); ?>
        <input type="hidden" name="version" value="<?=$contract['version']?>">
        <button name="action" value="confirm">Confirm saved term</button>
    </form><?php endif ?>
    <?php if (!$next && ($contract['status']==='Draft'||($contract['status']==='Confirmed'&&$contract['ends_on']>=$today))): ?>
        <form method="post"><?php $csrfField(); ?><input type="hidden" name="version" value="<?=$contract['version']?>">
            <label>Cancellation reason<input name="reason" maxlength="500" required></label>
            <button name="action" value="cancel">Cancel term</button>
        </form>
    <?php endif ?>
</section>
<section class="card"><h2>Term history</h2><ul>
    <?php foreach ($history as $event): ?><li><?=h($event['recorded_at'].' · '.$event['display_name'].' · '.str_replace('_',' ',$event['action_key']))?>
        <?php if ($event['note']!==''): ?><br><?=h($event['note'])?><?php endif ?></li><?php endforeach ?>
</ul></section>
<?php elseif (!$form): ?>
<section class="card">
    <div class="actions"><a class="button" href="amc-contracts.php">All terms</a><a class="button" href="?due=1">Renewal review due within 60 days or overdue</a></div>
    <div class="table-responsive"><table><thead><tr><th>Term</th><th>Organisation</th><th>Coverage dates</th><th>Status</th><th>Renewal review</th></tr></thead><tbody>
    <?php foreach (array_slice($terms,0,30) as $term): ?><tr>
        <td><a href="?id=<?=$term['id']?>"><?=h($term['contract_reference'].' · '.$term['title'])?></a></td>
        <td><?=h($term['customer'])?></td><td><?=h($term['starts_on'].' to '.$term['ends_on'])?></td><td><?=h(AmcContracts::status($term,$today))?></td>
        <td><?=h(($term['renewal_review_on']??$term['ends_on']).($term['renewal_status']?' · '.$term['renewal_status']:''))?></td>
    </tr><?php endforeach ?>
    <?php if (!$terms): ?><tr><td colspan="5">No AMC terms match this view.</td></tr><?php endif ?>
    </tbody></table></div><?=render_pagination($page,$page+(count($terms)>30?1:0),$due?['due'=>1]:[])?>
</section>
<?php endif; foot(); ?>
