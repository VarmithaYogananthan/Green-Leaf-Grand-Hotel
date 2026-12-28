<?php
declare(strict_types=1);
// Keep redirects usable even if a local configuration file contains a UTF-8 BOM.
ob_start();
require __DIR__.'/config.php';
require_once __DIR__.'/stay-guide.php';
require_once __DIR__.'/parking-bays.php';
ob_end_clean();
header('Cache-Control: no-store');
$user=requireCustomer();
$flow=$_SESSION['booking_flow']??null;
if (!$flow && isset($_SESSION['payment_resume'])) {
    $last=booking((int)$_SESSION['payment_resume']);
    if ($last && (int)$last['user_id']===(int)$user['id'] && canConfirmAtReception($last,time())) redirect('payment.php?id='.(int)$last['id']);
}
if (!$flow || (int)($flow['user_id']??0)!==(int)$user['id'] || !($room=activeRoom((int)$flow['room_id']))) redirect('rooms.php');
try {
    $nights=validateDates($flow['check_in'],$flow['check_out']);
    if ((int)$flow['guests']<1 || (int)$flow['guests']>(int)$room['max_guests']) {
        throw new DomainException('Room capacity has changed. Please choose your dates again.');
    }
} catch (DomainException $e) {
    flash($e->getMessage(),'error'); redirect('booking.php?room_id='.(int)$room['id']);
}
try {
    $services=servicesForIds((array)($flow['services']??[]));
} catch (DomainException $e) {
    flash($e->getMessage(),'error'); redirect('booking_activities.php');
}
$discount=(float)($pdo->query("SELECT discount_percent FROM hms_channel_rates WHERE channel='website'")->fetchColumn()?:0);
$roomTotal=channelPrice((float)$room['price_per_night'],$nights,$discount);
$extrasTotal=0.0;
foreach ($services as $service) $extrasTotal+=round((float)$service['price']*($service['billing_unit']==='per_night'?$nights:1),2);
$total=round($roomTotal+$extrasTotal,2);
$error='';
$parking=includesParking($services);
$vehicle=is_string($_POST['vehicle']??null)?$_POST['vehicle']:'car';
$bay=is_string($_POST['bay']??null)?substr($_POST['bay'],0,3):'';
$nameInput=trim((string)(is_string($_POST['contact_name']??null)?$_POST['contact_name']:$user['name']));
$accountEmail=trim((string)$user['email']);
$validAccountEmail=filter_var($accountEmail,FILTER_VALIDATE_EMAIL)!==false;
$emailInput=$validAccountEmail?$accountEmail:trim(is_string($_POST['contact_email']??null)?$_POST['contact_email']:'');
$phoneInput=is_string($_POST['contact_phone']??null)?trim($_POST['contact_phone']):trim((string)($user['phone']??''));
$resume=$pdo->prepare("SELECT id,total_amount FROM hms_bookings WHERE user_id=? AND room_id=? AND check_in=? AND check_out=? AND status='held' AND hold_expires_at>UTC_TIMESTAMP() ORDER BY id DESC LIMIT 1");
$resume->execute([$user['id'],$room['id'],$flow['check_in'],$flow['check_out']]);
$prior=$resume->fetch();
if ($parking) {
    try { $taken=parkingTaken($flow['check_in'],$flow['check_out']); }
    catch (Throwable $e) { error_log($e->getMessage()); $error='Parking storage unavailable. Retry or remove parking under Edit activities.'; }
}
if ($_SERVER['REQUEST_METHOD']==='POST') {
    if (!is_string($_POST['csrf']??null) || !hash_equals(csrf(),$_POST['csrf'])) {
        flash('Session refreshed. Review your total and try again.','error');
        redirect('booking_payment.php');
    }
    verifyCsrf();
    try {
        if ($error!=='') throw new DomainException($error);
        if (strlen($nameInput)<2 || strlen($nameInput)>160 || preg_match('/[[:cntrl:]]/',$nameInput)) throw new DomainException('Enter your full name for this booking.');
        if (!filter_var($emailInput,FILTER_VALIDATE_EMAIL)) throw new DomainException('Enter a valid email to receive the reservation.');
        $normalized=preg_replace('/[\s().-]+/','',$phoneInput);
        if (preg_match('/^7[0-9]{8}$/D',$normalized)) $normalized='0'.$normalized;
        if (str_starts_with($normalized,'00')) $normalized='+'.substr($normalized,2);
        $contact=customerPhone($normalized);
        if (!$contact) throw new DomainException('Enter a valid mobile number, for example 0771234567.');
        $bookingId=createWebsiteHold([
            'vehicle'=>$vehicle,'bay'=>$bay,
            'user_id'=>(int)$user['id'],'room_id'=>(int)$room['id'],
            'guest_name'=>$nameInput,'guest_email'=>$emailInput,'guest_phone'=>$contact,
            'check_in'=>$flow['check_in'],'check_out'=>$flow['check_out'],'guests'=>(int)$flow['guests'],
            'source'=>'website','services'=>array_column($services,'id'),
            'expected_total'=>isset($_POST['quoted_total']) && is_numeric($_POST['quoted_total']) ? (float)$_POST['quoted_total'] : -1
        ],$parking);
        $_SESSION['payment_resume']=$bookingId;
        unset($_SESSION['booking_flow']);
        flash('Room held for 30 minutes. Pay to confirm your booking.','success');
        redirect('payment.php?id='.$bookingId);
    } catch (Throwable $e) {
        if ($parking && isset($taken)) $taken=parkingTaken($flow['check_in'],$flow['check_out']);
        error_log('Booking checkout: '.$e->getMessage());
        $error=$e instanceof DomainException?$e->getMessage():'Unable to reserve the room. Please try again.';
    }
}
uiHeader('Booking Summary');
?>

