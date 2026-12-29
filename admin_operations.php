<?php
declare(strict_types=1);
if(!defined('GL_MANAGER_ROUTE'))define('GL_ADMIN_SESSION',true);

require __DIR__.'/config.php';
require_once __DIR__.'/greenleaf_operations.php';
require_once __DIR__.'/greenleaf_manager.php';
$admin=requireHotelOperator();$manager=$admin['role']==='manager';$uid=(int)$admin['id'];
$operationsPage=$manager?'manager_operations.php':'admin_operations.php';$shiftsPage=$manager?'manager_shifts.php':'staff_management.php';
header('Cache-Control: no-store, private');
$view=($_GET['view']??'requests')==='leave'?'leave':'requests';$isLeave=$view==='leave';
$types=glOpTypes();$leaveTypes=glOpLeaveTypes();
$states=$isLeave?['pending','approved','rejected','withdrawn']:['pending','assigned','in_progress','resolved','rejected','cancelled'];
$filter=is_string($_GET['status']??null)?$_GET['status']:'open';
if(!in_array($filter,array_merge(['all','open'],$states),true))$filter='open';
$type=is_string($_GET['type']??null)?$_GET['type']:'all';
if(!isset($types[$type])||$isLeave)$type='all';
$search=is_string($_GET['q']??null)?trim(substr($_GET['q'],0,120)):'';
$record=max(0,(int)($_GET['id']??0));$page=max(1,min(100000,(int)($_GET['page']??1)));
$limit=25;$rows=[];$demoDuties=[];$candidates=[];$events=[];$metrics=[];$total=0;$ready=true;$error='';
if($_SERVER['REQUEST_METHOD']==='POST'){
    verifyCsrf();
    try{
        $id=(int)($_POST['id']??0);
        if($isLeave){
            $decision=$_POST['action']??'';
            if(!is_string($decision))throw new DomainException('Invalid action.');
            glOpDecideLeave($pdo,$uid,$id,$decision,$_POST['note']??'');
        }else{glOpAdminUpdate($pdo,$uid,$id,$_POST);}
        flash('Hotel operations record updated.','success');
        redirect($operationsPage.'?view='.$view.'&status=all&id='.$id);
    }catch(Throwable $e){$error=glOpError($e);}
}
try{
    $metrics=glOpMetrics($pdo);$args=[];$where=[];
    if(!$isLeave&&!$manager&&in_array($type,['room_cleaning','maintenance','room_service','all'],true)){
        $department=glOpDepartment($type);
        $q=$pdo->prepare("SELECT sh.*,s.full_name,s.staff_code FROM hms_staff_shifts sh JOIN hms_staff s ON s.id=sh.staff_id WHERE s.staff_code LIKE 'GL-SAMPLE-%' AND sh.work_description LIKE 'DEMO STAFF %'".($department?' AND sh.service_name=?':'')." ORDER BY sh.starts_at DESC LIMIT 30");
        $q->execute($department?[$department]:[]);$demoDuties=$q->fetchAll();
    }
    if($isLeave){
        $base=" FROM gl_staff_leave_requests l JOIN hms_staff s ON s.id=l.staff_id";
        $alias='l';$fields="l.*,s.full_name,s.staff_code,s.job_title,
           (SELECT COUNT(*) FROM hms_staff_shifts sh WHERE sh.staff_id=l.staff_id AND sh.shift_status='scheduled' AND sh.starts_at<DATE_ADD(l.end_date,INTERVAL 1 DAY) AND sh.ends_at>l.start_date) AS shift_conflicts,
           (SELECT COUNT(*) FROM gl_guest_requests gr WHERE gr.assigned_staff_id=l.staff_id AND gr.status IN ('assigned','in_progress')) AS active_work";
        $searchFields="l.id,s.full_name,s.staff_code,s.job_title,l.start_date,l.end_date,l.leave_type,l.reason,l.status,l.decision_note";
        $order="CASE WHEN l.status='pending' THEN 0 ELSE 1 END,l.id DESC";
    }else{
        $base=" FROM gl_guest_requests gr JOIN hms_bookings b ON b.id=gr.booking_id JOIN hms_rooms r ON r.id=b.room_id LEFT JOIN hms_staff s ON s.id=gr.assigned_staff_id";
        $alias='gr';$fields="gr.*,b.reference,b.guest_name,b.status AS booking_status,r.room_number,s.full_name,s.staff_code";
        $searchFields="gr.id,b.reference,b.guest_name,r.room_number,gr.request_type,gr.description,gr.status,gr.priority,gr.public_note,s.full_name,s.staff_code";
        $order="CASE WHEN gr.status IN ('pending','assigned','in_progress') THEN 0 ELSE 1 END, FIELD(gr.priority,'urgent','high','normal'),gr.id DESC";
        if($type!=='all'){$where[]='gr.request_type=?';$args[]=$type;}
        $candidates=glOpAssignCandidates($pdo);
    }
    if($record){$where[]=$alias.'.id=?';$args[]=$record;}
    else {
        if($filter==='open')$where[]=$alias.($isLeave?".status='pending'":".status IN ('pending','assigned','in_progress')");
        elseif($filter!=='all'){$where[]=$alias.'.status=?';$args[]=$filter;}
        foreach(array_slice(preg_split('/\s+/u',$search,-1,PREG_SPLIT_NO_EMPTY)?:[],0,12) as $term){
            $where[]="LOWER(CONCAT_WS(' ',".$searchFields.")) LIKE LOWER(?) ESCAPE '!'";
            $args[]='%'.str_replace(['!','%','_'],['!!','!%','!_'],$term).'%';
        }
    }
    if($where)$base.=' WHERE '.implode(' AND ',$where);
    $q=$pdo->prepare('SELECT COUNT(*)'.$base);$q->execute($args);$total=(int)$q->fetchColumn();
    $page=min($page,max(1,(int)ceil($total/$limit)));
    $q=$pdo->prepare('SELECT '.$fields.$base.' ORDER BY '.$order.' LIMIT '.$limit.' OFFSET '.(($page-1)*$limit));$q->execute($args);$rows=$q->fetchAll();
    if(!$isLeave&&$rows){
        $ids=array_column($rows,'id');$q=$pdo->prepare('SELECT * FROM gl_guest_request_events WHERE request_id IN ('.implode(',',array_fill(0,count($ids),'?')).') ORDER BY id');$q->execute($ids);
        foreach($q->fetchAll() as $e)$events[$e['request_id']][]=$e;
    }
}catch(Throwable $e){$ready=false;$error=glOpError($e);}
function glOpPageLink(string $view,string $filter,string $type,string $search,int $page): string {
    return (defined('GL_MANAGER_ROUTE')?'manager_operations.php':'admin_operations.php').'?'.http_build_query(['view'=>$view,'status'=>$filter,'type'=>$type,'q'=>$search,'page'=>$page]);
}
$opTitle=$isLeave?'Staff leave approvals':(['room_cleaning'=>'Housekeeping','maintenance'=>'Maintenance'][$type]??'Guest requests & complaints');
glOperatorHeader($opTitle,$admin);
$glAdminPage=$isLeave?'leave-requests':(['room_cleaning'=>'housekeeping','maintenance'=>'maintenance'][$type]??'guest-requests');require __DIR__.'/greenleaf_admin_shell.php';
?>
<link rel="stylesheet" href="assets/hotel-operations.css">
<div class="op-heading"><h1><?=h($opTitle)?></h1><a class="btn muted" href="<?=h(glOperatorHome($admin))?>">Overview</a></div>
<p><?=$isLeave?'Review applications, check scheduling conflicts and approve or reject each request.':'Oversee complaints, housekeeping, maintenance and guest assistance from one work queue.'?></p>
<?php if($error):?><p class="alert error" role="alert"><?=h($error)?></p><?php endif;?>
<?php if($ready):?>
<div class="gl-metrics gl-overview-cards">
<a class="gl-metric" href="<?=h($operationsPage)?>?view=leave"><small>Pending leave</small><strong><?=$metrics['leave']?></strong></a>
<a class="gl-metric" href="<?=h($operationsPage)?>?view=requests&amp;type=complaint"><small>Open complaints</small><strong><?=$metrics['complaints']?></strong></a>
<a class="gl-metric" href="<?=h($operationsPage)?>?view=requests&amp;type=room_cleaning"><small>Open cleaning jobs</small><strong><?=$metrics['housekeeping']?></strong></a>
<a class="gl-metric" href="<?=h($operationsPage)?>?view=requests"><small>Open service jobs</small><strong><?=$metrics['services']?></strong></a>
</div>
<form class="panel op-filters" method="get"><input type="hidden" name="view" value="<?=h($view)?>">
<label>Search<input type="search" name="q" value="<?=h($search)?>" maxlength="120" placeholder="<?=$isLeave?'Staff name, ID, date, reason…':'Request ID, guest, room, booking, staff…'?>"></label>
<label>Status<select name="status"><?php foreach(array_merge(['open','all'],$states) as $s):?><option value="<?=h($s)?>" <?=$s===$filter?'selected':''?>><?=h($s==='open'?'Open / awaiting action':glOpLabel($s))?></option><?php endforeach;?></select></label>
<?php if(!$isLeave):?><label>Type<select name="type"><option value="all">All types</option><?php foreach($types as $k=>$v):?><option value="<?=h($k)?>" <?=$k===$type?'selected':''?>><?=h($v)?></option><?php endforeach;?></select></label><?php endif;?>
<button>Search</button><a class="btn muted" href="<?=h($operationsPage)?>?view=<?=h($view)?>">Reset</a></form>
<?php if($demoDuties):?><section class="panel gl-searchable"><div class="gl-overview-head"><h2>Demo staff duty assignments</h2><a href="staff_management.php">Shift roster</a></div><p class="small">Fictional duties, separate from genuine customer requests and complaints.</p><div class="table-scroll"><table><thead><tr><th>Staff</th><th>Duty</th><th>Schedule</th><th>Status</th></tr></thead><tbody><?php foreach($demoDuties as $d):?><tr><td><?=h($d['full_name'].' · '.$d['staff_code'])?></td><td><?=h($d['work_description'])?></td><td><?=h($d['starts_at'].' – '.$d['ends_at'])?></td><td><?=h(glOpLabel($d['shift_status']))?></td></tr><?php endforeach;?></tbody></table></div></section><?php endif;?>
<p><strong><?=$total?></strong> matching record<?=$total===1?'':'s'?><?=$record?' · Showing record #'.$record:''?></p>
<?php if(!$rows):?><section class="panel"><p>No matching records.</p></section><?php endif;?>
<?php foreach($rows as $r):?>
<article class="op-card" id="record-<?=(int)$r['id']?>">
<?php if($isLeave):?>
<div class="op-heading"><h3>#<?=(int)$r['id']?> · <?=h($r['full_name'])?></h3><span class="op-status <?=h($r['status'])?>"><?=h(glOpLabel($r['status']))?></span></div>
<p class="op-meta"><?=h($r['staff_code'].' · '.$r['job_title'].' · Submitted '.hotelLocalTime($r['created_at']))?></p>
<p><strong><?=h($leaveTypes[$r['leave_type']].' · '.$r['start_date'].' – '.$r['end_date'])?></strong> (<?=(int)(new DateTimeImmutable($r['start_date']))->diff(new DateTimeImmutable($r['end_date']))->days+1?> calendar days)</p>
<p class="op-description"><?=h($r['reason'])?></p>
<?php if($r['decision_note']!==''):?><p><strong>Decision:</strong> <?=h($r['decision_note'])?></p><?php endif;?>
<?php if($r['decided_at']):?><p class="op-meta">Updated <?=h(hotelLocalTime($r['decided_at']))?></p><?php endif;?>
<?php if($r['status']==='pending'&&(!$manager||(int)$r['staff_id']!==$uid)):?>
<?php if($r['shift_conflicts']||$r['active_work']):?><p class="alert"><?= (int)$r['shift_conflicts']?> scheduled shift(s) during leave · <?=(int)$r['active_work']?> open work assignment(s). Review staffing before approving. <a href="<?=h($shiftsPage)?>">Manage shifts</a> · <a href="<?=h($operationsPage)?>?view=requests&amp;q=<?=rawurlencode($r['staff_code'])?>">Review assigned jobs</a></p><?php endif;?>
<form method="post"><?=csrfInput()?><input type="hidden" name="id" value="<?=(int)$r['id']?>">
<label>Decision note (required for rejection)<textarea name="note" maxlength="1000" placeholder="Explain the decision to the staff member"></textarea></label>
<div class="actions"><button name="action" value="approved">Approve leave</button><button class="muted" name="action" value="rejected">Reject leave</button></div></form>
<?php endif;?>
<?php else: $open=in_array($r['status'],['pending','assigned','in_progress'],true);$complaint=$r['request_type']==='complaint';$department=glOpDepartment($r['request_type']);$eligible=glOpEligible($r['request_type'],$r['booking_status']);$canRequest=glOpCanRequest($r['request_type'],$r['booking_status']);?>
<div class="op-heading"><h3>#<?=(int)$r['id']?> · <?=h($types[$r['request_type']])?></h3><div><span class="op-status <?=h($r['priority'])?>"><?=h(glOpLabel($r['priority']))?></span> <span class="op-status <?=h($r['status'])?>"><?=h(glOpLabel($r['status']))?></span></div></div>
<p><strong><?=h($r['guest_name'])?> · Room <?=h($r['room_number'])?></strong> · <a href="<?=$manager?'manager_dashboard.php?booking='.(int)$r['booking_id'].'#gl-bookings':'admin_booking_details.php?id='.(int)$r['booking_id']?>"><?=h($r['reference'])?></a> · <?=h(glOpLabel($r['booking_status']))?></p>
<p class="op-meta">Submitted <?=h(hotelLocalTime($r['created_at']))?> · Updated <?=h(hotelLocalTime($r['updated_at']))?></p>
<p class="op-description"><?=h($r['description'])?></p>
<p><strong>Assigned to:</strong> <?=h($complaint?'Administration (private)':($r['full_name']?$r['full_name'].' · '.$r['staff_code']:'Not assigned'))?></p>
<?php if($r['public_note']!==''):?><p><strong>Latest customer-visible update:</strong> <?=h($r['public_note'])?></p><?php endif;?>
<?php if($open||($canRequest&&in_array($r['status'],['resolved','rejected'],true))):?>
<details <?=$open?'open':''?>><summary>Manage request</summary>
<?php if(!$eligible&&$open&&!$complaint):?><p class="alert"><?= $r['booking_status']==='confirmed'?'Advance service request: keep pending until the guest checks in.':'Guest is no longer checked in; review and close the remaining task.' ?></p><?php endif;?>
<form method="post"><?=csrfInput()?><input type="hidden" name="id" value="<?=(int)$r['id']?>">
<div class="fields"><label>Priority<select name="priority"><?php foreach(['normal','high','urgent'] as $p):?><option value="<?=h($p)?>" <?=$p===$r['priority']?'selected':''?>><?=h(glOpLabel($p))?></option><?php endforeach;?></select></label>
<?php if($open&&!$complaint&&$eligible): $available=array_filter($candidates,fn($s)=>!$department||in_array($department,explode(',',(string)$s['departments']),true));?>
<label>Assign staff<?=$department?' ('.h($department).')':''?><select name="staff_id"><option value="0">Choose staff member</option><?php foreach($available as $s):?><option value="<?=(int)$s['id']?>" <?=(int)$r['assigned_staff_id']===(int)$s['id']?'selected':''?>><?=h($s['full_name'].' · '.$s['staff_code'].' · '.$s['job_title'])?></option><?php endforeach;?></select></label>
<?php endif;?></div>
<?php if($open&&!$complaint&&$eligible&&!$available):?><p class="small">No eligible active staff for this department.  <?php if($manager):?>Contact an administrator to enable staff access<?php else:?><a href="greenleaf_staff_details.php">Manage staff details</a><?php endif;?>.</p><?php endif;?>
<label>Customer-visible update (required to resolve, reject or reopen)<textarea name="note" maxlength="1000"></textarea></label>
<div class="actions">
<?php if($open):?>
<?php if(!$complaint&&$eligible):?><button name="action" value="assign" <?=!$available?'disabled':''?>><?=$r['assigned_staff_id']?'Reassign':'Assign task'?></button><?php endif;?>
<?php if($complaint&&$r['status']==='pending'):?><button name="action" value="acknowledge">Start investigating</button><?php endif;?>
<?php if(!glStaffPortalEnabled()&&!$complaint&&$eligible&&$r['status']==='assigned'):?><button name="action" value="start_work">Mark work in progress</button><?php endif;?>
<button class="muted" name="action" value="prioritize">Save priority / update</button><button name="action" value="resolve">Resolve</button><button class="muted" name="action" value="reject">Reject request</button>
<?php else:?><button name="action" value="reopen">Reopen request</button><?php endif;?>
</div></form></details>
<?php endif;?>
<details><summary>Progress history</summary><ol class="op-timeline"><?php foreach($events[$r['id']]??[] as $e):?><li><strong><?=h(glOpLabel($e['status']))?></strong> · <?=h(hotelLocalTime($e['created_at']))?><br><?=h(glOpLabel($e['actor_role']))?> #<?=(int)$e['actor_id']?><?php if($e['note']!==''):?> — <?=h($e['note'])?><?php endif;?></li><?php endforeach;?></ol></details>
<?php endif;?>
</article><?php endforeach;?>
<?php if($total>$limit):?><div class="op-pages"><?php if($page>1):?><a class="btn muted" href="<?=h(glOpPageLink($view,$filter,$type,$search,$page-1))?>">Previous</a><?php endif;?><span>Page <?=$page?> of <?=ceil($total/$limit)?></span><?php if($page*$limit<$total):?><a class="btn" href="<?=h(glOpPageLink($view,$filter,$type,$search,$page+1))?>">Next</a><?php endif;?></div><?php endif;?>
<?php endif;?>
</div></div>
<?php uiFooter();?>
