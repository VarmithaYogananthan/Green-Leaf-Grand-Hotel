<?php
declare(strict_types=1);
date_default_timezone_set('UTC');
// Never show stack arguments (which can contain passwords, OTPs or reset links) in a web response.
if (PHP_SAPI !== 'cli') {
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('X-Frame-Options: DENY');
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
    ini_set('zend.exception_ignore_args', '1');
}
if (PHP_SAPI !== 'cli') {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    $portalScope=defined('GL_ADMIN_SESSION')&&GL_ADMIN_SESSION?'admin':'public';
    session_name($portalScope==='admin'?'greenleaf_admin':'greenleaf_hms');
    session_set_cookie_params(['lifetime'=>0,'path'=>'/','secure'=>!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off','httponly'=>true,'samesite'=>'Lax']);
    if (session_status() !== PHP_SESSION_ACTIVE) session_start();
    // Never attach a session ID from the other portal, even if a cookie is manually copied.
    $storedScope=$_SESSION['gl_portal_scope']??null;
    if(($storedScope!==null && $storedScope!==$portalScope)
        || ($storedScope===null && (($portalScope==='public' && ($_SESSION['role']??'')==='admin') || ($portalScope==='admin'&&isset($_SESSION['user_id']))))) {
        session_write_close();
        unset($_COOKIE[session_name()]);
        session_id('');
        session_start();
        $_SESSION=[];
        session_regenerate_id(true);
    }
    $_SESSION['gl_portal_scope']=$portalScope;
}
// Web: one directory above DOCUMENT_ROOT. CLI: set HOTEL_CONFIG_PATH explicitly,
// or search two possible ancestor locations without ever using public defaults.
$webRoot = (string)($_SERVER['DOCUMENT_ROOT'] ?? '');
$webParent = $webRoot !== '' && is_dir($webRoot) ? dirname((string)realpath($webRoot)) : '';
$cliCandidate = dirname(__DIR__).DIRECTORY_SEPARATOR.'hotel-secrets.php';
$cliCandidate2 = dirname(dirname(__DIR__)).DIRECTORY_SEPARATOR.'hotel-secrets.php';
$configFile = getenv('HOTEL_CONFIG_PATH') ?: ($webParent !== '' ? $webParent.DIRECTORY_SEPARATOR.'hotel-secrets.php' : (is_file($cliCandidate2) ? $cliCandidate2 : $cliCandidate));
if (is_file($configFile)) {
    $cfg = require $configFile;
} elseif (getenv('HOTEL_DB_NAME') && getenv('HOTEL_DB_USER')) {
    // Explicit environment configuration for local Docker or managed hosting.
    $cfg = [
        'db_host'=>getenv('HOTEL_DB_HOST') ?: '127.0.0.1',
        'db_port'=>(int)(getenv('HOTEL_DB_PORT') ?: 3306),
        'db_name'=>getenv('HOTEL_DB_NAME'), 'db_user'=>getenv('HOTEL_DB_USER'),
        'db_pass'=>(string)getenv('HOTEL_DB_PASS'), 'jwt_secret'=>(string)getenv('HOTEL_JWT_SECRET'),
        'base_url'=>getenv('HOTEL_BASE_URL') ?: 'http://localhost:8080',
        'hotel_name'=>getenv('HOTEL_NAME') ?: 'Green Leaf Grand',
        'hotel_contact_address'=>(string)getenv('HOTEL_CONTACT_ADDRESS'),
        'hotel_contact_location'=>(string)getenv('HOTEL_CONTACT_LOCATION'),
        'hotel_contact_phone'=>(string)getenv('HOTEL_CONTACT_PHONE'),
        'hotel_contact_landline'=>(string)getenv('HOTEL_CONTACT_LANDLINE'),
        'hotel_contact_email'=>(string)getenv('HOTEL_CONTACT_EMAIL'),
        'hotel_opening_hours'=>(string)getenv('HOTEL_OPENING_HOURS'),
        'hotel_map_query'=>(string)getenv('HOTEL_MAP_QUERY'),
        'local_payment_demo'=>getenv('HOTEL_LOCAL_PAYMENT_DEMO') === 'false'?false:null,
        'staff_portal_enabled'=>!in_array(getenv('HOTEL_STAFF_PORTAL_ENABLED'),['0','false'],true),
        'mail_host'=>(string)getenv('HOTEL_MAIL_HOST'), 'mail_port'=>(int)(getenv('HOTEL_MAIL_PORT') ?: 587),
        'mail_user'=>(string)getenv('HOTEL_MAIL_USER'), 'mail_pass'=>(string)getenv('HOTEL_MAIL_PASS'),
        'mail_from'=>(string)getenv('HOTEL_MAIL_FROM'),
        'mail_auth'=>getenv('HOTEL_MAIL_AUTH') !== 'false',
        'mail_encryption'=>getenv('HOTEL_MAIL_ENCRYPTION') ?: 'tls',
        'mail_timeout'=>(int)(getenv('HOTEL_MAIL_TIMEOUT') ?: 12),
        'allow_pay_at_reception'=>getenv('HOTEL_ALLOW_PAY_AT_RECEPTION') !== 'false',
        'check_in_time'=>getenv('HOTEL_CHECK_IN_TIME') ?: '14:00', 'check_out_time'=>getenv('HOTEL_CHECK_OUT_TIME') ?: '11:00',
        'payhere_merchant_id'=>(string)getenv('HOTEL_PAYHERE_MERCHANT_ID'),
        'payhere_merchant_secret'=>(string)getenv('HOTEL_PAYHERE_MERCHANT_SECRET'),
        'payhere_sandbox'=>getenv('HOTEL_PAYHERE_SANDBOX') !== 'false',
        'twilio_sid'=>(string)getenv('HOTEL_TWILIO_SID'), 'twilio_token'=>(string)getenv('HOTEL_TWILIO_TOKEN'), 'twilio_from'=>(string)getenv('HOTEL_TWILIO_FROM'),
    ];
} else {
    http_response_code(503);
    exit('Hotel configuration missing. Follow README setup instructions.');
}
if (!is_array($cfg) || empty($cfg['db_name']) || empty($cfg['db_user']) || $cfg['db_user']==='YOUR_DATABASE_USER'
    || !is_string($cfg['jwt_secret'] ?? null) || strlen($cfg['jwt_secret']) < 32) {
    http_response_code(503); exit('Configure the hotel database credentials and a random JWT secret first.');
}
try {
    $pdo = new PDO('mysql:host='.$cfg['db_host'].';port='.(int)($cfg['db_port']??3306).';dbname='.$cfg['db_name'].';charset=utf8mb4', $cfg['db_user'], $cfg['db_pass'], [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_CASE=>PDO::CASE_LOWER, PDO::ATTR_EMULATE_PREPARES=>false]);
    $pdo->exec("SET time_zone = '+00:00'");
} catch (Throwable $e) {
    error_log('Hotel database connection failed: '.$e->getMessage());
    http_response_code(503); exit('Database currently unavailable.');
}
require_once __DIR__.'/domain.php';
require_once __DIR__.'/jwt.php';
require_once __DIR__.'/lib.php';

require_once __DIR__.'/greenleaf_customer_hold.php';
glCustomerHoldGuard();
