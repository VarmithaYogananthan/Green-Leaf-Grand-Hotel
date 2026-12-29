<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit('CLI only.');}
if(!in_array('--confirm-demo',$argv,true)){fwrite(STDERR,"Run with --confirm-demo to add fictional local staff records.\n");exit(1);}
const GL_STAFF_DEMO_CLI=true;
require __DIR__.'/config.php';require_once __DIR__.'/greenleaf_sample_staff.php';
try{
    if(!glStaffDemoSeedAllowed())throw new DomainException('Requires a local WAMP sandbox configuration.');
    $email=null;foreach($argv as $arg)if(str_starts_with($arg,'--admin-email='))$email=substr($arg,14);
    $q=$pdo->prepare("SELECT id FROM hms_users WHERE role='admin'".($email!==null?' AND email=?':'')." ORDER BY id LIMIT 2");
    $q->execute($email!==null?[$email]:[]);$ids=$q->fetchAll(PDO::FETCH_COLUMN);
    if(count($ids)!==1)throw new DomainException('Specify the existing administrator email with --admin-email=YOUR_EMAIL (exactly one admin is required).');
    $result=glSeedStaffDemo($pdo,(int)$ids[0]);echo "Staff demo records: ".json_encode($result).PHP_EOL."Existing records preserved; no actual payouts.\n";
}catch(Throwable $e){fwrite(STDERR,'Demo setup stopped: '.($e instanceof DomainException?$e->getMessage():'Check staff database setup and permissions.').PHP_EOL);exit(1);}
