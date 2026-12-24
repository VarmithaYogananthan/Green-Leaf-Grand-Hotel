<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') exit(1);
require dirname(__DIR__).'/config.php';
function verify(bool $condition,string $message): void { if (!$condition) throw new RuntimeException($message); }
function locked(int $id, callable $operation): void {
    global $pdo;
    $pdo->beginTransaction();
    try {
        $q=$pdo->prepare('SELECT * FROM hms_bookings WHERE id=? FOR UPDATE');$q->execute([$id]);
        $operation($q->fetch());$pdo->commit();
    } catch(Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack();throw $e; }
}
function expectDomain(callable $fn): void { try { $fn(); } catch(DomainException $e) { return; } throw new RuntimeException('Expected domain rejection'); }
$room=$pdo->query('SELECT * FROM hms_rooms WHERE is_active=1 ORDER BY id LIMIT 1')->fetch();
$services=$pdo->query('SELECT * FROM hms_services WHERE is_active=1 ORDER BY id LIMIT 2')->fetchAll();
verify(count($services)===2,'demo services');
$in=(new DateTimeImmutable('+10 days',new DateTimeZone('Asia/Colombo')))->format('Y-m-d');
$out=(new DateTimeImmutable('+12 days',new DateTimeZone('Asia/Colombo')))->format('Y-m-d');
$data=['room_id'=>$room['id'],'guest_name'=>'Lifecycle Test','guest_email'=>'test@example.invalid','guest_phone'=>'+94770000000','source'=>'website','check_in'=>$in,'check_out'=>$out,'guests'=>1,'services'=>array_column($services,'id')];
$ids=[];
try {
    $id=createBooking($data);$ids[]=$id;$b=booking($id);
    verify(count(bookingExtras($id))===2,'multiple selected extras saved');
    $expected=(float)$room['price_per_night']*2;
    foreach($services as $s) $expected+=(float)$s['price']*($s['billing_unit']==='per_night'?2:1);
    verify(abs((float)$b['total_amount']-$expected)<0.01,'server itemized bill');
    locked($id,'confirmReceptionLocked');
    verify(booking($id)['status']==='confirmed' && paidAmount($id)===0.0,'cash choice confirms without payment');
    expectDomain(fn()=>locked($id,'confirmReceptionLocked'));
    locked($id,fn($b)=>cancelLockedBooking($b,'Customer cancelled'));
    verify(booking($id)['status']==='cancelled' && (float)booking($id)['final_total']===0.0 && pendingRefundAmount($id)===0.0,'unpaid cancellation releases room and zeroes bill');
    $id=createBooking($data);$ids[]=$id;$b=booking($id);
    // Simulate a verified prepayment only in disposable test DB.
    locked($id,function($b) use($pdo,$id) {
        $pdo->prepare("INSERT INTO hms_payments(booking_id,phase,method,status,amount,paid_at) VALUES(?,'booking','payhere','paid',?,UTC_TIMESTAMP())")->execute([$id,$b['total_amount']]);
        $pdo->prepare("UPDATE hms_bookings SET status='confirmed',confirmed_at=UTC_TIMESTAMP() WHERE id=?")->execute([$id]);
    });
    locked($id,fn($b)=>cancelLockedBooking($b,'Cancelled before stay'));
    verify(pendingRefundAmount($id)===(float)$b['total_amount'] && refundAmount($id)===0.0,'prepaid cancellation requests refund without claiming success');
    expectDomain(fn()=>locked($id,fn($b)=>cancelLockedBooking($b,'duplicate cancellation')));
    $id=createBooking($data);$ids[]=$id;
    locked($id,'confirmReceptionLocked');
    locked($id,function($b) use($pdo,$id) {
        $pdo->prepare("UPDATE hms_bookings SET status='checked_in',checked_in_at=UTC_TIMESTAMP() WHERE id=?")->execute([$id]);
    });
    expectDomain(fn()=>locked($id,fn($b)=>cancelLockedBooking($b,'Cannot cancel stay')));
    locked($id,function($b) use($pdo,$id) {
        $pdo->prepare("UPDATE hms_bookings SET status='checkout_pending',final_total=total_amount WHERE id=?")->execute([$id]);
        $pdo->prepare("INSERT INTO hms_payments(booking_id,phase,method,status,amount,paid_at) VALUES(?,'checkout','cash','paid',?,UTC_TIMESTAMP())")->execute([$id,$b['total_amount']]);
    });
    expectDomain(fn()=>locked($id,fn($b)=>cancelLockedBooking($b,'Cannot cancel checkout')));
    locked($id,function($b) use($pdo,$id) {
        verify(checkoutDue((float)$b['final_total'],netPaidAmount($id))===0.0,'settled checkout');
        $pdo->prepare("UPDATE hms_bookings SET status='completed',checked_out_at=UTC_TIMESTAMP() WHERE id=?")->execute([$id]);
    });
    expectDomain(fn()=>locked($id,fn($b)=>cancelLockedBooking($b,'Cannot cancel completed')));
    verify(paidAmount($id)>0 && pendingRefundAmount($id)===0.0,'completed payment retained');
} finally {
    foreach($ids as $id) {
        $pdo->prepare('DELETE r FROM hms_refunds r JOIN hms_payments p ON r.payment_id=p.id WHERE p.booking_id=?')->execute([$id]);
        $pdo->prepare('DELETE FROM hms_payments WHERE booking_id=?')->execute([$id]);
        $pdo->prepare('DELETE FROM hms_booking_services WHERE booking_id=?')->execute([$id]);
        $pdo->prepare('DELETE FROM hms_bookings WHERE id=?')->execute([$id]);
    }
}
echo "Booking lifecycle database tests passed\n";
