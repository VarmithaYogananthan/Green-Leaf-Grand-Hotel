<?php
declare(strict_types=1);
require __DIR__.'/config.php';
require_once __DIR__.'/greenleaf_staff_portal.php';
glStaffHeaders();
if(glStaffCurrent($pdo))redirect('staff_dashboard.php');
$error='';$code='';$hotelUser=guest();
if($_SERVER['REQUEST_METHOD']==='POST'){
    verifyCsrf();
    $code=is_string($_POST['staff_code']??null)?trim($_POST['staff_code']):'';
    $password=is_string($_POST['password']??null)?$_POST['password']:'';
    if($hotelUser){
        $error='Log out of your hotel admin or guest account before signing in as staff.';
    }elseif((int)($_SESSION['gl_staff_block_until']??0)>time()){
        $error='Too many attempts. Try again in 15 minutes.';
    }else{
        if(isset($_SESSION['gl_staff_block_until']))unset($_SESSION['gl_staff_block_until'],$_SESSION['gl_staff_attempts']);
        $authenticated=null;
        try{
            if(preg_match('/^[A-Za-z0-9-]{2,20}$/D',$code) && strlen($password)>0 && strlen($password)<=72 && !str_contains($password,"\0")){
                $authenticated=glStaffAuthenticate($pdo,$code,$password);
            }
            if($authenticated){
                glStaffStartSession($authenticated['id'],$authenticated['key']);
                redirect($authenticated['must_change']?'staff_password.php':'staff_dashboard.php');
            }
            $_SESSION['gl_staff_attempts']=(int)($_SESSION['gl_staff_attempts']??0)+1;
            if($_SESSION['gl_staff_attempts']>=5)$_SESSION['gl_staff_block_until']=time()+900;
            $error='Invalid staff ID or password, or access is temporarily unavailable.';
        }catch(Throwable $e){
            error_log('Staff login: '.$e->getMessage());
            $error='Staff login is unavailable. Contact your administrator.';
        }
    }
}
glStaffPortalHeader('Staff login');
?>
<section class="panel staff-auth">
    <h1>Staff login</h1>
    <p class="small">Use the staff ID and temporary or personal password provided by your hotel administrator.</p>
    <?php if($error):?><p class="alert error" role="alert"><?=h($error)?></p><?php endif;?>
    <?php if($hotelUser):?>
        <p>You are signed in to another hotel account. Log out first or use a private browser window.</p>
        <form method="post" action="logout.php"><?=csrfInput()?><button>Log out of current account</button></form>
    <?php else:?>
        <form method="post" action="staff_login.php">
            <?=csrfInput()?>
            <label>Staff ID<input name="staff_code" required maxlength="20" autocomplete="username" placeholder="GL-SAMPLE-001" value="<?=h(substr($code,0,20))?>"></label>
            <label>Password<input type="password" name="password" required maxlength="72" autocomplete="current-password"></label>
            <button type="submit">Sign in</button>
        </form>
        <p class="small">Forgot your password? Ask your administrator to reset staff access.</p>
    <?php endif;?>
</section>
<?php uiFooter();?>
