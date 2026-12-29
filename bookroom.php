<?php
declare(strict_types=1);
require __DIR__.'/config.php';
require_once __DIR__.'/stay-guide.php';
require_once __DIR__.'/greenleaf_availability.php';
header('Cache-Control: no-store');
$id=filter_var($_GET['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:0;
if(!($room=activeRoom($id)))errorPage('Room not found','Please choose another room.',404);
$user=guest();$canBook=($user['role']??'')==='customer';
$error='';$checked=false;$available=false;$own=0;$start='';$end='';
[$today,$tomorrow]=glStayDates([]); // Minimum selectable dates, not selected dates.
if($canBook && (isset($_GET['check_in']) || isset($_GET['check_out']))){
    $start=is_string($_GET['check_in']??null)?$_GET['check_in']:'';
    $end=is_string($_GET['check_out']??null)?$_GET['check_out']:'';
    try{
        [$start,$end]=glStayDates($_GET,false);
        $available=!isset(glBookedRooms($pdo,$start,$end)[$id]);$checked=true;
        if(!$available)$own=glOwnHold($pdo,(int)$user['id'],$id,$start,$end);
    }catch(DomainException $e){$error=$e->getMessage();}
}
$suffix=$checked?glStayQuery($start,$end):'';
uiHeader('Book room');
?>
<section class="panel"><div class="grid"><img src="<?=h(glRoomPhoto($room))?>" alt="<?=h($room['room_type'])?>" style="width:100%;border-radius:12px"><div>
<h1><?=h($room['room_type'].' · '.$room['room_number'])?></h1><p><?=h(glDescription($room))?></p><p><?=h(GL_LEVELS[glLevel($room)])?> · Sleeps <?=(int)$room['max_guests']?></p><h2><?=money($room['price_per_night'])?> / night</h2></div></div></section>
<section class="panel"><h2>Reserve this room</h2>
<?php if(!$canBook):?>
<p>Sign in with your customer account to choose your stay dates and check this room's availability.</p>
<a class="btn" href="login.php?room_id=<?=$id?>">Sign in to book</a>
<?php else:?>
<form method="get" action="bookroom.php"><input type="hidden" name="id" value="<?=$id?>"><div class="fields"><label>Check-in<input type="date" name="check_in" min="<?=h($today)?>" value="<?=h($start)?>" required></label><label>Check-out<input type="date" name="check_out" min="<?=h($tomorrow)?>" value="<?=h($end)?>" required></label></div><button>Check availability</button></form>
<?php if($error):?><p class="alert error" role="alert"><?=h($error)?></p><?php elseif(!$checked):?><p class="small">Select your check-in and check-out dates to see availability.</p><?php elseif($own):?><p class="alert">You already have a hold for these dates.</p><a class="btn" href="payment.php?id=<?=$own?>">Resume your booking</a><?php elseif(!$available):?><p class="alert error">Not available for these dates. Choose other dates or a different room.</p><?php else:?>
<p class="alert success"><strong>Available</strong> · <?=h($start.' to '.$end)?></p>
<a class="btn" href="booking.php?room_id=<?=$id?><?=h($suffix)?>">Continue to booking</a>
<?php endif;endif;?><p><a href="<?=h('rooms.php'.($checked?'?'.substr($suffix,1):''))?>">Back to rooms</a></p></section>
<?php uiFooter();?>
