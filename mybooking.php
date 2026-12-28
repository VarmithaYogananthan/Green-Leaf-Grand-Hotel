<?php
require __DIR__.'/config.php';
$u=requireCustomer();
expireDueHolds(100);
$q=$pdo->prepare('SELECT b.*,r.room_name,r.room_number FROM hms_bookings b JOIN hms_rooms r ON r.id=b.room_id WHERE b.user_id=? ORDER BY b.id DESC');
$q->execute([$u['id']]);$bookings=$q->fetchAll();
$live=['held','confirmed','checked_in','checkout_pending'];
$filters=['all'=>'All bookings','current'=>'Active & upcoming','past'=>'Past & closed'];
$view=is_string($_GET['view']??null)&&isset($filters[$_GET['view']])?$_GET['view']:'all';
$counts=['all'=>count($bookings),'current'=>count(array_filter($bookings,fn($b)=>in_array($b['status'],$live,true)))];$counts['past']=$counts['all']-$counts['current'];
$visible=array_filter($bookings,fn($b)=>$view==='all'||($view==='current')===in_array($b['status'],$live,true));
$labels=['held'=>'Room on hold','confirmed'=>'Confirmed','checked_in'=>'Checked in','checkout_pending'=>'Checkout pending','completed'=>'Completed','cancelled'=>'Cancelled','expired'=>'Expired'];
uiHeader('My bookings');
?>
<div class="gl-guest-heading"><div><p class="gl-eyebrow">Guest account</p><h1>My bookings</h1><p>Welcome, <?=h($u['name'])?>. See reservations and manage your current stay.</p></div><div class="actions"><a class="btn muted" href="guest_requests.php">Guest services &amp; complaints</a><a class="btn" href="rooms.php">Book another room</a></div></div>
<nav class="gl-booking-tabs" aria-label="Filter reservations">
<?php foreach($filters as $key=>$label):?><a href="mybooking.php?view=<?=h($key)?>"<?=$view===$key?' aria-current="page"':''?>><?=h($label)?> <span><?=$counts[$key]?></span></a><?php endforeach;?>
</nav>
<?php if(!$visible):?><div class="panel gl-booking-empty"><h2><?= $counts['all']?'No reservations in this category':'Your next stay starts here' ?></h2><p><?= $counts['all']?'Choose another filter to view reservations.':'You have not booked a room yet. Explore our rooms to plan your stay.' ?></p><a class="btn" href="<?=$counts['all']?'mybooking.php':'rooms.php'?>"><?=$counts['all']?'View all bookings':'Explore rooms'?></a></div><?php endif;?>
<div class="gl-reservation-list">
<?php foreach($visible as $b):$status=(string)$b['status'];?>
<article class="gl-reservation-card">
    <div class="gl-reservation-main"><p class="gl-eyebrow">Reference <?=h($b['reference'])?></p><h2><?=h($b['room_name'])?> <span>Room <?=h((string)$b['room_number'])?></span></h2><span class="gl-booking-status gl-status-<?=h($status)?>"><?=h($labels[$status]??$status)?></span></div>
    <dl><div><dt>Arrival</dt><dd><?=h($b['check_in'])?></dd></div><div><dt>Departure</dt><dd><?=h($b['check_out'])?></dd></div><div><dt>Booking total</dt><dd><?=money(in_array($status,['cancelled','expired'],true)?0:($b['final_total']??$b['total_amount']))?></dd></div></dl>
    <div class="gl-reservation-action"><a class="btn" href="booking_details.php?id=<?=(int)$b['id']?>">View details →</a></div>
</article>
<?php endforeach;?>
</div>
<?php uiFooter(); ?>
