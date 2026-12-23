<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

date_default_timezone_set('Asia/Dubai');
require_once __DIR__ . '/../app/Core/Database.php';
require_once __DIR__ . '/../app/Authentication/Authorization.php';

$config = require __DIR__ . '/../config.php';
$pdo = Database::connect($config);
$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) $failures[] = $message;
};

$assert(Authorization::schemaReady($pdo), 'RBAC schema is available');
$assert((int) $pdo->query("SELECT COUNT(*) FROM schema_migrations WHERE id='20261216_002_rbac_foundation'")->fetchColumn() === 1, 'RBAC migration is recorded once');
$assert((int) $pdo->query("SELECT COUNT(*) FROM schema_migrations WHERE id='20261216_003_assignments_mfa_notifications'")->fetchColumn() === 1, 'Phase 2 completion migration is recorded once');
$assert((int) $pdo->query("SELECT COUNT(*) FROM roles WHERE role_key IN ('admin','sales','engineer','legacy_staff')")->fetchColumn() === 4, 'required system roles exist');
$assert((int) $pdo->query('SELECT COUNT(*) FROM permissions')->fetchColumn() >= 25, 'permission catalogue is seeded');
$assert((int) $pdo->query("SELECT COUNT(*) FROM auth_users u JOIN user_roles ur ON ur.user_id=u.id JOIN roles r ON r.id=ur.role_id WHERE u.role='owner' AND r.role_key='admin'")->fetchColumn() >= 1, 'legacy owners map to Admin');
$assert((int) $pdo->query("SELECT COUNT(*) FROM auth_users u JOIN user_roles ur ON ur.user_id=u.id JOIN roles r ON r.id=ur.role_id WHERE u.role='staff' AND r.role_key='legacy_staff'")->fetchColumn() >= 1, 'migrated legacy staff retain compatibility access');
$assert((int) $pdo->query("SELECT COUNT(*) FROM auth_users u WHERE u.active=1 AND NOT EXISTS(SELECT 1 FROM user_roles ur WHERE ur.user_id=u.id)")->fetchColumn() === 0, 'every active user has at least one effective role');

$roleIds = [];
foreach ($pdo->query('SELECT role_key,id FROM roles')->fetchAll() as $row) $roleIds[$row['role_key']] = (int) $row['id'];
$pdo->beginTransaction();
try {
    $insert = $pdo->prepare("INSERT INTO auth_users(username,display_name,password_hash,role,active,session_version) VALUES(?,?,?,'staff',1,1)");
    $users = [];
    foreach (['sales', 'engineer'] as $role) {
        $insert->execute(['phase2_' . $role . '_' . bin2hex(random_bytes(4)), 'Phase 2 ' . ucfirst($role), password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT)]);
        $users[$role] = (int) $pdo->lastInsertId();
        $pdo->prepare('INSERT INTO user_roles(user_id,role_id,assigned_at) VALUES(?,?,?)')->execute([$users[$role], $roleIds[$role], date('Y-m-d H:i:s')]);
    }
    Authorization::clearCache();
    $sales = ['id' => $users['sales']];
    $engineer = ['id' => $users['engineer']];
    $assert(Authorization::scope($pdo, $users['sales'], 'sales.quotations.view') === 'team', 'Sales quotation access is team scoped');
    $assert(Authorization::scope($pdo, $users['sales'], 'procurement.vendors.view') === 'none', 'Sales cannot access supplier pricing');
    $assert(Authorization::scope($pdo, $users['engineer'], 'crm.customers.view') === 'assigned', 'Engineer customer access is assignment scoped');
    $assert(!Authorization::allows($pdo, $engineer, 'sales.profit.view'), 'Engineer cannot access profit data');
    $assert(Authorization::allows($pdo, $engineer, 'crm.customers.view', ['assigned_to' => $users['engineer']]), 'assigned record is accessible to its engineer');
    $assert(!Authorization::allows($pdo, $engineer, 'crm.customers.view', ['assigned_to' => $users['sales']]), 'unassigned record is denied to engineer');
    [$sql, $params] = Authorization::sqlScope($pdo, $engineer, 'crm.customers.view', 'created_by');
    $assert($sql === '0=1' && $params === [], 'assignment scope fails closed when a table has no assignment column');
    [$sql, $params] = Authorization::sqlScope($pdo, $engineer, 'crm.customers.view', 'created_by', 'assigned_to');
    $assert($sql === 'assigned_to=?' && $params === [$users['engineer']], 'assignment scope produces a parameterized query predicate');
    $pdo->prepare('INSERT INTO teams(name,active,created_at,updated_at) VALUES(?,1,?,?)')->execute(['Phase 2 Test Team ' . bin2hex(random_bytes(3)), date('Y-m-d H:i:s'), date('Y-m-d H:i:s')]);
    $teamId = (int) $pdo->lastInsertId();
    $pdo->prepare('INSERT INTO team_members(team_id,user_id,added_at) VALUES(?,?,?)')->execute([$teamId, $users['sales'], date('Y-m-d H:i:s')]);
    $assert(Authorization::allows($pdo, $sales, 'sales.quotations.view', ['created_by'=>0,'assigned_to'=>0,'team_id'=>$teamId]), 'team member can access a record assigned to the team');
    [$sql, $params] = Authorization::sqlScope($pdo, $sales, 'sales.quotations.view', 'created_by', 'assigned_to', 'team_id');
    $assert(str_contains($sql, 'team_id IN') && count($params) === 3, 'team SQL scope includes owner, person and team predicates');
    $assert(!Authorization::allows($pdo, $sales, 'admin.roles.manage'), 'Sales cannot manage roles');
} finally {
    $pdo->rollBack();
    Authorization::clearCache();
}

if ($failures !== []) {
    fwrite(STDERR, count($failures) . " Phase 2 test(s) failed.\n");
    exit(1);
}
echo "All Phase 2 RBAC checks passed.\n";
