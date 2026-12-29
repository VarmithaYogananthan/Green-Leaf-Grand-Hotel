<?php
declare(strict_types=1);
require_once __DIR__.'/config.php';
require_once __DIR__.'/greenleaf_operations.php';
require_once __DIR__.'/greenleaf_manager.php';
$staff=glRequireStaff($pdo);$id=(int)$staff['id'];$sample=glIsSampleStaff((string)$staff['staff_code']);
$views=['overview'=>'Overview','shifts'=>'My shifts','attendance'=>'My attendance','salary'=>'My salary','profile'=>'My profile'];
$view=is_string($_GET['view']??null)&&isset($views[$_GET['view']])?$_GET['view']:'overview';
$error='';$open=null;$todayRecord=null;$shifts=[];$attendance=[];$payments=[];$profile=[];$departments=[];$salaryRow=null;
try{$month=glMonth($_GET['month']??null);}catch(DomainException $e){$month=glMonth();$error=$e->getMessage();}
if($_SERVER['REQUEST_METHOD']==='POST'){
    verifyCsrf();
    try{
        $action=is_string($_POST['action']??null)?$_POST['action']:'';
        glStaffClock($pdo,$staff,$action);
        flash($action==='check_in'?'Check-in recorded.':'Check-out recorded.','success');
        redirect((defined('GL_SHARED_DASHBOARD')?'dashboard.php':'staff_dashboard.php').'?view=attendance');
    }catch(Throwable $e){
        if(!($e instanceof DomainException))error_log('Staff clock: '.$e->getMessage());
        $error=$e instanceof DomainException?$e->getMessage():'Could not record attendance. Contact your administrator.';
        $view='attendance';
    }
}
$date=new DateTimeImmutable('now',new DateTimeZone('Asia/Colombo'));
$day=$date->format('Y-m-d');
try{
    if(in_array($view,['overview','profile'],true)){
        $q=$pdo->prepare('SELECT service_name FROM hms_staff_services WHERE staff_id=? ORDER BY service_name');$q->execute([$id]);$departments=$q->fetchAll(PDO::FETCH_COLUMN);
    }
    if(in_array($view,['overview','shifts','profile'],true)){
        $q=$pdo->prepare('SELECT monthly_salary,start_time,end_time FROM gl_staff_profiles WHERE staff_id=?');$q->execute([$id]);$profile=$q->fetch()?:[];
    }
    if(in_array($view,['overview','shifts'],true)){
        $end=$view==='overview'?$date->modify('+1 day'):$date->modify('+14 days');
        $q=$pdo->prepare('SELECT service_name,starts_at,ends_at,shift_status,work_description FROM hms_staff_shifts WHERE staff_id=? AND ends_at>? AND starts_at<? ORDER BY starts_at LIMIT 100');
        $q->execute([$id,$day.' 00:00:00',$end->format('Y-m-d').' 00:00:00']);$shifts=$q->fetchAll();
    }
    if(in_array($view,['overview','attendance'],true)){
        $q=$pdo->prepare('SELECT * FROM gl_staff_attendance WHERE staff_id=? AND left_at IS NULL ORDER BY arrived_at DESC LIMIT 1');$q->execute([$id]);$open=$q->fetch()?:null;
        $q=$pdo->prepare('SELECT * FROM gl_staff_attendance WHERE staff_id=? AND work_date=?');$q->execute([$id,$day]);$todayRecord=$q->fetch()?:null;
        if($view==='attendance'){
            $q=$pdo->prepare('SELECT * FROM gl_staff_attendance WHERE staff_id=? AND work_date>=? AND work_date<? ORDER BY work_date DESC');
            $q->execute([$id,$month.'-01',(new DateTimeImmutable($month.'-01'))->modify('+1 month')->format('Y-m-d')]);$attendance=$q->fetchAll();
        }
    }
    if(in_array($view,['overview','salary'],true)){
        $salaryRow=glPayrollRows($pdo,$month,$id)[0]??null;
        if($view==='salary')$payments=glSalaryPayments($pdo,$month,$id);
    }
}catch(Throwable $e){error_log('Staff dashboard: '.$e->getMessage());$error='Some staff data is unavailable. Contact your administrator.';}
$salary=glCents((string)($salaryRow['monthly_salary']??'0'));
$paid=glCents((string)($salaryRow['actual_paid']??'0'));
$demoSalary=glCents((string)($salaryRow['demo_salary']??'0'));
$demoPaid=glCents((string)($salaryRow['demo_paid']??'0'));
$opLeave=$opWork=null;
if($view==='overview'){
    try{
        $q=$pdo->prepare("SELECT COUNT(*) FROM gl_staff_leave_requests WHERE staff_id=? AND status='pending'");$q->execute([$id]);$opLeave=(int)$q->fetchColumn();
        $q=$pdo->prepare("SELECT COUNT(*) FROM gl_guest_requests WHERE assigned_staff_id=? AND status IN ('assigned','in_progress')");$q->execute([$id]);$opWork=(int)$q->fetchColumn();
    }catch(Throwable $e){error_log('Staff operations overview: '.$e->getMessage());}
}
$clockStatus=$open?'Checked in':($todayRecord?'Completed today':'Not checked in');
glStaffPortalHeader('My dashboard',true);
?>
<div class="staff-layout">
    <aside class="staff-nav"><strong>Staff portal</strong><nav aria-label="Staff sections">
        <?php foreach($views as $key=>$label):?><a href="dashboard.php?view=<?=h($key)?>"<?=$view===$key?' aria-current="page"':''?>><?=h($label)?></a><?php endforeach;?>
        <a href="staff_operations.php?view=leave">My leave</a><a href="staff_operations.php?view=work">My work</a>
    </nav></aside>
    <div class="staff-main">
        <h1><?=h($views[$view])?></h1>
        <p><?=h($staff['full_name'].' · '.$staff['staff_code'].' · '.$staff['job_title'])?><?=$sample?' · Sample staff':''?></p>
        <?php if($error):?><p class="alert error" role="alert"><?=h($error)?></p><?php endif;?>
        <?php if($view==='overview'):?>
            <div class="staff-metrics">
                <div class="staff-metric"><small>Today · Sri Lanka</small><strong><?=h($date->format('d M Y'))?></strong></div>
                <div class="staff-metric"><small>Attendance</small><strong><?=h($clockStatus)?></strong></div>
                <div class="staff-metric"><small>Scheduled working hours</small><strong><?=h(glHours($profile['start_time']??null,$profile['end_time']??null))?></strong></div>
                <div class="staff-metric"><small><?=$sample?'Demo salary remaining':'Actual salary remaining'?> · <?=h($month)?></small><strong><?=glSignedMoney(max(0,$sample?$demoSalary-$demoPaid:$salary-$paid))?></strong></div>
            </div>
            <section class="panel"><h2>Leave &amp; work requests</h2><div class="staff-metrics"><a class="staff-metric" href="staff_operations.php?view=leave"><small>Pending leave applications</small><strong><?=h((string)($opLeave??'—'))?></strong></a><a class="staff-metric" href="staff_operations.php?view=work"><small>Open assigned jobs</small><strong><?=h((string)($opWork??'—'))?></strong></a></div></section>
            <section class="panel"><h2>Today's shifts</h2>
                <?php if(!$shifts):?><p>No shifts specifically assigned for today. Your default schedule is <?=h(substr((string)($profile['start_time']??'—'),0,5).' – '.substr((string)($profile['end_time']??'—'),0,5))?>.</p>
                <?php else:?><div class="table-scroll"><table><thead><tr><th>Department</th><th>Starts</th><th>Ends</th><th>Status</th></tr></thead><tbody><?php foreach($shifts as $shift):?><tr><td><?=h(ucwords(str_replace('_',' ',$shift['service_name'])))?></td><td><?=h($shift['starts_at'])?></td><td><?=h($shift['ends_at'])?></td><td><?=h($shift['shift_status'])?></td></tr><?php endforeach;?></tbody></table></div><?php endif;?>
                <p><a href="dashboard.php?view=shifts">View all upcoming shifts</a></p>
            </section>
        <?php endif;?>
        <?php if(in_array($view,['overview','attendance'],true)):?>
            <section class="panel staff-clock"><h2>Attendance clock</h2>
                <p><strong><?=h($clockStatus)?></strong> · <?=h($date->format('d M Y, H:i'))?> Sri Lanka time</p>
                <?php if($open):?><p>Arrived: <?=h($open['arrived_at'])?></p><?php endif;?>
                <?php if($open || !$todayRecord):?>
                    <form method="post" action="dashboard.php?view=attendance"><?=csrfInput()?>
                        <input type="hidden" name="action" value="<?=$open?'check_out':'check_in'?>">
                        <button><?=$open?'Check out now':'Check in now'?></button>
                    </form>
                <?php else:?><p>Arrival: <?=h($todayRecord['arrived_at'])?> · Departure: <?=h($todayRecord['left_at']??'Not recorded')?></p><?php endif;?>
                <p class="small">Server time is used. Attendance is self-reported; an administrator can review and correct it. One attendance record per arrival date. Overnight check-out is supported within 24 hours.</p>
            </section>
        <?php endif;?>
        <?php if($view==='shifts'):?>
            <section class="panel"><h2>Default schedule</h2><p><?=h(substr((string)($profile['start_time']??'—'),0,5).' – '.substr((string)($profile['end_time']??'—'),0,5))?> · <?=h(glHours($profile['start_time']??null,$profile['end_time']??null))?></p></section>
            <section class="panel"><h2>Upcoming shifts · next 14 days</h2>
                <?php if(!$shifts):?><p>No scheduled shifts in this period.</p><?php else:?><div class="table-scroll"><table><thead><tr><th>Department</th><th>Starts</th><th>Ends</th><th>Duty</th><th>Status</th></tr></thead><tbody><?php foreach($shifts as $shift):?><tr><td><?=h(ucwords(str_replace('_',' ',$shift['service_name'])))?></td><td><?=h($shift['starts_at'])?></td><td><?=h($shift['ends_at'])?></td><td><?=h($shift['work_description'])?></td><td><?=h($shift['shift_status'])?></td></tr><?php endforeach;?></tbody></table></div><?php endif;?>
                <p class="small">All shift times are Sri Lanka local time.</p>
            </section>
        <?php endif;?>
        <?php if(in_array($view,['attendance','salary'],true)):?>
            <form class="staff-month" method="get"><input type="hidden" name="view" value="<?=h($view)?>"><label>Month<input type="month" name="month" required value="<?=h($month)?>"></label><button>View month</button></form>
        <?php endif;?>
        <?php if($view==='attendance'):?>
            <section class="panel"><h2>Attendance history</h2>
                <?php if(!$attendance):?><p>No attendance recorded for this month.</p><?php else:?><div class="table-scroll"><table><thead><tr><th>Work date</th><th>Arrival</th><th>Departure</th><th>Hours</th><th>Last recorded by</th></tr></thead><tbody><?php foreach($attendance as $a):$mins=$a['left_at']?max(0,(int)((strtotime($a['left_at'])-strtotime($a['arrived_at']))/60)):0;?><tr><td><?=h($a['work_date'])?></td><td><?=h($a['arrived_at'])?></td><td><?=h($a['left_at']??'Still checked in')?></td><td><?=$a['left_at']?intdiv($mins,60).'h '.($mins%60).'m':'—'?></td><td><?=(int)$a['recorded_by']===0?'Self':'Administrator'?></td></tr><?php endforeach;?></tbody></table></div><?php endif;?>
            </section>
        <?php endif;?>
        <?php if($view==='salary'):?>
            <?php if(!$sample):?><section class="panel"><h2>Actual salary · <?=h($month)?></h2><div class="staff-metrics"><div class="staff-metric"><small>Monthly salary</small><strong><?=glSignedMoney($salary)?></strong></div><div class="staff-metric"><small>Paid</small><strong><?=glSignedMoney($paid)?></strong></div><div class="staff-metric"><small>Remaining</small><strong><?=glSignedMoney(max(0,$salary-$paid))?></strong></div></div></section><?php endif;?>
            <?php if($sample || $demoPaid || glDemoPayrollEnabled()):?><section class="panel"><h2>Demo salary · <?=h($month)?></h2><div class="staff-metrics"><div class="staff-metric"><small>Demo salary</small><strong><?=glSignedMoney($demoSalary)?></strong></div><div class="staff-metric"><small>Demo paid</small><strong><?=glSignedMoney($demoPaid)?></strong></div><div class="staff-metric"><small>Demo remaining</small><strong><?=glSignedMoney(max(0,$demoSalary-$demoPaid))?></strong></div></div><p class="small">Simulated payments only. No real money transferred.</p></section><?php endif;?>
            <section class="panel"><h2>My salary payment history</h2>
                <?php if(!$payments):?><p>No payments recorded for this month.</p><?php else:?><div class="table-scroll"><table><thead><tr><th>Date</th><th>Type</th><th>Method</th><th>Amount</th><th>Receipt reference</th></tr></thead><tbody><?php foreach($payments as $payment):?><tr><td><?=h(hotelLocalTime($payment['paid_at']))?></td><td><?=$payment['mode']==='demo'?'Demo only':'Actual recorded'?></td><td><?=h(ucwords(str_replace('_',' ',$payment['method'])))?></td><td><?=money($payment['amount'])?></td><td><?=h($payment['receipt_reference'])?></td></tr><?php endforeach;?></tbody></table></div><?php endif;?>
                <p class="small">Only an administrator can record salary payouts. Ask your administrator if something is incorrect.</p>
            </section>
        <?php endif;?>
        <?php if($view==='profile'):?>
            <section class="panel"><h2>My staff information</h2><dl class="staff-profile">
                <?php foreach(['Staff ID'=>$staff['staff_code'],'Full name'=>$staff['full_name'],'Job title'=>$staff['job_title'],'Departments'=>implode(', ',array_map(fn($d)=>ucwords(str_replace('_',' ',$d)),$departments)),'Phone'=>$staff['phone'],'Email'=>$staff['email'],'Status'=>$staff['employment_status'],'Working hours'=>glHours($profile['start_time']??null,$profile['end_time']??null)] as $key=>$value):?><div><dt><?=h($key)?></dt><dd><?=h((string)($value?:'Not provided'))?></dd></div><?php endforeach;?>
            </dl><p class="small">Your administrator manages profile details, schedules and salary.</p><a class="btn" href="staff_password.php">Change password</a></section>
        <?php endif;?>
    </div>
</div>
<?php uiFooter();?>
