<?php
declare(strict_types=1);
// Read-only WAMP diagnostic. Never send credentials, names, email, or phone numbers.
if(PHP_SAPI!=='cli'){http_response_code(403);exit('CLI only.');}
require __DIR__.'/config.php';
$arg=$argv[1]??'3';
if(!ctype_digit($arg)||(int)$arg<1){fwrite(STDERR,"Usage: php greenleaf_check_booking.php BOOKING_ID\n");exit(1);}
$id=(int)$arg;
try{
    echo "Green Leaf Grand reservation diagnostic (read-only)\n";
    echo "PHP UTC: ".gmdate('Y-m-d H:i:s')."\n";
    echo "Database UTC: ".$pdo->query('SELECT UTC_TIMESTAMP()')->fetchColumn()."\n";
    echo "PDO column labels: ".($pdo->getAttribute(PDO::ATTR_CASE)===PDO::CASE_LOWER?'lowercase (compatible)':'not normalized')."\n";
    $q=$pdo->query("SELECT column_name,column_type,is_nullable FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='hms_bookings' AND LOWER(column_name) IN ('status','hold_expires_at') ORDER BY ordinal_position");
    foreach($q->fetchAll() as $column)echo 'Column: '.$column['column_name'].' | '.$column['column_type'].' | nullable '.$column['is_nullable']."\n";
    $q=$pdo->prepare('SELECT status AS booking_status,hold_expires_at AS hold_expiry,TIMESTAMPDIFF(SECOND,UTC_TIMESTAMP(),hold_expires_at) AS remaining_seconds FROM hms_bookings WHERE id=?');
    $q->execute([$id]);$row=$q->fetch();
    if(!$row){echo "No reservation found by ID ".$id.".\n";exit(0);}
    echo "Booking ID: ".$id."\n";
    echo "Stored status: ".json_encode($row['booking_status'],JSON_INVALID_UTF8_SUBSTITUTE)."\n";
    echo "Hold expiry (UTC): ".($row['hold_expiry']??'NULL')."\n";
    echo "Hold seconds remaining: ".($row['remaining_seconds']??'N/A')."\n";
    $status=glBookingStatus(['status'=>$row['booking_status']]);
    $b=booking($id);
    echo "Booking lookup sees status: ".json_encode($b['status']??null,JSON_INVALID_UTF8_SUBSTITUTE)."\n";
    $q=$pdo->prepare('SELECT COUNT(*) FROM hms_payments WHERE booking_id=?');$q->execute([$id]);
    echo "Real payment record count: ".(int)$q->fetchColumn()."\n";
    echo "Demo payment record count: ".count(demoLedger($id)['rows'])."\n";
    if($status===null)echo "RESULT: Unknown stored status. Do not change or recreate this reservation until an administrator checks it. Send this diagnostic output for review.\n";
    elseif(canConfirmAtReception(['status'=>$status,'hold_expires_at'=>$row['hold_expiry']],time()))echo "RESULT: Active payment hold. Refresh payment.php?id=".$id." and choose a demo method.\n";
    elseif(in_array($status,['held','expired'],true))echo "RESULT: Hold expired or has no valid expiry. Start a new reservation after checking room availability.\n";
    else echo "RESULT: Reservation status is ".$status.". Check its dashboard / receipt for the next action.\n";
    echo "No records were changed.\n";
}catch(Throwable $e){
    // Do not expose configuration values or database credentials.
    fwrite(STDERR,"Diagnostic could not read the expected booking schema. Error class: ".get_class($e).". Contact support.\n");exit(1);
}
