<?php
require 'lib.php';
require_once __DIR__ . '/app/HR/HrPayroll.php';

auth_require_permission('hr.view');
if (auth_permission_scope('hr.view') !== 'all' || (dt_module_dashboard_preview() && !dt_hr_dashboard_role())) {
    auth_denied();
}
$db = connection();
$manage = auth_permission_scope('hr.manage') === 'all';
$employeeId = (int) ($_GET['employee'] ?? 0);
$runId = (int) ($_GET['run'] ?? 0);
$section = is_string($_GET['section'] ?? null) ? $_GET['section'] : 'overview';
$error = '';
$employeeFields = [
    'employee_code'=>['Employee code','!60'], 'full_name'=>['Full name','!200'],
    'job_title'=>['Job title','!160'], 'department'=>['Department',120],
    'join_date'=>['Join date','date'], 'employment_type'=>['Employment type',['Full time','Part time','Contractor','Intern']],
    'status'=>['Status',['Active','On leave','Resigned','Terminated']], 'nationality'=>['Nationality',100],
    'passport_number'=>['Passport number',80], 'deployment_location'=>['Deployment location',180],
];
$bankFields = [
    'bank_name'=>['Bank name','!180'], 'account_holder'=>['Account holder','!200'], 'iban'=>['IBAN','!80'],
    'swift'=>['SWIFT',30], 'account_type'=>['Account type',50], 'active'=>['Status',['1'=>'Active','0'=>'Inactive']],
];
$salaryFields = [];
foreach (HrPayroll::COMPONENTS as $key => $label) {
    $salaryFields[$key] = [$label . ' (AED)', 'money'];
}
$salaryFields += ['effective_from'=>['Effective from','date'], 'effective_to'=>['Effective to','optional date']];

function hr_fields(array $fields, ?array $input = null, array $values = []): array
{
    $result = [];
    foreach ($fields as $key => [$label, $type]) {
        if ($input !== null) {
            $value = trim((string) ($input[$key] ?? ''));
            if (is_array($type)) {
                $valid = $key === 'active' ? array_key_exists($value, $type) : in_array($value, $type, true);
            } elseif ($type === 'money') {
                $valid = preg_match('/^\d{1,8}(\.\d{1,2})?$/D', $value);
            } elseif (str_contains((string) $type, 'date')) {
                $valid = ($type === 'optional date' && $value === '')
                    || (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $m) && checkdate((int)$m[2],(int)$m[3],(int)$m[1]));
            } else {
                $valid = mb_strlen($value) <= (int) ltrim((string) $type, '!')
                    && (!str_starts_with((string) $type, '!') || $value !== '');
            }
            if (!$valid) {
                throw new DomainException('Check ' . strtolower($label) . '.');
            }
            $result[$key] = $type === 'optional date' && $value === '' ? null : $value;
            continue;
        }

        $value = $values[$key] ?? '';
        echo '<label>' . h($label);
        if (is_array($type)) {
            echo '<select name="' . h($key) . '" required>';
            foreach ($type as $option => $name) {
                $valueKey = in_array($key, ['active','employee_id'], true) ? $option : $name;
                echo '<option value="' . h($valueKey) . '"' . ((string)$value === (string)$valueKey ? ' selected' : '') . '>' . h($name) . '</option>';
            }
            echo '</select>';
        } else {
            $inputType = $type === 'money' ? 'number' : (str_contains((string) $type, 'date') ? 'date' : 'text');
            $attrs = match ($inputType) {
                'number' => ' min="0" max="99999999.99" step="0.01" required',
                'date' => $type === 'date' ? ' required' : '',
                default => ' maxlength="' . (int)ltrim((string)$type,'!') . '"' . (str_starts_with((string)$type,'!') ? ' required' : ''),
            };
            echo '<input name="' . h($key) . '" type="' . $inputType . '" value="' . h($type === 'money' && $value === '' ? '0.00' : $value) . '"' . $attrs . '>';
        }
        echo '</label>';
    }
    return $result;
}

