<?php
declare(strict_types=1);
const GL_ADMIN_SESSION = true;
require __DIR__.'/config.php';
$admin=requireAdmin();
require_once __DIR__.'/greenleaf_hr.php';
require_once __DIR__.'/greenleaf_sample_staff.php';
$departments=glStaffDepartments();
$error='';
$editing=(int)($_GET['edit']??0);
$values=['staff_code'=>'','full_name'=>'','job_title'=>'','phone'=>'','email'=>'','department'=>'','monthly_salary'=>'0.00','start_time'=>'','end_time'=>''];
try {
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        verifyCsrf();
        if (($_POST['action']??'')==='seed_staff_demo') {
            $r=glSeedStaffDemo($pdo,(int)$admin['id']);
            flash(array_sum($r)?'Demo data ready: '.$r['staff'].' new profiles, '.$r['shifts'].' duties, '.$r['attendance'].' attendance records, '.$r['leave'].' leave applications, '.$r['payments'].' simulated salary payouts. Existing data preserved.':'Demo details already exist for this month. No records changed.','success');
            redirect('admin_dashboard.php#staff-details');
        }
        if (($_POST['action']??'')==='seed_samples') {
            $added=glSeedSampleStaff($pdo,(int)$admin['id']);
            flash($added ? "$added sample staff added. Ready for local demo salary payments." : 'All 10 sample staff already exist. No records changed.','success');
            redirect('admin_dashboard.php#staff-details');
        }
        $editing=max(0,(int)($_POST['staff_id']??0));
        foreach (['staff_code'=>20,'full_name'=>150,'job_title'=>100,'phone'=>30,'email'=>190,'department'=>30] as $field=>$max) {
            $values[$field]=input($field,$max);
        }
        $values['monthly_salary']=is_string($_POST['monthly_salary']??null)?$_POST['monthly_salary']:'0';
        $values['start_time']=is_string($_POST['start_time']??null)?$_POST['start_time']:'';
        $values['end_time']=is_string($_POST['end_time']??null)?$_POST['end_time']:'';
        $salary=glCents($values['monthly_salary']);$start=glTime($values['start_time']);$end=glTime($values['end_time']);
        if (!preg_match('/^[A-Za-z0-9-]{2,20}$/D',$values['staff_code']) || strlen($values['full_name'])<2 || strlen($values['job_title'])<2) throw new DomainException('Enter a valid staff code, full name and job title.');
        if ($values['email']!=='' && !filter_var($values['email'],FILTER_VALIDATE_EMAIL)) throw new DomainException('Enter a valid email.');
        if ($values['phone']!=='' && !preg_match('/^[+0-9() -]{7,30}$/D',$values['phone'])) throw new DomainException('Enter a valid contact number.');
        if ($values['department']!=='' && !in_array($values['department'],$departments,true)) throw new DomainException('Select a valid department.');
        $pdo->beginTransaction();
        if ($editing) {
            $record=glStaffLock($pdo,$editing);
            if (glIsSampleStaff((string)$record['staff_code']) && strcasecmp((string)$record['staff_code'],$values['staff_code'])!==0) throw new DomainException('The sample staff ID cannot be changed. Add an actual staff profile separately.');
            if (!glIsSampleStaff((string)$record['staff_code']) && glIsSampleStaff($values['staff_code'])) throw new DomainException('Sample staff IDs are reserved for the local sample roster.');
            $q=$pdo->prepare('UPDATE hms_staff SET staff_code=?,full_name=?,job_title=?,phone=?,email=? WHERE id=?');
            $q->execute([$values['staff_code'],$values['full_name'],$values['job_title'],$values['phone'],$values['email']?:null,$editing]);
            $staffId=$editing;
        } else {
            if(glIsSampleStaff($values['staff_code']))throw new DomainException('Sample staff IDs are reserved for the local sample roster.');
            $q=$pdo->prepare('INSERT INTO hms_staff(staff_code,full_name,job_title,phone,email) VALUES(?,?,?,?,?)');
            $q->execute([$values['staff_code'],$values['full_name'],$values['job_title'],$values['phone'],$values['email']?:null]);
            $staffId=(int)$pdo->lastInsertId();
        }
        if ($values['department']!=='') {
            $q=$pdo->prepare('SELECT 1 FROM hms_staff_services WHERE staff_id=? AND service_name=?');
            $q->execute([$staffId,$values['department']]);
            if (!$q->fetchColumn()) $pdo->prepare('INSERT INTO hms_staff_services(staff_id,service_name) VALUES(?,?)')->execute([$staffId,$values['department']]);
        }
        glSaveProfile($pdo,$staffId,$salary,$start,$end);
        audit((int)$admin['id'],null,$editing?'staff_updated':'staff_added',$values['staff_code']);
        $pdo->commit();
        flash($editing?'Staff details updated.':'Staff member added.','success');
        if(glStaffPortalEnabled()&&($_POST['after_save']??'')==='login')redirect('staff_access.php?staff_id='.$staffId);
        redirect('admin_dashboard.php#staff-details');
    } elseif ($editing) {
        $q=$pdo->prepare('SELECT * FROM hms_staff WHERE id=?');
        $q->execute([$editing]);
        if (!($record=$q->fetch())) throw new DomainException('Staff member not found.');
        foreach (['staff_code','full_name','job_title','phone','email'] as $key) $values[$key]=(string)($record[$key]??'');
        $q=$pdo->prepare('SELECT * FROM gl_staff_profiles WHERE staff_id=?');$q->execute([$editing]);$hr=$q->fetch()?:[];
        $values['monthly_salary']=(string)($hr['monthly_salary']??'0.00');
        $values['start_time']=substr((string)($hr['start_time']??''),0,5);$values['end_time']=substr((string)($hr['end_time']??''),0,5);
    }
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    if (!$e instanceof DomainException) error_log('Staff details: '.$e->getMessage());
    $error=$e instanceof DomainException?$e->getMessage():'Unable to save staff. Check duplicate code/email and the staff database tables.';
}
$staff=[];
try {
    $staff=$pdo->query("SELECT s.*, hr.monthly_salary,hr.start_time,hr.end_time, (SELECT GROUP_CONCAT(ss.service_name ORDER BY ss.service_name SEPARATOR ', ') FROM hms_staff_services ss WHERE ss.staff_id=s.id) AS departments FROM hms_staff s LEFT JOIN gl_staff_profiles hr ON hr.staff_id=s.id ORDER BY s.full_name,s.id")->fetchAll();
} catch (PDOException $e) {
    error_log('Staff directory: '.$e->getMessage());
    $error=$error?:'Staff database tables are missing or inaccessible.';
}
uiHeader('Staff details');
?>
<?php $glAdminPage='staff-details'; require __DIR__.'/greenleaf_admin_shell.php'; ?>
<p><a href="admin_dashboard.php#staff-details">← Admin dashboard</a> · <a href="staff_management.php">Shift management</a> · <a href="greenleaf_payroll.php">Payroll</a> · <a href="greenleaf_admin_search.php">Search all</a></p>
<h1>Staff details</h1><p><a class="btn" href="admin_staff_applications.php">Staff registration approvals</a></p>
<?php if(glStaffPortalEnabled()&&glDemoPayrollEnabled()):?>
<form class="panel" method="post" action="staff_access.php"><?=csrfInput()?><input type="hidden" name="action" value="setup_demo_manager"><h2>Demo Manager account</h2><p>Set up the fictional Hotel Manager (GL-SAMPLE-001) and generate a one-time temporary password only if no login exists. Existing profile and password are preserved.</p><button>Set up demo Manager login</button></form>
<?php endif;?>

