<?php
declare(strict_types=1);

final class ProfitRecognitionService
{
    public const BILL_STATES = ['Posted', 'Part-paid', 'Paid'];
    public const INVOICE_STATES = ['Issued', 'Part-paid', 'Paid'];

    public static function prepare(PDO $pdo, int $invoiceId, array $selection, array $data, array $document, int $actor): int
    {
        $date = (string)($data['recognized_date'] ?? '');
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if (!$parsed || $parsed->format('Y-m-d') !== $date || $date > date('Y-m-d')) {
            throw new DomainException('Enter a valid transfer date through today.');
        }
        $reference = self::requiredText($data['reference'] ?? '', 255);
        $rationale = self::requiredText($data['rationale'] ?? '', 2000);
        $pdf = (string)($document['content'] ?? '');
        if (!str_starts_with($pdf, '%PDF-') || strlen($pdf)>10485760) {
            throw new DomainException('Attach PDF transfer evidence of up to 10 MB.');
        }
        $invoice = self::invoice($pdo, $invoiceId, true);
        self::assertInvoice($invoice);
        $keys = array_unique($selection, SORT_STRING);
        sort($keys, SORT_STRING);
        if (!$keys || count($keys)>50) {
            throw new DomainException('Select between 1 and 50 documented direct costs.');
        }
        $cost = '0.00';
        $sources = [];
        foreach ($keys as $key) {
            if (!is_string($key) || !preg_match('/^(bill|expense):([1-9][0-9]{0,17})$/D', $key, $parts)) {
                throw new DomainException('Invalid direct-cost selection.');
            }
            $source = self::cost($pdo, $parts[1], (int)$parts[2], true);
            $sources[] = [$parts[1], $parts[2], $source['reference'], $source['amount']];
            $cost = Decimal::add($cost, $source['amount'], 2);
        }
        $query = $pdo->prepare("INSERT INTO profit_recognitions
            (invoice_id,recognized_date,evidence_reference,rationale,evidence_sha256,evidence_pdf,revenue_aed,direct_cost_aed,created_by)
            VALUES(?,?,?,?,?,?,?,?,?)");
        $query->execute([$invoiceId,$date,$reference,$rationale,hash('sha256',$pdf),$pdf,$invoice['net_aed'],$cost,$actor]);
        $id = (int)$pdo->lastInsertId();
        $query = $pdo->prepare('INSERT INTO profit_recognition_costs(recognition_id,source_kind,source_id,source_reference,amount_aed) VALUES(?,?,?,?,?)');
        foreach ($sources as $source) {
            $query->execute([$id,...$source]);
        }
        self::event($pdo, $id, 'submitted', $actor, $rationale);
        return $id;
    }

    public static function transition(PDO $pdo, int $id, string $action, string $note, int $actor): void
    {
        $query=$pdo->prepare('SELECT id,invoice_id,status,created_by,revenue_aed,direct_cost_aed FROM profit_recognitions WHERE id=? FOR UPDATE');
        $query->execute([$id]);
        $record=$query->fetch();
        if (!$record) {
            throw new DomainException('Recognition record was not found.');
        }
        $status=$record['status'];
        $release=false;
        switch ($action) {
            case 'approve':
                if ($status!=='Submitted' || (int)$record['created_by']===$actor) {
                    throw new DomainException('A different reviewer must approve a submitted entry.');
                }
                $issues=self::issues($pdo,$record,true);
                if ($issues) {
                    throw new DomainException(implode(' ', $issues));
                }
                $next='Recognized';
                break;
            case 'reject':
                if ($status!=='Submitted' || (int)$record['created_by']===$actor) {
                    throw new DomainException('A different reviewer must return a submitted entry.');
                }
                $note=self::requiredText($note,2000);
                $next='Returned';
                $release=true;
                break;
            case 'request_reversal':
                if ($status!=='Recognized') {
                    throw new DomainException('Only a recognized entry can be submitted for reversal.');
                }
                $note=self::requiredText($note,2000);
                $next='Reversal requested';
                break;
            case 'approve_reversal':
            case 'decline_reversal':
                $query=$pdo->prepare("SELECT actor_id FROM profit_recognition_events WHERE recognition_id=? AND action_key='request_reversal' ORDER BY id DESC LIMIT 1");
                $query->execute([$id]);
                if ($status!=='Reversal requested' || (int)$query->fetchColumn()===$actor) {
                    throw new DomainException('A different reviewer must decide a requested reversal.');
                }
                $note=self::requiredText($note,2000);
                $release=$action==='approve_reversal';
                $next=$release?'Reversed':'Recognized';
                break;
            default:
                throw new DomainException('Unknown recognition action.');
        }
        $pdo->prepare('UPDATE profit_recognitions SET status=?,active_slot=? WHERE id=?')->execute([$next,$release?null:1,$id]);
        if ($release) {
            $pdo->prepare('UPDATE profit_recognition_costs SET active_slot=NULL WHERE recognition_id=?')->execute([$id]);
        }
        self::event($pdo,$id,$action,$actor,mb_substr(trim($note),0,2000));
    }

    public static function issues(PDO $pdo, array $record, bool $lock=false): array
    {
        $issues=[];
        try {
            $invoice=self::invoice($pdo,(int)$record['invoice_id'],$lock);
            self::assertInvoice($invoice);
            if (Decimal::compare($invoice['net_aed'],$record['revenue_aed'],2)!==0) {
                $issues[]='Invoice net AED differs from the recorded revenue.';
            }
        } catch (DomainException $error) {
            $issues[]=$error->getMessage();
        }
        $total='0.00';
        $sources=self::sources($pdo,(int)$record['id']);
        foreach ($sources as $line) {
            $total=Decimal::add($total,$line['amount_aed'],2);
            try {
                $source=self::cost($pdo,$line['source_kind'],(int)$line['source_id'],$lock);
                if (Decimal::compare($source['amount'],$line['amount_aed'],2)!==0) {
                    $issues[]=$line['source_reference'].' has a different AED cost.';
                }
            } catch (DomainException $error) {
                $issues[]=$line['source_reference'].' '.$error->getMessage();
            }
        }
        if (!$sources || Decimal::compare($total,$record['direct_cost_aed'],2)!==0) {
            $issues[]='Direct costs do not reconcile to the saved sources.';
        }
        return $issues;
    }

    public static function sources(PDO $pdo, int $id): array
    {
        $query=$pdo->prepare('SELECT * FROM profit_recognition_costs WHERE recognition_id=? ORDER BY source_kind,source_id');
        $query->execute([$id]);
        return $query->fetchAll();
    }

    private static function invoice(PDO $pdo, int $id, bool $lock): array
    {
        $query=$pdo->prepare("SELECT i.*,o.status order_status FROM customer_invoices i JOIN sales_orders o ON o.id=i.order_id WHERE i.id=?".($lock?' FOR UPDATE':''));
        $query->execute([$id]);
        return $query->fetch() ?: throw new DomainException('Invoice was not found.');
    }

    private static function assertInvoice(array $invoice): void
    {
        if (!in_array($invoice['status'],self::INVOICE_STATES,true)) {
            throw new DomainException('Invoice is unissued, credited or otherwise ineligible.');
        }
        if ($invoice['invoice_type']!=='Final' || $invoice['order_status']!=='Completed') {
            throw new DomainException('This release requires a final invoice on a completed order.');
        }
    }

    private static function cost(PDO $pdo, string $kind, int $id, bool $lock): array
    {
        $sql=match($kind) {
            'bill'=>"SELECT b.bill_number reference,b.status,b.input_vat_treatment,b.tax_aed,b.net_aed,b.total_aed,
                EXISTS(SELECT 1 FROM vendor_credit_notes c WHERE c.source_bill_id=b.id AND c.status='Posted')
                OR EXISTS(SELECT 1 FROM vendor_credit_allocations a JOIN vendor_credit_notes c ON c.id=a.credit_id WHERE a.bill_id=b.id AND c.status='Posted') credited
                FROM vendor_bills b WHERE b.id=?",
            'expense'=>"SELECT e.expense_number reference,e.status,e.input_vat_treatment,e.tax_aed,e.net_aed,e.total_aed,
                EXISTS(SELECT 1 FROM finance_expense_credits c WHERE c.expense_id=e.id AND c.status='Posted') credited
                FROM finance_expenses e WHERE e.id=?",
            default=>throw new DomainException('Unknown cost type.'),
        };
        $query=$pdo->prepare($sql.($lock?' FOR UPDATE':''));
        $query->execute([$id]);
        $row=$query->fetch();
        $states=$kind==='bill'?self::BILL_STATES:['Posted'];
        if (!$row || !$row['reference'] || !in_array($row['status'],$states,true) || $row['credited']) {
            throw new DomainException('Cost is missing, unposted, credited or reversed.');
        }
        if (Decimal::compare($row['tax_aed'],'0',2)>0 && !in_array($row['input_vat_treatment'],['Recoverable','Blocked'],true)) {
            throw new DomainException('Cost requires completed VAT review.');
        }
        $row['amount']=$row['input_vat_treatment']==='Blocked'?$row['total_aed']:$row['net_aed'];
        return $row;
    }

    private static function requiredText(mixed $value, int $max): string
    {
        $text=is_string($value)?trim($value):'';
        if ($text==='' || mb_strlen($text)>$max) {
            throw new DomainException('Enter the required reference or reason within the field limit.');
        }
        return $text;
    }

    private static function event(PDO $pdo,int $id,string $action,int $actor,string $note): void
    {
        $pdo->prepare('INSERT INTO profit_recognition_events(recognition_id,action_key,actor_id,note) VALUES(?,?,?,?)')
            ->execute([$id,$action,$actor,$note]);
    }
}
