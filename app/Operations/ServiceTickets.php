<?php
declare(strict_types=1);
require_once __DIR__.'/ServiceSla.php';

final class ServiceTickets
{
    public const PRIORITIES=['Low','Normal','High','Urgent'];
    public const STATES=['New','Assigned','In progress','Resolved','Closed'];
    private const ACTION_PERMISSION=[
        'assign'=>'assign','escalate'=>'assign','start'=>'work','resolve'=>'work',
        'note'=>'work','close'=>'close','reopen'=>'close',
    ];

    public static function create(PDO $pdo,array $user,array $data): int
    {
        self::requirePermission($pdo,$user,'create');
        $organization=(int)($data['organization_id']??0);
        $query=$pdo->prepare('SELECT id,created_by,account_manager_id,team_id FROM crm_organizations WHERE id=?');
        $query->execute([$organization]);
        $org=$query->fetch();
        if (!$org || !Authorization::allows($pdo,$user,'crm.organizations.view',$org)) {
            throw new DomainException('Select a permitted organisation.');
        }
        $title=self::text($data['title']??'',200,true);
        $description=self::text($data['description']??'',5000,true);
        $site=self::text($data['site']??'',255,false);
        $contact=self::text($data['contact']??'',200,false);
        $priority=$data['priority']??'Normal';
        if (!in_array($priority,self::PRIORITIES,true)) {
            throw new DomainException('Select a valid priority.');
        }
        $response=self::target($data['response_due_at']??'');
        $resolution=self::target($data['resolution_due_at']??'');
        if ($response && $resolution && $resolution<$response) {
            throw new DomainException('The resolution target must be on or after the response target.');
        }
        $query=$pdo->prepare('INSERT INTO service_tickets
            (organization_id,title,description,site,contact,priority,created_by,response_due_at,resolution_due_at,created_at,updated_at)
            VALUES(?,?,?,?,?,?,?,?,?,?,?)');
        $now=date('Y-m-d H:i:s');
        $query->execute([$organization,$title,$description,$site,$contact,$priority,$user['id'],$response,$resolution,$now,$now]);
        $id=(int)$pdo->lastInsertId();
        self::event($pdo,$id,'created',null,'New',null,null,'',(int)$user['id']);
        return $id;
    }

    public static function transition(PDO $pdo,array $user,int $id,int $version,string $action,array $data): void
    {
        $query=$pdo->prepare('SELECT * FROM service_tickets WHERE id=? FOR UPDATE');
        $query->execute([$id]);
        $ticket=$query->fetch();
        if (!$ticket || !isset(self::ACTION_PERMISSION[$action])) {
            throw new DomainException('Invalid ticket or action.');
        }
        self::requirePermission($pdo,$user,'view',$ticket);
        self::requirePermission($pdo,$user,self::ACTION_PERMISSION[$action],$ticket);
        if ((int)$ticket['version']!==$version) {
            throw new DomainException('This ticket changed. Reload it before submitting again.');
        }
        $from=$ticket['status'];
        $status=$from;
        $previous=$ticket['assigned_to']===null?null:(int)$ticket['assigned_to'];
        $assignee=$previous;
        $first=$ticket['first_response_at'];
        $resolved=$ticket['resolved_at'];
        $notify=false;
        $note=self::text($data['note']??'',2000,in_array($action,['resolve','note','reopen','escalate'],true));
        $now=date('Y-m-d H:i:s');
        switch ($action) {
            case 'assign':
                self::assertState($from,['New','Assigned','In progress']);
                $assignee=(int)($data['assigned_to']??0);
                if (!$assignee || !self::isActiveEngineer($pdo,$assignee)) {
                    throw new DomainException('Select an active Engineer.');
                }
                if ($assignee===$previous) {
                    throw new DomainException('This Engineer is already assigned.');
                }
                $status='Assigned';
                $notify=true;
                break;
            case 'start':
                self::assertState($from,['Assigned']);
                $status='In progress';
                $first??=$now;
                break;
            case 'resolve':
                self::assertState($from,['In progress']);
                $status='Resolved';
                $resolved=$now;
                break;
            case 'close':
                self::assertState($from,['Resolved']);
                $status='Closed';
                break;
            case 'reopen':
                self::assertState($from,['Resolved','Closed']);
                $assignee=$assignee && self::isActiveEngineer($pdo,$assignee)?$assignee:null;
                $status=$assignee?'Assigned':'New';
                $resolved=null;
                $notify=(bool)$assignee;
                break;
            case 'escalate':
                self::assertState($from,['New','Assigned','In progress']);
                $notify=(bool)$assignee;
                break;
            case 'note':
                self::assertState($from,['Assigned','In progress','Resolved']);
                break;
        }
        ServiceSla::onTransition($pdo,$ticket,$action,$now,(int)$user['id']);
        $pdo->prepare('UPDATE service_tickets SET status=?,assigned_to=?,first_response_at=?,resolved_at=?,updated_at=?,version=version+1 WHERE id=?')
            ->execute([$status,$assignee,$first,$resolved,$now,$id]);
        self::event($pdo,$id,$action,$from,$status,$previous,$assignee,$note,(int)$user['id']);
        if ($notify) {
            Notifications::create($pdo,$assignee,'ticket.'.$action,'Service ticket #'.$id.' needs review','Open the ticket for the current assignment and status.','service-tickets.php?id='.$id);
        }
    }

    public static function targetState(?string $due,?string $actual,string $now): string
    {
        if (!$due) { return 'No target'; }
        if ($actual) { return $actual<=$due?'Met':'Missed'; }
        return $now>$due?'Overdue':'Pending';
    }

    private static function requirePermission(PDO $pdo,array $user,string $action,?array $ticket=null): void
    {
        if (!Authorization::allows($pdo,$user,'operations.tickets.'.$action,$ticket)) {
            throw new DomainException('You do not have permission for this ticket action.');
        }
    }

    private static function isActiveEngineer(PDO $pdo,int $id): bool
    {
        $query=$pdo->prepare("SELECT 1 FROM auth_users u JOIN user_roles ur ON ur.user_id=u.id JOIN roles r ON r.id=ur.role_id
            WHERE u.id=? AND u.active=1 AND r.role_key='engineer' AND r.active=1");
        $query->execute([$id]);
        return (bool)$query->fetchColumn();
    }

    private static function assertState(string $status,array $allowed): void
    {
        if (!in_array($status,$allowed,true)) { throw new DomainException('This action is unavailable in the current ticket status.'); }
    }

    private static function text(mixed $input,int $max,bool $required): string
    {
        if (!is_string($input)) { throw new DomainException('Enter a text value.'); }
        $value=trim($input);
        if (($required && $value==='') || mb_strlen($value)>$max) {
            throw new DomainException('Complete the required fields within their length limits.');
        }
        return $value;
    }

    private static function target(mixed $input): ?string
    {
        if ($input==='') { return null; }
        if (!is_string($input)) { throw new DomainException('Enter a valid target date and time.'); }
        $date=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$input);
        if (!$date || $date->format('Y-m-d\TH:i')!==$input) {
            throw new DomainException('Enter a valid target date and time.');
        }
        return $date->format('Y-m-d H:i:s');
    }

    private static function event(PDO $pdo,int $id,string $action,?string $from,string $status,?int $previous,?int $assignee,string $note,int $actor): void
    {
        $pdo->prepare('INSERT INTO service_ticket_events(ticket_id,action_key,from_status,to_status,assignee_before,assignee_after,note,actor_id,recorded_at) VALUES(?,?,?,?,?,?,?,?,?)')
            ->execute([$id,$action,$from,$status,$previous,$assignee,$note,$actor,date('Y-m-d H:i:s')]);
    }
}
