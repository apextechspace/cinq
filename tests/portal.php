<?php
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../portal/requests.php';
require __DIR__.'/../portal/manage.php';
require __DIR__.'/../portal/mail.php';
if(!str_ends_with(cfg('DB_DATABASE'),'_test')||cfg('DB_HOST')!=='127.0.0.1')exit(2);
function checkIt($ok,$msg){if(!$ok)throw new RuntimeException($msg);echo "PASS $msg\n";}
$d=['kind'=>'Viewing request','unit'=>'Dental','floor'=>'Second floor','size'=>'80','fit'=>'Discuss options','person'=>'Test user','business'=>'Test','email'=>bin2hex(random_bytes(5)).'@example.org','phone'=>'','consent'=>true,'token'=>'dummy','date'=>date('Y-m-d',time()+86400)];
foreach(['size'=>'-1','email'=>"bad\naddress",'consent'=>false,'date'=>'2026-02-30','token'=>''] as $k=>$v){
    try{validateRequest([$k=>$v]+$d);throw new RuntimeException($k);}catch(InvalidArgumentException){echo "PASS rejects $k\n";}
}
$d=validateRequest($d);
$ref=recordRequest($d);checkIt($ref===recordRequest($d),'idempotent reference');
$id=run('SELECT id FROM cq_requests WHERE ref=?',[$ref])->fetchColumn();
$m=run('SELECT * FROM cq_mail WHERE request_id=? ORDER BY id',[$id])->fetchAll();
checkIt(count($m)===2&&$m[0]['recipient']===mailbox()&&$m[1]['recipient']===$d['email'],'two correct recipients');
checkIt(prepareMail($m[1])->preSend(),'SMTP message assembled without sending');
$receipt=prepareMail($m[1]);checkIt(str_contains($receipt->Body,"Viewing request received")&&str_contains($receipt->Body,$ref)&&str_contains($receipt->AltBody,$ref)&&str_contains($receipt->Body,"Test user"),"personalised HTML and plain text receipt");
$_SESSION=['actor'=>'test','uid'=>1];
$_POST=['id'=>$id,'revision'=>1,'status'=>'Viewing scheduled','slot'=>$d['date'].'T14:00','notify'=>'1','notes'=>'Test'];
manage('update',false);
checkIt(run('SELECT COUNT(*) FROM cq_mail WHERE request_id=?',[$id])->fetchColumn()==3,'appointment and notification');
try{manage('update',false);throw new RuntimeException('Stale write');}catch(InvalidArgumentException){echo "PASS stale update\n";}
pump(function($job)use($id){if($job['request_id']==$id)throw new RuntimeException('simulated outage');});
checkIt(run("SELECT COUNT(*) FROM cq_mail WHERE request_id=? AND state='Queued' AND attempts=1",[$id])->fetchColumn()==3,'retry retained after outage');
run('UPDATE cq_mail SET due=? WHERE request_id=?',[now(),$id]);
pump(function(){});
checkIt(run("SELECT COUNT(*) FROM cq_mail WHERE request_id=? AND state='Sent'",[$id])->fetchColumn()==3,'simulated recovery');
$_POST=['floor'=>'Second floor','rate'=>'40000','availability'=>'Occupied'];
try{manage('floor',false);throw new RuntimeException('permission failure');}catch(InvalidArgumentException){echo "PASS staff access control\n";}
manage('floor',true);
try{recordRequest(['unit'=>'New']+$d);throw new RuntimeException('occupied');}catch(InvalidArgumentException){echo "PASS occupied floor\n";}
$_POST['availability']='Enquire';manage('floor',true);
queueMail(null,mailbox(),'Dispatch test','Local only');
$job=(int)db()->lastInsertId();
$hits=0;
$overlap=function()use(&$hits,$job){
    ++$hits;
    pump(function()use(&$hits){++$hits;},[$job]);
};
pump($overlap,[$job]);
pump($overlap,[$job]);
checkIt($hits===1,'overlapping dispatch and replay claim once');
run("UPDATE cq_mail SET state='Sending',due=? WHERE id=?",[now(),$job]);
pump($overlap);
checkIt($hits===1&&run('SELECT state FROM cq_mail WHERE id=?',[$job])->fetchColumn()==='Review','abandoned send requires review');
