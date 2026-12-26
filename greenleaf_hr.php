<?php
declare(strict_types=1);
// Used only by authenticated admin pages and CLI schema setup.
function glMonth(mixed $value=null): string {
    $month=is_string($value)?$value:'';
    if ($month==='') return (new DateTimeImmutable('now',new DateTimeZone('Asia/Colombo')))->format('Y-m');
    if (!preg_match('/^20[0-9]{2}-(0[1-9]|1[0-2])$/D',$month)) throw new DomainException('Choose a valid payroll month.');
    return $month;
}
function glCents(mixed $value): int {
    if (!is_string($value) && !is_int($value)) throw new DomainException('Enter a valid LKR amount.');
    $value=trim((string)$value);
    if (!preg_match('/^(0|[1-9][0-9]{0,9})(?:\.([0-9]{1,2}))?$/D',$value,$m)) throw new DomainException('Enter a LKR amount with up to two decimal places.');
    return (int)$m[1]*100+(int)str_pad($m[2]??'',2,'0',STR_PAD_RIGHT);
}
function glDecimal(int $cents): string { return intdiv($cents,100).'.'.str_pad((string)($cents%100),2,'0',STR_PAD_LEFT); }
function glHours(?string $start,?string $end): string {
    if (!$start || !$end) return 'Not set';
    $a=explode(':',$start); $b=explode(':',$end);
    $min=((int)$b[0]*60+(int)$b[1])-((int)$a[0]*60+(int)$a[1]);
    if ($min<0) $min+=1440;
    return intdiv($min,60).'h '.($min%60).'m';
}
function glTime(mixed $value): ?string {
    if ($value==='' || $value===null) return null;
    if (!is_string($value) || !preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D',$value)) throw new DomainException('Choose a valid shift time.');
    return $value.':00';
}
function glLocalDateTime(mixed $value): string {
    if (!is_string($value)) throw new DomainException('Enter a valid date and time.');
    $d=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$value,new DateTimeZone('Asia/Colombo'));
    if (!$d || $d->format('Y-m-d\TH:i')!==$value) throw new DomainException('Enter a valid date and time.');
    return $d->format('Y-m-d H:i:s');
}
function glIsSampleStaff(string $code): bool { return str_starts_with(strtoupper($code),'GL-SAMPLE-'); }
function glStaffDepartments(): array { return ['management','reception','food','housekeeping','security','spa','gym','swimming_pool','parking','maintenance']; }
function glDemoPayrollEnabled(): bool { return function_exists('localDemoEnabled') && localDemoEnabled(); }
function glPayrollRows(PDO $pdo,string $month,?int $staffId=null): array {
    $q=$pdo->prepare("SELECT s.id,s.staff_code,s.full_name,s.job_title,s.employment_status,
        h.start_time,h.end_time,h.monthly_salary AS default_salary,
        ma.salary_amount AS locked_salary,
        CASE WHEN s.employment_status='active' THEN COALESCE(ma.salary_amount,h.monthly_salary,0) ELSE COALESCE(ma.salary_amount,0) END AS monthly_salary,
        CASE WHEN s.employment_status='active' THEN COALESCE(md.salary_amount,h.monthly_salary,0) ELSE COALESCE(md.salary_amount,0) END AS demo_salary,
        COALESCE(p.actual_paid,0) AS actual_paid,COALESCE(p.demo_paid,0) AS demo_paid
        FROM hms_staff s LEFT JOIN gl_staff_profiles h ON h.staff_id=s.id
        LEFT JOIN gl_salary_months ma ON ma.staff_id=s.id AND ma.pay_month=? AND ma.mode='actual'
        LEFT JOIN gl_salary_months md ON md.staff_id=s.id AND md.pay_month=? AND md.mode='demo'
        LEFT JOIN (SELECT staff_id,
          SUM(CASE WHEN mode='actual' THEN amount ELSE 0 END) AS actual_paid,
          SUM(CASE WHEN mode='demo' THEN amount ELSE 0 END) AS demo_paid
          FROM gl_salary_payments WHERE pay_month=? GROUP BY staff_id) p ON p.staff_id=s.id
        WHERE (s.employment_status='active' OR ma.staff_id IS NOT NULL OR md.staff_id IS NOT NULL)
        ".($staffId!==null?'AND s.id=? ':'')."ORDER BY s.full_name,s.id");
    $args=[$month.'-01',$month.'-01',$month.'-01'];
    if($staffId!==null)$args[]=$staffId;
    $q->execute($args);
    return $q->fetchAll();
}
function glSalaryPayments(PDO $pdo,string $month,?int $staffId=null): array {
    $q=$pdo->prepare("SELECT p.*,s.staff_code,s.full_name FROM gl_salary_payments p JOIN hms_staff s ON s.id=p.staff_id WHERE p.pay_month=?".($staffId!==null?' AND p.staff_id=?':'')." ORDER BY p.id DESC LIMIT 200");
    $args=[$month.'-01'];if($staffId!==null)$args[]=$staffId;
    $q->execute($args); return $q->fetchAll();
}
function glRevenue(PDO $pdo,string $month): array {
    $start=new DateTimeImmutable($month.'-01 00:00:00',new DateTimeZone('Asia/Colombo'));
    $end=$start->modify('+1 month'); $utc=new DateTimeZone('UTC');
    $bounds=[$start->setTimezone($utc)->format('Y-m-d H:i:s'),$end->setTimezone($utc)->format('Y-m-d H:i:s')];
    $q=$pdo->prepare("SELECT COALESCE(SUM(amount),0) FROM hms_payments WHERE status='paid' AND paid_at>=? AND paid_at<?");
    $q->execute($bounds); $income=glCents((string)$q->fetchColumn());
    $q=$pdo->prepare("SELECT COALESCE(SUM(r.amount),0) FROM hms_refunds r JOIN hms_payments p ON p.id=r.payment_id WHERE r.status='refunded' AND p.status='paid' AND r.completed_at>=? AND r.completed_at<?");
    $q->execute($bounds); $refund=glCents((string)$q->fetchColumn());
    $q=$pdo->prepare("SELECT COALESCE(SUM(amount),0) FROM gl_salary_payments WHERE mode='actual' AND paid_at>=? AND paid_at<?");
    $q->execute($bounds); $salary=glCents((string)$q->fetchColumn());
    return ['income'=>$income,'refund'=>$refund,'salary'=>$salary,'remaining'=>$income-$refund-$salary];
}
function glDemoRevenue(PDO $pdo,string $month): array {
    $start=new DateTimeImmutable($month.'-01 00:00:00',new DateTimeZone('Asia/Colombo'));
    $end=$start->modify('+1 month');$utc=new DateTimeZone('UTC');
    $bounds=[$start->setTimezone($utc)->format('Y-m-d H:i:s'),$end->setTimezone($utc)->format('Y-m-d H:i:s')];
    $income=$refund=0;
    if(function_exists('demoTable') && demoTable()){
        $q=$pdo->prepare('SELECT COALESCE(SUM(amount),0) FROM hms_demo_payments WHERE created_at>=? AND created_at<?');
        $q->execute($bounds);$income=glCents((string)$q->fetchColumn());
        $q=$pdo->prepare('SELECT COALESCE(SUM(amount),0) FROM hms_demo_payments WHERE refunded_at>=? AND refunded_at<?');
        $q->execute($bounds);$refund=glCents((string)$q->fetchColumn());
    }
    $q=$pdo->prepare("SELECT COALESCE(SUM(amount),0) FROM gl_salary_payments WHERE mode='demo' AND paid_at>=? AND paid_at<?");
    $q->execute($bounds);$salary=glCents((string)$q->fetchColumn());
    return ['income'=>$income,'refund'=>$refund,'salary'=>$salary,'remaining'=>$income-$refund-$salary];
}
function glSignedMoney(int $cents): string {
    return ($cents<0?'-':'').money(glDecimal(abs($cents)));
}
function glStaffLock(PDO $pdo,int $id): array {
    $q=$pdo->prepare('SELECT * FROM hms_staff WHERE id=? FOR UPDATE'); $q->execute([$id]);
    $staff=$q->fetch();
    if (!$staff) throw new DomainException('Staff member not found.');
    return $staff;
}
function glSaveProfile(PDO $pdo,int $id,int $salary,?string $start,?string $end): void {
    if (($start===null)!==($end===null) || ($start!==null && $start===$end)) throw new DomainException('Set both shift times, with different arrival and finish times.');
    $pdo->prepare('INSERT INTO gl_staff_profiles(staff_id,monthly_salary,start_time,end_time) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE monthly_salary=VALUES(monthly_salary),start_time=VALUES(start_time),end_time=VALUES(end_time)')->execute([$id,glDecimal($salary),$start,$end]);
}
function glRecordSalary(PDO $pdo,int $id,string $month,int $amount,string $mode,string $method,string $receipt,string $request,int $adminId): void {
    if ($amount<1) throw new DomainException('Payment must be greater than zero.');
    if (!in_array($method,['cash','bank_transfer','card'],true) || !in_array($mode,['actual','demo'],true)) throw new DomainException('Invalid payment type.');
    if ($mode==='demo' && (!glDemoPayrollEnabled() || $method!=='card')) throw new DomainException('Demo card payroll is available on localhost only.');
    if (!preg_match('/^[a-f0-9]{32}$/D',$request)) throw new DomainException('Refresh the payment form and try again.');
    if ($mode==='actual' && (strlen($receipt)<3 || strlen($receipt)>100)) throw new DomainException('Enter the verified payout receipt/reference.');
    $pdo->beginTransaction();
    try {
        $staff=glStaffLock($pdo,$id);
        if ($mode==='actual' && glIsSampleStaff((string)$staff['staff_code'])) throw new DomainException('Sample staff accept demo payments only.');
        $q=$pdo->prepare('SELECT id FROM gl_salary_payments WHERE request_key=?');
        $q->execute([$request]);
        if ($q->fetchColumn()) throw new DomainException('This payment was already submitted. Check the payment history.');
        $ym=$month.'-01';
        $q=$pdo->prepare('SELECT salary_amount FROM gl_salary_months WHERE staff_id=? AND pay_month=? AND mode=? FOR UPDATE');
        $q->execute([$id,$ym,$mode]); $salary=$q->fetchColumn();
        if ($salary===false) {
            if ($staff['employment_status']!=='active') throw new DomainException('Staff is inactive and has no payroll for this month.');
            $q=$pdo->prepare('SELECT monthly_salary FROM gl_staff_profiles WHERE staff_id=?');
            $q->execute([$id]); $salary=$q->fetchColumn();
            if ($salary===false || glCents((string)$salary)<1) throw new DomainException('Set the monthly salary before recording a payout.');
            $pdo->prepare('INSERT INTO gl_salary_months(staff_id,pay_month,mode,salary_amount) VALUES(?,?,?,?)')->execute([$id,$ym,$mode,$salary]);
        }
        $q=$pdo->prepare('SELECT COALESCE(SUM(amount),0) FROM gl_salary_payments WHERE staff_id=? AND pay_month=? AND mode=?');
        $q->execute([$id,$ym,$mode]);
        $remaining=glCents((string)$salary)-glCents((string)$q->fetchColumn());
        if ($amount>$remaining) throw new DomainException('Amount exceeds the remaining '.$mode.' monthly salary balance.');
        if ($mode==='demo') $receipt='DEMO-SAL-'.strtoupper(bin2hex(random_bytes(8)));
        else {
            $q=$pdo->prepare("SELECT id FROM gl_salary_payments WHERE staff_id=? AND mode='actual' AND receipt_reference=?");
            $q->execute([$id,$receipt]); if ($q->fetchColumn()) throw new DomainException('That receipt has already been recorded for this staff member.');
        }
        $pdo->prepare('INSERT INTO gl_salary_payments(staff_id,pay_month,mode,method,amount,receipt_reference,request_key,recorded_by,paid_at) VALUES(?,?,?,?,?,?,?,?,UTC_TIMESTAMP())')
            ->execute([$id,$ym,$mode,$method,glDecimal($amount),$receipt,$request,$adminId]);
        audit($adminId,null,'salary_payment',$mode.' '.$receipt.' staff '.$id.' '.$month.' LKR '.glDecimal($amount));
        $pdo->commit();
    } catch(Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}
