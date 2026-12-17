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
