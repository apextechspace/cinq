<?php
require_once __DIR__.'/core.php';
require_once __DIR__.'/spaces.php';
function validateRequest(array $input):array {
    $data=[];
    foreach(['kind','unit','person','business','email','phone','floor','fit','size','date','token'] as $key){
        $v=$input[$key]??'';
        if(!is_string($v)||!mb_check_encoding($v,'UTF-8')||preg_match('/[[:cntrl:]]/u',$v)||mb_strlen($v)>match($key){'token'=>2048,'phone'=>35,'floor'=>60,default=>200})
            throw new InvalidArgumentException('Check the form fields.');
        $data[$key]=trim($v);
    }
    if(($input['consent']??false)!==true||!$data['person']||!$data['business']||!$data['unit']||!$data['token']||!address($data['email'])
        ||!in_array($data['kind'],['Viewing request','Leasing enquiry'],true))
        throw new InvalidArgumentException('Complete your contact details and consent.');
    if($data['size']!==''&&(!preg_match('/^\d{1,8}(\.\d{1,2})?$/D',$data['size'])||(float)$data['size']<40))
        throw new InvalidArgumentException('Enter an area of at least 40 m² with up to two decimals.');
    if($data['kind']==='Viewing request'){
        $d=DateTimeImmutable::createFromFormat('!Y-m-d',$data['date']);
        if(!$d||$d->format('Y-m-d')!==$data['date']||$data['date']<date('Y-m-d'))throw new InvalidArgumentException('Choose a valid viewing date.');
    }else $data['date']='';
    return $data;
}
function verifyVisitor(string $token):bool {
    $ch=curl_init('https://challenges.cloudflare.com/turnstile/v0/siteverify');
    curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>8,CURLOPT_POSTFIELDS=>http_build_query(['secret'=>requiredConfig('TURNSTILE_SECRET'),'response'=>$token])]);
    $result=json_decode((string)curl_exec($ch),true);
    return ($result['success']??false)===true && in_array($result['hostname']??'',['cinqplaza.com','www.cinqplaza.com'],true);
}
function recordRequest(array $d):string {
    unset($d['token']);
    $fingerprint=hash('sha256',json_encode($d,JSON_THROW_ON_ERROR).date('Ymd'));
    return atomic(function()use($d,$fingerprint){
        $ref='CINQ-'.strtoupper(bin2hex(random_bytes(6)));
        if($d['floor']!==''){
            $flag=run('SELECT availability FROM cq_floors WHERE floor=? FOR UPDATE',[$d['floor']])->fetchColumn();
            if(!$flag||$flag==='Occupied')throw new InvalidArgumentException('Please select an available floor.');
            $remaining=remainingArea(spaceSchedule(),$d["floor"]);
            if(!$remaining||(float)$d["size"]>$remaining)throw new InvalidArgumentException("Availability has changed. Please review the floor and size.");
        }
        $q=run('INSERT INTO cq_requests(ref,fingerprint,created,kind,person,business,email,phone,unit,floor,fit,area,preferred,consent_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE id=id',
        [$ref,$fingerprint,now(),$d['kind'],$d['person'],$d['business'],$d['email'],$d['phone'],$d['unit'],$d['floor'],$d['fit'],$d['size']===''?null:$d['size'],$d['date']?:null,now()]);
        $row=run('SELECT id,ref FROM cq_requests WHERE fingerprint=?',[$fingerprint])->fetch();
        if(!$row)throw new RuntimeException('Reference unavailable');
        if($row['ref']!==$ref)return $row['ref'];
        $id=$row['id'];
        $lines=[$ref,$d['kind']];
        foreach(['person'=>'Name','business'=>'Business','email'=>'Email','phone'=>'Phone','unit'=>'Intended use','floor'=>'Floor','size'=>'Area (m²)','fit'=>'Fit-out','date'=>'Requested date'] as $k=>$label)
            if($d[$k]!=='')$lines[]=$label.': '.$d[$k];
        $lines[]='https://www.cinqplaza.com/admin/?id='.$id;
        queueMail($id,mailbox(),$d['kind'].' | '.$ref,implode("\n",$lines),$d['email']);
        $next=$d['kind']==='Viewing request'
            ? "Our leasing team will check availability for ".date('j F Y',strtotime($d['date']))." and contact you to arrange a time. Please wait for confirmation before visiting."
            : "Our leasing team will review your space requirements and contact you about available options. This enquiry does not reserve a space.";
        queueMail($id,$d['email'],$d['kind'].' received | '.$ref,
            "Hello ".$d['person'].",\n\nThank you for your interest in CINQ Plaza, Kaduna. We’ve received your ".strtolower($d['kind']).".\n\n".$next."\n\nIf you need to change any details, reply to this email and include your reference number.");
        return $ref;
    });
}
