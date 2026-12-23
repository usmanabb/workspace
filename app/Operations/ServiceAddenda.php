<?php
declare(strict_types=1);

use Dompdf\Dompdf;
use Dompdf\Options;

final class ServiceAddenda
{
    public static function maySubmit(PDO $pdo,array $actor,array $ticket): bool
    {
        return Authorization::allows($pdo,$actor,'operations.tickets.assign',$ticket)
            || ((int)$ticket['assigned_to']===(int)$actor['id'] && Authorization::allows($pdo,$actor,'operations.tickets.work',$ticket));
    }

    public static function submit(PDO $pdo,array $actor,int $ticketId,int $visitId,array $data,?string $evidence): int
    {
        [$ticket,$visit]=self::context($pdo,$actor,$ticketId,$visitId);
        if (!self::maySubmit($pdo,$actor,$ticket)) { throw new DomainException('Only the assigned Engineer or dispatch administrator can submit an addendum.'); }
        $key=$data['submission_key']??'';
        if (!is_string($key) || !preg_match('/^[a-f0-9]{32}$/D',$key)) { throw new DomainException('Reload the submission form.'); }
        $query=$pdo->prepare('SELECT id FROM service_visit_addenda WHERE visit_id=? AND submission_key=? AND submitted_by=?');
        $query->execute([$visitId,$key,$actor['id']]);
        if ($existing=$query->fetchColumn()) { return (int)$existing; }
        $kind=$data['kind']??'';
        if (!in_array($kind,['Acknowledgement','Correction'],true)) { throw new DomainException('Choose an addendum type.'); }
        $name=$kind==='Acknowledgement'?self::text($data['representative']??'',160,true):'';
        $date=null;
        $reference=self::text($data['reference']??'',255);
        if ($evidence!==null && (strlen($evidence)>2097152 || !str_starts_with($evidence,'%PDF-'))) {
            throw new DomainException('Evidence must be a PDF of up to 2 MB.');
        }
        if ($kind==='Acknowledgement') {
            $date=self::text($data['acknowledged_on']??'',10,true);
            $parsed=DateTimeImmutable::createFromFormat('!Y-m-d',$date);
            if (!$parsed || $parsed->format('Y-m-d')!==$date || $date>date('Y-m-d') || $date<substr($visit['ended_at'],0,10)) {
                throw new DomainException('Acknowledgement must be dated from the visit date through today.');
            }
            if ($reference==='' && $evidence===null) { throw new DomainException('Provide a customer evidence reference or attach a PDF.'); }
        }
        $details=self::text($data['explanation']??'',3000,$kind==='Correction');
        $correctionReason=$kind==='Correction'?self::text($data['correction_reason']??'',500,true):'';
        $supersedes=(int)($data['supersedes_id']??0)?:null;
        self::checkPredecessor($pdo,$visitId,$supersedes,$kind);
        $query=$pdo->prepare('INSERT INTO service_visit_addenda(visit_id,submission_key,kind,original_sha256,supersedes_id,
            customer_representative,acknowledged_on,evidence_reference,evidence_blob,evidence_sha256,explanation,correction_reason,submitted_by,submitted_at)
            VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
        $query->execute([$visitId,$key,$kind,$visit['pdf_sha256'],$supersedes,$name,$date,$reference,$evidence,
            $evidence===null?null:hash('sha256',$evidence),$details,$correctionReason,$actor['id'],date('Y-m-d H:i:s')]);
        $id=(int)$pdo->lastInsertId();
        self::event($pdo,$ticket,$actor,'addendum_submitted',$id);
        return $id;
    }

