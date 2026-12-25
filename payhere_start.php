<?php
require __DIR__.'/config.php';$u=requireGuest();verifyCsrf();
if (localDemoEnabled()) errorPage('Demo only','Live payments are disabled here.',403);
$merchant=(string)cfg('payhere_merchant_id');$secret=(string)cfg('payhere_merchant_secret');
if (!$merchant || !$secret || !str_starts_with((string)cfg('base_url'),'https://')) errorPage('Gateway unavailable','Set an HTTPS public domain and PayHere credentials first.',503);
$choice=input('payment_choice',10);if(!in_array($choice,['online','card'],true)) $choice='online';
$address=input('address',160);$city=input('city',100);
if(strlen($address)<5 || strlen($city)<2) errorPage('Billing details missing','Enter your real billing address and city.');
$id=(int)($_POST['booking_id']??0);$b=viewBooking($id);
$pdo->beginTransaction();
try {
    $q=$pdo->prepare('SELECT * FROM hms_bookings WHERE id=? FOR UPDATE');$q->execute([$id]);$b=$q->fetch();
    if (demoLedger($id)['rows']) throw new DomainException('Demo reservations cannot accept real payments.');
    $held=$b && $b['status']==='held' && strtotime($b['hold_expires_at'])>time();
    $checkout=$b && $b['status']==='checkout_pending';
    if (!$held && !$checkout) throw new DomainException('Booking hold expired or payment not allowed.');
    $total=(float)($checkout?$b['final_total']:$b['total_amount']);$due=checkoutDue($total,netPaidAmount($id));
    if ($due<0.01) throw new DomainException('Nothing to pay.');
    $order='GLP-'.strtoupper(bin2hex(random_bytes(9)));
    $pdo->prepare("INSERT INTO hms_payments(booking_id,phase,method,amount,order_reference) VALUES(?,?,'payhere',?,?)")->execute([$id,$checkout?'checkout':'booking',number_format($due,2,'.',''),$order]);
    $pdo->commit();
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();errorPage('Payment unavailable',$e instanceof DomainException?$e->getMessage():'Could not create a payment session.');}
$parts=preg_split('/\s+/',trim($b['guest_name']),2);$amount=number_format($due,2,'.','');
$fields=['merchant_id'=>$merchant,'return_url'=>baseUrl('booking_details.php?id='.$id),'cancel_url'=>baseUrl('booking_details.php?id='.$id),'notify_url'=>baseUrl('payhere_notify.php'),
 'order_id'=>$order,'items'=>'Green Leaf Grand '.$b['reference'],'currency'=>'LKR','amount'=>$amount,
 'first_name'=>$parts[0]??'Guest','last_name'=>$parts[1]??'Guest','email'=>$b['guest_email'],
 'phone'=>$b['guest_phone'],'address'=>$address,'city'=>$city,'country'=>'Sri Lanka',
 'hash'=>payhereSignature($merchant,$order,$amount,'LKR',$secret)];
$endpoint=cfg('payhere_sandbox',true)?'https://sandbox.payhere.lk/pay/checkout':'https://www.payhere.lk/pay/checkout';
uiHeader('Continue to PayHere');echo '<section class="panel"><h1>Continue to PayHere</h1><p>Preferred method: '.($choice==='card'?'Debit / credit card':'Online payment').'. Select the available method at the gateway.</p><p>You will enter card details only on PayHere. This page does not collect card numbers.</p><p>Payment: '.money($due).'</p><form method="post" action="'.h($endpoint).'">';foreach($fields as $k=>$v)echo '<input type="hidden" name="'.h($k).'" value="'.h((string)$v).'">';echo '<button>Go to secure payment</button></form></section>';uiFooter();
