<?php
declare(strict_types=1);

final class ExpenseAdvanceService
{
    public const PAYMENT_METHODS=['Bank Transfer','Cash','Card','Cheque','Online Gateway','Other'];
    public const PAYMENT_SOURCES=['Company-paid','Employee-paid','Employee advance'];
    public const VAT_TREATMENTS=['Pending review','Recoverable','Blocked'];

    public static function createExpense(PDO $pdo,array $data,array $document,int $actor):int
    {
        $date=self::date((string)($data['expense_date']??''),'expense');
        if($date>date('Y-m-d'))throw new InvalidArgumentException('Future expense dates are not allowed.');
        $category=trim((string)($data['category']??''));$supplier=trim((string)($data['supplier_name']??''));$invoice=trim((string)($data['supplier_invoice_number']??''));$purpose=trim((string)($data['purpose']??''));
        if($category===''||$supplier===''||$invoice===''||$purpose==='')throw new InvalidArgumentException('Category, supplier, invoice number and business purpose are required.');
        $source=(string)($data['payment_source']??'');if(!in_array($source,self::PAYMENT_SOURCES,true))throw new InvalidArgumentException('Invalid payment source.');
        $currency=strtoupper(trim((string)($data['currency']??'AED')));$rate=self::aedRate($pdo,$currency,$date);$taxCode=self::taxCode($pdo,(int)($data['tax_code_id']??0),$date);
        $net=Decimal::normalize((string)($data['net_amount']??''),2);if(Decimal::compare($net,'0',2)<=0)throw new InvalidArgumentException('Expense net amount must be greater than zero.');
        $tax=FinancePolicyService::calculateTax($net,(string)$taxCode['rate']);$total=Decimal::add($net,$tax,2);$trn=trim((string)($data['supplier_trn']??''));
        if(Decimal::compare((string)$taxCode['rate'],'0',4)>0&&$trn==='')throw new RuntimeException('Supplier TRN is required for positive-rate VAT. Use the correct non-VAT code for an unregistered supplier.');
        $advanceId=null;if($source==='Employee advance'){$advanceId=(int)($data['advance_id']??0);$advance=self::advance($pdo,$advanceId,true);if((int)$advance['employee_id']!==$actor||!in_array($advance['status'],['Paid','Part-settled'],true))throw new RuntimeException('Select your open paid employee advance.');if($advance['currency']!==$currency)throw new RuntimeException('Expense and advance currencies must match.');if(Decimal::compare($total,self::advanceUnsettled($pdo,$advanceId),2)>0)throw new RuntimeException('Expense exceeds the remaining employee advance balance.');}
        $doc=self::document($document);$now=date('Y-m-d H:i:s');$draft='DRAFT-EXP-'.strtoupper(bin2hex(random_bytes(8)));
        $snapshot=['claimant_id'=>$actor,'category'=>$category,'supplier'=>['name'=>$supplier,'trn'=>$trn,'invoice_number'=>$invoice],'expense_date'=>$date,'purpose'=>$purpose,'payment_source'=>$source,'advance_id'=>$advanceId,'currency'=>$currency,'exchange_rate_to_aed'=>$rate,'tax_code'=>$taxCode['code'],'tax_rate'=>$taxCode['rate'],'net_amount'=>$net,'tax_amount'=>$tax,'total_amount'=>$total];
        $pdo->prepare("INSERT INTO finance_expenses(expense_number,draft_reference,claimant_id,category,supplier_name,supplier_trn,supplier_invoice_number,expense_date,purpose,payment_source,advance_id,currency,exchange_rate_to_aed,tax_code_id,tax_rate,net_amount,tax_amount,total_amount,net_aed,tax_aed,total_aed,input_vat_treatment,vat_review_note,status,snapshot_json,created_by,version,created_at,updated_at) VALUES(NULL,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?, 'Pending review','', 'Draft',?,?,1,?,?)")->execute([$draft,$actor,substr($category,0,100),substr($supplier,0,200),substr($trn,0,40),substr($invoice,0,160),$date,substr($purpose,0,2000),$source,$advanceId,$currency,$rate,$taxCode['id'],$taxCode['rate'],$net,$tax,$total,self::toAed($net,$rate),self::toAed($tax,$rate),self::toAed($total,$rate),json_encode($snapshot,JSON_THROW_ON_ERROR),$actor,$now,$now]);
        $id=(int)$pdo->lastInsertId();$pdo->prepare('INSERT INTO finance_expense_documents(expense_id,original_name,mime_type,sha256,byte_size,document_blob,uploaded_by,uploaded_at) VALUES(?,?,?,?,?,?,?,?)')->execute([$id,$doc['name'],$doc['mime'],$doc['sha'],strlen($doc['content']),$doc['content'],$actor,$now]);self::expenseEvent($pdo,$id,null,'Draft','created','',$actor);return$id;
    }

