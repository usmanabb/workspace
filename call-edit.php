<?php
require 'business.php';

$p = business_db();
$id = (int) ($_GET['id'] ?? 0);
$d = [
    'customer_id' => (int) ($_GET['customer'] ?? 0), 'vendor_id' => (int) ($_GET['vendor'] ?? 0),
    'call_date' => date('Y-m-d'), 'call_time' => date('H:i'), 'company' => '', 'contact' => '',
    'phone' => '', 'email' => '', 'location' => '', 'channel' => 'Phone', 'purpose' => '',
    'reply' => '', 'outcome' => 'Not contacted', 'followup_required' => 0, 'followup_date' => '',
    'followup_notes' => '', 'followup_status' => 'Open', 'owner' => auth_user()['display_name'],
];

if ($id) {
    $d = bload($p, 'call_reports', $id);
    auth_require_permission('crm.activities.update', $d, 'You cannot update this activity.');
} else {
    auth_require_permission('crm.activities.create');
}

if (!$id && $d['vendor_id']) {
    if (auth_permission_scope('procurement.vendors.view') !== 'all') auth_denied('You cannot access that vendor.');
    $v = bload($p, 'vendors', $d['vendor_id']);
    foreach (['company', 'contact', 'phone', 'email'] as $key) $d[$key] = $v[$key];
    $d['location'] = $v['address'];
}
if (!$id && $d['customer_id']) {
    $customer = customer_record($p, $d['customer_id']);
    auth_require_permission('crm.customers.view', $customer, 'You cannot access that customer.');
    foreach (['company', 'contact', 'phone', 'email'] as $key) $d[$key] = $customer[$key];
    $d['location'] = $customer['emirate'];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf();
    try {
        $before = $id ? $d : null;
        $d['customer_id'] = (int) ($_POST['customer_id'] ?? 0);
        if ($d['customer_id']) {
            $customer = customer_record($p, $d['customer_id']);
            auth_require_permission('crm.customers.view', $customer, 'You cannot link that customer.');
        }
        $d['vendor_id'] = (int) ($_POST['vendor_id'] ?? 0);
        if ($d['customer_id'] && $d['vendor_id']) throw new Exception('Link either a customer or a vendor, not both.');
        if ($d['vendor_id']) {
            if (auth_permission_scope('procurement.vendors.view') !== 'all') auth_denied('You cannot link that vendor.');
            bload($p, 'vendors', $d['vendor_id']);
        }
        $d['call_date'] = bdate($_POST['call_date'] ?? '', true);
        $d['call_time'] = btext($_POST, 'call_time', 5);
        if ($d['call_time'] && !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $d['call_time'])) throw new Exception('Enter a valid activity time.');
        foreach (['company'=>200,'contact'=>200,'phone'=>100,'email'=>200,'location'=>200,'purpose'=>10000,'reply'=>10000,'followup_notes'=>10000,'owner'=>200] as $key => $max) $d[$key] = btext($_POST, $key, $max);
        if (!$d['company']) throw new Exception('Enter the company contacted.');
        $d['channel'] = bchoice($_POST['channel'] ?? '', ['Phone', 'WhatsApp', 'Email', 'Meeting']);
        $allowedOutcomes = call_outcomes();
        if ($id && !in_array($d['outcome'], $allowedOutcomes, true)) $allowedOutcomes[] = $d['outcome'];
        $d['outcome'] = bchoice($_POST['outcome'] ?? '', $allowedOutcomes);
        $d['followup_required'] = isset($_POST['followup_required']) ? 1 : 0;
        $d['followup_status'] = bchoice($_POST['followup_status'] ?? '', ['Open', 'Completed', 'Cancelled']);
        $d['followup_date'] = $d['followup_required'] ? bdate($_POST['followup_date'] ?? '', true) : '';
        if ($d['followup_date'] && $d['followup_date'] < $d['call_date']) throw new Exception('Follow-up cannot be before the activity date.');
        if (!$d['followup_required']) $d['followup_status'] = 'Open';

        $keys = ['customer_id','vendor_id','call_date','call_time','company','contact','phone','email','location','channel','purpose','reply','outcome','followup_required','followup_date','followup_notes','followup_status','owner'];
        $values = [];
        foreach ($keys as $key) $values[] = in_array($key, ['customer_id', 'vendor_id', 'followup_date'], true) && !$d[$key] ? null : $d[$key];
        $p->beginTransaction();
        if ($id) {
            $lock = $p->prepare('SELECT * FROM call_reports WHERE id=? FOR UPDATE');
            $lock->execute([$id]);
            $before = $lock->fetch();
            if (!$before) throw new Exception('Activity not found.');
            auth_require_permission('crm.activities.update', $before, 'You cannot update this activity.');
            $sql = 'UPDATE call_reports SET ' . implode(',', array_map(fn($key) => $key . '=?', $keys)) . ' WHERE id=?';
            $p->prepare($sql)->execute(array_merge($values, [$id]));
        } else {
            $keys[] = 'created_by';
            $values[] = auth_user()['id'];
            $p->prepare('INSERT INTO call_reports(' . implode(',', $keys) . ') VALUES(' . implode(',', array_fill(0, count($keys), '?')) . ')')->execute($values);
            $id = (int) $p->lastInsertId();
        }
        activity($p, 'call_report', $id, $before ? 'Updated' : 'Created', $before, $d);
        $p->commit();
        header('Location: calls.php?from=' . $d['call_date'] . '&to=' . $d['call_date']);
        exit;
    } catch (Throwable $e) {
        if ($p->inTransaction()) $p->rollBack();
        berror($e);
    }
}

