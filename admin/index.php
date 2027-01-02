<?php
require __DIR__.'/../portal/manage.php';
webHeaders();
header("Content-Security-Policy: default-src 'self'; base-uri 'none'; frame-ancestors 'none'; form-action 'self'; object-src 'none'");
set_exception_handler(function(Throwable $e){http_response_code(503);exit('Portal unavailable. Check setup and database connectivity.');});
session_name('CINQPortal');
session_start(['cookie_secure'=>true,'cookie_httponly'=>true,'cookie_samesite'=>'Strict','cookie_path'=>'/admin/','use_strict_mode'=>1,'use_only_cookies'=>1]);
function redirect(string $path):never {header('Location: /admin/'.$path,true,303);exit;}
function logoutPortal():never {$_SESSION=[];session_destroy();redirect('');}
function fields(string $action,int $id=0):void {
    echo '<input type="hidden" name="csrf" value="'.e($_SESSION['csrf']).'"><input type="hidden" name="action" value="'.e($action).'"><input type="hidden" name="id" value="'.$id.'">';
}
function options(array $choices,string $value):void {
    foreach($choices as $v)echo '<option'.($v===$value?' selected':'').'>'.e($v).'</option>';
}
$_SESSION['csrf']??=bin2hex(random_bytes(32));
$error='';
$post=$_SERVER['REQUEST_METHOD']==='POST';
if($post&&(!is_string($_POST['csrf']??null)||!hash_equals($_SESSION['csrf'],$_POST['csrf']))){http_response_code(403);exit('Reload the page to continue.');}
$action=$post?($_POST['action']??''):'';
if($action==='logout')logoutPortal();
if($action==='login'){
    $email=trim((string)($_POST['email']??''));
    $allowed=throttle('auth'.$_SERVER['REMOTE_ADDR'],10,900);
    $u=$allowed?run('SELECT * FROM cq_users WHERE active=1 AND email=?',[$email])->fetch():null;
    if($allowed&&password_verify((string)($_POST['password']??''),$u['pass']??'$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.')&&$u){
        session_regenerate_id(true);
        $_SESSION=['uid'=>(int)$u['id'],'actor'=>$u['email'],'version'=>$u['version'],'seen'=>time(),'csrf'=>bin2hex(random_bytes(32))];
        audit('Signed in');redirect('');
    }
    $error=$allowed?'Check your email and password.':'Too many attempts. Try again in 15 minutes.';
}
$user=null;
if(isset($_SESSION['uid'])){
    $user=run('SELECT * FROM cq_users WHERE id=? AND active=1',[$_SESSION['uid']])->fetch();
    if(!$user||$user['version']!=$_SESSION['version']||time()-$_SESSION['seen']>1800)logoutPortal();
    $_SESSION['seen']=time();
}
$admin=($user['role']??'')==='admin';
$pages=['Overview','Enquiries','Viewings','Contacts','Compose','Outbox','Floors'];
if($admin)$pages=array_merge($pages,['Inbox','Templates','Reports','Team','Activity']);
$page=in_array($_GET['page']??'', $pages,true)?$_GET['page']:'Overview';
$id=(int)($_GET['id']??0);
if($user&&$post&&$action!=='login'){
    try{$url=manage($action,$admin);$_SESSION['flash']='Changes saved.';redirect($url);}
    catch(InvalidArgumentException $ex){$error=$ex->getMessage();}
}
if($admin&&isset($_GET['csv'])){
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="CINQ-enquiries.csv"');
    $out=fopen('php://output','w');fwrite($out,"\xef\xbb\xbf");
    $rows=run('SELECT ref,created,kind,status,person,business,email,phone,unit,floor,area,fit,preferred,appointment FROM cq_requests ORDER BY id DESC');
    $first=true;
    while($row=$rows->fetch()){
        if($first)fputcsv($out,array_keys($row),',','"','');
        $first=false;
        fputcsv($out,array_map(fn($s)=>preg_match('/^\s*[+=@-]/u',(string)$s)?"'".$s:$s,$row),',','"','');
    }exit;
}
?>
<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="icon" href="/favicon.ico?v=1" sizes="16x16 32x32 48x48"><link rel="icon" type="image/png" sizes="48x48" href="/favicon.png?v=1"><link rel="apple-touch-icon" sizes="180x180" href="/apple-touch-icon.png?v=1"><title>CINQ Plaza · Leasing desk</title><link rel="stylesheet" href="desk.css"><body>
<?php if(!$user):?>
<main class="signin"><form method="post" class="panel"><img width="122" src="/cinq-plaza.png" alt="CINQ Plaza"><h1>Leasing desk</h1>
<?php fields('login');?><p role="alert"><?=e($error)?></p><label>Email<input required type="email" name="email" autocomplete="username"></label><label>Password<input required type="password" name="password" autocomplete="current-password"></label><button>Sign in →</button><p>Managed by Insignia Properties Limited</p></form></main>
<?php exit;endif;?>
<aside><a href="/admin/"><img width="106" src="/cinq-plaza.png" alt="CINQ Plaza"></a><nav><?php foreach($pages as $tab):?><a href="?page=<?=$tab?>" class="<?=$tab===$page&&!$id?'active':''?>"><?=$tab?></a><?php endforeach;?></nav>
<form method="post"><?php fields('logout');?><button>Sign out</button></form></aside>
<main><header><small>INSIGNIA PROPERTIES LIMITED · LEASING DESK</small><span><?=e($user['email'])?></span></header>
<?php if($error||isset($_SESSION['flash'])):?><p class="notice" role="status"><?=e($error?:$_SESSION['flash'])?></p><?php unset($_SESSION['flash']);endif;
if($id):
$r=run('SELECT * FROM cq_requests WHERE id=?',[$id])->fetch();
if(!$r)exit('Enquiry unavailable.');
?>
<a href="?page=Enquiries">← All enquiries</a><h1><?=e($r['person'])?></h1>
<div class="grid"><section class="panel"><small><?=e($r['ref'])?></small><h2><?=e($r['business'])?></h2>
<dl><?php foreach(['kind'=>'Request','created'=>'Received','email'=>'Email','phone'=>'Phone','unit'=>'Intended use','floor'=>'Floor','area'=>'Size (m²)','fit'=>'Fit-out','preferred'=>'Requested date','appointment'=>'Viewing (Lagos)','consent_at'=>'Consent recorded'] as $k=>$label):?>
<dt><?=$label?></dt><dd><?=e($r[$k]?:'—')?></dd><?php endforeach;?></dl><a class="btn" href="?page=Compose&amp;reply=<?=$id?>">Reply to applicant →</a></section>
<form class="panel" method="post"><?php fields('update',$id);?><input type="hidden" name="revision" value="<?=$r['revision']?>"><h2>Follow-up</h2><label>Status<select name="status"><?php options(STAGES,$r['status']);?></select></label>
<label>Viewing time · Lagos<input type="datetime-local" name="slot" value="<?=e(str_replace(' ','T',substr($r['appointment']??'',0,16)))?>"></label>
<p>Select Viewing scheduled to book a time. Changing to another status clears the appointment.</p>
<label><input type="checkbox" name="notify" value="1"> Email the applicant about a changed or cancelled appointment</label>
<label>Private notes<textarea name="notes" rows="5"><?=e($r['notes'])?></textarea></label><button>Save follow-up</button></form></div>
<h2>Email history</h2><?php foreach(run('SELECT subject,state,created FROM cq_mail WHERE request_id=? ORDER BY id DESC',[$id]) as $m):?><p><?=e(implode(' · ',$m))?></p><?php endforeach;
else:?>
<h1><?=$page?></h1>
<?php if($page==='Overview'):?>
<div class="stats"><?php foreach(['Enquiries'=>'1','New'=>"status='New'",'Upcoming viewings'=>'appointment>=CURRENT_TIMESTAMP','Converted'=>"status='Converted'"] as $label=>$where):?>
<section><small><?=$label?></small><strong><?=run('SELECT COUNT(*) FROM cq_requests WHERE '.($label==='Upcoming viewings'?'appointment>=?':$where),$label==='Upcoming viewings'?[now()]:[])->fetchColumn()?></strong></section><?php endforeach;?></div>
<p><a href="?page=Outbox"><?=run("SELECT COUNT(*) FROM cq_mail WHERE state IN ('Failed','Review') OR (state='Queued' AND due<=?)",[date('Y-m-d H:i:s',time()-600)])->fetchColumn()?> emails need attention · Open outbox →</a></p><h2>Recent enquiries</h2>
<?php endif;
$offset=max(0,(int)($_GET['start']??0));
if(in_array($page,['Overview','Enquiries','Viewings','Contacts'])):
$q=trim((string)($_GET['q']??''));$status=(string)($_GET['status']??'');
$where=['1'];$args=[];
if($page==='Viewings')$where[]="(kind='Viewing request' OR appointment IS NOT NULL)";
if($status!==''){$where[]='status=?';$args[]=$status;}
if($q!==''){$where[]="CONCAT_WS(' ',person,business,ref,email,phone,unit,floor) LIKE ?";$args[]='%'.$q.'%';}
$select=$page==='Contacts'?'SELECT MAX(id) id,email,COUNT(*) requests FROM cq_requests':'SELECT * FROM cq_requests';
$order=$page==='Contacts'?' GROUP BY email ORDER BY id DESC':($page==='Viewings'?' ORDER BY appointment IS NULL,appointment,preferred':' ORDER BY id DESC');
$rows=run($select.' WHERE '.implode(' AND ',$where).$order.' LIMIT 26 OFFSET '.$offset,$args)->fetchAll();
if($page!=='Overview'):?><form class="tools"><input type="hidden" name="page" value="<?=$page?>"><input aria-label="Search" placeholder="Name, email, floor or reference" name="q" value="<?=e($q)?>"><select aria-label="Status" name="status"><option value="">All statuses</option><?php options(STAGES,$status);?></select><button>Search</button></form><?php endif;
if(!$rows)echo '<p>No matching records yet.</p>';
foreach(array_slice($rows,0,25) as $r):?>
<a class="record" href="?id=<?=$r['id']?>"><b><?=e($r['person']??$r['email'])?></b><span><?=e($r['business']??($r['requests'].' requests'))?></span><span><?=e($r['appointment']??$r['preferred']??$r['created']??'Latest enquiry')?></span><em><?=e($r['status']??'Open')?> →</em></a>
<?php endforeach;
elseif($page==='Compose'):
$reply=(int)($_GET['reply']??0);$to=$reply?run('SELECT email FROM cq_requests WHERE id=?',[$reply])->fetchColumn():($_GET['to']??'');
$template=run('SELECT body FROM cq_templates WHERE title=?',[$_GET['template']??''])->fetchColumn();
?>
<p>Use a template</p><?php foreach(run('SELECT title FROM cq_templates') as $t):?><a class="chip" href="?<?=e(http_build_query(['page'=>'Compose','reply'=>$reply,'to'=>$to,'template'=>$t['title']]))?>"><?=e($t['title'])?></a><?php endforeach;?>
<form method="post" class="panel"><?php fields('compose',$reply);?><label>To<input type="email" required name="to" <?=$reply?'readonly':''?> value="<?=e($to)?>"></label><label>Subject<input name="subject" required maxlength="200"></label><label>Message<textarea required rows="9" name="body"><?=e($template)?></textarea></label><button>Queue email →</button></form>
<?php elseif($page==='Outbox'):?>
<?php $stamp=ROOT_HOME.'/.cinq-worker';$last=is_file($stamp)?filemtime($stamp):0; ?>
<p>Last backup worker run · <?=$last?date('d M Y, H:i:s',$last).' WAT':'No run recorded'?></p>
<?php if($last<time()-720):?><p role="alert">Check the five-minute cron job. Automatic retries may be delayed.</p><?php endif;?>
<p>Sent means accepted by the mail server. Check the mailbox before retrying a message marked Review.</p>
<?php $rows=run("SELECT * FROM cq_mail ORDER BY id DESC LIMIT 26 OFFSET ".$offset)->fetchAll();
foreach(array_slice($rows,0,25) as $m):?><details><summary><?=e($m['state'].' · '.$m['recipient'].' · '.$m['subject'])?></summary><p>Created <?=e($m['created'])?> · Attempts <?=$m['attempts']?><?php if($m['state']==='Sent'):?> · Sent <?=e($m['sent'])?><?php elseif($m['state']==='Queued'):?> · Due <?=e($m['due'])?><?php endif;?> WAT</p><pre><?=e($m['body'])?></pre>
<?php if(in_array($m['state'],['Review','Failed'])):?><form method="post"><?php fields('retry',$m['id']);?><button>Retry</button></form><?php endif;?></details><?php endforeach;
elseif($page==='Floors'):?>
<p>Annual rent in NGN per m². Changes apply to the public calculator.</p>
<?php foreach(run('SELECT * FROM cq_floors ORDER BY FIELD(floor,"Basement","Ground floor","First floor","Second floor","Third floor","Penthouse")') as $r):?>
<form class="tools" method="post"><?php fields('floor');?><input name="floor" readonly value="<?=e($r['floor'])?>"><input type="number" aria-label="Annual rate" min="1" required name="rate" value="<?=$r['rate']?>" <?=$admin?'':'readonly'?>><select aria-label="Availability" name="availability" <?=$admin?'':'disabled'?>><?php options(AVAIL,$r['availability']);?></select><?php if($admin):?><button>Update</button><?php endif;?></form>
<?php endforeach;?>
<h2 id="allocations">Space use &amp; allocation</h2>
<p>Allocated spaces are excluded from estimates. An occupied floor overrides individual settings. The Urban Farm is outside the leasing programme.</p>
<?php foreach(spaceSchedule() as $key=>[$level,$use,$area,$taken]): if($key==='garden')continue;?>
<form class="tools" method="post"><?php fields('allocation');?><input type="hidden" name="space_key" value="<?=e($key)?>">
<strong><?=e($level.' · '.$use.' · '.$area.' m²')?></strong>
<select name="allocated" aria-label="<?=e($level.' '.$use)?>" <?=$admin?'':'disabled'?>><option value="0" <?=$taken?'':'selected'?>>Enquire</option><option value="1" <?=$taken?'selected':''?>>Allocated</option></select>
<?php if($admin):?><button>Update</button><?php endif;?></form>
<?php endforeach;?>
<?php elseif($page==='Reports'):?>
<a class="btn" href="?csv=1">Download enquiries CSV</a><h2>Requests by stage</h2>
<?php foreach(run('SELECT status, COUNT(*) total FROM cq_requests GROUP BY status') as $r):?><p><?=e($r['status'])?> · <?=$r['total']?></p><?php endforeach;
elseif($page==='Inbox'):
$in=mailboxPreview();?>
<p>Latest 40 messages · <a target="_blank" rel="noopener" href="https://cinqplaza.com:2096">Open full webmail ↗</a></p>
<?php if(!$in)echo '<p>Inbox unavailable. Check IMAP settings.</p>';foreach($in[1]??[] as $msg):
$sender=imap_rfc822_parse_adrlist($msg->from??'','invalid')[0]??null;$addr=$sender?($sender->mailbox??'').'@'.($sender->host??''):'';?>
<details><summary><?=e(mb_decode_mimeheader($msg->subject??'(No subject)'))?></summary><p><?=e(($msg->from??'').' · '.($msg->date??''))?></p><?php if(address($addr)):?><a href="?page=Compose&amp;to=<?=urlencode($addr)?>">Write to sender →</a><?php endif;?></details>
<?php endforeach;
elseif($page==='Templates'): foreach(run('SELECT * FROM cq_templates') as $t):?><form class="panel" method="post"><?php fields('template');?><input name="title" readonly value="<?=e($t['title'])?>"><textarea rows="4" name="body"><?=e($t['body'])?></textarea><button>Save template</button></form><?php endforeach;
elseif($page==='Team'): foreach(run('SELECT id,email,role,active FROM cq_users') as $u):?><form class="tools" method="post"><?php fields('access',$u['id']);?><?=e($u['email'].' · '.$u['role'])?><?php if($u['id']!=$_SESSION['uid']):?><button><?=$u['active']?'Disable access':'Enable access'?></button><?php endif;?></form><?php endforeach;
elseif($page==='Activity'):
$rows=run('SELECT * FROM cq_audit ORDER BY id DESC LIMIT 26 OFFSET '.$offset)->fetchAll();foreach(array_slice($rows,0,25) as $r):?><p><?=e($r['created'].' · '.$r['actor'].' · '.$r['event'])?></p><?php endforeach;
endif;
if(isset($rows))foreach([-25=>'Previous',25=>'Next'] as $step=>$name)if($step<0?$offset>0:count($rows)>25):?><a class="chip" href="?<?=e(http_build_query(['page'=>$page,'start'=>max(0,$offset+$step),'q'=>$q??'','status'=>$status??'']))?>"><?=$name?></a><?php endif;
endif;?>
<footer><img src="/insignia.svg" width="105" alt="Insignia"> · Facility management</footer></main></body></html>