    public static function expenseTransition(PDO $pdo,int $id,string $action,int $actor,string $note='',string $vatTreatment='Pending review',string $vatNote=''):string
    {
        $e=self::expense($pdo,$id,true);$from=$e['status'];$now=date('Y-m-d H:i:s');
        if($action==='submit'){if(!in_array($from,['Draft','Returned'],true)||((int)$e['created_by']!==$actor&&(int)$e['claimant_id']!==$actor))throw new RuntimeException('Only the claimant can submit a Draft or Returned expense.');$to='Submitted';$fields='submitted_by=?,submitted_at=?,return_note=?';$params=[$actor,$now,''];}
        elseif($action==='approve'){if($from!=='Submitted')throw new RuntimeException('Only a Submitted expense can be approved.');if((int)$e['created_by']===$actor||(int)$e['claimant_id']===$actor)throw new RuntimeException('The claimant cannot approve their own expense.');$to='Approved';$fields='approved_by=?,approved_at=?';$params=[$actor,$now];}
        elseif($action==='return'){if(!in_array($from,['Submitted','Approved'],true)||trim($note)==='')throw new RuntimeException('A return reason is required.');$to='Returned';$fields='returned_by=?,returned_at=?,return_note=?';$params=[$actor,$now,trim($note)];}
        elseif($action==='post'){
            if($from!=='Approved')throw new RuntimeException('Only an Approved expense can be posted.');if((int)$e['created_by']===$actor||(int)$e['claimant_id']===$actor||(int)$e['approved_by']===$actor)throw new RuntimeException('Posting must be performed by a separate Accountant.');
            if(!in_array($vatTreatment,self::VAT_TREATMENTS,true))throw new InvalidArgumentException('Invalid VAT treatment.');
            if($vatTreatment==='Recoverable'&&(Decimal::compare((string)$e['tax_amount'],'0',2)<=0||trim($vatNote)===''))throw new RuntimeException('Recoverable VAT requires positive tax and a documented invoice review.');
            if($vatTreatment==='Pending review'&&Decimal::compare((string)$e['tax_amount'],'0',2)>0&&preg_match('/entertainment|personal.use vehicle|personal employee benefit/i',$e['category'])){
                $vatTreatment='Blocked';
                $vatNote='Default restriction for the recorded expense category.';
            }
            if($vatTreatment==='Blocked'&&trim($vatNote)==='')throw new RuntimeException('Blocked input VAT requires a review note.');
            if($e['payment_source']==='Employee advance'){
                $advance=self::advance($pdo,(int)$e['advance_id'],true);
                if(!in_array($advance['status'],['Paid','Part-settled'],true))throw new RuntimeException('The linked advance is no longer open.');
                if(Decimal::compare((string)$e['total_amount'],self::advanceUnsettled($pdo,(int)$e['advance_id']),2)>0)throw new RuntimeException('Expense now exceeds the remaining advance balance.');}
            $reservation=DocumentNumberService::reserve($pdo,'expense',$actor,'finance_expense');$to='Posted';$fields='expense_number=?,posted_by=?,posted_at=?,input_vat_treatment=?,vat_review_note=?';$params=[$reservation['number'],$actor,$now,$vatTreatment,substr(trim($vatNote),0,2000)];
        } else throw new RuntimeException('Invalid expense action.');
        $pdo->prepare('UPDATE finance_expenses SET status=?,'.$fields.',version=version+1,updated_at=? WHERE id=?')->execute(array_merge([$to],$params,[$now,$id]));
        if($action==='post'){DocumentNumberService::commit($pdo,$reservation['reservation_id'],$id);if($e['advance_id'])self::recalculateAdvance($pdo,(int)$e['advance_id']);}self::expenseEvent($pdo,$id,$from,$to,$action,$note,$actor);return$to;
    }

    public static function reverseExpense(PDO $pdo,int $id,string $reason,int $actor):void
    {
        $reason=trim($reason);if($reason==='')throw new InvalidArgumentException('Reversal reason is required.');$e=self::expense($pdo,$id,true);if($e['status']!=='Posted')throw new RuntimeException('Only a Posted expense can be reversed.');
        $q=$pdo->prepare("SELECT (SELECT COUNT(*) FROM expense_reimbursements WHERE expense_id=? AND status='Posted')+(SELECT COUNT(*) FROM finance_expense_credits WHERE expense_id=? AND status='Posted')");$q->execute([$id,$id]);if((int)$q->fetchColumn()>0)throw new RuntimeException('Reverse linked reimbursements or credits before reversing the expense.');
        $now=date('Y-m-d H:i:s');$pdo->prepare("UPDATE finance_expenses SET status='Reversed',reversed_by=?,reversed_at=?,reversal_reason=?,version=version+1,updated_at=? WHERE id=?")->execute([$actor,$now,substr($reason,0,2000),$now,$id]);if($e['advance_id'])self::recalculateAdvance($pdo,(int)$e['advance_id']);self::expenseEvent($pdo,$id,'Posted','Reversed','reversed',$reason,$actor);
    }

