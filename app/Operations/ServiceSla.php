<?php
declare(strict_types=1);

final class ServiceSla
{
    public static function configure(PDO $pdo,array $actor,int $termId,array $data): int
    {
        self::admin($pdo,$actor);
        $query=$pdo->prepare("SELECT id FROM amc_contracts WHERE id=? AND status='Confirmed' AND ends_on>=? FOR UPDATE");
        $query->execute([$termId,date('Y-m-d')]);
        if (!$query->fetchColumn()) { throw new DomainException('Choose a confirmed AMC term that has not ended.'); }
        $days=self::positiveIds($data['days']??[]);
        if (!$days || max($days)>7) { throw new DomainException('Choose at least one working day.'); }
        $start=$data['opens']??'';
        $end=$data['closes']??'';
        if (!is_string($start)||!is_string($end)||!preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D',$start)
            || !preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D',$end)||$start>=$end) {
            throw new DomainException('Choose one valid opening and closing time for the working days.');
        }
        $holidays=preg_split('/[\s,]+/',trim((string)($data['holidays']??'')),-1,PREG_SPLIT_NO_EMPTY);
        if (count($holidays)>366) { throw new DomainException('Enter up to 366 holiday dates.'); }
        foreach ($holidays as $holiday) {
            if (!preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D',$holiday,$parts)
                || !checkdate((int)$parts[2],(int)$parts[3],(int)$parts[1])) {
                throw new DomainException('Enter holiday dates as YYYY-MM-DD.');
            }
        }
        $targets=[];
        foreach (ServiceTickets::PRIORITIES as $priority) {
            $response=filter_var($data['response'][$priority]??null,FILTER_VALIDATE_INT);
            $resolution=filter_var($data['resolution'][$priority]??null,FILTER_VALIDATE_INT);
            if ($response<1 || $resolution<$response || $resolution>525600) {
                throw new DomainException('Enter positive business minutes for each priority, with resolution at least as long as acknowledgement.');
            }
            $targets[$priority]=[$response,$resolution];
        }
        $dispatch=self::positiveIds($data['dispatch']??[]);
        if (!$dispatch || count(array_intersect($dispatch,array_map('intval',array_column(self::dispatchers($pdo),'id'))))!==count($dispatch)) {
            throw new DomainException('Choose at least one active dispatch administrator.');
        }
        $policy=['days'=>$days,'opens'=>$start,'closes'=>$end,'holidays'=>array_values(array_unique($holidays)),'targets'=>$targets,'dispatch'=>$dispatch];
        $pdo->prepare('INSERT INTO service_sla_policies(contract_id,policy_json,created_by,created_at) VALUES(?,?,?,?)')
            ->execute([$termId,json_encode($policy,JSON_THROW_ON_ERROR),$actor['id'],date('Y-m-d H:i:s')]);
        return (int)$pdo->lastInsertId();
    }

