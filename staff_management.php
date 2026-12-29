<?php
if(!defined('GL_MANAGER_ROUTE'))define('GL_ADMIN_SESSION',true);

require __DIR__.'/config.php';require_once __DIR__.'/greenleaf_manager.php';$admin=requireHotelOperator();$manager=$admin['role']==='manager';$error='';$shiftsPage=$manager?'manager_shifts.php':'staff_management.php';
require_once __DIR__.'/greenleaf_hr.php';
$departments=glStaffDepartments();
try {
 if($_SERVER['REQUEST_METHOD']==='POST'){
  verifyCsrf();$action=input('action',30);
  if($manager&&!in_array($action,['shift','assign'],true)){http_response_code(403);exit('Staff accounts and profiles require an administrator.');}
  if($action==='add_staff'){
   $code=input('staff_code',20);$name=input('full_name',150);$job=input('job_title',100);$email=input('email',190);$phone=input('phone',30);
   if(glIsSampleStaff($code))throw new DomainException('Sample staff IDs are reserved for the local sample roster.');
   if(!preg_match('/^[A-Za-z0-9-]{2,20}$/D',$code)||strlen($name)<2||strlen($job)<2||($email!==''&&!filter_var($email,FILTER_VALIDATE_EMAIL))) throw new DomainException('Check staff code, name, job and email.');
   $pdo->prepare('INSERT INTO hms_staff(staff_code,full_name,phone,email,job_title) VALUES(?,?,?,?,?)')->execute([$code,$name,$phone,$email?:null,$job]);
   audit((int)$admin['id'],null,'staff_added',$code);flash('Staff added.','success');redirect($shiftsPage);
  }
  if($action==='assign'){
   $id=(int)($_POST['staff_id']??0);$dep=input('service_name',30);
   if(!in_array($dep,$departments,true)) throw new DomainException('Invalid department.');
   $pdo->prepare('INSERT IGNORE INTO hms_staff_services(staff_id,service_name) VALUES(?,?)')->execute([$id,$dep]);
   audit((int)$admin['id'],null,'staff_assigned',(string)$id.' '.$dep);flash('Assignment saved.','success');redirect($shiftsPage);
  }
  if($action==='shift'){
   $id=(int)($_POST['staff_id']??0);$dep=input('service_name',30);$start=input('starts_at',16);$end=input('ends_at',16);$desc=input('work_description',255);
   if(!in_array($dep,$departments,true)||!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/',$start)||!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/',$end)||$end<=$start)throw new DomainException('Enter valid service and shift start/end.');
   $q=$pdo->prepare("SELECT COUNT(*) FROM hms_staff_shifts WHERE staff_id=? AND shift_status IN ('scheduled','on_duty') AND starts_at<? AND ends_at>?");$q->execute([$id,str_replace('T',' ',$end),str_replace('T',' ',$start)]);
   if((int)$q->fetchColumn()>0)throw new DomainException('This staff member already has an overlapping shift.');
   $pdo->prepare('INSERT INTO hms_staff_shifts(staff_id,service_name,starts_at,ends_at,work_description) VALUES(?,?,?,?,?)')->execute([$id,$dep,str_replace('T',' ',$start),str_replace('T',' ',$end),$desc]);
   audit((int)$admin['id'],null,'staff_shift',(string)$id.' '.$dep);flash('Shift scheduled.','success');redirect($shiftsPage);
  }
  throw new DomainException('Unknown action.');
 }
}catch(DomainException|PDOException $e){$error=$e instanceof DomainException?$e->getMessage():'Unable to save. Staff code/email might already exist or shift data is invalid.';}
$staff=$pdo->query('SELECT * FROM hms_staff ORDER BY id DESC')->fetchAll();
$shifts=$pdo->query('SELECT sh.*,s.full_name,s.staff_code FROM hms_staff_shifts sh JOIN hms_staff s ON s.id=sh.staff_id ORDER BY sh.starts_at DESC LIMIT 150')->fetchAll();
glOperatorHeader('Staff management',$admin);?>
<?php $glAdminPage='shifts'; require __DIR__.'/greenleaf_admin_shell.php'; ?>
<p><a href="<?=h(glOperatorHome($admin))?>">← Dashboard</a><?php if(!$manager):?> · <a href="greenleaf_payroll.php">Payroll &amp; attendance</a> · <a href="greenleaf_admin_search.php">Search all</a><?php endif;?></p>
<h1>Staff shifts &amp; assignments</h1><p>Personal details, shifts and attendance must not appear on public customer pages. Times below are local Sri Lanka times.</p>
<?php if($error):?><div class="alert error"><?=h($error)?></div><?php endif;?>
<?php if(!$manager):?><section class="panel"><h2>Add staff</h2><form method="post"><?=csrfInput()?><input type="hidden" name="action" value="add_staff"><div class="fields"><label>Staff code<input name="staff_code" required></label><label>Full name<input name="full_name" required></label><label>Job title<input name="job_title" required placeholder="Chef, Waiter, Pool attendant…"></label><label>Phone<input name="phone"></label><label>Email<input type="email" name="email"></label></div><button>Add staff</button></form></section><?php endif;?>
<section class="panel"><h2>Assign service / department</h2><form method="post"><?=csrfInput()?><input type="hidden" name="action" value="assign"><label>Staff<select name="staff_id" required><?php foreach($staff as $p):?><option value="<?=(int)$p['id']?>"><?=h($p['staff_code'].' — '.$p['full_name'])?></option><?php endforeach;?></select></label><label>Department<select name="service_name"><?php foreach($departments as $d):?><option value="<?=h($d)?>"><?=h(ucwords(str_replace('_',' ',$d)))?></option><?php endforeach;?></select></label><button>Assign</button></form></section>
<section class="panel"><h2>Schedule shift</h2><form method="post"><?=csrfInput()?><input type="hidden" name="action" value="shift"><label>Staff<select name="staff_id" required><?php foreach($staff as $p):?><option value="<?=(int)$p['id']?>"><?=h($p['full_name'])?></option><?php endforeach;?></select></label><label>Service<select name="service_name"><?php foreach($departments as $d):?><option value="<?=h($d)?>"><?=h(ucwords(str_replace('_',' ',$d)))?></option><?php endforeach;?></select></label><label>Starts (Sri Lanka)<input type="datetime-local" name="starts_at" required></label><label>Ends (Sri Lanka)<input type="datetime-local" name="ends_at" required></label><label>Work description<input name="work_description" maxlength="255"></label><button>Save shift</button></form></section>
<section class="panel gl-searchable"><h2>Staff</h2><div class="table-scroll"><table><tr><th>Code</th><th>Name</th><th>Job</th><?php if(!$manager):?><th>Contact</th><?php endif;?><th>Status</th></tr><?php foreach($staff as $p):?><tr><td><?=h($p['staff_code'])?></td><td><?=h($p['full_name'])?></td><td><?=h($p['job_title'])?></td><?php if(!$manager):?><td><?=h($p['phone'].' '.$p['email'])?></td><?php endif;?><td><?=h($p['employment_status'])?></td></tr><?php endforeach;?></table></div></section>
<section class="panel gl-searchable"><h2>Shift roster</h2><div class="table-scroll"><table><tr><th>Staff</th><th>Service</th><th>Start</th><th>End</th><th>Task</th><th>Status</th></tr><?php foreach($shifts as $sh):?><tr><td><?=h($sh['full_name'])?><?php if(glIsSampleStaff((string)$sh['staff_code'])):?> · DEMO<?php endif;?></td><td><?=h($sh['service_name'])?></td><td><?=h($sh['starts_at'])?></td><td><?=h($sh['ends_at'])?></td><td><?=h($sh['work_description'])?></td><td><?=h($sh['shift_status'])?></td></tr><?php endforeach;?></table></div></section></div></div><script src="greenleaf_admin_tools.js?v=2" defer></script><?php uiFooter();
