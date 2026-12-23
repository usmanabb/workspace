<?php
declare(strict_types=1);

final class CustomerInvoiceService
{
    public static function create(PDO $pdo,int $orderId,array $quantities,array $data,int $actor,?int $amcItemId=null): int
    {
        $q=$pdo->prepare('SELECT * FROM sales_orders WHERE id=? FOR UPDATE');$q->execute([$orderId]);$order=$q->fetch();if(!$order)throw new RuntimeException('Sales order not found.');if(!in_array($order['status'],['Confirmed','In Progress','Completed'],true))throw new RuntimeException('Invoices require a Confirmed, In Progress or Completed sales order.');$type=(string)($data['invoice_type']??'');if(!in_array($type,['Advance','Progress','Final'],true))throw new InvalidArgumentException('Invalid invoice type.');$supply=self::date($data['supply_date']??'','supply');$due=self::date($data['due_date']??'','due');if($due<$supply)throw new InvalidArgumentException('Due date cannot precede the date of supply.');$orderSnapshot=json_decode($order['snapshot_json'],true,512,JSON_THROW_ON_ERROR);$quote=$orderSnapshot['quotation'];$items=$quote['items']??[];$billed=self::reservedQuantities($pdo,$orderId);$currency=(string)$order['currency'];$rate=self::aedRate($pdo,$currency,$supply);$taxRate=Decimal::normalize((string)($quote['vat']??0),6);$tax=self::taxCode($pdo,$taxRate,$supply);$subtotal='0.00';foreach($items as $item)$subtotal=Decimal::add($subtotal,Decimal::multiply((string)$item['qty'],(string)$item['price'],2),2);$discount=Decimal::normalize((string)($quote['discount']??0),2);$lines=[];$net='0.00';$taxTotal='0.00';$gross='0.00';$lineNo=0;
        foreach($items as $i=>$item){$source=$i+1;$ordered=Decimal::normalize((string)$item['qty'],3);$prior=$billed[$source]??'0.000';$qty=Decimal::normalize((string)($quantities[$source]??'0'),3);if(Decimal::compare($qty,'0',3)<0)throw new InvalidArgumentException('Invoice quantities cannot be negative.');if(Decimal::compare(Decimal::add($prior,$qty,3),$ordered,3)>0)throw new RuntimeException('Invoice quantity exceeds the remaining order quantity on line '.$source.'.');if(Decimal::compare($qty,'0',3)===0)continue;
            $reservation=$pdo->prepare('SELECT id FROM amc_billing_items WHERE source_order_id=? AND source_line_no=? AND active_slot=1 FOR UPDATE');
            $reservation->execute([$orderId,$source]);
            $reserved=$reservation->fetchColumn();
            if ($reserved && (int)$reserved!==$amcItemId) throw new RuntimeException('This sales-order line is reserved for AMC billing.');
            $raw=Decimal::multiply($qty,(string)$item['price'],2);$lineDiscount=$subtotal==='0.00'?'0.00':Decimal::divide(Decimal::multiply($raw,$discount,4),$subtotal,2);$lineNet=Decimal::subtract($raw,$lineDiscount,2);$lineTax=FinancePolicyService::calculateTax($lineNet,$taxRate);$lineGross=Decimal::add($lineNet,$lineTax,2);$lineNo++;$lines[]=['line_no'=>$lineNo,'source_order_line_no'=>$source,'part_number'=>(string)($item['part']??''),'description'=>(string)$item['description'],'quantity'=>$qty,'unit_price'=>Decimal::normalize((string)$item['price'],6),'discount_amount'=>$lineDiscount,'tax_code_id'=>(int)$tax['id'],'tax_code'=>$tax['code'],'tax_rate'=>$taxRate,'net_amount'=>$lineNet,'tax_amount'=>$lineTax,'total_amount'=>$lineGross,'net_aed'=>self::toAed($lineNet,$rate),'tax_aed'=>self::toAed($lineTax,$rate),'total_aed'=>self::toAed($lineGross,$rate)];$net=Decimal::add($net,$lineNet,2);$taxTotal=Decimal::add($taxTotal,$lineTax,2);$gross=Decimal::add($gross,$lineGross,2);}
        if(!$lines)throw new RuntimeException('Enter at least one invoice quantity.');$snapshot=['sales_order_id'=>$orderId,'sales_order_number'=>$order['order_number'],'sales_order_revision'=>(int)$order['source_revision_no'],'customer'=>$quote['customer'],'contact'=>$quote['contact']??'','email'=>$quote['email']??'','phone'=>$quote['phone']??'','address'=>$quote['address']??'','customer_trn'=>$quote['trn']??'','supplier'=>['name'=>$quote['company']??'DT IT Solutions and Services FZE','email'=>$quote['company_email']??'','phone'=>$quote['company_phone']??'','address'=>$quote['company_address']??'','trn'=>$quote['company_trn']??''],'payment_terms'=>$quote['payment']??'','currency'=>$currency,'exchange_rate_to_aed'=>$rate,'tax_code'=>$tax['code'],'lines'=>$lines];if($amcItemId!==null){$snapshot['amc_billing_item_id']=$amcItemId;}$now=date('Y-m-d H:i:s');$draft='DRAFT-'.strtoupper(bin2hex(random_bytes(8)));$pdo->prepare("INSERT INTO customer_invoices(draft_reference,order_id,order_revision_no,invoice_type,status,supply_date,due_date,currency,exchange_rate_to_aed,net_amount,tax_amount,total_amount,net_aed,tax_aed,total_aed,snapshot_json,created_by,version,created_at,updated_at) VALUES(?,?,?,?,'Draft',?,?,?,?,?,?,?,?,?,?,?,?,1,?,?)")->execute([$draft,$orderId,$order['revision_no'],$type,$supply,$due,$currency,$rate,$net,$taxTotal,$gross,self::toAed($net,$rate),self::toAed($taxTotal,$rate),self::toAed($gross,$rate),json_encode($snapshot,JSON_THROW_ON_ERROR),$actor,$now,$now]);$id=(int)$pdo->lastInsertId();$ins=$pdo->prepare('INSERT INTO customer_invoice_lines(invoice_id,line_no,source_order_line_no,part_number,description,quantity,unit_price,discount_amount,tax_code_id,tax_rate,net_amount,tax_amount,total_amount,net_aed,tax_aed,total_aed) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');foreach($lines as $l)$ins->execute([$id,$l['line_no'],$l['source_order_line_no'],$l['part_number'],$l['description'],$l['quantity'],$l['unit_price'],$l['discount_amount'],$l['tax_code_id'],$l['tax_rate'],$l['net_amount'],$l['tax_amount'],$l['total_amount'],$l['net_aed'],$l['tax_aed'],$l['total_aed']]);self::event($pdo,$id,null,'Draft','created','',$actor);return$id;
    }
    public static function transition(PDO $pdo,int $id,string $action,int $actor,string $note=''): string
    {
        $q=$pdo->prepare('SELECT * FROM customer_invoices WHERE id=? FOR UPDATE');$q->execute([$id]);$invoice=$q->fetch();if(!$invoice)throw new RuntimeException('Invoice not found.');$from=$invoice['status'];$now=date('Y-m-d H:i:s');$to='';$fields='';$params=[];
        if (in_array($action,['submit','issue'],true)) {
            $snapshot=json_decode($invoice['snapshot_json'],true,512,JSON_THROW_ON_ERROR);
            if (isset($snapshot['amc_billing_item_id'])) {
                $query=$pdo->prepare('SELECT c.status FROM amc_billing_items b JOIN amc_contracts c ON c.id=b.contract_id WHERE b.id=? AND b.active_slot=1 FOR UPDATE');
                $query->execute([(int)$snapshot['amc_billing_item_id']]);
                if ($query->fetchColumn()!=='Confirmed') throw new RuntimeException('This AMC term was cancelled or released. Review the invoice for abandonment.');
            }
        }
        if($action==='submit'){if(!in_array($from,['Draft','Returned'],true))throw new RuntimeException('Only Draft or Returned invoices can be submitted.');$to='Submitted';$fields='submitted_by=?,submitted_at=?,return_note=?';$params=[$actor,$now,''];}
        elseif($action==='return'){if($from!=='Submitted'||$note==='')throw new RuntimeException('A return reason is required.');$to='Returned';$fields='returned_by=?,returned_at=?,return_note=?';$params=[$actor,$now,$note];}
        elseif($action==='abandon'){if(!in_array($from,['Draft','Returned'],true)||$note==='')throw new RuntimeException('An abandonment reason is required.');$to='Abandoned';$fields='abandoned_by=?,abandoned_at=?,abandonment_reason=?';$params=[$actor,$now,$note];}
        elseif($action==='issue'){if($from!=='Submitted')throw new RuntimeException('Only a Submitted invoice can be issued.');if((int)$invoice['created_by']===$actor)throw new RuntimeException('The invoice creator cannot issue their own invoice.');$issue=date('Y-m-d');$late=(new DateTimeImmutable($invoice['supply_date']))->diff(new DateTimeImmutable($issue))->days>14;if($late&&$note==='')throw new RuntimeException('This invoice is more than 14 days after supply. Enter a compliance exception reason.');$reservation=DocumentNumberService::reserve($pdo,'customer_invoice',$actor,'customer_invoice');$to='Issued';$fields='invoice_number=?,issue_date=?,issued_by=?,issued_at=?,compliance_override_reason=?';$params=[$reservation['number'],$issue,$actor,$now,$late?$note:''];}
        else throw new RuntimeException('Invalid invoice action.');$pdo->prepare('UPDATE customer_invoices SET status=?,'.$fields.',version=version+1,updated_at=? WHERE id=?')->execute(array_merge([$to],$params,[$now,$id]));if($action==='issue'){DocumentNumberService::commit($pdo,$reservation['reservation_id'],$id);CustomerInvoicePdfService::generateInvoice($pdo,$id,$actor);}self::event($pdo,$id,$from,$to,$action,$note,$actor);return$to;
    }
    public static function createCreditNote(PDO $pdo,int $invoiceId,string $reason,int $actor): int
    {
        $reason=trim($reason);if($reason==='')throw new InvalidArgumentException('Credit-note reason is required.');$q=$pdo->prepare('SELECT * FROM customer_invoices WHERE id=? FOR UPDATE');$q->execute([$invoiceId]);$invoice=$q->fetch();if(!$invoice||!in_array($invoice['status'],['Issued','Part-paid','Paid'],true))throw new RuntimeException('Only an issued invoice can be credited.');$q=$pdo->prepare('SELECT id FROM customer_credit_notes WHERE invoice_id=? FOR UPDATE');$q->execute([$invoiceId]);if($q->fetchColumn())throw new RuntimeException('A credit note already exists for this invoice.');$now=date('Y-m-d H:i:s');$draft='DRAFT-CN-'.strtoupper(bin2hex(random_bytes(8)));$snapshot=['invoice'=>$invoice,'lines'=>$pdo->query('SELECT * FROM customer_invoice_lines WHERE invoice_id='.(int)$invoiceId.' ORDER BY line_no')->fetchAll()];$pdo->prepare("INSERT INTO customer_credit_notes(draft_reference,invoice_id,status,reason,currency,net_amount,tax_amount,total_amount,net_aed,tax_aed,total_aed,snapshot_json,created_by,version,created_at,updated_at) VALUES(?,?,'Draft',?,?,?,?,?,?,?,?,?, ?,1,?,?)")->execute([$draft,$invoiceId,$reason,$invoice['currency'],$invoice['net_amount'],$invoice['tax_amount'],$invoice['total_amount'],$invoice['net_aed'],$invoice['tax_aed'],$invoice['total_aed'],json_encode($snapshot,JSON_THROW_ON_ERROR),$actor,$now,$now]);$id=(int)$pdo->lastInsertId();self::creditEvent($pdo,$id,null,'Draft','created',$reason,$actor);return$id;
    }
    public static function creditTransition(PDO $pdo,int $id,string $action,int $actor,string $note=''): string
    {
        $q=$pdo->prepare('SELECT * FROM customer_credit_notes WHERE id=? FOR UPDATE');
        $q->execute([$id]);
        $cn=$q->fetch();
        if(!$cn)throw new RuntimeException('Credit note not found.');
        $from=$cn['status'];
        $now=date('Y-m-d H:i:s');
        if($action==='submit'){
            if(!in_array($from,['Draft','Returned'],true))throw new RuntimeException('Only Draft or Returned credit notes can be submitted.');
            $to='Submitted';$fields='submitted_by=?,submitted_at=?,return_note=?';$params=[$actor,$now,''];
        }elseif($action==='return'){
            if($from!=='Submitted'||$note==='')throw new RuntimeException('A return reason is required.');
            $to='Returned';$fields='returned_by=?,returned_at=?,return_note=?';$params=[$actor,$now,$note];
        }elseif($action==='issue'){
            if($from!=='Submitted')throw new RuntimeException('Only a Submitted credit note can be issued.');
            if((int)$cn['created_by']===$actor)throw new RuntimeException('The credit-note creator cannot issue it.');
            $reservation=DocumentNumberService::reserve($pdo,'customer_credit_note',$actor,'customer_credit_note');
            $to='Issued';$fields='credit_number=?,issue_date=?,issued_by=?,issued_at=?';$params=[$reservation['number'],date('Y-m-d'),$actor,$now];
        }else throw new RuntimeException('Invalid credit-note action.');
        $pdo->prepare('UPDATE customer_credit_notes SET status=?,'.$fields.',version=version+1,updated_at=? WHERE id=?')->execute(array_merge([$to],$params,[$now,$id]));
        if($action==='issue'){
            DocumentNumberService::commit($pdo,$reservation['reservation_id'],$id);
            $pdo->prepare("UPDATE customer_invoices SET status='Credited',version=version+1,updated_at=? WHERE id=?")->execute([$now,$cn['invoice_id']]);
            if(class_exists(CustomerReceiptService::class))CustomerReceiptService::releaseInvoiceAllocations($pdo,(int)$cn['invoice_id'],'Released by full credit note '.$reservation['number'],$actor);
            CustomerInvoicePdfService::generateCreditNote($pdo,$id,$actor);
        }
        self::creditEvent($pdo,$id,$from,$to,$action,$note,$actor);
        return$to;
    }
    private static function reservedQuantities(PDO $pdo,int $orderId):array{$q=$pdo->prepare("SELECT l.source_order_line_no,SUM(l.quantity) quantity FROM customer_invoice_lines l JOIN customer_invoices i ON i.id=l.invoice_id WHERE i.order_id=? AND i.status NOT IN ('Abandoned','Credited') GROUP BY l.source_order_line_no FOR UPDATE");$q->execute([$orderId]);$out=[];foreach($q->fetchAll() as $r)$out[(int)$r['source_order_line_no']]=(string)$r['quantity'];return$out;}
    private static function taxCode(PDO $pdo,string $rate,string $date):array{$q=$pdo->prepare('SELECT * FROM finance_tax_codes WHERE active=1 AND rate=? AND valid_from<=? AND (valid_until IS NULL OR valid_until>=?) ORDER BY treatment=\'standard\' DESC,id LIMIT 1');$q->execute([$rate,$date,$date]);$r=$q->fetch();if(!$r)throw new RuntimeException('No active VAT code matches the sales-order VAT rate.');return$r;}
    private static function aedRate(PDO $pdo,string $currency,string $date):string{if($currency==='AED')return'1.0000000000';$quote=FinancePolicyService::rateFor($pdo,'AED',$currency,$date);return Decimal::divide('1',$quote,10);}
    private static function toAed(string $amount,string $rate):string{return Decimal::multiply($amount,$rate,2);}
    private static function date(string $date,string $label):string{if(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$date)||!checkdate((int)substr($date,5,2),(int)substr($date,8,2),(int)substr($date,0,4)))throw new InvalidArgumentException('Enter a valid '.$label.' date.');return$date;}
    public static function event(PDO $pdo,int $id,?string $from,string $to,string $action,string $note,int $actor):void{$q=$pdo->prepare('INSERT INTO customer_invoice_events(invoice_id,from_status,to_status,action_key,note,actor_id,recorded_at) VALUES(?,?,?,?,?,?,?)');$q->execute([$id,$from,$to,$action,$note,$actor,date('Y-m-d H:i:s')]);}
    private static function creditEvent(PDO $pdo,int $id,?string $from,string $to,string $action,string $note,int $actor):void{$q=$pdo->prepare('INSERT INTO customer_credit_note_events(credit_note_id,from_status,to_status,action_key,note,actor_id,recorded_at) VALUES(?,?,?,?,?,?,?)');$q->execute([$id,$from,$to,$action,$note,$actor,date('Y-m-d H:i:s')]);}
}
