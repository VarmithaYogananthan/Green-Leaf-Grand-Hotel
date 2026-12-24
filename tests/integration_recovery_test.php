<?php
declare(strict_types=1);
// Disposable CI database + local Mailpit ONLY. Never send test data to a real recipient.
if (PHP_SAPI!=='cli' || getenv('HOTEL_CI_TEST')!=='1') exit(1);
require dirname(__DIR__).'/config.php';
if (cfg('mail_host')!=='127.0.0.1' || (int)cfg('mail_port')!==1025 || cfg('mail_auth') || smsReady() ||
    cfg('payhere_merchant_id')!=='ci-merchant-not-real') throw new RuntimeException('Unsafe integration test configuration.');
function expect(bool $val,string $what): void {if(!$val)throw new RuntimeException($what);}
function withBookingLock(int $id,callable $action): void {
    global $pdo;
    $pdo->beginTransaction();
    try {
        $q=$pdo->prepare('SELECT * FROM hms_bookings WHERE id=? FOR UPDATE');$q->execute([$id]);$action($q->fetch());$pdo->commit();
    } catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
function setupOrder(int $id,string $phase='booking',?float $amount=null): array {
    global $pdo;
    $b=booking($id);$amount=number_format($amount??(float)$b['total_amount'],2,'.','');
    $order='CI-'.bin2hex(random_bytes(12));
    $pdo->prepare("INSERT INTO hms_payments(booking_id,phase,method,amount,order_reference) VALUES(?,?,'payhere',?,?)")->execute([$id,$phase,$amount,$order]);
    return ['merchant_id'=>cfg('payhere_merchant_id'),'order_id'=>$order,'payhere_amount'=>$amount,'payhere_currency'=>'LKR','status_code'=>'2','payment_id'=>'TEST-'.bin2hex(random_bytes(12))];
}
function signCallback(array $p): array {
    $p['md5sig']=payhereCallbackSignature($p['merchant_id'],$p['order_id'],$p['payhere_amount'],$p['payhere_currency'],$p['status_code'],cfg('payhere_merchant_secret'));
    return $p;
}
function paymentStatus(string $order): string {
    global $pdo;
    $q=$pdo->prepare('SELECT status FROM hms_payments WHERE order_reference=?');$q->execute([$order]);return (string)$q->fetchColumn();
}
function noticeCount(int $id,string $status): int {
    global $pdo;
    $q=$pdo->prepare("SELECT COUNT(*) FROM hms_notifications WHERE booking_id=? AND channel='email' AND status=?");
    $q->execute([$id,$status]);return (int)$q->fetchColumn();
}
function mailpitGet(string $path): array {
    $ctx=stream_context_create(['http'=>['timeout'=>3]]);
    $contents=file_get_contents('http://127.0.0.1:8025'.$path,false,$ctx);
    if ($contents===false) throw new RuntimeException('Test inbox unavailable');
    return json_decode($contents,true,512,JSON_THROW_ON_ERROR);
}
$room=$pdo->query('SELECT * FROM hms_rooms WHERE is_active=1 ORDER BY id LIMIT 1')->fetch();
$ids=[];$i=0;
$make=function() use($room,&$ids,&$i):int {
    $i++;$in=gmdate('Y-m-d',time()+(20+$i*3)*86400);$out=gmdate('Y-m-d',time()+(21+$i*3)*86400);
    $id=createBooking(['room_id'=>$room['id'],'guest_name'=>'Integration Test','guest_email'=>'recipient@example.invalid','guest_phone'=>'+94770000000','source'=>'website','check_in'=>$in,'check_out'=>$out,'guests'=>1,'services'=>[]]);
    $ids[]=$id;return $id;
};
try {
    $id=$make();$order=setupOrder($id);
    expect(processPayHereNotification([])['http']===400,'malformed rejected');
    $bad=signCallback($order);$bad['md5sig']=str_repeat('0',32);
    expect(processPayHereNotification($bad)['http']===403,'invalid signature rejected');
    expect(paymentStatus($order['order_id'])==='pending','invalid callback no receipt');
    $wrong=$order;$wrong['payhere_amount']='0.01';
    expect(processPayHereNotification(signCallback($wrong))['http']===400,'signed wrong amount rejected');
    $pending=$order;$pending['status_code']='0';expect(processPayHereNotification(signCallback($pending))['http']===200,'pending callback');
    expect(paymentStatus($order['order_id'])==='pending','pending never marks paid');
    $failed=$order;$failed['status_code']='-2';processPayHereNotification(signCallback($failed));
    expect(paymentStatus($order['order_id'])==='failed','failed callback recorded');
    $result=processPayHereNotification(signCallback($order));
    expect($result['confirmed_id']===$id && booking($id)['status']==='confirmed','verified success confirms booking');
    expect(paidAmount($id)===(float)$order['payhere_amount'],'verified amount recorded');
    expect(processPayHereNotification(signCallback($order))['confirmed_id']===null,'duplicate callback idempotent');
    expect(paidAmount($id)===(float)$order['payhere_amount'],'duplicate does not double bill');
    withBookingLock($id,fn($b)=>cancelLockedBooking($b,'Before stay'));
    expect(pendingRefundAmount($id)===(float)$order['payhere_amount'],'prepaid cancellation refund pending');
    $chargeback=$order;$chargeback['status_code']='-3';processPayHereNotification(signCallback($chargeback));
    expect(paymentStatus($order['order_id'])==='chargeback_review' && pendingRefundAmount($id)===0.0,'dispute blocks refund queue total');
    $id=$make();$order=setupOrder($id);withBookingLock($id,fn($b)=>cancelLockedBooking($b,'Hold cancelled'));
    expect(processPayHereNotification(signCallback($order))['confirmed_id']===null,'late cancellation success not confirmation');
    expect(booking($id)['status']==='cancelled' && paymentStatus($order['order_id'])==='reconciliation_required','cancelled room not resurrected');
    expect(pendingRefundAmount($id)===(float)$order['payhere_amount'],'late paid cancelled room automatically queued');
    processPayHereNotification(signCallback($order));
    expect(pendingRefundAmount($id)===(float)$order['payhere_amount'],'late duplicate does not double refund');
    $chargeback=$order;$chargeback['status_code']='-3';processPayHereNotification(signCallback($chargeback));
    expect(paymentStatus($order['order_id'])==='chargeback_review' && pendingRefundAmount($id)===0.0,'late receipt chargeback blocks manual refund');
    $id=$make();$order=setupOrder($id);$pdo->prepare("UPDATE hms_bookings SET hold_expires_at=UTC_TIMESTAMP()-INTERVAL 1 MINUTE WHERE id=?")->execute([$id]);
    processPayHereNotification(signCallback($order));
    expect(booking($id)['status']==='expired' && pendingRefundAmount($id)===(float)$order['payhere_amount'],'expired hold late payment queued');
    $id=$make();withBookingLock($id,'confirmReceptionLocked');
    $pdo->prepare("UPDATE hms_bookings SET status='checkout_pending',checked_in_at=UTC_TIMESTAMP(),final_total=total_amount WHERE id=?")->execute([$id]);
    $order=setupOrder($id,'checkout');$result=processPayHereNotification(signCallback($order));
    expect($result['confirmed_id']===null && booking($id)['status']==='checkout_pending' && checkoutDue((float)$order['payhere_amount'],netPaidAmount($id))===0.0,'checkout callback settles balance but does not fake completed stay');
    // Exercise real SMTP transport to local Mailpit, no external email or SMS.
    expect(mailReady(),'test SMTP ready');
    $id=$make();withBookingLock($id,'confirmReceptionLocked');$ref=booking($id)['reference'];
    logNotice($id,'email','confirmed','recipient@example.invalid',false,'Simulated transient failure');
    expect(retryBookingNotices(20)>=0 && noticeCount($id,'sent')===0,'cooldown prevents immediate retry');
    $pdo->prepare("UPDATE hms_notifications SET created_at=UTC_TIMESTAMP()-INTERVAL 20 MINUTE WHERE booking_id=?")->execute([$id]);
    expect(retryBookingNotices(20)>0 && noticeCount($id,'sent')===1,'recover failed email via real local SMTP');
    bookingNotice($id,'confirmed',false,['email']);retryBookingNotices(20);
    expect(noticeCount($id,'sent')===1,'accepted mail not sent again');
    $mail=null;
    for($attempt=0;$attempt<10 && !$mail;$attempt++) {
        $list=mailpitGet('/api/v1/messages');
        foreach($list['messages']??[] as $message) if (str_contains($message['Subject']??'',$ref)) {$mail=mailpitGet('/api/v1/message/'.rawurlencode($message['ID']));break;}
        if(!$mail) usleep(200000);
    }
    expect(is_array($mail) && str_contains((string)($mail['Text']??''),$ref) && str_contains((string)($mail['Text']??''),'Room:'),'booking email actually arrived in test inbox with required details');
    $id=$make();withBookingLock($id,'confirmReceptionLocked');
    for($j=0;$j<3;$j++)logNotice($id,'email','confirmed','recipient@example.invalid',false,'Simulated three failures');
    $pdo->prepare("UPDATE hms_notifications SET created_at=UTC_TIMESTAMP()-INTERVAL 20 MINUTE WHERE booking_id=?")->execute([$id]);
    retryBookingNotices(20);
    expect(noticeCount($id,'failed')===3 && noticeCount($id,'sent')===0,'automatic retry capped after three attempts');
    echo "Verified callback, refund queue, chargeback, retry and local SMTP inbox integration tests passed.\n";
} finally {
    foreach($ids as $id) {
        $pdo->prepare('DELETE FROM hms_notifications WHERE booking_id=?')->execute([$id]);
        $pdo->prepare('DELETE r FROM hms_refunds r JOIN hms_payments p ON r.payment_id=p.id WHERE p.booking_id=?')->execute([$id]);
        $pdo->prepare('DELETE FROM hms_payments WHERE booking_id=?')->execute([$id]);
        $pdo->prepare('DELETE FROM hms_booking_services WHERE booking_id=?')->execute([$id]);
        $pdo->prepare('DELETE FROM hms_bookings WHERE id=?')->execute([$id]);
    }
}
