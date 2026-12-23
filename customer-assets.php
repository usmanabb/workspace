<?php
require 'business.php';
require_once __DIR__.'/app/Operations/EngineeringProjects.php';
require_once __DIR__.'/app/Operations/AmcContracts.php';

$user=auth_require_permission('operations.projects.view');
$pdo=business_db();
$manage=auth_permission_scope('operations.projects.manage')==='all';
$id=(int)($_GET['id']??0);
$new=isset($_GET['new']);
[$scope,$scopeArgs]=EngineeringProjects::assetScope($pdo,$user);
$asset=null;
if ($id) {
    $query=$pdo->prepare("SELECT a.*,o.legal_name AS customer FROM customer_assets a JOIN crm_organizations o ON o.id=a.organization_id
        WHERE a.id=? AND $scope");
    $query->execute([$id,...$scopeArgs]);
    $asset=$query->fetch();
    if (!$asset) { http_response_code(404); exit('Asset not found.'); }
} elseif ($new && !$manage) {
    auth_denied();
}
$error='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    csrf();
    if (!$manage) { auth_denied(); }
    try {
        $action=(string)($_POST['action']??'');
        if ($asset && $action==='retire') {
            EngineeringProjects::retireAsset($pdo,$user,$id);
        } elseif ($new && !$id && $action==='create') {
            $id=EngineeringProjects::createAsset($pdo,$user,$_POST);
        } else {
            throw new DomainException('Open an asset or the registration form.');
        }
        header('Location: customer-assets.php?id='.$id,true,303);
        exit;
    } catch (Throwable $exception) {
        http_response_code(422);
        if ($exception instanceof DomainException) { $error=$exception->getMessage(); }
        elseif ($exception instanceof PDOException && $exception->getCode()==='23000') {
            $error='Check the organisation and make sure the asset tag is unique for that organisation.';
        } else {
            error_log($exception->getMessage());
            $error='Could not save the customer asset.';
        }
    }
}

