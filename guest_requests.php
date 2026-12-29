<?php
declare(strict_types=1);
require __DIR__.'/config.php';
require_once __DIR__.'/greenleaf_operations.php';
$customer=requireCustomer();$uid=(int)$customer['id'];
header('Cache-Control: no-store, private');
$bookingId=max(0,(int)($_GET['booking_id']??0));$selectedType=is_string($_GET['type']??null)&&isset(glOpTypes()[$_GET['type']])?$_GET['type']:'';$description='';$error='';$bookings=[];$requests=[];$events=[];$ready=true;

if($_SERVER['REQUEST_METHOD']==='POST'){
    verifyCsrf();
    try{
        if(($_POST['action']??'')==='submit'){
            $bookingId=max(0,(int)($_POST['booking_id']??0));
            $selectedType=is_string($_POST['request_type']??null)?$_POST['request_type']:'';
            $description=is_string($_POST['description']??null)?$_POST['description']:'';
            glOpSubmit($pdo,$uid,$bookingId,$_POST['request_type']??null,$_POST['description']??null);
            flash('Request submitted. Track the status below.','success');
        }elseif(($_POST['action']??'')==='cancel'){
            glOpCancel($pdo,$uid,(int)($_POST['request_id']??0));flash('Request cancelled.','success');
        }else throw new DomainException('Invalid request action.');
        redirect('guest_requests.php');
    }catch(Throwable $e){$error=glOpError($e);}
}
try{
    $q=$pdo->prepare("SELECT b.id,b.reference,b.status,b.check_in,b.check_out,r.room_number FROM hms_bookings b JOIN hms_rooms r ON r.id=b.room_id WHERE b.user_id=? AND b.status IN ('confirmed','checked_in','checkout_pending','completed','cancelled') ORDER BY b.id DESC");
    $q->execute([$uid]);$bookings=$q->fetchAll();
    $selectedBooking=null;
    foreach($bookings as $b)if((int)$b['id']===$bookingId){$selectedBooking=$b;break;}
    if(!$selectedBooking&&$bookings)$selectedBooking=$bookings[0];
    if($selectedBooking){
        $bookingId=(int)$selectedBooking['id'];
        if(!glOpCanRequest($selectedType,$selectedBooking['status']))$selectedType='';
    }
    $q=$pdo->prepare('SELECT gr.*,b.reference,b.status AS booking_status,r.room_number FROM gl_guest_requests gr JOIN hms_bookings b ON b.id=gr.booking_id JOIN hms_rooms r ON r.id=b.room_id WHERE b.user_id=? ORDER BY gr.id DESC');
    $q->execute([$uid]);$requests=$q->fetchAll();
    $q=$pdo->prepare('SELECT e.request_id,e.status,e.actor_role,e.note,e.created_at FROM gl_guest_request_events e JOIN gl_guest_requests gr ON gr.id=e.request_id JOIN hms_bookings b ON b.id=gr.booking_id WHERE b.user_id=? ORDER BY e.id');
    $q->execute([$uid]);foreach($q->fetchAll() as $event)$events[$event['request_id']][]=$event;
}catch(Throwable $e){$error=glOpError($e);$ready=false;}
uiHeader('Guest services');
?>
<link rel="stylesheet" href="assets/hotel-operations.css">
<div class="op-heading"><h1>Guest services &amp; complaints</h1><a class="btn muted" href="mybooking.php">My bookings</a></div>
<p>Request assistance during your stay, report a problem, or track a previous request.</p>
<?php if($error):?><p class="alert error" role="alert"><?=h($error)?></p><?php endif;?>
<?php if($ready):?>
<section class="panel op-form"><h2>New request</h2>
<?php if(!$bookings):?><p>Make a confirmed reservation to submit a request. You can plan services before arrival.</p>
<?php else:?>
<form method="post"><?=csrfInput()?><input type="hidden" name="action" value="submit">
<div class="fields">
<label>Reservation<select name="booking_id" id="op-booking" required><?php foreach($bookings as $b):?><option value="<?=(int)$b['id']?>" data-status="<?=h($b['status'])?>" data-can-request="<?=glOpCanRequest('room_cleaning',$b['status'])?'1':'0'?>" <?=(int)$b['id']===$bookingId?'selected':''?>><?=h($b['reference'].' · Room '.$b['room_number'].' · '.glOpLabel($b['status']))?></option><?php endforeach;?></select></label>
<label>Request type<select name="request_type" id="op-type" required><option value="" disabled <?=$selectedType===''?'selected':''?>>Choose request type</option><?php foreach(glOpTypes() as $k=>$v):?><option value="<?=h($k)?>" <?=$selectedType===$k?'selected':''?> <?=glOpCanRequest($k,$selectedBooking['status'])?'':'disabled'?>><?=h($v)?></option><?php endforeach;?></select></label>
</div>
<label>Details<textarea name="description" required maxlength="1000" placeholder="Describe what you need and any preferred timing. Please do not include payment or sensitive information."><?=h($description)?></textarea></label>
<p class="small" id="op-request-hint" role="status"><?= $selectedBooking['status']==='confirmed'?'You can request any service now. Advance requests remain pending until check-in.':(glOpCanRequest('room_cleaning',$selectedBooking['status'])?'Choose any request type for your current stay.':'This reservation has ended or been cancelled. Only complaints are available.') ?></p>
<p class="small">Requesting a service does not automatically add a charge. Paid services must be arranged separately. For urgent safety issues, contact reception directly.</p>
<button>Submit request</button>
</form>
<script>
(function(){
    const b=document.getElementById('op-booking'),t=document.getElementById('op-type'),hint=document.getElementById('op-request-hint');
    function sync(){
        const booking=b.selectedOptions[0],canRequest=booking?.dataset.canRequest==='1';
        for(const o of t.options)o.disabled=o.value===''||(!canRequest&&o.value!=='complaint');
        if(t.value!==''&&t.selectedOptions[0]?.disabled)t.value='';
        hint.textContent=booking?.dataset.status==='confirmed'?'You can request any service now. Advance requests remain pending until check-in.':canRequest?'Choose any request type for your current stay.':'This reservation has ended or been cancelled. Only complaints are available.';
    }
    b.addEventListener('change',sync);sync();
})();
</script>
<?php endif;?>
</section>
<section class="panel"><h2>My service requests</h2>
<?php if(!$requests):?><p>No requests submitted yet.</p><?php endif;?>
<?php foreach($requests as $r):?>
<article class="op-card" id="request-<?=(int)$r['id']?>">
<div class="op-heading"><h3>#<?=(int)$r['id']?> · <?=h(glOpTypes()[$r['request_type']])?></h3><span class="op-status <?=h($r['status'])?>"><?=h(glOpLabel($r['status']))?></span></div>
<p class="op-meta"><?=h($r['reference'].' · Room '.$r['room_number'].' · '.hotelLocalTime($r['created_at']))?></p>
<p class="op-description"><?=h($r['description'])?></p>
<?php if($r['request_type']!=='complaint'&&$r['status']==='pending'&&$r['booking_status']==='confirmed'):?><p class="small">Advance request received. Service can be arranged after check-in.</p><?php endif;?>
<?php if($r['public_note']!==''):?><p><strong>Hotel response:</strong> <?=h($r['public_note'])?></p><?php endif;?>
<?php if($r['status']==='pending'):?><form method="post"><?=csrfInput()?><input type="hidden" name="request_id" value="<?=(int)$r['id']?>"><button class="muted" name="action" value="cancel">Cancel request</button></form><?php endif;?>
<details><summary>Progress history</summary><ol class="op-timeline"><?php foreach($events[$r['id']]??[] as $e):?><li><strong><?=h(glOpLabel($e['status']))?></strong> · <?=h(hotelLocalTime($e['created_at']))?><br><?=h($e['actor_role']==='customer'?'You':'Hotel team')?><?php if($e['note']!==''):?> — <?=h($e['note'])?><?php endif;?></li><?php endforeach;?></ol></details>
</article>
<?php endforeach;?>
</section>
<?php endif;uiFooter();?>
