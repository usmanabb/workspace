<?php
declare(strict_types=1);

use Dompdf\Dompdf;
use Dompdf\Options;

final class ServiceVisits
{
    public static function mayRecord(PDO $pdo,array $user,array $ticket): bool
    {
        return $ticket['status']==='In progress'
            && (int)$ticket['assigned_to']===(int)$user['id']
            && Authorization::allows($pdo,$user,'operations.tickets.work',$ticket);
    }

    public static function record(PDO $pdo,array $user,int $ticketId,array $data,array $photos): int
    {
        if (!$pdo->inTransaction()) {
            throw new LogicException('Recording a visit requires a transaction.');
        }
        $query=$pdo->prepare('SELECT t.id,t.title,t.site,t.status,t.assigned_to,o.legal_name customer
            FROM service_tickets t JOIN crm_organizations o ON o.id=t.organization_id WHERE t.id=? FOR UPDATE');
        $query->execute([$ticketId]);
        $ticket=$query->fetch();
        if (!$ticket || !Authorization::allows($pdo,$user,'operations.tickets.view',$ticket)) {
            throw new DomainException('The ticket is unavailable.');
        }
        $key=$data['submission_key']??'';
        if (!is_string($key) || !preg_match('/^[a-f0-9]{32}$/D',$key)) {
            throw new DomainException('Reload the visit form and submit again.');
        }
        $query=$pdo->prepare('SELECT id FROM service_visits WHERE ticket_id=? AND submission_key=? AND recorded_by=?');
        $query->execute([$ticketId,$key,$user['id']]);
        if ($existing=$query->fetchColumn()) { return (int)$existing; }
        if (!self::mayRecord($pdo,$user,$ticket)) {
            throw new DomainException('Only the assigned Engineer can record a visit on an in-progress ticket.');
        }
        $started=self::date($data['started_at']??'');
        $ended=self::date($data['ended_at']??'');
        $now=new DateTimeImmutable();
        if ($ended<=$started || $ended>$now) {
            throw new DomainException('The visit must end after it starts and by the current time.');
        }
        $work=self::text($data['work_notes']??'',4000,true);
        $materials=self::text($data['materials']??'',2000);
        $name=self::text($data['acknowledgement_name']??'',160);
        $reference=self::text($data['acknowledgement_reference']??'',255);
        if (($name==='')!==($reference==='')) {
            throw new DomainException('Provide both the acknowledgement name and the confirmation method or reference.');
        }
        if (count($photos)>3) { throw new DomainException('Attach up to three photos.'); }
        $images=[];
        foreach ($photos as $bytes) {
            if (!is_string($bytes) || strlen($bytes)>2097152) {
                throw new DomainException('Each photo must be at most 2 MB.');
            }
            $info=@getimagesizefromstring($bytes);
            if (!$info || !in_array($info['mime'],['image/jpeg','image/png'],true) || $info[0]*$info[1]>12000000) {
                throw new DomainException('Photos must be JPEG or PNG with up to 12 megapixels.');
            }
            $images[]=[$info['mime'],hash('sha256',$bytes),$bytes];
        }
        $query=$pdo->prepare('INSERT INTO service_visits(ticket_id,submission_key,recorded_by,recorded_at,started_at,ended_at,work_notes,materials,
            acknowledgement_name,acknowledgement_reference) VALUES(?,?,?,?,?,?,?,?,?,?)');
        $format='Y-m-d H:i:s';
        $query->execute([$ticketId,$key,$user['id'],$now->format($format),$started->format($format),$ended->format($format),$work,$materials,$name,$reference]);
        $id=(int)$pdo->lastInsertId();
        $pdf=self::render($id,$ticket,(string)$user['display_name'],$started,$ended,$work,$materials,$name,$reference,count($images));
        $pdo->prepare('UPDATE service_visits SET pdf_blob=?,pdf_sha256=? WHERE id=?')->execute([$pdf,hash('sha256',$pdf),$id]);
        $query=$pdo->prepare('INSERT INTO service_visit_photos(visit_id,mime_type,sha256,image_blob) VALUES(?,?,?,?)');
        foreach ($images as $image) { $query->execute([$id,...$image]); }
        $pdo->prepare("INSERT INTO service_ticket_events(ticket_id,action_key,from_status,to_status,assignee_before,assignee_after,note,actor_id,recorded_at)
            VALUES(?,'visit_recorded','In progress','In progress',?,?,?,?,?)")
            ->execute([$ticketId,$user['id'],$user['id'],'Service visit #'.$id,$user['id'],$now->format($format)]);
        $pdo->prepare('UPDATE service_tickets SET updated_at=?,version=version+1 WHERE id=?')->execute([$now->format($format),$ticketId]);
        return $id;
    }

    private static function render(int $id,array $ticket,string $engineer,DateTimeImmutable $started,DateTimeImmutable $ended,
        string $work,string $materials,string $name,string $reference,int $photoCount): string
    {
        $escape=static fn($value)=>htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $section=static fn($title,$content)=>'<h2>'.$escape($title).'</h2><p>'.nl2br($escape($content)).'</p>';
        $html='<html><head><meta charset="UTF-8"><style>
            @page{margin:42pt 42pt 48pt}body{font-family:DejaVu Sans,sans-serif;font-size:10pt;color:#18273a}
            h1{font-size:24pt;margin:4pt 0 8pt}h2{font-size:12pt;margin:18pt 0 4pt;color:#145578;page-break-after:avoid}
            p{margin:0 0 7pt;line-height:1.45;overflow-wrap:break-word;word-wrap:break-word}
            .brand{color:#145578;font-weight:bold;letter-spacing:1pt}.details{padding:10pt 12pt;background:#edf5f9;margin:12pt 0}
            </style></head><body><p class="brand">DUBAI TECH</p><h1>Service visit report</h1>';
        $html.='<p>Visit #'.$id.' | Ticket #'.$ticket['id'].' | '.$escape($ticket['title']).'</p>';
        $html.='<div class="details"><p><strong>Organisation</strong> '.$escape($ticket['customer']).'</p>';
        if ($ticket['site']!=='') { $html.='<p><strong>Site</strong> '.$escape($ticket['site']).'</p>'; }
        $html.='<p><strong>Engineer</strong> '.$escape($engineer).'</p><p><strong>Visit (Dubai time)</strong> '
            .$started->format('d M Y H:i').' to '.$ended->format('d M Y H:i').' | '
            .intdiv($ended->getTimestamp()-$started->getTimestamp(),60).' minutes</p></div>';
        $html.=$section('Work performed',$work).$section('Materials',$materials!==''?$materials:'None recorded');
        $html.=$section('Customer acknowledgement',$name===''?'Pending':$name.' - '.$reference);
        if ($photoCount) { $html.='<p>Photos retained in the service desk: '.$photoCount.'</p>'; }
        $html.='</body></html>';
        $options=new Options();
        $options->set('isRemoteEnabled',false);
        $dompdf=new Dompdf($options);
        $dompdf->loadHtml($html,'UTF-8');
        $dompdf->setPaper('A4');
        $dompdf->render();
        $dompdf->getCanvas()->page_text(42,810,'Visit #'.$id.' | Page {PAGE_NUM} of {PAGE_COUNT}',null,8,[0.26,0.32,0.40]);
        return $dompdf->output();
    }

    private static function date(mixed $value): DateTimeImmutable
    {
        $date=is_string($value)?DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$value):false;
        if (!$date || $date->format('Y-m-d\TH:i')!==$value) {
            throw new DomainException('Enter valid visit start and end times.');
        }
        return $date;
    }

    private static function text(mixed $value,int $limit,bool $required=false): string
    {
        if (!is_string($value) || mb_strlen(trim($value))>$limit || ($required && trim($value)==='')) {
            throw new DomainException('Complete the required visit fields within their length limits.');
        }
        return trim($value);
    }
}
