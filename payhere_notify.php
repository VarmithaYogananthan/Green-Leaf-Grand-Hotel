<?php
// Public PayHere server-to-server endpoint. NEVER accept browser return as proof of payment.
declare(strict_types=1);
require __DIR__.'/config.php';
if ($_SERVER['REQUEST_METHOD']!=='POST') {http_response_code(405);exit;}
try {
    $result=processPayHereNotification($_POST);
    http_response_code($result['http']);
    echo $result['message'];
    if ($result['confirmed_id']!==null) {
        if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
        try { bookingNotice($result['confirmed_id'],'confirmed'); }
        catch(Throwable $e) { error_log('Booking notice failure: '.$e->getMessage()); }
    }
} catch(Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('PayHere notification failure: '.$e->getMessage());
    http_response_code($e instanceof DomainException?400:500);
    exit('Callback not processed');
}