function hr_save(PDO $db, string $table, array $values, int $id = 0): int
{
    $columns = array_keys($values);
    if ($id) {
        $assignments = implode('=?,', $columns) . '=?';
        HrPayroll::rows($db, "UPDATE {$table} SET {$assignments} WHERE id=?", [...array_values($values), $id]);
        return $id;
    }
    $names = implode(',', $columns);
    $placeholders = implode(',', array_fill(0, count($columns), '?'));
    HrPayroll::rows($db, "INSERT INTO {$table}({$names}) VALUES({$placeholders})", array_values($values));
    return (int)$db->lastInsertId();
}

function hr_form(string $action, int $id = 0, bool $upload = false): void
{
    echo '<form method="post"' . ($upload ? ' enctype="multipart/form-data"' : '') . '>'
        . '<input type="hidden" name="csrf" value="' . h(token()) . '">'
        . '<input type="hidden" name="action" value="' . h($action) . '">'
        . '<input type="hidden" name="id" value="' . $id . '">';
}

function hr_delete_form(string $action, int $id, string $label): void
{
    hr_form($action, $id);
    echo '<label class="check"><input type="checkbox" name="confirm" value="1" required> Confirm</label>'
        . '<button class="button">' . h($label) . '</button></form>';
}

if (isset($_GET['download'])) {
    $download = match ($_GET['download']) {
        'payslip'=>['hr_payslips','pdf','Payslip.pdf'],
        'certificate'=>['hr_certificates','pdf','Salary-certificate.pdf'],
        'document'=>['hr_documents','content','Employee-document'],
        default=>null,
    };
    if (!$download) {
        http_response_code(404);
        exit;
    }
    [$table, $column, $filename] = $download;
    $row = HrPayroll::rows($db, "SELECT * FROM {$table} WHERE id=?", [(int)($_GET['id'] ?? 0)])[0] ?? null;
    if (!$row) {
        http_response_code(404);
        exit;
    }
    header('Content-Type: ' . ($row['mime'] ?? 'application/pdf'));
    header('Content-Disposition: attachment; filename="' . preg_replace('/[^a-zA-Z0-9_.-]/','_', $row['filename'] ?? $filename) . '"');
    echo $row[$column];
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$manage) {
        auth_denied();
    }
    csrf();
    $action = (string) ($_POST['action'] ?? '');
    $id = (int) ($_POST['id'] ?? 0);
    try {
        $db->beginTransaction();
        if ($employeeId) {
            HrPayroll::record($db, 'hr_employees', $employeeId, true);
        }
        switch ($action) {
            case 'employee':
                $employeeId = hr_save($db, 'hr_employees', hr_fields($employeeFields, $_POST), $employeeId);
                $section = 'employees';
                break;
            case 'bank':
            case 'salary':
                if (!$employeeId) {
                    throw new DomainException('Choose an employee.');
                }
                $table = $action === 'bank' ? 'hr_banks' : 'hr_salaries';
                $values = hr_fields($action === 'bank' ? $bankFields : $salaryFields, $_POST);
                if ($id && (int)HrPayroll::record($db, $table, $id)['employee_id'] !== $employeeId) {
                    throw new DomainException('Record not found for this employee.');
                }
                if ($action === 'salary' && $values['effective_to'] && $values['effective_to'] < $values['effective_from']) {
                    throw new DomainException('The end date must follow the start date.');
                }
                if ($action === 'bank' && $values['active'] === '1') {
                    HrPayroll::rows($db, 'UPDATE hr_banks SET active=0 WHERE employee_id=? AND id<>?', [$employeeId,$id]);
                }
                if ($action === 'salary') {
                    $matching = HrPayroll::rows($db, 'SELECT id FROM hr_salaries WHERE employee_id=? AND effective_from=?',
                        [$employeeId,$values['effective_from']]);
                    $id = (int)($matching[0]['id'] ?? 0);
                }
                hr_save($db, $table, $values + ['employee_id'=>$employeeId], $id);
                break;
            case 'upload':
                if (!$employeeId) {
                    throw new DomainException('Choose an employee.');
                }
                $file = $_FILES['file'] ?? [];
                if (($file['error'] ?? null) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name']) || $file['size'] > 5000000) {
                    throw new DomainException('Choose a document up to 5 MB.');
                }
                $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
                if (!in_array($mime, ['application/pdf','image/jpeg','image/png'], true)) {
                    throw new DomainException('Choose a PDF, JPEG or PNG document.');
                }
                hr_save($db, 'hr_documents', hr_fields(['document_type'=>['Document type','!100'],'expiry'=>['Expiry','optional date']], $_POST)
                    + ['employee_id'=>$employeeId,'filename'=>mb_substr(basename($file['name']),0,200),
                        'mime'=>$mime,'content'=>file_get_contents($file['tmp_name'])]);
                break;
            case 'run':
                $year = filter_var($_POST['year'] ?? '', FILTER_VALIDATE_INT, ['options'=>['min_range'=>2000,'max_range'=>2100]]);
                $month = filter_var($_POST['month'] ?? '', FILTER_VALIDATE_INT, ['options'=>['min_range'=>1,'max_range'=>12]]);
                if (!$year || !$month) {
                    throw new DomainException('Enter a valid payroll period.');
                }
                $runId = hr_save($db, 'hr_runs', ['year'=>$year,'month'=>$month]);
                break;
            case 'generate':
            case 'approve':
                $run = HrPayroll::record($db, 'hr_runs', $runId, true);
                if ($run['status'] === 'Completed') {
                    throw new DomainException('This payroll run is already completed.');
                }
                if ($action === 'generate') {
                    HrPayroll::generate($db, $run);
                } else {
                    if (!HrPayroll::rows($db, 'SELECT id FROM hr_payslips WHERE run_id=? LIMIT 1', [$runId])) {
                        throw new DomainException('Generate payslips before approving payroll.');
                    }
                    hr_save($db, 'hr_runs', ['status'=>'Completed'], $runId);
                }
                break;
            case 'certificate':
                $values = hr_fields(['purpose'=>['Purpose','!200'],'issue_date'=>['Issue date','date'],
                    'reference'=>['Reference',100]], $_POST);
                HrPayroll::certificate($db, (int) ($_POST['employee_id'] ?? 0), $values['purpose'], $values['issue_date'],
                    $values['reference'] ?: 'SAL-' . strtoupper(bin2hex(random_bytes(5))));
                break;
            default:
                $table = ['delete_bank'=>'hr_banks','delete_salary'=>'hr_salaries','delete_document'=>'hr_documents',
                    'delete_employee'=>'hr_employees','delete_run'=>'hr_runs','delete_certificate'=>'hr_certificates'][$action] ?? null;
                if (!$table || ($_POST['confirm'] ?? '') !== '1') {
                    throw new DomainException('Confirm the action.');
                }
                $row = HrPayroll::record($db, $table, $id, true);
                if (in_array($table, ['hr_banks','hr_salaries','hr_documents'], true) && (int)$row['employee_id'] !== $employeeId) {
                    throw new DomainException('Record not found for this employee.');
                }
                if ($table === 'hr_runs' && $row['status'] === 'Completed') {
                    throw new DomainException('Completed payroll is retained.');
                }
                HrPayroll::rows($db, "DELETE FROM {$table} WHERE id=?", [$id]);
                if ($action === 'delete_run') $runId = 0;
                if ($action === 'delete_employee') $employeeId = 0;
        }
        activity($db, 'hr', $employeeId ?: ($runId ?: $id), $action, null, null);
        $db->commit();
        header('Location: hr.php?' . http_build_query(['section'=>$section,'employee'=>$employeeId,'run'=>$runId,'saved'=>1]), true, 303);
        exit;
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        $error = $e instanceof DomainException ? $e->getMessage()
            : 'The HR change could not be saved. Check for duplicate records or linked payroll history.';
        if (!$e instanceof DomainException) error_log('HR operation failed: ' . $e->getCode());
    }
}

