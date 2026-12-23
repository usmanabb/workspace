<?php
declare(strict_types=1);

final class AmcVisitUsage
{
    public static function record(PDO $pdo,array $user,int $contractId,int $visitId,?int $assetId,mixed $note): int
    {
        $term=self::lockTerm($pdo,$user,$contractId);
        if ($term['status']!=='Confirmed' || $term['included_visits']===null) {
            throw new DomainException('A confirmed term with a visit allowance is required.');
        }
        $note=self::note($note);
        $query=$pdo->prepare('SELECT v.started_at,v.ended_at,t.organization_id,(v.pdf_blob IS NOT NULL AND v.pdf_sha256<>\'\') AS completed
            FROM service_visits v JOIN service_tickets t ON t.id=v.ticket_id WHERE v.id=? FOR UPDATE');
        $query->execute([$visitId]);
        $visit=$query->fetch();
        if (!$visit || !$visit['completed'] || (int)$visit['organization_id']!==(int)$term['organization_id']) {
            throw new DomainException('Select a completed visit for this organisation.');
        }
        if (substr($visit['started_at'],0,10)<$term['starts_on'] || substr($visit['ended_at'],0,10)>$term['ends_on']) {
            throw new DomainException('The full visit must fall within the term dates.');
        }
        $query=$pdo->prepare('SELECT item_id FROM amc_overage_visits WHERE visit_id=? AND active_slot=1 FOR UPDATE');
        $query->execute([$visitId]);
        if ($query->fetchColumn()) {
            throw new DomainException('Finance must release the active overage entry before including this visit.');
        }
        if ($term['coverage_type']==='Assets') {
            $query=$pdo->prepare('SELECT a.id,a.commissioned_date,a.retired_at FROM amc_contract_assets l JOIN customer_assets a ON a.id=l.asset_id
                WHERE l.contract_id=? AND l.asset_id=? FOR UPDATE');
            $query->execute([$contractId,$assetId]);
            $asset=$query->fetch();
            if (!$asset || ($asset['commissioned_date']!==null && $asset['commissioned_date']>substr($visit['started_at'],0,10))
                || ($asset['retired_at']!==null && $asset['retired_at']<=$visit['ended_at'])) {
                throw new DomainException('Select a covered asset that was in service through the visit.');
            }
        } else {
            $assetId=null;
        }
        $query=$pdo->prepare('SELECT id,contract_id,asset_id FROM amc_visit_usage WHERE visit_id=? AND active_slot=1 FOR UPDATE');
        $query->execute([$visitId]);
        if ($existing=$query->fetch()) {
            if ((int)$existing['contract_id']===$contractId && (int)$existing['asset_id']===(int)$assetId) {
                return (int)$existing['id'];
            }
            throw new DomainException('This visit is already recorded against an allowance. Reverse that entry before moving it.');
        }
        $query=$pdo->prepare('SELECT COUNT(*) FROM amc_visit_usage WHERE contract_id=? AND active_slot=1 FOR UPDATE');
        $query->execute([$contractId]);
        if ((int)$query->fetchColumn()>=(int)$term['included_visits']) {
            throw new DomainException('This term has no remaining included visits.');
        }
        $pdo->prepare('INSERT INTO amc_visit_usage(contract_id,visit_id,asset_id,evidence_note,recorded_by,recorded_at) VALUES(?,?,?,?,?,?)')
            ->execute([$contractId,$visitId,$assetId,$note,$user['id'],date('Y-m-d H:i:s')]);
        return (int)$pdo->lastInsertId();
    }

    public static function reverse(PDO $pdo,array $user,int $contractId,int $usageId,mixed $reason): void
    {
        self::lockTerm($pdo,$user,$contractId);
        $reason=self::note($reason);
        $query=$pdo->prepare('UPDATE amc_visit_usage SET active_slot=NULL,reversed_by=?,reversed_at=?,reversal_reason=?
            WHERE id=? AND contract_id=? AND active_slot=1');
        $query->execute([$user['id'],date('Y-m-d H:i:s'),$reason,$usageId,$contractId]);
        if (!$query->rowCount()) { throw new DomainException('The active usage entry could not be found for this term.'); }
    }

    private static function lockTerm(PDO $pdo,array $user,int $id): array
    {
        if (Authorization::scope($pdo,(int)$user['id'],'operations.amc.manage')!=='all') {
            throw new DomainException('AMC administrator access is required.');
        }
        if (!$pdo->inTransaction()) { throw new LogicException('AMC usage changes require a transaction.'); }
        $query=$pdo->prepare('SELECT * FROM amc_contracts WHERE id=? FOR UPDATE');
        $query->execute([$id]);
        return $query->fetch()?:throw new DomainException('The AMC term is unavailable.');
    }

    private static function note(mixed $value): string
    {
        $text=is_string($value)?trim($value):'';
        if ($text==='' || mb_strlen($text)>500) { throw new DomainException('Enter a reason or evidence note of up to 500 characters.'); }
        return $text;
    }
}