    public static function createReimbursement(PDO $pdo,int $expenseId,array $data,int $actor):int
    {
        $e=self::expense($pdo,$expenseId,true);if($e['status']!=='Posted'||$e['payment_source']!=='Employee-paid')throw new RuntimeException('Reimbursements require a Posted employee-paid expense.');$amount=Decimal::normalize((string)($data['amount']??''),2);if(Decimal::compare($amount,'0',2)<=0||Decimal::compare($amount,self::expenseReimbursable($pdo,$expenseId),2)>0)throw new RuntimeException('Reimbursement exceeds the expense amount currently due to the employee.');
        $date=self::date((string)($data['payment_date']??''),'payment');if($date>date('Y-m-d'))throw new InvalidArgumentException('Future-dated payments must remain outside posted reimbursements.');$method=(string)($data['payment_method']??'');if(!in_array($method,self::PAYMENT_METHODS,true))throw new InvalidArgumentException('Invalid payment method.');$reference=trim((string)($data['external_reference']??''));if($reference==='')throw new InvalidArgumentException('External payment reference is required.');
        $now=date('Y-m-d H:i:s');$draft='DRAFT-ERM-'.strtoupper(bin2hex(random_bytes(8)));$pdo->prepare("INSERT INTO expense_reimbursements(reimbursement_number,draft_reference,expense_id,employee_id,currency,amount,payment_date,payment_method,external_reference,notes,status,created_by,version,created_at,updated_at) VALUES(NULL,?,?,?,?,?,?,?,?,?,'Draft',?,1,?,?)")->execute([$draft,$expenseId,$e['claimant_id'],$e['currency'],$amount,$date,$method,substr($reference,0,200),substr(trim((string)($data['notes']??'')),0,2000),$actor,$now,$now]);$id=(int)$pdo->lastInsertId();self::expenseEvent($pdo,$expenseId,'Posted','Posted','reimbursement_created','Draft reimbursement '.$id,$actor);return$id;
    }

    public static function postReimbursement(PDO $pdo,int $id,int $actor):void
    {
        $q=$pdo->prepare('SELECT * FROM expense_reimbursements WHERE id=? FOR UPDATE');$q->execute([$id]);$r=$q->fetch();if(!$r||$r['status']!=='Draft')throw new RuntimeException('Only a Draft reimbursement can be posted.');if((int)$r['created_by']===$actor)throw new RuntimeException('The reimbursement creator cannot post it.');$expense=self::expense($pdo,(int)$r['expense_id'],true);
        if($expense['status']!=='Posted')throw new RuntimeException('The linked expense is no longer posted.');
        if(Decimal::compare((string)$r['amount'],self::expenseReimbursable($pdo,(int)$r['expense_id']),2)>0)throw new RuntimeException('Reimbursement now exceeds the amount due.');
        $reservation=DocumentNumberService::reserve($pdo,'expense_reimbursement',$actor,'expense_reimbursement');$now=date('Y-m-d H:i:s');$pdo->prepare("UPDATE expense_reimbursements SET reimbursement_number=?,status='Posted',posted_by=?,posted_at=?,version=version+1,updated_at=? WHERE id=?")->execute([$reservation['number'],$actor,$now,$now,$id]);DocumentNumberService::commit($pdo,$reservation['reservation_id'],$id);self::expenseEvent($pdo,(int)$r['expense_id'],'Posted','Posted','reimbursed',$reservation['number'].' '.$r['amount'],$actor);
    }

    public static function reverseReimbursement(PDO $pdo,int $id,string $reason,int $actor):void
    {
        $reason=trim($reason);if($reason==='')throw new InvalidArgumentException('Reversal reason is required.');$q=$pdo->prepare('SELECT * FROM expense_reimbursements WHERE id=? FOR UPDATE');$q->execute([$id]);$r=$q->fetch();if(!$r||$r['status']!=='Posted')throw new RuntimeException('Only a Posted reimbursement can be reversed.');$now=date('Y-m-d H:i:s');$pdo->prepare("UPDATE expense_reimbursements SET status='Reversed',reversed_by=?,reversed_at=?,reversal_reason=?,version=version+1,updated_at=? WHERE id=?")->execute([$actor,$now,substr($reason,0,2000),$now,$id]);self::expenseEvent($pdo,(int)$r['expense_id'],'Posted','Posted','reimbursement_reversed',$reason,$actor);
    }

