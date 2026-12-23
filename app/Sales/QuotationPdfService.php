<?php

declare(strict_types=1);

use Dompdf\Dompdf;
use Dompdf\Options;

final class QuotationPdfService
{
    public static function generate(PDO $pdo,array $quote,int $revisionNo,int $actorId): array
    {
        $existing=$pdo->prepare('SELECT id,verification_code,sha256,byte_size FROM quotation_pdfs WHERE quote_id=? AND revision_no=?');$existing->execute([$quote['id'],$revisionNo]);if($row=$existing->fetch())return $row;
        $q=$pdo->prepare('SELECT payload FROM quotation_revisions WHERE quote_id=? AND revision_no=?');$q->execute([$quote['id'],$revisionNo]);$payload=$q->fetchColumn();if(!$payload)throw new RuntimeException('The approved quotation revision is unavailable.');$d=json_decode($payload,true,512,JSON_THROW_ON_ERROR);$t=totals($d);$code='DTQ-'.strtoupper(bin2hex(random_bytes(8)));$company = !empty($d['company_profile_revision']) ? CompanyProfile::revision($pdo,(int)$d['company_profile_revision'],true) : null;
        $html=self::html($d,$t,$revisionNo,$code,$company);
        $options=new Options();$options->set('isRemoteEnabled',false);$options->set('isPhpEnabled',false);$options->set('defaultFont','DejaVu Sans');$dompdf=new Dompdf($options);$dompdf->loadHtml($html,'UTF-8');$dompdf->setPaper('A4','portrait');$dompdf->render();$bytes=$dompdf->output();if($bytes===''||!str_starts_with($bytes,'%PDF-'))throw new RuntimeException('The approved PDF could not be generated.');
        $file=preg_replace('/[^A-Za-z0-9._-]+/','-',(string)$d['number']).'-rev-'.$revisionNo.'.pdf';$insert=$pdo->prepare('INSERT INTO quotation_pdfs(quote_id,revision_no,verification_code,file_name,sha256,byte_size,pdf_data,generated_by,generated_at) VALUES(?,?,?,?,?,?,?,?,?)');$insert->bindValue(1,(int)$quote['id'],PDO::PARAM_INT);$insert->bindValue(2,$revisionNo,PDO::PARAM_INT);$insert->bindValue(3,$code);$insert->bindValue(4,$file);$insert->bindValue(5,hash('sha256',$bytes));$insert->bindValue(6,strlen($bytes),PDO::PARAM_INT);$insert->bindValue(7,$bytes,PDO::PARAM_LOB);$insert->bindValue(8,$actorId,PDO::PARAM_INT);$insert->bindValue(9,date('Y-m-d H:i:s'));$insert->execute();return ['id'=>(int)$pdo->lastInsertId(),'verification_code'=>$code,'sha256'=>hash('sha256',$bytes),'byte_size'=>strlen($bytes)];
    }

    private static function html(array $d,array $t,int $revisionNo,string $code,?array $company): string
    {
        $e=static fn($v):string=>htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');$rows='';foreach($d['items'] as $i=>$item)$rows.='<tr><td>'.($i+1).'</td><td>'.$e($item['part']).'</td><td>'.nl2br($e($item['description'])).'</td><td>'.$e($item['qty']).'</td><td>'.number_format((float)$item['price'],2).'</td><td>'.number_format((float)$t['lines'][$i],2).'</td></tr>';
        $logo = $company ? CompanyProfile::logoUri($company) : null;
        $brand = $logo ? '<img src="'.$e($logo).'" style="max-width:150px;max-height:52px" alt=""><br>' : '';
        $color = $company['details']['brand_color'] ?? '';
        $color = preg_match('/^#[0-9a-f]{6}$/iD',$color) ? $color : '#195f91';
        $address = $company ? '<br>'.nl2br($e($d['company_address'])).'<br>TRN: '.$e($d['company_trn']) : '';
        return '<!doctype html><html><head><meta charset="utf-8"><style>@page{margin:14mm}body{font-family:DejaVu Sans,sans-serif;color:#172b3f;font-size:10px}h1{text-align:center;color:'.$color.';font-size:20px}.head{border-bottom:3px solid '.$color.';padding-bottom:10px}.number{float:right;font-size:25px;color:#4472c4}.meta{width:100%;margin:18px 0}.meta td{vertical-align:top;width:50%}table.items{width:100%;border-collapse:collapse}.items th{background:'.$color.';color:#fff;padding:7px}.items td{border:1px solid #d8e1e8;padding:7px}.items td:nth-last-child(-n+3){text-align:right}.totals{margin:12px 0 0 auto;width:45%;border-collapse:collapse}.totals td{padding:5px;border-bottom:1px solid #d8e1e8}.totals td:last-child{text-align:right}.terms{margin-top:20px}.verify{margin-top:25px;border-top:1px solid #ccd7e0;padding-top:8px;color:#526d82;font-size:8px}</style></head><body><div class="head"><span class="number">'.$e($d['number']).'</span>'.$brand.'<b>'.$e($d['company']).'</b><br>'.$e($d['company_email']).' · '.$e($d['company_phone']).$address.'</div><table class="meta"><tr><td><b>To:</b><br>'.$e($d['customer']).'<br>'.$e($d['contact']).'<br>'.nl2br($e($d['address'])).'<br>'.$e($d['email']).'<br>'.$e($d['phone']).'</td><td><b>Reference:</b> '.$e($d['reference']).'<br><b>Date:</b> '.$e($d['date']).'<br><b>Valid until:</b> '.$e($d['expiry']).'<br><b>Revision:</b> '.$revisionNo.'</td></tr></table><h1>'.$e($d['title']).'</h1><table class="items"><thead><tr><th>#</th><th>Part</th><th>Description</th><th>Qty</th><th>Unit '.$e($d['currency']).'</th><th>Total '.$e($d['currency']).'</th></tr></thead><tbody>'.$rows.'</tbody></table><table class="totals"><tr><td>Subtotal</td><td>'.number_format($t['subtotal'],2).'</td></tr><tr><td>Discount</td><td>'.number_format((float)$d['discount'],2).'</td></tr><tr><td>VAT</td><td>'.number_format($t['tax'],2).'</td></tr><tr><td><b>Grand total</b></td><td><b>'.number_format($t['total'],2).'</b></td></tr></table><div class="terms"><b>Payment terms:</b> '.nl2br($e($d['payment'])).'<br><br><b>Warranty:</b> '.nl2br($e($d['warranty'])).'<br><br><b>Notes:</b> '.nl2br($e($d['notes'])).'</div><div class="verify">Approved revision '.$revisionNo.' · Verification reference '.$e($code).' · Generated by DubaiTech Workspace</div></body></html>';
    }
}
