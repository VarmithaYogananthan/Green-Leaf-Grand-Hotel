<?php
declare(strict_types=1);
require __DIR__.'/config.php';
require_once __DIR__.'/greenleaf_manager.php';
$staff=glRequireStaff($pdo,true);$error='';
if($_SERVER['REQUEST_METHOD']==='POST'){
    verifyCsrf();
    try{
        if((int)($_SESSION['gl_staff_password_block']??0)>time())throw new DomainException('Too many attempts. Sign out and try again later.');
        $current=$_POST['current']??null;$new=$_POST['new']??null;$repeat=$_POST['repeat']??null;
        if(!is_string($current)||!is_string($new)||!is_string($repeat)||$new!==$repeat)throw new DomainException('Passwords do not match.');
        $key=glStaffChangePassword($pdo,$staff,$current,$new);
        glStaffStartSession((int)$staff['id'],$key);
        flash('Password changed. Welcome to your staff dashboard.','success');
        redirect(glStaffLanding($pdo,(int)$staff['id']));
    }catch(Throwable $e){
        $_SESSION['gl_staff_password_attempts']=(int)($_SESSION['gl_staff_password_attempts']??0)+1;
        if($_SESSION['gl_staff_password_attempts']>=5){unset($_SESSION['gl_staff_auth']);redirect('staff_login.php');}
        if(!($e instanceof DomainException))error_log('Staff password: '.$e->getMessage());
        $error=$e instanceof DomainException?$e->getMessage():'Unable to update your password.';
    }
}
glStaffPortalHeader('Change staff password',true);
?>
<section class="panel staff-auth">
    <h1><?=$staff['must_change_password']?'Set your personal password':'Change password'?></h1>
    <p class="small">Use at least 12 characters (maximum 72 bytes). Never share your password.</p>
    <?php if($error):?><p class="alert error" role="alert"><?=h($error)?></p><?php endif;?>
    <form method="post"><?=csrfInput()?>
        <label>Current or temporary password<input required type="password" name="current" maxlength="72" autocomplete="current-password"></label>
        <label>New password<input required type="password" name="new" minlength="12" maxlength="72" autocomplete="new-password"></label>
        <label>Confirm new password<input required type="password" name="repeat" minlength="12" maxlength="72" autocomplete="new-password"></label>
        <button>Save password</button>
    </form>
</section>
<?php uiFooter();?>
