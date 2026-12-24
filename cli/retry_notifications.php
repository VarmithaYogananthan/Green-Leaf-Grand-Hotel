<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
require dirname(__DIR__).'/config.php';
$attempts=retryBookingNotices(20);
echo 'Notification recovery candidates attempted: '.$attempts.PHP_EOL;