<link rel="stylesheet" href="booking-flow.css?v=3">

<div class="flow-container">

    <div class="flow-progress">
        <span>1 Room ✓</span>
        <span>2 Activities ✓</span>
        <span class="active">3 Review &amp; payment</span>
    </div>

    <div class="summary-card">
        <p><a href="booking_activities.php">← Edit activities</a></p>

        <span class="step-label">
            FINAL STEP
        </span>

        <h1>Review Your Booking</h1>

        <div class="summary-section">

            <h3>🏨 Room</h3>

            <div class="summary-row">
                <span><img width="98" height="72" style="object-fit:cover;border-radius:10px;vertical-align:middle" src="<?=h(glRoomPhoto($room))?>" alt=""> <?=h($room['room_name'])?><br><small><?=h(GL_LEVELS[glLevel($room)])?></small></span>

                <strong>
                    LKR <?= number_format($roomTotal, 2) ?>
                </strong>
            </div>

            <div class="summary-row small-row">
                <span>
                    <?= h($flow['check_in']) ?>
                    →
                    <?= h($flow['check_out']) ?>
                </span>

                <span>
                    <?= $nights ?> night<?= $nights > 1 ? 's' : '' ?>
                </span>
            </div>

        </div>

        <div class="summary-section">

            <h3>✨ Extra Services</h3>

            <?php if (!$services): ?>

                <div class="summary-empty">
                    No extra services selected.
                </div>

            <?php else: ?>

                <?php foreach ($services as $service): ?>

                    <?php
                    $line =
                        (float)$service['price'];

                    if ($service['billing_unit'] === 'per_night') {
                        $line *= $nights;
                    }
                    ?>

                    <div class="summary-row">

                        <span>
                            <img width="82" height="56" style="object-fit:cover;border-radius:8px;vertical-align:middle" src="<?=h(glExtra($service)['photo'])?>" alt=""> <?=h($service['name'])?><br><small><?=h(glExtra($service)['location'])?></small>
                        </span>

                        <strong>
                            <?=glIsParking($service)?'Free · LKR 0.00':'LKR '.number_format($line,2)?>
                        </strong>

                    </div>

                <?php endforeach; ?>

            <?php endif; ?>

        </div>

        <div class="total-box">

            <span>Total Amount</span>

            <strong>
                LKR <?= number_format($total, 2) ?>
            </strong>

        </div>

        <?php if ($prior): ?>
        <p>You already have a hold for these dates. Its original extras and total still apply.</p>
        <a class="next-button" style="display:block;background:#450505;color:white;padding:14px;text-align:center;border-radius:10px;box-sizing:border-box" href="payment.php?id=<?=(int)$prior['id']?>">Resume payment · <?=money($prior['total_amount'])?> →</a>
        <p><a href="booking_details.php?id=<?=(int)$prior['id']?>">Review the held booking</a></p>
        <?php else: ?>
        <form method="post" id="reserveRoom" action="booking_payment.php#continue">
            <?php if ($parking && isset($taken)) require __DIR__.'/parking-map.php'; ?>
            <div id="continue" style="scroll-margin-top:100px">
            <fieldset style="padding:16px;border:1px solid #ded6cb;border-radius:12px;display:grid;gap:10px">
            <legend>Booking contact</legend>
            <label>Full name<input name="contact_name" required maxlength="160" autocomplete="name" value="<?=h($nameInput)?>"></label>
            <label>Receipt email<input type="email" name="contact_email" required autocomplete="email" <?=$validAccountEmail?'readonly':''?> value="<?=h($emailInput)?>"></label>
            <label>Phone with country code or Sri Lankan mobile<input type="tel" required name="contact_phone" autocomplete="tel" placeholder="0771234567" maxlength="40" value="<?=h($phoneInput)?>"></label>
            <small>Changes apply to this reservation only. Use 0771234567 or +94771234567.</small>
            </fieldset>
            <?php if ($error): ?><p role="alert" class="flow-error" style="padding:12px;color:#8d2323;background:#fff2ed"><?=h($error)?> <a href="booking_activities.php">Edit activities</a></p><?php endif; ?>

            <?= csrfInput() ?>
            <input type="hidden" name="quoted_total" value="<?= h(number_format($total,2,'.','')) ?>">

            <button class="next-button" type="submit" form="reserveRoom">
                Continue to payment options →
            </button>

            </div>
        </form>
        <?php endif; ?>

    </div>

</div>

<?php uiFooter(); ?>
