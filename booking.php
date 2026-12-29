<?php
declare(strict_types=1);
require_once __DIR__.'/config.php';
require_once __DIR__.'/stay-guide.php';
require_once __DIR__.'/greenleaf_availability.php';
require_once __DIR__.'/greenleaf_booking_contact.php';
header('Cache-Control: no-store, private');
$roomId=filter_var($_GET['room_id']??$_POST['room_id']??$_GET['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:0;
if(!$roomId)redirect('rooms.php');
$user=guest();
if(($user['role']??'')!=='customer'){
    if($_SERVER['REQUEST_METHOD']==='POST')requireCustomer();
    redirect('login.php?room_id='.$roomId);
}
if(!($room=activeRoom($roomId)))errorPage('Room unavailable','Please choose another room.',404);
$error='';$dateError='';$checked=false;$available=false;$own=0;$next='';
$previous=$_SESSION['booking_flow']??[];
if((int)($previous['room_id']??0)!==$roomId||(int)($previous['user_id']??0)!==(int)$user['id'])$previous=[];
[$today,$tomorrow]=glStayDates([]);
$input=$_SERVER['REQUEST_METHOD']==='POST'?$_POST:$_GET;
$start=is_string($input['check_in']??null)?$input['check_in']:(string)($previous['check_in']??'');
$end=is_string($input['check_out']??null)?$input['check_out']:(string)($previous['check_out']??'');
$guests=filter_var($input['guests']??$previous['guests']??1,FILTER_VALIDATE_INT)?:0;
$contact=glContactInputs($_SERVER['REQUEST_METHOD']==='POST'?$_POST:[],$user,(array)($previous['contact']??[]));
if($_SERVER['REQUEST_METHOD']==='POST')verifyCsrf();
if($start!==''||$end!==''||$_SERVER['REQUEST_METHOD']==='POST'){
    try{
        validateDates($start,$end);
        $next=glNextRoomStay($pdo,$roomId,$start,$end);$available=$next===$start;$checked=true;
        if(!$available)$own=glOwnHold($pdo,(int)$user['id'],$roomId,$start,$end);
    }catch(DomainException $e){$dateError=$e->getMessage();}
}
if($_SERVER['REQUEST_METHOD']==='POST'&&($_POST['action']??'continue')!=='check_dates'){
    try{
        if($dateError!=='')throw new DomainException($dateError);
        if(!$checked)throw new DomainException('Select your stay dates.');
        if($own)redirect('payment.php?id='.$own);
        if(!$available)throw new DomainException('Room not available for these dates. Next available: '.$next.' (subject to change).');
        if($guests<1||$guests>(int)$room['max_guests'])throw new DomainException('Invalid number of guests for this room.');
        $contact=glValidateContact($contact);
        $_SESSION['booking_flow']=['room_id'=>$roomId,'check_in'=>$start,'check_out'=>$end,'guests'=>$guests,
          'contact'=>$contact,'services'=>$previous['services']??[],'user_id'=>(int)$user['id']];
        redirect('booking_activities.php');
    }catch(DomainException $e){$error=$e->getMessage();}
}
uiHeader('Book room');
?>
<link rel="stylesheet" href="booking-flow.css?v=3">
<div class="flow-container">
<div class="flow-progress"><span class="active">1 Booking details</span><span>2 Activities</span><span>3 Review &amp; payment</span></div>
<div class="flow-card">
    <a href="rooms.php">← Back to rooms</a>
    <h1>Reserve your room</h1>
    <img src="<?=h(glRoomPhoto($room))?>" alt="<?=h($room['room_type'])?>" style="width:100%;max-height:225px;object-fit:cover;border-radius:12px">
    <h2><?=h($room['room_name'].' · Room '.$room['room_number'])?></h2>
    <p><?=h(GL_LEVELS[glLevel($room)])?> · Sleeps <?=(int)$room['max_guests']?> · <?=money($room['price_per_night'])?> / night</p>
    <?php if($error):?><p role="alert" class="flow-error"><?=h($error)?></p><?php endif;?>
    <form method="post" action="booking.php?room_id=<?=$roomId?>">
    <?=csrfInput()?><input type="hidden" name="room_id" value="<?=$roomId?>">
    <fieldset style="border:1px solid #e5dacf;border-radius:12px;padding:16px;margin:16px 0">
    <legend>Stay details</legend>
    <div class="fields">
        <label>Check-in<input type="date" name="check_in" min="<?=h($today)?>" value="<?=h($start)?>" required></label>
        <label>Check-out<input type="date" name="check_out" min="<?=h($tomorrow)?>" value="<?=h($end)?>" required></label>
        <label>Number of guests<input type="number" name="guests" min="1" max="<?=(int)$room['max_guests']?>" value="<?=$guests?>" required></label>
    </div>
    <button type="submit" class="muted" name="action" value="check_dates" formnovalidate>Check availability</button>
    <?php if($dateError):?><p class="alert error" role="alert"><?=h($dateError)?></p>
    <?php elseif($checked&&$own):?><p class="alert">You already have a hold for these dates.</p><a class="btn" href="payment.php?id=<?=$own?>">Resume your booking</a>
    <?php elseif($checked&&!$available):?><p class="alert error"><strong>Not available for these dates.</strong><br>Next available for this stay: <?=h($next)?> · subject to change.</p>
    <?php elseif($checked):?><p class="alert success"><strong>Available</strong> · <?=h($start.' to '.$end)?></p>
    <?php else:?><p class="small">Choose your dates to check room availability.</p><?php endif;?>
    </fieldset>
    <fieldset style="border:1px solid #e5dacf;border-radius:12px;padding:16px;margin:16px 0">
    <legend>Guest details</legend>
    <label>Full name<input name="contact_name" required maxlength="160" autocomplete="name" value="<?=h($contact['name'])?>"></label>
    <label>Receipt email<input type="email" name="contact_email" required autocomplete="email" maxlength="190" <?=filter_var($user['email'],FILTER_VALIDATE_EMAIL)?'readonly':''?> value="<?=h($contact['email'])?>"></label>
    <label>Mobile number<input type="tel" name="contact_phone" required maxlength="40" autocomplete="tel" placeholder="0771234567" value="<?=h($contact['phone'])?>"></label>
    <p class="small">Your confirmation is sent to this email and mobile number. Bring your NIC or passport to check-in.</p>
    </fieldset>
    <?php if(!$checked||$available):?><button class="next-button" type="submit" name="action" value="continue"><?=$checked?'Continue to booking · Choose activities':'Choose activities'?> →</button><?php else:?><p class="small">Change the dates and check availability again before proceeding.</p><?php endif;?>
    </form>
</div></div>
<?php uiFooter(); ?>
