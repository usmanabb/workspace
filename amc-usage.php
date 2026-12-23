<?php
require 'business.php';
require_once __DIR__.'/app/Operations/AmcContracts.php';
require_once __DIR__.'/app/Operations/AmcVisitUsage.php';

$user=auth_require_permission('operations.amc.manage');
if (auth_permission_scope('operations.amc.manage')!=='all') { auth_denied(); }
$pdo=business_db();
$id=(int)($_GET['id']??0);
$query=$pdo->prepare('SELECT c.*,o.legal_name AS customer FROM amc_contracts c
    JOIN crm_organizations o ON o.id=c.organization_id WHERE c.id=?');
$query->execute([$id]);
$term=$query->fetch();
if (!$term) { http_response_code(404); exit('AMC term not found.'); }
$error='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    csrf();
    try {
        $pdo->beginTransaction();
        switch ($_POST['action']??'') {
            case 'record':
                AmcVisitUsage::record($pdo,$user,$id,(int)($_POST['visit_id']??0),(int)($_POST['asset_id']??0)?:null,$_POST['note']??'');
                break;
            case 'reverse':
                AmcVisitUsage::reverse($pdo,$user,$id,(int)($_POST['usage_id']??0),$_POST['reason']??'');
                break;
            default:
                throw new DomainException('Choose an AMC usage action.');
        }
        $pdo->commit();
        header('Location: amc-usage.php?id='.$id,true,303);
        exit;
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        if (!$exception instanceof DomainException) { error_log($exception->getMessage()); }
        http_response_code(422);
        $error=$exception instanceof DomainException?$exception->getMessage():'Could not save the AMC usage change.';
    }
}
header('Cache-Control: no-store');
$page=max(1,min(10000,(int)($_GET['page']??1)));
$offset=($page-1)*30;
$query=$pdo->prepare('SELECT COUNT(*) FROM amc_visit_usage WHERE contract_id=? AND active_slot=1');
$query->execute([$id]);
$used=(int)$query->fetchColumn();
$remaining=$term['included_visits']===null?null:(int)$term['included_visits']-$used;
$query=$pdo->prepare("SELECT u.*,v.ticket_id,v.started_at,t.title,a.asset_tag,a.name AS asset_name,
    creator.display_name AS recorder,reverser.display_name AS reverser
    FROM amc_visit_usage u JOIN service_visits v ON v.id=u.visit_id JOIN service_tickets t ON t.id=v.ticket_id
    LEFT JOIN customer_assets a ON a.id=u.asset_id JOIN auth_users creator ON creator.id=u.recorded_by
    LEFT JOIN auth_users reverser ON reverser.id=u.reversed_by WHERE u.contract_id=? ORDER BY u.id DESC LIMIT 31 OFFSET $offset");
$query->execute([$id]);
$history=$query->fetchAll();
$canRecord=$term['status']==='Confirmed' && $remaining!==null && $remaining>0;
if ($canRecord) {
    $search=trim((string)($_GET['q']??''));
    $query=$pdo->prepare("SELECT v.id,v.started_at,t.title FROM service_visits v JOIN service_tickets t ON t.id=v.ticket_id
        WHERE t.organization_id=? AND v.started_at>=? AND DATE(v.ended_at)<=? AND v.pdf_blob IS NOT NULL AND v.pdf_sha256<>''
          AND (CAST(v.id AS CHAR)=? OR t.title LIKE ?)
          AND NOT EXISTS(SELECT 1 FROM amc_visit_usage u WHERE u.visit_id=v.id AND u.active_slot=1)
        ORDER BY v.started_at DESC,v.id DESC LIMIT 100");
    $query->execute([$term['organization_id'],$term['starts_on'],$term['ends_on'],ltrim($search,'#'),'%'.$search.'%']);
    $visits=$query->fetchAll();
    if ($term['coverage_type']==='Assets') {
        $query=$pdo->prepare('SELECT a.id,a.asset_tag,a.name,a.retired_at FROM amc_contract_assets l
            JOIN customer_assets a ON a.id=l.asset_id WHERE l.contract_id=? ORDER BY a.asset_tag');
        $query->execute([$id]);
        $assets=$query->fetchAll();
    }
}
$csrfField=static function(): void { echo '<input type="hidden" name="csrf" value="'.h(token()).'">'; };
head('AMC visit allowance');
?>
<div class="page-title"><div><h1>AMC visit allowance</h1><p><?=h($term['contract_reference'].' · '.$term['title'])?></p></div>
    <a href="amc-contracts.php?id=<?=$id?>">Back to term</a></div>
<?php if ($error): ?><p class="alert" role="alert"><?=h($error)?></p><?php endif ?>
<section class="card">
    <p><?=h($term['customer'].' · '.$term['starts_on'].' to '.$term['ends_on'].' · '.AmcContracts::status($term,date('Y-m-d')))?></p>
    <p>Included <?=h($term['included_visits']??'Unspecified')?> · Used <?=h($used)?> · Remaining <?=h($remaining??'—')?></p>
    <?php if ($remaining===null): ?><p>This term has no recorded allowance.</p>
    <?php elseif ($remaining===0): ?><p>The included visits are fully used.</p><?php endif ?>
</section>
<?php if ($canRecord): ?>
<section class="card"><h2>Record covered visit</h2>
    <form method="get" class="search"><input type="hidden" name="id" value="<?=$id?>">
        <label>Find visit<input name="q" value="<?=h($search)?>" placeholder="Visit number or ticket title"></label><button>Search</button>
    </form>
    <?php if (!$visits): ?><p>No eligible unused visits match your search.</p><?php else: ?>
    <form method="post"><?php $csrfField(); ?>
        <div class="grid"><label>Completed visit<select name="visit_id" required><option value="">Select a visit</option>
        <?php foreach ($visits as $visit): ?><option value="<?=$visit['id']?>"><?=h('#'.$visit['id'].' · '.$visit['started_at'].' · '.$visit['title'])?></option><?php endforeach ?>
        </select></label>
        <?php if ($term['coverage_type']==='Assets'): ?><label>Covered asset serviced<select name="asset_id" required><option value="">Select the serviced asset</option>
        <?php foreach ($assets as $asset): ?><option value="<?=$asset['id']?>"><?=h($asset['asset_tag'].' · '.$asset['name'].($asset['retired_at']?' · Retired':'') )?></option><?php endforeach ?>
        </select></label><?php endif ?></div>
        <label>Why this visit is covered<textarea name="note" maxlength="500" required></textarea></label>
        <button class="button primary" name="action" value="record">Use one included visit</button>
    </form><?php endif ?>
</section>
<?php endif ?>
<section class="card"><h2>Usage history</h2>
    <?php if (!$history): ?><p>No visits have been applied to this allowance.</p><?php endif ?>
    <?php foreach (array_slice($history,0,30) as $entry): ?>
        <section class="card"><h3><a href="service-visits.php?ticket_id=<?=$entry['ticket_id']?>#visit-<?=$entry['visit_id']?>">Visit #<?=$entry['visit_id']?></a>
            · <?=h($entry['title'])?></h3>
            <p><?=h($entry['started_at'].($entry['asset_id']?' · '.$entry['asset_tag'].' · '.$entry['asset_name']:''))?></p>
            <p><?=h($entry['evidence_note'])?> · Recorded by <?=h($entry['recorder'].' · '.$entry['recorded_at'])?></p>
            <?php if ($entry['reversed_at']): ?><p>Reversed by <?=h($entry['reverser'].' · '.$entry['reversed_at'].' · '.$entry['reversal_reason'])?></p>
            <?php else: ?><form method="post"><?php $csrfField(); ?><input type="hidden" name="usage_id" value="<?=$entry['id']?>">
                <label>Reversal reason<input name="reason" maxlength="500" required></label><button name="action" value="reverse">Reverse usage</button>
            </form><?php endif ?>
        </section>
    <?php endforeach ?>
    <?=render_pagination($page,$page+(count($history)>30?1:0),['id'=>$id])?>
</section>
<?php foot(); ?>
