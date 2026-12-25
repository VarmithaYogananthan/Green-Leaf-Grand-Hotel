<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli') exit(1);
require dirname(__DIR__).'/config.php';
function check(bool $condition,string $message): void {if(!$condition) throw new RuntimeException($message);}
if (getenv('HOTEL_CI_TEST')==='1') {
    check((int)$pdo->query("SELECT COUNT(*) FROM hms_rooms WHERE is_active=1")->fetchColumn()===14,'fresh sample rooms');
    check((int)$pdo->query("SELECT COUNT(*) FROM hms_services WHERE is_active=1 AND price>0")->fetchColumn()===7,'priced demo services');
    check(demoTable(),'demo ledger exists after schema import');
}
$room=$pdo->query("SELECT * FROM hms_rooms ORDER BY id LIMIT 1")->fetch();
check((bool)$room,'demo rooms');
$in=(new DateTimeImmutable('tomorrow',new DateTimeZone('Asia/Colombo')))->format('Y-m-d');
$out=(new DateTimeImmutable('+3 days',new DateTimeZone('Asia/Colombo')))->format('Y-m-d');
$data=['room_id'=>$room['id'],'guest_name'=>'Integration Test','guest_email'=>'test@example.invalid','guest_phone'=>'+94770000000','source'=>'website','check_in'=>$in,'check_out'=>$out,'guests'=>1,'services'=>[]];
$id=createBooking($data);
try {
    check(booking($id)['status']==='held','booking hold');
    try {createBooking($data);throw new RuntimeException('Overlapping booking was accepted');}catch(DomainException $e){}
    $pdo->prepare("UPDATE hms_bookings SET hold_expires_at=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 MINUTE) WHERE id=?")->execute([$id]);
    expireDueHolds();check(booking($id)['status']==='expired','hold expiration');
} finally {
    $pdo->prepare('DELETE FROM hms_bookings WHERE id=?')->execute([$id]);
}
echo "Database tests passed\n";
