<?php
declare(strict_types=1);

final class AmcContracts
{
    public static function save(PDO $pdo,array $user,int $id,int $predecessor,array $data): int
    {
        self::requireManager($pdo,$user);
        $existing=$id?self::lock($pdo,$id):null;
        if ($existing && ($existing['status']!=='Draft' || (int)$existing['version']!==(int)($data['version']??0))) {
            throw new DomainException('Only a current draft can be edited. Reload the contract.');
        }
        $predecessor=$existing?(int)$existing['predecessor_id']:$predecessor;
        $prior=$predecessor?self::lock($pdo,$predecessor):null;
        if ($prior && $prior['status']!=='Confirmed') {
            throw new DomainException('Choose a confirmed predecessor for renewal.');
        }
        $org=(int)($existing['organization_id']??$prior['organization_id']??$data['organization_id']??0);
        $query=$pdo->prepare('SELECT id,created_by,account_manager_id,team_id FROM crm_organizations WHERE id=?');
        $query->execute([$org]);
        $organization=$query->fetch();
        if (!$organization || !Authorization::allows($pdo,$user,'crm.organizations.view',$organization)) {
            throw new DomainException('Choose a permitted organisation.');
        }
        $reference=self::text($data,'contract_reference',120,true);
        $title=self::text($data,'title',180,true);
        $start=self::date($data,'starts_on',true);
        $end=self::date($data,'ends_on',true);
        $review=self::date($data,'renewal_review_on',false);
        if ($end<$start || ($review && $review>$end) || ($prior && $start<=$prior['ends_on'])) {
            throw new DomainException('Check the term dates. Renewal must start after the predecessor ends, and the review date must be by the end date.');
        }
        $coverage=$data['coverage_type']??'';
        if (!in_array($coverage,['Organisation','Assets'],true)) { throw new DomainException('Choose a coverage type.'); }
        $services=self::text($data,'service_scope',4000,true);
        $visits=self::text($data,'included_visits',6);
        if ($visits!==''&&!ctype_digit($visits)) { throw new DomainException('Included visits must be a whole number.'); }
        $visits=$visits===''?null:(int)$visits;
        $assets=$data['assets']??[];
        if (!is_array($assets) || count($assets)>200) { throw new DomainException('Select up to 200 covered assets.'); }
        foreach ($assets as $asset) {
            if ((!is_string($asset)&&!is_int($asset)) || !ctype_digit((string)$asset) || (int)$asset<1) {
                throw new DomainException('Select valid covered assets.');
            }
        }
        $assets=array_unique(array_map('intval',$assets));
        if ($coverage==='Organisation') { $assets=[]; }
        if ($assets) {
            $marks=implode(',',array_fill(0,count($assets),'?'));
            $query=$pdo->prepare("SELECT COUNT(*) FROM customer_assets WHERE organization_id=? AND retired_at IS NULL AND id IN ($marks)");
            $query->execute([$org,...$assets]);
            if ((int)$query->fetchColumn()!==count($assets)) { throw new DomainException('Covered assets must be in service and belong to the same organisation.'); }
        }
        if ($id) {
            $pdo->prepare('UPDATE amc_contracts SET contract_reference=?,title=?,starts_on=?,ends_on=?,renewal_review_on=?,
                coverage_type=?,service_scope=?,included_visits=?,version=version+1 WHERE id=?')
                ->execute([$reference,$title,$start,$end,$review,$coverage,$services,$visits,$id]);
            $pdo->prepare('DELETE FROM amc_contract_assets WHERE contract_id=?')->execute([$id]);
        } else {
            $pdo->prepare('INSERT INTO amc_contracts(organization_id,contract_reference,title,starts_on,ends_on,renewal_review_on,coverage_type,
                service_scope,included_visits,predecessor_id,created_by,created_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)')
                ->execute([$org,$reference,$title,$start,$end,$review,$coverage,$services,$visits,$predecessor?:null,$user['id'],date('Y-m-d H:i:s')]);
            $id=(int)$pdo->lastInsertId();
        }
        $query=$pdo->prepare('INSERT INTO amc_contract_assets(contract_id,asset_id,organization_id) VALUES(?,?,?)');
        foreach ($assets as $asset) { $query->execute([$id,$asset,$org]); }
        self::event($pdo,$id,$existing?'updated':($prior?'renewal_draft':'created'),(int)$user['id'],'');
        return $id;
    }

    public static function change(PDO $pdo,array $user,int $id,int $version,string $action,array $data): void
    {
        self::requireManager($pdo,$user);
        $row=self::lock($pdo,$id);
        if ((int)$row['version']!==$version) { throw new DomainException('Reload the contract before submitting again.'); }
        $now=date('Y-m-d H:i:s');
        $note='';
        if ($action==='confirm' && $row['status']==='Draft') {
            if ($row['coverage_type']==='Assets') {
                $query=$pdo->prepare('SELECT a.id,a.retired_at FROM amc_contract_assets l JOIN customer_assets a ON a.id=l.asset_id
                    WHERE l.contract_id=? ORDER BY a.id FOR UPDATE');
                $query->execute([$id]);
                $assets=$query->fetchAll();
                if (!$assets || array_filter($assets,static fn($asset)=>$asset['retired_at']!==null)) {
                    throw new DomainException('Select in-service assets before confirming asset coverage.');
                }
            }
            if ($row['predecessor_id'] && self::lock($pdo,(int)$row['predecessor_id'])['status']!=='Confirmed') {
                throw new DomainException('The predecessor is no longer confirmed.');
            }
            $pdo->prepare("UPDATE amc_contracts SET status='Confirmed',confirmed_by=?,confirmed_at=?,version=version+1 WHERE id=?")
                ->execute([$user['id'],$now,$id]);
        } elseif ($action==='cancel' && ($row['status']==='Draft' || ($row['status']==='Confirmed' && $row['ends_on']>=date('Y-m-d')))) {
            $query=$pdo->prepare('SELECT id FROM amc_contracts WHERE predecessor_id=? AND successor_slot=1 FOR UPDATE');
            $query->execute([$id]);
            if ($query->fetchColumn()) { throw new DomainException('Cancel the linked renewal before cancelling its predecessor.'); }
            $note=self::text($data,'reason',500,true);
            $pdo->prepare("UPDATE amc_contracts SET status='Cancelled',successor_slot=NULL,cancelled_by=?,cancelled_at=?,cancellation_reason=?,version=version+1 WHERE id=?")
                ->execute([$user['id'],$now,$note,$id]);
        } else {
            throw new DomainException('That action is unavailable for this contract.');
        }
        self::event($pdo,$id,$action,(int)$user['id'],$note);
    }

    public static function status(array $row,string $today): string
    {
        if ($row['status']!=='Confirmed') { return $row['status']; }
        if ($today<$row['starts_on']) { return 'Scheduled'; }
        return $today>$row['ends_on']?'Expired':'Active';
    }

    public static function ticketCoverage(PDO $pdo,array $user,int $id): array
    {
        $query=$pdo->prepare('SELECT organization_id,created_by,assigned_to FROM service_tickets WHERE id=?');
        $query->execute([$id]);
        $ticket=$query->fetch();
        if (!$ticket || !Authorization::allows($pdo,$user,'operations.tickets.view',$ticket)) { return []; }
        return self::coverage($pdo,(int)$ticket['organization_id'],null);
    }

    public static function assetCoverage(PDO $pdo,array $user,int $id): array
    {
        [$scope,$args]=EngineeringProjects::assetScope($pdo,$user);
        $query=$pdo->prepare("SELECT organization_id FROM customer_assets a WHERE a.id=? AND a.retired_at IS NULL AND $scope");
        $query->execute([$id,...$args]);
        $org=$query->fetchColumn();
        return $org?self::coverage($pdo,(int)$org,$id):[];
    }

    private static function coverage(PDO $pdo,int $org,?int $asset): array
    {
        $sql="SELECT c.contract_reference,c.ends_on,c.service_scope FROM amc_contracts c
            WHERE c.organization_id=? AND c.status='Confirmed' AND c.starts_on<=? AND c.ends_on>=?
              AND (c.coverage_type='Organisation'".($asset?' OR EXISTS(SELECT 1 FROM amc_contract_assets l WHERE l.contract_id=c.id AND l.asset_id=?)':'').")
            ORDER BY c.ends_on,c.id";
        $today=date('Y-m-d');
        $query=$pdo->prepare($sql);
        $query->execute($asset?[$org,$today,$today,$asset]:[$org,$today,$today]);
        return $query->fetchAll();
    }

    private static function requireManager(PDO $pdo,array $user): void
    {
        if (Authorization::scope($pdo,(int)$user['id'],'operations.amc.manage')!=='all') {
            throw new DomainException('AMC administrator access is required.');
        }
        if (!$pdo->inTransaction()) { throw new LogicException('AMC changes require a transaction.'); }
    }

    private static function lock(PDO $pdo,int $id): array
    {
        $query=$pdo->prepare('SELECT * FROM amc_contracts WHERE id=? FOR UPDATE');
        $query->execute([$id]);
        return $query->fetch()?:throw new DomainException('The contract is unavailable.');
    }

    private static function text(array $data,string $key,int $limit,bool $required=false): string
    {
        $value=$data[$key]??'';
        if (!is_string($value) || mb_strlen(trim($value))>$limit || ($required && trim($value)==='')) {
            throw new DomainException('Complete the required contract fields within their length limits.');
        }
        return trim($value);
    }

    private static function date(array $data,string $key,bool $required): ?string
    {
        $value=self::text($data,$key,10,$required);
        if ($value==='') { return null; }
        $date=DateTimeImmutable::createFromFormat('!Y-m-d',$value);
        if (!$date || $date->format('Y-m-d')!==$value || $value<'1000-01-01') { throw new DomainException('Enter valid term dates.'); }
        return $value;
    }

    private static function event(PDO $pdo,int $id,string $action,int $actor,string $note): void
    {
        $pdo->prepare('INSERT INTO amc_contract_events(contract_id,action_key,note,actor_id,recorded_at) VALUES(?,?,?,?,?)')
            ->execute([$id,$action,$note,$actor,date('Y-m-d H:i:s')]);
    }
}
