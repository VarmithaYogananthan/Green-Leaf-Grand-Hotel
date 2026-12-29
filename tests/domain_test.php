<?php
declare(strict_types=1);
require dirname(__DIR__).'/domain.php';
require dirname(__DIR__).'/jwt.php';
function cfg(string $key,mixed $default=''): mixed { return $key==='jwt_secret' ? str_repeat('test-only-',8):$default; }
function check(bool $condition,string $message): void { if (!$condition) throw new RuntimeException($message); }
check(nights('2027-01-01','2027-01-03')===2,'nights');
try { nights('2027-02-30','2027-03-02'); throw new RuntimeException('Invalid date accepted'); } catch (DomainException $e) {}
check(channelPrice(5000,2,10)===9000.0,'discount');
check(checkoutDue(10000,12000)===0.0,'due');
check(paymentDisposition('booking','held',gmdate('Y-m-d H:i:s',time()+30),100,100,time())==='confirm_booking','valid hold');
check(paymentDisposition('booking','expired',gmdate('Y-m-d H:i:s',time()-30),100,100,time())==='reconciliation_required','expired hold');
$token=hotelJwtIssue(1,'customer'); check(hotelJwtVerify($token)['sub']==='1','JWT');
check(hotelJwtVerify($token.'a')===null,'tampered JWT');
echo "Domain tests passed\n";
check(canCancelBooking(['status'=>'held','checked_in_at'=>null]),'cancel unpaid hold');
check(canCancelBooking(['status'=>'confirmed','checked_in_at'=>null]),'cancel unused confirmation');
foreach(['checked_in','checkout_pending','completed','cancelled','expired'] as $state) check(!canCancelBooking(['status'=>$state]),'cannot cancel '.$state);
check(!canCancelBooking(['status'=>'confirmed','checked_in_at'=>'2027-01-01 12:00:00']),'visited room protected');
check(canConfirmAtReception(['status'=>'held','hold_expires_at'=>gmdate('Y-m-d H:i:s',time()+60)],time()),'active reception hold');
check(!canConfirmAtReception(['status'=>'held','hold_expires_at'=>gmdate('Y-m-d H:i:s',time()-60)],time()),'expired reception hold');
check(!canConfirmAtReception(['status'=>'confirmed','hold_expires_at'=>gmdate('Y-m-d H:i:s',time()+60)],time()),'no repeated confirmation');
check(paymentDisposition('booking','cancelled',null,100,100,time())==='reconciliation_required','late cancelled payment');
check(paymentDisposition('booking','confirmed',null,100,100,time())==='reconciliation_required','late payment after cash confirmation');
check(paymentDisposition('checkout','checkout_pending',null,100,100,time())==='pay_checkout','valid checkout payment');
check(paymentDisposition('checkout','completed',null,100,100,time())==='reconciliation_required','late checkout payment');
$b=['reference'=>'GLG-TEST','room_number'=>'F101','room_name'=>'Room','created_at'=>'2027-01-01 05:00:00','confirmed_at'=>'2027-01-01 05:05:00','check_in'=>'2027-01-02','check_out'=>'2027-01-04','guests'=>1,'room_amount'=>7000,'total_amount'=>8000,'status'=>'confirmed'];
$msg=reservationMessage($b,[['name'=>'Spa','quantity'=>1,'line_total'=>1000]],'confirmed',0,0,0);
foreach(['GLG-TEST','F101','10:30 AM','14:00','11:00','Spa','LKR 8,000.00','Balance due: LKR 8,000.00'] as $piece) check(str_contains($msg,$piece),'notice includes '.$piece);
$b['status']='cancelled';$b['final_total']=0;
$msg=reservationMessage($b,[],'cancelled',8000,0,8000);
check(str_contains($msg,'Balance due: LKR 0.00') && str_contains($msg,'Refund pending: LKR 8,000.00'),'cancel notice');
echo "Booking lifecycle tests passed\n";

