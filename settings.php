<?php
require __DIR__.'/lib.php';
auth_require();

$groups = dt_settings_groups();
foreach ($groups as $key => [$label,$features]) {
    $groups[$key][1] = dt_visible_features($features);
    if (!$groups[$key][1]) unset($groups[$key]);
}
if (!$groups) auth_denied();
$section = $_GET['section'] ?? array_key_first($groups);
if (!is_string($section) || !isset($groups[$section])) {
    http_response_code(404);
    exit('Settings section unavailable.');
}
[$title,$features] = $groups[$section];
head('Settings');
?>
<div class="page-title"><h1>Settings</h1></div>
<nav class="dt-settings-tabs" aria-label="Settings sections">
    <?php foreach ($groups as $key => [$label]): ?>
        <a class="button <?=$key === $section ? 'primary' : ''?>" href="?section=<?=h($key)?>" <?=$key === $section ? 'aria-current="page"' : ''?>><?=h($label)?></a>
    <?php endforeach ?>
</nav>
<?php if ($section === 'general'):
    $sections = ['Company settings'=>[], 'Users & access'=>[], 'Documents & audit'=>[]];
    foreach ($features as $feature) {
        $group = match($feature[1]) {
            'company-settings.php' => 'Company settings',
            'number-sequences.php', 'activity.php' => 'Documents & audit',
            default => 'Users & access',
        };
        $sections[$group][] = $feature;
    }
else:
    $sections = [$title=>$features];
endif;
foreach ($sections as $name => $links):
    if (!$links) continue; ?>
    <section class="card dt-dashboard-modules">
        <h2><?=h($name)?></h2><div class="dt-module-grid">
        <?php foreach ($links as [$label,$url]): ?>
            <a href="<?=h($url)?>"><strong><?=h($label)?></strong>
            <?php if ($url === 'amc-contracts.php'): ?><small>Open a confirmed contract to manage its SLA policy.</small><?php endif ?></a>
        <?php endforeach ?>
        </div>
    </section>
<?php endforeach; foot(); ?>
