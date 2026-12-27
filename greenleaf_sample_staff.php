<?php
declare(strict_types=1);
// Fictional staff data for the local project demonstration, never real employees.
require_once __DIR__.'/greenleaf_hr.php';

function glSampleStaffRoster(): array {
    // Name, role, department, LKR monthly salary, daily start/end and scheduled duty.
    return [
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
}

function glSeedSampleStaff(PDO $pdo,int $adminId,?array $onlyIndexes=null): int {
    if(!glDemoPayrollEnabled()) throw new DomainException('Sample staff can only be added in the local demo.');
    $pdo->beginTransaction();
    try {
        $read=$pdo->prepare('SELECT id FROM hms_staff WHERE staff_code=? FOR UPDATE');
        $insert=$pdo->prepare('INSERT INTO hms_staff(staff_code,full_name,job_title,phone,email) VALUES(?,?,?,?,?)');
        $assign=$pdo->prepare('INSERT INTO hms_staff_services(staff_id,service_name) VALUES(?,?)');
        $shift=$pdo->prepare('INSERT INTO hms_staff_shifts(staff_id,service_name,starts_at,ends_at,work_description) VALUES(?,?,?,?,?)');
        $date=(new DateTimeImmutable('tomorrow',new DateTimeZone('Asia/Colombo')));
        $added=0;
        foreach(glSampleStaffRoster() as $index=>[$name,$role,$department,$salary,$start,$end,$duty]){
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
        $pdo->commit();
        return $added;
    }catch(Throwable $e){
        if($pdo->inTransaction())$pdo->rollBack();
        throw $e;
    }
}
