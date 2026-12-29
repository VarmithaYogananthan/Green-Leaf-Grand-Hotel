<?php
declare(strict_types=1);
// Fictional staff data for the local project demonstration, never real employees.
require_once __DIR__.'/greenleaf_hr.php';

function glSampleStaffRoster(bool $expanded=false): array {
    // Name, role, department, LKR monthly salary, daily start/end and scheduled duty.
    $roster = [
        ['Arun Kannan','Hotel Manager','management','95000.00','09:00','17:00','Daily hotel operations'],
        ['Nila Rajan','Receptionist','reception','45000.00','07:00','15:00','Guest check-in and enquiries'],
        ['Kavin Selvan','Receptionist','reception','45000.00','15:00','23:00','Guest check-in and enquiries'],
        ['Meera Kumar','Chef','food','70000.00','06:00','14:00','Kitchen and meal preparation'],
        ['Ravi Thasan','Waiter','food','38000.00','12:00','20:00','Restaurant service'],
        ['Anjali Nesan','Housekeeper','housekeeping','40000.00','08:00','16:00','Room cleaning and linen'],
        ['Suresh Mani','Security Officer','security','43000.00','22:00','06:00','Overnight security'],
        ['Priya Sivan','Spa Therapist','spa','55000.00','10:00','18:00','Spa appointments'],
        ['Dilan Ravi','Pool & Gym Attendant','gym','42000.00','08:00','16:00','Pool and fitness facilities'],
        ['Vijay Nathan','Parking Attendant','parking','39000.00','14:00','22:00','Parking and vehicle assistance'],
    ];
    if($expanded)$roster[]=['Tharuka Silva','Maintenance Technician','maintenance','52000.00','08:00','16:00','Inspect fixtures and repair hotel equipment'];
    return $roster;
}

function glSeedSampleStaff(PDO $pdo,int $adminId,?array $onlyIndexes=null,bool $expanded=false): int {
    if(!glStaffDemoSeedAllowed()) throw new DomainException('Sample staff can only be added in the local demo.');
    $ownsTx=!$pdo->inTransaction();if($ownsTx)$pdo->beginTransaction();
    try {
        $read=$pdo->prepare('SELECT id FROM hms_staff WHERE staff_code=? FOR UPDATE');
        $insert=$pdo->prepare('INSERT INTO hms_staff(staff_code,full_name,job_title,phone,email) VALUES(?,?,?,?,?)');
        $assign=$pdo->prepare('INSERT INTO hms_staff_services(staff_id,service_name) VALUES(?,?)');
        $shift=$pdo->prepare('INSERT INTO hms_staff_shifts(staff_id,service_name,starts_at,ends_at,work_description) VALUES(?,?,?,?,?)');
        $date=(new DateTimeImmutable('tomorrow',new DateTimeZone('Asia/Colombo')));
        $added=0;
        foreach(glSampleStaffRoster($expanded) as $index=>[$name,$role,$department,$salary,$start,$end,$duty]){
            if($onlyIndexes!==null && !in_array($index,$onlyIndexes,true))continue;
            $code=sprintf('GL-SAMPLE-%03d',$index+1);
            $read->execute([$code]);
            if($read->fetchColumn()!==false)continue; // Never overwrite a profile or salary.
            $insert->execute([$code,$name,$role,'','staff-'.($index+1).'@example.invalid']);
            $id=(int)$pdo->lastInsertId();
            $assign->execute([$id,$department]);
            if($role==='Pool & Gym Attendant')$assign->execute([$id,'swimming_pool']);
            glSaveProfile($pdo,$id,glCents($salary),glTime($start),glTime($end));
            $finish=$end<$start?$date->modify('+1 day'):$date;
            $shift->execute([$id,$department,$date->format('Y-m-d').' '.$start.':00',$finish->format('Y-m-d').' '.$end.':00','Sample shift — '.$duty]);
            $added++;
        }
        if($added) audit($adminId,null,'sample_staff_added',(string)$added.' fictional local staff profiles');
        if($ownsTx)$pdo->commit();
        return $added;
    }catch(Throwable $e){
        if($ownsTx&&$pdo->inTransaction())$pdo->rollBack();
        throw $e;
    }
}


