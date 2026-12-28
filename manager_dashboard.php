<?php
declare(strict_types=1);
require __DIR__.'/config.php';
require_once __DIR__.'/greenleaf_manager.php';
require_once __DIR__.'/greenleaf_operations.php';
require_once __DIR__.'/greenleaf_availability.php';
$admin=requireHotelOperator();
if($admin['role']==='admin')redirect('admin_dashboard.php');
header('Cache-Control: no-store, private');
$rooms=$pdo->query('SELECT * FROM hms_rooms ORDER BY room_number')->fetchAll();
[$start,$end]=glStayDates([]);$busy=glBookedRooms($pdo,$start,$end);
$focus=max(0,(int)($_GET['booking']??0));
$query='SELECT b.id,b.reference,b.guest_name,b.check_in,b.check_out,b.guests,b.status,b.source,r.room_number FROM hms_bookings b JOIN hms_rooms r ON r.id=b.room_id';
if($focus){$q=$pdo->prepare($query.' WHERE b.id=?');$q->execute([$focus]);$bookings=$q->fetchAll();}
else $bookings=$pdo->query($query.' ORDER BY b.id DESC LIMIT 200')->fetchAll();
try{$metrics=glOpMetrics($pdo);}catch(Throwable $e){$metrics=[];}
glOperatorHeader('Manager dashboard',$admin);
require __DIR__.'/greenleaf_admin_shell.php';
?>
<section id="gl-dashboard" class="gl-screen">
<h1>Hotel management</h1><p>Welcome, <?=h($admin['name'])?>. Manage daily hotel operations.</p>
<div class="gl-metrics gl-overview-cards">
<a class="gl-metric" href="#gl-rooms"><small>Rooms available today</small><strong><?=count(array_filter($rooms,fn($r)=>$r['is_active']&&!isset($busy[(int)$r['id']])))?></strong></a>
<a class="gl-metric" href="#gl-bookings"><small>Recent bookings</small><strong><?=count($bookings)?></strong></a>
<a class="gl-metric" href="admin_operations.php?view=leave"><small>Pending leave</small><strong><?=h((string)($metrics['leave']??'—'))?></strong></a>
<a class="gl-metric" href="admin_operations.php?view=requests&amp;type=complaint"><small>Open complaints</small><strong><?=h((string)($metrics['complaints']??'—'))?></strong></a>
<a class="gl-metric" href="admin_operations.php?view=requests&amp;type=room_cleaning"><small>Open cleaning jobs</small><strong><?=h((string)($metrics['housekeeping']??'—'))?></strong></a>
<a class="gl-metric" href="staff_management.php"><small>Staff shift roster</small><strong>View</strong></a>
</div>
<p>Financial transactions and staff account changes are handled by administrators.</p>
</section>
<div id="gl-rooms" class="gl-screen">
<section class="panel"><h2>Add room</h2><form method="post" action="admin_action.php" enctype="multipart/form-data"><?=csrfInput()?><input type="hidden" name="action" value="room_add">
<div class="fields"><label>Room number<input name="room_number" required maxlength="40"></label><label>Room name<input name="room_name" required maxlength="160"></label><label>Type<input name="room_type" required value="Standard"></label><label>Nightly LKR<input type="number" name="price" min="1" step=".01" required></label><label>Max guests<input type="number" name="capacity" min="1" max="30" value="2" required></label></div>
<label>Description<textarea name="description" maxlength="2000"></textarea></label><label>Photo (optional)<input type="file" name="photo" accept="image/jpeg,image/png,image/webp"></label><button>Add room</button></form></section>
<section class="panel gl-searchable"><h2>Rooms — today</h2><p>Availability for <?=h($start.' to '.$end)?>. <a href="rooms.php">Check other dates</a>.</p><div class="table-scroll"><table><tr><th>Room</th><th>Name</th><th>Type</th><th>Guests</th><th>Availability</th><th>Action</th></tr>
<?php foreach($rooms as $r):?><tr><td><?=h($r['room_number'])?></td><td><?=h($r['room_name'])?></td><td><?=h($r['room_type'])?></td><td><?=(int)$r['max_guests']?></td><td><?=!$r['is_active']?'Inactive':(isset($busy[(int)$r['id']])?'Not available':'Available')?></td><td><form method="post" action="admin_action.php"><?=csrfInput()?><input type="hidden" name="action" value="room_toggle"><input type="hidden" name="room_id" value="<?=(int)$r['id']?>"><button><?=$r['is_active']?'Deactivate':'Activate'?></button></form></td></tr><?php endforeach;?></table></div></section>
</div>
<section id="gl-bookings" class="panel gl-screen gl-searchable">
<h2>Room bookings</h2><?php if($focus):?><p><a href="manager_dashboard.php#gl-bookings">Show recent bookings</a></p><?php endif;?>
<p>Latest 200 reservations. Only administrators may cancel a reservation with a recorded payment.</p>
<div class="table-scroll"><table><tr><th>Booking</th><th>Guest</th><th>Room</th><th>Stay dates</th><th>Guests</th><th>Source</th><th>Status</th><th>Manage</th></tr>
<?php foreach($bookings as $b):?><tr><td>#<?=(int)$b['id']?> · <?=h($b['reference'])?></td><td><?=h($b['guest_name'])?></td><td><?=h($b['room_number'])?></td><td><?=h($b['check_in'].' – '.$b['check_out'])?></td><td><?=(int)$b['guests']?></td><td><?=h($b['source'])?></td><td><?=h(glOpLabel($b['status']))?></td><td>
<?php $actions=match($b['status']){'confirmed'=>['checkin'=>'Check in','cancel'=>'Cancel unpaid'],'held'=>['cancel'=>'Cancel unpaid'],'checked_in'=>['prepare_checkout'=>'Prepare checkout'],'checkout_pending'=>['complete_checkout'=>'Complete checkout'],default=>[]};foreach($actions as $a=>$label):?>
<form method="post" action="admin_action.php"><?=csrfInput()?><input type="hidden" name="booking_id" value="<?=(int)$b['id']?>"><input type="hidden" name="action" value="<?=h($a)?>"><?php if($a==='checkin'):?><label><input type="checkbox" name="id_checked" value="1"> ID checked</label><?php elseif($a==='cancel'):?><input name="reason" maxlength="255" placeholder="Cancellation reason" required><?php endif;?><button><?=h($label)?></button></form>
<?php endforeach;?></td></tr><?php endforeach;?></table></div>
</section>
<section id="gl-reception" class="panel gl-screen">
<h2>Reception booking</h2><p>Confirm phone, walk-in or third-party bookings. Availability is verified again when saving.</p><form method="post" action="admin_action.php"><?=csrfInput()?><input type="hidden" name="action" value="staff_booking">
<div class="fields"><label>Room<select name="room_id" required><?php foreach($rooms as $r):if(!$r['is_active'])continue;?><option value="<?=(int)$r['id']?>"><?=h($r['room_number'].' · '.$r['room_name'])?></option><?php endforeach;?></select></label>
<label>Full name<input name="guest_name" required maxlength="160"></label><label>Email<input type="email" name="guest_email" required></label><label>Phone<input name="guest_phone" required maxlength="32" placeholder="0771234567"></label>
<label>Check-in<input type="date" name="check_in" required value="<?=h($start)?>" min="<?=h($start)?>"></label><label>Check-out<input type="date" name="check_out" required value="<?=h($end)?>"></label><label>Guests<input type="number" name="guests" min="1" value="1" required></label>
<label>Source<select name="source"><option value="phone">Phone</option><option value="walkin">Walk-in</option><option value="third_party">Third party</option></select></label><label>Third-party booking reference<input name="external_reference" maxlength="120"></label></div><button>Confirm reservation</button></form>
</section></div></div><script src="greenleaf_admin_tools.js?v=2" defer></script><?php uiFooter();?>
