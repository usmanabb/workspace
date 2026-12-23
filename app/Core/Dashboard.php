<?php
// The dashboard controller supplies the permission-filtered records for this view.
$now = new DateTimeImmutable($today);
$overdue = array_values(array_filter($followups,
    static fn(array $row): bool => !empty($row['followup_date']) && $row['followup_date'] < $today));
$overdueCount = count($overdue);
$oldest = $overdue[0] ?? null;
$oldestDays = $oldest ? $now->diff(new DateTimeImmutable($oldest['followup_date']))->days : 0;
$firstName = preg_split('/\s+/u',trim(auth_user()['display_name']),2)[0] ?? '';
$canCreateTask = auth_can('crm.tasks.create');
$canLogActivity = auth_can('crm.activities.create');
$metrics = [];
if ($canActivities) $metrics[] = ['Follow-ups overdue',$overdueCount,'#follow-ups',
    $oldest ? 'Oldest: '.$oldestDays.' '.($oldestDays === 1 ? 'day' : 'days') : 'All caught up', $overdueCount > 0];
if ($canOpportunities) $metrics[] = ['Open opportunities',$openOpportunities,'opportunities.php?open=1',$openOpportunities ? 'In the pipeline' : 'No open deals',false];
if ($canTasks) $metrics[] = ['Tasks due',$taskDueCount,'tasks.php?status=due',$taskDueCount ? 'Due today or overdue' : 'You are up to date',false];
if ($canActivities) $metrics[] = ['Activities today',$calls,'calls.php',$calls ? 'Logged today' : 'Nothing logged yet',false];
if ($canVendors && auth_permission_scope('procurement.vendors.view') === 'all') {
    $metrics[] = ['Active vendors',$vendors,'vendors.php?active=1','Supplier partners',false];
}
$followupDates = array_column($followups,'call_date');
$followupDates[] = $today;
$followupUrl = 'calls.php?' . http_build_query(['followup'=>'open','from'=>min($followupDates),'to'=>max($followupDates)]);
usort($followups,static fn(array $a,array $b): int =>
    strcmp($a['followup_date'] ?: '9999-12-31',$b['followup_date'] ?: '9999-12-31') ?: ($a['id'] <=> $b['id']));
