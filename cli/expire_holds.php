<?php
if (PHP_SAPI!=='cli') {http_response_code(403);exit('CLI only');}
require dirname(__DIR__).'/config.php';
try {echo 'Expired holds: '.expireDueHolds(500).PHP_EOL;}catch(Throwable $e){error_log($e->getMessage());fwrite(STDERR,"Expiry job failed\n");exit(1);}
