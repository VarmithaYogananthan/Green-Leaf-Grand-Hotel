<?php
declare(strict_types=1);
// Staff sessions are separate from customer/admin JWT principals and are never accepted by their guards.
require_once __DIR__.'/greenleaf_hr.php';

function glStaffTransport(): bool {
    if(!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS'])!=='off')return true;
    $host=strtolower((string)parse_url('http://'.($_SERVER['HTTP_HOST']??''),PHP_URL_HOST));
    $configuredHost=strtolower((string)parse_url((string)cfg('base_url'),PHP_URL_HOST));
    return in_array($host,['localhost','127.0.0.1','[::1]'],true)
        && in_array($configuredHost,['localhost','127.0.0.1','[::1]'],true)
        && in_array($_SERVER['REMOTE_ADDR']??'',['127.0.0.1','::1','::ffff:127.0.0.1'],true);
}
function glStaffHeaders(): void {
    if(!glStaffPortalEnabled()){
        unset($_SESSION['gl_staff_auth']);
        if(defined('GL_ADMIN_SESSION')&&GL_ADMIN_SESSION)redirect('greenleaf_staff_details.php');
        redirect('login.php');
    }
    header('Cache-Control: no-store, private');
    header('X-Robots-Tag: noindex, nofollow');
    if(!glStaffTransport()){
        http_response_code(403);
        exit('Staff access requires HTTPS or localhost.');
    }
}
function glStaffCurrent(PDO $pdo): ?array {
    if(!glStaffPortalEnabled()){unset($_SESSION['gl_staff_auth']);return null;}
    $a=$_SESSION['gl_staff_auth']??null;
    if(!is_array($a))return null;
    $now=time();
    if(isset($_SESSION['user_id']) || isset($_SESSION['auth_jwt']) ||
        !is_int($a['id']??null) || !is_string($a['key']??null) ||
        !is_int($a['expires']??null) || !is_int($a['last']??null) ||
        $a['expires']<=$now || $a['last']+1800<=$now){
        unset($_SESSION['gl_staff_auth']);return null;
    }
    try {
        $q=$pdo->prepare("SELECT s.id,s.staff_code,s.full_name,s.job_title,s.phone,s.email,s.employment_status,a.session_key,a.must_change_password
            FROM hms_staff s JOIN gl_staff_accounts a ON a.staff_id=s.id
            WHERE s.id=? AND s.employment_status='active' AND a.enabled=1");
        $q->execute([$a['id']]);$staff=$q->fetch();
        if(!$staff || !hash_equals((string)$staff['session_key'],$a['key'])){
            unset($_SESSION['gl_staff_auth']);return null;
        }
        $_SESSION['gl_staff_auth']['last']=$now;
        return $staff;
    } catch(Throwable $e){
        error_log('Staff session: '.$e->getMessage());unset($_SESSION['gl_staff_auth']);return null;
    }
}
function glRequireStaff(PDO $pdo,bool $allowPasswordChange=false): array {
    glStaffHeaders();
    $staff=glStaffCurrent($pdo);
    if(!$staff)redirect('staff_login.php');
    if(!$allowPasswordChange && $staff['must_change_password'])redirect('staff_password.php');
    return $staff;
}
function glStaffStartSession(int $id,string $key): void {
    session_regenerate_id(true);
    $_SESSION=['gl_portal_scope'=>'public','gl_staff_auth'=>['id'=>$id,'key'=>$key,'expires'=>time()+28800,'last'=>time()]];
}
function glStaffAuthenticate(PDO $pdo,string $code,string $password): ?array {
    if(!glStaffPortalEnabled())return null;
    // Lock the staff row before the account row, consistently with admin resets and punch actions.
    $pdo->beginTransaction();
    try {
        $q=$pdo->prepare('SELECT id,employment_status FROM hms_staff WHERE '.(filter_var($code,FILTER_VALIDATE_EMAIL)?'email':'staff_code').'=? FOR UPDATE');
        $q->execute([$code]);$s=$q->fetch();
        $a=null;
        if($s){
            $q=$pdo->prepare('SELECT *, (locked_until > UTC_TIMESTAMP()) AS locked FROM gl_staff_accounts WHERE staff_id=? FOR UPDATE');
            $q->execute([(int)$s['id']]);$a=$q->fetch();
        }
        // Fixed hash is for timing only, never a usable account.
        $valid=password_verify($password,(string)($a['password_hash']??'$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.'));
        if(!$a || !$s || $s['employment_status']!=='active' || !$a['enabled'] || $a['locked']){
            $pdo->commit();return null;
        }
        if(!$valid){
            $attempts=($a['locked_until']!==null?0:(int)$a['failed_logins'])+1;
            $q=$pdo->prepare('UPDATE gl_staff_accounts SET failed_logins=?, locked_until='.($attempts>=5?'DATE_ADD(UTC_TIMESTAMP(),INTERVAL 15 MINUTE)':'NULL').' WHERE staff_id=?');
            $q->execute([min(5,$attempts),(int)$s['id']]);
            $pdo->commit();return null;
        }
        $pdo->prepare('UPDATE gl_staff_accounts SET failed_logins=0,locked_until=NULL WHERE staff_id=?')->execute([(int)$s['id']]);
        $pdo->commit();
        return ['id'=>(int)$s['id'],'key'=>(string)$a['session_key'],'must_change'=>(bool)$a['must_change_password']];
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
// First-time provisioning must never reset an existing (even disabled) account.
function glStaffAccessReset(PDO $pdo,int $id,int $adminId,bool $onlyIfMissing=false): ?string {
    $password=bin2hex(random_bytes(12));$key=bin2hex(random_bytes(16));$hash=password_hash($password,PASSWORD_DEFAULT);
    $pdo->beginTransaction();
    try {
        $staff=glStaffLock($pdo,$id);
        if($onlyIfMissing){
            $q=$pdo->prepare('SELECT staff_id FROM gl_staff_accounts WHERE staff_id=? FOR UPDATE');
            $q->execute([$id]);
            if($q->fetchColumn()!==false){$pdo->commit();return null;}
        }
        if($staff['employment_status']!=='active')throw new DomainException('Only active staff can be enabled.');
        $q=$pdo->prepare('INSERT INTO gl_staff_accounts(staff_id,password_hash,enabled,must_change_password,session_key) VALUES(?,?,1,1,?)
            ON DUPLICATE KEY UPDATE password_hash=VALUES(password_hash),enabled=1,must_change_password=1,session_key=VALUES(session_key),failed_logins=0,locked_until=NULL');
        $q->execute([$id,$hash,$key]);
        audit($adminId,null,'staff_login_reset','staff '.$id);
        $pdo->commit();return $password;
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
function glStaffAccessDisable(PDO $pdo,int $id,int $adminId): void {
    $pdo->beginTransaction();
    try{
        glStaffLock($pdo,$id);
        $pdo->prepare('UPDATE gl_staff_accounts SET enabled=0,session_key=? WHERE staff_id=?')->execute([bin2hex(random_bytes(16)),$id]);
        audit($adminId,null,'staff_login_disabled','staff '.$id);
        $pdo->commit();
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
function glStaffLockedAccount(PDO $pdo,array $staff): array {
    $master=glStaffLock($pdo,(int)$staff['id']);
    $q=$pdo->prepare('SELECT * FROM gl_staff_accounts WHERE staff_id=? FOR UPDATE');
    $q->execute([(int)$staff['id']]);$account=$q->fetch();
    if(!$account || !$account['enabled'] || $master['employment_status']!=='active' ||
        !hash_equals((string)$account['session_key'],(string)$staff['session_key'])){
        throw new DomainException('Staff access changed. Sign in again.');
    }
    return $account;
}
function glStaffChangePassword(PDO $pdo,array $staff,string $current,string $new): string {
    if(strlen($new)<12 || strlen($new)>72 || strlen($current)>72 || str_contains($new,"\0"))throw new DomainException('Choose a new password of 12–72 bytes.');
    if($current===$new)throw new DomainException('Choose a different password.');
    $pdo->beginTransaction();
    try{
        $account=glStaffLockedAccount($pdo,$staff);
        if(!password_verify($current,(string)$account['password_hash']))throw new DomainException('Current password is incorrect.');
        $key=bin2hex(random_bytes(16));
        $pdo->prepare('UPDATE gl_staff_accounts SET password_hash=?,must_change_password=0,session_key=?,failed_logins=0,locked_until=NULL WHERE staff_id=?')
            ->execute([password_hash($new,PASSWORD_DEFAULT),$key,(int)$staff['id']]);
        $pdo->commit();return $key;
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
function glStaffClock(PDO $pdo,array $staff,string $action): string {
    if(!in_array($action,['check_in','check_out'],true))throw new DomainException('Invalid attendance action.');
    $now=new DateTimeImmutable('now',new DateTimeZone('Asia/Colombo'));
    $stamp=$now->format('Y-m-d H:i:s');$day=$now->format('Y-m-d');
    $id=(int)$staff['id'];
    $pdo->beginTransaction();
    try {
        $account=glStaffLockedAccount($pdo,$staff);
        if($account['must_change_password'])throw new DomainException('Change your temporary password first.');
        $q=$pdo->prepare('SELECT * FROM gl_staff_attendance WHERE staff_id=? AND left_at IS NULL ORDER BY arrived_at DESC LIMIT 1 FOR UPDATE');
        $q->execute([$id]);$open=$q->fetch();
        if($action==='check_in'){
            if($open)throw new DomainException('An arrival is already recorded. Check out first or ask the administrator to correct it.');
            $q=$pdo->prepare('SELECT id FROM gl_staff_attendance WHERE staff_id=? AND work_date=?');
            $q->execute([$id,$day]);
            if($q->fetchColumn())throw new DomainException('Attendance is already completed for today.');
            // recorded_by=0 means self-reported staff punch, never an administrator ID.
            $pdo->prepare('INSERT INTO gl_staff_attendance(staff_id,work_date,arrived_at,left_at,recorded_by) VALUES(?,?,?,NULL,0)')->execute([$id,$day,$stamp]);
        }else{
            if(!$open)throw new DomainException('No open check-in. Check in before checking out.');
            $arrived=new DateTimeImmutable((string)$open['arrived_at'],new DateTimeZone('Asia/Colombo'));
            $seconds=$now->getTimestamp()-$arrived->getTimestamp();
            if($seconds<=0 || $seconds>86400)throw new DomainException('The open check-in is outside the allowed 24-hour interval. Contact your administrator.');
            $pdo->prepare('UPDATE gl_staff_attendance SET left_at=?,recorded_by=0 WHERE id=? AND staff_id=? AND left_at IS NULL')->execute([$stamp,(int)$open['id'],$id]);
        }
        $pdo->commit();return $stamp;
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
function glStaffPortalHeader(string $title,bool $signedIn=false): void {
    $GLOBALS['gl_ui_portal']='staff';
    $name=h(glProperty()['name']);
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><meta name="theme-color" content="#440101"><title>'.h($title).' | '.$name.'</title><link rel="icon" type="image/png" href="image/GreenLeafGrandlogo.png?v=2"><link rel="stylesheet" href="assets/hotel.css?v=4"><link rel="stylesheet" href="assets/product.css?v=1"><link rel="stylesheet" href="assets/staff-portal.css?v=2"></head><body class="gl-portal-staff"><a class="gl-skip" href="#main-content">Skip to content</a><header class="top"><a class="brand" href="'.($signedIn?'dashboard.php':'staff_login.php').'"><img src="image/GreenLeafGrandlogo.png" alt=""><span>'.$name.'<small>Staff workspace</small></span></a><nav aria-label="Staff portal navigation">';
    if($signedIn && function_exists('glManagerCurrent') && glManagerCurrent($GLOBALS['pdo']))echo '<a href="manager_dashboard.php">Management operations</a>';
    if($signedIn)echo '<a href="dashboard.php">My dashboard</a><a href="staff_password.php">Change password</a><form method="post" action="staff_logout.php">'.csrfInput().'<button class="link">Logout</button></form>';
    else echo '<a href="index.php">Hotel website</a>';
    echo '</nav></header><main id="main-content" class="wrap staff-wrap">';
    showFlash();
}
