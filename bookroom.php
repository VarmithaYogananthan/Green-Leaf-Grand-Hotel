<?php
declare(strict_types=1);
require __DIR__.'/config.php';
require_once __DIR__.'/stay-guide.php';
require_once __DIR__.'/greenleaf_availability.php';
header('Cache-Control: no-store');
$id=filter_var($_GET['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:0;
if(!($room=activeRoom($id)))errorPage('Room not found','Please choose another room.',404);
$user=guest();$canBook=($user['role']??'')==='customer';
if($canBook){require __DIR__.'/booking.php';return;}
uiHeader('Book room');
?>
<section class="panel"><div class="grid"><img src="<?=h(glRoomPhoto($room))?>" alt="<?=h($room['room_type'])?>" style="width:100%;border-radius:12px"><div>
<h1><?=h($room['room_type'].' · '.$room['room_number'])?></h1><p><?=h(glDescription($room))?></p><p><?=h(GL_LEVELS[glLevel($room)])?> · Sleeps <?=(int)$room['max_guests']?></p><h2><?=money($room['price_per_night'])?> / night</h2></div></div></section>
<section class="panel"><h2>Reserve this room</h2><p>Sign in with your customer account to choose your stay dates and check availability.</p>
<a class="btn" href="login.php?room_id=<?=$id?>">Sign in to book</a><p><a href="rooms.php">Back to rooms</a></p></section>
<?php uiFooter();?>
