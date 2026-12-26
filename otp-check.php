<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') {http_response_code(404); exit;}
require __DIR__.'/config.php';
echo 'CLI mail settings: '.(mailReady()?'present':'incomplete').PHP_EOL;
$q=$pdo->query("SELECT n.created_at,n.status,n.error_detail,u.role FROM hms_notifications n LEFT JOIN hms_users u ON u.email=n.recipient WHERE n.event_name='otp' AND n.channel='email' ORDER BY n.id DESC LIMIT 6");
foreach($q as $r){
    $category='unknown';
    foreach(['authenticate'=>'SMTP authentication failed','certificate'=>'TLS certificate check failed','timed out'=>'Timeout','connect'=>'SMTP connection failed','recipient'=>'Recipient rejected','encryption'=>'Encryption setting','not configured'=>'Missing configuration','quota'=>'Quota','limit'=>'Provider limit'] as $key=>$label){
        if(stripos((string)$r['error_detail'],$key)!==false){$category=$label;break;}
    }
    echo $r['created_at'].' | '.($r['role']==='admin'?'admin':'guest').' | '.($r['status']==='sent'?'SMTP accepted':$category).PHP_EOL;
}
