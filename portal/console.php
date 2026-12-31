<?php
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/mail.php';
try{
    switch($argv[1]??''){
    case 'setup':
        foreach(['pdo_mysql','mbstring','openssl','curl'] as $ext)if(!extension_loaded($ext))throw new RuntimeException("Enable $ext");
        foreach(['MAIL_USERNAME','MAIL_PASSWORD','MAIL_HOST','TURNSTILE_SITE_KEY','TURNSTILE_SECRET'] as $k)requiredConfig($k);
        if(!address(mailbox()))throw new RuntimeException('Invalid notification address');
        foreach(explode(';',file_get_contents(__DIR__.'/schema.sql')) as $sql)if(trim($sql))db()->exec($sql);
        echo "Schema ready. No messages sent.\n"; break;
    case 'reset':
    case 'user':
        $email=$argv[2]??mailbox(); $role=$argv[3]??'admin';
        if(!address($email)||!in_array($role,['admin','staff'],true))throw new RuntimeException('Check email and role');
        $pass=bin2hex(random_bytes(16));
        if($argv[1]==='reset'){
            if(!run('UPDATE cq_users SET pass=?,version=version+1 WHERE email=?',[password_hash($pass,PASSWORD_DEFAULT),$email])->rowCount())throw new RuntimeException('Unknown user');
            audit("Password reset for $email");
        }else{
        run('INSERT INTO cq_users(email,pass,role) VALUES(?,?,?)',[$email,password_hash($pass,PASSWORD_DEFAULT),$role]);
        audit("Created $role $email");
        }
        echo "Login $email\nStore this password privately now: $pass\n";break;
    case 'worker':
        pump('sendQueuedMail');
        if(!touch(ROOT_HOME.'/.cinq-worker'))throw new RuntimeException('Unable to record worker time');
        break;
    case 'check':
        echo "Active accounts: ".run('SELECT COUNT(*) FROM cq_users WHERE active=1')->fetchColumn()."\n";
        $mail=prepareMail(['recipient'=>mailbox(),'reply_address'=>mailbox(),'subject'=>'Check','body'=>'Check']);
        if(!$mail->smtpConnect())throw new RuntimeException('SMTP login failed');
        $mail->smtpClose();echo "SMTP login passed. No email sent.\n";break;
    default: echo "Use setup, user [email] [admin|staff], reset [email], check or worker\n";
    }
}catch(Throwable $e){
    fwrite(STDERR,($e::class===RuntimeException::class?$e->getMessage():'Check configuration, database permissions or existing account. Error '.$e->getCode())."\n");exit(1);
}
