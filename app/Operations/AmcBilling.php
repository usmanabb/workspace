<?php
declare(strict_types=1);

final class AmcBilling
{
    public static function periods(string $start,string $end,int $cadence): array
    {
        if (!in_array($cadence,[1,3,12],true) || $end<$start) { throw new DomainException('Choose a supported billing cadence.'); }
        $anchor=new DateTimeImmutable($start);
        $month=$anchor->modify('first day of this month');
        $day=(int)$anchor->format('j');
        $periods=[];
        for ($n=1,$from=$start;$from<=$end;$n++) {
            if ($n>600) { throw new DomainException('The term is too long for one billing schedule.'); }
            $nextMonth=$month->modify('+'.($n*$cadence).' months');
            $next=$nextMonth->setDate((int)$nextMonth->format('Y'),(int)$nextMonth->format('n'),min($day,(int)$nextMonth->format('t')));
            $periods[]=[$from,min($end,$next->modify('-1 day')->format('Y-m-d'))];
            $from=$next->format('Y-m-d');
        }
        return $periods;
    }

    public static function schedule(PDO $pdo,array $user,int $termId,int $cadence): void
    {
        self::requireScope($pdo,$user,'operations.amc.manage');
        $term=self::term($pdo,$termId);
        self::confirmed($term);
        $query=$pdo->prepare('SELECT contract_id FROM amc_subscriptions WHERE contract_id=? FOR UPDATE');
        $query->execute([$termId]);
        if ($query->fetchColumn()) { throw new DomainException('A schedule already exists for this term.'); }
        $periods=self::periods($term['starts_on'],$term['ends_on'],$cadence);
        $now=date('Y-m-d H:i:s');
        $pdo->prepare('INSERT INTO amc_subscriptions(contract_id,cadence_months,created_by,created_at) VALUES(?,?,?,?)')
            ->execute([$termId,$cadence,$user['id'],$now]);
        $query=$pdo->prepare("INSERT INTO amc_billing_items(contract_id,kind,period_no,starts_on,ends_on,created_by,created_at)
            VALUES(?,'Subscription',?,?,?,?,?)");
        foreach ($periods as $index=>[$from,$through]) { $query->execute([$termId,$index+1,$from,$through,$user['id'],$now]); }
    }

    public static function queueOverage(PDO $pdo,array $user,int $termId,array $data): int
    {
        self::requireScope($pdo,$user,'operations.amc.manage');
        $term=self::term($pdo,$termId);
        self::confirmed($term);
        $visitId=(int)($data['visit_id']??0);
        $query=$pdo->prepare("SELECT v.started_at,v.ended_at,t.organization_id,(v.pdf_blob IS NOT NULL AND v.pdf_sha256<>'') AS completed
            FROM service_visits v JOIN service_tickets t ON t.id=v.ticket_id WHERE v.id=? FOR UPDATE");
        $query->execute([$visitId]);
        $visit=$query->fetch();
        if (!$visit || !$visit['completed'] || (int)$visit['organization_id']!==(int)$term['organization_id']
            || substr($visit['started_at'],0,10)<$term['starts_on'] || substr($visit['ended_at'],0,10)>$term['ends_on']) {
            throw new DomainException('Select a completed visit for the same customer within the term.');
        }
        $basis=$data['basis']??'';
        if (!in_array($basis,['Allowance exhausted','Outside scope'],true)) { throw new DomainException('Select a billing basis.'); }
        $evidence=self::required($data['evidence']??'','the coverage decision and visit evidence');
        $authority=self::required($data['authorization']??'','the customer authorization reference');
        $query=$pdo->prepare('SELECT id FROM amc_visit_usage WHERE visit_id=? AND active_slot=1 FOR UPDATE');
        $query->execute([$visitId]);
        if ($query->fetchColumn()) { throw new DomainException('Reverse included usage before adding this visit to overage review.'); }
        $query=$pdo->prepare('SELECT item_id FROM amc_overage_visits WHERE visit_id=? AND active_slot=1 FOR UPDATE');
        $query->execute([$visitId]);
        if ($query->fetchColumn()) { throw new DomainException('This visit already has an active overage entry.'); }
        if ($basis==='Allowance exhausted') {
            self::requireExhaustedAllowance($pdo,$term);
        }
        $pdo->prepare("INSERT INTO amc_billing_items(contract_id,kind,created_by,created_at) VALUES(?,'Overage',?,?)")
            ->execute([$termId,$user['id'],date('Y-m-d H:i:s')]);
        $id=(int)$pdo->lastInsertId();
        $pdo->prepare('INSERT INTO amc_overage_visits(item_id,visit_id,billing_basis,evidence_note,customer_authorization) VALUES(?,?,?,?,?)')
            ->execute([$id,$visitId,$basis,$evidence,$authority]);
        return $id;
    }

    public static function draft(PDO $pdo,array $user,int $termId,int $itemId,array $data): int
    {
        self::requireScope($pdo,$user,'finance.amc.prepare');
        if (Authorization::scope($pdo,(int)$user['id'],'finance.invoices.create')!=='all') {
            throw new DomainException('Finance invoice preparation access is required.');
        }
        $term=self::term($pdo,$termId);
        self::confirmed($term);
        $item=self::item($pdo,$termId,$itemId);
        if ($item['starts_on'] && $item['starts_on']>date('Y-m-d')) {
            throw new DomainException('This period is not due for advance billing yet.');
        }
        $previous=self::latestInvoice($pdo,$itemId);
        if ($previous && !in_array($previous['status'],['Abandoned','Credited'],true)) { return (int)$previous['id']; }
        if ($item['kind']==='Overage') {
            $query=$pdo->prepare('SELECT billing_basis FROM amc_overage_visits WHERE item_id=? AND active_slot=1 FOR UPDATE');
            $query->execute([$itemId]);
            $basis=$query->fetchColumn();
            if (!$basis) { throw new DomainException('The overage classification is no longer active.'); }
            if ($basis==='Allowance exhausted') { self::requireExhaustedAllowance($pdo,$term); }
        }
        $approval=self::required($data['approval_reference']??'','the approved line mapping and tax review reference');
        $orderId=(int)($data['order_id']??0);
        $line=(int)($data['line_no']??0);
        if ($item['source_order_id'] && ((int)$item['source_order_id']!==$orderId || (int)$item['source_line_no']!==$line)) {
            throw new DomainException('Replacement drafts must retain the approved source line.');
        }
        $query=$pdo->prepare('SELECT * FROM sales_orders WHERE id=? FOR UPDATE');
        $query->execute([$orderId]);
        $order=$query->fetch();
        $query=$pdo->prepare('SELECT legacy_customer_id FROM crm_organizations WHERE id=? FOR UPDATE');
        $query->execute([$term['organization_id']]);
        $legacy=(int)$query->fetchColumn();
        $snapshot=$order?json_decode($order['snapshot_json'],true,512,JSON_THROW_ON_ERROR):[];
        if (!$order || !$legacy || (int)($snapshot['quotation']['customer_id']??0)!==$legacy
            || !in_array($order['status'],['Confirmed','In Progress','Completed'],true)) {
            throw new DomainException('Select an eligible sales order whose accepted quotation identifies the same customer.');
        }
        $lineItem=$line>0?($snapshot['quotation']['items'][$line-1]??null):null;
        if (!$lineItem || Decimal::compare((string)$lineItem['qty'],'0',3)<=0 || Decimal::compare((string)$lineItem['price'],'0',6)<=0) {
            throw new DomainException('Select the dedicated positive-value service line for this item.');
        }
        $query=$pdo->prepare('SELECT id FROM amc_billing_items WHERE source_order_id=? AND source_line_no=? AND active_slot=1 AND id<>? FOR UPDATE');
        $query->execute([$orderId,$line,$itemId]);
        if ($query->fetchColumn()) { throw new DomainException('This order line is already assigned to another billing item.'); }
        $pdo->prepare('UPDATE amc_billing_items SET source_order_id=?,source_line_no=? WHERE id=?')->execute([$orderId,$line,$itemId]);
        $invoice=CustomerInvoiceService::create($pdo,$orderId,[$line=>(string)$lineItem['qty']],[
            'invoice_type'=>$item['kind']==='Subscription'?'Advance':'Progress',
            'supply_date'=>$data['supply_date']??'','due_date'=>$data['due_date']??'',
        ],(int)$user['id'],$itemId);
        $pdo->prepare('INSERT INTO amc_billing_invoices(item_id,invoice_id,approval_reference,prepared_by,prepared_at) VALUES(?,?,?,?,?)')
            ->execute([$itemId,$invoice,$approval,$user['id'],date('Y-m-d H:i:s')]);
        return $invoice;
    }

    public static function releaseOverage(PDO $pdo,array $user,int $termId,int $itemId,mixed $reason): void
    {
        self::requireScope($pdo,$user,'finance.amc.prepare');
        self::term($pdo,$termId);
        $item=self::item($pdo,$termId,$itemId);
        if ($item['kind']!=='Overage') { throw new DomainException('Only overage entries can be released.'); }
        $invoice=self::latestInvoice($pdo,$itemId);
        if ($invoice && !in_array($invoice['status'],['Abandoned','Credited'],true)) {
            throw new DomainException('Review and abandon or credit the linked invoice before releasing this visit.');
        }
        $reason=self::required($reason,'a release reason');
        $pdo->prepare('UPDATE amc_overage_visits SET active_slot=NULL WHERE item_id=?')->execute([$itemId]);
        $pdo->prepare('UPDATE amc_billing_items SET active_slot=NULL,release_reason=?,released_by=?,released_at=? WHERE id=?')
            ->execute([$reason,$user['id'],date('Y-m-d H:i:s'),$itemId]);
    }

    private static function latestInvoice(PDO $pdo,int $item): ?array
    {
        $query=$pdo->prepare('SELECT i.id,i.status FROM amc_billing_invoices b JOIN customer_invoices i ON i.id=b.invoice_id
            WHERE b.item_id=? ORDER BY b.id DESC LIMIT 1 FOR UPDATE');
        $query->execute([$item]);
        return $query->fetch()?:null;
    }

    private static function term(PDO $pdo,int $id): array
    {
        $query=$pdo->prepare('SELECT * FROM amc_contracts WHERE id=? FOR UPDATE');
        $query->execute([$id]);
        return $query->fetch()?:throw new DomainException('AMC term not found.');
    }

    private static function item(PDO $pdo,int $term,int $id): array
    {
        $query=$pdo->prepare('SELECT * FROM amc_billing_items WHERE id=? AND contract_id=? AND active_slot=1 FOR UPDATE');
        $query->execute([$id,$term]);
        return $query->fetch()?:throw new DomainException('Active billing item not found for this term.');
    }

    private static function confirmed(array $term): void
    {
        if ($term['status']!=='Confirmed') { throw new DomainException('This action requires a confirmed AMC term.'); }
    }

    private static function requireExhaustedAllowance(PDO $pdo,array $term): void
    {
        $query=$pdo->prepare('SELECT COUNT(*) FROM amc_visit_usage WHERE contract_id=? AND active_slot=1 FOR UPDATE');
        $query->execute([$term['id']]);
        if ($term['included_visits']===null || (int)$query->fetchColumn()<(int)$term['included_visits']) {
            throw new DomainException('The term does not have a confirmed exhausted allowance.');
        }
    }

    private static function requireScope(PDO $pdo,array $user,string $permission): void
    {
        if (Authorization::scope($pdo,(int)$user['id'],$permission)!=='all') { throw new DomainException('This AMC billing action requires a different role.'); }
        if (!$pdo->inTransaction()) { throw new LogicException('AMC billing changes require a transaction.'); }
    }

    private static function required(mixed $value,string $label): string
    {
        $value=is_string($value)?trim($value):'';
        if ($value==='' || mb_strlen($value)>500) { throw new DomainException('Enter '.$label.' within 500 characters.'); }
        return $value;
    }
}