    public static function createExpenseCredit(PDO $pdo,int $expenseId,array $data,array $document,int $actor):int
    {
        $e=self::expense($pdo,$expenseId,true);if($e['status']!=='Posted')throw new RuntimeException('Expense credits require a Posted expense.');$number=trim((string)($data['supplier_credit_number']??''));$reason=trim((string)($data['reason']??''));if($number===''||$reason==='')throw new InvalidArgumentException('Supplier credit number and reason are required.');$date=self::date((string)($data['credit_date']??''),'credit');if($date>date('Y-m-d'))throw new InvalidArgumentException('Future credit dates are not allowed.');
        $net=Decimal::normalize((string)($data['net_amount']??''),2);$tax=Decimal::normalize((string)($data['tax_amount']??''),2);if(Decimal::compare($net,'0',2)<0||Decimal::compare($tax,'0',2)<0)throw new InvalidArgumentException('Credit amounts cannot be negative.');$total=Decimal::add($net,$tax,2);if(Decimal::compare($total,'0',2)<=0)throw new InvalidArgumentException('Credit total must be greater than zero.');
        $q=$pdo->prepare("SELECT COALESCE(SUM(total_amount),0),COALESCE(SUM(tax_amount),0) FROM finance_expense_credits WHERE expense_id=? AND status NOT IN ('Returned','Reversed')");$q->execute([$expenseId]);[$credited,$creditedTax]=$q->fetch(PDO::FETCH_NUM);if(Decimal::compare(Decimal::add((string)$credited,$total,2),(string)$e['total_amount'],2)>0||Decimal::compare(Decimal::add((string)$creditedTax,$tax,2),(string)$e['tax_amount'],2)>0)throw new RuntimeException('Credit exceeds the remaining expense or VAT amount.');
        $doc=self::document($document);$now=date('Y-m-d H:i:s');$draft='DRAFT-ECR-'.strtoupper(bin2hex(random_bytes(8)));
        $statement=$pdo->prepare("INSERT INTO finance_expense_credits(credit_number,draft_reference,expense_id,supplier_credit_number,credit_date,reason,net_amount,tax_amount,total_amount,status,created_by,version,created_at,updated_at) VALUES(NULL,?,?,?,?,?,?,?,?,'Draft',?,1,?,?)");
        $statement->execute([$draft,$expenseId,substr($number,0,160),$date,substr($reason,0,2000),$net,$tax,$total,$actor,$now,$now]);
        $id=(int)$pdo->lastInsertId();
        $statement=$pdo->prepare('INSERT INTO finance_expense_credit_documents(credit_id,original_name,mime_type,sha256,byte_size,document_blob,uploaded_by,uploaded_at) VALUES(?,?,?,?,?,?,?,?)');
        $statement->execute([$id,$doc['name'],$doc['mime'],$doc['sha'],strlen($doc['content']),$doc['content'],$actor,$now]);
        self::expenseEvent($pdo,$expenseId,'Posted','Posted','credit_created','Draft credit '.$id,$actor);return$id;
    }

    public static function creditTransition(PDO $pdo,int $id,string $action,int $actor,string $note=''):string
    {
        $q=$pdo->prepare('SELECT * FROM finance_expense_credits WHERE id=? FOR UPDATE');$q->execute([$id]);$c=$q->fetch();if(!$c)throw new RuntimeException('Expense credit not found.');$from=$c['status'];$now=date('Y-m-d H:i:s');
        if($action==='submit'){if(!in_array($from,['Draft','Returned'],true))throw new RuntimeException('Only Draft or Returned credits can be submitted.');$to='Submitted';$fields='submitted_by=?,submitted_at=?,return_note=?';$params=[$actor,$now,''];}
        elseif($action==='approve'){if($from!=='Submitted')throw new RuntimeException('Only a Submitted credit can be approved.');if((int)$c['created_by']===$actor)throw new RuntimeException('The credit creator cannot approve it.');$to='Approved';$fields='approved_by=?,approved_at=?';$params=[$actor,$now];}
        elseif($action==='return'){if(!in_array($from,['Submitted','Approved'],true)||trim($note)==='')throw new RuntimeException('A return reason is required.');$to='Returned';$fields='returned_by=?,returned_at=?,return_note=?';$params=[$actor,$now,trim($note)];}
        elseif($action==='post'){if($from!=='Approved')throw new RuntimeException('Only an Approved credit can be posted.');if((int)$c['created_by']===$actor||(int)$c['approved_by']===$actor)throw new RuntimeException('Posting must be performed by a separate Accountant.');$e=self::expense($pdo,(int)$c['expense_id'],true);
            if($e['status']!=='Posted')throw new RuntimeException('The linked expense is no longer posted.');
            if($e['advance_id'])self::advance($pdo,(int)$e['advance_id'],true);
            self::checkCreditComponents($pdo,$e,$c);$q=$pdo->prepare("SELECT COALESCE(SUM(amount),0) FROM expense_reimbursements WHERE expense_id=? AND status='Posted'");$q->execute([$c['expense_id']]);$reimbursed=(string)$q->fetchColumn();$q=$pdo->prepare("SELECT COALESCE(SUM(total_amount),0) FROM finance_expense_credits WHERE expense_id=? AND status='Posted'");$q->execute([$c['expense_id']]);$posted=(string)$q->fetchColumn();if(Decimal::compare(Decimal::add(Decimal::add($reimbursed,$posted,2),(string)$c['total_amount'],2),(string)$e['total_amount'],2)>0)throw new RuntimeException('Credit would exceed the unreimbursed expense balance. Reverse excess reimbursement first.');$reservation=DocumentNumberService::reserve($pdo,'expense_credit',$actor,'expense_credit');$to='Posted';$fields='credit_number=?,posted_by=?,posted_at=?';$params=[$reservation['number'],$actor,$now];}
        else throw new RuntimeException('Invalid expense-credit action.');
        $pdo->prepare('UPDATE finance_expense_credits SET status=?,'.$fields.',version=version+1,updated_at=? WHERE id=?')->execute(array_merge([$to],$params,[$now,$id]));if($action==='post'){DocumentNumberService::commit($pdo,$reservation['reservation_id'],$id);$e=self::expense($pdo,(int)$c['expense_id'],false);if($e['advance_id'])self::recalculateAdvance($pdo,(int)$e['advance_id']);}self::expenseEvent($pdo,(int)$c['expense_id'],'Posted','Posted','credit_'.$action,$note?:$to,$actor);return$to;
    }