<?php if(glDemoPayrollEnabled()):?>
<form class="panel" method="post"><?=csrfInput()?><input type="hidden" name="action" value="seed_staff_demo"><h2>Staff demo data</h2><p>Populate up to 11 fictional staff with shifts, completed duties, attendance, leave examples and simulated salary payments. No actual payouts or bookings.</p><button>Add / complete staff demo details</button></form>
<?php endif;?>
<?php if ($error): ?><p class="alert error"><?=h($error)?></p><?php endif; ?>
<section id="staff-form" class="panel">
    <h2><?= $editing?'Edit staff member':'Add staff member' ?></h2>
    <form method="post" action="greenleaf_staff_details.php">
        <?=csrfInput()?>
        <input type="hidden" name="staff_id" value="<?=$editing?>">
        <div class="fields">
            <label>Staff ID<input required name="staff_code" maxlength="20" pattern="[A-Za-z0-9-]{2,20}" placeholder="STF-001" value="<?=h($values['staff_code'])?>"></label>
            <label>Full name<input required name="full_name" maxlength="150" value="<?=h($values['full_name'])?>"></label>
            <label>Job title<input required name="job_title" maxlength="100" placeholder="Receptionist" value="<?=h($values['job_title'])?>"></label>
            <label>Phone<input name="phone" type="tel" maxlength="30" value="<?=h($values['phone'])?>"></label>
            <label>Email<input name="email" type="email" maxlength="190" value="<?=h($values['email'])?>"></label>
            <label><?= $editing?'Add department assignment':'Department' ?><select name="department"><option value="">No new assignment</option><?php foreach ($departments as $d): ?><option value="<?=h($d)?>" <?=$values['department']===$d?'selected':''?>><?=h(ucwords(str_replace('_',' ',$d)))?></option><?php endforeach; ?></select></label>
            <label>Monthly salary (LKR)<input type="number" name="monthly_salary" min="0" max="9999999999.99" step=".01" value="<?=h($values['monthly_salary'])?>" required></label>
            <label>Scheduled arrival<input type="time" name="start_time" value="<?=h($values['start_time'])?>"></label>
            <label>Scheduled finish<input type="time" name="end_time" value="<?=h($values['end_time'])?>"></label>
        </div>
        <p class="small">Staff information is private and accessible only to administrators. Existing shift assignments remain unchanged.</p>
        <button><?= $editing?'Save changes':'Add staff' ?></button>
        <?php if(glStaffPortalEnabled()):?><button class="muted" name="after_save" value="login"><?= $editing?'Save &amp; manage login':'Add staff &amp; manage login' ?></button><?php endif;?>
        <?php if($editing): ?><a class="btn muted" href="greenleaf_staff_details.php#staff-form">Cancel edit</a><?php endif; ?>
    </form>
