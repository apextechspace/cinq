<?php
require __DIR__.'/../portal/requests.php';
webHeaders();
header('Content-Type: application/json');
function respond(int $status,array $data):never {http_response_code($status);echo json_encode($data);exit;}
try{
    $method=$_SERVER['REQUEST_METHOD'];
    $floors=run('SELECT floor,rate,availability FROM cq_floors')->fetchAll();
    $ready=extension_loaded('curl')&&extension_loaded('mbstring')&&extension_loaded('openssl')&&run('SELECT COUNT(*) FROM cq_users WHERE active=1')->fetchColumn()>0;
    foreach(['MAIL_HOST','MAIL_USERNAME','MAIL_PASSWORD','TURNSTILE_SITE_KEY','TURNSTILE_SECRET'] as $key)if(cfg($key)==='')$ready=false;
    if($method==='GET')respond(200,['ready'=>$ready,'site'=>$ready?cfg('TURNSTILE_SITE_KEY'):null,'floors'=>$floors,'spaces'=>spaceSchedule()]);
    if($method!=='POST')respond(405,['error'=>'Method not allowed']);
    if(!$ready)respond(503,['error'=>'Save your draft and try again later.']);
    if(!str_starts_with($_SERVER['CONTENT_TYPE']??'','application/json'))respond(415,['error'=>'JSON required']);
    $raw=file_get_contents('php://input',false,null,0,16385);
    if(strlen($raw)>16384)respond(413,['error'=>'Request too large']);
    $data=validateRequest(json_decode($raw,true)?:[]);
    if(!throttle('form'.$_SERVER['REMOTE_ADDR'],30,600))respond(429,['error'=>'Please try again later.']);
    if(!verifyVisitor($data['token']))respond(403,['error'=>'Please repeat verification.']);
    if(!throttle('email'.strtolower($data['email']),6,3600))respond(429,['error'=>'Please contact the team directly.']);
    respond(200,['ref'=>recordRequest($data)]);
}catch(InvalidArgumentException $e){respond(400,['error'=>$e->getMessage()]);}
catch(Throwable $e){respond(503,['ready'=>false,'error'=>'Unable to confirm receipt. Save a draft and try again later.']);}
