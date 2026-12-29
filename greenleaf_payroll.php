<?php
declare(strict_types=1);
const GL_ADMIN_SESSION = true;
require __DIR__.'/config.php';$admin=requireAdmin();require_once __DIR__.'/greenleaf_hr.php';
$error='';$staff=[];$selected=null;$profile=[];$attendance=[];$payRows=[];
try {
    $month=glMonth($_POST['month']??$_GET['month']??null);
    $staffId=max(0,(int)($_POST['staff_id']??$_GET['staff_id']??0));
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        verifyCsrf();$action=input('action',20);
        if(!$staffId)throw new DomainException('Choose a staff member.');
        if($action==='profile'){
            $salary=glCents($_POST['salary']??'');$start=glTime($_POST['start_time']??'');$end=glTime($_POST['end_time']??'');
            $pdo->beginTransaction();glStaffLock($pdo,$staffId);
            glSaveProfile($pdo,$staffId,$salary,$start,$end);
            audit((int)$admin['id'],null,'staff_pay_profile','staff '.$staffId);
            $pdo->commit();flash('Working hours and default monthly salary saved.','success');
            redirect('greenleaf_payroll.php?staff_id='.$staffId.'&month='.$month.'#profile');
        }
        if($action==='payment'){
            $mode=input('mode',12);$method=input('method',20);
            if($mode==='actual' && ($_POST['verified']??'')!=='yes')throw new DomainException('Confirm that the actual payout has already been completed externally.');
            glRecordSalary($pdo,$staffId,$month,glCents($_POST['amount']??''),$mode,$method,input('receipt',100),input('request_key',32),(int)$admin['id']);
            flash($mode==='demo'?'Demo card salary payment recorded. Real salary balance unchanged.':'Actual salary payout recorded. Outstanding salary and monthly income subtotal updated.','success');
            redirect('greenleaf_payroll.php?staff_id='.$staffId.'&month='.$month.'#pay');
        }
        if($action==='attendance'){
            $arrived=glLocalDateTime($_POST['arrived_at']??null);
            $left=($_POST['left_at']??'')!==''?glLocalDateTime($_POST['left_at']):null;
            if($left!==null && ($left<=$arrived || strtotime($left)-strtotime($arrived)>86400))throw new DomainException('Departure must follow arrival within 24 hours.');
            $day=substr($arrived,0,10);
            $pdo->beginTransaction();glStaffLock($pdo,$staffId);
            $pdo->prepare('INSERT INTO gl_staff_attendance(staff_id,work_date,arrived_at,left_at,recorded_by) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE arrived_at=VALUES(arrived_at),left_at=VALUES(left_at),recorded_by=VALUES(recorded_by)')->execute([$staffId,$day,$arrived,$left,(int)$admin['id']]);
            audit((int)$admin['id'],null,'staff_attendance','staff '.$staffId.' date '.$day);
            $pdo->commit();flash('Attendance saved.','success');redirect('greenleaf_payroll.php?staff_id='.$staffId.'&month='.$month.'#attendance');
        }
        throw new DomainException('Invalid operation.');
    }
} catch(Throwable $e){
    if($pdo->inTransaction())$pdo->rollBack();
    if(!$e instanceof DomainException)error_log('Payroll action: '.$e->getMessage());
    $error=$e instanceof DomainException?$e->getMessage():'Unable to complete the request. Verify the payroll database setup.';
}
$month=$month??glMonth();$staffId=$staffId??0;
try{
    $staff=$pdo->query('SELECT id,staff_code,full_name,job_title,employment_status FROM hms_staff ORDER BY full_name,id')->fetchAll();
    foreach($staff as $s)if((int)$s['id']===$staffId)$selected=$s;
    if(!$selected && $staff){$selected=$staff[0];$staffId=(int)$selected['id'];}
    if($selected){
        $q=$pdo->prepare('SELECT * FROM gl_staff_profiles WHERE staff_id=?');$q->execute([$staffId]);$profile=$q->fetch()?:[];
        $q=$pdo->prepare('SELECT * FROM gl_staff_attendance WHERE staff_id=? AND work_date>=? AND work_date<? ORDER BY work_date DESC');
        $q->execute([$staffId,$month.'-01',(new DateTimeImmutable($month.'-01'))->modify('+1 month')->format('Y-m-d')]);$attendance=$q->fetchAll();
    }
    $payRows=glPayrollRows($pdo,$month);
} catch(Throwable $e){error_log('Payroll page: '.$e->getMessage());$error=$error?:'Run the Admin Pro database setup first.';}
$payRow=null;foreach($payRows as $r)if((int)$r['id']===$staffId)$payRow=$r;
$salary=glCents((string)($payRow['monthly_salary']??$profile['monthly_salary']??'0'));
$paid=glCents((string)($payRow['actual_paid']??'0'));
$demoPaid=glCents((string)($payRow['demo_paid']??'0'));
$demoSalary=glCents((string)($payRow['demo_salary']??$profile['monthly_salary']??'0'));
$remaining=max(0,$salary-$paid);$demoRemaining=max(0,$demoSalary-$demoPaid);
$sample=$selected && glIsSampleStaff((string)$selected['staff_code']);
uiHeader('Staff payroll & attendance');
?>
<?php $glAdminPage='gl-payroll'; require __DIR__.'/greenleaf_admin_shell.php'; ?>
<p><a href="admin_dashboard.php?month=<?=h($month)?>#gl-payroll">← Admin dashboard / payroll</a> · <a href="staff_management.php">Shift roster</a> · <a href="greenleaf_admin_search.php">Search records</a></p>
<h1>Staff payroll &amp; attendance</h1>
<?php if($sample):?><p class="small">Sample staff — fictional profile for the local project. Only demo card payments are permitted; no actual salary payout can be recorded.</p><?php endif;?>
<?php if($error):?><p class="alert error"><?=h($error)?></p><?php endif;?>
<form class="panel gl-filter-row" method="get"><label>Staff member<select name="staff_id" required><?php foreach($staff as $s):?><option value="<?=(int)$s['id']?>" <?=$staffId===(int)$s['id']?'selected':''?>><?=h((string)$s['staff_code'].' · '.(string)$s['full_name'])?></option><?php endforeach;?></select></label><label>Month<input type="month" name="month" value="<?=h($month)?>" required></label><button>Open staff record</button></form>
<?php if($selected):?>
<section class="panel" id="profile"><h2><?=h((string)$selected['full_name'])?> · Salary &amp; working hours</h2>
<form method="post"><?=csrfInput()?><input type="hidden" name="action" value="profile"><input type="hidden" name="staff_id" value="<?=$staffId?>"><input type="hidden" name="month" value="<?=h($month)?>">
<div class="fields"><label>Default monthly salary (LKR)<input type="number" name="salary" min="0" max="9999999999.99" step=".01" value="<?=h((string)($profile['monthly_salary']??'0.00'))?>" required></label><label>Scheduled arrival<input type="time" name="start_time" value="<?=h(substr((string)($profile['start_time']??''),0,5))?>"></label><label>Scheduled finish<input type="time" name="end_time" value="<?=h(substr((string)($profile['end_time']??''),0,5))?>"></label></div>
<p class="small">Scheduled work: <?=h(glHours($profile['start_time']??null,$profile['end_time']??null))?>. Overnight shifts are supported. Breaks are not deducted automatically.</p>
<button>Save work hours &amp; salary</button></form></section>
<section class="panel" id="pay"><h2>Salary payment · <?=h($month)?></h2>
<div class="gl-metrics">
<?php if($sample):?>
<div class="gl-metric"><small>Sample monthly salary</small><strong><?=glSignedMoney($demoSalary)?></strong></div>
<div class="gl-metric"><small>Demo paid</small><strong><?=glSignedMoney($demoPaid)?></strong></div>
<div class="gl-metric"><small>Demo remaining</small><strong><?=glSignedMoney($demoRemaining)?></strong></div>
<?php else:?>
<div class="gl-metric"><small>Salary</small><strong><?=glSignedMoney($salary)?></strong></div><div class="gl-metric"><small>Actual paid</small><strong><?=glSignedMoney($paid)?></strong></div><div class="gl-metric"><small>Actual remaining</small><strong><?=glSignedMoney($remaining)?></strong></div><?php if(glDemoPayrollEnabled()||$demoPaid):?><div class="gl-metric"><small>Demo remaining (separate)</small><strong><?=glSignedMoney($demoRemaining)?></strong></div><?php endif;?>
<?php endif;?>
</div>
<?php if(!$sample):?>
<?php if($remaining>0 && $payRow):?>
<h3>Record actual payout</h3><p>Use this only after salary has been paid outside the hotel system. This form does not transfer money.</p>
<form method="post"><?=csrfInput()?><input type="hidden" name="action" value="payment"><input type="hidden" name="mode" value="actual"><input type="hidden" name="staff_id" value="<?=$staffId?>"><input type="hidden" name="month" value="<?=h($month)?>"><input type="hidden" name="request_key" value="<?=bin2hex(random_bytes(16))?>">
<div class="fields"><label>Payment method<select name="method"><option value="card">Card / external card payout</option><option value="bank_transfer">Bank transfer</option><option value="cash">Cash</option></select></label><label>Amount (LKR)<input name="amount" type="number" min=".01" max="<?=glDecimal($remaining)?>" step=".01" value="<?=glDecimal($remaining)?>" required></label><label>Verified receipt reference<input name="receipt" maxlength="100" minlength="3" required placeholder="Actual transaction / cash receipt ID"></label></div>
<label><input type="checkbox" name="verified" value="yes" required> I verified that this payout has actually been completed.</label><button>Record salary payment</button></form>
<?php else:?><p><?=$remaining===0?'No actual salary balance to pay for this month.':'Set an eligible staff salary before paying.'?></p><?php endif;?>
<?php endif;?>
<?php if(glDemoPayrollEnabled() && $demoRemaining>0 && $payRow):?>
<h3>Demo salary card payment</h3>
<p class="small">Local test only — no real transfer. No card number or CVV is collected.</p>
<form method="post"><?=csrfInput()?><input type="hidden" name="action" value="payment"><input type="hidden" name="mode" value="demo"><input type="hidden" name="method" value="card"><input type="hidden" name="staff_id" value="<?=$staffId?>"><input type="hidden" name="month" value="<?=h($month)?>"><input type="hidden" name="request_key" value="<?=bin2hex(random_bytes(16))?>">
<div class="fields"><label>Test card<input readonly value="DEMO •••• 4242"></label><label>Demo amount (LKR)<input type="number" name="amount" min=".01" max="<?=glDecimal($demoRemaining)?>" step=".01" value="<?=glDecimal($demoRemaining)?>" required></label></div><button>Pay with demo card</button></form>
<?php elseif($sample && glDemoPayrollEnabled()):?><p><?= $demoRemaining===0?'Demo salary fully paid for this month.':'Set a sample salary before paying.' ?></p>
<?php elseif($sample):?><p>Demo payments are only available on localhost.</p><?php endif;?>
</section>
<section class="panel gl-searchable" id="attendance"><h2><?=$sample?'Demo staff attendance':'Actual staff attendance'?></h2>
<p class="small">Enter Sri Lanka local time. Saving the same arrival date updates that day's attendance; it does not create a duplicate record. Self-reported staff clock entries appear here automatically and may be corrected by an administrator.</p>
<form method="post"><?=csrfInput()?><input type="hidden" name="action" value="attendance"><input type="hidden" name="staff_id" value="<?=$staffId?>"><input type="hidden" name="month" value="<?=h($month)?>">
<div class="fields"><label><?=$sample?'Demo arrival':'Actual arrival'?><input type="datetime-local" name="arrived_at" required></label><label><?=$sample?'Demo departure':'Actual departure (if finished)'?><input type="datetime-local" name="left_at"></label></div><button>Save attendance</button></form>
<?php if(!$attendance):?><p>No attendance for this month.</p><?php else:?>
<div class="table-scroll"><table><thead><tr><th>Date</th><th>Arrived</th><th>Left</th><th>Elapsed work time</th><th>Last recorded by</th></tr></thead><tbody><?php foreach($attendance as $a):$minutes=$a['left_at']?max(0,(int)((strtotime($a['left_at'])-strtotime($a['arrived_at']))/60)):0;?><tr><td><?=h((string)$a['work_date'])?></td><td><?=h((string)$a['arrived_at'])?></td><td><?=h((string)($a['left_at']??'Still at work / not recorded'))?></td><td><?=$a['left_at']?intdiv($minutes,60).'h '.($minutes%60).'m':'—'?></td><td><?=(int)$a['recorded_by']===0?'Staff (self-reported)':'Administrator'?></td></tr><?php endforeach;?></tbody></table></div>
<?php endif;?></section>
<?php else:?><p>No staff yet. <a href="greenleaf_staff_details.php#staff-form">Add staff</a>.</p><?php endif;?>
</div></div><script src="greenleaf_admin_tools.js?v=2" defer></script>
<?php uiFooter();?>
