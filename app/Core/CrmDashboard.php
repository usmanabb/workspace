<?php
// The module controller authenticates the user and verifies access before rendering.
require_once __DIR__ . '/../../phase3.php';

$pdo = connection();
$today = new DateTimeImmutable('today');
$date = $today->format('Y-m-d');
$ready = phase3_ready($pdo);
$canOrganisations = $ready && auth_can('crm.organizations.view');
$canCustomers = auth_can('crm.customers.view');
$canActivities = auth_can('crm.activities.view');
$canTasks = $ready && auth_can('crm.tasks.view');
$canAddOrg = $ready && auth_can('crm.organizations.create');
$canLogActivity = auth_can('crm.activities.create');

$read = static function (string $sql, array $parameters = []) use ($pdo): PDOStatement {
    $query = $pdo->prepare($sql);
    $query->execute($parameters);
    return $query;
};

$metrics = [];
if ($canOrganisations) {
    [$filter,$args] = auth_scope('crm.organizations.view', 'o.created_by', 'o.account_manager_id', 'o.team_id');
    $total = (int)$read("SELECT COUNT(*) FROM crm_organizations o WHERE ($filter)",$args)->fetchColumn();
    $organisations = $read("SELECT o.id,o.legal_name,o.lifecycle_stage,o.updated_at
        FROM crm_organizations o WHERE ($filter) ORDER BY o.updated_at DESC,o.id DESC LIMIT 5",$args)->fetchAll();
    $metrics[] = ['Organisations', $total, 'organizations.php', false];
}
if ($canCustomers) {
    [$filter,$args] = auth_scope('crm.customers.view', 'created_by');
    $total = (int)$read("SELECT COUNT(*) FROM customers WHERE ($filter)",$args)->fetchColumn();
    $metrics[] = ['Customers and leads', $total, 'customers.php', false];
}
if ($canActivities) {
    [$filter,$args] = auth_scope('crm.activities.view', 'created_by');
    $activityCount = (int)$read("SELECT COUNT(*) FROM call_reports WHERE ($filter) AND call_date=?", [...$args,$date])->fetchColumn();
    $open = "($filter) AND followup_required=1 AND followup_status='Open'";
    $summary = $read("SELECT COUNT(CASE WHEN followup_date<=? THEN 1 END) AS due_count,
        MIN(call_date) AS first_call,MAX(call_date) AS last_call FROM call_reports WHERE $open", [$date,...$args])->fetch();
    $due = (int)$summary['due_count'];
    $dateRange = ['from'=>$summary['first_call'] ?? $date,'to'=>$summary['last_call'] ?? $date];
    $allFollowups = 'calls.php?' . http_build_query(['followup'=>'open'] + $dateRange);
    $dueFollowups = 'calls.php?' . http_build_query(['followup'=>'due'] + $dateRange);
    $metrics[] = ['Follow-ups due or overdue',$due,$dueFollowups,$due > 0];
    $metrics[] = ['Activities today',$activityCount,'calls.php?' . http_build_query(['from'=>$date,'to'=>$date]),false];
    $followups = $read("SELECT id,created_by,call_date,company,contact,phone,followup_date,followup_notes,reply
        FROM call_reports WHERE $open
        ORDER BY followup_date IS NULL,followup_date,id LIMIT 6",$args)->fetchAll();
}
if ($canTasks) {
    [$filter,$args] = auth_scope('crm.tasks.view', 'k.created_by', 'k.assigned_to', 'k.team_id');
    $open = "($filter) AND k.status IN ('Open','In Progress')";
    $dueTasks = (int)$read("SELECT COUNT(*) FROM crm_tasks k WHERE $open AND k.due_date<=?",[...$args,$date])->fetchColumn();
    $metrics[] = ['Tasks due or overdue',$dueTasks,'tasks.php?status=due',false];
    $tasks = $read("SELECT k.id,k.title,k.due_date,k.priority,k.status,k.created_by,k.assigned_to,k.team_id
        FROM crm_tasks k WHERE $open ORDER BY k.due_date IS NULL,k.due_date,k.id LIMIT 5",$args)->fetchAll();
}

head('CRM dashboard');
?>
<div class="dashboard-redesign crm-dashboard">
    <header class="dashboard-welcome">
        <div>
            <time datetime="<?=h($date)?>"><?=h($today->format('l, j F Y'))?></time>
            <h1>CRM dashboard</h1>
            <?php if ($canActivities): ?>
                <p><?php if ($due): ?>
                    <?=number_format($due)?> <?=$due===1 ? 'follow-up is' : 'follow-ups are'?> due or overdue.
                <?php else: ?>
                    No follow-ups due right now.
                <?php endif ?></p>
            <?php endif ?>
        </div>
        <?php if ($canAddOrg || $canLogActivity): ?>
            <div class="dashboard-welcome-actions">
                <?php if ($canLogActivity): ?><a class="button dashboard-hero-outline" href="call-edit.php">+ Log activity</a><?php endif ?>
                <?php if ($canAddOrg): ?><a class="button dashboard-hero-primary" href="organization-edit.php">+ New organisation</a><?php endif ?>
            </div>
        <?php endif ?>
    </header>
    <?php if ($metrics): ?>
        <section class="dashboard-kpis" aria-label="CRM metrics">
            <?php foreach ($metrics as [$label,$value,$url,$alert]): ?>
                <a class="dashboard-panel dashboard-kpi" href="<?=h($url)?>">
                    <span><?=h($label)?></span>
                    <strong<?=$alert ? ' class="dashboard-overdue-number"' : ''?>><?=number_format($value)?></strong>
                </a>
            <?php endforeach ?>
        </section>
    <?php endif ?>
    <div class="dashboard-panels<?=($canActivities && ($canTasks || $canOrganisations)) ? ' dashboard-panels-split' : ''?>">
        <?php if ($canActivities): ?>
        <section class="dashboard-panel" id="crm-follow-ups">
            <div class="dashboard-panel-heading">
                <div><h2>Priority follow-ups</h2><p>Oldest first</p></div>
                <a href="<?=h($allFollowups)?>" aria-label="View all open follow-ups">View all</a>
            </div>
            <?php if (!$followups): ?><p class="dashboard-empty">No open follow-ups right now.</p><?php endif ?>
            <ul class="dashboard-rows dashboard-record-rows" aria-label="Open follow-ups">
                <?php foreach ($followups as $row):
                    $deadline = $row['followup_date'];
                    $late = $deadline && $deadline < $date;
                    $days = $late ? $today->diff(new DateTimeImmutable($deadline))->days : 0;
                    $dueLabel = $late ? $days.' '.($days===1 ? 'day' : 'days').' overdue'
                        : ($deadline === $date ? 'Due today' : ($deadline ? (new DateTimeImmutable($deadline))->format('j M Y') : 'No date'));
                    $detail = 'calls.php?' . http_build_query(['record'=>$row['id'],'from'=>$row['call_date'],'to'=>$row['call_date']]);
                ?>
                    <li>
                        <a class="dashboard-record-link" href="<?=h($detail)?>">
                            <span class="dashboard-due-chip<?=$late ? ' dashboard-due-late' : ''?>"><?=h($dueLabel)?></span>
                            <span class="dashboard-contact">
                                <strong><?=h($row['company'])?></strong>
                                <span><?=h($row['contact'] ?: 'Contact not named')?></span>
                                <?php if ($row['phone']): ?><small><?=h($row['phone'])?></small><?php endif ?>
                            </span>
                            <?php if ($row['followup_notes'] || $row['reply']): ?>
                                <span class="dashboard-record-note"><?=h($row['followup_notes'] ?: $row['reply'])?></span>
                            <?php endif ?>
                        </a>
                        <?php if (auth_can('crm.activities.update',$row)): ?>
                            <a class="dashboard-row-action" href="call-edit.php?id=<?=(int)$row['id']?>">Update / complete</a>
                        <?php endif ?>
                    </li>
                <?php endforeach ?>
            </ul>
        </section>
        <?php endif ?>
        <?php if ($canTasks || $canOrganisations): ?>
        <div class="dashboard-side-panels">
            <?php if ($canTasks): ?>
            <section class="dashboard-panel">
                <div class="dashboard-panel-heading"><h2>Open tasks</h2><a href="tasks.php?status=open" aria-label="View all open tasks">View all</a></div>
                <?php if (!$tasks): ?><p class="dashboard-empty">No open tasks right now.</p><?php endif ?>
                <ul class="dashboard-rows dashboard-record-rows" aria-label="Open tasks">
                    <?php foreach ($tasks as $row):
                        $url = auth_can('crm.tasks.update',$row) ? 'task-edit.php?id='.(int)$row['id']
                            : 'tasks.php?status=all&record='.(int)$row['id'];
                    ?>
                        <li><a class="dashboard-record-link dashboard-short-row" href="<?=h($url)?>">
                            <span><strong><?=h($row['title'])?></strong><small><?=h($row['priority'].' / '.$row['status'])?></small></span>
                            <span class="dashboard-muted"><?=h($row['due_date'] ?: 'No due date')?></span>
                        </a></li>
                    <?php endforeach ?>
                </ul>
            </section>
            <?php endif ?>
            <?php if ($canOrganisations): ?>
            <section class="dashboard-panel">
                <div class="dashboard-panel-heading"><h2>Recently updated organisations</h2><a href="organizations.php" aria-label="View all organisations">View all</a></div>
                <?php if (!$organisations): ?><p class="dashboard-empty">No organisations to show.</p><?php endif ?>
                <ul class="dashboard-rows dashboard-record-rows" aria-label="Recently updated organisations">
                    <?php foreach ($organisations as $row): ?>
                        <li><a class="dashboard-record-link dashboard-short-row" href="organization-view.php?id=<?=(int)$row['id']?>">
                            <span><strong><?=h($row['legal_name'])?></strong><small><?=h($row['lifecycle_stage'])?></small></span>
                            <time datetime="<?=h(substr($row['updated_at'],0,10))?>"><?=h((new DateTimeImmutable($row['updated_at']))->format('j M'))?></time>
                        </a></li>
                    <?php endforeach ?>
                </ul>
            </section>
            <?php endif ?>
        </div>
        <?php endif ?>
    </div>
</div>
<?php foot(); ?>
