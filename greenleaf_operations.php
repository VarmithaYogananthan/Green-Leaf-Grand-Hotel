<?php
declare(strict_types=1);
require_once __DIR__.'/greenleaf_staff_portal.php';

function glOpTypes(): array {return ['room_cleaning'=>'Room cleaning','maintenance'=>'Maintenance / repair','room_service'=>'Room service','other'=>'Other assistance','complaint'=>'Complaint'];}
function glOpLeaveTypes(): array {return ['annual'=>'Annual leave','medical'=>'Medical leave','personal'=>'Personal leave','other'=>'Other leave'];}
function glOpLabel(string $s): string {return ucwords(str_replace('_',' ',$s));}
function glOpToday(): string {return (new DateTimeImmutable('now',new DateTimeZone('Asia/Colombo')))->format('Y-m-d');}
function glOpText(mixed $value,bool $required=true): string {
    if(!is_string($value))throw new DomainException('Enter valid text.');
    $value=trim($value);
    if(($required && $value==='') || !preg_match('/\A.{0,1000}\z/usD',$value))throw new DomainException('Enter text up to 1,000 characters.');
    return $value;
}
function glOpDate(mixed $value): string {
    if(!is_string($value)||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$value))throw new DomainException('Select a valid date.');
    $d=DateTimeImmutable::createFromFormat('!Y-m-d',$value);
    if(!$d || $d->format('Y-m-d')!==$value)throw new DomainException('Select a valid date.');
    return $value;
}
function glOpTx(PDO $pdo,callable $fn): mixed {
    $pdo->beginTransaction();
    try{$result=$fn();$pdo->commit();return $result;}
    catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
function glOpStaffLock(PDO $pdo,array $staff): void {
    if(glStaffLockedAccount($pdo,$staff)['must_change_password'])throw new DomainException('Change your temporary password first.');
}
function glOpApplyLeave(PDO $pdo,array $staff,array $input): int {
    $start=glOpDate($input['start_date']??null);$end=glOpDate($input['end_date']??null);
    $type=$input['leave_type']??'';$reason=glOpText($input['reason']??null);
    if(!is_string($type)||!isset(glOpLeaveTypes()[$type]))throw new DomainException('Choose a leave type.');
    if($start<glOpToday()||$end<$start|| (new DateTimeImmutable($start))->diff(new DateTimeImmutable($end))->days>89)throw new DomainException('Choose today or a future date, with a leave period of up to 90 days.');
    return glOpTx($pdo,function()use($pdo,$staff,$start,$end,$type,$reason){
        glOpStaffLock($pdo,$staff);$id=(int)$staff['id'];
        $q=$pdo->prepare("SELECT id FROM gl_staff_leave_requests WHERE staff_id=? AND status IN ('pending','approved') AND start_date<=? AND end_date>=? LIMIT 1");
        $q->execute([$id,$end,$start]);if($q->fetch())throw new DomainException('You already have a pending or approved leave request for these dates.');
        $pdo->prepare('INSERT INTO gl_staff_leave_requests(staff_id,start_date,end_date,leave_type,reason) VALUES(?,?,?,?,?)')->execute([$id,$start,$end,$type,$reason]);
        return (int)$pdo->lastInsertId();
    });
}
function glOpWithdrawLeave(PDO $pdo,array $staff,int $id): void {
    glOpTx($pdo,function()use($pdo,$staff,$id){
        glOpStaffLock($pdo,$staff);
        $q=$pdo->prepare("UPDATE gl_staff_leave_requests SET status='withdrawn',decided_at=UTC_TIMESTAMP() WHERE id=? AND staff_id=? AND status='pending'");
        $q->execute([$id,(int)$staff['id']]);if($q->rowCount()!==1)throw new DomainException('Only your own pending leave request can be withdrawn.');
    });
}
function glOpDecideLeave(PDO $pdo,int $adminId,int $id,string $decision,mixed $note): void {
    if(!in_array($decision,['approved','rejected'],true))throw new DomainException('Invalid decision.');
    $note=glOpText($note,$decision==='rejected');
    glOpTx($pdo,function()use($pdo,$adminId,$id,$decision,$note){
        $q=$pdo->prepare('SELECT staff_id FROM gl_staff_leave_requests WHERE id=?');$q->execute([$id]);$staffId=$q->fetchColumn();
        if(!$staffId)throw new DomainException('Leave request not found.');
        $actor=$GLOBALS['glManagerActor']??null;
        if($actor&&(int)$actor['id']===(int)$staffId)throw new DomainException('Managers cannot decide their own leave. Ask an administrator.');
        $s=glStaffLock($pdo,(int)$staffId);
        $q=$pdo->prepare('SELECT * FROM gl_staff_leave_requests WHERE id=? FOR UPDATE');$q->execute([$id]);$r=$q->fetch();
        if(!$r||$r['status']!=='pending')throw new DomainException('This leave request has already been decided.');
        if($decision==='approved' && ($s['employment_status']!=='active'||$r['end_date']<glOpToday()))throw new DomainException('Cannot approve ended leave or leave for inactive staff.');
        if($decision==='approved' && $r['start_date']<=glOpToday()){
            $q=$pdo->prepare("SELECT COUNT(*) FROM gl_guest_requests WHERE assigned_staff_id=? AND status IN ('assigned','in_progress')");
            $q->execute([$staffId]);if($q->fetchColumn())throw new DomainException('Reassign or close this staff member’s active guest requests before approving leave for today.');
        }
        $pdo->prepare('UPDATE gl_staff_leave_requests SET status=?,decision_note=?,decided_by=?,decision_role=?,decided_at=UTC_TIMESTAMP() WHERE id=?')->execute([$decision,$note,$adminId,$actor?'manager':'admin',$id]);
        audit($adminId,null,'staff_leave_'.$decision,'Leave #'.$id.'; staff #'.$staffId);
    });
}
function glOpEligible(string $type,string $status): bool {
    return $type==='complaint'?in_array($status,['confirmed','checked_in','checkout_pending','completed','cancelled'],true):in_array($status,['checked_in','checkout_pending'],true);
}
// Confirmed guests can plan services before arrival; staff work still requires check-in.
function glOpCanRequest(string $type,string $status): bool {
    return isset(glOpTypes()[$type]) && ($status==='confirmed'||glOpEligible($type,$status));
}
function glOpEvent(PDO $pdo,int $id,string $who,int $actor,string $status,string $note=''): void {
    if($who==='admin'&&!empty($GLOBALS['glManagerActor']))$who='manager';
    $pdo->prepare('INSERT INTO gl_guest_request_events(request_id,actor_role,actor_id,status,note) VALUES(?,?,?,?,?)')->execute([$id,$who,$actor,$status,$note]);
}
function glOpSubmit(PDO $pdo,int $customer,int $bookingId,mixed $type,mixed $description): int {
    if(!is_string($type)||!isset(glOpTypes()[$type]))throw new DomainException('Select a request type.');
    $description=glOpText($description);
    return glOpTx($pdo,function()use($pdo,$customer,$bookingId,$type,$description){
        $q=$pdo->prepare('SELECT user_id,status FROM hms_bookings WHERE id=? FOR UPDATE');$q->execute([$bookingId]);$b=$q->fetch();
        if(!$b||(int)$b['user_id']!==$customer||!glOpCanRequest($type,$b['status']))throw new DomainException('This request is not available for that reservation.');
        $q=$pdo->prepare("SELECT COUNT(*) FROM gl_guest_requests WHERE booking_id=? AND request_type=? AND status IN ('pending','assigned','in_progress')");
        $q->execute([$bookingId,$type]);if($q->fetchColumn())throw new DomainException('An open request of this type already exists. Track its progress below.');
        $pdo->prepare('INSERT INTO gl_guest_requests(booking_id,request_type,description) VALUES(?,?,?)')->execute([$bookingId,$type,$description]);
        $id=(int)$pdo->lastInsertId();glOpEvent($pdo,$id,'customer',$customer,'pending');
        return $id;
    });
}
function glOpCancel(PDO $pdo,int $customer,int $id): void {
    glOpTx($pdo,function()use($pdo,$customer,$id){
        $q=$pdo->prepare('SELECT gr.status,b.user_id FROM gl_guest_requests gr JOIN hms_bookings b ON b.id=gr.booking_id WHERE gr.id=? FOR UPDATE');$q->execute([$id]);$r=$q->fetch();
        if(!$r||(int)$r['user_id']!==$customer||$r['status']!=='pending')throw new DomainException('Only your own pending request can be cancelled.');
        $pdo->prepare("UPDATE gl_guest_requests SET status='cancelled',updated_at=UTC_TIMESTAMP(),resolved_at=UTC_TIMESTAMP() WHERE id=?")->execute([$id]);glOpEvent($pdo,$id,'customer',$customer,'cancelled');
    });
}
function glOpDepartment(string $type): ?string {return ['room_cleaning'=>'housekeeping','maintenance'=>'maintenance','room_service'=>'food'][$type]??null;}
function glOpAssignCandidates(PDO $pdo): array {
    $accountJoin=glStaffPortalEnabled()?' JOIN gl_staff_accounts a ON a.staff_id=s.id':'';
    $accountCondition=glStaffPortalEnabled()?' AND a.enabled=1':'';
    $q=$pdo->prepare("SELECT s.id,s.full_name,s.staff_code,s.job_title,
      (SELECT GROUP_CONCAT(service_name SEPARATOR ',') FROM hms_staff_services WHERE staff_id=s.id) AS departments
      FROM hms_staff s".$accountJoin."
      WHERE s.employment_status='active'".$accountCondition."
      AND NOT EXISTS(SELECT 1 FROM gl_staff_leave_requests l WHERE l.staff_id=s.id AND l.status='approved' AND l.start_date<=? AND l.end_date>=?)
      ORDER BY s.full_name");$q->execute([glOpToday(),glOpToday()]);return $q->fetchAll();
}
function glOpCheckAssignee(PDO $pdo,int $staffId,string $type): void {
    if($staffId<1)throw new DomainException('Select an active staff member.');
    $s=glStaffLock($pdo,$staffId);
    if($s['employment_status']!=='active')throw new DomainException('This staff member is not active.');
    if(glStaffPortalEnabled()){
        $q=$pdo->prepare('SELECT enabled FROM gl_staff_accounts WHERE staff_id=? FOR UPDATE');$q->execute([$staffId]);
        if(!(int)$q->fetchColumn())throw new DomainException('This staff member does not have an active portal account.');
    }
    $q=$pdo->prepare("SELECT COUNT(*) FROM gl_staff_leave_requests WHERE staff_id=? AND status='approved' AND start_date<=? AND end_date>=?");
    $q->execute([$staffId,glOpToday(),glOpToday()]);if($q->fetchColumn())throw new DomainException('This staff member is on approved leave.');
    if($department=glOpDepartment($type)){
        $q=$pdo->prepare('SELECT COUNT(*) FROM hms_staff_services WHERE staff_id=? AND service_name=?');$q->execute([$staffId,$department]);
        if(!$q->fetchColumn())throw new DomainException('Assign staff from the '.str_replace('_',' ',$department).' department.');
    }
}
function glOpAdminUpdate(PDO $pdo,int $adminId,int $id,array $input): void {
    $action=$input['action']??'';$priority=$input['priority']??'normal';
    if(!in_array($action,['assign','acknowledge','start_work','resolve','reject','prioritize','reopen'],true)||!in_array($priority,['normal','high','urgent'],true))throw new DomainException('Invalid request action.');
    $note=glOpText($input['note']??'',in_array($action,['resolve','reject','reopen'],true));
    $assignee=(int)($input['staff_id']??0);
    glOpTx($pdo,function()use($pdo,$adminId,$id,$action,$priority,$note,$assignee){
        // Staff lock first, then request/booking. This serializes assignment against leave decisions and portal actions.
        if($action==='assign')glStaffLock($pdo,$assignee);
        $q=$pdo->prepare('SELECT gr.*,b.status AS booking_status FROM gl_guest_requests gr JOIN hms_bookings b ON b.id=gr.booking_id WHERE gr.id=? FOR UPDATE');$q->execute([$id]);$r=$q->fetch();
        if(!$r)throw new DomainException('Request not found.');
        $open=in_array($r['status'],['pending','assigned','in_progress'],true);
        if(!$open && !($action==='reopen'&&in_array($r['status'],['resolved','rejected'],true)))throw new DomainException('This request is already closed.');
        $status=$r['status'];$assigned=$r['assigned_staff_id'];
        if($action==='assign'){
            if($r['request_type']==='complaint')throw new DomainException('Complaints are handled privately by admin.');
            if(!glOpEligible($r['request_type'],$r['booking_status']))throw new DomainException($r['booking_status']==='confirmed'?'The guest has not checked in yet. Keep the advance request pending until arrival.':'The guest is no longer checked in. Review and close this request.');
            glOpCheckAssignee($pdo,$assignee,$r['request_type']);$status='assigned';$assigned=$assignee;
        }elseif($action==='acknowledge'){
            if($r['request_type']!=='complaint'||$r['status']!=='pending')throw new DomainException('Only a pending complaint can be acknowledged.');
            $status='in_progress';
        }elseif($action==='start_work'){
            if(glStaffPortalEnabled()||$r['request_type']==='complaint'||$r['status']!=='assigned'||!$assigned||!glOpEligible($r['request_type'],$r['booking_status']))throw new DomainException('Only an assigned, active service request can be started by admin while the staff portal is disabled.');
            $status='in_progress';
        }elseif($action==='resolve'){$status='resolved';}
        elseif($action==='reject'){$status='rejected';}
        elseif($action==='reopen'){
            if(!glOpCanRequest($r['request_type'],$r['booking_status']))throw new DomainException('This booking is no longer eligible for this service.');
            $q=$pdo->prepare("SELECT COUNT(*) FROM gl_guest_requests WHERE booking_id=? AND request_type=? AND id<>? AND status IN ('pending','assigned','in_progress')");
            $q->execute([$r['booking_id'],$r['request_type'],$id]);if($q->fetchColumn())throw new DomainException('Another open request of this type already exists.');
            $status='pending';$assigned=null;
        }
        $pdo->prepare('UPDATE gl_guest_requests SET status=?,assigned_staff_id=?,priority=?,public_note=?,updated_at=UTC_TIMESTAMP(),resolved_at=IF(? IN (\'resolved\',\'rejected\'),UTC_TIMESTAMP(),NULL) WHERE id=?')
        ->execute([$status,$assigned,$priority,$note!==''?$note:$r['public_note'],$status,$id]);
        glOpEvent($pdo,$id,'admin',$adminId,$status,$note);
        audit($adminId,(int)$r['booking_id'],'guest_request_'.$action,'Request #'.$id.($action==='assign'?'; staff #'.$assignee:''));
    });
}
function glOpStaffUpdate(PDO $pdo,array $staff,int $id,string $action,mixed $note): void {
    if(!in_array($action,['start','finish'],true))throw new DomainException('Invalid work action.');
    $note=glOpText($note,$action==='finish');
    glOpTx($pdo,function()use($pdo,$staff,$id,$action,$note){
        glOpStaffLock($pdo,$staff);$sid=(int)$staff['id'];
        $q=$pdo->prepare('SELECT gr.*,b.status AS booking_status FROM gl_guest_requests gr JOIN hms_bookings b ON b.id=gr.booking_id WHERE gr.id=? FOR UPDATE');$q->execute([$id]);$r=$q->fetch();
        if(!$r||(int)$r['assigned_staff_id']!==$sid||$r['request_type']==='complaint'||$r['status']!==($action==='start'?'assigned':'in_progress'))throw new DomainException('This work is not assigned to you or its status has changed.');
        if(!glOpEligible($r['request_type'],$r['booking_status']))throw new DomainException('The guest has left. Ask admin to review this request.');
        $q=$pdo->prepare("SELECT COUNT(*) FROM gl_staff_leave_requests WHERE staff_id=? AND status='approved' AND start_date<=? AND end_date>=?");
        $q->execute([$sid,glOpToday(),glOpToday()]);if($q->fetchColumn())throw new DomainException('You are on approved leave. Ask admin to reassign this work.');
        $status=$action==='start'?'in_progress':'resolved';
        $pdo->prepare('UPDATE gl_guest_requests SET status=?,public_note=?,updated_at=UTC_TIMESTAMP(),resolved_at=IF(?=\'resolved\',UTC_TIMESTAMP(),NULL) WHERE id=?')->execute([$status,$note!==''?$note:$r['public_note'],$status,$id]);
        glOpEvent($pdo,$id,'staff',$sid,$status,$note);
    });
}
function glOpError(Throwable $e): string {
    if($e instanceof DomainException)return $e->getMessage();
    error_log('Hotel operations: '.$e->getMessage());
    return 'Hotel operations are unavailable. Ask admin to run the database setup and try again.';
}
function glOpMetrics(PDO $pdo): array {
    return [
        'leave'=>(int)$pdo->query("SELECT COUNT(*) FROM gl_staff_leave_requests WHERE status='pending'")->fetchColumn(),
        'complaints'=>(int)$pdo->query("SELECT COUNT(*) FROM gl_guest_requests WHERE request_type='complaint' AND status IN ('pending','in_progress')")->fetchColumn(),
        'services'=>(int)$pdo->query("SELECT COUNT(*) FROM gl_guest_requests WHERE request_type<>'complaint' AND status IN ('pending','assigned','in_progress')")->fetchColumn(),
        'housekeeping'=>(int)$pdo->query("SELECT COUNT(*) FROM gl_guest_requests WHERE request_type='room_cleaning' AND status IN ('pending','assigned','in_progress')")->fetchColumn()
    ];
}
