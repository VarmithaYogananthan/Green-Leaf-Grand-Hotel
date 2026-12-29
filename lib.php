<?php
declare(strict_types=1);
require_once __DIR__.'/property-profile.php';
require_once __DIR__.'/greenleaf_admin_session.php';
require_once __DIR__.'/greenleaf_customer_hold.php';
function cfg(string $key, mixed $default=''): mixed { global $cfg; return $cfg[$key] ?? $default; }
function glStaffPortalEnabled(): bool { return cfg('staff_portal_enabled',true)===true; }
function baseUrl(string $path=''): string { return rtrim((string)cfg('base_url'), '/').'/'.ltrim($path,'/'); }
function redirect(string $path): never { header('Location: '.$path, true, 303); exit; }
function csrf(): string { if (empty($_SESSION['csrf'])) $_SESSION['csrf']=bin2hex(random_bytes(32)); return $_SESSION['csrf']; }
function csrfInput(): string { return '<input type="hidden" name="csrf" value="'.h(csrf()).'">'; }
function verifyCsrf(): void { if ($_SERVER['REQUEST_METHOD']!=='POST' || !isset($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], (string)($_POST['csrf']??''))) { http_response_code(403); exit('Invalid form token. Refresh and retry.'); } }
/** Accept Sri Lankan local mobile numbers and international numbers. */
function customerPhone(string $raw): ?string {
    if (strlen($raw)>40) return null;
    $phone=str_replace([' ','-','(',')'],'',trim($raw));
    if (preg_match('/^07[0-9]{8}$/D',$phone)) return '+94'.substr($phone,1);
    if (preg_match('/^947[0-9]{8}$/D',$phone)) return '+'.$phone;
    if (str_starts_with($phone,'+94') && !preg_match('/^\+94[1-9][0-9]{8}$/D',$phone)) return null;
    return preg_match('/^\+[1-9][0-9]{7,14}$/D',$phone) ? $phone : null;
}
function loginAccount(string $identifier,bool $admin): ?array {
    global $pdo;
    $columns='SELECT id,name,email,password_hash,role,failed_logins,locked_until FROM hms_users ';
    if (filter_var($identifier,FILTER_VALIDATE_EMAIL)) {
        $stmt=$pdo->prepare($columns.'WHERE email=? AND role=? LIMIT 1');
        $stmt->execute([$identifier,$admin?'admin':'customer']);
    } else {
        $phone=customerPhone($identifier);
        if ($admin || $phone===null) return null;
        $numbers=[$phone];
        if (str_starts_with($phone,'+947')) {
            $numbers[]='0'.substr($phone,3);
            $numbers[]=substr($phone,1);
        }
        // Shared numbers must use email. Never pick an arbitrary account.
        $stmt=$pdo->prepare($columns."WHERE role='customer' AND phone IN (".implode(',',array_fill(0,count($numbers),'?')).') LIMIT 2');
        $stmt->execute($numbers);
    }
    $matches=$stmt->fetchAll();
    return count($matches)===1 ? $matches[0] : null;
}
function guest(): ?array {
    global $pdo;
    $id=(int)($_SESSION['user_id']??0);
    $token=$_SESSION['auth_jwt']??null;
    if (!$id || !is_string($token)) return null;
    try { $claims=hotelJwtVerify($token); }
    catch (Throwable $e) { error_log('JWT configuration or validation error: '.$e->getMessage()); $claims=null; }
    if (!$claims || (string)$id!==$claims['sub']) {
        // End authentication when the JWT expires or fails verification.
        unset($_SESSION['user_id'],$_SESSION['role'],$_SESSION['auth_jwt']);
        return null;
    }
    if (PHP_SAPI!=='cli' && defined('GL_ADMIN_SESSION') && GL_ADMIN_SESSION && !glAdminSessionValid($_SESSION,time())) {
        glAdminSessionEnd();
        return null;
    }
    $q=$pdo->prepare('SELECT id,name,email,phone,role FROM hms_users WHERE id=?');
    $q->execute([$id]); $user=$q->fetch();
    $expectedRole=defined('GL_ADMIN_SESSION')&&GL_ADMIN_SESSION?'admin':'customer';
    if (!$user || $user['role']!==$claims['role'] || (PHP_SAPI!=='cli'&&$user['role']!==$expectedRole)) {
        unset($_SESSION['user_id'],$_SESSION['role'],$_SESSION['auth_jwt']);
        return null;
    }
    if (PHP_SAPI!=='cli' && $expectedRole==='admin' && !defined('GL_ADMIN_PRESENCE_REQUEST')) glAdminSessionTouch(true);
    return $user;
}
function postLoginDestination(array $user): string {
    require_once __DIR__.'/greenleaf_availability.php';
    if (($user['role'] ?? '') === 'admin') {
        unset($_SESSION['booking_return']);
        return 'admin_dashboard.php';
    }
    $path = $_SESSION['booking_return'] ?? '';
    unset($_SESSION['booking_return']);
    if (is_string($path) && preg_match('/\Abookroom\.php\?id=([1-9][0-9]{0,9})(?:&check_in=(\d{4}-\d{2}-\d{2})&check_out=(\d{4}-\d{2}-\d{2}))?\z/D', $path, $m)) {
        $room = activeRoom((int)$m[1]);
        if ($room) return 'bookroom.php?id='.(int)$room['id']; // Choose stay dates only after customer authentication.
    }
    return 'dashboard.php';
}
function requireGuest(): array { $u=guest(); if (!$u) redirect(defined('GL_ADMIN_SESSION')&&GL_ADMIN_SESSION?'admin_login.php':'login.php'); return $u; }
function requireCustomer(): array { $u=requireGuest(); if ($u['role']!=='customer') errorPage('Customer account required','Please sign in with a customer account.',403); return $u; }
function requireAdmin(): array { $u=guest(); if (!$u) redirect('admin_login.php'); if ($u['role']!=='admin') { http_response_code(403); exit('Admin only.'); } return $u; }
function flash(string $text, string $kind='info'): void { $_SESSION['flash']=['text'=>$text,'kind'=>$kind]; }
function showFlash(): void { if (!empty($_SESSION['flash'])) { $f=$_SESSION['flash']; unset($_SESSION['flash']); echo '<div class="alert '.h($f['kind']).'">'.h($f['text']).'</div>'; } }
function uiHeader(string $title, bool $adminAuth=false): void {
    $user = guest();
    $property=glProperty();
    $name=h($property['name']);
    $isAdmin=$adminAuth || (defined('GL_ADMIN_SESSION')&&GL_ADMIN_SESSION);
    $GLOBALS['gl_ui_portal']=$isAdmin?'admin':'guest';
    $page=basename((string)($_SERVER['SCRIPT_NAME']??''));
    $nav=static function(string $href,string $label,string $match='')use($page):string{
        return '<a href="'.h($href).'"'.($page===($match?:$href)?' aria-current="page"':'').'>'.h($label).'</a>';
    };
    if ($isAdmin || $user) header('Cache-Control: no-store, private');
    $adminSessionScript=$isAdmin&&$user&&($user['role']??'')==='admin'
        ?'<script defer src="assets/admin-session.js?v=1" data-csrf="'.h(csrf()).'" data-idle="'.GL_ADMIN_IDLE_SECONDS.'" data-presence="'.GL_ADMIN_PRESENCE_SECONDS.'"></script>'
        :'';

    $customerHold=!$isAdmin&&$user&&$user['role']==='customer'?glCurrentCustomerHold():null;
    $customerHoldScript=$customerHold?'<script defer src="assets/hold-clock.js?v=2" data-session-hold-seconds="'.$customerHold['seconds'].'"></script>':'';

    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        .($isAdmin?'<meta name="robots" content="noindex,nofollow">':'')
        .'<meta name="theme-color" content="#440101"><title>'.h($title).' | '.$name.'</title><link rel="icon" type="image/png" href="image/GreenLeafGrandlogo.png?v=2"><link rel="apple-touch-icon" href="image/GreenLeafGrandlogo.png"><link rel="stylesheet" href="assets/hotel.css?v=4"><link rel="stylesheet" href="assets/product.css?v=2">'.$adminSessionScript.$customerHoldScript.'</head><body class="gl-portal-'.($isAdmin?'admin':'guest').'">'
        .'<a class="gl-skip" href="#main-content">Skip to content</a><header class="top"><a class="brand" href="'.($isAdmin?($user?'admin_dashboard.php':'admin_login.php'):'index.php').'"><img src="image/GreenLeafGrandlogo.png" alt=""><span>'.$name.'<small>'.($isAdmin?'Administration':'Hotel &amp; stays').'</small></span></a>';
    if ($isAdmin) {
        echo '<nav aria-label="Administrator navigation">'.($user?$nav('admin_dashboard.php','Admin dashboard').'<form method="post" action="admin_logout.php">'.csrfInput().'<button class="link" type="submit">Logout</button></form>':'<span class="gl-portal-label">Secure administration</span>').'</nav>';
    } else {
        echo '<nav aria-label="Main navigation">'.$nav('index.php','Home').$nav('rooms.php','Rooms').$nav('activities.php','Extra activities').$nav('contact.php','Contact');
        if (!$user) echo '<a class="gl-nav-signin" href="login.php"'.($page==='login.php'?' aria-current="page"':'').'>Sign in</a>';
        else echo $nav('dashboard.php','My dashboard').$nav('guest_requests.php','Complaints & services').'<form method="post" action="logout.php">'.csrfInput().'<button class="link" type="submit">Logout</button></form>';
        echo '</nav>';
    }
    echo '</header><main id="main-content" class="wrap">';
    showFlash();
    if($customerHold&&$page!=='payment.php'){
        echo '<div class="gl-hold-notice" role="status"><div><strong>Room temporarily held</strong><div class="small">Confirm within 30 minutes to avoid automatic sign-out.</div></div><strong data-hold-seconds="'.$customerHold['seconds'].'">Payment hold</strong><a class="btn" href="payment.php?id='.$customerHold['id'].'">Resume payment</a></div>';
    }
}
function uiFooter(): void {
    $property=glProperty(); $name=h($property['name']);
    $portal=$GLOBALS['gl_ui_portal']??'guest';
    if($portal!=='guest'||(defined('GL_ADMIN_SESSION')&&GL_ADMIN_SESSION)){
        echo '</main><footer class="gl-private-footer">'.$name.' · '.($portal==='staff'?'Staff workspace':'Administration').'</footer></body></html>';return;
    }
    echo '</main><footer class="hotel-footer"><div class="hotel-footer-content"><div class="hotel-footer-grid">'
       .'<div class="hotel-footer-col"><h3>'.$name.'</h3><p>Thoughtfully planned stays, rooms and guest services.</p>'
       .($property['location']?'<p>'.h($property['location']).'</p>':'').'</div>'
       .'<div class="hotel-footer-col"><h4>Explore</h4><p><a href="rooms.php">Find a room</a></p><p><a href="activities.php">Extra activities</a></p><p><a href="contact.php">Reception &amp; contact</a></p></div>'
       .'<div class="hotel-footer-col"><h4>Reception</h4>'
       .($property['address']?'<p>'.h($property['address']).'</p>':'')
       .($property['phone']?'<p><a href="'.h(glPhoneHref($property['phone'])).'">'.h($property['phone']).'</a></p>':'')
       .($property['landline']?'<p><a href="'.h(glPhoneHref($property['landline'])).'">'.h($property['landline']).'</a></p>':'')
       .($property['email']?'<p><a href="mailto:'.h($property['email']).'">'.h($property['email']).'</a></p>':'')
       .($property['hours']?'<p>'.h($property['hours']).'</p>':'')
       .(!$property['phone']&&!$property['landline']&&!$property['email']?'<p class="hotel-footer-note">Contact details are not configured. No sample numbers are published.</p>':'')
       .'</div></div><p class="hotel-copyright">&copy; '.date('Y').' '.$name.'. All rights reserved.</p></div></footer></body></html>';
}
function errorPage(string $title, string $message, int $status=400): never {http_response_code($status); uiHeader($title); echo '<section class="panel"><h1>'.h($title).'</h1><p>'.h($message).'</p><a class="btn" href="'.(defined('GL_ADMIN_SESSION')&&GL_ADMIN_SESSION?'admin_dashboard.php':'rooms.php').'">'.(defined('GL_ADMIN_SESSION')&&GL_ADMIN_SESSION?'Back to dashboard':'Back to rooms').'</a></section>';uiFooter();exit;}
function input(string $key,int $max=255): string { return substr(trim((string)($_POST[$key]??'')),0,$max); }
function audit(int $adminId, ?int $bookingId, string $action, string $detail=''): void {
    global $pdo;
    // The operator guard sets this actor only for a verified, explicitly granted manager session.
    $manager=$GLOBALS['glManagerActor']??null;
    if($manager&&$manager['role']==='manager'&&(int)$manager['id']===$adminId){
        $pdo->prepare('INSERT INTO gl_manager_audit(staff_id,booking_id,action,detail) VALUES(?,?,?,?)')->execute([$adminId,$bookingId,$action,substr($detail,0,255)]);
        return;
    }
    $pdo->prepare('INSERT INTO hms_audit(admin_id,booking_id,action,detail) VALUES(?,?,?,?)')->execute([$adminId,$bookingId,$action,substr($detail,0,255)]);
}
function validateDates(string $cin,string $cout): int {
    $n=nights($cin,$cout);
    if ($cin < (new DateTimeImmutable('now',new DateTimeZone('Asia/Colombo')))->format('Y-m-d')) throw new DomainException('Check-in date is in the past.');
    return $n;
}
function activeRoom(int $id): ?array { global $pdo; $q=$pdo->prepare('SELECT * FROM hms_rooms WHERE id=? AND is_active=1');$q->execute([$id]);return $q->fetch()?:null; }
// Unknown legacy statuses must not silently make a room available for a second booking.
function glBlockingBookingSql(): string {
    return "(status IS NULL OR status NOT IN ('held','confirmed','checked_in','checkout_pending','completed','cancelled','expired') OR status IN ('confirmed','checked_in','checkout_pending','completed') OR (status='held' AND hold_expires_at>UTC_TIMESTAMP()))";
}
function occupied(PDO $pdo, int $roomId,string $cin,string $cout): bool {
    $q=$pdo->prepare("SELECT id FROM hms_bookings WHERE room_id=? AND check_in < ? AND check_out > ? AND ".glBlockingBookingSql()." LIMIT 1 FOR UPDATE");
    $q->execute([$roomId,$cout,$cin]); return $q->fetchColumn()!==false;
}
// Simulations never insert gateway receipts, cash receipts or provider refunds.
function localDemoEnabled(): bool {
    // GreenLeaf local demo update
    $loopback=['localhost','127.0.0.1','[::1]'];
    $remote=$_SERVER['REMOTE_ADDR']??'';
    $host=strtolower((string)parse_url('http://'.($_SERVER['HTTP_HOST']??''),PHP_URL_HOST));
    $configuredHost=strtolower((string)parse_url((string)cfg('base_url'),PHP_URL_HOST));
    $explicit=cfg('local_payment_demo',null);
    return cfg('payhere_sandbox',true)
        && $explicit!==false
        && (in_array($configuredHost,$loopback,true) || $explicit===true)
        && in_array($host,$loopback,true)
        && in_array($remote,['127.0.0.1','::1','::ffff:127.0.0.1'],true);
}
function demoTable(bool $install=false): bool {
    global $pdo;
    static $exists=null;
    if ($exists===null) {
        $exists=(bool)$pdo->query("SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='hms_demo_payments'")->fetchColumn();
    }
    if (!$exists && $install) {
        if (!localDemoEnabled() || $pdo->inTransaction()) throw new LogicException('Demo setup unavailable.');
        // GreenLeaf matching booking ID type
        $q=$pdo->query("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='hms_bookings' AND COLUMN_NAME='id'");
        $idType=strtolower((string)$q->fetchColumn());
        if (!preg_match('/^(?:tinyint|smallint|mediumint|int|bigint)(?:\([0-9]+\))?(?: unsigned)?$/D',$idType)) throw new LogicException('Unsupported booking ID type. Check hms_bookings.id.');
        $pdo->exec("CREATE TABLE IF NOT EXISTS hms_demo_payments (
            booking_id {$idType} NOT NULL, phase VARCHAR(12) NOT NULL,
            method VARCHAR(48) NOT NULL, amount DECIMAL(12,2) NOT NULL,
            reference VARCHAR(40) NOT NULL UNIQUE, created_at DATETIME NOT NULL,
            refunded_at DATETIME NULL, PRIMARY KEY(booking_id,phase),
            FOREIGN KEY (booking_id) REFERENCES hms_bookings(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $exists=true;
    }
    return $exists;
}
function demoLedger(int $id): array {
    global $pdo;
    $ledger=['rows'=>[],'paid'=>0.0,'refunded'=>0.0,'net'=>0.0];
    if (!demoTable()) return $ledger;
    $q=$pdo->prepare('SELECT * FROM hms_demo_payments WHERE booking_id=? ORDER BY created_at');
    $q->execute([$id]);
    foreach ($q as $row) {
        $ledger['rows'][]=$row;
        $ledger['paid']+=(float)$row['amount'];
        if ($row['refunded_at']!==null) $ledger['refunded']+=(float)$row['amount'];
    }
    $ledger['net']=round($ledger['paid']-$ledger['refunded'],2);
    return $ledger;
}
function glHasRealPaymentRecords(int $id): bool {
    global $pdo;$q=$pdo->prepare('SELECT 1 FROM hms_payments WHERE booking_id=? LIMIT 1');$q->execute([$id]);return (bool)$q->fetchColumn();
}
function glCanDemoPrepay(array $b): bool {
    return localDemoEnabled()&&($b['status']??'')==='confirmed'&&empty($b['checked_in_at'])&&!glHasRealPaymentRecords((int)$b['id']);
}
function recordDemoPayment(int $id,int $owner,string $method,string $quote): string {
    global $pdo;
    if (!localDemoEnabled()) throw new DomainException('Local demo only.');
    demoTable(true); // DDL must run before the booking transaction.
    $pdo->beginTransaction();
    try {
        $q=$pdo->prepare('SELECT * FROM hms_bookings WHERE id=? AND user_id=? FOR UPDATE');
        $q->execute([$id,$owner]);
        $b=$q->fetch();
        $ledger=demoLedger($id);
        $checkout=$b && $b['status']==='checkout_pending' && $ledger['rows'];
        $prepay=$b && glCanDemoPrepay($b);
        if (!$b || (!$checkout && !$prepay && !canConfirmAtReception($b,time()))) throw new DomainException('This reservation cannot accept a demo payment.');
        $q=$pdo->prepare('SELECT 1 FROM hms_payments WHERE booking_id=? LIMIT 1');
        $q->execute([$id]);
        if ($q->fetchColumn()) throw new DomainException('Existing payment records cannot be combined with a demo.');
        $due=checkoutDue((float)($checkout?$b['final_total']:$b['total_amount']),$ledger['net']);
        if ($due<0.01 || $quote!==number_format($due,2,'.','')) throw new DomainException('The balance changed. Review the reservation.');
        if (!$checkout&&!$prepay) confirmReceptionLocked($b);
        $reference='DEMO-'.strtoupper(bin2hex(random_bytes(8)));
        $pdo->prepare('INSERT INTO hms_demo_payments(booking_id,phase,method,amount,reference,created_at) VALUES(?,?,?,?,?,UTC_TIMESTAMP())')
            ->execute([$id,$checkout?'checkout':'booking',$method,$quote,$reference]);
        $pdo->commit();
        return $reference;
    } catch(Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}
function paidAmount(int $bookingId): float { global $pdo; $q=$pdo->prepare("SELECT COALESCE(SUM(amount),0) FROM hms_payments WHERE booking_id=? AND status='paid'");$q->execute([$bookingId]);return round((float)$q->fetchColumn(),2); }
function refundAmount(int $bookingId): float { global $pdo; $q=$pdo->prepare("SELECT COALESCE(SUM(r.amount),0) FROM hms_refunds r JOIN hms_payments p ON p.id=r.payment_id WHERE p.booking_id=? AND r.status='refunded'");$q->execute([$bookingId]);return round((float)$q->fetchColumn(),2); }
function booking(int $id): ?array {global $pdo; $q=$pdo->prepare('SELECT b.*,r.room_number,r.room_name FROM hms_bookings b JOIN hms_rooms r ON r.id=b.room_id WHERE b.id=?');$q->execute([$id]);return $q->fetch()?:null;}
function viewBooking(int $id): array { $b=booking($id); if (!$b) errorPage('Not found','Booking does not exist.',404);$u=requireGuest();if ($u['role']!=='admin' && (int)$b['user_id']!==(int)$u['id']) errorPage('Forbidden','Not your booking.',403);return $b; }
// Called only after viewBooking has verified the owning customer or administrator.
function glBookingReviewPage(array $booking): never {
    $id=(int)($booking['id']??0);
    error_log('Booking status needs review for reservation ID '.$id.' (missing or unsupported status).');
    if ((int)($_SESSION['payment_resume']??0)===$id) unset($_SESSION['payment_resume'],$_SESSION['flash']);
    http_response_code(409);
    uiHeader('Reservation needs review');
    echo '<section class="panel"><h1>Reservation needs review</h1><p><strong>Reference:</strong> '.h((string)($booking['reference']??'')).' · Room '.h((string)($booking['room_number']??'')).'</p><div class="alert error" role="alert">The reservation status could not be verified. Payment is disabled until reception checks this record.</div><p>No new payment has been collected by this request. Any existing payment records are unchanged.</p><div class="actions">';
    if (defined('GL_ADMIN_SESSION')&&GL_ADMIN_SESSION) echo '<a class="btn" href="admin_dashboard.php#gl-bookings">Back to bookings</a>';
    else echo '<a class="btn" href="dashboard.php">My dashboard</a><a class="btn muted" href="contact.php">Contact reception</a>';
    echo '</div></section>';
    uiFooter();exit;
}
function expireDueHolds(int $limit=100,?int $bookingId=null): int {
    global $pdo;
    $q=$pdo->prepare("SELECT id FROM hms_bookings WHERE status='held' AND (hold_expires_at IS NULL OR hold_expires_at <= UTC_TIMESTAMP())".($bookingId!==null?' AND id=?':'')." ORDER BY id LIMIT ".max(1,min(1000,$limit)));
    $q->execute($bookingId!==null?[$bookingId]:[]);
    $ids=$q->fetchAll(PDO::FETCH_COLUMN);
    $count=0;
    foreach ($ids as $id) {
        $pdo->beginTransaction();
        try {
            $q=$pdo->prepare('SELECT id,status,hold_expires_at,(hold_expires_at IS NULL OR hold_expires_at <= UTC_TIMESTAMP()) AS is_expired FROM hms_bookings WHERE id=? FOR UPDATE');$q->execute([(int)$id]);$b=$q->fetch();
            if ($b && $b['status']==='held' && (bool)$b['is_expired']) {
                $pdo->prepare("UPDATE hms_bookings SET status='expired' WHERE id=?")->execute([(int)$id]);$count++;
            }
            $pdo->commit();
        }catch(Throwable $e){$pdo->rollBack();throw $e;}
    }
    return $count;
}
// Some older WAMP tables return Name, Code and Price rather than lowercase keys.
function glIsParking(array $row): bool {
    $row=array_change_key_case($row,CASE_LOWER);
    return strtolower(trim((string)($row['code']??'')))==='parking' || strtolower(trim((string)($row['name']??'')))==='parking';
}
function activityRow(array $row): array {
    $row=array_change_key_case($row,CASE_LOWER);
    $row['code']=strtolower(trim((string)($row['code']??'')));
    $row['name']=trim((string)($row['name']??''));
    $names=['pool'=>'Swimming Pool','spa'=>'Spa','gym'=>'Gym','parking'=>'Parking','breakfast'=>'Breakfast','lunch'=>'Lunch','dinner'=>'Dinner'];
    if ($row['name']==='') {
        $row['name']=$names[$row['code']] ?? ucwords(str_replace('_',' ',$row['code']));
    }
    if (trim($row['name'])==='') $row['name']='Activity #'.(int)$row['id'];
    if(glIsParking($row)){$row['price']='0.00';$row['billing_unit']='per_booking';}
    return $row;
}
function activityCatalogue(bool $activeOnly=true): array {
    global $pdo;
    $sql='SELECT * FROM hms_services '.($activeOnly?'WHERE is_active=1 ORDER BY name':'ORDER BY id');
    return array_map('activityRow',$pdo->query($sql)->fetchAll());
}
function servicesForIds(array $ids): array {
    global $pdo;
    foreach($ids as $value) if (!(is_int($value) || is_string($value)) || !ctype_digit((string)$value) || (int)$value<1) throw new DomainException('Invalid extra activity.');
    $ids=array_values(array_unique(array_map('intval',$ids)));
    if (!$ids) return [];
    if (count($ids)>30) throw new DomainException('Too many services selected.');
    $q=$pdo->prepare('SELECT * FROM hms_services WHERE is_active=1 AND id IN ('.implode(',',array_fill(0,count($ids),'?')).')');$q->execute($ids);$rows=$q->fetchAll();
    if (count($rows)!==count($ids)) throw new DomainException('Unavailable service selected.');
    return array_map('activityRow',$rows);
}
function createBooking(array $data): int {
    global $pdo;
    $roomId=(int)$data['room_id'];$cin=(string)$data['check_in'];$cout=(string)$data['check_out'];$ns=validateDates($cin,$cout);
    $guestCount=(int)($data['guests']??1); if ($guestCount<1 || $guestCount>30) throw new DomainException('Invalid guest count.');
    $name=trim((string)$data['guest_name']);$email=trim((string)$data['guest_email']);$phone=trim((string)($data['guest_phone']??''));
    if (strlen($name)<2 || strlen($name)>160 || !filter_var($email,FILTER_VALIDATE_EMAIL) || !preg_match('/^\+[1-9][0-9]{7,14}$/',$phone)) throw new DomainException('Guest contact details are invalid.');
    $source=(string)($data['source']??'website'); if (!in_array($source,['website','phone','walkin','third_party'],true)) throw new DomainException('Invalid booking channel.');
    $external=trim((string)($data['external_reference']??''));
    if ($source==='third_party' && $external==='') throw new DomainException('Third-party reservation reference required.');
    $serviceIds=(array)($data['services']??[]);
    $pdo->beginTransaction();
    try {
        // Lock the physical room before checking overlapping dates; InnoDB is essential.
        $q=$pdo->prepare('SELECT * FROM hms_rooms WHERE id=? AND is_active=1 FOR UPDATE');$q->execute([$roomId]);$room=$q->fetch();
        if (!$room) throw new DomainException('Room no longer available.');
        if ($guestCount>(int)$room['max_guests']) throw new DomainException('Guest count exceeds room capacity.');
        if (occupied($pdo,$roomId,$cin,$cout)) throw new DomainException('Room already booked or held for those dates.');
        $q=$pdo->prepare('SELECT discount_percent FROM hms_channel_rates WHERE channel=?');$q->execute([$source]);$discount=(float)($q->fetchColumn()?:0);
        $roomAmount=channelPrice((float)$room['price_per_night'],$ns,$discount);
        $sv=servicesForIds($serviceIds);$extras=0.0;
        foreach ($sv as $s) $extras+=round((float)$s['price']*($s['billing_unit']==='per_night'?$ns:1),2);
        $extras=round($extras,2);$total=round($roomAmount+$extras,2);
        if (isset($data['expected_total']) && abs($total-(float)$data['expected_total'])>0.001) throw new DomainException('Prices changed. Refresh the summary and verify the new total.');
        if ($total < 0.01) throw new DomainException('This booking has no payable amount. Set a lower discount or a valid room price.');
        $held=$source==='website';$ref='GLG-'.strtoupper(bin2hex(random_bytes(6)));
        $q=$pdo->prepare('INSERT INTO hms_bookings(reference,user_id,room_id,guest_name,guest_email,guest_phone,source,external_reference,check_in,check_out,guests,status,hold_expires_at,room_amount,extras_amount,total_amount,confirmed_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
        $q->execute([$ref,$data['user_id']??null,$roomId,$name,$email,$phone,$source,$external?:null,$cin,$cout,$guestCount,$held?'held':'confirmed',$held?gmdate('Y-m-d H:i:s',time()+1800):null,number_format($roomAmount,2,'.',''),number_format($extras,2,'.',''),number_format($total,2,'.',''),$held?null:gmdate('Y-m-d H:i:s')]);
        $id=(int)$pdo->lastInsertId();
        // Detect an incompatible local status/expiry column before saying the room was held.
        $saved=$pdo->prepare('SELECT status,hold_expires_at FROM hms_bookings WHERE id=?');
        $saved->execute([$id]);$stored=$saved->fetch();
        if(!$stored||$stored['status']!==($held?'held':'confirmed')||($held&&!canConfirmAtReception($stored,time())))throw new DomainException('Could not save a valid room hold. Ask reception to check the booking database schema.');
        $ins=$pdo->prepare('INSERT INTO hms_booking_services(booking_id,service_id,quantity,unit_price,billing_unit,line_total,added_by) VALUES(?,?,?,?,?,?,?)');
        foreach ($sv as $s) $ins->execute([$id,$s['id'],1,$s['price'],$s['billing_unit'],number_format((float)$s['price']*($s['billing_unit']==='per_night'?$ns:1),2,'.',''),'guest']);
        $pdo->commit();return $id;
    }catch(Throwable $e){$pdo->rollBack();throw $e;}
}
function logNotice(?int $bookingId,string $channel,string $event,string $to,bool $ok,string $error=''): void {
    global $pdo; $pdo->prepare('INSERT INTO hms_notifications(booking_id,channel,event_name,recipient,status,error_detail) VALUES(?,?,?,?,?,?)')->execute([$bookingId,$channel,$event,$to,$ok?'sent':'failed',substr($error,0,200)]);
}
function mailReady(): bool {
    return (bool)(cfg('mail_host') && cfg('mail_from') &&
        (!cfg('mail_auth',true) || (cfg('mail_user') && cfg('mail_pass'))) &&
        is_file(__DIR__.'/vendor/autoload.php'));
}
function sendEmail(string $recipient,string $subject,string $body,?int $bookingId=null,string $event='message'): bool {
    $ok=false;$reason='';
    $timeout=max(5,min(20,(int)cfg('mail_timeout',12)));
    $oldSocketTimeout=ini_get('default_socket_timeout');
    try {
        if (!mailReady()) throw new RuntimeException('SMTP is not configured.');
        require_once __DIR__.'/vendor/autoload.php';
        // Apply finite timeouts to the PHP stream and PHPMailer SMTP commands.
        // This is important on Windows when an SMTP/TLS handshake stalls.
        ini_set('default_socket_timeout',(string)$timeout);
        $m=new PHPMailer\PHPMailer\PHPMailer(true);
        $m->isSMTP();
        $m->Host=(string)cfg('mail_host');
        $m->SMTPAuth=(bool)cfg('mail_auth',true);
        $m->Username=(string)cfg('mail_user');
        $m->Password=(string)cfg('mail_pass');
        $m->Timeout=$timeout;
        $m->getSMTPInstance()->Timelimit=$timeout;
        $m->SMTPDebug=0;
        $m->Port=(int)cfg('mail_port',587);
        $mode=(string)cfg('mail_encryption',$m->Port===465?'ssl':'tls');
        if ($mode==='none') {
            if ($m->SMTPAuth) throw new RuntimeException('SMTP authentication requires encryption.');
            $m->SMTPSecure=''; $m->SMTPAutoTLS=false;
        } elseif (in_array($mode,['ssl','tls'],true)) {
            $m->SMTPSecure=$mode==='ssl'?PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS:PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
        } else {
            throw new RuntimeException('Invalid mail encryption; choose ssl or tls.');
        }
        // Leave certificate and hostname verification enabled.
        $m->CharSet='UTF-8';
        $m->setFrom((string)cfg('mail_from'),(string)cfg('mail_from_name','Green Leaf Grand'));
        $m->addAddress($recipient);
        if ($m->SMTPAuth && filter_var($m->Username,FILTER_VALIDATE_EMAIL)) $m->Sender=$m->Username;
        $m->Subject=$subject;$m->Body=$body;
        $m->send();$ok=true;
        $reason='Accepted by SMTP; message ID '.$m->getLastMessageID();
    }catch(Throwable $e){
        $reason=$e->getMessage();
        error_log('Hotel mail failed: '.$reason);
    }finally{
        if ($oldSocketTimeout!==false) ini_set('default_socket_timeout',(string)$oldSocketTimeout);
    }
    logNotice($bookingId,'email',$event,$recipient,$ok,$reason);
    return $ok;
}
function smsReady(): bool {
    return (bool)(cfg('twilio_sid') && cfg('twilio_token') && cfg('twilio_from') && function_exists('curl_init'));
}
function sendSms(string $recipient,string $message,?int $bookingId=null,string $event='booking'): bool {
    $ok=false;$reason='';
    try {
        $sid=(string)cfg('twilio_sid');$token=(string)cfg('twilio_token');$from=(string)cfg('twilio_from');
        if (!$sid || !$token || !$from) throw new RuntimeException('Twilio SMS not configured.');
        if (!preg_match('/^\+[1-9][0-9]{7,14}$/',$recipient)) throw new RuntimeException('Use E.164 phone format, e.g. +94...');
        $c=curl_init('https://api.twilio.com/2010-04-01/Accounts/'.rawurlencode($sid).'/Messages.json');
        curl_setopt_array($c,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>http_build_query(['From'=>$from,'To'=>$recipient,'Body'=>$message]),CURLOPT_USERPWD=>$sid.':'.$token,CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>12]);
        $body=curl_exec($c);$status=(int)curl_getinfo($c,CURLINFO_HTTP_CODE);$err=curl_error($c);curl_close($c);
        if ($body===false || $status<200 || $status>=300) throw new RuntimeException('SMS provider HTTP '.$status.' '.$err);
        $result=json_decode((string)$body,true);
        if (!is_array($result) || empty($result['sid']) || in_array($result['status']??'',['failed','undelivered','canceled'],true)) throw new RuntimeException('SMS provider did not accept the message.');
        $ok=true;$reason='Accepted by SMS provider; SID '.$result['sid'];
    }catch(Throwable $e){$reason=$e->getMessage();error_log('Hotel SMS failed: '.$reason);}
    logNotice($bookingId,'sms',$event,$recipient,$ok,$reason);return $ok;
}
function bookingExtras(int $id): array {
    global $pdo;
    $q=$pdo->prepare('SELECT s.id,s.code,s.name,bs.quantity,bs.line_total FROM hms_booking_services bs JOIN hms_services s ON s.id=bs.service_id WHERE bs.booking_id=? ORDER BY bs.id');
    $q->execute([$id]);return array_map('activityRow',$q->fetchAll());
}
function pendingRefundAmount(int $id): float {
    global $pdo;
    $q=$pdo->prepare("SELECT COALESCE(SUM(r.amount),0) FROM hms_refunds r JOIN hms_payments p ON r.payment_id=p.id WHERE p.booking_id=? AND r.status IN ('pending','processing') AND p.status<>'chargeback_review'");
    $q->execute([$id]);return round((float)$q->fetchColumn(),2);
}
function netPaidAmount(int $id): float {
    global $pdo;
    $q=$pdo->prepare("SELECT COALESCE(SUM(r.amount),0) FROM hms_refunds r JOIN hms_payments p ON r.payment_id=p.id WHERE p.booking_id=? AND p.status='paid' AND r.status='refunded'");
    $q->execute([$id]);return max(0,round(paidAmount($id)-(float)$q->fetchColumn(),2));
}
function bookingPaymentLabel(array $b,array $demo): string {
    global $pdo;
    if ($demo['rows']) return 'Demo · '.implode(', ',array_unique(array_column($demo['rows'],'method')));
    $q=$pdo->prepare("SELECT DISTINCT method FROM hms_payments WHERE booking_id=? AND status='paid'");
    $q->execute([(int)$b['id']]);
    $labels=['cash'=>'Cash at reception','payhere'=>'PayHere','third_party'=>'Third party'];
    $methods=[];
    foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $key) $methods[]=$labels[$key]??'Other';
    if ($methods) return implode(', ',$methods);
    return in_array($b['status'],['cancelled','expired'],true)?'Unpaid':'Pay at reception';
}
function bookingMessage(array $b,string $event): string {
    $id=(int)$b['id'];
    $demo=demoLedger($id);
    $prefix=$demo['rows'] ? "DEMO PAYMENT ONLY. No real money moved.\n" : '';
    $prefix.='Payment method: '.bookingPaymentLabel($b,$demo)."\n";
    $text=$prefix.reservationMessage($b,bookingExtras($id),$event,netPaidAmount($id)+$demo['net'],refundAmount($id)+$demo['refunded'],pendingRefundAmount($id),
        (string)cfg('check_in_time','14:00'),(string)cfg('check_out_time','11:00'));
    require_once __DIR__.'/parking-bays.php';
    if($route=bookingParkingRoute($b))$text.="\nParking: ".$route;
    foreach($demo['rows'] as $row)$text.="\nDemo receipt: ".$row['reference'].' · '.$row['method'].' · '.money($row['amount']).' · '.($row['refunded_at']?'Refunded':'Paid');
    return $text;
}
/** Caller must lock booking row in a transaction. Refund requests never claim cash was returned. */
function cancelLockedBooking(array $b,string $reason): void {
    global $pdo;
    if (!canCancelBooking($b)) throw new DomainException('Only unstayed room holds or confirmed reservations can be cancelled.');
    if (trim($reason)==='') throw new DomainException('Cancellation reason required.');
    $id=(int)$b['id'];
    $pdo->prepare("UPDATE hms_bookings SET status='cancelled',hold_expires_at=NULL,cancelled_at=UTC_TIMESTAMP(),cancellation_reason=?,final_total=0 WHERE id=?")->execute([$reason,$id]);
    if (demoTable()) $pdo->prepare('UPDATE hms_demo_payments SET refunded_at=UTC_TIMESTAMP() WHERE booking_id=? AND refunded_at IS NULL')->execute([$id]);
    $pdo->prepare("INSERT IGNORE INTO hms_refunds(payment_id,amount,status) SELECT id,amount,'pending' FROM hms_payments WHERE booking_id=? AND status='paid'")->execute([$id]);
}
/** Caller must hold booking row lock. No fake cash receipt is inserted. */
function confirmReceptionLocked(array $b): void {
    global $pdo;
    if (!canConfirmAtReception($b,time())) throw new DomainException('Room hold expired or has already been processed.');
    if (paidAmount((int)$b['id'])>0) throw new DomainException('Contact reception to reconcile existing payment.');
    $pdo->prepare("UPDATE hms_bookings SET status='confirmed',hold_expires_at=NULL,confirmed_at=UTC_TIMESTAMP() WHERE id=?")->execute([(int)$b['id']]);
}
/** Transport acceptance is not final inbox/handset delivery. Each channel retries independently. */
function bookingNotice(int $id,string $event='confirmed',bool $resend=false,array $channels=['email','sms']): void {
    global $pdo;
    $lock='hotel-notice-'.$id.'-'.$event;
    $q=$pdo->prepare('SELECT GET_LOCK(?,0)');$q->execute([$lock]);
    if ((int)$q->fetchColumn()!==1) return;
    try {
        $b=booking($id);
        if(!$b)return;
        $checkoutReceipt=$event==='checkout_payment'&&$b['status']==='checkout_pending'&&checkoutDue((float)$b['final_total'],netPaidAmount($id)+demoLedger($id)['net'])<0.01;
        if($b['status']!==$event&&!$checkoutReceipt)return;
        $msg=bookingMessage($b,$event);
        $q=$pdo->prepare("SELECT channel FROM hms_notifications WHERE booking_id=? AND event_name=? AND status='sent'");
        $q->execute([$id,$event]);$accepted=$q->fetchAll(PDO::FETCH_COLUMN);
        if (in_array('email',$channels,true) && ($resend || !in_array('email',$accepted,true))) {
            try { sendEmail($b['guest_email'],'Green Leaf Grand - Booking '.$event.' - '.$b['reference'],$msg,$id,$event); }
            catch(Throwable $e) { error_log('Booking email notice logging failed: '.$e->getMessage()); }
        }
        if (in_array('sms',$channels,true) && $b['guest_phone']!=='' && ($resend || !in_array('sms',$accepted,true))) {
            try { sendSms(customerPhone((string)$b['guest_phone'])??$b['guest_phone'],$msg,$id,$event); }
            catch(Throwable $e) { error_log('Booking SMS notice logging failed: '.$e->getMessage()); }
        }
    } finally {
        $q=$pdo->prepare('SELECT RELEASE_LOCK(?)');$q->execute([$lock]);
    }
}
/**
 * Recover a missed or failed current-state notice using existing booking and notification rows.
 * No duplicate sending after provider acceptance, no stale confirmations after cancellation.
 * Bounded to three logged attempts per channel and at least 15 minutes between attempts.
 * Only scan recent bookings; manual retry/resend remains available for older bookings.
 */
function retryBookingNotices(int $limit=20): int {
    global $pdo;
    $limit=max(1,min(100,$limit));
    $channels=[];
    if (mailReady()) $channels[]='email';
    if (smsReady()) $channels[]='sms';
    if (!$channels) return 0;
    $q=$pdo->query("SELECT GET_LOCK('hotel-notice-retry-worker',0)");
    if ((int)$q->fetchColumn()!==1) return 0;
    $attempts=0;
    try {
        foreach($channels as $channel) {
            if ($attempts >= $limit) break;
            $remaining=$limit-$attempts;
            $recipient=$channel==='email'?'b.guest_email':'b.guest_phone';
            $sql="SELECT b.id,b.status
                FROM hms_bookings b
                WHERE b.status IN ('confirmed','cancelled','completed')
                  AND $recipient <> ''
                  AND CASE b.status WHEN 'confirmed' THEN b.confirmed_at WHEN 'cancelled' THEN b.cancelled_at ELSE b.checked_out_at END >= UTC_TIMESTAMP()-INTERVAL 7 DAY
                  AND NOT EXISTS (SELECT 1 FROM hms_notifications n WHERE n.booking_id=b.id AND n.event_name=b.status AND n.channel=? AND n.status='sent')
                  AND (SELECT COUNT(*) FROM hms_notifications n WHERE n.booking_id=b.id AND n.event_name=b.status AND n.channel=?) < 3
                  AND NOT EXISTS (SELECT 1 FROM hms_notifications n WHERE n.booking_id=b.id AND n.event_name=b.status AND n.channel=? AND n.created_at>UTC_TIMESTAMP()-INTERVAL 15 MINUTE)
                ORDER BY b.id DESC LIMIT ".$remaining;
            $q=$pdo->prepare($sql);$q->execute([$channel,$channel,$channel]);$rows=$q->fetchAll();
            foreach($rows as $row) {
                try { bookingNotice((int)$row['id'],$row['status'],false,[$channel]); }
                catch(Throwable $e) { error_log('Notification retry failed: '.$e->getMessage()); }
                $attempts++;
            }
        }
    } finally {
        $pdo->query("SELECT RELEASE_LOCK('hotel-notice-retry-worker')");
    }
    return $attempts;
}
function roomImage(array $room): string {
    // Photo-style AI-generated sample images, NOT photographs of real hotel rooms.
    // Keep any hotel-supplied custom photo already stored in the database.
    $type = strtolower(trim(preg_replace('/\s+/', ' ', (string)($room['room_type'] ?? ''))));
    $category = [
        'single non-ac'=>'single-non-ac.jpg', 'single non ac'=>'single-non-ac.jpg',
        'single ac'=>'single-ac.jpg',
        'double non-ac'=>'double-non-ac.jpg', 'double non ac'=>'double-non-ac.jpg',
        'double ac'=>'double-ac.jpg',
        'family non-ac'=>'family-non-ac.jpg', 'family non ac'=>'family-non-ac.jpg',
        'family ac'=>'family-ac.jpg',
        'master bedroom'=>'master-bedroom.jpg',
        'deluxe room'=>'deluxe-room.jpg',
        'guest room'=>'guest-room.jpg',
    ];
    $name = basename((string)($room['image_path'] ?? ''));
    $oldPlaceholders = ['hotel1photo.webp','logo.jpg','greenleafgrandlogo.png'];
    if ($name !== '' && !in_array(strtolower($name), $oldPlaceholders, true)
        && !preg_match('/^room-type-[1-9]\.svg$/i', $name)
        && is_file(__DIR__.'/image/'.$name)) {
        return 'image/'.rawurlencode($name);
    }
    $image = $category[$type] ?? 'guest-room.jpg';
    return is_file(__DIR__.'/image/'.$image) ? 'image/'.rawurlencode($image) : 'image/hotel1photo.webp';
}

/**
 * Process a signed gateway callback with transaction locks and idempotent receipt state.
 * Returns an HTTP status and optional confirmation event for the caller to deliver after commit.
 */
function processPayHereNotification(array $data): array {
    global $pdo;
    $reply=static fn(int $http,string $message,?int $confirmedId=null):array=>['http'=>$http,'message'=>$message,'confirmed_id'=>$confirmedId];
    foreach(['merchant_id','order_id','payhere_amount','payhere_currency','status_code','md5sig'] as $key) {
        if (!isset($data[$key]) || !is_scalar($data[$key])) return $reply(400,'Malformed callback');
    }
    $merchant=(string)$data['merchant_id'];$order=(string)$data['order_id'];$rawAmount=(string)$data['payhere_amount'];
    $currency=(string)$data['payhere_currency'];$status=(string)$data['status_code'];$signature=(string)$data['md5sig'];
    $secret=(string)cfg('payhere_merchant_secret');
    if (!$secret || !cfg('payhere_merchant_id') || !preg_match('/^[a-fA-F0-9]{32}$/D',$signature) ||
        !hash_equals((string)cfg('payhere_merchant_id'),$merchant) ||
        !hash_equals(payhereCallbackSignature($merchant,$order,$rawAmount,$currency,$status,$secret),strtoupper($signature))) return $reply(403,'Invalid signature');
    if (!preg_match('/^[0-9]{1,9}(?:\.[0-9]{1,2})?$/D',$rawAmount) || $currency!=='LKR' || (float)$rawAmount<=0 ||
        !in_array($status,['2','0','-1','-2','-3'],true)) return $reply(400,'Invalid payment notification');
    if ($order==='' || strlen($order)>120) return $reply(400,'Invalid order');
    $q=$pdo->prepare("SELECT booking_id FROM hms_payments WHERE order_reference=? AND method='payhere'");$q->execute([$order]);$bookingId=(int)$q->fetchColumn();
    if (!$bookingId) return $reply(404,'Unknown order');
    $pdo->beginTransaction();
    try {
        $q=$pdo->prepare('SELECT * FROM hms_bookings WHERE id=? FOR UPDATE');$q->execute([$bookingId]);$b=$q->fetch();
        $q=$pdo->prepare("SELECT * FROM hms_payments WHERE booking_id=? AND order_reference=? AND method='payhere' FOR UPDATE");$q->execute([$bookingId,$order]);$p=$q->fetch();
        if (!$b || !$p || number_format((float)$rawAmount,2,'.','')!==number_format((float)$p['amount'],2,'.','') || $p['currency']!==$currency) {
            $pdo->rollBack();return $reply(400,'Payment amount mismatch');
        }
        if ($status==='-3' && in_array($p['status'],['paid','reconciliation_required','refund_pending','refunded'],true)) {
            // Block manual refund recording for disputed receipts, including late payments.
            $pdo->prepare("UPDATE hms_payments SET status='chargeback_review' WHERE id=?")->execute([$p['id']]);
            $pdo->commit();return $reply(200,'Chargeback flagged for manual review');
        }
        if (in_array($p['status'],['paid','reconciliation_required','chargeback_review','refund_pending','refunded'],true)) {
            $pdo->commit();return $reply(200,'Already processed');
        }
        $confirmedId=null;
        if ($status==='2') {
            $paymentId=is_scalar($data['payment_id']??null)?trim((string)$data['payment_id']):'';
            if ($paymentId==='' || strlen($paymentId)>120) {$pdo->rollBack();return $reply(400,'Provider payment reference missing or invalid');}
            $alreadyPaid=netPaidAmount($bookingId);
            $bill=(float)($p['phase']==='checkout'?$b['final_total']:$b['total_amount']);
            $disposition=paymentDisposition($p['phase'],$b['status'],$b['hold_expires_at'],(int)round((float)$p['amount']*100),(int)round(($bill-$alreadyPaid)*100),time());
            $newStatus=$disposition==='reconciliation_required'?'reconciliation_required':'paid';
            $pdo->prepare('UPDATE hms_payments SET status=?,provider_payment_id=?,paid_at=UTC_TIMESTAMP() WHERE id=?')->execute([$newStatus,$paymentId,$p['id']]);
            if ($disposition==='confirm_booking') {
                $pdo->prepare("UPDATE hms_bookings SET status='confirmed',hold_expires_at=NULL,confirmed_at=UTC_TIMESTAMP() WHERE id=?")->execute([$bookingId]);
                $confirmedId=$bookingId;
            } elseif ($disposition==='reconciliation_required' && (in_array($b['status'],['cancelled','expired'],true) ||
                ($b['status']==='held' && !canConfirmAtReception($b,time())))) {
                // Verified receipt for a definitively cancelled/expired hold: request review/refund, never issue money here.
                $pdo->prepare("INSERT IGNORE INTO hms_refunds(payment_id,amount,status) VALUES(?,?,'pending')")->execute([$p['id'],$p['amount']]);
                if ($b['status']==='held') $pdo->prepare("UPDATE hms_bookings SET status='expired',hold_expires_at=NULL WHERE id=?")->execute([$bookingId]);
            }
        } elseif (in_array($status,['-1','-2','-3'],true)) {
            $pdo->prepare("UPDATE hms_payments SET status='failed' WHERE id=?")->execute([$p['id']]);
        }
        $pdo->commit();return $reply(200,'OK',$confirmedId);
    } catch(Throwable $e) {if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