$sections = ['overview'=>'Overview', 'employees'=>'Employees', 'payroll'=>'Payroll runs', 'certificates'=>'Salary certificates'];
if (!isset($sections[$section])) $section = 'overview';
$employee = $employeeId ? HrPayroll::rows($db,'SELECT * FROM hr_employees WHERE id=?',[$employeeId])[0] ?? null : null;
$run = $runId ? HrPayroll::rows($db,'SELECT * FROM hr_runs WHERE id=?',[$runId])[0] ?? null : null;
if (($employeeId && !$employee) || ($runId && !$run)) {
    http_response_code(404);
    exit('HR record not found.');
}
if ($section === 'overview' && dt_module_dashboard_preview() && $_SERVER['REQUEST_METHOD'] === 'GET' && !$employeeId && !$runId) {
    $dashboard = 'hr';
    $name = 'Human resources';
    require __DIR__ . '/app/Core/ModuleDashboard.php';
    return;
}
head('Human resources');
?>
<div class="page-title"><div><h1>Human resources</h1><p><?=h($sections[$section])?></p></div></div>
<nav aria-label="HR features" class="actions mb-3">
    <?php foreach ($sections as $key => $label): ?>
        <a class="button <?=$key === $section ? 'primary' : ''?>" href="?section=<?=h($key)?>" <?=$key === $section ? 'aria-current="page"' : ''?>><?=h($label)?></a>
    <?php endforeach ?>
