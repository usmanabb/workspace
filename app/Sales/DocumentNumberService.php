<?php

declare(strict_types=1);

final class DocumentNumberService
{
    public static function reserve(PDO $pdo, string $sequenceKey, int $userId, string $documentType): array
    {
        $q=$pdo->prepare('SELECT * FROM document_number_sequences WHERE sequence_key=? AND active=1 FOR UPDATE');$q->execute([$sequenceKey]);$sequence=$q->fetch();if(!$sequence)throw new RuntimeException('The automatic document-number sequence is unavailable.');
        $now=new DateTimeImmutable('now');$resetKey=self::resetKey((string)$sequence['reset_policy'],$now);$next=(int)$sequence['next_number'];if($resetKey!==null&&$resetKey!==$sequence['last_reset_key'])$next=1;
        for($attempt=0;$attempt<100;$attempt++,$next++){$number=self::format($sequence,$next,$now);$exists=$pdo->prepare('SELECT (SELECT COUNT(*) FROM quotations WHERE number=?) + (SELECT COUNT(*) FROM document_numbers WHERE document_number=?)');$exists->execute([$number,$number]);if((int)$exists->fetchColumn()>0)continue;$insert=$pdo->prepare('INSERT INTO document_numbers(sequence_id,document_number,document_type,reserved_by,reserved_at) VALUES(?,?,?,?,?)');$insert->execute([$sequence['id'],$number,$documentType,$userId,$now->format('Y-m-d H:i:s')]);$reservationId=(int)$pdo->lastInsertId();$pdo->prepare('UPDATE document_number_sequences SET next_number=?,last_reset_key=?,version=version+1,updated_at=? WHERE id=?')->execute([$next+1,$resetKey,$now->format('Y-m-d H:i:s'),$sequence['id']]);return ['number'=>$number,'reservation_id'=>$reservationId];}
        throw new RuntimeException('No available document number could be generated. Review the sequence configuration.');
    }

    public static function commit(PDO $pdo,int $reservationId,int $documentId): void
    {
        $q=$pdo->prepare('UPDATE document_numbers SET document_id=?,committed_at=? WHERE id=? AND committed_at IS NULL');$q->execute([$documentId,date('Y-m-d H:i:s'),$reservationId]);if(!$q->rowCount())throw new RuntimeException('The document-number reservation could not be committed.');
    }

    private static function format(array $sequence,int $number,DateTimeImmutable $date): string
    {
        $tokens=['{YYYY}'=>$date->format('Y'),'{YY}'=>$date->format('y'),'{MM}'=>$date->format('m')];$prefix=strtr((string)$sequence['prefix'],$tokens);$suffix=strtr((string)$sequence['suffix'],$tokens);return $prefix.str_pad((string)$number,(int)$sequence['padding'],'0',STR_PAD_LEFT).$suffix;
    }

    private static function resetKey(string $policy,DateTimeImmutable $date): ?string
    {
        return match($policy){'year'=>$date->format('Y'),'month'=>$date->format('Y-m'),'none'=>null,default=>throw new RuntimeException('Invalid document-number reset policy.')};
    }
}
