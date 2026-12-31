<?php
declare(strict_types=1);
ini_set('display_errors','0');
date_default_timezone_set('Africa/Lagos');
const ROOT_HOME = __DIR__.'/../..';
const STAGES = ['New','Contacted','Viewing scheduled','Negotiation','Converted','Closed'];
const AVAIL = ['Enquire','Available','Limited','Occupied'];
function cfg(string $key, string $default=''): string {
    static $values;
    if ($values===null) {
        $path=ROOT_HOME.'/.env';
        if (!is_readable($path) || (fileperms($path)&0077)) throw new RuntimeException('Check private .env permissions');
        $values=parse_ini_file($path,false,INI_SCANNER_RAW);
        if (!$values) throw new RuntimeException('Invalid configuration');
    }
    return trim($values[$key]??$default);
}
function requiredConfig(string $key): string {
    return cfg($key) ?: throw new RuntimeException("Missing $key");
}
function db(): PDO {
    static $pdo;
    if (!$pdo) {
        $dsn='mysql:host='.cfg('DB_HOST','localhost').';port='.cfg('DB_PORT','3306').';dbname='.requiredConfig('DB_DATABASE').';charset=utf8mb4';
        $pdo=new PDO($dsn,requiredConfig('DB_USERNAME'),requiredConfig('DB_PASSWORD'),[
          PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
          PDO::ATTR_EMULATE_PREPARES=>false,PDO::MYSQL_ATTR_MULTI_STATEMENTS=>false
        ]);
    }
    return $pdo;
}
function run(string $sql,array $args=[]): PDOStatement {
    $q=db()->prepare($sql); $q->execute($args); return $q;
}
// Collect only the mail created by this transaction. A rollback discards the IDs.
final class PendingMail { public static array $ids=[]; }
function atomic(callable $work): mixed {
    db()->beginTransaction();
    PendingMail::$ids=[];
    try { $out=$work(); db()->commit(); }
    catch(Throwable $e){ PendingMail::$ids=[]; if(db()->inTransaction())db()->rollBack(); throw $e; }
    $ids=PendingMail::$ids;
    PendingMail::$ids=[];
    if($ids && PHP_SAPI!=='cli'){
        ignore_user_abort(true);
        register_shutdown_function(static function()use($ids){
            try{
                if(session_status()===PHP_SESSION_ACTIVE)session_write_close();
                if(function_exists('fastcgi_finish_request'))fastcgi_finish_request();
                elseif(function_exists('litespeed_finish_request'))litespeed_finish_request();
                require_once __DIR__.'/mail.php';
                pump('sendQueuedMail',$ids);
            }catch(Throwable $e){error_log('CINQ mail dispatch interrupted. Check Outbox and worker.');}
        });
    }
    return $out;
}
function now():string {return date('Y-m-d H:i:s');}
function audit(string $event):void {
    run('INSERT INTO cq_audit(actor,event,created) VALUES(?,?,?)',[$_SESSION['actor']??'Setup',$event,now()]);
}
function mailbox():string {return cfg('ADMIN_NOTIFICATION_EMAIL','hello@cinqplaza.com');}
function address(string $s):bool {
    return strlen($s)<=200 && filter_var($s,FILTER_VALIDATE_EMAIL) && !preg_match('/[\s,;<>]/',$s);
}
function throttle(string $key,int $max,int $seconds):bool {
    $bucket=hash('sha256',$key.'|'.intdiv(time(),$seconds));
    run('INSERT INTO cq_limits(bucket,hits,expires) VALUES(?,1,?) ON DUPLICATE KEY UPDATE hits=hits+1',[$bucket,time()+$seconds]);
    return run('SELECT hits FROM cq_limits WHERE bucket=?',[$bucket])->fetchColumn()<=$max;
}
function queueMail(?int $id,string $to,string $subject,string $body,?string $reply=null):void {
    $reply??=mailbox();
    if(!address($to)||!address($reply)||preg_match('/[\r\n]/',$subject)) throw new InvalidArgumentException('Invalid email');
    run('INSERT INTO cq_mail(request_id,recipient,reply_address,subject,body,created,due) VALUES(?,?,?,?,?,?,?)',[$id,$to,$reply,$subject,$body,now(),now()]);
    PendingMail::$ids[]=(int)db()->lastInsertId();
}
function e(mixed $v):string {return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function webHeaders():void {
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: no-referrer');
    if(empty($_SERVER['HTTPS'])||$_SERVER['HTTPS']==='off'){http_response_code(403);exit('HTTPS required');}
}
