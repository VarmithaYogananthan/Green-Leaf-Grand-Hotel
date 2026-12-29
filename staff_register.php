<?php
declare(strict_types=1);
require __DIR__.'/config.php';
require_once __DIR__.'/greenleaf_staff_portal.php';
require_once __DIR__.'/greenleaf_staff_applications.php';
glStaffHeaders();
if($current=glStaffCurrent($pdo))redirect('dashboard.php');
if(guest())redirect('dashboard.php');
$error='';$submitted=false;$values=['full_name'=>'','email'=>'','phone'=>'','requested_role'=>'','department'=>''];
if($_SERVER['REQUEST_METHOD']==='POST'){
    verifyCsrf();
    try{
        foreach(array_keys($values) as $key)$values[$key]=is_string($_POST[$key]??null)?trim($_POST[$key]):'';
        $data=$values;
        foreach(['password','confirm_password'] as $key)$data[$key]=is_string($_POST[$key]??null)?$_POST[$key]:'';
        glSubmitStaffApplication($pdo,$data);
        // Repeated email submissions receive the same response. Do not disclose account existence.
        flash('Staff application received if eligible. An administrator must verify and approve it before you can sign in. If you already applied or have a staff profile, contact the administrator.','success');
        redirect('login.php?portal=staff');
    }catch(Throwable $e){if(!$e instanceof DomainException)error_log('Staff registration: '.$e->getMessage());$error=$e instanceof DomainException?$e->getMessage():'Staff registration is unavailable. Ask admin to complete the database setup.';}
}
glStaffPortalHeader('Staff registration');
?>
<section class="gl-staff-auth-shell gl-staff-register" aria-labelledby="staffRegisterTitle">
    <aside class="gl-staff-auth-visual" aria-label="Green Leaf Grand hotel reception">
        <div class="gl-staff-visual-content">
            <p class="gl-staff-visual-kicker">Green Leaf Grand · Staff workspace</p>
            <h2>Join our<br>hotel team.</h2>
            <ol class="gl-staff-application-steps">
                <li>Submit your employment details.</li>
                <li>Wait for administrator approval.</li>
                <li>Sign in to your staff workspace.</li>
            </ol>
        </div>
    </aside>
    <div class="gl-staff-auth-form">
        <nav class="gl-staff-role-switch" aria-label="Choose registration type">
            <a href="signup.php">Customer</a>
            <a aria-current="page" href="staff_register.php">Staff / Manager</a>
        </nav>
        <h1 id="staffRegisterTitle">Apply for staff access</h1>
        <p class="gl-staff-auth-intro">Enter your employment details to request an account.</p>
        <div class="gl-staff-approval-note"><strong>Administrator approval required</strong><p>You can sign in only after your application is verified and approved.</p></div>
        <?php if($error):?><div class="alert error" role="alert"><?=h($error)?></div><?php endif;?>
        <form class="gl-staff-auth-fields gl-staff-application-grid" method="post" action="staff_register.php">
            <?=csrfInput()?>
            <div class="gl-staff-field">
                <label for="staffFullName">Full name</label>
                <input id="staffFullName" name="full_name" maxlength="150" required autocomplete="name" placeholder="Your full name" value="<?=h($values['full_name'])?>">
            </div>
            <div class="gl-staff-field">
                <label for="staffEmail">Email address</label>
                <input id="staffEmail" type="email" name="email" maxlength="190" required autocomplete="email" placeholder="you@example.com" value="<?=h($values['email'])?>">
            </div>
            <div class="gl-staff-field">
                <label for="staffPhone">Phone number</label>
                <input id="staffPhone" name="phone" type="tel" required maxlength="30" autocomplete="tel" placeholder="+94771234567" value="<?=h($values['phone'])?>">
            </div>
            <div class="gl-staff-field">
                <label for="staffJob">Requested job title</label>
                <input id="staffJob" name="requested_role" maxlength="100" required placeholder="Receptionist, chef…" value="<?=h($values['requested_role'])?>">
            </div>
            <div class="gl-staff-field gl-staff-full">
                <label for="staffDepartment">Department</label>
                <select id="staffDepartment" name="department" required><option value="">Choose department</option><?php foreach(glStaffDepartments() as $d):?><option value="<?=h($d)?>" <?=$values['department']===$d?'selected':''?>><?=h(ucwords(str_replace('_',' ',$d)))?></option><?php endforeach;?></select>
            </div>
            <div class="gl-staff-field">
                <label for="staffNewPassword">Password</label>
                <div class="gl-staff-password-field">
                    <input type="password" id="staffNewPassword" name="password" minlength="12" maxlength="72" required autocomplete="new-password" aria-describedby="staffPasswordRules" placeholder="Create password">
                    <button type="button" class="gl-staff-password-toggle" data-staff-password-toggle aria-controls="staffNewPassword" aria-label="Show password" aria-pressed="false" hidden>Show</button>
                </div>
            </div>
            <div class="gl-staff-field">
                <label for="staffConfirmPassword">Confirm password</label>
                <div class="gl-staff-password-field">
                    <input type="password" id="staffConfirmPassword" name="confirm_password" minlength="12" maxlength="72" required autocomplete="new-password" aria-describedby="staffPasswordMatch" placeholder="Repeat password">
                    <button type="button" class="gl-staff-password-toggle" data-staff-password-toggle aria-controls="staffConfirmPassword" aria-label="Show confirmation password" aria-pressed="false" hidden>Show</button>
                </div>
            </div>
            <div class="gl-staff-full gl-staff-password-guidance">
                <p id="staffPasswordRules" aria-live="polite">12–72 characters, uppercase, lowercase, number, symbol; no spaces.</p>
                <p id="staffPasswordMatch" aria-live="polite"></p>
            </div>
            <button class="gl-staff-auth-submit gl-staff-full" type="submit">Submit staff application <span aria-hidden="true">→</span></button>
        </form>
        <p class="gl-staff-auth-return">Already registered? <a href="login.php?portal=staff">Staff login</a></p>
    </div>
</section>
<script src="assets/staff-auth.js?v=1" defer></script>
<?php uiFooter();?>
