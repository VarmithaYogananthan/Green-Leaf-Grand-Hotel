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
<section class="panel staff-auth">
<div class="actions"><a class="btn muted" href="signup.php">Customer registration</a><a class="btn" aria-current="page" href="staff_register.php">Staff registration</a></div>
<h1>Apply for staff access</h1><p>Submit your employment information. Access remains pending until an administrator verifies and approves you.</p>
<?php if($error):?><div class="alert error" role="alert"><?=h($error)?></div><?php endif;?>
<form method="post" action="staff_register.php"><?=csrfInput()?>
<label>Full name<input name="full_name" maxlength="150" required autocomplete="name" value="<?=h($values['full_name'])?>"></label>
<label>Email address<input type="email" name="email" maxlength="190" required autocomplete="email" value="<?=h($values['email'])?>"></label>
<label>Phone number<input name="phone" type="tel" required maxlength="30" autocomplete="tel" placeholder="+94771234567" value="<?=h($values['phone'])?>"></label>
<label>Requested job title<input name="requested_role" maxlength="100" required placeholder="Housekeeper, receptionist…" value="<?=h($values['requested_role'])?>"></label>
<label>Department<select name="department" required><option value="">Choose department</option><?php foreach(glStaffDepartments() as $d):?><option value="<?=h($d)?>" <?=$values['department']===$d?'selected':''?>><?=h(ucwords(str_replace('_',' ',$d)))?></option><?php endforeach;?></select></label>
<label>Password<input type="password" id="staffNewPassword" name="password" minlength="12" maxlength="72" required autocomplete="new-password"></label>
<p class="small" id="staffPasswordRules">12–72 characters, uppercase, lowercase, number, symbol; no spaces.</p>
<label>Confirm password<input type="password" id="staffConfirmPassword" name="confirm_password" minlength="12" maxlength="72" required autocomplete="new-password"></label><p id="staffPasswordMatch" class="small" aria-live="polite"></p>
<button>Submit staff application</button></form>
<p><a href="login.php?portal=staff">Already registered? Staff login</a></p></section>
<script>
(()=>{const p=document.getElementById('staffNewPassword'),c=document.getElementById('staffConfirmPassword'),r=document.getElementById('staffPasswordRules'),m=document.getElementById('staffPasswordMatch');const update=()=>{const v=p.value,ok=v.length>=12&&v.length<=72&&/^[\x21-\x7E]+$/.test(v)&&/[A-Z]/.test(v)&&/[a-z]/.test(v)&&/[0-9]/.test(v)&&/[^A-Za-z0-9]/.test(v),match=c.value&&c.value===v;r.textContent=(ok?'✓ ':'')+'12–72 characters, uppercase, lowercase, number, symbol; no spaces.';m.textContent=c.value?(match?'✓ Passwords match':'Passwords do not match'):'';p.setCustomValidity(ok?'':'Meet the password requirements.');c.setCustomValidity(!c.value||match?'':'Passwords do not match.');};p.addEventListener('input',update);c.addEventListener('input',update);window.addEventListener('pageshow',update);})();
</script>
<?php uiFooter();?>
