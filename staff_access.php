<?php
declare(strict_types=1);
require __DIR__.'/config.php';
$admin=requireAdmin();
require_once __DIR__.'/greenleaf_staff_portal.php';
glStaffHeaders();
$id=max(0,(int)($_GET['staff_id']??0));$staff=null;$account=null;$error='';$temporary=null;
try{
    $q=$pdo->prepare('SELECT id,staff_code,full_name,job_title,employment_status FROM hms_staff WHERE id=?');
    $q->execute([$id]);$staff=$q->fetch();
    if(!$staff)throw new DomainException('Select a staff member from Staff details.');
    if($_SERVER['REQUEST_METHOD']==='POST'){
        verifyCsrf();
        $action=$_POST['action']??'';
        if($action==='enable')$temporary=glStaffAccessReset($pdo,$id,(int)$admin['id']);
        elseif($action==='disable'){
            glStaffAccessDisable($pdo,$id,(int)$admin['id']);
            flash('Staff login disabled. Existing staff sessions are revoked.','success');
            redirect('staff_access.php?staff_id='.$id);
        }else throw new DomainException('Unknown access action.');
    }
    $q=$pdo->prepare('SELECT enabled,must_change_password,updated_at FROM gl_staff_accounts WHERE staff_id=?');
    $q->execute([$id]);$account=$q->fetch();
}catch(Throwable $e){
    if(!($e instanceof DomainException))error_log('Staff access: '.$e->getMessage());
    $error=$e instanceof DomainException?$e->getMessage():'Staff login table is unavailable. Run greenleaf_setup_admin_pro.php.';
}
uiHeader('Manage staff login');
$glAdminPage='staff-details';require __DIR__.'/greenleaf_admin_shell.php';
?>
<p><a href="greenleaf_staff_details.php">← Staff directory</a></p>
<h1>Manage staff login</h1>
<?php if($error):?><p class="alert error" role="alert"><?=h($error)?></p><?php endif;?>
<?php if($staff):?>
<section class="panel">
    <h2><?=h($staff['full_name'])?></h2>
    <p><?=h($staff['staff_code'].' · '.$staff['job_title'])?></p>
    <p>Login status: <strong><?=$account&&$account['enabled']?'Enabled':'Not enabled'?></strong><?=$account&&$account['enabled']&&$account['must_change_password']?' · Temporary password pending':''?></p>
    <?php if($temporary!==null):?>
        <div class="alert success">
            <strong>Temporary password created. Copy it now; it will not be shown again.</strong>
            <p>Staff ID: <strong><?=h($staff['staff_code'])?></strong></p>
            <label>Temporary password<input readonly autocomplete="off" value="<?=h($temporary)?>"></label>
            <p class="small">Share privately with this staff member. They must change their password at first sign-in. Previous staff sessions have been revoked.</p>
        </div>
    <?php endif;?>
    <?php if($staff['employment_status']==='active'):?>
        <form method="post" action="staff_access.php?staff_id=<?=$id?>" onsubmit="return confirm('Generate a new temporary password and revoke any previous staff sessions?')"><?=csrfInput()?><input type="hidden" name="action" value="enable"><button><?=$account&&$account['enabled']?'Reset staff password':'Enable staff login'?></button></form>
    <?php endif;?>
    <?php if($account&&$account['enabled']):?>
        <form method="post" action="staff_access.php?staff_id=<?=$id?>" onsubmit="return confirm('Disable this staff member’s login?')"><?=csrfInput()?><input type="hidden" name="action" value="disable"><button class="muted">Disable staff login</button></form>
    <?php endif;?>
    <p><a href="staff_login.php" target="_blank" rel="noopener">Open staff login</a> · Use a private browser window to test while remaining signed in as admin.</p>
</section>
<?php endif;?>
</div></div><script src="greenleaf_admin_tools.js?v=2" defer></script>
<?php uiFooter();?>
