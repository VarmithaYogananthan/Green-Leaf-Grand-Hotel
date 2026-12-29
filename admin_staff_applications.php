<?php
declare(strict_types=1);
const GL_ADMIN_SESSION=true;
require __DIR__.'/config.php';
$admin=requireAdmin();require_once __DIR__.'/greenleaf_staff_applications.php';
$error='';$rows=[];$counts=[];$filter=is_string($_GET['status']??null)?$_GET['status']:'pending';
if(!in_array($filter,['pending','approved','rejected','all'],true))$filter='pending';
$search=is_string($_GET['q']??null)?trim(substr($_GET['q'],0,120)):'';
if($_SERVER['REQUEST_METHOD']==='POST'){
    verifyCsrf();
    try{
        $id=(int)($_POST['id']??0);$action=$_POST['action']??'';
        if(!is_string($action))throw new DomainException('Invalid action.');
        glDecideStaffApplication($pdo,(int)$admin['id'],$id,$action,$_POST);
        flash($action==='approve'?'Staff access approved. The applicant can sign in using their email and chosen password.':'Application rejected. No login was created.','success');
        redirect('admin_staff_applications.php?status=all');
    }catch(Throwable $e){if(!$e instanceof DomainException)error_log('Staff application decision: '.$e->getMessage());$error=$e instanceof DomainException?$e->getMessage():'Unable to save this application decision. Check database setup or duplicate details.';}
}
try{
    $counts=$pdo->query('SELECT status,COUNT(*) AS count FROM gl_staff_applications GROUP BY status')->fetchAll(PDO::FETCH_KEY_PAIR);
    $where=[];$params=[];
    if($filter!=='all'){$where[]='a.status=?';$params[]=$filter;}
    if($search!==''){$where[]="CONCAT_WS(' ',a.full_name,a.email,a.phone,a.requested_role,a.requested_department,a.id) LIKE ?";$params[]='%'.$search.'%';}
    $q=$pdo->prepare("SELECT a.id,a.full_name,a.email,a.phone,a.requested_role,a.requested_department,a.status,a.staff_id,a.decision_note,a.created_at,a.decided_at,s.staff_code FROM gl_staff_applications a LEFT JOIN hms_staff s ON s.id=a.staff_id".($where?' WHERE '.implode(' AND ',$where):'').' ORDER BY a.id DESC LIMIT 100');
    $q->execute($params);$rows=$q->fetchAll();
}catch(Throwable $e){error_log('Staff application list: '.$e->getMessage());$error=$error?:'Staff applications table is not ready. Run greenleaf_setup_admin_pro.php.';}
uiHeader('Staff registration approvals');$glAdminPage='staff-applications';require __DIR__.'/greenleaf_admin_shell.php';
?>
<div class="desk-heading"><div><h1>Staff registration approvals</h1><p>Verify applicant employment and email ownership before enabling staff access.</p></div><a class="btn muted" href="greenleaf_staff_details.php">Staff directory</a></div>
<?php if($error):?><p class="alert error" role="alert"><?=h($error)?></p><?php endif;?>
<div class="gl-metrics"><?php foreach(['pending','approved','rejected'] as $state):?><a class="gl-metric" href="?status=<?=h($state)?>"><small><?=h(ucfirst($state))?></small><strong><?=(int)($counts[$state]??0)?></strong></a><?php endforeach;?></div>
<form method="get" class="panel fields"><label>Status<select name="status"><?php foreach(['pending','approved','rejected','all'] as $s):?><option <?=$s===$filter?'selected':''?> value="<?=h($s)?>"><?=h(ucfirst($s))?></option><?php endforeach;?></select></label><label>Search<input type="search" name="q" value="<?=h($search)?>" placeholder="Name, email, job, department"></label><button>Search</button></form>
<?php if(!$rows):?><p class="panel">No matching staff applications.</p><?php endif;?>
<?php foreach($rows as $r):?><section class="panel">
<div class="gl-overview-head"><h2><?=h($r['full_name'])?></h2><span class="tag"><?=h(ucfirst($r['status']))?></span></div>
<p><?=h($r['email'].' · '.$r['phone'])?></p><p>Requested: <?=h($r['requested_role'].' · '.$r['requested_department'])?> · <?=h(hotelLocalTime($r['created_at']))?></p>
<?php if($r['status']==='pending'):?>
<form method="post"><?=csrfInput()?><input type="hidden" name="id" value="<?=(int)$r['id']?>"><input type="hidden" name="action" value="approve">
<div class="fields"><label>Approved job title<input name="job_title" required maxlength="100" value="<?=h($r['requested_role'])?>"></label><label>Approved department<select name="department" required><?php foreach(glStaffDepartments() as $d):?><option value="<?=h($d)?>" <?=$r['requested_department']===$d?'selected':''?>><?=h(ucwords(str_replace('_',' ',$d)))?></option><?php endforeach;?></select></label>
<label>Monthly salary (LKR)<input type="number" name="salary" min="0" step=".01" value="0.00" required></label><label>Scheduled arrival<input type="time" name="start_time"></label><label>Scheduled finish<input type="time" name="end_time"></label></div>
<label><input type="checkbox" name="verified" value="yes" required> I verified this person's employment, identity and email ownership independently.</label><button>Approve staff access</button></form>
<form method="post"><?=csrfInput()?><input type="hidden" name="id" value="<?=(int)$r['id']?>"><input type="hidden" name="action" value="reject"><label>Rejection reason<input name="note" required maxlength="500"></label><button class="muted">Reject application</button></form>
<?php elseif($r['staff_id']):?><p>Staff ID: <?=h((string)$r['staff_code'])?> · <a href="greenleaf_staff_details.php?edit=<?=(int)$r['staff_id']?>#staff-form">Staff profile</a> · <a href="staff_access.php?staff_id=<?=(int)$r['staff_id']?>">Manage login</a></p><?php endif;?>
<?php if($r['decision_note']):?><p>Decision note: <?=h($r['decision_note'])?></p><?php endif;?>
</section><?php endforeach;?>
</div></div><script src="greenleaf_admin_tools.js?v=2" defer></script><?php uiFooter();?>
