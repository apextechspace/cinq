<?php
use PHPMailer\PHPMailer\PHPMailer;
require_once __DIR__.'/core.php';
foreach(['Exception','SMTP','PHPMailer'] as $class)require_once __DIR__."/mail/$class.php";
function prepareMail(array $job):PHPMailer{
    $mail=new PHPMailer(true);
    $mail->isSMTP();
    $mail->Host=requiredConfig('MAIL_HOST');
    $mail->Port=(int)cfg('MAIL_PORT','465');
    $mail->SMTPAuth=true;
    $mail->SMTPSecure=$mail->Port===465?PHPMailer::ENCRYPTION_SMTPS:PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Username=requiredConfig('MAIL_USERNAME');
    $mail->Password=requiredConfig('MAIL_PASSWORD');
    $mail->Timeout=12;
    $mail->CharSet='UTF-8';
    $mail->setFrom(cfg('MAIL_FROM_ADDRESS',$mail->Username),'CINQ Plaza');
    $mail->addAddress($job['recipient']);
    $mail->addReplyTo($job['reply_address']);
    $mail->Subject=$job['subject'];
    $mail->isHTML(true);
    $mail->AltBody=$job['body'];
    $mail->Body='<div style="max-width:580px;margin:auto;font:16px/1.6 Arial;color:#2a2c3b"><div style="padding:22px;background:#f5f3e9"><img width="105" src="https://www.cinqplaza.com/cinq-plaza.png" alt="CINQ Plaza"></div><div style="padding:24px">'.nl2br(e($job['body'])).'</div><div style="padding:18px;background:#2a2c3b;color:#fff">CINQ Plaza · Kaduna<br>Managed by Insignia Properties Limited</div></div>';
    if(preg_match('/^(Leasing enquiry|Viewing request) received \| (CINQ-[A-F0-9]{12})$/D',$job['subject'],$parts)){
        $logo=dirname(__DIR__).'/cinq-plaza.png';
        $src='https://www.cinqplaza.com/cinq-plaza.png';
        if(is_readable($logo)&&$mail->addEmbeddedImage($logo,'plaza@cinqplaza.com','cinq-plaza.png'))$src='cid:plaza@cinqplaza.com';
        $title=$parts[1].' received';
        $ref=$parts[2];
        $copy=nl2br(e($job['body']));
        $mail->AltBody="$title\nReference: $ref\n\n".$job['body']."\n\nCINQ Plaza · Kaduna\nInsignia Properties Limited\nhello@cinqplaza.com";
        $mail->Body=<<<HTML
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head>
<body style="margin:0;background:#f6f5ef;padding:24px 8px">
<table role="presentation" align="center" width="100%" cellpadding="0" cellspacing="0" style="max-width:580px;background:#fff;color:#292c3b;font-family:Arial,sans-serif">
<tr><td style="padding:24px;background:#fbfaf5;border-top:4px solid #b69757"><img src="$src" width="110" alt="CINQ Plaza" style="display:block"></td></tr>
<tr><td style="padding:26px;background:#292c3b;color:#fff"><div style="font-size:11px;letter-spacing:2px;color:#f2d798">LEASING DESK &nbsp; / &nbsp; KADUNA</div>
<h1 style="font:normal 32px/1.2 Georgia,serif;margin:14px 0">$title</h1>
<div style="font-size:15px">Reference &nbsp; <strong style="display:inline-block;color:#f2d798">$ref</strong></div></td></tr>
<tr><td style="padding:26px;font-size:16px;line-height:26px">$copy
<p style="margin:22px 0 0"><a style="color:#195f50;font-weight:bold" href="mailto:hello@cinqplaza.com?subject=$ref">Contact the leasing team &#8594;</a></p></td></tr>
<tr><td style="border-top:1px solid #e5e1d7;padding:20px 26px;font-size:13px;line-height:22px;color:#525561"><strong>CINQ Plaza, Kaduna</strong><br>Managed by Insignia Properties Limited<br>hello@cinqplaza.com</td></tr>
</table></body></html>
HTML;
    }
    return $mail;
}
function sendQueuedMail(array $job):void {
    if(!prepareMail($job)->send())throw new RuntimeException('Send failed');
}
function pump(callable $deliver,?array $ids=null):void {
    if($ids===null){
        // Only the scheduled worker handles the backlog and uncertain deliveries.
        run("UPDATE cq_mail SET state='Review' WHERE state='Sending' AND due<=?",[now()]);
        run('DELETE FROM cq_limits WHERE expires<?',[time()]);
        $ids=run("SELECT id FROM cq_mail WHERE state='Queued' AND due<=? ORDER BY due,id LIMIT 15",[now()])->fetchAll(PDO::FETCH_COLUMN);
    }
    foreach($ids as $id){
        // One atomic claim per message, even when a browser and cron overlap.
        $lease=date('Y-m-d H:i:s',time()+900);
        $claim=run("UPDATE cq_mail SET state='Sending',attempts=attempts+1,due=? WHERE id=? AND state='Queued' AND due<=?",[$lease,$id,now()]);
        if(!$claim->rowCount())continue;
        $m=run('SELECT * FROM cq_mail WHERE id=?',[$id])->fetch();
        try{$deliver($m);}
        catch(Throwable $e){
            $attempt=(int)$m['attempts'];
            run("UPDATE cq_mail SET state=?,due=? WHERE id=? AND state='Sending' AND due=?",[$attempt>=4?'Failed':'Queued',date('Y-m-d H:i:s',time()+60*(4**$attempt)),$id,$lease]);
            error_log("CINQ SMTP attempt $attempt failed for outbox item $id");
            continue;
        }
        run("UPDATE cq_mail SET state='Sent',sent=? WHERE id=? AND state='Sending' AND due=?",[now(),$id,$lease]);
    }
}
