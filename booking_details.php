<?php
declare(strict_types=1);
require __DIR__.'/config.php';
require_once __DIR__.'/stay-guide.php';
require_once __DIR__.'/parking-bays.php';
if(defined('GL_ADMIN_SESSION')&&GL_ADMIN_SESSION)requireAdmin();else requireCustomer();
$b=viewBooking((int)($_GET['id']??0));$id=(int)$b['id'];
if(glBookingStatus($b)===null)glBookingReviewPage($b);
expireDueHolds(1,$id);
$b=viewBooking($id);$u=guest();
if(($u['role']??'')==='customer')glTrackCustomerHold($b);
if(glBookingStatus($b)===null)glBookingReviewPage($b);
$cancelled=in_array($b['status'],['cancelled','expired'],true);
$demo=demoLedger($id);
$paid=paidAmount($id);$netPaid=netPaidAmount($id);$refunded=refundAmount($id);$pending=pendingRefundAmount($id);
$original=(float)$b['total_amount'];$final=$cancelled?0:(float)($b['final_total']??$original);
$due=$cancelled?0:checkoutDue($final,$netPaid+$demo['net']);
$extras=bookingExtras($id);
$q=$pdo->prepare('SELECT phase,method,status,amount,created_at,paid_at,provider_payment_id,order_reference FROM hms_payments WHERE booking_id=? ORDER BY id DESC');$q->execute([$id]);$payments=$q->fetchAll();
$q=$pdo->prepare('SELECT r.amount,r.status,r.provider_reference,p.status AS payment_status FROM hms_refunds r JOIN hms_payments p ON p.id=r.payment_id WHERE p.booking_id=? ORDER BY r.id DESC');$q->execute([$id]);$refunds=$q->fetchAll();
$q=$pdo->prepare('SELECT channel,status,created_at FROM hms_notifications WHERE booking_id=? AND event_name=? ORDER BY id DESC');
$noticeEvent=$b['status']==='checkout_pending'&&$due<0.01?'checkout_payment':$b['status'];
$q->execute([$id,$noticeEvent]);$notices=[];foreach($q->fetchAll() as $n) if (!isset($notices[$n['channel']])) $notices[$n['channel']]=$n;
uiHeader('Booking '.$b['reference']);
if (($parkingRoute=bookingParkingRoute($b))!=='') {
    $released=in_array($b['status'],['completed','cancelled','expired'],true);
    echo '<p class="panel"><strong>Parking</strong> · '.h($parkingRoute).($released?' · <strong>Released</strong>':' · <strong>Reserved</strong>').'</p>';
}
?>
<section class="panel">
    <p><?=h(GL_LEVELS[glLevel($b)])?> · Room <?=h((string)$b['room_number'])?></p>
    <?php if ($b['status']==='confirmed'||($b['status']==='checkout_pending'&&$due<0.01)): ?>
    <div role="status" style="background:#edf7ef;border:1px solid #badac4;border-radius:14px;padding:22px;color:#174e3c">
        <strong>✓ <?= $due>0?'Booking confirmed · Pay at reception':($demo['rows']?'Demo payment successful':'Payment successful') ?></strong>
        <h1 style="margin:8px 0;font-family:Georgia,serif">Thank you, <?=h($b['guest_name'])?>!</h1>
        <p><?=$b['status']==='checkout_pending'?'Your balance has been paid. Reception will complete checkout.':'Your room is booked at Green Leaf Grand.'?></p>
        <?php if(($u['role']??'')==='customer'):?><div class="actions"><a class="btn" href="mybooking.php">My dashboard</a><button type="button" class="muted" onclick="window.print()">Print receipt</button></div><?php endif;?>
        <p>Reservation <?=h($b['reference'])?> · Room <?=h((string)$b['room_number'])?> · <?=h($b['room_name'])?></p>
        <p><strong>Extra activities</strong> · <?= $extras ? h(implode(', ',array_column($extras,'name'))) : 'None' ?></p>
        <p><strong>Payment method</strong> · <?=h(bookingPaymentLabel($b,$demo))?></p>
        <strong>Total <?=money($final)?> · Paid <?=money($netPaid+$demo['net'])?> · Balance <?=money($due)?></strong>
        <?php if ($demo['rows']): ?><p>Simulation only. No real funds were transferred.</p><?php endif; ?>
    </div>
    <?php else: ?>
    <h1>Reservation <?=h($b['reference'])?></h1><p><span class="tag"><?=h(strtoupper(str_replace('_',' ',$b['status'])))?></span></p>
    <?php endif; ?>
    <div class="fields">
        <p><strong>Room</strong><br><?=h($b['room_name'])?> (<?=h((string)$b['room_number'])?>)</p>
        <p><strong>Guest</strong><br><?=h($b['guest_name'])?> · <?=(int)$b['guests']?> guest(s)</p>
        <p><strong>Receipt email</strong><br><?=h($b['guest_email'])?></p>
        <p><strong>Mobile</strong><br><?=h($b['guest_phone'])?></p>
        <p><strong>Booked at</strong><br><?=h(hotelLocalTime($b['created_at']))?></p>
        <p><strong>Confirmed at</strong><br><?=h(hotelLocalTime($b['confirmed_at']))?></p>
        <p><strong>Check-in</strong><br><?=h($b['check_in'].' '.cfg('check_in_time','14:00'))?> SLST</p>
        <p><strong>Check-out</strong><br><?=h($b['check_out'].' '.cfg('check_out_time','11:00'))?> SLST</p>
    </div>
    <?php if(($u['role']??'')==='customer'&&(int)$b['user_id']===(int)$u['id']):?><p><a class="btn" href="guest_requests.php?booking_id=<?=$id?>">Guest services &amp; complaints</a></p><?php endif;?>
    <h2>Itemized bill</h2>
    <div class="table-scroll"><table><thead><tr><th>Item</th><th>Amount</th></tr></thead><tbody>
        <tr><td>Room charge</td><td><?=money($b['room_amount'])?></td></tr>
        <?php foreach($extras as $e):?><tr><td><img src="<?=h(glExtra($e)['photo'])?>" alt="" width="60" height="42" style="vertical-align:middle;object-fit:cover;border-radius:7px"> <?=h($e['name'])?> ×<?=(int)$e['quantity']?></td><td><?=money($e['line_total'])?></td></tr><?php endforeach;?>
        <?php if (!$extras):?><tr><td>No extra activities</td><td><?=money(0)?></td></tr><?php endif;?>
        <?php if($cancelled):?><tr><td>Cancellation adjustment</td><td>-<?=money($original)?></td></tr><?php endif;?>
        <tr><th>Total bill</th><th><?=money($final)?></th></tr>
        <?php if ($demo['rows']): ?>
        <tr><td>Demo payment</td><td><?=money($demo['paid'])?></td></tr>
        <tr><td>Demo refund</td><td><?=money($demo['refunded'])?></td></tr>
        <tr><td>Net demo payment</td><td><?=money($demo['net'])?></td></tr>
        <?php else: ?>
        <tr><td>Payments received</td><td><?=money($paid)?></td></tr>
        <tr><td>Refund requested</td><td><?=money($pending)?></td></tr>
        <tr><td>Actually refunded</td><td><?=money($refunded)?></td></tr>
        <?php endif; ?>
        <tr><th>Balance due</th><th><?=money($due)?></th></tr>
    </tbody></table></div>
    <?php if($demo['rows'] && $b['status']!=='confirmed'):?><p class="alert">Demo only · No real money moved.</p><?php elseif($cancelled):?><p>No further charges. Refunds are marked complete only when the hotel records the actual refund.</p><?php endif;?>
    <?php if(($u['role']??'')==='customer'&&$b['status']==='held'):?>
        <p>Hold ends <?=h(hotelLocalTime($b['hold_expires_at']))?>. Choose how to confirm your reservation.</p>
        <a class="btn" href="payment.php?id=<?=$id?>">Choose payment method</a>
    <?php elseif(($u['role']??'')==='customer' && $b['status']==='checkout_pending' && $due>0):?><a class="btn" href="payment.php?id=<?=$id?>">Pay remaining balance</a>
    <?php elseif($b['status']==='confirmed' && $due>0):?><p>Booking confirmed. Pay the outstanding bill at reception.</p><?php if(($u['role']??'')==='customer'&&glCanDemoPrepay($b)):?><a class="btn" href="payment.php?id=<?=$id?>">Choose demo payment method</a><?php endif;?><?php endif;?>
    <?php if($b['status']==='completed' && (int)$b['user_id']===(int)$u['id']):?><p><a class="btn" href="review.php?id=<?=$id?>">Review this room</a> <a class="btn" href="hotel_review.php?id=<?=$id?>">Review hotel</a></p><?php endif;?>
    <h3>Payment history</h3>
    <div class="table-scroll"><table><tr><th>Time</th><th>Phase</th><th>Method / reference</th><th>Amount</th><th>Status</th></tr><?php foreach($demo['rows'] as $entry):?><tr><td><?=h(hotelLocalTime($entry['created_at']))?></td><td><?=h($entry['phase'])?></td><td><?=h($entry['method'])?> · <?=h($entry['reference'])?></td><td><?=money($entry['amount'])?></td><td><?= $entry['refunded_at']?'Demo refunded':'Demo paid' ?></td></tr><?php endforeach; ?><?php foreach($payments as $p):?><tr><td><?=h(hotelLocalTime($p['paid_at']??$p['created_at']))?></td><td><?=h($p['phase'])?></td><td><?=h($p['method'])?> · <?=h((string)($p['provider_payment_id']??$p['order_reference']??'—'))?></td><td><?=money($p['amount'])?></td><td><?=h($p['status'])?></td></tr><?php endforeach;?></table></div>
    <?php if(!$payments && !$demo['rows']):?><p>No payment has been collected yet.</p><?php endif;?>
    <?php if($refunds):?><h3>Refund history</h3><div class="table-scroll"><table><tr><th>Amount</th><th>Status</th><th>Refund reference</th></tr><?php foreach($refunds as $r):?><tr><td><?=money($r['amount'])?></td><td><?=h($r['payment_status']==='chargeback_review' && $r['status']!=='refunded'?'chargeback review — refund blocked':$r['status'])?></td><td><?=h($r['provider_reference']??'—')?></td></tr><?php endforeach;?></table></div><?php endif;?>
    <?php if(in_array($b['status'],['confirmed','cancelled','completed'],true)||$noticeEvent==='checkout_payment'):?>
        <h3>Email &amp; SMS</h3>
        <?php foreach(['email'=>'Email','sms'=>'SMS'] as $channel=>$label):?><p><?=h($label)?>: <?=isset($notices[$channel])?($notices[$channel]['status']==='sent'?'Accepted by provider (delivery not verified)':($channel==='sms' && !smsReady()?'SMS service not configured':'Failed — contact reception for retry')):($channel==='sms'&&!smsReady()?'SMS service not configured':'Not sent yet — contact reception')?></p><?php endforeach;?>
    <?php endif;?>

    <button type="button" class="muted" onclick="window.print()">Print reservation / bill</button>
</section>
<?php uiFooter();?>