    public static function dispatchers(PDO $pdo): array
    {
        return $pdo->query("SELECT DISTINCT u.id,u.display_name FROM auth_users u JOIN user_roles ur ON ur.user_id=u.id
            JOIN roles r ON r.id=ur.role_id WHERE u.active=1 AND r.role_key='admin' AND r.active=1 ORDER BY u.display_name")->fetchAll();
    }

    public static function control(PDO $pdo,array $actor,int $id,int $version,string $action,array $data): void
    {
        self::admin($pdo,$actor);
        $ticket=self::ticket($pdo,$id);
        if ((int)$ticket['version']!==$version || !in_array($ticket['status'],['New','Assigned','In progress'],true)) {
            throw new DomainException('Reload an open ticket before making an SLA change.');
        }
        $state=self::state($pdo,$id,true);
        $now=date('Y-m-d H:i:s');
        $note=trim((string)($data['note']??''));
        if ($action==='apply') {
            if ($state) { throw new DomainException('This ticket already has an applied SLA.'); }
            $query=$pdo->prepare("SELECT p.*,c.coverage_type,c.organization_id,c.starts_on,c.ends_on,c.status
                FROM service_sla_policies p JOIN amc_contracts c ON c.id=p.contract_id
                WHERE p.id=? AND p.id=(SELECT MAX(n.id) FROM service_sla_policies n WHERE n.contract_id=c.id) FOR UPDATE");
            $query->execute([(int)($data['policy_id']??0)]);
            $row=$query->fetch();
            $intake=substr($ticket['created_at'],0,10);
            if (!$row || $row['status']!=='Confirmed' || (int)$row['organization_id']!==(int)$ticket['organization_id']
                || $intake<$row['starts_on'] || substr($now,0,10)>$row['ends_on']) {
                throw new DomainException('Choose an effective policy for this ticket’s customer and intake date.');
            }
            $asset=null;
            if ($row['coverage_type']==='Assets') {
                $asset=(int)($data['asset_id']??0);
                $query=$pdo->prepare('SELECT a.id FROM amc_contract_assets l JOIN customer_assets a ON a.id=l.asset_id
                    WHERE l.contract_id=? AND l.asset_id=? AND a.retired_at IS NULL
                      AND (a.commissioned_date IS NULL OR a.commissioned_date<=?)');
                $query->execute([$row['contract_id'],$asset,$intake]);
                if (!$query->fetchColumn()) { throw new DomainException('Select an eligible covered asset.'); }
            }
            $policy=json_decode($row['policy_json'],true,512,JSON_THROW_ON_ERROR);
            [$ack,$resolve]=$policy['targets'][$ticket['priority']];
            $ackDue=self::add($ticket['created_at'],$ack*60,$policy);
            $resolveDue=self::add($ticket['created_at'],$resolve*60,$policy);
            $pdo->prepare('INSERT INTO service_sla_tickets(ticket_id,policy_id,asset_id,applied_by,applied_at,original_response_due,original_resolution_due)
                VALUES(?,?,?,?,?,?,?)')->execute([$id,$row['id'],$asset,$actor['id'],$now,$ackDue,$resolveDue]);
            $pdo->prepare('UPDATE service_tickets SET response_due_at=?,resolution_due_at=? WHERE id=?')->execute([$ackDue,$resolveDue,$id]);
            $note='Applied contract policy #'.$row['id'].' from ticket intake.';
        } else {
            if (!$state || $note==='' || mb_strlen($note)>500) { throw new DomainException('An applied SLA and a reason of up to 500 characters are required.'); }
            if ($action==='pause' && !$state['paused_at'] && $now<$ticket['resolution_due_at']) {
                $remaining=self::between($now,$ticket['resolution_due_at'],$state['policy']);
                $pdo->prepare('UPDATE service_sla_tickets SET paused_at=?,remaining_seconds=? WHERE ticket_id=?')->execute([$now,$remaining,$id]);
            } elseif ($action==='resume' && $state['paused_at']) {
                $due=self::add($now,(int)$state['remaining_seconds'],$state['policy']);
                $pdo->prepare('UPDATE service_sla_tickets SET paused_at=NULL,remaining_seconds=NULL WHERE ticket_id=?')->execute([$id]);
                $pdo->prepare('UPDATE service_tickets SET resolution_due_at=? WHERE id=?')->execute([$due,$id]);
            } else {
                throw new DomainException('This clock cannot be paused or resumed in its current state.');
            }
        }
        $pdo->prepare('UPDATE service_tickets SET version=version+1,updated_at=? WHERE id=?')->execute([$now,$id]);
        self::event($pdo,$ticket,'sla_'.$action,$note,(int)$actor['id'],$now);
    }

    public static function onTransition(PDO $pdo,array $ticket,string $action,string $now,int $actor): void
    {
        if (!in_array($action,['resolve','reopen'],true)) { return; }
        $state=self::state($pdo,(int)$ticket['id'],true);
        if (!$state) { return; }
        $id=(int)$ticket['id'];
        if ($action==='resolve') {
            if ($state['paused_at']) {
                $remaining=(int)$state['remaining_seconds'];
                $pdo->prepare('UPDATE service_tickets SET resolution_due_at=? WHERE id=?')
                    ->execute([self::add($now,$remaining,$state['policy']),$id]);
                self::event($pdo,$ticket,'sla_resume','Resolution ended the customer-wait pause.',$actor,$now);
            } else {
                $remaining=$now>$ticket['resolution_due_at']?null:self::between($now,$ticket['resolution_due_at'],$state['policy']);
            }
            $pdo->prepare('UPDATE service_sla_tickets SET paused_at=NULL,remaining_seconds=? WHERE ticket_id=?')->execute([$remaining,$id]);
        } elseif ($state['remaining_seconds']!==null) {
            $pdo->prepare('UPDATE service_tickets SET resolution_due_at=? WHERE id=?')
                ->execute([self::add($now,(int)$state['remaining_seconds'],$state['policy']),$id]);
            $pdo->prepare('UPDATE service_sla_tickets SET remaining_seconds=NULL WHERE ticket_id=?')->execute([$id]);
        }
    }

    public static function state(PDO $pdo,int $id,bool $lock=false): ?array
    {
        $query=$pdo->prepare('SELECT s.*,p.policy_json FROM service_sla_tickets s JOIN service_sla_policies p ON p.id=s.policy_id
            WHERE s.ticket_id=?'.($lock?' FOR UPDATE':''));
        $query->execute([$id]);
        $row=$query->fetch();
        if (!$row) { return null; }
        $row['policy']=json_decode($row['policy_json'],true,512,JSON_THROW_ON_ERROR);
        return $row;
    }

    public static function escalate(PDO $pdo,int $id,string $now): int
    {
        $ticket=self::ticket($pdo,$id);
        $state=self::state($pdo,$id,true);
        if (!$state) { return 0; }
        $sent=0;
        foreach (['acknowledgement'=>[$ticket['response_due_at'],$ticket['first_response_at'],false],
            'resolution'=>[$ticket['resolution_due_at'],$ticket['resolved_at'],(bool)$state['paused_at']]] as $target=>[$due,$actual,$paused]) {
            if (!$due || $paused || ($actual??$now)<=$due) { continue; }
            $query=$pdo->prepare('SELECT 1 FROM service_sla_alerts WHERE ticket_id=? AND target=? FOR UPDATE');
            $query->execute([$id,$target]);
            if ($query->fetchColumn()) { continue; }
            $recipients=array_intersect($state['policy']['dispatch'],array_map('intval',array_column(self::dispatchers($pdo),'id')));
            if ($ticket['assigned_to']) {
                $query=$pdo->prepare('SELECT id FROM auth_users WHERE id=? AND active=1');
                $query->execute([$ticket['assigned_to']]);
                if ($query->fetchColumn() && Authorization::allows($pdo,['id'=>$ticket['assigned_to']],'operations.tickets.view',$ticket)) {
                    $recipients[]=(int)$ticket['assigned_to'];
                }
            }
            $recipients=array_values(array_unique($recipients));
            foreach ($recipients as $recipient) {
                Notifications::create($pdo,$recipient,'ticket.sla','Missed '.$target.' target on ticket #'.$id,'Open the ticket to review its SLA status.','service-tickets.php?id='.$id);
            }
            $pdo->prepare('INSERT INTO service_sla_alerts(ticket_id,target,due_at,processed_at,recipients_json) VALUES(?,?,?,?,?)')
                ->execute([$id,$target,$due,$now,json_encode($recipients,JSON_THROW_ON_ERROR)]);
            $sent++;
        }
        return $sent;
    }

    public static function add(string $from,int $seconds,array $policy): string
    {
        $cursor=self::time($from);
        if ($seconds===0) { return $from; }
        for ($d=0;$d<3660;$d++) {
            $window=self::window($cursor,$policy);
            if ($window) {
                [$open,$close]=$window;
                $start=max($cursor->getTimestamp(),$open);
                $available=max(0,$close-$start);
                if ($available>=$seconds) { return $cursor->setTimestamp($start+$seconds)->format('Y-m-d H:i:s'); }
                $seconds-=$available;
            }
            $cursor=$cursor->modify('tomorrow');
        }
        throw new DomainException('This target exceeds the supported calendar horizon.');
    }

    public static function between(string $from,string $through,array $policy): int
    {
        $cursor=self::time($from);
        $end=self::time($through)->getTimestamp();
        $seconds=0;
        for ($d=0;$cursor->getTimestamp()<$end;$d++,$cursor=$cursor->modify('tomorrow')) {
            if ($d>=3660) { throw new DomainException('This interval exceeds the supported calendar horizon.'); }
            $window=self::window($cursor,$policy);
            if ($window) { $seconds+=max(0,min($end,$window[1])-max($cursor->getTimestamp(),$window[0])); }
        }
        return $seconds;
    }

    private static function window(DateTimeImmutable $day,array $policy): ?array
    {
        $date=$day->format('Y-m-d');
        if (!in_array((int)$day->format('N'),$policy['days'],true) || in_array($date,$policy['holidays'],true)) { return null; }
        return [self::time($date.' '.$policy['opens'])->getTimestamp(),self::time($date.' '.$policy['closes'])->getTimestamp()];
    }

    private static function time(string $value): DateTimeImmutable
    {
        return new DateTimeImmutable($value,new DateTimeZone('Asia/Dubai'));
    }

    private static function positiveIds(mixed $input): array
    {
        if (!is_array($input)) { throw new DomainException('Select valid list entries.'); }
        $ids=[];
        foreach ($input as $value) {
            $id=filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            if (!$id) { throw new DomainException('Select valid list entries.'); }
            $ids[]=$id;
        }
        return array_values(array_unique($ids));
    }

    private static function admin(PDO $pdo,array $actor): void
    {
        if (!$pdo->inTransaction() || Authorization::scope($pdo,(int)$actor['id'],'operations.amc.manage')!=='all'
            || Authorization::scope($pdo,(int)$actor['id'],'operations.tickets.assign')!=='all') {
            throw new DomainException('Dispatch administrator access is required.');
        }
    }

    private static function ticket(PDO $pdo,int $id): array
    {
        if (!$pdo->inTransaction()) { throw new LogicException('SLA changes require a transaction.'); }
        $query=$pdo->prepare('SELECT * FROM service_tickets WHERE id=? FOR UPDATE');
        $query->execute([$id]);
        return $query->fetch()?:throw new DomainException('Ticket not found.');
    }

    private static function event(PDO $pdo,array $ticket,string $key,string $note,int $actor,string $now): void
    {
        $pdo->prepare('INSERT INTO service_ticket_events(ticket_id,action_key,from_status,to_status,assignee_before,assignee_after,note,actor_id,recorded_at)
            VALUES(?,?,?,?,?,?,?,?,?)')->execute([$ticket['id'],$key,$ticket['status'],$ticket['status'],$ticket['assigned_to'],$ticket['assigned_to'],$note,$actor,$now]);
    }
}