head('Dashboard');
?>
<div class="dashboard-redesign">
    <header class="dashboard-welcome">
        <div>
            <time datetime="<?=h($today)?>"><?=h($now->format('l, j F Y'))?></time>
            <h1><?=h($firstName !== '' ? 'Welcome back, '.$firstName : 'Welcome back')?></h1>
            <?php if ($canActivities): ?>
                <p>
                    <?php if ($overdueCount): ?>
                        <?=number_format($overdueCount)?> customer <?=$overdueCount === 1 ? 'follow-up is' : 'follow-ups are'?> overdue.
                        <?php if (!empty($oldest['company'])): ?> Start with <?=h($oldest['company'])?>.<?php endif ?>
                    <?php else: ?>
                        No overdue customer follow-ups.
                    <?php endif ?>
                </p>
            <?php endif ?>
        </div>
        <?php if ($canLogActivity || $canCreateTask): ?>
            <div class="dashboard-welcome-actions">
                <?php if ($canLogActivity): ?><a class="button dashboard-hero-outline" href="call-edit.php">+ Log activity</a><?php endif ?>
                <?php if ($canCreateTask): ?><a class="button dashboard-hero-primary" href="task-edit.php">+ New task</a><?php endif ?>
            </div>
        <?php endif ?>
    </header>
    <?php if ($metrics): ?>
        <section class="dashboard-kpis" aria-label="Dashboard metrics">
            <?php foreach ($metrics as [$label,$value,$url,$note,$alert]): ?>
                <a class="dashboard-panel dashboard-kpi" href="<?=h($url)?>">
                    <span><?=h($label)?></span>
                    <strong<?=$alert ? ' class="dashboard-overdue-number"' : ''?>><?=number_format($value)?></strong>
                    <small><?=h($note)?></small>
                </a>
            <?php endforeach ?>
        </section>
    <?php endif ?>
    <div class="dashboard-panels<?=($canActivities && ($canTasks || $canSupplierQuotes)) ? ' dashboard-panels-split' : ''?>">
        <?php if ($canActivities): ?>
            <section class="dashboard-panel dashboard-followups" id="follow-ups">
                <div class="dashboard-panel-heading"><div><h2>Priority follow-ups</h2><p>Oldest first</p></div>
                    <a href="<?=h($followupUrl)?>">View all</a>
                </div>
                <?php if (!$followups): ?><p class="dashboard-empty">No open follow-ups right now.</p><?php endif ?>
                <ul class="dashboard-rows" aria-label="Open follow-ups">
                    <?php foreach ($followups as $row):
                        $deadline = $row['followup_date'];
                        $late = $deadline && $deadline < $today;
                        $days = $late ? $now->diff(new DateTimeImmutable($deadline))->days : 0;
                        $dueLabel = $late ? $days.' '.($days === 1 ? 'day' : 'days')
                            : ($deadline === $today ? 'Due today' : ($deadline ? (new DateTimeImmutable($deadline))->format('j M Y') : 'No date'));
                    ?>
                        <li class="dashboard-followup-row">
                            <span class="dashboard-due-chip<?=$late ? ' dashboard-due-late' : ''?>"<?=$late ? ' title="'.h($dueLabel.' overdue').'"' : ''?>><?=h($dueLabel)?><?php if ($late): ?><span class="visually-hidden"> overdue</span><?php endif ?></span>
                            <div class="dashboard-contact">
                                <strong><?=h($row['company'])?></strong>
                                <span><?=h($row['contact'] ?: 'Contact not named')?></span>
                                <?php if (($row['phone'] ?? '') !== ''): ?><small><?=h($row['phone'])?></small><?php endif ?>
                            </div>
                            <div class="dashboard-next-action">
                                <?php if ($row['followup_notes']): ?><span><?=nl2br(h($row['followup_notes']))?></span><?php endif ?>
                                <?php if ($row['reply']): ?><span><?=nl2br(h($row['reply']))?></span><?php endif ?>
                            </div>
                            <?php if (auth_can('crm.activities.update',$row)): ?>
                                <a class="dashboard-row-action" href="call-edit.php?id=<?=(int)$row['id']?>">Update / complete</a>
                            <?php else: ?>
                                <span class="dashboard-muted dashboard-row-action">View only</span>
                            <?php endif ?>
                        </li>
                    <?php endforeach ?>
                </ul>
            </section>
        <?php endif ?>
        <?php if ($canSupplierQuotes || $canTasks): ?>
        <div class="dashboard-side-panels">
            <?php if ($canSupplierQuotes): ?>
            <section class="dashboard-panel" id="supplier-calendar">
                <div class="dashboard-panel-heading"><div><h2>Supplier payments</h2><p>Each currency tracked separately</p></div>
                    <a href="#payment-schedule">Calendar</a>
                </div>
                <dl class="dashboard-payment-summary">
                    <div><dt><a href="#payment-schedule">Stages due or overdue</a></dt><dd><?=number_format($dueCount)?></dd></div>
                    <div><dt><a href="#missing-payment-dates">Awaiting confirmed dates</a></dt><dd><?=number_format(count($pending))?></dd></div>
                    <div><dt><a href="#payment-schedule">Ordered quotes outstanding</a></dt>
                        <dd><?php foreach ($outstanding as $currency=>$amount): ?><span><?=h($currency)?> <?=number_format($amount,2)?></span><?php endforeach ?>
                            <?php if (!$outstanding): ?>0.00<?php endif ?>
                        </dd>
                    </div>
                </dl>
                <div id="payment-schedule">
                    <?php if ($due): ?>
                    <ul class="dashboard-rows dashboard-detail-rows" aria-label="Scheduled supplier payments">
                        <?php foreach ($due as $row): ?>
                            <li><div><a href="vendor-quote-view.php?id=<?=(int)$row['id']?>"><?=h($row['vendor'])?></a>
                                <small><?=h($row['number'].' / '.ucfirst($row['stage']))?></small>
                                <small><?=h($row['due'].' / '.payment_status('Ordered',$row['due'],$row['amount']))?></small></div>
                                <strong><?=h($row['currency'])?> <?=number_format($row['amount'],2)?></strong></li>
                        <?php endforeach ?>
                    </ul>
                    <?php endif ?>
                </div>
                <div id="missing-payment-dates">
                    <?php if ($pending): ?>
                    <ul class="dashboard-rows dashboard-detail-rows" aria-label="Supplier payments awaiting date">
                        <?php foreach ($pending as $row): ?>
                            <li><div><a href="vendor-quote-view.php?id=<?=(int)$row['id']?>"><?=h($row['vendor'])?></a>
                                <small><?=h($row['number'].' / '.ucfirst($row['stage']))?></small>
                                <small><?=h($row['anchor'])?> date pending</small></div>
                                <strong><?=h($row['currency'])?> <?=number_format($row['amount'],2)?></strong></li>
                        <?php endforeach ?>
                    </ul>
                    <?php endif ?>
                </div>
                <?php if (!$due && !$pending): ?><p class="dashboard-empty-note">No outstanding payments.</p><?php endif ?>
            </section>
            <?php endif ?>
            <?php if ($canTasks): ?>
            <section class="dashboard-panel" id="open-tasks">
                <div class="dashboard-panel-heading"><div><h2>My open tasks</h2><p>Open and in progress</p></div>
                    <a href="tasks.php">View all</a>
                </div>
                <?php if ($tasks): ?>
                    <ul class="dashboard-rows dashboard-detail-rows" aria-label="Open tasks">
                        <?php foreach ($tasks as $row): ?>
                            <li><div><a href="task-edit.php?id=<?=(int)$row['id']?>"><?=h($row['title'])?></a>
                                <small><?=h($row['organization_name'] ?: 'No organisation linked')?></small>
                                <small><?=h($row['priority'].' / '.$row['status'])?></small></div>
                                <span class="dashboard-muted"><?=h($row['due_date'] ?: 'No date')?></span></li>
                        <?php endforeach ?>
                    </ul>
                <?php else: ?>
                    <div class="dashboard-empty"><strong>All clear</strong><p>No open tasks right now.</p>
                        <?php if ($canCreateTask): ?><a href="task-edit.php">+ New task</a><?php endif ?>
                    </div>
                <?php endif ?>
            </section>
            <?php endif ?>
        </div>
        <?php endif ?>
    </div>
</div>
<?php foot(); ?>
