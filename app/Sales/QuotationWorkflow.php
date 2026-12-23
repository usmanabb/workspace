<?php

declare(strict_types=1);

final class QuotationWorkflow
{
    public static function releaseOwn(PDO $pdo,array $quote,?array $workflow,int $actorId,int $revision,int $version,string $now): void
    {
        if((int)$quote['created_by']!==$actorId){
            throw new DomainException('Only the quotation creator can issue it directly.');
        }
        if(!$workflow || $workflow['workflow_state']!=='Draft' || (int)$workflow['revision_no']!==$revision
            || (int)$quote['revision_no']!==$revision || (int)$quote['version']!==$version){
            throw new DomainException('Only the current draft can be issued. Reopen the quotation and try again.');
        }
        QuotationPdfService::generate($pdo,$quote,$revision,$actorId);
        $pdo->prepare("UPDATE quotation_workflows SET workflow_state='Approved',approved_by=?,approved_at=?,decision_note='',version=version+1,updated_at=? WHERE quote_id=?")
            ->execute([$actorId,$now,$now,$quote['id']]);
        self::event($pdo,(int)$quote['id'],$revision,'Draft','Approved','released_by_sales','Issued directly by the quotation creator.',$actorId);
    }

    public const LOCKED = ['Submitted','Approved','Sent','Accepted','Declined','Expired'];

    public static function get(PDO $pdo,int $quoteId,bool $lock=false): ?array
    {
        $q=$pdo->prepare('SELECT * FROM quotation_workflows WHERE quote_id=?'.($lock?' FOR UPDATE':''));$q->execute([$quoteId]);return $q->fetch()?:null;
    }

    public static function editable(?array $workflow): bool
    {
        return $workflow===null||$workflow['workflow_state']==='Draft';
    }

    public static function ensureDraft(PDO $pdo,int $quoteId,int $revisionNo,int $actorId,?int $sourceRevision=null): void
    {
        $now=date('Y-m-d H:i:s');$q=$pdo->prepare("INSERT INTO quotation_workflows(quote_id,revision_no,workflow_state,source_revision_no,version,created_at,updated_at) VALUES(?,?,'Draft',?,1,?,?) ON DUPLICATE KEY UPDATE revision_no=VALUES(revision_no),workflow_state='Draft',source_revision_no=COALESCE(source_revision_no,VALUES(source_revision_no)),submitted_by=NULL,submitted_at=NULL,approved_by=NULL,approved_at=NULL,sent_by=NULL,sent_at=NULL,accepted_by=NULL,accepted_at=NULL,decision_note='',version=version+1,updated_at=VALUES(updated_at)");$q->execute([$quoteId,$revisionNo,$sourceRevision,$now,$now]);
        self::event($pdo,$quoteId,$revisionNo,null,'Draft','draft_saved','',$actorId);
    }

    public static function event(PDO $pdo,int $quoteId,int $revisionNo,?string $from,string $to,string $action,string $note,int $actorId): void
    {
        $q=$pdo->prepare('INSERT INTO quotation_workflow_events(quote_id,revision_no,from_state,to_state,action_key,note,actor_id,recorded_at) VALUES(?,?,?,?,?,?,?,?)');$q->execute([$quoteId,$revisionNo,$from,$to,$action,$note,$actorId,date('Y-m-d H:i:s')]);
    }
}
