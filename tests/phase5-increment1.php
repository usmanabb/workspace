<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
date_default_timezone_set('Asia/Dubai');
require_once __DIR__.'/../app/Core/Database.php';
require_once __DIR__.'/../app/Core/Notifications.php';
require_once __DIR__.'/../app/Authentication/Authorization.php';
require_once __DIR__.'/../app/Operations/ServiceTickets.php';

$pdo=Database::connect(require __DIR__.'/../config.php');
$assert=static function(bool $condition,string $message): void {
    if (!$condition) { throw new RuntimeException($message); }
    echo "PASS: $message\n";
};
$deny=static function(callable $operation,string $message) use ($assert): void {
    try { $operation(); }
    catch (DomainException $error) { $assert(str_contains($error->getMessage(),$message),$message); return; }
    throw new RuntimeException('Expected refusal: '.$message);
};
$baseline=(int)$pdo->query('SELECT COUNT(*) FROM service_tickets')->fetchColumn();
$pdo->beginTransaction();
try {
    $insert=$pdo->prepare("INSERT INTO auth_users(username,display_name,password_hash,role,active,session_version) VALUES(?,?,?,'staff',1,1)");
    $grant=$pdo->prepare('INSERT INTO user_roles(user_id,role_id,assigned_at) SELECT ?,id,NOW() FROM roles WHERE role_key=?');
    $users=[];
    foreach (['admin','engineer','engineer','sales'] as $role) {
        $insert->execute(['ticket_test_'.bin2hex(random_bytes(5)),$role,password_hash(bin2hex(random_bytes(12)),PASSWORD_DEFAULT)]);
        $id=(int)$pdo->lastInsertId();
        $grant->execute([$id,$role]);
        $users[]=['id'=>$id];
    }
    [$admin,$first,$second,$sales]=$users;
    $organization=(int)$pdo->query('SELECT id FROM crm_organizations ORDER BY id LIMIT 1')->fetchColumn();
    $data=['organization_id'=>$organization,'title'=>'Network support fixture','description'=>'Investigate connection at customer site.',
        'priority'=>'High','response_due_at'=>'2026-01-01T10:00','resolution_due_at'=>'2026-01-02T10:00'];
    $deny(fn()=>ServiceTickets::create($pdo,$first,$data),'permission');
    $deny(fn()=>ServiceTickets::create($pdo,$admin,array_replace($data,['resolution_due_at'=>'2025-12-31T10:00'])),'on or after');
    $ticket=ServiceTickets::create($pdo,$admin,$data);
    $read=static fn()=> $pdo->query('SELECT * FROM service_tickets WHERE id='.$ticket)->fetch();
    $act=static function(array $actor,string $action,array $input=[]) use($pdo,$ticket,$read): void {
        ServiceTickets::transition($pdo,$actor,$ticket,(int)$read()['version'],$action,$input);
    };
    $assert($read()['status']==='New','intake opens an unassigned ticket');
    $assert(!Authorization::allows($pdo,$first,'operations.tickets.view',$read()),'unassigned tickets stay outside the Engineer queue');
    $deny(fn()=>$act($admin,'assign',['assigned_to'=>$sales['id']]),'active Engineer');
    $act($admin,'assign',['assigned_to'=>$first['id']]);
    $deny(fn()=>$act($second,'start'),'permission');
    $deny(fn()=>$act($first,'assign',['assigned_to'=>$second['id']]),'permission');
    $deny(fn()=>ServiceTickets::transition($pdo,$admin,$ticket,1,'escalate',['note'=>'Stale action']),'Reload');
    $act($admin,'escalate',['note'=>'Contacted duty coordinator']);
    $act($first,'start');
    $firstResponse=$read()['first_response_at'];
    $assert($read()['status']==='In progress' && $firstResponse!==null,'acknowledgement records first response');
    $act($admin,'assign',['assigned_to'=>$second['id']]);
    $deny(fn()=>$act($first,'note',['note'=>'Prior assignee']),'permission');
    $act($second,'start');
    $assert($read()['first_response_at']===$firstResponse,'reassignment preserves first response');
    $deny(fn()=>$act($second,'resolve'),'required fields');
    $act($second,'note',['note'=>'Replaced cable']);
    $act($second,'resolve',['note'=>'Connectivity verified']);
    $deny(fn()=>$act($second,'close'),'permission');
    $act($admin,'close');
    $assert($read()['status']==='Closed' && $read()['resolved_at']!==null,'Admin closes a resolved ticket');
    $act($admin,'reopen',['note'=>'Customer reports recurring issue']);
    $assert($read()['status']==='Assigned' && $read()['resolved_at']===null,'reopen preserves dispatch and clears current resolution date');
    $query=$pdo->prepare('SELECT COUNT(*) FROM service_ticket_events WHERE ticket_id=?');
    $query->execute([$ticket]);
    $assert((int)$query->fetchColumn()===10,'ticket history retains successful dispatch and work actions');
    $query=$pdo->prepare('SELECT COUNT(*) FROM notifications WHERE link=?');
    $query->execute(['service-tickets.php?id='.$ticket]);
    $assert((int)$query->fetchColumn()===4,'dispatch, escalation and reopen notify the assignee');
    $assert(ServiceTickets::targetState('2026-01-01 10:00:00',null,'2026-01-01 10:00:01')==='Overdue'
        && ServiceTickets::targetState('2026-01-01 10:00:00','2026-01-01 10:00:00','2026-01-01 10:05:00')==='Met','deadline statuses use recorded timestamps');
    $assert(!Authorization::allows($pdo,$sales,'operations.tickets.view',$read()),'Sales has no ticket access');
    foreach (['finance.recognition.view','finance.expenses.view','procurement.vendor_payments.record','procurement.supplier_quotes.view','sales.profit.view','sales.quotations.view'] as $permission) {
        if ($permission==='finance.expenses.view') {
            $assert(Authorization::scope($pdo,$first['id'],$permission)==='own','existing employee expense access remains limited to own records');
            continue;
        }
        $assert(!Authorization::allows($pdo,$first,$permission),$permission.' stays restricted for Engineers');
    }
} finally {
    $pdo->rollBack();
    Authorization::clearCache();
}
$assert((int)$pdo->query('SELECT COUNT(*) FROM service_tickets')->fetchColumn()===$baseline,'test leaves no service tickets');
