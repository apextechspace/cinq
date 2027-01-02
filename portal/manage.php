<?php
require_once __DIR__.'/core.php';
require_once __DIR__.'/spaces.php';
function field(string $name,int $length=200,bool $optional=false):string {
    $v=$_POST[$name]??'';
    if(!is_string($v)||(!$optional&&trim($v)==='')||mb_strlen($v)>$length||($length<=250&&preg_match('/[\r\n]/',$v)))
        throw new InvalidArgumentException('Check the field lengths.');
    return trim($v);
}
function manage(string $action,bool $admin):string {
    return atomic(function()use($action,$admin){
        $id=(int)($_POST['id']??0);
        if($action==='update'){
            $row=run('SELECT * FROM cq_requests WHERE id=? FOR UPDATE',[$id])->fetch();
            if(!$row||(int)$row['revision']!==(int)($_POST['revision']??0))throw new InvalidArgumentException('This record changed. Reload before saving.');
            $status=field('status');
            if(!in_array($status,STAGES,true))throw new InvalidArgumentException('Select a status.');
            $slot=null;
            if($status==='Viewing scheduled'){
                $value=field('slot');
                $date=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$value);
                if(!$date||$date->format('Y-m-d\TH:i')!==$value)throw new InvalidArgumentException('Select a viewing date and time.');
                $slot=$date->format('Y-m-d H:i:s');
                if($slot!==$row['appointment']&&$slot<=now())throw new InvalidArgumentException('Choose a future viewing time.');
            }
            $ref=$row['ref'];
            if($row['appointment']!==$slot && isset($_POST['notify'])){
                $text=$slot?'Your viewing at CINQ Plaza is scheduled for '.$date->format('l, j F Y, g:i a').' (Lagos time).':'Your previous viewing appointment at CINQ Plaza has been cancelled. Please reply to arrange another time.';
                queueMail($id,$row['email'],"CINQ Plaza viewing | $ref",$text."\nReference $ref");
            }
            run('UPDATE cq_requests SET status=?,appointment=?,notes=?,revision=revision+1 WHERE id=?',[$status,$slot,field('notes',5000,true),$id]);
            audit("$ref updated · $status $slot");
            return '?id='.$id;
        }
        if($action==='compose'){
            if($id){
                $row=run('SELECT email,ref FROM cq_requests WHERE id=?',[$id])->fetch();
                if(!$row)throw new InvalidArgumentException('Unknown contact.');
                $to=$row['email']; $subject=field('subject').' | '.$row['ref'];
            }else{$to=field('to');$subject=field('subject');}
            if(!throttle('send'.$_SESSION['uid'],60,3600))throw new InvalidArgumentException('Sending limit reached.');
            queueMail($id?:null,$to,$subject,field('body',10000));
            audit("Email queued for enquiry ".($id?:'–'));
            return '?page=Outbox';
        }
        if($action==='retry'){
            $retry=run("UPDATE cq_mail SET state='Queued',attempts=0,due=? WHERE id=? AND state IN ('Failed','Review')",[now(),$id]);
            if(!$retry->rowCount())throw new InvalidArgumentException("Refresh Outbox before retrying.");
            PendingMail::$ids[]=$id;
            audit("Retry requested for message $id"); return '?page=Outbox';
        }
        if(!$admin)throw new InvalidArgumentException('Administrator access required.');
        switch($action){
        case 'allocation':
            $key=field('space_key',50);
            $next=field('allocated',1);
            $row=spaceSchedule()[$key]??null;
            if(!$row||$key==='garden'||!in_array($next,['0','1'],true))throw new InvalidArgumentException('Invalid space');
            run('INSERT INTO cq_allocations(space_key,allocated) VALUES(?,?) ON DUPLICATE KEY UPDATE allocated=VALUES(allocated)',[$key,(int)$next]);
            audit($row[0].' · '.$row[1].($next==='1'?' allocated':' reopened'));
            return '?page=Floors#allocations';
        case 'floor':
            $floor=field('floor');$rate=field('rate');$availability=field('availability');
            if(!ctype_digit($rate)||(int)$rate<1||(int)$rate>99999999||!in_array($availability,AVAIL,true)||
              !run('SELECT floor FROM cq_floors WHERE floor=?',[$floor])->fetch())throw new InvalidArgumentException('Invalid floor details.');
            run('UPDATE cq_floors SET rate=?,availability=? WHERE floor=?',[$rate,$availability,$floor]);
            audit("$floor · $rate NGN · $availability");return '?page=Floors';
        case 'access':
            if(!$id||$id===$_SESSION['uid'])throw new InvalidArgumentException('Cannot disable your own account.');
            run('UPDATE cq_users SET active=1-active,version=version+1 WHERE id=?',[$id]);audit("Account $id access toggled");return '?page=Team';
        case 'template':
            $title=field('title',100);
            run('INSERT INTO cq_templates(title,body) VALUES(?,?) ON DUPLICATE KEY UPDATE body=VALUES(body)',[$title,field('body',10000)]);
            audit('Saved template '.$title);return '?page=Templates';
        default:throw new InvalidArgumentException('Unknown action.');
        }
    });
}
function mailboxPreview():array {
    if(!function_exists('imap_open'))return [];
    imap_timeout(IMAP_OPENTIMEOUT,6);
    imap_timeout(IMAP_READTIMEOUT,8);
    $in=@imap_open('{'.cfg('IMAP_HOST','cinqplaza.com').':'.(int)cfg('IMAP_PORT','993').'/imap/ssl}INBOX',requiredConfig('MAIL_USERNAME'),requiredConfig('MAIL_PASSWORD'),OP_READONLY,1);
    if(!$in)return [];
    $n=imap_num_msg($in);
    $items=$n?imap_fetch_overview($in,max(1,$n-39).':'.$n):[];
    imap_close($in);
    return [true,array_reverse($items?:[])];
}