</section>
<section class="panel gl-searchable">
    <h2>Staff directory</h2>
    <?php if(!$staff): ?><p>No registered staff found.</p><?php else: ?>
    <div class="table-scroll"><table><thead><tr><th>Code</th><th>Name</th><th>Job</th><th>Departments</th><th>Phone</th><th>Email</th><th>Arrival / finish</th><th>Monthly salary</th><th>Status</th><th>Action</th></tr></thead>
        <tbody><?php foreach($staff as $s): ?><tr><td><?=h((string)$s['staff_code'])?></td><td><?=h((string)$s['full_name'])?><?php if(glIsSampleStaff((string)$s['staff_code'])):?><br><small>Sample staff</small><?php endif;?></td><td><?=h((string)$s['job_title'])?></td><td><?=h((string)($s['departments']??'Not assigned'))?></td><td><?=h((string)($s['phone']??''))?></td><td><?=h((string)($s['email']??''))?></td><td><?=h(substr((string)($s['start_time']??'—'),0,5).' → '.substr((string)($s['end_time']??'—'),0,5))?><br><?=h(glHours($s['start_time'],$s['end_time']))?></td><td><?=money($s['monthly_salary']??0)?></td><td><?=h((string)$s['employment_status'])?></td><td><a href="?edit=<?=(int)$s['id']?>#staff-form">Edit</a> · <a href="greenleaf_payroll.php?staff_id=<?=(int)$s['id']?>#pay">Payroll</a><?php if(glStaffPortalEnabled()):?> · <a href="staff_access.php?staff_id=<?=(int)$s['id']?>">Manage login</a><?php endif;?></td></tr><?php endforeach; ?></tbody>
    </table></div><?php endif; ?>
</section>
</div></div><script src="greenleaf_admin_tools.js?v=2" defer></script>
<?php uiFooter(); ?>