require dirname(__DIR__).'/greenleaf_frontdesk.php';
$deskStart=new DateTimeImmutable('2027-02-27',new DateTimeZone('Asia/Colombo'));
check(glDeskDate('2027-02-30',$deskStart)===$deskStart,'invalid calendar date falls back');
check(glDeskDate(['x'],$deskStart)===$deskStart,'reject array date');
$days=glDeskDays($deskStart);
check(count($days)===7 && $days[2]==='2027-03-01','calendar crosses month');
$grid=glDeskGrid([
    ['room_id'=>1,'check_in'=>'2027-02-26','check_out'=>'2027-02-28'],
    ['room_id'=>1,'check_in'=>'2027-02-28','check_out'=>'2027-03-02'],
    ['room_id'=>3,'check_in'=>'2027-02-27','check_out'=>'2027-02-28'],
],$days);
check(count($grid[1]['2027-02-27'])===1 && count($grid[1]['2027-02-28'])===1 && empty($grid[1]['2027-03-02']),'checkout night excluded; consecutive stays visible');
check(glDeskAvailability([['id'=>1,'is_active'=>1],['id'=>2,'is_active'=>1],['id'=>3,'is_active'=>0]],$grid,$days[0])===['active'=>2,'booked'=>1,'available'=>1,'disabled'=>1],'inactive rooms excluded from active inventory');
echo "Front desk calendar domain tests passed\n";

require __DIR__.'/property_profile_test.php';

require_once dirname(__DIR__).'/greenleaf_availability.php';
check(glNextStay('2027-01-01','2027-01-03',[
    ['check_in'=>'2027-01-01','check_out'=>'2027-01-03'],
    ['check_in'=>'2027-01-04','check_out'=>'2027-01-06'],
    ['check_in'=>'2027-01-08','check_out'=>'2027-01-09']
])==='2027-01-06','next availability skips a gap too short for the requested stay');
check(glNextStay('2027-01-03','2027-01-04',[['check_in'=>'2027-01-01','check_out'=>'2027-01-03']])==='2027-01-03','checkout day is available for new night');
echo "Guest next-availability tests passed\n";

require_once dirname(__DIR__).'/greenleaf_admin_session.php';
$now=1700000000;
check(glAdminSessionValid(['gl_admin_activity'=>$now-299,'gl_admin_presence'=>$now-89],$now),'admin lease active');
check(!glAdminSessionValid(['gl_admin_activity'=>$now-300,'gl_admin_presence'=>$now],$now),'idle expiry');
check(!glAdminSessionValid(['gl_admin_activity'=>$now,'gl_admin_presence'=>$now-90],$now),'presence expiry');
check(!glAdminSessionValid([], $now),'legacy session must reauthenticate');
require_once dirname(__DIR__).'/greenleaf_growth.php';
$periods=glGrowthPeriods(new DateTimeImmutable('2027-01-02',new DateTimeZone('Asia/Colombo')));
check(count($periods)===6&&$periods[0]['start']->format('Y-m-d')==='2026-08-01'&&$periods[5]['end']->format('Y-m-d')==='2027-01-03','growth dates cross year and stop at today');
echo "Admin session and growth period tests passed\n";


require_once dirname(__DIR__).'/stay-guide.php';
$floorTotals=[1=>0,2=>0,3=>0];
for($n=101;$n<=145;$n++)$floorTotals[glLevel(['room_number'=>(string)$n])]++;
check($floorTotals===[1=>15,2=>15,3=>15],'45 legacy rooms occupy 15 rooms per floor');
foreach(['101'=>1,'115'=>1,'116'=>2,'130'=>2,'131'=>3,'145'=>3,'201'=>2,'301'=>3,'F145'=>1,'001'=>0,'suite'=>4] as $number=>$expected)check(glLevel(['room_number'=>(string)$number])===$expected,'floor assignment '.$number);
echo "Room floor directory tests passed\n";
