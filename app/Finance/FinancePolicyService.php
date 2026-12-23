<?php

declare(strict_types=1);

final class FinancePolicyService
{
    public static function createExchangeRate(PDO $pdo, array $data, int $actorId): int
    {
        $base=self::currency($data['base_currency']??''); $quote=self::currency($data['quote_currency']??'');
        if ($base===$quote) throw new InvalidArgumentException('Choose two different currencies.');
        $rate=Decimal::normalize((string)($data['rate']??''),10);
        if (Decimal::compare($rate,'0',10)<=0) throw new InvalidArgumentException('Exchange rate must be greater than zero.');
        $date=(string)($data['effective_date']??'');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/',$date)||!checkdate((int)substr($date,5,2),(int)substr($date,8,2),(int)substr($date,0,4))) throw new InvalidArgumentException('Enter a valid effective date.');
        $note=trim((string)($data['source_note']??'')); if(strlen($note)>500)throw new InvalidArgumentException('Source note is too long.');
        self::assertCurrencyExists($pdo,$base); self::assertCurrencyExists($pdo,$quote);
        $now=date('Y-m-d H:i:s');
        $pdo->beginTransaction();
        try {
            $q=$pdo->prepare("INSERT INTO finance_exchange_rates(base_currency,quote_currency,rate,effective_date,status,source_note,created_by,version,created_at,updated_at) VALUES(?,?,?,?,'Draft',?,?,1,?,?)");
            $q->execute([$base,$quote,$rate,$date,$note,$actorId,$now,$now]); $id=(int)$pdo->lastInsertId();
            self::recordEvent($pdo,'exchange_rate',(string)$id,'created',null,['base'=>$base,'quote'=>$quote,'rate'=>$rate,'effective_date'=>$date,'status'=>'Draft'],$actorId);
            $pdo->commit(); return $id;
        } catch(Throwable $e) { if($pdo->inTransaction())$pdo->rollBack(); throw $e; }
    }

    public static function approveExchangeRate(PDO $pdo,int $id,int $actorId): void
    {
        $pdo->beginTransaction();
        try {
            $q=$pdo->prepare('SELECT * FROM finance_exchange_rates WHERE id=? FOR UPDATE');$q->execute([$id]);$row=$q->fetch();
            if(!$row)throw new RuntimeException('Exchange rate not found.');
            if($row['status']!=='Draft')throw new RuntimeException('Only a Draft exchange rate can be approved.');
            $now=date('Y-m-d H:i:s');$pdo->prepare("UPDATE finance_exchange_rates SET status='Approved',approved_by=?,approved_at=?,version=version+1,updated_at=? WHERE id=?")->execute([$actorId,$now,$now,$id]);
            self::recordEvent($pdo,'exchange_rate',(string)$id,'approved',$row,['status'=>'Approved','approved_by'=>$actorId,'approved_at'=>$now],$actorId);
            $pdo->commit();
        } catch(Throwable $e) { if($pdo->inTransaction())$pdo->rollBack(); throw $e; }
    }

    public static function rateFor(PDO $pdo,string $base,string $quote,string $date): string
    {
        $base=self::currency($base);$quote=self::currency($quote);if($base===$quote)return'1.0000000000';
        $q=$pdo->prepare("SELECT rate FROM finance_exchange_rates WHERE base_currency=? AND quote_currency=? AND status='Approved' AND effective_date<=? ORDER BY effective_date DESC,id DESC LIMIT 1");$q->execute([$base,$quote,$date]);$rate=$q->fetchColumn();
        if($rate===false)throw new RuntimeException('No approved exchange rate exists for the requested date.');return (string)$rate;
    }

    public static function calculateTax(string $net,string $rate): string
    {
        return Decimal::divide(Decimal::multiply($net,$rate,8),'100',2);
    }

    public static function recordEvent(PDO $pdo,string $type,string $key,string $action,?array $before,?array $after,int $actor): void
    {
        $q=$pdo->prepare('INSERT INTO finance_policy_events(entity_type,entity_key,action_key,before_json,after_json,actor_id,recorded_at) VALUES(?,?,?,?,?,?,?)');
        $q->execute([$type,$key,$action,$before===null?null:json_encode($before,JSON_THROW_ON_ERROR),$after===null?null:json_encode($after,JSON_THROW_ON_ERROR),$actor,date('Y-m-d H:i:s')]);
    }

    private static function currency(string $value): string { $value=strtoupper(trim($value));if(!preg_match('/^[A-Z]{3}$/',$value))throw new InvalidArgumentException('Invalid currency code.');return$value; }
    private static function assertCurrencyExists(PDO $pdo,string $code): void { $q=$pdo->prepare('SELECT COUNT(*) FROM finance_currencies WHERE code=? AND active=1');$q->execute([$code]);if(!(int)$q->fetchColumn())throw new InvalidArgumentException("Currency {$code} is not active."); }
}
