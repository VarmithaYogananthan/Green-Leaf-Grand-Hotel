<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli') exit(1);
require dirname(__DIR__).'/config.php';
function check(bool $condition,string $message): void {if(!$condition) throw new RuntimeException($message);}
if (getenv('HOTEL_CI_TEST')==='1') {
    check((int)$pdo->query("SELECT COUNT(*) FROM hms_rooms WHERE is_active=1")->fetchColumn()===14,'fresh sample rooms');
    check((int)$pdo->query("SELECT COUNT(*) FROM hms_services WHERE is_active=1 AND price>0")->fetchColumn()===6,'six priced demo services');
    check((int)$pdo->query("SELECT COUNT(*) FROM hms_services WHERE code='parking' AND is_active=1 AND price=0 AND billing_unit='per_booking'")->fetchColumn()===1,'complimentary parking remains bookable');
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
require_once dirname(__DIR__).'/greenleaf_hr.php';
check(glCents('50000.01')===5000001 && glDecimal(5000001)==='50000.01','salary integer cents');
check(glHours('22:00:00','06:00:00')==='8h 0m','overnight working hours');
check(glLocalDateTime('2027-01-01T08:00')==='2027-01-01 08:00:00','local attendance date');
foreach(['-0.01','1.234','a'] as $invalid){try{glCents($invalid);throw new RuntimeException('Invalid amount accepted');}catch(DomainException $e){}}
if(getenv('HOTEL_CI_TEST')==='1'){
    check((int)$pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('gl_staff_profiles','gl_salary_months','gl_salary_payments','gl_staff_attendance')")->fetchColumn()===4,'payroll schema ready');
}
echo "Database tests passed\n";
