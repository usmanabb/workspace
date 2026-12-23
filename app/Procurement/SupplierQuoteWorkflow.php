<?php
declare(strict_types=1);

final class SupplierQuoteWorkflow
{
    public static function get(PDO $pdo,int $quoteId,bool $lock=false): ?array { $q=$pdo->prepare('SELECT * FROM supplier_quote_workflows WHERE quote_id=?'.($lock?' FOR UPDATE':''));$q->execute([$quoteId]);return$q->fetch()?:null; }
    public static function transition(PDO $pdo,int $quoteId,string $action,int $actor,string $note=''): string
    {
        $quote=$pdo->prepare('SELECT * FROM vendor_quotes WHERE id=? FOR UPDATE');$quote->execute([$quoteId]);$row=$quote->fetch();if(!$row)throw new RuntimeException('Supplier quotation not found.');$wf=self::get($pdo,$quoteId,true);if(!$wf)throw new RuntimeException('Supplier quotation workflow is unavailable.');if((int)$wf['revision_no']!==(int)$row['revision_no'])throw new RuntimeException('Workflow revision is out of date.');$from=$wf['workflow_state'];$now=date('Y-m-d H:i:s');
        if($action==='submit'){if(!in_array($from,['Draft','Returned'],true))throw new RuntimeException('Only a Draft or Returned quotation can be submitted.');$to='Submitted';$sql='submitted_by=?,submitted_at=?,return_note=?';$params=[$actor,$now,''];}
        elseif($action==='approve'){if($from!=='Submitted')throw new RuntimeException('Only a Submitted quotation can be approved.');if((int)$wf['submitted_by']===$actor)throw new RuntimeException('The quotation submitter cannot approve their own revision.');$to='Approved';$sql='approved_by=?,approved_at=?';$params=[$actor,$now];}
        elseif($action==='return'){if($from!=='Submitted')throw new RuntimeException('Only a Submitted quotation can be returned.');if($note==='')throw new RuntimeException('Enter a return-for-changes reason.');$to='Returned';$sql='returned_by=?,returned_at=?,return_note=?';$params=[$actor,$now,$note];}
        elseif($action==='amend'){if($from!=='Approved')throw new RuntimeException('Only an Approved quotation can be amended.');if($note==='')throw new RuntimeException('Enter an amendment reason.');$newRevision=(int)$row['revision_no']+1;$pdo->prepare('UPDATE vendor_quotes SET revision_no=?,version=version+1 WHERE id=?')->execute([$newRevision,$quoteId]);$pdo->prepare('INSERT INTO supplier_quote_revisions(quote_id,revision_no,payload,total,actor_id,note,recorded_at) VALUES(?,?,?,?,?,?,?)')->execute([$quoteId,$newRevision,$row['payload'],$row['total'],$actor,$note,$now]);$pdo->prepare("UPDATE supplier_quote_workflows SET revision_no=?,workflow_state='Draft',submitted_by=NULL,submitted_at=NULL,approved_by=NULL,approved_at=NULL,returned_by=NULL,returned_at=NULL,return_note='',version=version+1 WHERE quote_id=?")->execute([$newRevision,$quoteId]);self::event($pdo,$quoteId,$newRevision,$from,'Draft','amend',$note,$actor);return'Draft';}
        else throw new RuntimeException('Invalid supplier-quotation action.');
        $params=array_merge([$to],$params,[$quoteId]);$pdo->prepare('UPDATE supplier_quote_workflows SET workflow_state=?,'.$sql.',version=version+1 WHERE quote_id=?')->execute($params);self::event($pdo,$quoteId,(int)$row['revision_no'],$from,$to,$action,$note,$actor);return$to;
    }
    public static function event(PDO $pdo,int $quoteId,int $revision,?string $from,string $to,string $action,string $note,int $actor): void { $q=$pdo->prepare('INSERT INTO supplier_quote_workflow_events(quote_id,revision_no,from_state,to_state,action_key,note,actor_id,recorded_at) VALUES(?,?,?,?,?,?,?,?)');$q->execute([$quoteId,$revision,$from,$to,$action,$note,$actor,date('Y-m-d H:i:s')]); }
}
