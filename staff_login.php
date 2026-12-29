<?php
declare(strict_types=1);
require __DIR__.'/config.php';
require_once __DIR__.'/greenleaf_manager.php';
glStaffHeaders();
if($current=glStaffCurrent($pdo))redirect($current['must_change_password']?'staff_password.php':glStaffLanding($pdo,(int)$current['id']));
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
            if((preg_match('/^[A-Za-z0-9-]{2,20}$/D',$code)||(strlen($code)<=190&&filter_var($code,FILTER_VALIDATE_EMAIL))) && strlen($password)>0 && strlen($password)<=72 && !str_contains($password,"\0")){
                $authenticated=glStaffAuthenticate($pdo,$code,$password);
            }
            if($authenticated){
                glStaffStartSession($authenticated['id'],$authenticated['key']);
                redirect($authenticated['must_change']?'staff_password.php':glStaffLanding($pdo,(int)$authenticated['id']));
            }
            $_SESSION['gl_staff_attempts']=(int)($_SESSION['gl_staff_attempts']??0)+1;
            if($_SESSION['gl_staff_attempts']>=5)$_SESSION['gl_staff_block_until']=time()+900;
            $error='Invalid staff ID/email or password, or staff access is pending or unavailable.';
        }catch(Throwable $e){
            error_log('Staff login: '.$e->getMessage());
            $error='Staff login is unavailable. Contact your administrator.';
        }
    }
}
glStaffPortalHeader('Staff login');
?>
<section class="gl-staff-auth-shell gl-staff-login" aria-labelledby="staffLoginTitle">
    <aside class="gl-staff-auth-visual" aria-label="Green Leaf Grand hotel reception">
        <div class="gl-staff-visual-content">
            <p class="gl-staff-visual-kicker">Green Leaf Grand · Staff workspace</p>
            <h2>Welcome to<br>the team.</h2>
            <p>Sign in to view your shifts, attendance, assigned work and leave requests.</p>
        </div>
    </aside>
    <div class="gl-staff-auth-form">
        <nav class="gl-staff-role-switch" aria-label="Choose login type">
            <a href="login.php">Customer</a>
            <a aria-current="page" href="login.php?portal=staff">Staff / Manager</a>
        </nav>
        <h1 id="staffLoginTitle">Staff / Manager login</h1>
        <p class="gl-staff-auth-intro">Sign in with your approved employee account.</p>
        <?php if($error):?><p class="alert error" role="alert"><?=h($error)?></p><?php endif;?>
        <?php if($hotelUser):?>
            <div class="gl-staff-approval-note"><strong>Another account is active</strong><p>Log out of your current hotel account first, or use a private browser window.</p></div>
            <form method="post" action="logout.php"><?=csrfInput()?><button class="gl-staff-auth-submit" type="submit">Log out of current account</button></form>
        <?php else:?>
            <form class="gl-staff-auth-fields" method="post" action="login.php?portal=staff">
                <?=csrfInput()?>
                <div class="gl-staff-field">
                    <label for="staffLoginId">Staff ID or email</label>
                    <input id="staffLoginId" name="staff_code" required maxlength="190" autocomplete="username" placeholder="Enter your staff ID or email" value="<?=h(substr($code,0,190))?>">
                </div>
                <div class="gl-staff-field">
                    <label for="staffLoginPassword">Password</label>
                    <div class="gl-staff-password-field">
                        <input id="staffLoginPassword" type="password" name="password" required maxlength="72" autocomplete="current-password" placeholder="Enter your password">
                        <button type="button" class="gl-staff-password-toggle" data-staff-password-toggle aria-controls="staffLoginPassword" aria-label="Show password" aria-pressed="false" hidden>Show</button>
                    </div>
                </div>
                <p class="gl-staff-password-help">Forgot your password? Contact your administrator.</p>
                <button class="gl-staff-auth-submit" type="submit">Sign in to workspace <span aria-hidden="true">→</span></button>
            </form>
            <div class="gl-staff-auth-divider"><span>New employee?</span></div>
            <a class="gl-staff-auth-secondary" href="staff_register.php">Register for staff access</a>
            <p class="gl-staff-approval-caption">Staff registration requires administrator approval.</p>
        <?php endif;?>
    </div>
</section>
<script src="assets/staff-auth.js?v=1" defer></script>
<?php uiFooter();?>