</nav>
<?php if ($error): ?><p role="alert" class="alert"><?=h($error)?></p><?php elseif (isset($_GET['saved'])): ?><p class="success" role="status">HR record updated.</p><?php endif ?>
<?php if ($section === 'overview'): ?>
    <div class="stats dt-dashboard-metrics">
        <?php foreach (['employees'=>['hr_employees',"WHERE status='Active'",'Active employees'],
            'payroll'=>['hr_runs',"WHERE status<>'Completed'",'Payroll runs in progress'],
            'certificates'=>['hr_certificates','','Salary certificates']] as $key => [$table,$where,$label]): ?>
            <a class="card dt-dashboard-metric" href="?section=<?=$key?>"><small><?=h($label)?></small>
                <strong><?=(int)$db->query("SELECT COUNT(*) FROM {$table} {$where}")->fetchColumn()?></strong></a>
        <?php endforeach ?>
    </div>
<?php elseif ($section === 'employees'): ?>
    <?php if (!$employee && !isset($_GET['new'])): ?>
        <section class="card"><div class="section-title"><h2>Employees</h2>
            <?php if ($manage): ?><a class="button primary" href="?section=employees&amp;new=1">Add employee</a><?php endif ?>
        </div>
        <?php $employees = HrPayroll::rows($db, 'SELECT id,employee_code,full_name,job_title,department,status FROM hr_employees ORDER BY full_name'); ?>
        <div class="table-wrap"><table><thead><tr><th>Name</th><th>Code</th><th>Job title</th><th>Department</th><th>Status</th></tr></thead>
        <tbody><?php foreach ($employees as $person): ?><tr>
            <td><a href="?section=employees&amp;employee=<?=$person['id']?>"><?=h($person['full_name'])?></a></td>
            <td><?=h($person['employee_code'])?></td><td><?=h($person['job_title'])?></td>
            <td><?=h($person['department'])?></td><td><?=h($person['status'])?></td></tr>
        <?php endforeach ?><?php if (!$employees): ?><tr><td colspan="5">No employees yet.</td></tr><?php endif ?></tbody></table></div>
        </section>
    <?php else: ?>
        <section class="card">
            <div class="section-title"><h2><?=h($employee['full_name'] ?? 'Add employee')?></h2><a href="?section=employees">All employees</a></div>
            <?php if ($manage): hr_form('employee'); ?><div class="grid"><?php hr_fields($employeeFields, null, $employee ?? []); ?></div>
                <button class="primary">Save employee</button></form>
            <?php elseif ($employee): ?>
                <dl><?php foreach ($employeeFields as $key => [$label]): ?><dt><?=h($label)?></dt><dd><?=h($employee[$key])?></dd><?php endforeach ?></dl>
            <?php endif ?>
        </section>
        <?php if ($employee): ?>
            <?php foreach (['bank'=>['Bank accounts','hr_banks',$bankFields], 'salary'=>['Salary structures','hr_salaries',$salaryFields]] as $kind => [$label,$table,$fields]): ?>
                <section class="card"><h2><?=h($label)?></h2>
                    <?php foreach (HrPayroll::rows($db,"SELECT * FROM {$table} WHERE employee_id=? ORDER BY id DESC", [$employeeId]) as $row): ?>
                        <?php if ($manage && $kind === 'bank'): ?>
                            <details class="mb-3"><summary><?=h($row['bank_name'])?> / <?=h($row['iban'])?></summary>
                            <?php hr_form('bank', (int)$row['id']); ?><div class="grid"><?php hr_fields($fields, null, $row); ?></div>
                            <button>Save bank account</button></form>
                        <?php else: ?>
                            <dl><?php foreach ($fields as $key => [$name,$fieldType]): ?>
                                <dt><?=h($name)?></dt><dd><?=h(is_array($fieldType) ? $fieldType[$row[$key]] : $row[$key])?></dd>
                            <?php endforeach ?></dl>
                        <?php endif ?>
                        <?php if ($manage) hr_delete_form('delete_'.$kind,(int)$row['id'],'Delete entry'); ?>
                        <?php if ($manage && $kind === 'bank'): ?></details><?php endif ?>
                    <?php endforeach ?>
                    <?php if ($manage): ?><details><summary>Add <?=$kind === 'bank' ? 'bank account' : 'salary structure'?></summary>
                        <?php hr_form($kind); ?><div class="grid"><?php hr_fields($fields); ?></div>
                        <button class="primary">Add entry</button></form></details>
                    <?php endif ?>
                </section>
            <?php endforeach ?>
            <section class="card"><h2>Employee documents</h2>
                <?php foreach (HrPayroll::rows($db, 'SELECT id,document_type,expiry FROM hr_documents WHERE employee_id=? ORDER BY id DESC',[$employeeId]) as $document): ?>
                    <div class="section-title"><a href="?download=document&amp;id=<?=$document['id']?>"><?=h($document['document_type'])?></a>
                        <span><?=h($document['expiry'] ? 'Expires ' . $document['expiry'] : '')?></span></div>
                    <?php if ($manage) hr_delete_form('delete_document',(int)$document['id'],'Delete document'); ?>
                <?php endforeach ?>
                <?php if ($manage): hr_form('upload',0,true); ?><div class="grid">
                    <?php hr_fields(['document_type'=>['Document type','!100'],'expiry'=>['Expiry date','optional date']]); ?>
                    <label>PDF, JPEG or PNG<input type="file" name="file" accept=".pdf,.jpg,.jpeg,.png" required></label></div>
                    <button class="primary">Upload document</button></form>
                <?php endif ?>
            </section>
            <?php if ($manage): ?><section class="card"><h2>Delete employee</h2>
                <p>Deleting an employee removes their bank details, salary structures and uploaded documents. Payroll and certificate history must be retained.</p>
                <?php hr_delete_form('delete_employee',$employeeId,'Delete employee'); ?></section>
            <?php endif ?>
        <?php endif ?>
    <?php endif ?>
