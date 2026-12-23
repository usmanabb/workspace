<?php
require __DIR__.'/lib.php';
$actor = auth_require_permission('admin.company.manage');
if (auth_permission_scope('admin.company.manage') !== 'all') auth_denied();
$pdo = connection();
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf();
    try {
        CompanyProfile::save($pdo, (int)($_POST['revision'] ?? 0), $_POST, $_FILES['logo'] ?? null,
            ($_POST['remove_logo'] ?? '') === '1', (int)$actor['id']);
        header('Location: company-settings.php?saved=1',true,303);
        exit;
    } catch (DomainException $e) {
        $error = $e->getMessage();
    } catch (Throwable $e) {
        error_log('Company settings save failed: ' . $e->getCode());
        $error = 'Company settings could not be saved.';
    }
}
$profile = CompanyProfile::revision($pdo,null,true);
if (!$profile) {
    http_response_code(503);
    exit('The company profile is unavailable.');
}
$details = $profile['details'];
$logo = CompanyProfile::logoUri($profile);
head('Company settings');
?>
<div class="page-title"><h1>Company settings</h1></div>
<?php if ($error): ?><p role="alert" class="alert"><?=h($error)?></p>
<?php elseif (isset($_GET['saved'])): ?><p role="status" class="success">Company settings saved.</p><?php endif ?>
<form method="post" enctype="multipart/form-data">
    <input type="hidden" name="csrf" value="<?=h(token())?>">
    <input type="hidden" name="revision" value="<?=$profile['id']?>">
    <?php foreach ([
        'Business identity'=>['legal_name','display_name','registration_id','trn'],
        'Registered address'=>['street1','street2','city','region','postal_code','country'],
        'Contact details'=>['phone','email','website','email_domain'],
        'Branding'=>['brand_color','secondary_brand_color'],
    ] as $title=>$keys): ?>
    <section class="card">
        <h2><?=h($title)?></h2>
        <div class="grid">
        <?php foreach ($keys as $key): [$label,$length] = CompanyProfile::FIELDS[$key]; ?>
            <label><?=h($label)?>
                <input name="<?=h($key)?>" value="<?=h($details[$key])?>" maxlength="<?=$length?>"
                    type="<?=h(['brand_color'=>'color','secondary_brand_color'=>'color','email'=>'email','website'=>'url','phone'=>'tel'][$key] ?? 'text')?>"
                    <?=in_array($key,['legal_name','display_name','country'],true) ? 'required' : ''?>>
                <?php if ($key === 'brand_color'): ?><small>Primary colour for branded documents.</small><?php endif ?>
                <?php if ($key === 'secondary_brand_color'): ?><small>Secondary colour for document templates that use it.</small><?php endif ?>
            </label>
        <?php endforeach ?>
        <?php if ($title === 'Business identity'): ?>
            <label>Base currency<input value="<?=h(CompanyProfile::baseCurrency($pdo))?>" readonly></label>
        <?php elseif ($title === 'Branding'): ?>
            <label>Upload logo<input name="logo" type="file" accept="image/png,image/jpeg"><small>PNG or JPEG, up to 1.5 MB. Use a transparent PNG for a logo without a background.</small></label>
            <?php if ($logo): ?>
                <div><img class="dt-company-logo-preview" src="<?=h($logo)?>" alt="Current company logo">
                    <label class="check"><input type="checkbox" name="remove_logo" value="1"> Remove current logo</label>
                </div>
            <?php endif ?>
        <?php endif ?>
        </div>
    </section>
    <?php endforeach ?>
    <div class="actions"><button class="primary">Save company settings</button><a class="button" href="settings.php?section=general">Cancel</a></div>
</form>
<?php foot(); ?>
