<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
require dirname(__DIR__).'/config.php';
$options=getopt('', ['email:','sms:']);
echo 'Database: connected'.PHP_EOL;
echo 'SMTP configured: '.(mailReady()?'yes':'no').PHP_EOL;
echo 'SMS configured: '.(smsReady()?'yes':'no').PHP_EOL;
echo 'PayHere credentials: '.(cfg('payhere_merchant_id') && cfg('payhere_merchant_secret')?'present':'missing').PHP_EOL;
echo 'PayHere HTTPS callback base: '.(str_starts_with((string)cfg('base_url'),'https://')?'configured (reachability not verified)':'missing').PHP_EOL;
echo 'PayHere mode: '.(cfg('payhere_sandbox',true)?'sandbox':'live').PHP_EOL;
$failed=false;
if (isset($options['email'])) {
    $email=(string)$options['email'];
    if (!filter_var($email,FILTER_VALIDATE_EMAIL)) {fwrite(STDERR,"Invalid test email.\n");exit(1);}
    $ok=sendEmail($email,'Green Leaf Grand delivery test','This is a hotel SMTP connectivity test. No booking or payment was created.',null,'diagnostic');
    echo 'Test email: '.($ok?'SMTP accepted; check recipient inbox and spam':'failed; inspect admin notification log').PHP_EOL;
    $failed=$failed||!$ok;
}
if (isset($options['sms'])) {
    $phone=(string)$options['sms'];
    if (!preg_match('/^\+[1-9][0-9]{7,14}$/D',$phone)) {fwrite(STDERR,"Use a valid + country code phone number.\n");exit(1);}
    $ok=sendSms($phone,'Green Leaf Grand SMS connectivity test. No booking or payment created.',null,'diagnostic');
    echo 'Test SMS: '.($ok?'provider accepted; verify handset':'failed; inspect admin notification log').PHP_EOL;
    $failed=$failed||!$ok;
}
exit($failed?1:0);