if ($asset) {
    $amcCoverage=AmcContracts::assetCoverage($pdo,$user,$id);
    [$projectScope,$args]=EngineeringProjects::projectScope($pdo,$user);
    $query=$pdo->prepare("SELECT p.id,p.name,p.status FROM engineering_projects p
        JOIN engineering_project_assets pa ON pa.project_id=p.id WHERE pa.asset_id=? AND $projectScope ORDER BY p.id DESC");
    $query->execute([$id,...$args]);
    $linkedProjects=$query->fetchAll();
} elseif ($new) {
    [$orgScope,$args]=auth_scope('crm.organizations.view','o.created_by','o.account_manager_id','o.team_id');
    $query=$pdo->prepare('SELECT o.id,o.legal_name FROM crm_organizations o WHERE '.$orgScope.' ORDER BY o.legal_name');
    $query->execute($args);
    $organizations=$query->fetchAll();
} else {
    $search=trim((string)($_GET['q']??''));
    $page=max(1,min(10000,(int)($_GET['page']??1)));
    $offset=($page-1)*30;
    $query=$pdo->prepare("SELECT a.id,a.asset_tag,a.name,a.category,a.site,a.retired_at,o.legal_name AS customer
        FROM customer_assets a JOIN crm_organizations o ON o.id=a.organization_id WHERE $scope
        AND (a.asset_tag LIKE ? OR a.name LIKE ? OR a.serial_number LIKE ? OR o.legal_name LIKE ?)
        ORDER BY a.id DESC LIMIT 31 OFFSET $offset");
    $query->execute([...$scopeArgs,...array_fill(0,4,'%'.$search.'%')]);
    $assets=$query->fetchAll();
}
head($asset?$asset['name']:($new?'Register asset':'Customer assets'));
?>
<div class="page-title"><h1><?=h($asset['name']??($new?'Register asset':'Customer assets'))?></h1>
    <?php if ($new||$asset): ?><a href="customer-assets.php">Back to assets</a>
    <?php elseif ($manage): ?><a class="button primary" href="?new=1">Register asset</a><?php endif ?></div>
<?php if ($error): ?><p class="alert" role="alert"><?=h($error)?></p><?php endif ?>
<?php if ($asset): ?>
<section class="card">
    <p><?=h($asset['asset_tag'].' · '.$asset['customer'].' · '.($asset['retired_at']?'Retired':'In service'))?></p>
    <dl class="grid"><?php foreach (['category'=>'Category','site'=>'Site','model'=>'Model','serial_number'=>'Serial number','commissioned_date'=>'Commissioned','retired_at'=>'Retired'] as $key=>$label): ?>
        <div><dt><?=h($label)?></dt><dd><?=h($asset[$key]?:'—')?></dd></div>
    <?php endforeach ?></dl>
    <?php if ($manage&&!$asset['retired_at']): ?><form method="post"><input type="hidden" name="csrf" value="<?=h(token())?>">
        <button name="action" value="retire">Retire asset</button>
    </form><?php endif ?>
</section>
<section class="card"><h2>Linked projects</h2>
    <?php if (!$linkedProjects): ?><p>No linked projects in your view.</p><?php endif ?>
    <ul><?php foreach ($linkedProjects as $project): ?><li><a href="engineering-projects.php?id=<?=$project['id']?>"><?=h($project['name'])?></a> · <?=h($project['status'])?></li><?php endforeach ?></ul>
</section>
<section class="card"><h2>Current AMC coverage</h2>
    <?php if (!$amcCoverage): ?><p>No current coverage for this asset.</p><?php endif ?>
    <?php foreach ($amcCoverage as $coverage): ?><p><strong><?=h($coverage['contract_reference'])?></strong> · Through <?=h($coverage['ends_on'])?><br>
        <?=nl2br(h($coverage['service_scope']))?></p><?php endforeach ?>
</section>
<?php elseif ($new): ?>
<section class="card"><form method="post"><input type="hidden" name="csrf" value="<?=h(token())?>">
    <div class="grid">
        <label>Organisation<select name="organization_id" required><option value="">Select an organisation</option>
        <?php foreach ($organizations as $org): ?><option value="<?=$org['id']?>" <?=((int)($_POST['organization_id']??0)===(int)$org['id'])?'selected':''?>><?=h($org['legal_name'])?></option><?php endforeach ?></select></label>
        <?php foreach (['asset_tag'=>['Asset tag',80,true],'name'=>['Asset name',180,true],'category'=>['Category',100,true],
            'model'=>['Model',160,false],'serial_number'=>['Serial number',160,false],'site'=>['Site',255,false]] as $key=>[$label,$max,$required]): ?>
            <label><?=h($label)?><input name="<?=h($key)?>" maxlength="<?=$max?>" value="<?=h($_POST[$key]??'')?>" <?=$required?'required':''?>></label>
        <?php endforeach ?>
        <label>Commissioned date<input type="date" name="commissioned_date" value="<?=h($_POST['commissioned_date']??'')?>"></label>
    </div>
    <button class="button primary" name="action" value="create">Save asset</button>
</form></section>
<?php else: ?>
<section class="card">
    <form method="get" class="search"><input name="q" aria-label="Search assets" placeholder="Tag, name, serial or organisation" value="<?=h($search)?>"><button>Search</button></form>
    <div class="table-responsive"><table><thead><tr><th>Asset</th><th>Organisation / Site</th><th>Category</th><th>Status</th></tr></thead><tbody>
    <?php foreach (array_slice($assets,0,30) as $row): ?><tr>
        <td><a href="?id=<?=$row['id']?>"><?=h($row['asset_tag'].' · '.$row['name'])?></a></td>
        <td><?=h($row['customer'])?><small><?=h($row['site'])?></small></td><td><?=h($row['category'])?></td>
        <td><?=$row['retired_at']?'Retired':'In service'?></td>
    </tr><?php endforeach ?>
    <?php if (!$assets): ?><tr><td colspan="4">No assets in your view.</td></tr><?php endif ?>
    </tbody></table></div><?=render_pagination($page,$page+(count($assets)>30?1:0),['q'=>$search])?>
</section>
<?php endif; foot(); ?>