<?php elseif ($section === 'payroll'): ?>
    <?php if ($run): ?>
        <section class="card"><div class="section-title"><h2><?=h(sprintf('%04d-%02d',$run['year'],$run['month']))?></h2><a href="?section=payroll">All payroll runs</a></div>
        <p>Status <strong><?=h($run['status'])?></strong></p>
        <div class="table-wrap"><table><thead><tr><th>Employee</th><th>Net salary (AED)</th><th>Payslip</th></tr></thead><tbody>
            <?php $slips=HrPayroll::rows($db,'SELECT s.id,s.net_salary,e.full_name FROM hr_payslips s JOIN hr_employees e ON e.id=s.employee_id WHERE s.run_id=? ORDER BY e.full_name',[$runId]);
            foreach ($slips as $slip): ?><tr><td><?=h($slip['full_name'])?></td><td><?=h($slip['net_salary'])?></td>
                <td><a href="?download=payslip&amp;id=<?=$slip['id']?>">Download PDF</a></td></tr><?php endforeach ?>
            <?php if (!$slips): ?><tr><td colspan="3">No payslips. Payroll uses active employees with an effective salary structure.</td></tr><?php endif ?>
        </tbody></table></div>
        <?php if ($manage && $run['status'] !== 'Completed'): ?><div class="actions mt-3">
            <?php hr_form('generate'); ?><button class="primary"><?=$run['status']==='Draft' ? 'Generate payslips' : 'Regenerate payslips'?></button></form>
            <?php if ($slips): hr_form('approve'); ?><button>Approve payroll</button></form><?php endif ?>
            <?php hr_delete_form('delete_run', $runId, 'Delete run'); ?>
        </div><?php endif ?>
        </section>
    <?php else: ?>
        <?php if ($manage): ?><section class="card"><h2>Start payroll run</h2><?php hr_form('run'); ?>
            <div class="grid"><label>Month<input type="number" min="1" max="12" value="<?=date('n')?>" name="month" required></label>
            <label>Year<input type="number" min="2000" max="2100" value="<?=date('Y')?>" name="year" required></label></div>
            <button class="primary">Start run</button></form></section>
        <?php endif ?>
        <section class="card"><h2>Payroll history</h2>
            <div class="table-wrap"><table><thead><tr><th>Period</th><th>Status</th></tr></thead><tbody>
                <?php $runs=HrPayroll::rows($db,'SELECT * FROM hr_runs ORDER BY year DESC,month DESC');
                foreach ($runs as $item): ?><tr><td><a href="?section=payroll&amp;run=<?=$item['id']?>"><?=h(sprintf('%04d-%02d',$item['year'],$item['month']))?></a></td>
                    <td><?=h($item['status'])?></td></tr><?php endforeach ?>
                <?php if (!$runs): ?><tr><td colspan="2">No payroll runs yet.</td></tr><?php endif ?>
            </tbody></table></div></section>
    <?php endif ?>
