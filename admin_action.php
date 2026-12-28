<?php
if(!defined('GL_MANAGER_ROUTE'))define('GL_ADMIN_SESSION',true);

require __DIR__.'/config.php';require_once __DIR__.'/greenleaf_manager.php';$admin=requireHotelOperator();verifyCsrf();$action=input('action',40);
$operatorHome=glOperatorHome($admin);$manager=$admin['role']==='manager';
if($manager&&!in_array($action,['room_add','room_toggle','staff_booking','checkin','cancel','prepare_checkout','complete_checkout'],true)){http_response_code(403);exit('Payment, account and financial actions require an administrator.');}
if($manager&&$action==='staff_booking'&&input('external_paid_reference',120)!==''){http_response_code(403);exit('Only administrators record external payments.');}$bookingId=(int)($_POST['booking_id']??0);$notifyId=null;$notifyEvent='';$resendNotice=false;
try {
 if ($action==='room_add') {
    $number=input('room_number',40);$name=input('room_name',160);$type=input('room_type',100);$description=input('description',2000);$price=(float)($_POST['price']??0);$capacity=(int)($_POST['capacity']??0);
    if (!$number || !$name || !$type || $price<=0 || $capacity<1 || $capacity>30) throw new DomainException('Enter valid room details.');
    $image='';if (!empty($_FILES['photo']) && ($_FILES['photo']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE) {
        $f=$_FILES['photo'];if($f['error']!==UPLOAD_ERR_OK || $f['size']>3000000)throw new DomainException('Image must be smaller than 3 MB.');
        $mime=(new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);$ext=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'][$mime]??null;
        if(!$ext || !getimagesize($f['tmp_name']))throw new DomainException('Invalid image type.');
        $image='hms_'.bin2hex(random_bytes(12)).'.'.$ext;
        if(!move_uploaded_file($f['tmp_name'],__DIR__.'/image/'.$image))throw new RuntimeException('Unable to save uploaded room photo.');
    }
    $pdo->prepare('INSERT INTO hms_rooms(room_number,room_name,room_type,description,image_path,max_guests,price_per_night) VALUES(?,?,?,?,?,?,?)')->execute([$number,$name,$type,$description,$image,$capacity,number_format($price,2,'.','')]);
    audit((int)$admin['id'],null,'room_add',$number);flash('Room added.','success');
 } elseif($action==='room_toggle') {
    $room=(int)($_POST['room_id']??0);$pdo->prepare('UPDATE hms_rooms SET is_active=1-is_active WHERE id=?')->execute([$room]);audit((int)$admin['id'],null,'room_toggle',(string)$room);flash('Room visibility updated.','success');
 } elseif($action==='activity_prices') {
    $prices=$_POST['prices']??[];
    if (!is_array($prices) || !$prices) throw new DomainException('No activity prices supplied.');
    $pdo->beginTransaction();
    $update=$pdo->prepare("UPDATE hms_services SET price=? WHERE id=? AND price=0 AND LOWER(TRIM(code))<>'parking' AND LOWER(TRIM(name))<>'parking'");
    $count=0;
    foreach ($prices as $serviceId=>$price) {
        if ($price==='') continue;
        if (!is_int($serviceId) || $serviceId<1 || !is_string($price) ||
            !preg_match('/^[0-9]{1,9}(?:\.[0-9]{1,2})?$/D',$price) || (float)$price<=0 || (float)$price>100000000) {
            throw new DomainException('Use positive LKR prices with at most two decimal places.');
        }
        $update->execute([$price,$serviceId]);
        if ($update->rowCount()===1) {
            audit((int)$admin['id'],null,'activity_prices','Service '.$serviceId.' from 0 to '.$price.' LKR');
            $count++;
        }
    }
    $pdo->commit();
    flash($count ? "Saved prices for $count activities." : 'No prices changed.','success');
 } elseif($action==='service_add') {
    $code=strtolower(input('code',40));$name=input('name',100);
    if (!preg_match('/^[a-z][a-z0-9_]{0,39}$/D',$code) || $name==='') throw new DomainException('Enter a valid activity name and unique code.');
    $pdo->prepare("INSERT INTO hms_services(code,name) VALUES(?,?)")->execute([$code,$name]);
    audit((int)$admin['id'],null,'service_add',$code);flash('Activity created. Set a price and enable it below.','success');
 } elseif($action==='service_update') {
    $id=(int)($_POST['service_id']??0);$price=(float)($_POST['price']??-1);$unit=input('billing_unit',20);$enabled=isset($_POST['enabled'])?1:0;
    $find=$pdo->prepare('SELECT code,name FROM hms_services WHERE id=?');$find->execute([$id]);$existingService=$find->fetch();
    if(!$existingService)throw new DomainException('Service unavailable.');
    $freeParking=glIsParking($existingService)||glIsParking(['name'=>input('name',100)]);
    if($freeParking){$price=0;$unit='per_booking';}
    if($id<1||$price<0||$price>100000000||!in_array($unit,['per_booking','per_night'],true)||($enabled && $price<=0&&!$freeParking))throw new DomainException('Set a valid price before enabling a service.');
    $label=input('name',100);
    if ($label==='') throw new DomainException('Enter an activity name.');
    $pdo->prepare('UPDATE hms_services SET name=?,price=?,billing_unit=?,is_active=? WHERE id=?')->execute([$label,number_format($price,2,'.',''),$unit,$enabled,$id]);audit((int)$admin['id'],null,'service_update',(string)$id);flash('Service updated.','success');
 } elseif($action==='rate_update') {
    $channel=input('channel',30);$discount=(float)($_POST['discount']??-1);
    if(!in_array($channel,['website','phone','walkin','third_party'],true)||$discount<0||$discount>100)throw new DomainException('Invalid channel discount.');
    $pdo->prepare('UPDATE hms_channel_rates SET discount_percent=? WHERE channel=?')->execute([number_format($discount,2,'.',''),$channel]);audit((int)$admin['id'],null,'rate_update',$channel);flash('Channel pricing updated.','success');
 } elseif($action==='staff_booking') {
    $email=strtolower(input('guest_email',190));
    // Reception bookings stay unlinked; customers must verify ownership separately.
    $existing=null;
    $source=input('source',30);if($source==='website')throw new DomainException('Use customer website flow for website bookings.');
    $external=input('external_paid_reference',120);
    if ($external!=='' && $source!=='third_party') throw new DomainException('External payment reference allowed for third-party bookings only.');
    $id=createBooking(['user_id'=>$existing? (int)$existing:null,'room_id'=>(int)($_POST['room_id']??0),'guest_name'=>input('guest_name',160),'guest_email'=>$email,'guest_phone'=>customerPhone(input('guest_phone',32))??'','source'=>$source,'external_reference'=>input('external_reference',120),'check_in'=>input('check_in',10),'check_out'=>input('check_out',10),'guests'=>(int)($_POST['guests']??1),'services'=>[]]);
    if ($external!=='') {
       $b=booking($id);
       try {
          $pdo->prepare("INSERT INTO hms_payments(booking_id,phase,method,status,amount,provider_payment_id,paid_at) VALUES(?,'booking','third_party','paid',?,?,UTC_TIMESTAMP())")->execute([$id,$b['total_amount'],$external]);
       } catch (Throwable $paymentError) {
          error_log('Staff booking '.$id.' saved but external receipt could not be recorded: '.$paymentError->getMessage());
          audit((int)$admin['id'],$id,'staff_booking_receipt_failed','Manually reconcile externally received payment');
          flash('Booking created but receipt NOT recorded. Check actual third-party payment in dashboard.','error');
          redirect($operatorHome.'#gl-bookings');
       }
    }
    audit((int)$admin['id'],$id,'staff_booking',$source);$notifyId=$id;$notifyEvent='confirmed';flash('Staff booking confirmed. Confirm any external payment against the provider statement.','success');
 } elseif(in_array($action,['checkin','cancel','add_service','prepare_checkout','cash','complete_checkout'],true)) {
    if($bookingId<1)throw new DomainException('Booking ID required.');
    $pdo->beginTransaction();
    $q=$pdo->prepare('SELECT * FROM hms_bookings WHERE id=? FOR UPDATE');$q->execute([$bookingId]);$b=$q->fetch();if(!$b)throw new DomainException('Booking not found.');
    if($action==='checkin') {
        if($b['status']!=='confirmed')throw new DomainException('Only confirmed bookings can check in.');
        if($b['check_in'] > (new DateTimeImmutable('now',new DateTimeZone('Asia/Colombo')))->format('Y-m-d'))throw new DomainException('Cannot check in before the scheduled arrival date.');
        $pdo->prepare("UPDATE hms_bookings SET status='checked_in',checked_in_at=UTC_TIMESTAMP() WHERE id=?")->execute([$bookingId]);
    } elseif($action==='cancel') {
        if($manager){$q=$pdo->prepare('SELECT COUNT(*) FROM hms_payments WHERE booking_id=?');$q->execute([$bookingId]);if((int)$q->fetchColumn()>0||demoLedger($bookingId)['rows'])throw new DomainException('A payment exists. Only an administrator can cancel or refund this booking.');}
        cancelLockedBooking($b,input('reason',255));
        $notifyId=$bookingId;$notifyEvent='cancelled';
    } elseif($action==='add_service') {
        if(!in_array($b['status'],['checked_in','checkout_pending'],true))throw new DomainException('Extras can only be added during a stay or pending checkout.');
        $serviceId=(int)($_POST['service_id']??0);$qty=(int)($_POST['quantity']??1);
        if($qty<1||$qty>20)throw new DomainException('Quantity must be between 1 and 20.');
        $q=$pdo->prepare('SELECT * FROM hms_services WHERE id=? AND is_active=1');$q->execute([$serviceId]);$s=$q->fetch();if(!$s)throw new DomainException('Service is unavailable.');
        $s=activityRow($s);$ns=nights($b['check_in'],$b['check_out']);$line=round((float)$s['price']*$qty*($s['billing_unit']==='per_night'?$ns:1),2);
        $pdo->prepare("INSERT INTO hms_booking_services(booking_id,service_id,quantity,unit_price,billing_unit,line_total,added_by) VALUES(?,?,?,?,?,?,'admin')")->execute([$bookingId,$serviceId,$qty,$s['price'],$s['billing_unit'],number_format($line,2,'.','')]);
        $pdo->prepare('UPDATE hms_bookings SET final_total=COALESCE(final_total,total_amount)+? WHERE id=?')->execute([number_format($line,2,'.',''),$bookingId]);
    } elseif($action==='prepare_checkout') {
        if($b['status']!=='checked_in')throw new DomainException('Only checked-in guests can begin checkout.');
        $pdo->prepare("UPDATE hms_bookings SET status='checkout_pending',checkout_started_at=UTC_TIMESTAMP(),final_total=COALESCE(final_total,total_amount) WHERE id=?")->execute([$bookingId]);
    } elseif($action==='cash') {
        if (demoLedger($bookingId)['rows']) throw new DomainException('Do not collect real cash for a demo booking.');
        if($b['status']!=='checkout_pending')throw new DomainException('Cash accepted only for a pending checkout.');
        $due=checkoutDue((float)$b['final_total'],netPaidAmount($bookingId));$cashRaw=trim((string)($_POST['amount']??''));
        if (!preg_match('/^(?:[0-9]{1,9})(?:\.[0-9]{1,2})?$/', $cashRaw)) throw new DomainException('Enter a valid amount with up to 2 decimal places.');
        $amount=(float)$cashRaw;
        if($amount<=0||round($amount,2)>$due)throw new DomainException('Cash amount must not exceed outstanding bill.');
        $pdo->prepare("INSERT INTO hms_payments(booking_id,phase,method,status,amount,paid_at) VALUES(?,'checkout','cash','paid',?,UTC_TIMESTAMP())")->execute([$bookingId,number_format($amount,2,'.','')]);
    } else {
        if($b['status']!=='checkout_pending')throw new DomainException('Checkout must first be prepared.');
        $demo=demoLedger($bookingId);
        if ($demo['rows'] && !localDemoEnabled()) throw new DomainException('Demo checkout is local only.');
        if(checkoutDue((float)$b['final_total'],netPaidAmount($bookingId)+$demo['net'])>0.001)throw new DomainException('Collect remaining balance before completing checkout.');
        $pdo->prepare("UPDATE hms_bookings SET status='completed',checked_out_at=UTC_TIMESTAMP() WHERE id=?")->execute([$bookingId]);$notifyId=$bookingId;$notifyEvent='completed';
    }
    $detail=$action==='checkin' ? (($_POST['id_checked']??'')==='1' ? 'ID checked in person' : 'ID check not recorded') : '';
    audit((int)$admin['id'],$bookingId,$action,$detail);$pdo->commit();flash('Booking action saved.','success');
 } elseif(in_array($action,['retry_notice','resend_notice'],true)) {
    $b=booking($bookingId);
    if (!$b || !in_array($b['status'],['confirmed','cancelled','completed'],true)) throw new DomainException('This booking has no current notification to retry.');
    $notifyId=$bookingId;$notifyEvent=$b['status'];$resendNotice=$action==='resend_notice';flash('Retry requested. Check the provider acceptance logs below.','info');
 } elseif($action==='reconcile_refund') {
    $paymentId=(int)($_POST['payment_id']??0);
    $pdo->beginTransaction();$q=$pdo->prepare('SELECT * FROM hms_payments WHERE id=? FOR UPDATE');$q->execute([$paymentId]);$p=$q->fetch();
    if(!$p || $p['status']!=='reconciliation_required')throw new DomainException('No late/ambiguous payment to reconcile.');
    $pdo->prepare("INSERT IGNORE INTO hms_refunds(payment_id,amount,status) VALUES(?,?,'pending')")->execute([$paymentId,$p['amount']]);
    audit((int)$admin['id'],(int)$p['booking_id'],'reconcile_refund',(string)$paymentId);$pdo->commit();flash('Late payment refund requested; process through PayHere.','success');
 } elseif($action==='refund_record') {
    $refundId=(int)($_POST['refund_id']??0);$reference=input('provider_reference',120);if($refundId<1||$reference==='')throw new DomainException('Actual refund reference required.');
    $pdo->beginTransaction();$q=$pdo->prepare('SELECT r.*,p.booking_id,p.status AS payment_status FROM hms_refunds r JOIN hms_payments p ON p.id=r.payment_id WHERE r.id=? FOR UPDATE');$q->execute([$refundId]);$r=$q->fetch();
    if(!$r||$r['payment_status']==='chargeback_review'||!in_array($r['status'],['pending','processing'],true))throw new DomainException('Refund request not pending or already processed.');
    $pdo->prepare("UPDATE hms_refunds SET status='refunded',provider_reference=?,completed_at=UTC_TIMESTAMP() WHERE id=?")->execute([$reference,$refundId]);audit((int)$admin['id'],(int)$r['booking_id'],'refund_record',$reference);$pdo->commit();flash('Refund marked complete based on reference supplied by staff.','success');
 } else throw new DomainException('Unknown admin action.');
} catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();if($e instanceof DomainException)flash($e->getMessage(),'error');else {error_log('Admin action failed: '.$e->getMessage());flash('Action failed; inspect server logs.','error');}}
if($notifyId!==null){try{bookingNotice($notifyId,$notifyEvent,$resendNotice);}catch(Throwable $e){error_log('Notification error: '.$e->getMessage());}}
// Return to the screen that owns the submitted action, including validation failures.
$screen=match($action){
    'room_add','room_toggle'=>'gl-rooms',
    'activity_prices','service_add','service_update'=>'gl-activities',
    'rate_update'=>'gl-rates',
    'staff_booking'=>'gl-reception',
    'checkin','cancel','add_service','prepare_checkout','cash','complete_checkout','retry_notice','resend_notice'=>'gl-bookings',
    'reconcile_refund'=>'gl-reconciliation',
    'refund_record'=>'gl-refunds',
    default=>'gl-dashboard',
};
redirect($operatorHome.'#'.$screen);