function glStaffDemoSeedAllowed(): bool {
    if (glDemoPayrollEnabled()) return true;
    if(PHP_SAPI!=='cli'||!defined('GL_STAFF_DEMO_CLI')||!GL_STAFF_DEMO_CLI)return false;
    $host=strtolower((string)parse_url((string)cfg('base_url'),PHP_URL_HOST));
    return in_array($host,['localhost','127.0.0.1','[::1]'],true)&&cfg('payhere_sandbox',true)&&cfg('local_payment_demo',null)!==false;
}

/** Seed fictional staff records only; existing attendance, schedules, leave and salary ledgers are never overwritten. */
function glSeedStaffDemo(PDO $pdo,int $adminId): array {
    if(!glStaffDemoSeedAllowed())throw new DomainException('Staff demo data is available in the local sandbox only.');
    $today=new DateTimeImmutable('today',new DateTimeZone('Asia/Colombo'));
    $month=$today->format('Y-m');$ym=$month.'-01';$marker='DEMO STAFF '.$month;
    $result=['staff'=>0,'shifts'=>0,'attendance'=>0,'leave'=>0,'salary_months'=>0,'payments'=>0];
    $pdo->beginTransaction();
    try{
        $result['staff']=glSeedSampleStaff($pdo,$adminId,null,true);
        $find=$pdo->prepare('SELECT id,employment_status FROM hms_staff WHERE staff_code=? FOR UPDATE');
        $profile=$pdo->prepare('SELECT * FROM gl_staff_profiles WHERE staff_id=?');
        $dept=$pdo->prepare('SELECT 1 FROM hms_staff_services WHERE staff_id=? AND service_name=?');
        $shiftFind=$pdo->prepare('SELECT starts_at,ends_at,shift_status FROM hms_staff_shifts WHERE staff_id=? AND work_description=? LIMIT 1');
        $shiftConflict=$pdo->prepare('SELECT 1 FROM hms_staff_shifts WHERE staff_id=? AND starts_at<? AND ends_at>? LIMIT 1');
        $shiftInsert=$pdo->prepare('INSERT INTO hms_staff_shifts(staff_id,service_name,starts_at,ends_at,work_description,shift_status) VALUES(?,?,?,?,?,?)');
        $attendanceFind=$pdo->prepare('SELECT 1 FROM gl_staff_attendance WHERE staff_id=? AND work_date=?');
        $attendanceInsert=$pdo->prepare('INSERT INTO gl_staff_attendance(staff_id,work_date,arrived_at,left_at,recorded_by) VALUES(?,?,?,?,?)');
        $leaveFind=$pdo->prepare('SELECT 1 FROM gl_staff_leave_requests WHERE staff_id=? AND reason LIKE ? LIMIT 1');
        $leaveOverlap=$pdo->prepare("SELECT 1 FROM gl_staff_leave_requests WHERE staff_id=? AND status IN ('pending','approved') AND start_date<=? AND end_date>=? LIMIT 1");
        $leaveInsert=$pdo->prepare('INSERT INTO gl_staff_leave_requests(staff_id,start_date,end_date,leave_type,reason,status,decision_note,decided_by,decision_role,decided_at) VALUES(?,?,?,?,?,?,?,?,?,?)');
        $salaryFind=$pdo->prepare("SELECT salary_amount FROM gl_salary_months WHERE staff_id=? AND pay_month=? AND mode='demo' FOR UPDATE");
        $salaryInsert=$pdo->prepare("INSERT INTO gl_salary_months(staff_id,pay_month,mode,salary_amount) VALUES(?,?,'demo',?)");
        $payInsert=$pdo->prepare("INSERT INTO gl_salary_payments(staff_id,pay_month,mode,method,amount,receipt_reference,request_key,recorded_by,paid_at) VALUES(?,?,'demo','card',?,?,?,?,UTC_TIMESTAMP())");
        foreach(glSampleStaffRoster(true) as $i=>[$name,$job,$department,$defaultSalary,$start,$end,$duty]){
            $code=sprintf('GL-SAMPLE-%03d',$i+1);$find->execute([$code]);$staff=$find->fetch();
            if(!$staff||$staff['employment_status']!=='active')continue;
            $id=(int)$staff['id'];$profile->execute([$id]);$p=$profile->fetch();
            if(!$p)continue; // Explicitly preserve existing incomplete profiles.
            $dept->execute([$id,$department]);$hasDepartment=(bool)$dept->fetchColumn();
            $start=substr((string)($p['start_time']??''),0,5);$end=substr((string)($p['end_time']??''),0,5);
            if($hasDepartment&&preg_match('/^\d{2}:\d{2}$/D',$start)&&preg_match('/^\d{2}:\d{2}$/D',$end)&&$start!==$end){
                // Past duties are safely completed, including overnight shifts. Future duties are scheduled.
                foreach([-4,-3,-2,2,3] as $offset){
                    $desc=$marker.' '.($offset<0?'Completed duty ':'Scheduled duty ').abs($offset).' — '.$duty;
                    $shiftFind->execute([$id,$desc]);$shift=$shiftFind->fetch();
                    if(!$shift){
                        $day=$today->modify(($offset>0?'+':'').$offset.' days');
                        $from=$day->format('Y-m-d').' '.$start.':00';$to=($end<$start?$day->modify('+1 day'):$day)->format('Y-m-d').' '.$end.':00';
                        $shiftConflict->execute([$id,$to,$from]);if($shiftConflict->fetchColumn())continue;
                        $state=$offset<0?'completed':'scheduled';
                        $shiftInsert->execute([$id,$department,$from,$to,$desc,$state]);$result['shifts']++;
                        $shift=['starts_at'=>$from,'ends_at'=>$to,'shift_status'=>$state];
                    }
                    if($offset<0&&$shift['shift_status']==='completed'){
                        $workDay=substr($shift['starts_at'],0,10);$attendanceFind->execute([$id,$workDay]);
                        if(!$attendanceFind->fetchColumn()){
                            $arrived=(new DateTimeImmutable($shift['starts_at'],new DateTimeZone('Asia/Colombo')))->modify('+'.($i%3*5).' minutes')->format('Y-m-d H:i:s');
                            $attendanceInsert->execute([$id,$workDay,$arrived,$shift['ends_at'],$adminId]);$result['attendance']++;
                        }
                    }
                }
            }
            $leaveFind->execute([$id,$marker.'%']);
            if(!$leaveFind->fetchColumn()){
                $from=$today->modify('+'.(7+$i).' days')->format('Y-m-d');$to=$today->modify('+'.(8+$i).' days')->format('Y-m-d');
                $leaveOverlap->execute([$id,$to,$from]);
                if(!$leaveOverlap->fetchColumn()){
                    $state=['pending','approved','rejected','withdrawn'][$i%4];
                    $reason=$marker.' — Fictional leave application for training.';
                    $note=$state==='approved'?'DEMO — coverage available':($state==='rejected'?'DEMO — staffing conflict':'');
                    $decided=in_array($state,['approved','rejected'],true);
                    $leaveInsert->execute([$id,$from,$to,['annual','personal','other','medical'][$i%4],$reason,$state,$note,$decided?$adminId:null,$decided?'admin':null,$state==='pending'?null:gmdate('Y-m-d H:i:s')]);$result['leave']++;
                }
            }
            $amount=glCents((string)$p['monthly_salary']);
            $salaryFind->execute([$id,$ym]);
            if($amount>0&&$salaryFind->fetchColumn()===false){
                // Lock only untouched demo months. Existing sample payments are preserved, never topped up.
                $salaryInsert->execute([$id,$ym,glDecimal($amount)]);$result['salary_months']++;
                $paid=$i%3===0?$amount:($i%3===1?intdiv($amount,2):0);
                if($paid>0){
                    $ref='DEMO-SAL-SEED-'.str_replace('-','',$month).'-'.sprintf('%03d',$i+1);
                    $key=substr(hash('sha256','staff-demo|'.$code.'|'.$month),0,32);
                    $payInsert->execute([$id,$ym,glDecimal($paid),$ref,$key,$adminId]);$result['payments']++;
                }
            }
        }
        if(array_sum($result)>0)audit($adminId,null,'staff_demo_seeded',$month.' '.json_encode($result));
        $pdo->commit();return $result;
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
