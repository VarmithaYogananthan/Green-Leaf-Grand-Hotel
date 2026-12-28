<?php
declare(strict_types=1);
require __DIR__.'/config.php';
require_once __DIR__.'/stay-guide.php';
require_once __DIR__.'/greenleaf_availability.php';
header('Cache-Control: no-store');
$id=filter_var($_GET['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:0;
if(!($room=activeRoom($id)))errorPage('Room not found','Please choose another room.',404);
$user=guest();$error='';$available=false;$own=0;
try{[$start,$end]=glStayDates($_GET);$available=!isset(glBookedRooms($pdo,$start,$end)[$id]);
if(!$available&&($user['role']??'')==='customer')$own=glOwnHold($pdo,(int)$user['id'],$id,$start,$end);}
catch(DomainException $e){$error=$e->getMessage();[$start,$end]=glStayDates([]);}
$suffix=glStayQuery($start,$end);
uiHeader('Book room');
?>
<section class="panel"><div class="grid"><img src="<?=h(glRoomPhoto($room))?>" alt="<?=h($room['room_type'])?>" style="width:100%;border-radius:12px"><div>
<h1><?=h($room['room_type'].' · '.$room['room_number'])?></h1><p><?=h(glDescription($room))?></p><p><?=h(GL_LEVELS[glLevel($room)])?> · Sleeps <?=(int)$room['max_guests']?></p><h2><?=money($room['price_per_night'])?> / night</h2></div></div></section>
<section class="panel"><h2>Reserve this room</h2>
<form method="get"><input type="hidden" name="id" value="<?=$id?>"><div class="fields"><label>Check-in<input type="date" name="check_in" value="<?=h($start)?>" required></label><label>Check-out<input type="date" name="check_out" value="<?=h($end)?>" required></label></div><button>Check availability</button></form>
<?php if($error):?><p class="alert error"><?=h($error)?></p><?php elseif($own):?><p class="alert">You already have a hold for these dates.</p><a class="btn" href="payment.php?id=<?=$own?>">Resume your booking</a><?php elseif(!$available):?><p class="alert error">Not available for these dates. Choose other dates or a different room.</p><?php else:?>
<p class="alert success"><strong>Available</strong> · <?=h($start.' to '.$end)?></p>
<?php if(($user['role']??'')==='admin'):?>
<p>You are signed in as an administrator. Guest reservations require a customer account. You can book at reception as admin, or switch to a customer account. Use a private browser window to keep both sessions open.</p>
<div class="actions"><a class="btn" href="admin_dashboard.php#gl-reception">Make reception booking</a>
<form method="post" action="logout.php"><?=csrfInput()?><input type="hidden" name="switch_room_id" value="<?=$id?>"><input type="hidden" name="check_in" value="<?=h($start)?>"><input type="hidden" name="check_out" value="<?=h($end)?>"><button>Switch to customer login</button></form></div>
<?php elseif($user):?><a class="btn" href="booking.php?room_id=<?=$id?><?=h($suffix)?>">Continue to booking</a>
<?php else:?><a class="btn" href="login.php?room_id=<?=$id?><?=h($suffix)?>">Sign in to book</a><?php endif;?>
<?php endif;?><p><a href="rooms.php?<?=h(http_build_query(['check_in'=>$start,'check_out'=>$end]))?>">Back to rooms</a></p></section>
<?php uiFooter();?>
