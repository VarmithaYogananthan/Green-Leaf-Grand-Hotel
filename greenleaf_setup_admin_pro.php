<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(403); exit('CLI only.'); }
require __DIR__.'/config.php';
try {
    $q=$pdo->query("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='hms_staff' AND COLUMN_NAME='id'");
    $staffType=strtolower((string)$q->fetchColumn());
    if (!preg_match('/^(?:tinyint|smallint|mediumint|int|bigint)(?:\([0-9]+\))?(?: unsigned)?$/D',$staffType)) throw new DomainException('Staff table missing or unsupported. Run greenleaf_setup_staff.php first.');
    $pdo->exec("CREATE TABLE IF NOT EXISTS gl_staff_profiles(
        staff_id {$staffType} NOT NULL PRIMARY KEY,
        monthly_salary DECIMAL(12,2) NOT NULL DEFAULT 0,
        start_time TIME NULL,end_time TIME NULL,
        FOREIGN KEY(staff_id) REFERENCES hms_staff(id) ON DELETE RESTRICT
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS gl_salary_months(
        staff_id {$staffType} NOT NULL,pay_month DATE NOT NULL,mode ENUM('actual','demo') NOT NULL,salary_amount DECIMAL(12,2) NOT NULL,
        PRIMARY KEY(staff_id,pay_month,mode),FOREIGN KEY(staff_id) REFERENCES hms_staff(id) ON DELETE RESTRICT
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS gl_salary_payments(
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        staff_id {$staffType} NOT NULL,pay_month DATE NOT NULL,
        mode ENUM('actual','demo') NOT NULL,method ENUM('cash','bank_transfer','card') NOT NULL,
        amount DECIMAL(12,2) NOT NULL,receipt_reference VARCHAR(100) NOT NULL,
        request_key CHAR(32) NOT NULL UNIQUE,recorded_by BIGINT UNSIGNED NOT NULL,
        paid_at DATETIME NOT NULL,
        UNIQUE KEY gl_salary_receipt(staff_id,mode,receipt_reference),
        INDEX gl_salary_month(pay_month,staff_id,mode),INDEX gl_salary_time(paid_at,mode),
        FOREIGN KEY(staff_id,pay_month,mode) REFERENCES gl_salary_months(staff_id,pay_month,mode) ON DELETE RESTRICT
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS gl_staff_attendance(
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,staff_id {$staffType} NOT NULL,
        work_date DATE NOT NULL,arrived_at DATETIME NOT NULL,left_at DATETIME NULL,
        recorded_by BIGINT UNSIGNED NOT NULL,UNIQUE KEY gl_attendance_day(staff_id,work_date),
        FOREIGN KEY(staff_id) REFERENCES hms_staff(id) ON DELETE RESTRICT
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS gl_staff_accounts(
        staff_id {$staffType} NOT NULL PRIMARY KEY,
        password_hash VARCHAR(255) NOT NULL,
        enabled TINYINT(1) NOT NULL DEFAULT 1,
        must_change_password TINYINT(1) NOT NULL DEFAULT 1,
        session_key CHAR(32) NOT NULL,
        failed_logins TINYINT UNSIGNED NOT NULL DEFAULT 0,
        locked_until DATETIME NULL,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        FOREIGN KEY(staff_id) REFERENCES hms_staff(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    require_once __DIR__.'/greenleaf_operations_schema.php';
    glOperationsSchema($pdo);
    require_once __DIR__ . '/greenleaf_staff_applications.php';
    glStaffApplicationSchema($pdo);
    echo "Admin Pro, Staff Portal and Hotel Operations database tables are ready. Existing hotel data preserved.".PHP_EOL;
} catch(Throwable $e) { fwrite(STDERR,"Database setup stopped: ".$e->getMessage().PHP_EOL);exit(1); }
