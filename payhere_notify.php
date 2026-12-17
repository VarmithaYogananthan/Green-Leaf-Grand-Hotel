<?php
// Public PayHere server-to-server endpoint. NEVER accept browser return as proof of payment.
require __DIR__.'/config.php';
if ($_SERVER['REQUEST_METHOD']!=='POST') {http_response_code(405);exit;}
$merchant=(string)($_POST['merchant_id']??'');$order=(string)($_POST['order_id']??'');$rawAmount=(string)($_POST['payhere_amount']??'');
$currency=(string)($_POST['payhere_currency']??'');$status=(string)($_POST['status_code']??'');$signature=(string)($_POST['md5sig']??'');
$secret=(string)cfg('payhere_merchant_secret');
if (!$secret || !preg_match('/^[a-fA-F0-9]{32}$/D',$signature) || !hash_equals((string)cfg('payhere_merchant_id'),$merchant) || !hash_equals(payhereCallbackSignature($merchant,$order,$rawAmount,$currency,$status,$secret),strtoupper($signature))) {http_response_code(403);exit('Invalid signature');}
if (!preg_match('/^[0-9]{1,9}(?:\.[0-9]{1,2})?$/',$rawAmount) || $currency!=='LKR') {http_response_code(400);exit('Invalid money');}
$q=$pdo->prepare('SELECT booking_id FROM hms_payments WHERE order_reference=?');$q->execute([$order]);$bookingId=(int)$q->fetchColumn();
if (!$bookingId) {http_response_code(404);exit('Unknown order');}
$sendConfirm=false;
try {
    $pdo->beginTransaction();
    $q=$pdo->prepare('SELECT * FROM hms_bookings WHERE id=? FOR UPDATE');$q->execute([$bookingId]);$b=$q->fetch();
    $q=$pdo->prepare('SELECT * FROM hms_payments WHERE order_reference=? FOR UPDATE');$q->execute([$order]);$p=$q->fetch();
    if (!$b || !$p || number_format((float)$rawAmount,2,'.','')!==number_format((float)$p['amount'],2,'.','') || $p['currency']!=='LKR') throw new DomainException('Payment amount mismatch');
    if ($status==='-3' && $p['status']==='paid') {
        $pdo->prepare("UPDATE hms_payments SET status='chargeback_review' WHERE id=?")->execute([$p['id']]);
        $pdo->commit();http_response_code(200);exit('Chargeback flagged for manual review');
    }
    if (in_array($p['status'],['paid','reconciliation_required','chargeback_review','refund_pending','refunded'],true)) {$pdo->commit();http_response_code(200);exit('Already processed');}
    if ($status==='2') {
        $paymentId=trim((string)($_POST['payment_id']??''));
        if ($paymentId==='') throw new DomainException('Provider payment reference missing');
        $otherPaidQuery=$pdo->prepare("SELECT COALESCE(SUM(amount),0) FROM hms_payments WHERE booking_id=? AND status='paid'");
        $otherPaidQuery->execute([$bookingId]);
        $alreadyPaid=(float)$otherPaidQuery->fetchColumn();
        $bill=(float)($p['phase']==='checkout' ? $b['final_total'] : $b['total_amount']);
        $remainingCents=(int)round(($bill-$alreadyPaid)*100);
        $paymentCents=(int)round((float)$p['amount']*100);
        $disposition=paymentDisposition($p['phase'],$b['status'],$b['hold_expires_at'],$paymentCents,$remainingCents,time());
        // Late, duplicate or excessive provider payments need staff reconciliation; never double-book.
        $newStatus=$disposition==='reconciliation_required'?'reconciliation_required':'paid';
        $pdo->prepare('UPDATE hms_payments SET status=?,provider_payment_id=?,paid_at=UTC_TIMESTAMP() WHERE id=?')->execute([$newStatus,$paymentId,$p['id']]);
        if ($disposition==='confirm_booking') {$pdo->prepare("UPDATE hms_bookings SET status='confirmed',confirmed_at=UTC_TIMESTAMP() WHERE id=?")->execute([$bookingId]);$sendConfirm=true;}
        // Checkout only marked complete by admin once final balance is settled.
    } elseif (in_array($status,['-1','-2','-3'],true)) {
        $pdo->prepare("UPDATE hms_payments SET status='failed' WHERE id=?")->execute([$p['id']]);
    }
    $pdo->commit();
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();error_log('PayHere notification failure: '.$e->getMessage());http_response_code($e instanceof DomainException?400:500);exit('Callback not processed');}
http_response_code(200);echo 'OK';
if ($sendConfirm) { // Notification failures never undo a financially confirmed transaction.
    if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
    try {bookingNotice($bookingId,'confirmed');}catch(Throwable $e){error_log('Booking notice failure: '.$e->getMessage());}
}