<?php elseif ($section === 'certificates'): ?>
    <?php $people=$db->query('SELECT id,CONCAT(full_name," (",employee_code,")") FROM hr_employees ORDER BY full_name')->fetchAll(PDO::FETCH_KEY_PAIR); ?>
    <?php if ($manage && $people): ?><section class="card"><h2>Generate salary certificate</h2>
        <?php hr_form('certificate'); ?><div class="grid"><?php hr_fields(['employee_id'=>['Employee',$people],
            'purpose'=>['Purpose','!200'],'issue_date'=>['Issue date','date'],'reference'=>['Reference (optional)',100]],null,['issue_date'=>date('Y-m-d')]); ?></div>
        <button class="primary">Generate certificate</button></form></section>
    <?php endif ?>
    <section class="card"><h2>Issued certificates</h2><div class="table-wrap"><table><thead><tr><th>Reference</th><th>Employee</th><th>Issue date</th><th>Purpose</th><?php if ($manage): ?><th>Actions</th><?php endif ?></tr></thead><tbody>
        <?php $certificates=HrPayroll::rows($db,'SELECT c.id,c.reference,c.issue_date,c.purpose,e.full_name FROM hr_certificates c JOIN hr_employees e ON e.id=c.employee_id ORDER BY c.issue_date DESC,c.id DESC');
        foreach ($certificates as $certificate): ?><tr><td><a href="?download=certificate&amp;id=<?=$certificate['id']?>"><?=h($certificate['reference'])?></a></td>
            <td><?=h($certificate['full_name'])?></td><td><?=h($certificate['issue_date'])?></td><td><?=h($certificate['purpose'])?></td>
            <?php if ($manage): ?><td><?php hr_delete_form('delete_certificate',(int)$certificate['id'],'Delete certificate'); ?></td><?php endif ?></tr>
        <?php endforeach ?><?php if (!$certificates): ?><tr><td colspan="<?=$manage ? 5 : 4?>">No certificates yet.</td></tr><?php endif ?>
    </tbody></table></div></section>
<?php endif ?>
<?php foot(); ?>
