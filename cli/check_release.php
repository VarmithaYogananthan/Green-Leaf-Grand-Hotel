<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit('CLI only.');}
require dirname(__DIR__).'/config.php';
$production=in_array('--production',$argv,true);
$failures=0;
function result(string $label,bool $ok):void {
    global $failures;
    echo ($ok?'[PASS] ':'[REVIEW] ').$label.PHP_EOL;
    if(!$ok)$failures++;
}
echo 'Green Leaf Grand | '.($production?'Production deployment':'Local demo').' preflight'.PHP_EOL;
echo 'Read-only checks. No email, card charges, SMS, credentials or guest records are transmitted.'.PHP_EOL.PHP_EOL;
result('PHP 8.1+ and PDO MySQL / cURL available',version_compare(PHP_VERSION,'8.1','>=')&&extension_loaded('pdo_mysql')&&extension_loaded('curl'));
$tables=['hms_users','hms_rooms','hms_bookings','hms_notifications','hms_staff','gl_staff_accounts','gl_staff_profiles','gl_salary_payments','gl_staff_attendance','gl_manager_access'];
$q=$pdo->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');
foreach($tables as $table){$q->execute([$table]);result('Database table: '.$table,(int)$q->fetchColumn()===1);}
$result=$pdo->query("SELECT COUNT(*) FROM hms_users WHERE role='admin'")->fetchColumn();
result('At least one administrator account exists',(int)$result>0);
result('At least one active room configured',(int)$pdo->query('SELECT COUNT(*) FROM hms_rooms WHERE is_active=1')->fetchColumn()>0);
$base=(string)cfg('base_url');$scheme=parse_url($base,PHP_URL_SCHEME);$host=parse_url($base,PHP_URL_HOST);
if($production){
    $property=glProperty();
    result('Public HTTPS base URL configured',$scheme==='https'&&is_string($host)&&!in_array(strtolower($host),['localhost','127.0.0.1','[::1]'],true));
    result('Local payment simulation explicitly disabled',cfg('local_payment_demo',null)===false);
    result('Verified property address and reception contact configured',$property['address']!==''&&($property['email']!==''||$property['phone']!==''||$property['landline']!==''));
    result('SMTP configuration uses authenticated TLS',mailReady()&&cfg('mail_auth',true)&&in_array(cfg('mail_encryption'),['tls','ssl'],true));
    echo '[MANUAL] Verify actual mail delivery, backup restore, HTTPS server settings, registered image rights, retention/privacy and access control.'.PHP_EOL;
    echo '[MANUAL] Enable real gateway only if requested by the client and independently tested; sandbox/demo is not a production payment service.'.PHP_EOL;
}else{
    result('Local base URL',in_array($host,['localhost','127.0.0.1','[::1]'],true));
    result('Sandbox configuration; no real payment intended',cfg('payhere_sandbox',true)&&cfg('local_payment_demo',null)!==false);
    echo '[MANUAL] Use a test inbox/authorized recipient and sample data only. Demo payment is local, not a real charge.'.PHP_EOL;
}
echo PHP_EOL.($failures?'Preflight requires review: '.$failures.' item(s).':'Preflight passed; manual verification still required.').PHP_EOL;
exit($failures?1:0);
