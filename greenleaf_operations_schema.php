<?php
declare(strict_types=1);
// CLI migration; use the existing database's actual integer column types for foreign keys.
function glOperationsSchema(PDO $pdo): void {
    $type = function(string $table) use ($pdo): string {
        $q=$pdo->prepare("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME='id'");
        $q->execute([$table]);$t=strtolower((string)$q->fetchColumn());
        if(!preg_match('/^(?:tinyint|smallint|mediumint|int|bigint)(?:\([0-9]+\))?(?: unsigned)?$/D',$t))throw new RuntimeException('Missing or unsupported ID column: '.$table);
        return $t;
    };
    $staff=$type('hms_staff');$booking=$type('hms_bookings');
    $pdo->exec("CREATE TABLE IF NOT EXISTS gl_staff_leave_requests (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        staff_id {$staff} NOT NULL,start_date DATE NOT NULL,end_date DATE NOT NULL,
        leave_type ENUM('annual','medical','personal','other') NOT NULL,
        reason VARCHAR(1000) NOT NULL,
        status ENUM('pending','approved','rejected','withdrawn') NOT NULL DEFAULT 'pending',
        decision_note VARCHAR(1000) NOT NULL DEFAULT '',decided_by BIGINT UNSIGNED NULL,
        decided_at DATETIME NULL,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX gl_leave_dates(staff_id,status,start_date,end_date),INDEX gl_leave_queue(status,created_at),
        FOREIGN KEY(staff_id) REFERENCES hms_staff(id) ON DELETE RESTRICT
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS gl_guest_requests (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,booking_id {$booking} NOT NULL,
        request_type ENUM('room_cleaning','maintenance','room_service','other','complaint') NOT NULL,
        description VARCHAR(1000) NOT NULL,
        priority ENUM('normal','high','urgent') NOT NULL DEFAULT 'normal',
        status ENUM('pending','assigned','in_progress','resolved','rejected','cancelled') NOT NULL DEFAULT 'pending',
        assigned_staff_id {$staff} NULL,public_note VARCHAR(1000) NOT NULL DEFAULT '',
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        resolved_at DATETIME NULL,
        INDEX gl_request_booking(booking_id,status,request_type),INDEX gl_request_staff(assigned_staff_id,status),
        INDEX gl_request_queue(status,priority,created_at),
        FOREIGN KEY(booking_id) REFERENCES hms_bookings(id) ON DELETE CASCADE,
        FOREIGN KEY(assigned_staff_id) REFERENCES hms_staff(id) ON DELETE RESTRICT
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS gl_guest_request_events (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        request_id BIGINT UNSIGNED NOT NULL,
        actor_role ENUM('customer','admin','staff') NOT NULL,actor_id BIGINT UNSIGNED NOT NULL,
        status ENUM('pending','assigned','in_progress','resolved','rejected','cancelled') NOT NULL,
        note VARCHAR(1000) NOT NULL DEFAULT '',created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY(request_id) REFERENCES gl_guest_requests(id) ON DELETE CASCADE,
        INDEX gl_request_timeline(request_id,id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS gl_manager_access (
        staff_id {$staff} NOT NULL PRIMARY KEY,enabled TINYINT(1) NOT NULL DEFAULT 1,changed_by BIGINT UNSIGNED NOT NULL,
        changed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        FOREIGN KEY(staff_id) REFERENCES hms_staff(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS gl_manager_audit (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,staff_id {$staff} NOT NULL,booking_id BIGINT UNSIGNED NULL,
        action VARCHAR(60) NOT NULL,detail VARCHAR(255) NOT NULL DEFAULT '',created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX gl_manager_audit_staff(staff_id,created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $q=$pdo->query("SHOW COLUMNS FROM gl_staff_leave_requests LIKE 'decision_role'");
    if(!$q->fetch())$pdo->exec("ALTER TABLE gl_staff_leave_requests ADD decision_role ENUM('admin','manager') NULL");
    $q=$pdo->query("SHOW COLUMNS FROM gl_guest_request_events LIKE 'actor_role'");
    $actor=$q->fetch();
    if(!str_contains((string)($actor['type']??$actor['Type']??''),"'manager'"))$pdo->exec("ALTER TABLE gl_guest_request_events MODIFY actor_role ENUM('customer','admin','staff','manager') NOT NULL");
    // Only current parking catalogue changes. Historical booked amounts and receipts are immutable.
    $pdo->exec("UPDATE hms_services SET price=0,billing_unit='per_booking' WHERE LOWER(TRIM(code))='parking' OR LOWER(TRIM(name))='parking'");
}
