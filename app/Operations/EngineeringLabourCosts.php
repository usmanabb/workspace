<?php
declare(strict_types=1);

final class EngineeringLabourCosts
{
    public static function addRate(PDO $pdo,array $actor,array $data): int
    {
        self::requireManager($pdo,$actor);
        $engineer=(int)($data['engineer_id']??0);
        self::lockEngineer($pdo,$engineer);
        $query=$pdo->prepare("SELECT 1 FROM user_roles ur JOIN roles r ON r.id=ur.role_id
            WHERE ur.user_id=? AND r.role_key='engineer' AND r.active=1
            UNION ALL SELECT 1 FROM service_visits WHERE recorded_by=? LIMIT 1");
        $query->execute([$engineer,$engineer]);
        if (!$query->fetchColumn()) { throw new DomainException('Choose an Engineer with a role or recorded visit.'); }
        $effective=$data['effective_date']??'';
        $date=is_string($effective)?DateTimeImmutable::createFromFormat('!Y-m-d',$effective):false;
        if (!$date || $date->format('Y-m-d')!==$effective || $effective<'1000-01-01') {
            throw new DomainException('Enter a valid effective date.');
        }
        $rate=$data['hourly_aed']??'';
        if (!is_string($rate) || !preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D',$rate) || Decimal::compare($rate,'0',2)<=0) {
            throw new DomainException('Enter a positive AED hourly rate with up to two decimal places.');
        }
        $reason=self::reason($data['reason']??'');
        $query=$pdo->prepare('INSERT INTO engineering_labour_rates(engineer_id,effective_date,hourly_aed,reason,created_by,created_at)
            VALUES(?,?,?,?,?,?)');
        $query->execute([$engineer,$effective,Decimal::normalize($rate,2),$reason,$actor['id'],date('Y-m-d H:i:s')]);
        return (int)$pdo->lastInsertId();
    }

    public static function record(PDO $pdo,array $actor,int $visitId,?int $expectedRateId=null): int
    {
        self::requireManager($pdo,$actor);
        $query=$pdo->prepare('SELECT id,recorded_by,started_at,ended_at FROM service_visits WHERE id=?');
        $query->execute([$visitId]);
        $visit=$query->fetch();
        if (!$visit) { throw new DomainException('The visit is unavailable.'); }
        $engineer=(int)$visit['recorded_by'];
        self::lockEngineer($pdo,$engineer);
        $query=$pdo->prepare('SELECT id FROM engineering_visit_costs WHERE visit_id=? AND active_slot=1 FOR UPDATE');
        $query->execute([$visitId]);
        if ($existing=$query->fetchColumn()) { return (int)$existing; }
        $query=$pdo->prepare('SELECT visit_id FROM engineering_visit_costs
            WHERE engineer_id=? AND active_slot=1 AND started_at<? AND ended_at>? LIMIT 1 FOR UPDATE');
        $query->execute([$engineer,$visit['ended_at'],$visit['started_at']]);
        if ($overlap=$query->fetchColumn()) {
            throw new DomainException('Recorded labour overlaps visit #'.$overlap.'. Review the visit times before costing.');
        }
        $query=$pdo->prepare('SELECT id,hourly_aed FROM engineering_labour_rates WHERE engineer_id=? AND effective_date<=?
            ORDER BY effective_date DESC,id DESC LIMIT 1 FOR UPDATE');
        $query->execute([$engineer,substr($visit['started_at'],0,10)]);
        $rate=$query->fetch();
        if (!$rate) { throw new DomainException('No hourly rate is effective on the visit start date.'); }
        if ($expectedRateId!==null && (int)$rate['id']!==$expectedRateId) {
            throw new DomainException('The applicable rate changed. Reload the visit before recording its cost.');
        }
        $elapsed=(new DateTimeImmutable($visit['ended_at']))->getTimestamp()-(new DateTimeImmutable($visit['started_at']))->getTimestamp();
        if ($elapsed<=0 || $elapsed%60!==0) { throw new DomainException('The visit duration is invalid.'); }
        $minutes=intdiv($elapsed,60);
        $amount=Decimal::divide(Decimal::multiply($rate['hourly_aed'],$minutes,2),'60',2);
        if (Decimal::compare($amount,'9999999999999.99',2)>0) { throw new DomainException('The visit cost exceeds the supported amount.'); }
        $query=$pdo->prepare('INSERT INTO engineering_visit_costs(visit_id,engineer_id,rate_id,started_at,ended_at,minutes,hourly_aed,cost_aed,created_by,created_at)
            VALUES(?,?,?,?,?,?,?,?,?,?)');
        $query->execute([$visitId,$engineer,$rate['id'],$visit['started_at'],$visit['ended_at'],$minutes,$rate['hourly_aed'],$amount,$actor['id'],date('Y-m-d H:i:s')]);
        return (int)$pdo->lastInsertId();
    }

    public static function reverse(PDO $pdo,array $actor,int $id,mixed $value): void
    {
        self::requireManager($pdo,$actor);
        $reason=self::reason($value);
        $query=$pdo->prepare('SELECT engineer_id FROM engineering_visit_costs WHERE id=?');
        $query->execute([$id]);
        $engineer=(int)$query->fetchColumn();
        if (!$engineer) { throw new DomainException('The cost entry is unavailable.'); }
        self::lockEngineer($pdo,$engineer);
        $query=$pdo->prepare('UPDATE engineering_visit_costs SET active_slot=NULL,reversed_by=?,reversed_at=?,reversal_reason=? WHERE id=? AND active_slot=1');
        $query->execute([$actor['id'],date('Y-m-d H:i:s'),$reason,$id]);
        if (!$query->rowCount()) { throw new DomainException('The cost entry has already been reversed.'); }
    }

    private static function requireManager(PDO $pdo,array $actor): void
    {
        if (Authorization::scope($pdo,(int)$actor['id'],'finance.labour.manage')!=='all') {
            throw new DomainException('Finance labour-costing permission is required.');
        }
        if (!$pdo->inTransaction()) { throw new LogicException('Labour costing changes require a transaction.'); }
    }

    private static function lockEngineer(PDO $pdo,int $id): void
    {
        // Serialize entries for this Engineer even when there are currently no rates or cost rows.
        $query=$pdo->prepare('SELECT id FROM auth_users WHERE id=? FOR UPDATE');
        $query->execute([$id]);
        if (!$query->fetchColumn()) { throw new DomainException('Choose a valid Engineer.'); }
    }

    private static function reason(mixed $value): string
    {
        $note=is_string($value)?trim($value):'';
        if ($note==='' || mb_strlen($note)>500) { throw new DomainException('Enter a reason of up to 500 characters.'); }
        return $note;
    }
}
