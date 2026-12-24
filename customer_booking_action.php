<?php
declare(strict_types=1);
require __DIR__.'/config.php';
$user=requireCustomer();
verifyCsrf();
$id=(int)($_POST['booking_id']??0);
$action=input('action',30);
try {
    $pdo->beginTransaction();
    $q=$pdo->prepare('SELECT * FROM hms_bookings WHERE id=? AND user_id=? FOR UPDATE');
    $q->execute([$id,$user['id']]);$b=$q->fetch();
    if (!$b) throw new DomainException('Reservation not found.');
    if ($action==='cancel') {
        cancelLockedBooking($b,input('reason',255));
        $event='cancelled';
        $message='Reservation cancelled. No further charges. Any collected payment is queued for refund; check the refund status.';
    } elseif ($action==='pay_at_reception') {
        if (!cfg('allow_pay_at_reception',true)) throw new DomainException('Pay at reception is unavailable. Choose secure online payment.');
        confirmReceptionLocked($b);
        $event='confirmed';
        $message='Booking confirmed. No payment collected yet; pay at reception.';
    } else {
        throw new DomainException('Invalid booking action.');
    }
    $pdo->commit();
} catch(Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    if (!$e instanceof DomainException) error_log('Booking action failed: '.$e->getMessage());
    flash($e instanceof DomainException?$e->getMessage():'Booking action failed. Please try again.','error');
    redirect('mybooking.php');
}
try { bookingNotice($id,$event); }
catch(Throwable $e) { error_log('Booking notice failure: '.$e->getMessage()); }
flash($message,'success');
redirect('booking_details.php?id='.$id);