    public static function reverseExpenseCredit(PDO $pdo,int $id,string $reason,int $actor):void
    {
        $reason=trim($reason);if($reason==='')throw new InvalidArgumentException('Reversal reason is required.');$q=$pdo->prepare('SELECT * FROM finance_expense_credits WHERE id=? FOR UPDATE');$q->execute([$id]);$c=$q->fetch();if(!$c||$c['status']!=='Posted')throw new RuntimeException('Only a Posted expense credit can be reversed.');$e=self::expense($pdo,(int)$c['expense_id'],true);if($e['advance_id']){
            self::advance($pdo,(int)$e['advance_id'],true);
            if(Decimal::compare((string)$c['total_amount'],self::advanceUnsettled($pdo,(int)$e['advance_id']),2)>0)throw new RuntimeException('Reverse excess advance settlement before reversing this credit.');
        }
        if($e['payment_source']==='Employee-paid'){$q=$pdo->prepare("SELECT COALESCE(SUM(amount),0) FROM expense_reimbursements WHERE expense_id=? AND status='Posted'");$q->execute([$e['id']]);$reimbursed=(string)$q->fetchColumn();$remainingAfter=Decimal::subtract((string)$e['total_amount'],Decimal::subtract(self::postedExpenseCredits($pdo,(int)$e['id']),(string)$c['total_amount'],2),2);if(Decimal::compare($reimbursed,$remainingAfter,2)>0)throw new RuntimeException('Reverse excess reimbursement before reversing this credit.');}$now=date('Y-m-d H:i:s');$pdo->prepare("UPDATE finance_expense_credits SET status='Reversed',reversed_by=?,reversed_at=?,reversal_reason=?,version=version+1,updated_at=? WHERE id=?")->execute([$actor,$now,substr($reason,0,2000),$now,$id]);if($e['advance_id'])self::recalculateAdvance($pdo,(int)$e['advance_id']);self::expenseEvent($pdo,(int)$e['id'],'Posted','Posted','credit_reversed',$reason,$actor);
    }

    public static function createAdvance(PDO $pdo,array $data,int $actor):int
    {
        $purpose=trim((string)($data['purpose']??''));if($purpose==='')throw new InvalidArgumentException('Advance purpose is required.');$amount=Decimal::normalize((string)($data['amount']??''),2);if(Decimal::compare($amount,'0',2)<=0)throw new InvalidArgumentException('Advance amount must be greater than zero.');$completion=self::date((string)($data['expected_completion_date']??''),'completion');if($completion<date('Y-m-d'))throw new InvalidArgumentException('Expected completion cannot be in the past.');$currency=strtoupper(trim((string)($data['currency']??'AED')));$rate=self::aedRate($pdo,$currency,date('Y-m-d'));$exception=trim((string)($data['exception_reason']??''));
        $q=$pdo->prepare("SELECT COUNT(*) FROM employee_advances WHERE employee_id=? AND status IN ('Paid','Part-settled') AND settlement_due_date<?");$q->execute([$actor,date('Y-m-d')]);if((int)$q->fetchColumn()>0&&$exception==='')throw new RuntimeException('An overdue advance exists. Admin exception reason is required for a new request.');
        $due=(new DateTimeImmutable($completion))->modify('+10 days')->format('Y-m-d');$now=date('Y-m-d H:i:s');$draft='DRAFT-ADV-'.strtoupper(bin2hex(random_bytes(8)));$pdo->prepare("INSERT INTO employee_advances(advance_number,draft_reference,employee_id,purpose,currency,exchange_rate_to_aed,amount,amount_aed,expected_completion_date,settlement_due_date,exception_reason,status,created_by,version,created_at,updated_at) VALUES(NULL,?,?,?,?,?,?,?,?,?,?,'Draft',?,1,?,?)")->execute([$draft,$actor,substr($purpose,0,2000),$currency,$rate,$amount,self::toAed($amount,$rate),$completion,$due,substr($exception,0,2000),$actor,$now,$now]);$id=(int)$pdo->lastInsertId();self::advanceEvent($pdo,$id,null,'Draft','created','',$actor);return$id;
    }