    public static function decide(PDO $pdo,array $actor,int $ticketId,int $visitId,int $id,string $action,mixed $note): void
    {
        [$ticket,$visit]=self::context($pdo,$actor,$ticketId,$visitId);
        if (!Authorization::allows($pdo,$actor,'operations.tickets.assign',$ticket)) { throw new DomainException('Dispatch administrator access is required.'); }
        $query=$pdo->prepare('SELECT a.id,a.kind,a.status,a.original_sha256,a.supersedes_id,a.customer_representative,a.acknowledged_on,
            a.evidence_reference,a.explanation,a.correction_reason,u.display_name AS submitted_name FROM service_visit_addenda a
            JOIN auth_users u ON u.id=a.submitted_by WHERE a.id=? AND a.visit_id=? FOR UPDATE');
        $query->execute([$id,$visitId]);
        $row=$query->fetch();
        if (!$row || $row['status']!=='Submitted' || !in_array($action,['issue','reject'],true)) {
            throw new DomainException('Only a submitted addendum may be reviewed.');
        }
        $note=self::text($note,500,true);
        $now=date('Y-m-d H:i:s');
        if ($action==='issue') {
            self::checkPredecessor($pdo,$visitId,$row['supersedes_id']===null?null:(int)$row['supersedes_id'],$row['kind']);
            if (!hash_equals($row['original_sha256'],$visit['pdf_sha256'])
                || !hash_equals($visit['pdf_sha256'],hash('sha256',$visit['pdf_blob']))) {
                throw new DomainException('The original report failed integrity verification.');
            }
            $pdf=self::render($ticket,$visit,$row,(string)$actor['display_name'],$now);
            $pdo->prepare("UPDATE service_visit_addenda SET status='Issued',decided_by=?,decided_at=?,decision_note=?,pdf_blob=?,pdf_sha256=? WHERE id=?")
                ->execute([$actor['id'],$now,$note,$pdf,hash('sha256',$pdf),$id]);
        } else {
            $pdo->prepare("UPDATE service_visit_addenda SET status='Rejected',decided_by=?,decided_at=?,decision_note=? WHERE id=?")
                ->execute([$actor['id'],$now,$note,$id]);
        }
        self::event($pdo,$ticket,$actor,'addendum_'.$action,$id);
    }

    private static function context(PDO $pdo,array $actor,int $ticketId,int $visitId): array
    {
        if (!$pdo->inTransaction()) { throw new LogicException('Addendum changes require a transaction.'); }
        $query=$pdo->prepare('SELECT * FROM service_tickets WHERE id=? FOR UPDATE');
        $query->execute([$ticketId]);
        $ticket=$query->fetch();
        if (!$ticket || !Authorization::allows($pdo,$actor,'operations.tickets.view',$ticket)) { throw new DomainException('The ticket is unavailable.'); }
        $query=$pdo->prepare('SELECT id,ended_at,pdf_sha256,pdf_blob FROM service_visits WHERE ticket_id=? AND id=? FOR UPDATE');
        $query->execute([$ticketId,$visitId]);
        $visit=$query->fetch();
        if (!$visit || !$visit['pdf_blob'] || !$visit['pdf_sha256']) { throw new DomainException('An issued service visit report is required.'); }
        return [$ticket,$visit];
    }

    private static function checkPredecessor(PDO $pdo,int $visit,?int $previous,string $kind): void
    {
        if (!$previous) { return; }
        if ($kind!=='Correction') { throw new DomainException('Only a correction may supersede an addendum.'); }
        $query=$pdo->prepare("SELECT id FROM service_visit_addenda WHERE id=? AND visit_id=? AND status='Issued' FOR UPDATE");
        $query->execute([$previous,$visit]);
        if (!$query->fetchColumn()) { throw new DomainException('Choose an issued addendum from this visit.'); }
        $query=$pdo->prepare("SELECT id FROM service_visit_addenda WHERE supersedes_id=? AND status='Issued' FOR UPDATE");
        $query->execute([$previous]);
        if ($query->fetchColumn()) { throw new DomainException('This addendum already has an issued correction.'); }
    }

    private static function render(array $ticket,array $visit,array $row,string $reviewer,string $now): string
    {
        $e=static fn($value)=>htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $html='<html><head><meta charset="UTF-8"><style>
            @page{margin:42pt 42pt 50pt}body{font-family:DejaVu Sans,sans-serif;font-size:10pt;color:#18273a}
            h1{font-size:24pt;margin:7pt 0}h2{font-size:12pt;margin:18pt 0 5pt;color:#145578;page-break-after:avoid}
            p{line-height:1.45;margin:0 0 8pt;word-wrap:break-word}.panel{background:#edf5f9;padding:10pt 12pt}
            .brand{font-weight:bold;color:#145578;letter-spacing:1pt}.hash{font-size:8pt;font-family:monospace}
            </style></head><body><p class="brand">DUBAI TECH</p><h1>Service report addendum</h1>';
        $html.='<p>Addendum #'.$row['id'].' | '.$e($row['kind']).' | Issued '.$e($now).' Dubai time</p>';
        $html.='<div class="panel"><p><strong>Original report:</strong> Visit #'.$visit['id'].' | Ticket #'.$ticket['id'].'</p>';
        $html.='<p class="hash">Original SHA-256: '.$e($row['original_sha256']).'</p>';
        if ($row['supersedes_id']) { $html.='<p>Supersedes addendum #'.$row['supersedes_id'].'</p>'; }
        $html.='</div>';
        if ($row['kind']==='Acknowledgement') {
            $html.='<h2>Customer acknowledgement</h2><p>'.$e($row['customer_representative']).' | '.$e($row['acknowledged_on']).'</p>';
        }
        if ($row['explanation']!=='') { $html.='<h2>Details</h2><p>'.nl2br($e($row['explanation'])).'</p>'; }
        if ($row['correction_reason']!=='') { $html.='<h2>Reason for correction</h2><p>'.$e($row['correction_reason']).'</p>'; }
        if ($row['evidence_reference']!=='') { $html.='<h2>Supporting reference</h2><p>'.$e($row['evidence_reference']).'</p>'; }
        $html.='<h2>Review</h2><p>Recorded by '.$e($row['submitted_name']).' | Approved by '.$e($reviewer).'</p></body></html>';
        $options=new Options();
        $options->set('isRemoteEnabled',false);
        $pdf=new Dompdf($options);
        $pdf->loadHtml($html,'UTF-8');
        $pdf->setPaper('A4');
        $pdf->render();
        $pdf->getCanvas()->page_text(42,810,'Addendum #'.$row['id'].' | Page {PAGE_NUM} of {PAGE_COUNT}',null,8,[0.26,0.32,0.40]);
        return $pdf->output();
    }

    private static function text(mixed $value,int $limit,bool $required=false): string
    {
        $value=is_string($value)?trim($value):'';
        if (mb_strlen($value)>$limit || ($value==='' && $required)) { throw new DomainException('Complete the required fields within their length limits.'); }
        return $value;
    }

    private static function event(PDO $pdo,array $ticket,array $actor,string $action,int $id): void
    {
        $pdo->prepare('INSERT INTO service_ticket_events(ticket_id,action_key,from_status,to_status,assignee_before,assignee_after,note,actor_id,recorded_at)
            VALUES(?,?,?,?,?,?,?,?,?)')->execute([$ticket['id'],$action,$ticket['status'],$ticket['status'],$ticket['assigned_to'],$ticket['assigned_to'],
            'Service addendum #'.$id,$actor['id'],date('Y-m-d H:i:s')]);
    }
}
