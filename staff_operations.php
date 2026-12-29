<?php
declare(strict_types=1);
require __DIR__.'/config.php';
require_once __DIR__.'/greenleaf_operations.php';
require_once __DIR__.'/greenleaf_manager.php';
$staff=glRequireStaff($pdo);$id=(int)$staff['id'];
$view=($_GET['view']??'leave')==='work'?'work':'leave';
$error='';$rows=[];$demoDuties=[];$ready=true;
if($_SERVER['REQUEST_METHOD']==='POST'){
    verifyCsrf();
    try{
        $action=$_POST['action']??'';
        if($view==='leave'&&$action==='apply')glOpApplyLeave($pdo,$staff,$_POST);
        elseif($view==='leave'&&$action==='withdraw')glOpWithdrawLeave($pdo,$staff,(int)($_POST['leave_id']??0));
        elseif($view==='work'&&is_string($action))glOpStaffUpdate($pdo,$staff,(int)($_POST['request_id']??0),$action,$_POST['note']??'');
        else throw new DomainException('Invalid action.');
        flash('Update saved successfully.','success');redirect('staff_operations.php?view='.$view);
    }catch(Throwable $e){$error=glOpError($e);}
}
try{
    if($view==='leave'){$q=$pdo->prepare('SELECT * FROM gl_staff_leave_requests WHERE staff_id=? ORDER BY id DESC');}
    else{$q=$pdo->prepare("SELECT gr.*,b.reference,b.status AS booking_status,r.room_number FROM gl_guest_requests gr JOIN hms_bookings b ON b.id=gr.booking_id JOIN hms_rooms r ON r.id=b.room_id WHERE gr.assigned_staff_id=? AND gr.request_type<>'complaint' ORDER BY CASE WHEN gr.status IN ('assigned','in_progress') THEN 0 ELSE 1 END,FIELD(gr.priority,'urgent','high','normal'),gr.id DESC");}
    $q->execute([$id]);$rows=$q->fetchAll();
    if($view==='work'&&glIsSampleStaff((string)$staff['staff_code'])){
        $q=$pdo->prepare("SELECT service_name,starts_at,ends_at,work_description,shift_status FROM hms_staff_shifts WHERE staff_id=? AND work_description LIKE 'DEMO STAFF %' ORDER BY starts_at DESC LIMIT 30");
        $q->execute([$id]);$demoDuties=$q->fetchAll();
    }
}catch(Throwable $e){$ready=false;$error=glOpError($e);}
glStaffPortalHeader($view==='leave'?'My leave':'My work',true);
?>
<link rel="stylesheet" href="assets/hotel-operations.css">
<div class="staff-layout">
<aside class="staff-nav"><strong>Staff portal</strong><nav aria-label="Staff sections">
<?php foreach(['overview'=>'Overview','shifts'=>'My shifts','attendance'=>'My attendance','salary'=>'My salary','profile'=>'My profile'] as $k=>$label):?><a href="dashboard.php?view=<?=h($k)?>"><?=h($label)?></a><?php endforeach;?>
<a href="staff_operations.php?view=leave" <?=$view==='leave'?'aria-current="page"':''?>>My leave</a>
<a href="staff_operations.php?view=work" <?=$view==='work'?'aria-current="page"':''?>>My work</a>
</nav></aside>
<div class="staff-main">
<h1><?=$view==='leave'?'My leave':'My assigned work'?></h1>
<p><?=h($staff['full_name'].' · '.$staff['staff_code'].' · '.$staff['job_title'])?></p>
<?php if($error):?><p class="alert error" role="alert"><?=h($error)?></p><?php endif;?>
<?php if($ready&&$view==='leave'):?>
<div class="staff-metrics"><?php foreach(['pending','approved','rejected'] as $status):?><div class="staff-metric"><small><?=h(glOpLabel($status))?></small><strong><?=count(array_filter($rows,fn($r)=>$r['status']===$status))?></strong></div><?php endforeach;?></div>
<section class="panel op-form"><h2>Apply for leave</h2><form method="post"><?=csrfInput()?><input type="hidden" name="action" value="apply">
<div class="fields"><label>Start date<input type="date" name="start_date" min="<?=h(glOpToday())?>" required></label><label>End date<input type="date" name="end_date" min="<?=h(glOpToday())?>" required></label><label>Leave type<select name="leave_type"><?php foreach(glOpLeaveTypes() as $type=>$label):?><option value="<?=h($type)?>"><?=h($label)?></option><?php endforeach;?></select></label></div>
<label>Reason<textarea name="reason" required maxlength="1000" placeholder="Brief reason. Avoid unnecessary medical details."></textarea></label>
<p class="small">Your application remains pending until an administrator approves or rejects it. Leave records do not automatically change salary or shifts.</p><button>Apply for leave</button></form></section>
<section class="panel"><h2>Leave history</h2>
<?php if(!$rows):?><p>No leave requests yet.</p><?php endif;?>
<?php foreach($rows as $r):?>
<article class="op-card"><div class="op-heading"><h3>#<?=(int)$r['id']?> · <?=h(glOpLeaveTypes()[$r['leave_type']])?></h3><span class="op-status <?=h($r['status'])?>"><?=h(glOpLabel($r['status']))?></span></div>
<p><strong><?=h($r['start_date'].' – '.$r['end_date'])?></strong></p><p class="op-description"><?=h($r['reason'])?></p>
<p class="op-meta">Submitted <?=h(hotelLocalTime($r['created_at']))?><?=$r['decided_at']?' · Updated '.h(hotelLocalTime($r['decided_at'])):''?></p>
<?php if($r['decision_note']!==''):?><p><strong>Admin response:</strong> <?=h($r['decision_note'])?></p><?php endif;?>
<?php if($r['status']==='pending'):?><form method="post"><?=csrfInput()?><input type="hidden" name="leave_id" value="<?=(int)$r['id']?>"><button class="muted" name="action" value="withdraw">Withdraw application</button></form><?php endif;?>
</article><?php endforeach;?></section>
<?php elseif($ready):?>
<div class="staff-metrics"><?php foreach(['assigned','in_progress','resolved'] as $status):?><div class="staff-metric"><small><?=h(glOpLabel($status))?></small><strong><?=count(array_filter($rows,fn($r)=>$r['status']===$status))?></strong></div><?php endforeach;?></div>
<?php if($demoDuties):?><section class="panel"><h2>Demo duty assignments</h2><p>Sample work history only; no guest reservation or request is affected.</p><div class="table-scroll"><table><tr><th>Task</th><th>Planned time</th><th>Status</th></tr><?php foreach($demoDuties as $d):?><tr><td><?=h($d['work_description'])?></td><td><?=h($d['starts_at'].' – '.$d['ends_at'])?></td><td><?=h(glOpLabel($d['shift_status']))?></td></tr><?php endforeach;?></table></div></section><?php endif;?>
<section class="panel"><h2>Work queue</h2><p>Start each assigned task, then record completion. The hotel and guest can see the progress.</p>
<?php if(!$rows):?><p>No tasks are assigned to you.</p><?php endif;?>
<?php foreach($rows as $r):?><article class="op-card"><div class="op-heading"><h3>#<?=(int)$r['id']?> · <?=h(glOpTypes()[$r['request_type']])?></h3><div><span class="op-status <?=h($r['priority'])?>"><?=h(glOpLabel($r['priority']))?></span> <span class="op-status <?=h($r['status'])?>"><?=h(glOpLabel($r['status']))?></span></div></div>
<p><strong>Room <?=h($r['room_number'])?></strong> · <?=h($r['reference'])?></p><p class="op-description"><?=h($r['description'])?></p><p class="op-meta">Updated <?=h(hotelLocalTime($r['updated_at']))?></p>
<?php if($r['public_note']!==''):?><p><strong>Latest update:</strong> <?=h($r['public_note'])?></p><?php endif;?>
<?php if(in_array($r['status'],['assigned','in_progress'],true)):?>
<?php if(!glOpEligible($r['request_type'],$r['booking_status'])):?><p class="alert">Guest is no longer checked in. Contact admin to close this task.</p>
<?php else:?><form method="post"><?=csrfInput()?><input type="hidden" name="request_id" value="<?=(int)$r['id']?>"><label>Customer-visible <?=$r['status']==='assigned'?'update (optional)':'completion note'?>
<textarea name="note" maxlength="1000" <?=$r['status']==='in_progress'?'required':''?>></textarea></label>
<button name="action" value="<?=$r['status']==='assigned'?'start':'finish'?>"><?=$r['status']==='assigned'?'Start work':'Mark completed'?></button></form><?php endif;?>
<?php endif;?></article><?php endforeach;?>
</section><?php endif;?>
</div></div>
<?php uiFooter();?>