    public static function advanceTransition(PDO $pdo,int $id,string $action,int $actor,array $data=[]):string
    {
        $a=self::advance($pdo,$id,true);$from=$a['status'];$now=date('Y-m-d H:i:s');$note=trim((string)($data['note']??''));
        if($action==='submit'){if(!in_array($from,['Draft','Returned'],true)||((int)$a['employee_id']!==$actor&&(int)$a['created_by']!==$actor))throw new RuntimeException('Only the employee can submit a Draft or Returned advance.');$to='Submitted';$fields='submitted_by=?,submitted_at=?,return_note=?';$params=[$actor,$now,''];}
        elseif($action==='approve'){if($from!=='Submitted')throw new RuntimeException('Only a Submitted advance can be approved.');if((int)$a['employee_id']===$actor||(int)$a['created_by']===$actor)throw new RuntimeException('The employee cannot approve their own advance.');if(self::hasOverdueAdvance($pdo,(int)$a['employee_id'])&&$note==='')throw new RuntimeException('Admin must record an overdue-advance exception before approving.');$to='Approved';$fields='approved_by=?,approved_at=?,exception_reason=?';$params=[$actor,$now,substr($note,0,2000)];}
        elseif($action==='return'){if(!in_array($from,['Submitted','Approved'],true)||$note==='')throw new RuntimeException('A return reason is required.');$to='Returned';$fields='returned_by=?,returned_at=?,return_note=?';$params=[$actor,$now,$note];}
        elseif($action==='pay'){if($from!=='Approved')throw new RuntimeException('Only an Approved advance can be paid.');if((int)$a['employee_id']===$actor||(int)$a['created_by']===$actor||(int)$a['approved_by']===$actor)throw new RuntimeException('Payment must be posted by a separate Accountant.');if(self::hasOverdueAdvance($pdo,(int)$a['employee_id'])&&$a['exception_reason']==='')throw new RuntimeException('An overdue advance now exists. Return this request for Admin exception review.');$date=self::date((string)($data['payment_date']??''),'payment');if($date>date('Y-m-d'))throw new InvalidArgumentException('Future advance payments cannot be posted.');$method=(string)($data['payment_method']??'');if(!in_array($method,self::PAYMENT_METHODS,true))throw new InvalidArgumentException('Invalid payment method.');$reference=trim((string)($data['external_reference']??''));if($reference==='')throw new InvalidArgumentException('External payment reference is required.');$doc=self::document(is_array($data['_document']??null)?$data['_document']:[]);$reservation=DocumentNumberService::reserve($pdo,'employee_advance',$actor,'employee_advance');$to='Paid';$fields='advance_number=?,payment_date=?,payment_method=?,external_reference=?,paid_by=?,paid_at=?';$params=[$reservation['number'],$date,$method,substr($reference,0,200),$actor,$now];}
        else throw new RuntimeException('Invalid advance action.');
        $pdo->prepare('UPDATE employee_advances SET status=?,'.$fields.',version=version+1,updated_at=? WHERE id=?')->execute(array_merge([$to],$params,[$now,$id]));if($action==='pay'){DocumentNumberService::commit($pdo,$reservation['reservation_id'],$id);$pdo->prepare('INSERT INTO employee_advance_payment_documents(advance_id,original_name,mime_type,sha256,byte_size,document_blob,uploaded_by,uploaded_at) VALUES(?,?,?,?,?,?,?,?)')->execute([$id,$doc['name'],$doc['mime'],$doc['sha'],strlen($doc['content']),$doc['content'],$actor,$now]);}self::advanceEvent($pdo,$id,$from,$to,$action,$note,$actor);return$to;
    }

    public static function createAdvanceReturn(PDO $pdo,int $advanceId,array $data,int $actor):int
    {
        $a=self::advance($pdo,$advanceId,true);if(!in_array($a['status'],['Paid','Part-settled'],true))throw new RuntimeException('Cash return requires an open paid advance.');$amount=Decimal::normalize((string)($data['amount']??''),2);if(Decimal::compare($amount,'0',2)<=0||Decimal::compare($amount,self::advanceUnsettled($pdo,$advanceId),2)>0)throw new RuntimeException('Cash return exceeds the unsettled advance.');$date=self::date((string)($data['return_date']??''),'return');if($date>date('Y-m-d'))throw new InvalidArgumentException('Future cash returns cannot be recorded.');$method=(string)($data['payment_method']??'');if(!in_array($method,self::PAYMENT_METHODS,true))throw new InvalidArgumentException('Invalid return method.');$reference=trim((string)($data['external_reference']??''));if($reference==='')throw new InvalidArgumentException('External return reference is required.');$now=date('Y-m-d H:i:s');$draft='DRAFT-AVR-'.strtoupper(bin2hex(random_bytes(8)));$pdo->prepare("INSERT INTO employee_advance_returns(return_number,draft_reference,advance_id,amount,return_date,payment_method,external_reference,notes,status,created_by,version,created_at,updated_at) VALUES(NULL,?,?,?,?,?,?,?,'Draft',?,1,?,?)")->execute([$draft,$advanceId,$amount,$date,$method,substr($reference,0,200),substr(trim((string)($data['notes']??'')),0,2000),$actor,$now,$now]);$id=(int)$pdo->lastInsertId();self::advanceEvent($pdo,$advanceId,$a['status'],$a['status'],'return_created','Draft return '.$id,$actor);return$id;
    }

