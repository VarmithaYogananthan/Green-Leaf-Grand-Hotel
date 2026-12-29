<?php
declare(strict_types=1);
require_once __DIR__.'/greenleaf_hr.php';

function glStaffApplicationSchema(PDO $pdo): void {
    $type=strtolower((string)$pdo->query("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='hms_staff' AND COLUMN_NAME='id'")->fetchColumn());
    if(!preg_match('/^(?:tinyint|smallint|mediumint|int|bigint)(?:\([0-9]+\))?(?: unsigned)?$/D',$type))throw new RuntimeException('Missing or unsupported staff ID column.');
    $pdo->exec("CREATE TABLE IF NOT EXISTS gl_staff_applications (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        full_name VARCHAR(150) NOT NULL,email VARCHAR(190) NOT NULL UNIQUE,phone VARCHAR(30) NOT NULL,
        requested_role VARCHAR(100) NOT NULL,requested_department VARCHAR(30) NOT NULL,
        password_hash VARCHAR(255) NULL,status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
        staff_id {$type} NULL,decision_note VARCHAR(500) NOT NULL DEFAULT '',decided_by BIGINT UNSIGNED NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,decided_at DATETIME NULL,
        INDEX gl_application_queue(status,created_at),
        FOREIGN KEY(staff_id) REFERENCES hms_staff(id) ON DELETE RESTRICT
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}
function glSubmitStaffApplication(PDO $pdo,array $data): void {
    if(!glStaffPortalEnabled())throw new DomainException('Staff registration is currently unavailable.');
    $name=trim((string)$data['full_name']);$email=strtolower(trim((string)$data['email']));
    $phone=customerPhone((string)$data['phone']);$job=trim((string)$data['requested_role']);$department=$data['department'];
    $password=$data['password'];$confirm=$data['confirm_password'];
    if(strlen($name)<2||strlen($name)>150||strlen($email)>190||!filter_var($email,FILTER_VALIDATE_EMAIL)||$phone===null||strlen($job)<2||strlen($job)>100||!in_array($department,glStaffDepartments(),true))throw new DomainException('Enter valid contact and requested employment details.');
    if(strlen($password)<12||strlen($password)>72||!preg_match('/\A[\x21-\x7E]+\z/D',$password)||!preg_match('/[A-Z]/',$password)||!preg_match('/[a-z]/',$password)||!preg_match('/[0-9]/',$password)||!preg_match('/[^A-Za-z0-9]/',$password)||!hash_equals($password,$confirm))throw new DomainException('Choose matching passwords of 12–72 characters with uppercase, lowercase, a number and a symbol, without spaces.');
    // Duplicate submissions and existing profiles must not overwrite credentials.
    $q=$pdo->prepare('SELECT id FROM hms_staff WHERE email=? LIMIT 1');$q->execute([$email]);if($q->fetchColumn()!==false)return;
    $q=$pdo->prepare('SELECT id FROM gl_staff_applications WHERE email=?');$q->execute([$email]);if($q->fetchColumn()!==false)return;
    try{
        $pdo->prepare('INSERT INTO gl_staff_applications(full_name,email,phone,requested_role,requested_department,password_hash) VALUES(?,?,?,?,?,?)')
            ->execute([$name,$email,$phone,$job,$department,password_hash($password,PASSWORD_DEFAULT)]);
    }catch(PDOException $e){
        // A concurrent duplicate email is harmless; all other failures remain visible.
        if($e->getCode()!=='23000')throw $e;
        $q=$pdo->prepare('SELECT id FROM gl_staff_applications WHERE email=?');$q->execute([$email]);if($q->fetchColumn()===false)throw $e;
    }
}
function glDecideStaffApplication(PDO $pdo,int $adminId,int $id,string $decision,array $input): int {
    if(!in_array($decision,['approve','reject'],true))throw new DomainException('Invalid decision.');
    $note=trim(is_string($input['note']??null)?$input['note']:'');
    if(strlen($note)>500||($decision==='reject'&&$note===''))throw new DomainException('Enter a rejection reason (maximum 500 characters).');
    $pdo->beginTransaction();
    try{
        $q=$pdo->prepare('SELECT * FROM gl_staff_applications WHERE id=? FOR UPDATE');$q->execute([$id]);$r=$q->fetch();
        if(!$r||$r['status']!=='pending')throw new DomainException('This application has already been decided or is unavailable.');
        $staffId=null;
        if($decision==='approve'){
            if(($input['verified']??'')!=='yes')throw new DomainException('Verify employment, identity and control of the email before approval.');
            $job=is_string($input['job_title']??null)?trim($input['job_title']):'';
            $department=$input['department']??'';
            $salary=glCents($input['salary']??'0');$start=glTime($input['start_time']??null);$end=glTime($input['end_time']??null);
            if(strlen($job)<2||strlen($job)>100||!in_array($department,glStaffDepartments(),true)||!is_string($r['password_hash'])||$r['password_hash']==='')throw new DomainException('Enter an approved job title and department.');
            $q=$pdo->prepare('SELECT id FROM hms_staff WHERE email=? FOR UPDATE');$q->execute([$r['email']]);
            if($q->fetchColumn()!==false)throw new DomainException('An existing staff profile has this email. Manage its access from Staff details instead.');
            $code='GL-STF-'.strtoupper(bin2hex(random_bytes(5)));
            $pdo->prepare('INSERT INTO hms_staff(staff_code,full_name,phone,email,job_title) VALUES(?,?,?,?,?)')->execute([$code,$r['full_name'],$r['phone'],$r['email'],$job]);
            $staffId=(int)$pdo->lastInsertId();
            $pdo->prepare('INSERT INTO hms_staff_services(staff_id,service_name) VALUES(?,?)')->execute([$staffId,$department]);
            glSaveProfile($pdo,$staffId,$salary,$start,$end);
            $pdo->prepare('INSERT INTO gl_staff_accounts(staff_id,password_hash,enabled,must_change_password,session_key) VALUES(?,?,1,0,?)')->execute([$staffId,$r['password_hash'],bin2hex(random_bytes(16))]);
            // Management permissions are never granted by the applicant or the registration form.
        }
        $pdo->prepare('UPDATE gl_staff_applications SET status=?,staff_id=?,password_hash=NULL,decision_note=?,decided_by=?,decided_at=UTC_TIMESTAMP() WHERE id=?')
            ->execute([$decision==='approve'?'approved':'rejected',$staffId,$note,$adminId,$id]);
        audit($adminId,null,'staff_application_'.$decision,'Application #'.$id.($staffId?' · staff #'.$staffId:''));
        $pdo->commit();return $staffId??0;
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