head($id ? 'Edit activity' : 'Log activity');
?>
<div class="page-title"><div><p class="eyebrow">DAILY ACTIVITY</p><h1><?= $id ? 'Edit activity' : 'Log activity' ?></h1><p>Record who you contacted, their reply and the next action.</p></div><a href="calls.php">Back to activities</a></div>
<form method="post"><input type="hidden" name="csrf" value="<?=h(token())?>">
<section class="card"><h2>Company and contact</h2><div class="grid">
<?php if (auth_can('crm.customers.view')): ?><label>Fill from customer / lead (optional)<select id="call-customer" name="customer_id"><option value="0">Manual company / vendor</option><?php customer_options($p, $d['customer_id'] ?? 0); ?></select></label><?php else: ?><input type="hidden" name="customer_id" value="<?= (int) ($d['customer_id'] ?? 0) ?>"><?php endif ?>
<?php if (auth_permission_scope('procurement.vendors.view') === 'all'): ?><label>Fill from vendor (optional)<select id="call-vendor" name="vendor_id"><option value="0">Other company / prospect — enter manually</option><?php vendor_options($p, $d['vendor_id'], true); ?></select></label><?php else: ?><input type="hidden" name="vendor_id" value="<?= (int) ($d['vendor_id'] ?? 0) ?>"><?php endif ?>
<?php foreach (['company'=>'Company contacted','contact'=>'Person contacted','phone'=>'Phone','email'=>'Email','location'=>'Location'] as $key => $label) bfield($d, $key, $label, 'text', $key === 'company'); ?>
</div></section>
<section class="card"><h2>Activity details and reply</h2><div class="grid"><?php bfield($d,'call_date','Activity date','date',true); bfield($d,'call_time','Time','time'); bfield($d,'owner','Called / contacted by'); ?><label>Channel<select name="channel"><?php foreach (['Phone','WhatsApp','Email','Meeting'] as $value): ?><option <?= $d['channel'] === $value ? 'selected' : '' ?>><?=h($value)?></option><?php endforeach ?></select></label><label>Outcome<select name="outcome"><?php $outcomes=call_outcomes(); if ($id && !in_array($d['outcome'],$outcomes,true)) $outcomes[]=$d['outcome']; foreach ($outcomes as $value): ?><option <?= $d['outcome'] === $value ? 'selected' : '' ?>><?=h($value)?></option><?php endforeach ?></select></label><?php bfield($d,'purpose','Purpose / what you discussed','textarea'); bfield($d,'reply','Their reply / response','textarea'); ?></div></section>
<section class="card"><h2>Follow-up</h2><label class="check"><input type="checkbox" id="followup-required" name="followup_required" <?= $d['followup_required'] ? 'checked' : '' ?>> Follow-up required</label><div class="grid"><?php bfield($d,'followup_date','Follow-up date','date'); ?><label>Follow-up status<select name="followup_status"><?php foreach (['Open','Completed','Cancelled'] as $value): ?><option <?= $d['followup_status'] === $value ? 'selected' : '' ?>><?=h($value)?></option><?php endforeach ?></select></label><?php bfield($d,'followup_notes','Next action / follow-up notes','textarea'); ?></div></section>
<div class="save-bar"><button class="primary">Save activity</button></div></form>
<script src="assets/business.js"></script><script src="assets/advanced.js"></script>
<?php foot(); ?>