    public static function postAdvanceReturn(PDO $pdo,int $id,int $actor):void
    {
        $q=$pdo->prepare('SELECT * FROM employee_advance_returns WHERE id=? FOR UPDATE');$q->execute([$id]);$r=$q->fetch();if(!$r||$r['status']!=='Draft')throw new RuntimeException('Only a Draft advance return can be posted.');if((int)$r['created_by']===$actor)throw new RuntimeException('The return creator cannot post it.');$advance=self::advance($pdo,(int)$r['advance_id'],true);
        if(!in_array($advance['status'],['Paid','Part-settled'],true))throw new RuntimeException('The linked advance is no longer open.');
        if(Decimal::compare((string)$r['amount'],self::advanceUnsettled($pdo,(int)$r['advance_id']),2)>0)throw new RuntimeException('Return now exceeds the unsettled advance.');$reservation=DocumentNumberService::reserve($pdo,'advance_return',$actor,'advance_return');$now=date('Y-m-d H:i:s');$pdo->prepare("UPDATE employee_advance_returns SET return_number=?,status='Posted',posted_by=?,posted_at=?,version=version+1,updated_at=? WHERE id=?")->execute([$reservation['number'],$actor,$now,$now,$id]);DocumentNumberService::commit($pdo,$reservation['reservation_id'],$id);self::recalculateAdvance($pdo,(int)$r['advance_id']);self::advanceEvent($pdo,(int)$r['advance_id'],null,null,'return_posted',$reservation['number'].' '.$r['amount'],$actor);
    }

    public static function reverseAdvanceReturn(PDO $pdo,int $id,string $reason,int $actor):void
    {
        $reason=trim($reason);if($reason==='')throw new InvalidArgumentException('Reversal reason is required.');$q=$pdo->prepare('SELECT * FROM employee_advance_returns WHERE id=? FOR UPDATE');$q->execute([$id]);$r=$q->fetch();if(!$r||$r['status']!=='Posted')throw new RuntimeException('Only a Posted advance return can be reversed.');$now=date('Y-m-d H:i:s');$pdo->prepare("UPDATE employee_advance_returns SET status='Reversed',reversed_by=?,reversed_at=?,reversal_reason=?,version=version+1,updated_at=? WHERE id=?")->execute([$actor,$now,substr($reason,0,2000),$now,$id]);self::recalculateAdvance($pdo,(int)$r['advance_id']);self::advanceEvent($pdo,(int)$r['advance_id'],null,null,'return_reversed',$reason,$actor);
    }

    public static function reverseAdvance(PDO $pdo,int $id,string $reason,int $actor):void
    {
        $reason=trim($reason);if($reason==='')throw new InvalidArgumentException('Reversal reason is required.');$a=self::advance($pdo,$id,true);if($a['status']!=='Paid')throw new RuntimeException('Only a completely unsettled Paid advance can be reversed.');$q=$pdo->prepare("SELECT (SELECT COUNT(*) FROM finance_expenses WHERE advance_id=? AND status='Posted')+(SELECT COUNT(*) FROM employee_advance_returns WHERE advance_id=? AND status='Posted')");$q->execute([$id,$id]);if((int)$q->fetchColumn()>0)throw new RuntimeException('Reverse advance settlements before reversing the payment.');$now=date('Y-m-d H:i:s');$pdo->prepare("UPDATE employee_advances SET status='Reversed',reversed_by=?,reversed_at=?,reversal_reason=?,version=version+1,updated_at=? WHERE id=?")->execute([$actor,$now,substr($reason,0,2000),$now,$id]);self::advanceEvent($pdo,$id,'Paid','Reversed','reversed',$reason,$actor);
    }

    public static function expenseReimbursable(PDO $pdo,int $id):string
    {
        $e=self::expense($pdo,$id,false);$q=$pdo->prepare("SELECT COALESCE((SELECT SUM(amount) FROM expense_reimbursements WHERE expense_id=? AND status='Posted'),0)+COALESCE((SELECT SUM(total_amount) FROM finance_expense_credits WHERE expense_id=? AND status='Posted'),0)");$q->execute([$id,$id]);$out=Decimal::subtract((string)$e['total_amount'],(string)$q->fetchColumn(),2);return Decimal::compare($out,'0',2)<0?'0.00':$out;
    }

    public static function advanceUnsettled(PDO $pdo,int $id):string
    {
        $a=self::advance($pdo,$id,false);$q=$pdo->prepare("SELECT COALESCE((SELECT SUM(e.total_amount-COALESCE((SELECT SUM(c.total_amount) FROM finance_expense_credits c WHERE c.expense_id=e.id AND c.status='Posted'),0)) FROM finance_expenses e WHERE e.advance_id=? AND e.status='Posted'),0)+COALESCE((SELECT SUM(amount) FROM employee_advance_returns WHERE advance_id=? AND status='Posted'),0)");$q->execute([$id,$id]);$out=Decimal::subtract((string)$a['amount'],(string)$q->fetchColumn(),2);return Decimal::compare($out,'0',2)<0?'0.00':$out;
    }

