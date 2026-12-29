<?php
declare(strict_types=1);
// Creates temporary users/session files only for a disposable CI database and local web server.
if (PHP_SAPI!=='cli' || getenv('HOTEL_CI_TEST')!=='1' || !getenv('HOTEL_TEST_SESSION_DIR')) exit(1);
require dirname(__DIR__).'/config.php';
if (cfg('base_url')!=='http://127.0.0.1:8080' || cfg('mail_host')!=='127.0.0.1' || (int)cfg('mail_port')!==1025 || smsReady()) throw new RuntimeException('Unsafe HTTP test configuration');
function verifyHttp(bool $condition,string $message):void {if(!$condition)throw new RuntimeException($message);}
function request(string $path,?array $data=null,?string $sid=null,?string $cookies=null):array {
    $ch=curl_init('http://127.0.0.1:8080/'.$path);
    $headers=[];
    curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_TIMEOUT=>25,
        CURLOPT_HEADERFUNCTION=>function($ch,$line) use(&$headers) {if (str_contains($line,':')){[$key,$value]=explode(':',$line,2);$headers[strtolower(trim($key))]=trim($value);}return strlen($line);}]);
    if ($cookies!==null)curl_setopt($ch,CURLOPT_COOKIE,$cookies);
    elseif ($sid!==null) curl_setopt($ch,CURLOPT_COOKIE,($GLOBALS['testSessionCookies'][$sid]??'greenleaf_hms').'='.$sid);
    if ($data!==null) curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>http_build_query($data)]);
    $body=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);
    if ($body===false) throw new RuntimeException('HTTP request failed: '.$path);
    return ['status'=>$status,'body'=>$body,'location'=>$headers['location']??'','cookie'=>$headers['set-cookie']??''];
}
function sessionFor(int $id,string $role):array {
    $token=bin2hex(random_bytes(32));$sid=bin2hex(random_bytes(24));
    session_save_path(getenv('HOTEL_TEST_SESSION_DIR'));$name=$role==='admin'?'greenleaf_admin':'greenleaf_hms';session_name($name);session_id($sid);session_start();
    $_SESSION=['gl_portal_scope'=>$role==='admin'?'admin':'public','user_id'=>$id,'role'=>$role,'auth_jwt'=>hotelJwtIssue($id,$role),'csrf'=>$token];
    if($role==='admin')glAdminSessionBegin();
    session_write_close();session_name('greenleaf_hms');$GLOBALS['testSessionCookies'][$sid]=$name;return [$sid,$token];
}
function rotatedStaffSession(array $r): string {
    verifyHttp(preg_match('/greenleaf_hms=([^;]+)/',$r['cookie'],$m)===1,'staff session cookie rotated');
    return $m[1];
}
function pageCsrf(array $r):string {
    verifyHttp(preg_match('/name="csrf" value="([a-f0-9]{64})"/',$r['body'],$m)===1,'staff page CSRF token');
    return $m[1];
}
function followBooking(array $response):int {
    verifyHttp($response['status']===303 && preg_match('/^payment\.php\?id=(\d+)/',$response['location'],$m)===1,'redirect to payment expected');
    return (int)$m[1];
}
foreach (['login.php','signup.php','forgot_password.php','index.php'] as $path) {
    $page = request($path);
    verifyHttp($page['status'] === 200 && !str_contains($page['body'], 'admin_login.php') && !str_contains($page['body'], 'Admin Login'), 'Guest page exposes admin navigation: '.$path);
}
$home=request('index.php');
verifyHttp(!str_contains($home['body'],'name="check_in"') && !str_contains($home['body'],'name="check_out"') && str_contains($home['body'],'Customer login') && str_contains($home['body'],'assets/product.css'),'guest homepage shows login instead of date inputs');
$contact=request('contact.php');
verifyHttp($contact['status']===200 && !str_contains($contact['body'],'greenleafgrand@gmail.com') && !str_contains($contact['body'],'tel:+94771234567'),'default property does not publish invented contacts');
verifyHttp(str_contains(request('login.php')['body'],'Staff / Manager'),'customer login has shared staff tab');
$staffAuthPage=request('login.php?portal=staff');
verifyHttp($staffAuthPage['status']===200 && str_contains($staffAuthPage['body'],'name="staff_code"') && str_contains($staffAuthPage['body'],'action="login.php?portal=staff"'),'shared staff form');
verifyHttp(str_contains($staffAuthPage['body'],'gl-staff-auth-shell') && str_contains($staffAuthPage['body'],'data-staff-password-toggle') && str_contains($staffAuthPage['body'],'assets/staff-auth.js') && str_contains($staffAuthPage['body'],'href="staff_register.php"'),'premium staff sign-in retains password visibility and registration');
verifyHttp(!str_contains($staffAuthPage['body'],'action="admin_login.php"'),'staff sign-in does not expose administrator login');
$staffPage = request('admin_login.php');
verifyHttp($staffPage['status'] === 200 && str_contains($staffPage['body'], 'action="admin_login.php"') && !str_contains($staffPage['body'], 'Guest Login') && !str_contains($staffPage['body'], 'signup.php'), 'Separate administrator form');
verifyHttp(request('login.php?portal=admin')['status']===200 && !str_contains(request('login.php?portal=admin')['body'],'Administrator Login'),'public login cannot switch to admin portal');
verifyHttp(request('admin_dashboard.php')['location'] === 'admin_login.php', 'Administrator sign-in required');
$legacy=activityRow(['ID'=>7,'Code'=>'SPA','Name'=>'','Price'=>'750.00','billing_unit'=>'per_booking']);
verifyHttp($legacy['id']===7 && $legacy['name']==='Spa' && $legacy['price']==='750.00' && $legacy['code']==='spa','legacy activity columns and label');
verifyHttp(activityRow(['ID'=>12,'Name'=>'','Code'=>''])['name']==='Activity #12','unnamed activity remains identifiable');
$ids=[];$users=[];$sessions=[];
try {
    foreach(['customer','customer','admin'] as $role) {
        $email='http-test-'.bin2hex(random_bytes(6)).'@example.invalid';
        $pdo->prepare("INSERT INTO hms_users(name,email,phone,password_hash,role) VALUES(?,?,?,?,?)")->execute(['CI HTTP user',$email,'+94770000000',password_hash(bin2hex(random_bytes(10)),PASSWORD_DEFAULT),$role]);
        $uid=(int)$pdo->lastInsertId();$users[]=$uid;$sessions[]=sessionFor($uid,$role);
    }
    [[$sid,$csrf],[$other,$otherCsrf],[$admin,$adminCsrf]]=$sessions;
    // A real administrator login uses a distinct cookie and a distinct OTP form.
    $customerOnly='greenleaf_hms='.$sid;
    $adminLoginPage=request('admin_login.php',null,null,$customerOnly);
    verifyHttp($adminLoginPage['status']===200 && !str_contains($adminLoginPage['body'],'Staff / Manager') && !str_contains($adminLoginPage['body'],'signup.php') && !str_contains($adminLoginPage['body'],'href="rooms.php"'),'admin login independent from signed-in customer');
    $adminEmail=$pdo->query("SELECT email FROM hms_users WHERE id=".(int)$users[2])->fetchColumn();
    $adminPass='Ci-'.bin2hex(random_bytes(12));
    $pdo->prepare('UPDATE hms_users SET password_hash=? WHERE id=?')->execute([password_hash($adminPass,PASSWORD_DEFAULT),$users[2]]);
    verifyHttp(preg_match('/greenleaf_admin=([^;]+)/',$adminLoginPage['cookie'],$adminAnonMatch)===1,'admin login receives separate cookie');
    $adminAnon=$adminAnonMatch[1];$GLOBALS['testSessionCookies'][$adminAnon]='greenleaf_admin';
    $adminLoginResponse=request('admin_login.php',['csrf'=>pageCsrf($adminLoginPage),'email'=>$adminEmail,'password'=>$adminPass],$adminAnon);
    verifyHttp($adminLoginResponse['location']==='admin_verify_otp.php','admin login opens separate OTP route');
    verifyHttp(preg_match('/greenleaf_admin=([^;]+)/',$adminLoginResponse['cookie'],$adminOtpMatch)===1,'admin OTP rotates admin cookie');
    $adminOtpSid=$adminOtpMatch[1];$GLOBALS['testSessionCookies'][$adminOtpSid]='greenleaf_admin';
    $otpForm=request('admin_verify_otp.php',null,$adminOtpSid);
    verifyHttp($otpForm['status']===200 && str_contains($otpForm['body'],'action="admin_verify_otp.php"') && !str_contains($otpForm['body'],'href="login.php"'),'admin OTP form stays in administrator portal');
    verifyHttp(request('verify_otp.php',null,$adminOtpSid)['location']==='login.php','admin OTP cookie cannot open public OTP form');
    // Fixed test-only code in disposable test database, after actual SMTP send.
    $pdo->prepare('UPDATE hms_otps SET code_hash=? WHERE user_id=? AND used_at IS NULL')->execute([password_hash('123456',PASSWORD_DEFAULT),$users[2]]);
    $otpVerified=request('admin_verify_otp.php',['csrf'=>pageCsrf($otpForm),'code'=>'123456','action'=>'verify'],$adminOtpSid);
    verifyHttp($otpVerified['location']==='admin_dashboard.php','admin OTP sign-in lands on admin dashboard');
    verifyHttp(preg_match('/greenleaf_admin=([^;]+)/',$otpVerified['cookie'],$loggedAdminMatch)===1,'verified admin session rotates');
    $verifiedAdmin=$loggedAdminMatch[1];$GLOBALS['testSessionCookies'][$verifiedAdmin]='greenleaf_admin';
    $signedAdmin=request('admin_dashboard.php',null,$verifiedAdmin);
    verifyHttp($signedAdmin['status']===200 && request('login.php',null,$verifiedAdmin)['status']===200,'verified admin login cannot redirect public login');
    verifyHttp(str_contains($signedAdmin['body'],'assets/admin-session.js')&&str_contains($signedAdmin['body'],'image/GreenLeafGrandlogo.png?v=2'),'authenticated admin session and favicon loaded');
    $sessionCsrf=pageCsrf($signedAdmin);
    verifyHttp(request('admin_session.php',['csrf'=>'wrong','action'=>'heartbeat'], $verifiedAdmin)['status']===403,'heartbeat validates CSRF');
    verifyHttp(request('admin_session.php',['csrf'=>$sessionCsrf,'action'=>'heartbeat','active'=>'1'],$verifiedAdmin)['status']===200,'active admin heartbeat');
    verifyHttp(request('admin_session.php',['csrf'=>$sessionCsrf,'action'=>'logout'],$verifiedAdmin)['status']===200,'tab-close logout endpoint');
    verifyHttp(request('admin_dashboard.php',null,$verifiedAdmin)['location']==='admin_login.php','closed admin session cannot access dashboard');
    // Expire a separate test-only session without waiting real time.
    [$idleSid,$idleCsrf]=sessionFor($users[2],'admin');
    session_name('greenleaf_admin');session_id($idleSid);session_start();
    $_SESSION['gl_admin_presence']=time()-GL_ADMIN_PRESENCE_SECONDS-1;
    session_write_close();session_name('greenleaf_hms');
    verifyHttp(request('admin_session.php',['csrf'=>$idleCsrf,'action'=>'heartbeat','active'=>'1'],$idleSid)['status']===401,'expired presence cannot be renewed');
    verifyHttp(request('admin_dashboard.php',null,$idleSid)['location']==='admin_login.php','expired admin session cannot access dashboard');

    // Admin Pro: exercise the actual browser-facing controllers and DB ledger.
    require_once dirname(__DIR__).'/greenleaf_hr.php';
    foreach (['greenleaf_staff_details.php','greenleaf_payroll.php','greenleaf_admin_search.php?q=staff'] as $path) {
        verifyHttp(request($path,null,$sid)['location']==='admin_login.php','staff/payroll/search restricted to admin: '.$path);
    }
    $dashboard=request('admin_dashboard.php',null,$admin);
    verifyHttp($dashboard['status']===200 && str_contains($dashboard['body'],'gl-admin-nav') && str_contains($dashboard['body'],'gl-bookings') && str_contains($dashboard['body'],'gl-payroll') && !str_contains($dashboard['body'],'Payroll tables are unavailable'),'Admin Pro sidebar and salary dashboard');
    verifyHttp(substr_count($dashboard['body'],'greenleaf_admin_tools.js?v=3')===1 && strpos($dashboard['body'],'greenleaf_admin_tools.js?v=3')<strpos($dashboard['body'],'id="gl-dashboard"') && str_contains($dashboard['body'],'</html>'),'sidebar script loaded once before dashboard sections and full page renders');
    verifyHttp(!str_contains($dashboard['body'],'data-gl-nav="gl-dashboard" class="gl-active"'),'PHP does not wrongly select overview for a client-side hash');

    foreach (['gl-dashboard','gl-growth','gl-calendar','gl-frontdesk','gl-rooms','gl-bookings','gl-reception','staff-details','gl-payroll','payment-records','gl-activities','gl-rates','gl-refunds','gl-reconciliation','gl-chargebacks','gl-notifications'] as $screen) {
        $pattern='~<section\b[^>]*class="[^"]*\bgl-screen\b[^"]*"[^>]*id="'.preg_quote($screen,'~').'"|<section\b[^>]*id="'.preg_quote($screen,'~').'"[^>]*class="[^"]*\bgl-screen\b[^"]*"~';
        verifyHttp(preg_match_all($pattern,$dashboard['body'])===1 && str_contains($dashboard['body'],'href="#'.$screen.'"'),'unique navigable admin screen: '.$screen);
    }
    verifyHttp(str_contains($dashboard['body'],'Tonight&#039;s') || str_contains($dashboard['body'],"Tonight's room inventory"),'live inventory overview');
    verifyHttp(str_contains($dashboard['body'],'Hotel growth')&&str_contains($dashboard['body'],'Actual payment receipts')&&str_contains($dashboard['body'],'Demo payment history')&&!str_contains($dashboard['body'],'Growth data is unavailable'),'actual growth charts on admin dashboard');
    verifyHttp(str_contains($dashboard['body'],'Reservation calendar') && str_contains($dashboard['body'],'Priority work queue'),'PMS calendar and work queue');
    verifyHttp(request('admin_dashboard.php?calendar_date%5B%5D=broken&room_search%5B%5D=broken',null,$admin)['status']===200,'malformed calendar filters safely ignored');
    verifyHttp(request('admin_operations.php?view=requests&type=room_cleaning',null,$admin)['status']===200 && str_contains(request('admin_operations.php?view=requests&type=room_cleaning',null,$admin)['body'],'data-gl-nav="housekeeping" class="gl-active"'),'housekeeping route active');
    foreach (['staff_management.php'=>'shifts','greenleaf_admin_search.php'=>'search','greenleaf_staff_details.php'=>'staff-details','greenleaf_payroll.php'=>'gl-payroll','room-rates.php'=>'gl-rooms','reception_qr.php'=>'gl-reception'] as $path=>$screen) {
        $adminPage=request($path,null,$admin);
        verifyHttp($adminPage['status']===200 && str_contains($adminPage['body'],'data-gl-nav="'.$screen.'" class="gl-active" aria-current="page"') && str_contains($adminPage['body'],'href="admin_dashboard.php#gl-bookings"'),'sidebar persists on '.$path);
    }
    $staffCode='CI-'.bin2hex(random_bytes(5));$staffId=0;$month=glMonth();$payrollPath='';
    try {
        $form=['csrf'=>$adminCsrf,'staff_code'=>$staffCode,'full_name'=>'CI Staff Member','job_title'=>'Receptionist','phone'=>'','email'=>'','department'=>'reception','monthly_salary'=>'50000.00','start_time'=>'08:00','end_time'=>'17:00','after_save'=>'login'];
        verifyHttp(request('greenleaf_staff_details.php',$form,$sid)['location']==='admin_login.php','customer cannot add staff');
        $response=request('greenleaf_staff_details.php',$form,$admin);
        $find=$pdo->prepare('SELECT id FROM hms_staff WHERE staff_code=?');$find->execute([$staffCode]);$staffId=(int)$find->fetchColumn();
        verifyHttp($response['status']===303 && $staffId>0 && $response['location']==='staff_access.php?staff_id='.$staffId,'staff added and manage login opened');
        $staffRows=glPayrollRows($pdo,$month);$staffRow=array_values(array_filter($staffRows,fn($r)=>(int)$r['id']===$staffId))[0];
        verifyHttp(glCents((string)$staffRow['monthly_salary'])===5000000 && glHours($staffRow['start_time'],$staffRow['end_time'])==='9h 0m','salary and work schedule saved');
        $payrollPath='greenleaf_payroll.php?staff_id='.$staffId.'&month='.$month;
        $page=request($payrollPath,null,$admin);
        verifyHttp(str_contains($page['body'],'Demo salary card payment') && str_contains($page['body'],'50,000.00'),'payroll form and amount shown');
        $req=bin2hex(random_bytes(16));
        $demoPost=['csrf'=>$adminCsrf,'action'=>'payment','staff_id'=>$staffId,'month'=>$month,'mode'=>'demo','method'=>'card','amount'=>'20000.00','request_key'=>$req];
        verifyHttp(request('greenleaf_payroll.php',$demoPost,$admin)['status']===303,'demo salary partial payout');
        $dup=request('greenleaf_payroll.php',$demoPost,$admin);
        verifyHttp(str_contains($dup['body'],'already submitted'),'duplicate payroll request rejected');
        $over=$demoPost;$over['request_key']=bin2hex(random_bytes(16));$over['amount']='30000.01';
        verifyHttp(str_contains(request('greenleaf_payroll.php',$over,$admin)['body'],'exceeds the remaining'),'overpayment blocked');
        $actual=$demoPost;$actual['mode']='actual';$actual['request_key']=bin2hex(random_bytes(16));$actual['receipt']='CI-'.bin2hex(random_bytes(10));$actual['amount']='35000.00';
        verifyHttp(str_contains(request('greenleaf_payroll.php',$actual,$admin)['body'],'Confirm that the actual payout'),'actual payout confirmation required');
        $actual['verified']='yes';
        verifyHttp(request('greenleaf_payroll.php',$actual,$admin)['status']===303,'verified actual partial salary recorded');
        $refRepeat=$actual;$refRepeat['request_key']=bin2hex(random_bytes(16));$refRepeat['amount']='1.00';
        verifyHttp(str_contains(request('greenleaf_payroll.php',$refRepeat,$admin)['body'],'receipt has already been recorded'),'duplicate actual receipt rejected');
        $staffRow=array_values(array_filter(glPayrollRows($pdo,$month),fn($r)=>(int)$r['id']===$staffId))[0];
        verifyHttp(glCents((string)$staffRow['actual_paid'])===3500000 && glCents((string)$staffRow['demo_paid'])===2000000,'independent actual and demo amounts');
        verifyHttp(glCents((string)$staffRow['monthly_salary'])-glCents((string)$staffRow['actual_paid'])===1500000,'outstanding actual salary reduced');
        verifyHttp(glCents((string)$staffRow['demo_salary'])-glCents((string)$staffRow['demo_paid'])===3000000,'outstanding demo salary reduced');
        $actualComplete=$actual;$actualComplete['request_key']=bin2hex(random_bytes(16));$actualComplete['receipt']='CI-'.bin2hex(random_bytes(10));$actualComplete['amount']='15000.00';
        verifyHttp(request('greenleaf_payroll.php',$actualComplete,$admin)['status']===303,'actual salary fully settled');
        $staffRow=array_values(array_filter(glPayrollRows($pdo,$month),fn($r)=>(int)$r['id']===$staffId))[0];
        verifyHttp(glCents((string)$staffRow['actual_paid'])===5000000,'actual balance is zero');
        $income=glRevenue($pdo,$month);$demoIncome=glDemoRevenue($pdo,$month);
        verifyHttp($income['salary']===5000000 && $demoIncome['salary']===2000000 && $income['remaining']===$income['income']-$income['refund']-$income['salary'],'actual/demo income deductions remain separate');
        $change=['csrf'=>$adminCsrf,'action'=>'profile','staff_id'=>$staffId,'month'=>$month,'salary'=>'55000.00','start_time'=>'22:00','end_time'=>'06:00'];
        verifyHttp(request('greenleaf_payroll.php',$change,$admin)['status']===303,'staff profile update');
        $staffRow=array_values(array_filter(glPayrollRows($pdo,$month),fn($r)=>(int)$r['id']===$staffId))[0];
        verifyHttp(glCents((string)$staffRow['monthly_salary'])===5000000 && glCents((string)$staffRow['demo_salary'])===5000000 && glHours($staffRow['start_time'],$staffRow['end_time'])==='8h 0m','locked month, independent default change and overnight schedule');
        $day=$month.'-01';$next=$month.'-02';
        $attendance=['csrf'=>$adminCsrf,'action'=>'attendance','staff_id'=>$staffId,'month'=>$month,'arrived_at'=>$day.'T22:00','left_at'=>$next.'T06:00'];
        verifyHttp(request('greenleaf_payroll.php',$attendance,$admin)['status']===303,'attendance saved');
        $page=request($payrollPath,null,$admin);
        verifyHttp(str_contains($page['body'],'8h 0m') && str_contains($page['body'],$day.' 22:00:00') && str_contains($page['body'],'50,000.00'),'attendance and salary receipt view');
        $search=request('greenleaf_admin_search.php?q='.rawurlencode($staffCode),null,$admin);
        verifyHttp($search['status']===200 && str_contains($search['body'],$staffCode) && str_contains($search['body'],'CI Staff Member') && !str_contains($search['body'],'Some categories could not be searched'),'database-wide search includes staff, attendance and salary');
        $dashboard=request('admin_dashboard.php?month='.$month,null,$admin);
        verifyHttp(str_contains($dashboard['body'],$staffCode) && str_contains($dashboard['body'],'Income less these expenses') && !str_contains($dashboard['body'],'Payroll tables are unavailable'),'dashboard financial and staff overview');
    } finally {
        if($staffId){
            foreach(['gl_salary_payments','gl_salary_months','gl_staff_attendance','gl_staff_profiles','hms_staff_services'] as $table)
                $pdo->prepare('DELETE FROM '.$table.' WHERE staff_id=?')->execute([$staffId]);
            $pdo->prepare('DELETE FROM hms_staff WHERE id=?')->execute([$staffId]);
        }
        // Temporary administrator only: staff audit records have no booking ID.
        $pdo->prepare("DELETE FROM hms_audit WHERE admin_id=? AND booking_id IS NULL")->execute([$users[2]]);
    }

    // Staff self-registration never creates a login before an administrator has approved it.
    $appEmail='staff-application-'.bin2hex(random_bytes(6)).'@example.invalid';
    $appPassword='Staff-Application-123!';
    $apply=request('staff_register.php');
    verifyHttp($apply['status']===200 && str_contains($apply['body'],'Apply for staff access') && str_contains(request('signup.php')['body'],'Staff registration'),'customer/staff registration choice');
    verifyHttp(str_contains($apply['body'],'gl-staff-application-grid') && str_contains($apply['body'],'staffPasswordRules') && str_contains($apply['body'],'Administrator approval required') && str_contains($apply['body'],'action="staff_register.php"'),'premium staff application preserves validation and approval');
    verifyHttp(preg_match('/greenleaf_hms=([^;]+)/',$apply['cookie'],$appSessionMatch)===1,'application session');
    $appSid=$appSessionMatch[1];$appCsrf=pageCsrf($apply);$GLOBALS['testSessionCookies'][$appSid]='greenleaf_hms';
    $applicationId=0;$approvedStaffId=0;
    try{
        $details=['csrf'=>$appCsrf,'full_name'=>'CI Staff Applicant','email'=>$appEmail,'phone'=>'0771234567','requested_role'=>'Receptionist','department'=>'reception','password'=>$appPassword,'confirm_password'=>$appPassword];
        verifyHttp(request('staff_register.php',$details,$appSid)['location']==='login.php?portal=staff','staff registration submitted');
        $q=$pdo->prepare('SELECT * FROM gl_staff_applications WHERE email=?');$q->execute([$appEmail]);$record=$q->fetch();$applicationId=(int)$record['id'];
        verifyHttp($record['status']==='pending'&&password_verify($appPassword,$record['password_hash'])&&$record['staff_id']===null,'pending application with hashed password and no staff account');
        verifyHttp(request('staff_register.php',$details,$appSid)['status']===303,'duplicate application safely handled');
        verifyHttp(request('login.php?portal=staff',['csrf'=>$appCsrf,'staff_code'=>$appEmail,'password'=>$appPassword],$appSid)['status']===200,'pending staff cannot log in');
        $decision=['csrf'=>$adminCsrf,'id'=>$applicationId,'action'=>'approve','job_title'=>'Receptionist','department'=>'reception','salary'=>'45000.00','start_time'=>'07:00','end_time'=>'15:00'];
        verifyHttp(request('admin_staff_applications.php',array_replace($decision,['csrf'=>$csrf]),$sid)['location']==='admin_login.php','customer cannot approve staff');
        verifyHttp(str_contains(request('admin_staff_applications.php',$decision,$admin)['body'],'Verify employment'),'approval requires explicit verification');
        $decision['verified']='yes';
        verifyHttp(request('admin_staff_applications.php',$decision,$admin)['status']===303,'admin approves application');
        $q->execute([$appEmail]);$record=$q->fetch();$approvedStaffId=(int)$record['staff_id'];
        verifyHttp($record['status']==='approved'&&$approvedStaffId>0&&$record['password_hash']===null,'approval creates account, removes application hash');
        $q2=$pdo->prepare('SELECT enabled,must_change_password,password_hash FROM gl_staff_accounts WHERE staff_id=?');$q2->execute([$approvedStaffId]);$account=$q2->fetch();
        verifyHttp((int)$account['enabled']===1&&(int)$account['must_change_password']===0&&password_verify($appPassword,$account['password_hash']),'approved login uses selected password');
        verifyHttp(request('admin_staff_applications.php',$decision,$admin)['status']===200,'cannot approve a second time');
        $logged=request('staff_login.php',['csrf'=>$appCsrf,'staff_code'=>$appEmail,'password'=>$appPassword],$appSid);
        verifyHttp($logged['location']==='dashboard.php','approved staff logs into shared dashboard');
        $approvedSession=rotatedStaffSession($logged);
        $staffDashboard=request('dashboard.php?view=profile',null,$approvedSession);
        verifyHttp($staffDashboard['status']===200&&str_contains($staffDashboard['body'],'CI Staff Applicant')&&!str_contains($staffDashboard['body'],'Submit complaint'),'staff receives own profile content only');
        verifyHttp(request('admin_dashboard.php',null,$approvedSession)['location']==='admin_login.php','ordinary staff cannot enter admin');
        verifyHttp(request('manager_dashboard.php',null,$approvedSession)['status']===403,'self-registered staff cannot gain management permissions');
        $customerView=request('dashboard.php',null,$sid);
        verifyHttp($customerView['status']===200&&str_contains($customerView['body'],'Submit complaint')&&!str_contains($customerView['body'],'My attendance'),'customer sees only guest dashboard content');
        @unlink(getenv('HOTEL_TEST_SESSION_DIR').'/sess_'.$approvedSession);
    }finally{
        if($applicationId)$pdo->prepare('DELETE FROM gl_staff_applications WHERE id=?')->execute([$applicationId]);
        if($approvedStaffId){
            foreach(['gl_staff_profiles','hms_staff_services','gl_staff_accounts'] as $table)$pdo->prepare('DELETE FROM '.$table.' WHERE staff_id=?')->execute([$approvedStaffId]);
            $pdo->prepare('DELETE FROM hms_staff WHERE id=?')->execute([$approvedStaffId]);
        }
        $pdo->prepare("DELETE FROM hms_audit WHERE admin_id=? AND booking_id IS NULL")->execute([$users[2]]);
        @unlink(getenv('HOTEL_TEST_SESSION_DIR').'/sess_'.$appSid);
    }

    // Sample roster is opt-in, administrator-only, idempotent and demo-payment-only.
    verifyHttp((int)$pdo->query("SELECT COUNT(*) FROM hms_staff WHERE staff_code LIKE 'GL-SAMPLE-%'")->fetchColumn()===0,'clean sample roster fixture');
    $seed=['csrf'=>$adminCsrf,'action'=>'seed_samples'];
    try {
        verifyHttp(request('greenleaf_staff_details.php',array_replace($seed,['csrf'=>$csrf]),$sid)['location']==='admin_login.php','customer cannot seed staff');
        $actualBefore=glRevenue($pdo,$month);
        $managerSetup=['csrf'=>$adminCsrf,'action'=>'setup_demo_manager'];
        verifyHttp(str_contains($dashboard['body'],'Set up demo Manager login'),'dashboard exposes demo manager setup');
        verifyHttp(request('staff_access.php',array_replace($managerSetup,['csrf'=>$csrf]),$sid)['location']==='admin_login.php','customer cannot provision manager');
        verifyHttp(request('staff_access.php',array_replace($managerSetup,['csrf'=>'invalid']),$admin)['status']===403,'manager provisioning requires CSRF');
        verifyHttp((int)$pdo->query("SELECT COUNT(*) FROM hms_staff WHERE staff_code LIKE 'GL-SAMPLE-%'")->fetchColumn()===0,'unauthorized setup does not create records');
        $managerSetupResponse=request('staff_access.php',$managerSetup,$admin);
        verifyHttp($managerSetupResponse['status']===200 && str_contains($managerSetupResponse['body'],'Demo manager profile and login are ready.') && preg_match('/readonly autocomplete="off" value="([a-f0-9]{24})"/',$managerSetupResponse['body'],$temp)===1,'one-click sample manager and temporary login');
        verifyHttp((int)$pdo->query("SELECT COUNT(*) FROM hms_staff WHERE staff_code LIKE 'GL-SAMPLE-%'")->fetchColumn()===1,'only manager created');
        $managerAccount=$pdo->query("SELECT a.staff_id,a.password_hash,a.session_key,a.enabled,a.must_change_password FROM gl_staff_accounts a JOIN hms_staff s ON s.id=a.staff_id WHERE s.staff_code='GL-SAMPLE-001'")->fetch();
        verifyHttp($managerAccount && password_verify($temp[1],$managerAccount['password_hash']) && (int)$managerAccount['must_change_password']===1,'generated password is hashed and must be changed');
        $again=request('staff_access.php',$managerSetup,$admin);
        verifyHttp(str_contains($again['body'],'Existing profile and login were preserved.') && !str_contains($again['body'],$temp[1]),'repeated setup preserves password without disclosing it');
        $managerAccountAfter=$pdo->query("SELECT a.staff_id,a.password_hash,a.session_key,a.enabled,a.must_change_password FROM gl_staff_accounts a JOIN hms_staff s ON s.id=a.staff_id WHERE s.staff_code='GL-SAMPLE-001'")->fetch();
        verifyHttp($managerAccountAfter===$managerAccount,'repeat provisioning does not reset account or session');
        verifyHttp(request('greenleaf_staff_details.php',$seed,$admin)['location']==='admin_dashboard.php#staff-details','add ten sample staff');
        $sampleRows=$pdo->query("SELECT s.id,s.staff_code,p.monthly_salary,p.start_time,p.end_time FROM hms_staff s JOIN gl_staff_profiles p ON p.staff_id=s.id WHERE s.staff_code LIKE 'GL-SAMPLE-%' ORDER BY s.staff_code")->fetchAll();
        verifyHttp(count($sampleRows)===10 && glCents((string)$sampleRows[0]['monthly_salary'])===9500000,'sample profiles and monthly salary');
        verifyHttp(glHours($sampleRows[6]['start_time'],$sampleRows[6]['end_time'])==='8h 0m','sample overnight shift');
        verifyHttp((int)$pdo->query("SELECT COUNT(*) FROM hms_staff_shifts sh JOIN hms_staff s ON s.id=sh.staff_id WHERE s.staff_code LIKE 'GL-SAMPLE-%'")->fetchColumn()===10,'ten planned sample shifts');
        verifyHttp((int)$pdo->query("SELECT COUNT(*) FROM gl_staff_attendance a JOIN hms_staff s ON s.id=a.staff_id WHERE s.staff_code LIKE 'GL-SAMPLE-%'")->fetchColumn()===0,'no fabricated attendance');
        verifyHttp(request('greenleaf_staff_details.php',$seed,$admin)['status']===303,'repeated sample import');
        verifyHttp((int)$pdo->query("SELECT COUNT(*) FROM hms_staff WHERE staff_code LIKE 'GL-SAMPLE-%'")->fetchColumn()===10,'no duplicate sample staff');
        $sampleId=(int)$sampleRows[0]['id'];
        $samplePage=request('greenleaf_payroll.php?staff_id='.$sampleId.'&month='.$month,null,$admin);
        verifyHttp(str_contains($samplePage['body'],'Sample staff') && str_contains($samplePage['body'],'Pay with demo card') && !str_contains($samplePage['body'],'Record actual payout'),'sample payroll shows demo only');
        $samplePay=['csrf'=>$adminCsrf,'action'=>'payment','staff_id'=>$sampleId,'month'=>$month,'mode'=>'actual','method'=>'card','amount'=>'20000.00','request_key'=>bin2hex(random_bytes(16)),'verified'=>'yes','receipt'=>'SAMPLE-CI'];
        verifyHttp(str_contains(request('greenleaf_payroll.php',$samplePay,$admin)['body'],'Sample staff accept demo payments only'),'actual payout blocked for sample staff');
        $samplePay['mode']='demo';$samplePay['request_key']=bin2hex(random_bytes(16));
        verifyHttp(request('greenleaf_payroll.php',$samplePay,$admin)['status']===303,'sample demo card pays salary');
        $sampleRow=array_values(array_filter(glPayrollRows($pdo,$month),fn($r)=>(int)$r['id']===$sampleId))[0];
        verifyHttp(glCents((string)$sampleRow['demo_salary'])-glCents((string)$sampleRow['demo_paid'])===7500000 && glCents((string)$sampleRow['actual_paid'])===0 && glRevenue($pdo,$month)===$actualBefore,'sample demo balance reduced, actual ledger unchanged');
        $dashboard=request('admin_dashboard.php?month='.$month,null,$admin);
        verifyHttp(str_contains($dashboard['body'],'10 sample staff') && str_contains($dashboard['body'],'Demo salary remaining') && str_contains($dashboard['body'],'75,000.00'),'sample staff and updated outstanding salary shown');
        // Staff portal: provision a sample account, force password change, isolate staff data,
        // and verify clock events appear in the administrator's attendance ledger.
        $staffPortalPath='staff_access.php?staff_id='.$sampleId;
        verifyHttp(request('staff_dashboard.php')['location']==='staff_login.php','staff dashboard requires separate session');
        verifyHttp(request($staffPortalPath,null,$sid)['location']==='admin_login.php','customer cannot manage staff credentials');
        verifyHttp($sampleId===(int)$managerAccount['staff_id'],'full sample roster preserves manager identity');
        $staffLoginSid=bin2hex(random_bytes(24));$staffLoginCsrf=bin2hex(random_bytes(32));
        session_id($staffLoginSid);session_start();$_SESSION=['csrf'=>$staffLoginCsrf];session_write_close();
        $login=request('login.php?portal=staff',['csrf'=>$staffLoginCsrf,'staff_code'=>$sampleRows[0]['staff_code'],'password'=>$temp[1]],$staffLoginSid);
        verifyHttp($login['location']==='staff_password.php','first login forces password change');
        $portalSid=rotatedStaffSession($login);
        verifyHttp(request('staff_dashboard.php',null,$portalSid)['location']==='staff_password.php','temporary password cannot view employee data');
        $changeCsrf=pageCsrf(request('staff_password.php',null,$portalSid));
        $newPassword=bin2hex(random_bytes(12));
        $change=request('staff_password.php',['csrf'=>$changeCsrf,'current'=>$temp[1],'new'=>$newPassword,'repeat'=>$newPassword],$portalSid);
        verifyHttp($change['location']==='dashboard.php','manager changes temporary password and opens shared user dashboard');
        $portalSid=rotatedStaffSession($change);
        $otherStaffId=(int)$sampleRows[1]['id'];
        $profilePage=request('staff_dashboard.php?view=profile&staff_id='.$otherStaffId,null,$portalSid);
        verifyHttp($profilePage['status']===200 && str_contains($profilePage['body'],$sampleRows[0]['staff_code']) && !str_contains($profilePage['body'],$sampleRows[1]['staff_code']),'profile ignores forged staff ID');
        $salaryPage=request('staff_dashboard.php?view=salary&staff_id='.$otherStaffId.'&month='.$month,null,$portalSid);
        verifyHttp(str_contains($salaryPage['body'],'75,000.00') && !str_contains($salaryPage['body'],'45,000.00') && !str_contains($salaryPage['body'],'Actual salary ·'),'own demo salary only');
        verifyHttp(request('admin_dashboard.php',null,$portalSid)['location']==='admin_login.php','manager session cannot access admin dashboard');
        verifyHttp(request('mybooking.php',null,$portalSid)['location']==='login.php','staff cannot access customer bookings');
        verifyHttp(request($staffPortalPath,null,$portalSid)['location']==='admin_login.php','manager cannot reset logins');
        $managerPage=request('manager_dashboard.php',null,$portalSid);
        verifyHttp(str_contains($managerPage['body'],'href="#gl-calendar"') && str_contains($managerPage['body'],'href="#gl-frontdesk"') && str_contains($managerPage['body'],'manager_operations.php?view=requests&amp;type=room_cleaning'),'manager gets role-scoped front desk and calendar');
        verifyHttp($managerPage['status']===200 && str_contains($managerPage['body'],'Room bookings') && str_contains($managerPage['body'],'Staff leave approvals') && !str_contains($managerPage['body'],'data-gl-nav="gl-payroll"') && !str_contains($managerPage['body'],'data-gl-nav="payment-records"'),'manager sidebar is scoped');
        foreach(['greenleaf_payroll.php','greenleaf_staff_details.php','greenleaf_admin_search.php?q=salary'] as $privatePath)verifyHttp(request($privatePath,null,$portalSid)['location']==='admin_login.php','financial and login pages are admin only');
        $managerCsrf=pageCsrf($managerPage);
        foreach(['cash','refund_record','rate_update','activity_prices','service_update'] as $blockedAction)verifyHttp(request('manager_action.php',['csrf'=>$managerCsrf,'action'=>$blockedAction],$portalSid)['status']===403,'manager forbidden financial action '.$blockedAction);
        verifyHttp(request('manager_shifts.php',['csrf'=>$managerCsrf,'action'=>'add_staff'],$portalSid)['status']===403,'manager cannot add staff profiles');
        verifyHttp(request('manager_shifts.php',null,$portalSid)['status']===200,'manager can manage shifts');
        $toggleRoom=$pdo->query("SELECT id,is_active FROM hms_rooms ORDER BY id LIMIT 1")->fetch();
        $toggle=['csrf'=>$managerCsrf,'action'=>'room_toggle','room_id'=>$toggleRoom['id']];
        verifyHttp(request('manager_action.php',$toggle,$portalSid)['location']==='manager_dashboard.php#gl-rooms','manager room action routes to manager dashboard');
        verifyHttp((int)$pdo->query("SELECT is_active FROM hms_rooms WHERE id=".(int)$toggleRoom['id'])->fetchColumn()===1-(int)$toggleRoom['is_active'],'manager toggles room');
        request('manager_action.php',$toggle,$portalSid);
        verifyHttp((int)$pdo->query("SELECT COUNT(*) FROM gl_manager_audit WHERE staff_id=".$sampleId." AND action='room_toggle'")->fetchColumn()===2,'manager actions separately audited');
        $portalCsrf=pageCsrf(request('staff_dashboard.php?view=attendance',null,$portalSid));
        $clock=['csrf'=>$portalCsrf,'action'=>'check_in','staff_id'=>$otherStaffId];
        verifyHttp(request('staff_dashboard.php?view=attendance',$clock,$portalSid)['location']==='staff_dashboard.php?view=attendance','staff check-in succeeds');
        $findClock=$pdo->prepare('SELECT staff_id,recorded_by,left_at FROM gl_staff_attendance WHERE staff_id=?');
        $findClock->execute([$sampleId]);$clockRow=$findClock->fetch();
        verifyHttp($clockRow && (int)$clockRow['recorded_by']===0 && $clockRow['left_at']===null,'check-in linked to own staff record');
        $findClock->execute([$otherStaffId]);verifyHttp(!$findClock->fetch(),'forged staff ID cannot clock in another employee');
        verifyHttp(str_contains(request('staff_dashboard.php?view=attendance',$clock,$portalSid)['body'],'An arrival is already recorded'),'duplicate staff check-in blocked');
        $pdo->prepare('UPDATE gl_staff_attendance SET arrived_at=DATE_SUB(arrived_at,INTERVAL 1 MINUTE) WHERE staff_id=?')->execute([$sampleId]);
        $clock['action']='check_out';
        verifyHttp(request('staff_dashboard.php?view=attendance',$clock,$portalSid)['status']===303,'staff check-out succeeds');
        $findClock->execute([$sampleId]);verifyHttp($findClock->fetch()['left_at']!==null,'staff departure saved');
        verifyHttp(str_contains(request('greenleaf_payroll.php?staff_id='.$sampleId.'&month='.$month,null,$admin)['body'],'Staff (self-reported)'),'admin sees staff attendance source');
        // Operations: staff and customer identities, leave approval, housekeeping and complaint lifecycle.
        $leavePath='staff_operations.php?view=leave';$workPath='staff_operations.php?view=work';
        $adminLeave='admin_operations.php?view=leave';$adminReq='admin_operations.php?view=requests';$managerLeave='manager_operations.php?view=leave';$managerReq='manager_operations.php?view=requests';
        verifyHttp(request($managerLeave,null,$portalSid)['status']===200,'manager may review leave');
        verifyHttp(request($adminReq,null,$sid)['location']==='admin_login.php','customer cannot administer requests');
        verifyHttp(request('guest_requests.php',null,$portalSid)['location']==='login.php','staff cannot see guest requests');
        $leaveDate=(new DateTimeImmutable('today',new DateTimeZone('Asia/Colombo')))->modify('+3 days')->format('Y-m-d');
        $leave=['csrf'=>$portalCsrf,'action'=>'apply','staff_id'=>$otherStaffId,'start_date'=>$leaveDate,'end_date'=>$leaveDate,'leave_type'=>'personal','reason'=>'CI leave approval'];
        verifyHttp(request($leavePath,$leave,$portalSid)['status']===303,'staff applies for leave');
        $lr=$pdo->query("SELECT * FROM gl_staff_leave_requests WHERE reason='CI leave approval'")->fetch();
        verifyHttp($lr && (int)$lr['staff_id']===$sampleId&&$lr['status']==='pending','leave starts pending for authenticated staff only');
        $leaveId=(int)$lr['id'];
        verifyHttp(str_contains(request($leavePath,$leave,$portalSid)['body'],'already have a pending or approved leave'),'overlapping application blocked');
        verifyHttp(str_contains(request($adminLeave,null,$admin)['body'],'CI leave approval'),'admin sees pending leave');
        verifyHttp(str_contains(request($managerLeave,['csrf'=>$portalCsrf,'id'=>$leaveId,'action'=>'approved','note'=>'Forged'],$portalSid)['body'],'Managers cannot decide their own leave'),'manager cannot self approve');
        verifyHttp(request($adminLeave,['csrf'=>$adminCsrf,'id'=>$leaveId,'action'=>'approved','note'=>'Approved by CI'],$admin)['status']===303,'admin approves leave');
        verifyHttp(str_contains(request($leavePath,null,$portalSid)['body'],'Approved by CI'),'staff sees decision');
        verifyHttp(str_contains(request($adminLeave,['csrf'=>$adminCsrf,'id'=>$leaveId,'action'=>'rejected','note'=>'Changed'],$admin)['body'],'already been decided'),'final decision protected');
        $leave['start_date']=$leave['end_date']=(new DateTimeImmutable($leaveDate))->modify('+2 days')->format('Y-m-d');
        $leave['reason']='CI leave rejection';
        verifyHttp(request($leavePath,$leave,$portalSid)['status']===303,'new leave application');
        $rejectId=(int)$pdo->query("SELECT id FROM gl_staff_leave_requests WHERE reason='CI leave rejection'")->fetchColumn();
        verifyHttp(request($adminLeave,['csrf'=>$adminCsrf,'id'=>$rejectId,'action'=>'rejected','note'=>'Coverage unavailable'],$admin)['status']===303,'admin rejects leave');
        verifyHttp(str_contains(request($leavePath,null,$portalSid)['body'],'Coverage unavailable'),'staff sees rejection reason');
        // Use a disposable reservation fixture (removed before normal booking regression).
        $fixtureRoom=(int)$pdo->query('SELECT id FROM hms_rooms ORDER BY id LIMIT 1')->fetchColumn();
        $fixtureDay=(new DateTimeImmutable('today',new DateTimeZone('Asia/Colombo')))->format('Y-m-d');
        $fixtureEnd=(new DateTimeImmutable($fixtureDay))->modify('+1 day')->format('Y-m-d');
        $pdo->prepare("INSERT INTO hms_bookings(reference,user_id,room_id,guest_name,guest_email,guest_phone,source,check_in,check_out,guests,status,room_amount,extras_amount,total_amount) VALUES(?,?,?,?,?,?,'website',?,?,1,'confirmed',1000,0,1000)")
            ->execute(['CI-OPS-'.bin2hex(random_bytes(5)),$users[0],$fixtureRoom,'CI Guest','ci-guest@example.invalid','+94770000000',$fixtureDay,$fixtureEnd]);
        $opsBooking=(int)$pdo->lastInsertId();
        try {
            $clean=['csrf'=>$csrf,'action'=>'submit','booking_id'=>$opsBooking,'request_type'=>'room_cleaning','description'=>'CI clean room'];
            $requestPage='guest_requests.php?booking_id='.$opsBooking;
            $advancePage=request($requestPage,null,$sid)['body'];
            verifyHttp(str_contains($advancePage,'data-status="confirmed" data-can-request="1" selected'),'confirmed booking enables services');
            foreach(['room_cleaning','maintenance','room_service','other','complaint'] as $type){
                verifyHttp(preg_match('/<option value="'.preg_quote($type,'/').'"(?![^>]*disabled)[^>]*>/',$advancePage)===1,'confirmed guest can select '.$type);
                if($type==='room_cleaning')continue;
                $advance=$clean;$advance['request_type']=$type;$advance['description']='CI advance '.$type;
                verifyHttp(request('guest_requests.php',$advance,$sid)['status']===303,'confirmed guest submits '.$type);
                $advanceId=(int)$pdo->query("SELECT MAX(id) FROM gl_guest_requests WHERE booking_id=".$opsBooking)->fetchColumn();
                verifyHttp(request('guest_requests.php',['csrf'=>$csrf,'action'=>'cancel','request_id'=>$advanceId],$sid)['status']===303,'guest cancels advance '.$type);
            }
            $invalidAdvance=$clean;$invalidAdvance['request_type']='maintenance';$invalidAdvance['description']='';
            $invalidPage=request('guest_requests.php',$invalidAdvance,$sid)['body'];
            verifyHttp(str_contains($invalidPage,'Enter text up to')&&preg_match('/<option value="maintenance" selected(?:\s|>)/',$invalidPage)===1,'request selection is retained after validation error');
            verifyHttp(request('guest_requests.php',$clean,$sid)['status']===303,'confirmed guest submits advance cleaning');
            $advanceTask=(int)$pdo->query("SELECT MAX(id) FROM gl_guest_requests WHERE booking_id=".$opsBooking)->fetchColumn();
            verifyHttp(str_contains(request($adminReq,null,$admin)['body'],'Advance service request: keep pending'),'admin sees advance cleaning');
            verifyHttp(str_contains(request($adminReq,['csrf'=>$adminCsrf,'id'=>$advanceTask,'action'=>'assign','staff_id'=>$sampleId,'priority'=>'normal','note'=>''],$admin)['body'],'has not checked in yet'),'advance cleaning cannot start before arrival');
            verifyHttp(str_contains(request('guest_requests.php',null,$sid)['body'],'Advance request received'),'customer sees advance request status');
            $pdo->prepare("UPDATE hms_bookings SET status='checked_in',checked_in_at=UTC_TIMESTAMP() WHERE id=?")->execute([$opsBooking]);
            $forged=$clean;$forged['csrf']=$otherCsrf;
            verifyHttp(str_contains(request('guest_requests.php',$forged,$other)['body'],'not available for that reservation'),'customer cannot submit for another booking');
            $badCsrf=$clean;$badCsrf['csrf']='bad';
            verifyHttp(request('guest_requests.php',$badCsrf,$sid)['status']===403,'guest request requires CSRF');
            $task=$advanceTask;
            verifyHttp($task>0 && str_contains(request('guest_requests.php',$clean,$sid)['body'],'already exists'),'duplicate open task blocked');
            verifyHttp(!str_contains(request('guest_requests.php',null,$other)['body'],'CI clean room'),'guest cannot see another booking request');
            verifyHttp(str_contains(request($adminReq,null,$admin)['body'],'CI clean room'),'admin sees cleaning job');
            verifyHttp(str_contains(request('greenleaf_admin_search.php?q=CI+clean+room&category=requests',null,$admin)['body'],'CI clean room'),'global search finds job');
            $assignment=['csrf'=>$adminCsrf,'id'=>$task,'action'=>'assign','staff_id'=>$sampleId,'priority'=>'high','note'=>'Cleaning scheduled'];
            verifyHttp(str_contains(request($adminReq,$assignment,$admin)['body'],'housekeeping department'),'cannot assign cleaning to wrong department');
            $houseId=(int)$sampleRows[5]['id'];
            $houseAccess=request('staff_access.php?staff_id='.$houseId,['csrf'=>$adminCsrf,'action'=>'enable'],$admin);
            verifyHttp(preg_match('/readonly autocomplete="off" value="([a-f0-9]{24})"/',$houseAccess['body'],$houseTemp)===1,'housekeeper login enabled');
            $houseLoginSid=bin2hex(random_bytes(24));$houseLoginCsrf=bin2hex(random_bytes(32));
            session_id($houseLoginSid);session_start();$_SESSION=['csrf'=>$houseLoginCsrf];session_write_close();
            $houseLogin=request('staff_login.php',['csrf'=>$houseLoginCsrf,'staff_code'=>$sampleRows[5]['staff_code'],'password'=>$houseTemp[1]],$houseLoginSid);
            $houseSid=rotatedStaffSession($houseLogin);
            verifyHttp(request($workPath,null,$houseSid)['location']==='staff_password.php','temporary password blocks work access');
            $houseChange=request('staff_password.php',['csrf'=>pageCsrf(request('staff_password.php',null,$houseSid)),'current'=>$houseTemp[1],'new'=>bin2hex(random_bytes(12)),'repeat'=>'invalid'],$houseSid);
            verifyHttp($houseChange['status']===200,'password mismatch remains on form');
            $housePass=bin2hex(random_bytes(12));
            $houseChange=request('staff_password.php',['csrf'=>pageCsrf(request('staff_password.php',null,$houseSid)),'current'=>$houseTemp[1],'new'=>$housePass,'repeat'=>$housePass],$houseSid);
            $houseSid=rotatedStaffSession($houseChange);verifyHttp(request('manager_dashboard.php',null,$houseSid)['status']===403,'ordinary staff denied manager dashboard');verifyHttp(request($managerLeave,null,$houseSid)['status']===403,'ordinary staff denied leave decisions');$houseCsrf=pageCsrf(request($workPath,null,$houseSid));
            $assignment['staff_id']=$houseId;$assignment['csrf']=$portalCsrf;
            verifyHttp(request($managerReq,$assignment,$portalSid)['status']===303,'manager assigns housekeeping');$assignment['csrf']=$adminCsrf;
            verifyHttp(str_contains(request($workPath,null,$houseSid)['body'],'CI clean room'),'assigned housekeeper sees job');
            verifyHttp(!str_contains(request($workPath,null,$portalSid)['body'],'CI clean room'),'other staff cannot view job');
            verifyHttp(str_contains(request($workPath,['csrf'=>$portalCsrf,'request_id'=>$task,'action'=>'start','note'=>'Forged'],$portalSid)['body'],'not assigned to you'),'other staff cannot progress job');
            $state=$pdo->prepare('SELECT status FROM gl_guest_requests WHERE id=?');
            verifyHttp(request($workPath,['csrf'=>$houseCsrf,'request_id'=>$task,'action'=>'start','note'=>'Cleaning started'],$houseSid)['status']===303,'assigned staff starts work');
            $state->execute([$task]);verifyHttp($state->fetchColumn()==='in_progress','work in progress persisted');
            $houseLeave=['csrf'=>$houseCsrf,'action'=>'apply','start_date'=>$fixtureDay,'end_date'=>$fixtureDay,'leave_type'=>'personal','reason'=>'CI current leave'];
            verifyHttp(request($leavePath,$houseLeave,$houseSid)['status']===303,'housekeeper applies today');
            $houseLeaveId=(int)$pdo->query("SELECT id FROM gl_staff_leave_requests WHERE reason='CI current leave'")->fetchColumn();
            verifyHttp(str_contains(request($adminLeave,['csrf'=>$adminCsrf,'id'=>$houseLeaveId,'action'=>'approved','note'=>''],$admin)['body'],'Reassign or close'),'active work blocks leave approval today');
            verifyHttp(request($workPath,['csrf'=>$houseCsrf,'request_id'=>$task,'action'=>'finish','note'=>'Cleaning completed'],$houseSid)['status']===303,'assigned staff finishes work');
            $state->execute([$task]);verifyHttp($state->fetchColumn()==='resolved','work resolved');
            $guestProgress=request('guest_requests.php',null,$sid);
            verifyHttp(str_contains($guestProgress['body'],'Cleaning completed')&&str_contains($guestProgress['body'],'Resolved')&&!str_contains($guestProgress['body'],$sampleRows[5]['staff_code']),'guest sees progress without employee details');
            verifyHttp(request($managerLeave,['csrf'=>$portalCsrf,'id'=>$houseLeaveId,'action'=>'approved','note'=>''],$portalSid)['status']===303,'manager approves after active work resolved');
            verifyHttp(request('guest_requests.php',$clean,$sid)['status']===303,'new cleaning request after completion');
            $task2=(int)$pdo->query("SELECT MAX(id) FROM gl_guest_requests WHERE booking_id=".$opsBooking)->fetchColumn();
            $assignment['id']=$task2;
            verifyHttp(str_contains(request($adminReq,$assignment,$admin)['body'],'on approved leave'),'cannot assign staff on approved leave');
            verifyHttp(request('guest_requests.php',['csrf'=>$csrf,'action'=>'cancel','request_id'=>$task2],$sid)['status']===303,'guest cancels pending request');
            $complaint=$clean;$complaint['request_type']='complaint';$complaint['description']='CI private complaint';
            verifyHttp(request('guest_requests.php',$complaint,$sid)['status']===303,'customer submits complaint');
            $complaintId=(int)$pdo->query("SELECT MAX(id) FROM gl_guest_requests WHERE booking_id=".$opsBooking)->fetchColumn();
            $assignment['id']=$complaintId;$assignment['staff_id']=$sampleId;
            verifyHttp(str_contains(request($adminReq,$assignment,$admin)['body'],'Complaints are handled privately'),'complaints stay with admin');
            verifyHttp(request($adminReq,['csrf'=>$adminCsrf,'id'=>$complaintId,'action'=>'acknowledge','priority'=>'urgent','note'=>'Investigating'],$admin)['status']===303,'admin acknowledges complaint');
            verifyHttp(request($adminReq,['csrf'=>$adminCsrf,'id'=>$complaintId,'action'=>'resolve','priority'=>'urgent','note'=>'Complaint addressed'],$admin)['status']===303,'admin resolves complaint');
            verifyHttp(str_contains(request('guest_requests.php',null,$sid)['body'],'Complaint addressed'),'guest sees complaint resolution');
            verifyHttp(!str_contains(request($workPath,null,$houseSid)['body'],'CI private complaint'),'staff cannot see private complaint');
            verifyHttp((int)$pdo->query('SELECT COUNT(*) FROM gl_guest_request_events WHERE request_id='.$task)->fetchColumn()===4,'cleaning timeline includes four transitions');
            verifyHttp((float)$pdo->query('SELECT total_amount FROM hms_bookings WHERE id='.$opsBooking)->fetchColumn()===1000.0,'service requests do not change bill');
            $pdo->prepare("UPDATE hms_bookings SET status='completed' WHERE id=?")->execute([$opsBooking]);
            $pastPage=request($requestPage,null,$sid)['body'];
            verifyHttp(str_contains($pastPage,'data-status="completed" data-can-request="0" selected'),'completed booking limits services');
            verifyHttp(preg_match('/<option value="room_cleaning"[^>]*disabled/',$pastPage)===1 && preg_match('/<option value="complaint"(?![^>]*disabled)[^>]*>/',$pastPage)===1,'completed guest only has complaint option');
            verifyHttp(str_contains(request('guest_requests.php',$clean,$sid)['body'],'not available for that reservation'),'completed reservation cannot submit service');
            verifyHttp(request('guest_requests.php',$complaint,$sid)['status']===303,'completed reservation can submit complaint');

            @unlink(getenv('HOTEL_TEST_SESSION_DIR').'/sess_'.$houseSid);
        }finally{
            $pdo->prepare('DELETE FROM hms_audit WHERE booking_id=?')->execute([$opsBooking]);
            $pdo->prepare('DELETE FROM hms_bookings WHERE id=?')->execute([$opsBooking]);
        }
        verifyHttp(request($staffPortalPath,['csrf'=>$adminCsrf,'action'=>'disable'],$admin)['status']===303,'administrator disables access');
        verifyHttp(request('staff_dashboard.php',null,$portalSid)['location']==='staff_login.php','disabled account revokes session immediately');
        verifyHttp(request('manager_dashboard.php',null,$portalSid)['location']==='login.php?portal=staff','disabled manager denied operations');
        $managerDisabled=$pdo->query("SELECT enabled,session_key,password_hash FROM gl_staff_accounts WHERE staff_id=".$sampleId)->fetch();
        $repeatedDisabled=request('staff_access.php',$managerSetup,$admin);
        verifyHttp(str_contains($repeatedDisabled['body'],'Existing profile and login were preserved.') && str_contains($repeatedDisabled['body'],'Not enabled'),'demo manager setup does not re-enable disabled account');
        $managerDisabledAfter=$pdo->query("SELECT enabled,session_key,password_hash FROM gl_staff_accounts WHERE staff_id=".$sampleId)->fetch();
        verifyHttp($managerDisabled===$managerDisabledAfter && (int)$managerDisabledAfter['enabled']===0,'disabled account and changed password stay intact');

        // Full fictional staff data adds the maintenance department, historical attendance, leave, and demo-only pay.
        $actualBeforeFull=glRevenue($pdo,$month);
        $fullSeed=['csrf'=>$adminCsrf,'action'=>'seed_staff_demo'];
        verifyHttp(request('greenleaf_staff_details.php',$fullSeed,$admin)['location']==='admin_dashboard.php#staff-details','full staff demo seed');
        verifyHttp((int)$pdo->query("SELECT COUNT(*) FROM hms_staff WHERE staff_code LIKE 'GL-SAMPLE-%'")->fetchColumn()===11,'expanded sample staff roster');
        verifyHttp((int)$pdo->query("SELECT COUNT(*) FROM gl_staff_attendance a JOIN hms_staff s ON s.id=a.staff_id WHERE s.staff_code LIKE 'GL-SAMPLE-%'")->fetchColumn()>20,'fictional past attendance created for sample identities');
        verifyHttp((int)$pdo->query("SELECT COUNT(DISTINCT status) FROM gl_staff_leave_requests WHERE reason LIKE 'DEMO STAFF %'")->fetchColumn()===4,'demo leave decision examples');
        verifyHttp((int)$pdo->query("SELECT COUNT(*) FROM gl_salary_payments WHERE mode='demo' AND receipt_reference LIKE 'DEMO-SAL-SEED-%'")->fetchColumn()>0,'sample simulated salary payments');
        verifyHttp(glRevenue($pdo,$month)===$actualBeforeFull,'demo does not modify actual revenue');
        $countDemo=function()use($pdo){
            return array_map(fn($t)=>(int)$pdo->query("SELECT COUNT(*) FROM ".$t)->fetchColumn(),['hms_staff','hms_staff_shifts','gl_staff_attendance','gl_staff_leave_requests','gl_salary_months','gl_salary_payments']);
        };
        $beforeRepeat=$countDemo();
        verifyHttp(request('greenleaf_staff_details.php',$fullSeed,$admin)['status']===303&&$countDemo()===$beforeRepeat,'full demo seeder idempotent');
        verifyHttp(str_contains(request('admin_operations.php?view=requests&type=maintenance',null,$admin)['body'],'Demo staff duty assignments'),'demo work displayed separately');
        @unlink(getenv('HOTEL_TEST_SESSION_DIR').'/sess_'.$portalSid);
    } finally {
        $sampleIds=$pdo->query("SELECT id FROM hms_staff WHERE staff_code LIKE 'GL-SAMPLE-%'")->fetchAll(PDO::FETCH_COLUMN);
        foreach($sampleIds as $sampleId){
            foreach(['gl_manager_audit','gl_staff_leave_requests','gl_salary_payments','gl_salary_months','gl_staff_attendance','gl_staff_profiles','hms_staff_shifts','hms_staff_services'] as $table)
                $pdo->prepare('DELETE FROM '.$table.' WHERE staff_id=?')->execute([$sampleId]);
            $pdo->prepare('DELETE FROM hms_staff WHERE id=?')->execute([$sampleId]);
        }
        $pdo->prepare("DELETE FROM hms_audit WHERE admin_id=? AND booking_id IS NULL")->execute([$users[2]]);
    }

    verifyHttp(customerPhone('077 123 4567')==='+94771234567' && customerPhone('+94 77-123-4567')==='+94771234567' && customerPhone('abc')===null,'normalize customer phone');
    verifyHttp(loginAccount('0770000000',false)===null,'shared numbers require email');
    $testPassword=bin2hex(random_bytes(14)).'X!';
    $testPhone='07'.random_int(10000000,99999999);
    $pdo->prepare('UPDATE hms_users SET phone=?,password_hash=? WHERE id=?')->execute([customerPhone($testPhone),password_hash($testPassword,PASSWORD_DEFAULT),$users[0]]);
    $account=loginAccount($testPhone,false);
    verifyHttp((int)$account['id']===$users[0] && loginAccount($testPhone,true)===null,'phone login belongs to customer only');
    verifyHttp((int)loginAccount($account['email'],false)['id']===$users[0],'email fallback');
    $anon=bin2hex(random_bytes(24));
    $token=bin2hex(random_bytes(32));
    session_id($anon);session_start();$_SESSION=['csrf'=>$token];session_write_close();
    $loginRoom=(int)$pdo->query("SELECT id FROM hms_rooms WHERE is_active=1 ORDER BY id LIMIT 1")->fetchColumn();
    $loginDay=(new DateTimeImmutable('today',new DateTimeZone('Asia/Colombo')))->format('Y-m-d');
    $loginOut=(new DateTimeImmutable('tomorrow',new DateTimeZone('Asia/Colombo')))->format('Y-m-d');
    // Legacy/pre-login query dates must not be selected after authentication.
    $loginPath='login.php?room_id='.$loginRoom.'&check_in='.$loginDay.'&check_out='.$loginOut;
    $response=request($loginPath,['email'=>$testPhone,'password'=>$testPassword,'csrf'=>$token],$anon);
    verifyHttp($response['location']==='verify_otp.php','phone and password require email OTP');
    $otpCheck=$pdo->prepare("SELECT COUNT(*) FROM hms_notifications WHERE event_name='otp' AND recipient=? AND status='sent'");
    $otpCheck->execute([$account['email']]);
    verifyHttp((int)$otpCheck->fetchColumn()===1,'OTP sent to registered email');
    verifyHttp(preg_match('/greenleaf_hms=([^;]+)/',$response['cookie'],$customerOtpMatch)===1,'customer OTP rotates session');
    $customerOtpSid=$customerOtpMatch[1];
    $customerOtpForm=request('verify_otp.php',null,$customerOtpSid);
    $pdo->prepare('UPDATE hms_otps SET code_hash=? WHERE user_id=? AND used_at IS NULL')->execute([password_hash('123456',PASSWORD_DEFAULT),$users[0]]);
    $customerVerified=request('verify_otp.php',['csrf'=>pageCsrf($customerOtpForm),'code'=>'123456','action'=>'verify'],$customerOtpSid);
    verifyHttp($customerVerified['location']==='bookroom.php?id='.$loginRoom,'OTP keeps selected room but drops pre-login dates');
    verifyHttp(preg_match('/greenleaf_hms=([^;]+)/',$customerVerified['cookie'],$customerLoggedMatch)===1,'customer OTP login rotates session');
    $customerLogged=$customerLoggedMatch[1];$sessions[]=[$customerLogged,''];
    $customerFreshRoom=request($customerVerified['location'],null,$customerLogged)['body'];
    verifyHttp(str_contains($customerFreshRoom,'name="check_in" min="'.$loginDay.'" value=""') && str_contains($customerFreshRoom,'name="check_out" min="'.$loginOut.'" value=""') && !str_contains($customerFreshRoom,'Continue to booking'),'post-OTP room dates start blank');
    $resetSid=bin2hex(random_bytes(24));
    $csrfReset=bin2hex(random_bytes(32));
    session_id($resetSid);session_start();$_SESSION=['csrf'=>$csrfReset];session_write_close();
    request('forgot_password.php',['csrf'=>$csrfReset,'email'=>$account['email']],$resetSid);
    $lifetime=$pdo->prepare('SELECT TIMESTAMPDIFF(SECOND,created_at,expires_at) FROM hms_password_resets WHERE user_id=? ORDER BY id DESC LIMIT 1');
    $lifetime->execute([$users[0]]);
    verifyHttp((int)$lifetime->fetchColumn()===600,'reset link expires after exactly ten minutes');
    $rawReset=bin2hex(random_bytes(32));
    $pdo->prepare("UPDATE hms_password_resets SET token_hash=?,created_at=UTC_TIMESTAMP()-INTERVAL 10 MINUTE,expires_at=UTC_TIMESTAMP()+INTERVAL 20 MINUTE WHERE user_id=?")->execute([hash('sha256',$rawReset),$users[0]]);
    $resetPage='reset_password.php?token='.$rawReset;
    verifyHttp(str_contains(request($resetPage,null,$resetSid)['body'],'Invalid or expired reset link'),'reject old thirty-minute links at ten minutes');
    $pw=bin2hex(random_bytes(11)).'Aa1!';
    $resetPost=['csrf'=>$csrfReset,'token'=>$rawReset,'password'=>$pw,'confirm_password'=>$pw];
    verifyHttp(str_contains(request('reset_password.php',$resetPost,$resetSid)['body'],'Invalid or expired reset link'),'reject expired reset submission');
    $pdo->prepare("UPDATE hms_password_resets SET created_at=UTC_TIMESTAMP()-INTERVAL 9 MINUTE WHERE user_id=?")->execute([$users[0]]);
    verifyHttp(str_contains(request($resetPage,null,$resetSid)['body'],'name="confirm_password"'),'fresh token accepted');
    verifyHttp(str_contains(request('reset_password.php',$resetPost,$resetSid)['body'],'Password changed successfully'),'reset succeeds before expiry');
    verifyHttp(str_contains(request($resetPage)['body'],'Invalid or expired reset link'),'token cannot be reused');
    $snapshot=$pdo->query("SELECT id,price FROM hms_services WHERE code IN ('pool','spa') ORDER BY id")->fetchAll(PDO::FETCH_KEY_PAIR);
    verifyHttp(count($snapshot)===2,'sample activities available');
    [$first,$second]=array_keys($snapshot);
    try {
        $pdo->exec("UPDATE hms_services SET price=0 WHERE id=$first");
        $pdo->exec("UPDATE hms_services SET price=99 WHERE id=$second");
        $page=request('admin_dashboard.php',null,$admin);
        verifyHttp(str_contains($page['body'],'Save activity prices') && str_contains($page['body'],'prices['.$first.']'),'admin price setup');
        $set=['action'=>'activity_prices','csrf'=>$adminCsrf,'prices'=>[$first=>'1000.50',$second=>'invalid']];
        verifyHttp(request('admin_action.php',$set,$admin)['location']==='admin_dashboard.php#gl-activities','invalid activity form returns to activities');
        $rate=static fn($id)=>(float)$pdo->query("SELECT price FROM hms_services WHERE id=".(int)$id)->fetchColumn();
        verifyHttp($rate($first)===0.0,'invalid batch rolled back');
        $set['prices'][$second]='2000';
        request('admin_action.php',array_replace($set,['csrf'=>$csrf]),$sid);
        verifyHttp($rate($first)===0.0,'customers cannot change prices');
        verifyHttp(request('admin_action.php',$set,$admin)['location']==='admin_dashboard.php#gl-activities','saved activity prices return to activities');
        verifyHttp($rate($first)===1000.5 && $rate($second)===99.0,'save only zero prices');
    } finally {
        foreach ($snapshot as $key=>$old) $pdo->prepare('UPDATE hms_services SET price=? WHERE id=?')->execute([$old,$key]);
        $pdo->prepare("DELETE FROM hms_audit WHERE admin_id=? AND action='activity_prices'")->execute([$users[2]]);
    }
    $room=$pdo->query("SELECT * FROM hms_rooms WHERE is_active=1 ORDER BY id LIMIT 1")->fetch();
    $services=$pdo->query("SELECT * FROM hms_services WHERE is_active=1 ORDER BY id LIMIT 2")->fetchAll();
    verifyHttp(count($services)===2,'activities seeded');
    $in=(new DateTimeImmutable('today',new DateTimeZone('Asia/Colombo')))->format('Y-m-d');
    $out=(new DateTimeImmutable('tomorrow',new DateTimeZone('Asia/Colombo')))->format('Y-m-d');
    $roomLink='bookroom.php?id='.$room['id'].'&check_in='.$in.'&check_out='.$out;
    $publicRoom=request($roomLink)['body'];
    verifyHttp(str_contains($publicRoom,'Sign in to book') && !str_contains($publicRoom,'name="check_in"') && !str_contains($publicRoom,'name="check_out"') && !str_contains($publicRoom,'Continue to booking'),'anonymous room ignores dates and requires login');
    $publicRooms=request('rooms.php?check_in='.$in.'&check_out='.$out)['body'];
    verifyHttp(!str_contains($publicRooms,'name="check_in"') && !str_contains($publicRooms,'rooms available</strong>') && str_contains($publicRooms,'View room'),'anonymous room catalogue has no date inputs');
    foreach([1=>'Room 101',2=>'Room 201',3=>'Room 301'] as $floor=>$expectedRoom){
        $floorPage=request('rooms.php?floor='.$floor)['body'];
        verifyHttp(str_contains($floorPage,'id="level'.$floor.'"')&&str_contains($floorPage,$expectedRoom),'selected floor displays its own rooms');
        foreach([0,1,2,3] as $otherFloor)if($otherFloor!==$floor)verifyHttp(!str_contains($floorPage,'id="level'.$otherFloor.'"'),'unselected floor hidden');
    }
    $floorPage=request('rooms.php?floor=2&check_in='.$in.'&check_out='.$out,null,$sid)['body'];
    verifyHttp(str_contains($floorPage,'name="floor" value="2"')&&str_contains($floorPage,'floor=3#level3')&&!str_contains($floorPage,'id="level1"'),'floor navigation preserves date selection');

    foreach(['index.php','rooms.php','bookroom.php?id='.$room['id']] as $datePage){
        $blank=request($datePage,null,$sid)['body'];
        verifyHttp(str_contains($blank,'name="check_in" min="'.$in.'" value=""') && str_contains($blank,'name="check_out" min="'.$out.'" value=""') && !str_contains($blank,'Continue to booking'),'customer manually chooses dates on '.$datePage);
    }
    verifyHttp(request('booking.php?room_id='.$room['id'].'&check_in='.$in.'&check_out='.$out)['location']==='login.php?room_id='.$room['id'],'direct unauthenticated booking drops date parameters');
    $badDates=request('bookroom.php?id='.$room['id'].'&check_in='.$out.'&check_out='.$in,null,$sid)['body'];
    verifyHttp(str_contains($badDates,'alert error') && !str_contains($badDates,'Continue to booking'),'invalid explicit dates cannot continue');
    $adminBook=request($roomLink,null,$admin)['body'];
    verifyHttp(str_contains($adminBook,'Sign in to book') && !str_contains($adminBook,'admin_dashboard.php') && !str_contains($adminBook,'Make reception booking'),'admin cookie alone is anonymous on public booking');
    $mixed='greenleaf_admin='.$admin.'; greenleaf_hms='.$sid;
    $customerBook=request($roomLink,null,null,$mixed)['body'];
    verifyHttp(str_contains($customerBook,'Continue to booking') && !str_contains($customerBook,'admin_dashboard.php') && !str_contains($customerBook,'Make reception booking'),'customer booking uses customer identity even with admin cookie present');
    verifyHttp(request('admin_dashboard.php',null,null,$mixed)['status']===200,'admin dashboard uses admin cookie while customer signed in');
    verifyHttp(request('admin_action.php',['csrf'=>$csrf,'action'=>'room_toggle','room_id'=>$room['id']],null,$mixed)['status']===403,'customer CSRF cannot authorize admin action even when both cookies exist');
    verifyHttp(request('admin_dashboard.php',null,null,'greenleaf_admin='.$sid)['location']==='admin_login.php','copied customer session cannot authenticate admin');
    verifyHttp(request('login.php',null,null,'greenleaf_hms='.$admin)['status']===200,'copied admin session cannot authenticate customer');
    [$logoutAdmin,$logoutCsrf]=sessionFor($users[2],'admin');
    $loggedOut=request('admin_logout.php',['csrf'=>$logoutCsrf],null,'greenleaf_admin='.$logoutAdmin.'; greenleaf_hms='.$sid);
    verifyHttp($loggedOut['location']==='admin_login.php','admin logout returns to admin login');
    verifyHttp(str_contains(request($roomLink,null,$sid)['body'],'Continue to booking'),'admin logout does not affect customer');
    @unlink(getenv('HOTEL_TEST_SESSION_DIR').'/sess_'.$logoutAdmin);
    [$logoutCustomer,$logoutCustomerCsrf]=sessionFor($users[0],'customer');
    $loggedOut=request('logout.php',['csrf'=>$logoutCustomerCsrf],null,'greenleaf_admin='.$admin.'; greenleaf_hms='.$logoutCustomer);
    verifyHttp($loggedOut['location']==='index.php' && request('admin_dashboard.php',null,$admin)['status']===200,'customer logout does not affect admin');
    verifyHttp(request('booking.php?room_id='.$room['id'])['status']===303,'anonymous booking requires auth');
    verifyHttp(str_contains(request('activities.php')['body'],'Swimming Pool') && str_contains(request('rooms.php')['body'],'Swimming Pool'),'swimming pool shown in directory');
    verifyHttp(request('booking.php',['room_id'=>$room['id'],'check_in'=>$in,'check_out'=>$out,'guests'=>1,'csrf'=>'bad'],$sid)['status']===403,'invalid form token rejected');
    $single=request('bookroom.php?id='.$room['id'],null,$sid)['body'];
    foreach(['contact_name','contact_email','contact_phone','check_in','check_out','guests'] as $field)verifyHttp(str_contains($single,'name="'.$field.'"'),'one reservation form contains '.$field);
    verifyHttp(str_contains(request('booking.php',['room_id'=>$room['id'],'check_in'=>$in,'check_out'=>$out,'guests'=>1,'contact_phone'=>'123','csrf'=>$csrf],$sid)['body'],'Enter a valid mobile number'),'invalid contact stays on the booking form');
    verifyHttp(request('booking.php',['room_id'=>$room['id'],'check_in'=>$in,'check_out'=>$out,'guests'=>1,'contact_name'=>'Booking contact snapshot','contact_phone'=>$testPhone,'csrf'=>$csrf],$sid)['location']==='booking_activities.php','stay and contact selection');
    $contact=request('booking.php?room_id='.$room['id'],null,$sid);
    verifyHttp(str_contains($contact['body'],$account['email']) && str_contains($contact['body'],customerPhone($testPhone)),'guest contact displayed');
    $picker=request('booking_activities.php',null,$sid);
    verifyHttp($picker['status']===200 && str_contains($picker['body'],'Review booking') && str_contains($picker['body'],'</html>'),'complete activity picker rendered');
    verifyHttp(str_contains($picker['body'],'images.unsplash.com/photo-') && str_contains($picker['body'],'View details') && is_file(dirname(__DIR__).'/activity-photos.webp'),'activity gallery with offline fallback');
    foreach($services as $service) {
        verifyHttp(str_contains($picker['body'],'name="services[]" value="'.$service['id'].'"') && str_contains($picker['body'],h($service['name'])) && str_contains($picker['body'],money($service['price'])),'activity name, price and checkbox rendered');
    }
    verifyHttp(request('booking_activities.php',['room_only'=>1,'services'=>array_column($services,'id'),'csrf'=>$csrf],$sid)['location']==='booking_payment.php','skip extras');
    verifyHttp(str_contains(request('booking_payment.php',null,$sid)['body'],'No extra services selected'),'skip removes selections');
    verifyHttp(request('booking_activities.php',['services'=>array_column($services,'id'),'csrf'=>$csrf],$sid)['location']==='booking_payment.php','multiple activities');
    $edited=request('booking_activities.php',null,$sid);
    verifyHttp(substr_count($edited['body'],' checked>')===2,'returning to activities retains both selections');
    $review=request('booking_payment.php',null,$sid);
    verifyHttp($review['status']===200 && preg_match('/name="quoted_total" value="([0-9.]+)"/',$review['body'],$m)===1,'server quote displayed');
    verifyHttp(str_contains($review['body'],'Booking contact snapshot')&&!str_contains($review['body'],'name="contact_phone"')&&!str_contains($review['body'],'name="contact_name"'),'review uses saved contact without a second editable form');
    $quote=$m[1];
    // Existing local phone formats must still reserve a room and be usable for SMS.
    $pdo->prepare('UPDATE hms_users SET phone=? WHERE id=?')->execute([$testPhone,$users[0]]);
    $tampered=request('booking_payment.php',['csrf'=>$csrf,'quoted_total'=>'0.01'],$sid);
    verifyHttp($tampered['status']===200 && str_contains($tampered['body'],'Prices changed'),'tampered bill rejected');
    $id=followBooking(request('booking_payment.php',['csrf'=>$csrf,'quoted_total'=>$quote],$sid));$ids[]=$id;
    verifyHttp(booking($id)['guest_phone']===customerPhone($testPhone)&&booking($id)['guest_name']==='Booking contact snapshot','international SMS destination and customer contact snapshot saved');
    verifyHttp(count(bookingExtras($id))===2 && booking($id)['status']==='held','booking and activity snapshot stored');
    $deskPage=request('admin_dashboard.php?calendar_date='.$in.'&room_search='.rawurlencode((string)$room['room_number']),null,$admin);
    verifyHttp($deskPage['status']===200 && str_contains($deskPage['body'],'desk-slot held') && str_contains($deskPage['body'],'data-hold-seconds') && str_contains($deskPage['body'],'admin_dashboard.php?booking='.$id.'#gl-bookings'),'active hold displayed in week calendar and links to booking');
    $deskFocused=request('admin_dashboard.php?booking='.$id,null,$admin);
    verifyHttp($deskFocused['status']===200 && str_contains($deskFocused['body'],'Show recent bookings'),'calendar booking filter renders real booking');
    $prefill=request('admin_dashboard.php?room='.$room['id'].'&arrival='.$in,null,$admin);
    verifyHttp($prefill['status']===200 && str_contains($prefill['body'],'value="'.$room['id'].'" selected') && str_contains($prefill['body'],'name="check_in" required min="'.$in.'" value="'.$in.'"'),'calendar available slot preselects room and dates');

    $blocked=request($roomLink,null,$other)['body'];
    verifyHttp(str_contains($blocked,'Not available for these dates')&&str_contains($blocked,'Next available for this stay:'),'active hold blocks other guests and displays next date');
    $catalogue=request('rooms.php?check_in='.$in.'&check_out='.$out,null,$other)['body'];
    verifyHttp(str_contains($catalogue,'Not available')&&str_contains($catalogue,'Next available for this stay:'),'catalogue shows blocked and next available dates');
    verifyHttp(str_contains(request($roomLink,null,$sid)['body'],'Resume your booking'),'hold owner can resume');
    verifyHttp(str_contains(request('booking.php',['room_id'=>$room['id'],'check_in'=>$in,'check_out'=>$out,'guests'=>1,'csrf'=>$otherCsrf],$other)['body'],'Room not available for these dates'),'server rejects occupied room');
    verifyHttp(request('booking_details.php?id='.$id,null,$other)['status']===403,'other guest cannot read reservation');
    verifyHttp(request('admin_booking_details.php?id='.$id,null,$admin)['status']===200,'admin receipt is accessible only on separate administrative route');
    verifyHttp(request('admin_booking_details.php?id='.$id,null,$sid)['location']==='admin_login.php','customer cannot open admin receipt');
    verifyHttp(request('booking_details.php?id='.$id,null,$admin)['location']==='login.php','admin cookie does not open public receipt');
    $payments=request('payment.php?id='.$id,null,$sid);
    $path='payment.php?id='.$id;
    verifyHttp($payments['status']===200 && str_contains($payments['body'],'Normal payment at reception') && str_contains($payments['body'],'Local payment demo') && str_contains($payments['body'],'Room reserved temporarily'),'payment choices and hold countdown');
    verifyHttp(str_contains(request($path,null,$sid)['body'],'Enter card details'),'guest demo card preview');
    foreach (['Visa','Mastercard','Credit card','Debit card','Bank transfer','Online payment'] as $option) {
        verifyHttp(str_contains($payments['body'],$option),'missing '.$option);
    }
    verifyHttp(substr_count($payments['body'],'name="method"')===6 && !str_contains($payments['body'],'value="amex"') && !str_contains($payments['body'],'value="jcb"'),'only four main cards and two digital payment options');
    verifyHttp(str_contains($payments['body'],'Enter card details') && !str_contains($payments['body'],'Fill test details') && str_contains($payments['body'],'id="gl-cardnumber"') && str_contains($payments['body'],'id="gl-cardcvv" type="password"') && str_contains($payments['body'],'name="demo_card_check"'),'manual fictional card entry form');
    verifyHttp(request('review.php?id='.$id,null,$sid)['status']===403 && request('hotel_review.php?id='.$id,null,$sid)['status']===403,'reviews require completed checkout');
    verifyHttp(request($path,null,$other)['status']===403,'private demo');
    verifyHttp(request($path,['csrf'=>'bad'],$sid)['status']===403,'demo CSRF');
    request($path,['csrf'=>$csrf,'method'=>'online','result'=>'declined','quote'=>$quote],$sid);
    $noCard=request($path,['csrf'=>$csrf,'method'=>'visa','result'=>'success','quote'=>$quote],$sid);
    verifyHttp($noCard['location']===$path && booking($id)['status']==='held' && !demoLedger($id)['rows'],'card success requires test marker');
    $wrongCard=request($path,['csrf'=>$csrf,'method'=>'visa','result'=>'success','quote'=>$quote,'demo_card_check'=>'demo:mastercard'],$sid);
    verifyHttp($wrongCard['location']===$path && !demoLedger($id)['rows'],'test marker must match selected method');
    request($path,['csrf'=>$csrf,'method'=>'visa','result'=>'success','quote'=>'0.01','demo_card_check'=>'demo:visa'],$sid);
    verifyHttp(booking($id)['status']==='held','decline and invalid quote cannot confirm');
    request('customer_booking_action.php',['csrf'=>$otherCsrf,'booking_id'=>$id,'action'=>'pay_at_reception'],$other);
    verifyHttp(booking($id)['status']==='held','other guest cannot confirm');
    request('customer_booking_action.php',['csrf'=>$csrf,'booking_id'=>$id,'action'=>'pay_at_reception'],$sid);
    verifyHttp(booking($id)['status']==='confirmed' && paidAmount($id)===0.0,'reception confirmation is unpaid');
    verifyHttp(str_contains(request($path,null,$sid)['body'],'Choose payment method'),'confirmed unpaid reservation can still choose demo payment');
    verifyHttp(request('admin_action.php',['csrf'=>$csrf,'booking_id'=>$id,'action'=>'checkin'],$sid)['location']==='admin_login.php','customer cannot use admin check-in');
    verifyHttp(request('admin_action.php',['csrf'=>$adminCsrf,'booking_id'=>$id,'action'=>'checkin','id_checked'=>'1'],$admin)['location']==='admin_dashboard.php#gl-bookings','check-in returns to bookings');
    verifyHttp($pdo->query("SELECT detail FROM hms_audit WHERE action='checkin' AND booking_id=".(int)$id)->fetchColumn()==='ID checked in person','record verification without ID number');
    verifyHttp(booking($id)['status']==='checked_in','staff checked in');
    request('customer_booking_action.php',['csrf'=>$csrf,'booking_id'=>$id,'action'=>'cancel','reason'=>'no'],$sid);
    verifyHttp(booking($id)['status']==='checked_in','customer cannot cancel stayed booking');
    request('admin_action.php',['csrf'=>$adminCsrf,'booking_id'=>$id,'action'=>'prepare_checkout'],$admin);
    verifyHttp(booking($id)['status']==='checkout_pending','staff prepared bill');
    request('admin_action.php',['csrf'=>$adminCsrf,'booking_id'=>$id,'action'=>'complete_checkout'],$admin);
    verifyHttp(booking($id)['status']==='checkout_pending','unpaid checkout cannot complete');
    request('admin_action.php',['csrf'=>$adminCsrf,'booking_id'=>$id,'action'=>'cash','amount'=>$quote],$admin);
    verifyHttp(checkoutDue((float)$quote,netPaidAmount($id))===0.0,'cash recorded after collection');
    request('admin_action.php',['csrf'=>$adminCsrf,'booking_id'=>$id,'action'=>'complete_checkout'],$admin);
    verifyHttp(booking($id)['status']==='completed','successful checkout');
    request('customer_booking_action.php',['csrf'=>$csrf,'booking_id'=>$id,'action'=>'cancel','reason'=>'no'],$sid);
    verifyHttp(booking($id)['status']==='completed' && pendingRefundAmount($id)===0.0,'completed payment protected');
    $receipt=request('booking_details.php?id='.$id,null,$sid);
    verifyHttp($receipt['status']===200 && str_contains($receipt['body'],'Itemized bill') && str_contains($receipt['body'],'COMPLETED') && !str_contains($receipt['body'],'Cancel reservation</button>'),'completed receipt and no cancel button');
    $customerDashboard=request('dashboard.php',null,$sid)['body'];
    verifyHttp(str_contains($customerDashboard,'My dashboard')&&str_contains($customerDashboard,'Submit complaint')&&str_contains($customerDashboard,'Review room')&&str_contains($customerDashboard,'Review hotel'),'customer dashboard shows reviews and complaints');
    foreach (['review.php'=>'hms_reviews','hotel_review.php'=>'hms_hotel_reviews'] as $reviewRoute=>$table) {
        $reviewPath=$reviewRoute.'?id='.$id;
        $starPage=request($reviewPath,null,$sid);
        verifyHttp($starPage['status']===200 && substr_count($starPage['body'],'name="rating"')===5 && str_contains($starPage['body'],'gl-star-picker') && str_contains($starPage['body'],'5 stars'),'five clickable accessible stars on '.$reviewRoute);
        verifyHttp(request($reviewPath,null,$other)['status']===403,'other customer cannot access review');
        $badRating=['csrf'=>$csrf,'rating'=>'6','comment'=>'Invalid test rating'];
        verifyHttp(str_contains(request($reviewPath,$badRating,$sid)['body'],'Choose 1–5 stars'),'invalid rating rejected');
        $rating=$table==='hms_reviews'?4:5;
        $reviewPost=['csrf'=>$csrf,'rating'=>(string)$rating,'comment'=>'Verified test stay'];
        verifyHttp(request($reviewPath,$reviewPost,$sid)['location']==='booking_details.php?id='.$id,'star review submitted');
        $q=$pdo->prepare("SELECT rating FROM {$table} WHERE booking_id=?");$q->execute([$id]);
        verifyHttp((int)$q->fetchColumn()===$rating,'selected rating saved');
        verifyHttp(request($reviewPath,$reviewPost,$sid)['status']===400,'duplicate review rejected');
    }
    $reviewed=request('dashboard.php',null,$sid)['body'];
    verifyHttp(str_contains($reviewed,'Room reviewed')&&str_contains($reviewed,'Hotel reviewed'),'dashboard confirms completed reviews');

    verifyHttp(request('payhere_notify.php',[])['status']===400,'malformed gateway HTTP request rejected');
    verifyHttp(request('cli/check_integrations.php')['status']===404 && request('tests/http_booking_test.php')['status']===404,'private scripts blocked');
    $demoData=['room_id'=>$room['id'],'user_id'=>$users[0],'guest_name'=>'Test guest','guest_email'=>'demo@example.invalid','guest_phone'=>'+94770000000','source'=>'website','check_in'=>$out,'check_out'=>(new DateTimeImmutable($out))->modify('+1 day')->format('Y-m-d'),'guests'=>1,'services'=>array_column($services,'id')];
    foreach (['visa','mastercard','credit','debit','online','bank'] as $method) {
        $id=createBooking($demoData);
        $ids[]=$id;
        $path='payment.php?id='.$id;
        $quote=number_format((float)booking($id)['total_amount'],2,'.','');
        $post=['csrf'=>$csrf,'method'=>$method,'result'=>'success','quote'=>$quote];
        if(in_array($method,['visa','mastercard','credit','debit'],true))$post['demo_card_check']='demo:'.$method;
        $post['online_provider']='FriMi';
        $post['bank_provider']='BOC';
        $paid=request($path,$post,$sid);
        verifyHttp($paid['location']==='booking_details.php?id='.$id && booking($id)['status']==='confirmed','demo confirms '.$method);
        request($path,$post,$sid);
        verifyHttp(count(demoLedger($id)['rows'])===1 && demoLedger($id)['net']===(float)$quote && paidAmount($id)===0.0,'single separate demo receipt');
        $receipt=request($paid['location'],null,$sid);
        verifyHttp(str_contains($receipt['body'],'Demo paid') && !str_contains($receipt['body'],'name="action" value="cancel"'),'receipt has no customer cancellation');
        $label=['visa'=>'Visa','mastercard'=>'Mastercard','credit'=>'Credit card','debit'=>'Debit card','online'=>'FriMi','bank'=>'BOC'][$method];
        $message=bookingMessage(booking($id),'confirmed');
        foreach (['Green Leaf Grand','Check-in: '.$out,'Check-out: '.$demoData['check_out'],'Room: '.$room['room_number'],'Total bill: '.money($quote),'Net paid: '.money($quote),$label,$services[0]['name'],$services[1]['name']] as $expected) {
            verifyHttp(str_contains($message,$expected),'booking notification contains '.$expected);
        }
        verifyHttp(str_contains($receipt['body'],'Your room is booked at Green Leaf Grand') && str_contains($receipt['body'],'Thank you, Test guest!') && str_contains($receipt['body'],$label) && str_contains($receipt['body'],'Receipt email'),'thank-you receipt and full booking contact/payment history visible');
        verifyHttp(request($path,null,$sid)['location']==='booking_details.php?id='.$id,'paid reservation redirects back to receipt');
        $notices=$pdo->prepare("SELECT channel,status FROM hms_notifications WHERE booking_id=? AND event_name='confirmed'");
        $notices->execute([$id]);
        $statuses=$notices->fetchAll(PDO::FETCH_KEY_PAIR);
        verifyHttp(($statuses['email']??'')==='sent' && ($statuses['sms']??'')==='failed','SMTP accepted and missing SMS credentials reported independently');
        $cancel=['csrf'=>$csrf,'booking_id'=>$id,'action'=>'cancel','reason'=>'Testing'];
        verifyHttp(request('customer_booking_action.php',$cancel,$sid)['status']===403,'customer cancel denied');
        verifyHttp(request('admin_action.php',$cancel,$sid)['location']==='admin_login.php','staff cancel restricted');
        verifyHttp(request('admin_action.php',['csrf'=>$csrf,'booking_id'=>$id,'action'=>'complete_checkout'],$sid)['location']==='admin_login.php','staff checkout restricted');
        $cancel['csrf']=$adminCsrf;
        if ($method==='bank') {
            // Simulate the next day's arrival in the disposable test fixture.
            $pdo->prepare("UPDATE hms_bookings SET status='checked_in',checked_in_at=UTC_TIMESTAMP() WHERE id=?")->execute([$id]);
            foreach (['prepare_checkout','complete_checkout'] as $action) {
                request('admin_action.php',['csrf'=>$adminCsrf,'booking_id'=>$id,'action'=>$action],$admin);
            }
            request('admin_action.php',$cancel,$admin);
            verifyHttp(booking($id)['status']==='completed' && demoLedger($id)['net']===(float)$quote && demoLedger($id)['refunded']===0.0,'admin cannot reverse completed stay');
        } else {
            request('admin_action.php',$cancel,$admin);
            request('admin_action.php',$cancel,$admin);
            verifyHttp(booking($id)['status']==='cancelled' && demoLedger($id)['net']===0.0 && demoLedger($id)['refunded']===(float)$quote && refundAmount($id)===0.0,'full demo refund only once');
        }
    }
    // Expired holds cannot be revived by refreshing a payment URL.
    $later=(new DateTimeImmutable($out))->modify('+5 days')->format('Y-m-d');
    $laterEnd=(new DateTimeImmutable($later))->modify('+1 day')->format('Y-m-d');
    $expired=createBooking(array_replace($demoData,['check_in'=>$later,'check_out'=>$laterEnd]));$ids[]=$expired;
    $pdo->prepare("UPDATE hms_bookings SET hold_expires_at=UTC_TIMESTAMP()-INTERVAL 1 SECOND WHERE id=?")->execute([$expired]);
    $expiredPage=request('payment.php?id='.$expired,null,$sid);
    verifyHttp(str_contains($expiredPage['body'],'Room hold expired')&&str_contains($expiredPage['body'],'Choose dates again')&&booking($expired)['status']==='expired','expired hold gets recovery screen and cannot be paid');
    $invalidHold=createBooking(array_replace($demoData,['check_in'=>$later,'check_out'=>$laterEnd]));$ids[]=$invalidHold;
    $pdo->prepare("UPDATE hms_bookings SET hold_expires_at=NULL WHERE id=?")->execute([$invalidHold]);
    verifyHttp(str_contains(request('payment.php?id='.$invalidHold,null,$sid)['body'],'Room hold expired')&&booking($invalidHold)['status']==='expired','legacy null expiry released safely');
    $prepay=createBooking(array_replace($demoData,['check_in'=>$later,'check_out'=>$laterEnd]));$ids[]=$prepay;
    [$confirmSid,$confirmCsrf]=sessionFor($users[0],'customer');$sessions[]=[$confirmSid,$confirmCsrf];
    $deadline=strtotime(booking($prepay)['hold_expires_at'].' UTC')-time();
    verifyHttp($deadline>=1790&&$deadline<=1800,'new booking hold lasts thirty minutes');
    verifyHttp(str_contains(request('payment.php?id='.$prepay,null,$confirmSid)['body'],'data-session-hold-seconds'),'payment page arms session countdown');
    verifyHttp(str_contains(request('rooms.php',null,$confirmSid)['body'],'Resume payment'),'hold timer follows guest onto other pages');
    request('customer_booking_action.php',['csrf'=>$csrf,'booking_id'=>$prepay,'action'=>'pay_at_reception'],$sid);
    $confirmedTab=request('dashboard.php',null,$confirmSid);
    verifyHttp($confirmedTab['status']===200&&!str_contains($confirmedTab['body'],'data-session-hold-seconds'),'confirmation in another tab prevents automatic logout');
    $prequote=number_format((float)booking($prepay)['total_amount'],2,'.','');
    $success=request('payment.php?id='.$prepay,['csrf'=>$csrf,'method'=>'credit','result'=>'success','quote'=>$prequote,'demo_card_check'=>'demo:credit'],$sid);
    verifyHttp($success['location']==='booking_details.php?id='.$prepay&&count(demoLedger($prepay)['rows'])===1&&demoLedger($prepay)['rows'][0]['method']==='Credit card'&&paidAmount($prepay)===0.0,'confirmed unpaid balance can be settled with separate credit card demo');
    require_once dirname(__DIR__).'/parking-bays.php';
    $parkingId=(int)$pdo->query("SELECT id FROM hms_services WHERE code='parking' AND is_active=1")->fetchColumn();
    verifyHttp($parkingId>0,'parking service available');
    verifyHttp(glIsParking(['code'=>'parking']) && (float)activityRow(['code'=>'parking','name'=>'Parking','price'=>500,'billing_unit'=>'per_night'])['price']===0.0,'legacy parking price forced to zero');
    verifyHttp((float)$pdo->query("SELECT price FROM hms_services WHERE id=".$parkingId)->fetchColumn()===0.0,'parking catalogue is free');
    $start=(new DateTimeImmutable($out))->modify('+10 days')->format('Y-m-d');
    $end=(new DateTimeImmutable($start))->modify('+1 day')->format('Y-m-d');
    request('booking.php',['room_id'=>$room['id'],'check_in'=>$start,'check_out'=>$end,'guests'=>1,'csrf'=>$csrf],$sid);
    request('booking_activities.php',['services'=>[$parkingId],'csrf'=>$csrf],$sid);
    $map=request('booking_payment.php',null,$sid)['body'];
    verifyHttp(str_contains($map,'leafLot') && preg_match('/name="quoted_total" value="([0-9.]+)"/',$map,$matches)===1,'parking review and quote');
    $parkingLive=request('parking_availability.php',null,$sid);
    verifyHttp($parkingLive['status']===200&&isset(json_decode($parkingLive['body'],true)['taken']),'live parking availability returned for active draft');
    verifyHttp(request('parking_availability.php')['status']===403,'parking availability needs owned draft');

    $params=['csrf'=>$csrf,'quoted_total'=>$matches[1],'vehicle'=>'bike','bay'=>'P30'];
    verifyHttp(str_contains(request('booking_payment.php',$params,$sid)['body'],'Space unavailable'),'bike cannot take car space');
    $params['vehicle']='van';
    $id=followBooking(request('booking_payment.php',$params,$sid));$ids[]=$id;
    verifyHttp(in_array('P30',parkingTaken($start,$end),true),'van hold takes shared bay');
    $parked=booking($id);verifyHttp((float)$parked['extras_amount']===0.0 && (float)$parked['total_amount']===(float)$parked['room_amount'],'parking reservation does not add a charge');
    verifyHttp(str_contains(request('booking_details.php?id='.$id,null,$sid)['body'],'Lane 5'),'route on reservation page');
    verifyHttp(request('booking_payment.php',null,$sid)['location']==='payment.php?id='.$id,'recover active hold');
    $pdo->prepare("UPDATE hms_bookings SET status='cancelled' WHERE id=?")->execute([$id]);
    verifyHttp(!in_array('P30',parkingTaken($start,$end),true),'cancel releases space');
    // A real checkout releases its assigned bay without deleting its receipt or route.
    $checkoutParking=createWebsiteHold(array_replace($demoData,['check_in'=>$start,'check_out'=>$end,'services'=>[$parkingId],'vehicle'=>'car','bay'=>'P30']),true);$ids[]=$checkoutParking;
    $checkoutQuote=number_format((float)booking($checkoutParking)['total_amount'],2,'.','');
    $checkoutPayment=request('payment.php?id='.$checkoutParking,['csrf'=>$csrf,'method'=>'online','online_provider'=>'Demo wallet','result'=>'success','quote'=>$checkoutQuote],$sid);
    verifyHttp($checkoutPayment['location']==='booking_details.php?id='.$checkoutParking,'parking checkout fixture confirmed');
    // The disposable fixture is already in-house; simulate its scheduled departure today.
    $yesterday=(new DateTimeImmutable($in))->modify('-1 day')->format('Y-m-d');
    $pdo->prepare("UPDATE hms_bookings SET status='checked_in',check_in=?,check_out=?,checked_in_at=UTC_TIMESTAMP() WHERE id=?")->execute([$yesterday,$in,$checkoutParking]);
    verifyHttp(in_array('P30',parkingTaken($in,$out),true),'parking remains occupied until actual check-out even on departure day');
    request('admin_action.php',['csrf'=>$adminCsrf,'booking_id'=>$checkoutParking,'action'=>'prepare_checkout'],$admin);
    verifyHttp(booking($checkoutParking)['status']==='checkout_pending'&&in_array('P30',parkingTaken($in,$out),true),'pending checkout still holds parking');
    request('admin_action.php',['csrf'=>$adminCsrf,'booking_id'=>$checkoutParking,'action'=>'complete_checkout'],$admin);
    verifyHttp(booking($checkoutParking)['status']==='completed'&&!in_array('P30',parkingTaken($in,$out),true),'completed checkout immediately releases bay');
    verifyHttp(str_contains(request('booking_details.php?id='.$checkoutParking,null,$sid)['body'],'Released'),'receipt retains released parking history');
    // Auto sign-out affects only the customer session with this active unpaid hold.
    $expPark=createWebsiteHold(array_replace($demoData,['check_in'=>$start,'check_out'=>$end,'services'=>[$parkingId],'vehicle'=>'van','bay'=>'P30']),true);$ids[]=$expPark;
    [$expSid,$expCsrf]=sessionFor($users[0],'customer');$sessions[]=[$expSid,$expCsrf];
    verifyHttp(str_contains(request('payment.php?id='.$expPark,null,$expSid)['body'],'data-session-hold-seconds'),'unpaid parking hold starts timer');
    $pdo->prepare("UPDATE hms_bookings SET hold_expires_at=UTC_TIMESTAMP()-INTERVAL 1 SECOND WHERE id=?")->execute([$expPark]);
    $expiredSession=request('rooms.php',null,$expSid);
    verifyHttp($expiredSession['status']===303&&$expiredSession['location']==='login.php'&&booking($expPark)['status']==='expired','unconfirmed hold expires and signs guest out on any public page');
    verifyHttp(preg_match('/greenleaf_hms=([^;]+)/',$expiredSession['cookie'],$loggedOutMatch)===1,'customer session cookie rotates');
    $loggedOutSid=$loggedOutMatch[1];$sessions[]=[$loggedOutSid,''];
    verifyHttp(str_contains(request('login.php',null,$loggedOutSid)['body'],'30-minute room hold expired'),'expiry reason visible on login');
    verifyHttp(request('dashboard.php',null,$loggedOutSid)['location']==='login.php'&&request('admin_dashboard.php',null,$admin)['status']===200,'expired customer session cannot access dashboard or affect admin');
    require_once dirname(__DIR__).'/greenleaf_availability.php';
    verifyHttp(!in_array('P30',parkingTaken($start,$end),true)&&!isset(glBookedRooms($pdo,$start,$end)[(int)$room['id']]),'expired hold releases room and parking without a new payment');

    // Exercise the older WAMP column-label casing through a complete payment flow.
    // This script can run only against the disposable CI environment (checked above).
    $enum="ENUM('held','confirmed','checked_in','checkout_pending','completed','cancelled','expired')";
    $pdo->exec("ALTER TABLE hms_bookings CHANGE COLUMN status Status {$enum} NULL, CHANGE COLUMN hold_expires_at Hold_Expires_At DATETIME NULL");
    $legacyId=0;$unknownId=0;
    try {
        $column=$pdo->query("SELECT column_name FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='hms_bookings' AND LOWER(column_name)='status'")->fetchColumn();
        verifyHttp($column==='Status','test database has actual legacy uppercase column label');
        $legacyStart=(new DateTimeImmutable($out))->modify('+30 days')->format('Y-m-d');
        $legacyEnd=(new DateTimeImmutable($legacyStart))->modify('+1 day')->format('Y-m-d');
        $legacyData=array_replace($demoData,['check_in'=>$legacyStart,'check_out'=>$legacyEnd]);
        $legacyId=createBooking($legacyData);$ids[]=$legacyId;
        $legacy=booking($legacyId);
        verifyHttp($legacy['status']==='held' && canConfirmAtReception($legacy,time()),'legacy casing resolves active hold');
        $legacyPayment='payment.php?id='.$legacyId;
        $page=request($legacyPayment,null,$sid);
        verifyHttp($page['status']===200 && str_contains($page['body'],'Choose payment method') && str_contains($page['body'],'Visa') && str_contains($page['body'],'</html>'),'legacy booking displays full payment methods');
        $legacyQuote=number_format((float)$legacy['total_amount'],2,'.','');
        $result=request($legacyPayment,['csrf'=>$csrf,'method'=>'visa','result'=>'success','quote'=>$legacyQuote,'demo_card_check'=>'demo:visa'],$sid);
        verifyHttp($result['location']==='booking_details.php?id='.$legacyId && booking($legacyId)['status']==='confirmed' && count(demoLedger($legacyId)['rows'])===1 && paidAmount($legacyId)===0.0,'legacy booking succeeds using demo only');
        // A genuinely missing status is different from a mixed-case column label.
        $otherStart=(new DateTimeImmutable($legacyEnd))->modify('+1 day')->format('Y-m-d');
        $otherEnd=(new DateTimeImmutable($otherStart))->modify('+1 day')->format('Y-m-d');
        $unknownId=createBooking(array_replace($legacyData,['check_in'=>$otherStart,'check_out'=>$otherEnd]));$ids[]=$unknownId;
        $pdo->prepare('UPDATE hms_bookings SET status=NULL WHERE id=?')->execute([$unknownId]);
        $unknownPath='payment.php?id='.$unknownId;
        $page=request($unknownPath,null,$sid);
        verifyHttp($page['status']===409 && str_contains($page['body'],'Reservation needs review') && str_contains($page['body'],'Contact reception') && str_contains($page['body'],'</html>') && !str_contains($page['body'],'Choose payment method'),'missing status returns a complete safe recovery page');
        verifyHttp(request($unknownPath,['csrf'=>$csrf,'method'=>'visa','result'=>'success','quote'=>$legacyQuote,'demo_card_check'=>'demo:visa'],$sid)['status']===409 && !demoLedger($unknownId)['rows'] && paidAmount($unknownId)===0.0 && booking($unknownId)['status']===null,'invalid status cannot collect payment or auto-confirm');
        verifyHttp(request('booking_details.php?id='.$unknownId,null,$sid)['status']===409,'invalid status receipt routes to review');
        verifyHttp(str_contains(request('dashboard.php',null,$sid)['body'],'Needs reception review'),'customer history labels unknown status');
        require_once dirname(__DIR__).'/greenleaf_availability.php';
        verifyHttp(occupied($pdo,(int)$room['id'],$otherStart,$otherEnd) && isset(glBookedRooms($pdo,$otherStart,$otherEnd)[(int)$room['id']]),'unknown status blocks double booking until reviewed');
        $adminReview=request('admin_dashboard.php?booking='.$unknownId.'&calendar_date='.$otherStart,null,$admin);
        verifyHttp($adminReview['status']===200 && str_contains($adminReview['body'],'Needs reception review') && str_contains($adminReview['body'],'desk-slot needs_review') && str_contains($adminReview['body'],'</html>'),'invalid legacy booking does not truncate admin page or show false availability');

    } finally {
        // Only the synthetic invalid record is restored, then the test schema is reverted.
        if($unknownId>0)$pdo->prepare("UPDATE hms_bookings SET status='cancelled' WHERE id=?")->execute([$unknownId]);
        $pdo->exec("ALTER TABLE hms_bookings CHANGE COLUMN Status status {$enum} NOT NULL, CHANGE COLUMN Hold_Expires_At hold_expires_at DATETIME NULL");
    }
    echo "Admin Pro staff, access control, actual/demo salary, duplicate/overpayment protection, attendance and search tests passed.\n";
    echo "Authenticated HTTP reservation, activities, price integrity, access controls, checkout and receipt tests passed.\n";
} finally {
    foreach($ids as $id) {
        $pdo->prepare('DELETE FROM hms_reviews WHERE booking_id=?')->execute([$id]);
        $pdo->prepare('DELETE FROM hms_hotel_reviews WHERE booking_id=?')->execute([$id]);
        $pdo->prepare('DELETE FROM hms_audit WHERE booking_id=?')->execute([$id]);
        $pdo->prepare('DELETE FROM hms_notifications WHERE booking_id=?')->execute([$id]);
        $pdo->prepare('DELETE r FROM hms_refunds r JOIN hms_payments p ON p.id=r.payment_id WHERE p.booking_id=?')->execute([$id]);
        $pdo->prepare('DELETE FROM hms_payments WHERE booking_id=?')->execute([$id]);
        $pdo->prepare('DELETE FROM hms_booking_services WHERE booking_id=?')->execute([$id]);
        $pdo->prepare('DELETE FROM hms_bookings WHERE id=?')->execute([$id]);
    }
    foreach($users as $uid) {
        $pdo->prepare('DELETE FROM hms_password_resets WHERE user_id=?')->execute([$uid]);
        $pdo->prepare('DELETE FROM hms_otps WHERE user_id=?')->execute([$uid]);
        $pdo->prepare("DELETE FROM hms_notifications WHERE event_name IN ('otp','password_reset') AND recipient=(SELECT email FROM hms_users WHERE id=?)")->execute([$uid]);
    }
    foreach($users as $uid)$pdo->prepare('DELETE FROM hms_users WHERE id=?')->execute([$uid]);
    foreach($sessions as [$sid,$csrf])@unlink(getenv('HOTEL_TEST_SESSION_DIR').'/sess_'.$sid);
}