    private static function recalculateAdvance(PDO $pdo,int $id):void{$a=self::advance($pdo,$id,true);if(!in_array($a['status'],['Paid','Part-settled','Settled'],true))return;$out=self::advanceUnsettled($pdo,$id);$status=Decimal::compare($out,'0',2)<=0?'Settled':(Decimal::compare($out,(string)$a['amount'],2)<0?'Part-settled':'Paid');$pdo->prepare('UPDATE employee_advances SET status=?,version=version+1,updated_at=? WHERE id=?')->execute([$status,date('Y-m-d H:i:s'),$id]);}
    private static function hasOverdueAdvance(PDO $pdo,int $employeeId):bool
    {
        $query=$pdo->prepare("SELECT 1 FROM employee_advances WHERE employee_id=? AND status IN ('Paid','Part-settled') AND settlement_due_date<? LIMIT 1");
        $query->execute([$employeeId,date('Y-m-d')]);
        return (bool)$query->fetchColumn();
    }

    private static function checkCreditComponents(PDO $pdo,array $expense,array $credit):void
    {
        $query=$pdo->prepare("SELECT COALESCE(SUM(net_amount),0),COALESCE(SUM(tax_amount),0) FROM finance_expense_credits WHERE expense_id=? AND status='Posted'");
        $query->execute([$expense['id']]);
        [$postedNet,$postedTax]=$query->fetch(PDO::FETCH_NUM);
        if(Decimal::compare(Decimal::add((string)$postedNet,(string)$credit['net_amount'],2),(string)$expense['net_amount'],2)>0||
           Decimal::compare(Decimal::add((string)$postedTax,(string)$credit['tax_amount'],2),(string)$expense['tax_amount'],2)>0){
            throw new RuntimeException('Credit exceeds the remaining net or tax amount.');
        }
    }

    private static function postedExpenseCredits(PDO $pdo,int $id):string{$q=$pdo->prepare("SELECT COALESCE(SUM(total_amount),0) FROM finance_expense_credits WHERE expense_id=? AND status='Posted'");$q->execute([$id]);return(string)$q->fetchColumn();}
    private static function expense(PDO $pdo,int $id,bool $lock):array{$q=$pdo->prepare('SELECT * FROM finance_expenses WHERE id=?'.($lock?' FOR UPDATE':''));$q->execute([$id]);$r=$q->fetch();if(!$r)throw new RuntimeException('Expense not found.');return$r;}
    private static function advance(PDO $pdo,int $id,bool $lock):array{$q=$pdo->prepare('SELECT * FROM employee_advances WHERE id=?'.($lock?' FOR UPDATE':''));$q->execute([$id]);$r=$q->fetch();if(!$r)throw new RuntimeException('Employee advance not found.');return$r;}
    private static function taxCode(PDO $pdo,int $id,string $date):array{$q=$pdo->prepare('SELECT * FROM finance_tax_codes WHERE id=? AND active=1 AND valid_from<=? AND (valid_until IS NULL OR valid_until>=?)');$q->execute([$id,$date,$date]);$r=$q->fetch();if(!$r)throw new RuntimeException('Select a valid VAT code for the expense date.');return$r;}
    private static function aedRate(PDO $pdo,string $currency,string $date):string{if($currency==='AED')return'1.0000000000';return Decimal::divide('1',FinancePolicyService::rateFor($pdo,'AED',$currency,$date),10);}
    private static function toAed(string $amount,string $rate):string{return Decimal::multiply($amount,$rate,2);}
    private static function date(string $date,string $label):string{if(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$date)||!checkdate((int)substr($date,5,2),(int)substr($date,8,2),(int)substr($date,0,4)))throw new InvalidArgumentException('Enter a valid '.$label.' date.');return$date;}
    private static function document(array $document):array{$content=(string)($document['content']??'');$name=trim((string)($document['name']??''));if($name===''||$content==='')throw new InvalidArgumentException('Attach the source receipt, invoice or credit document.');if(strlen($content)>10485760)throw new InvalidArgumentException('Evidence must not exceed 10 MB.');if(str_starts_with($content,'%PDF-'))$mime='application/pdf';elseif(str_starts_with($content,"\xFF\xD8\xFF"))$mime='image/jpeg';elseif(str_starts_with($content,"\x89PNG\r\n\x1A\n"))$mime='image/png';else throw new InvalidArgumentException('Evidence must be a PDF, JPEG or PNG file.');return['name'=>substr(basename($name),0,255),'mime'=>$mime,'sha'=>hash('sha256',$content),'content'=>$content];}
    private static function expenseEvent(PDO $pdo,int $id,?string $from,?string $to,string $action,string $note,int $actor):void{$pdo->prepare('INSERT INTO finance_expense_events(expense_id,from_status,to_status,action_key,note,actor_id,recorded_at) VALUES(?,?,?,?,?,?,?)')->execute([$id,$from,$to??$from??'Posted',$action,substr($note,0,2000),$actor,date('Y-m-d H:i:s')]);}
    private static function advanceEvent(PDO $pdo,int $id,?string $from,?string $to,string $action,string $note,int $actor):void{$status=$to??$from;if($status===null){$q=$pdo->prepare('SELECT status FROM employee_advances WHERE id=?');$q->execute([$id]);$status=(string)$q->fetchColumn();}$pdo->prepare('INSERT INTO employee_advance_events(advance_id,from_status,to_status,action_key,note,actor_id,recorded_at) VALUES(?,?,?,?,?,?,?)')->execute([$id,$from,$status,$action,substr($note,0,2000),$actor,date('Y-m-d H:i:s')]);}
}
