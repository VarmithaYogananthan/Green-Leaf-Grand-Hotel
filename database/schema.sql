-- Fresh database only. Import into an empty MySQL 8 / MariaDB 10.6+ database.
-- All timestamps are UTC unless explicitly documented.
SET NAMES utf8mb4;
CREATE TABLE hms_users (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(160) NOT NULL,
 email VARCHAR(190) NOT NULL UNIQUE, phone VARCHAR(32) NOT NULL DEFAULT '',
 password_hash VARCHAR(255) NOT NULL, role ENUM('customer','admin') NOT NULL DEFAULT 'customer',
 failed_logins TINYINT UNSIGNED NOT NULL DEFAULT 0, locked_until DATETIME NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE hms_rooms (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, room_number VARCHAR(40) NOT NULL UNIQUE,
 room_name VARCHAR(160) NOT NULL, room_type VARCHAR(100) NOT NULL,
 description TEXT NOT NULL, image_path VARCHAR(255) NOT NULL DEFAULT '',
 max_guests TINYINT UNSIGNED NOT NULL, price_per_night DECIMAL(12,2) NOT NULL,
 is_active TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE hms_services (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, code VARCHAR(40) NOT NULL UNIQUE,
 name VARCHAR(100) NOT NULL, price DECIMAL(12,2) NOT NULL DEFAULT 0,
 billing_unit ENUM('per_booking','per_night') NOT NULL DEFAULT 'per_booking',
 is_active TINYINT(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE hms_channel_rates (
 channel ENUM('website','phone','walkin','third_party') PRIMARY KEY,
 discount_percent DECIMAL(5,2) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT INTO hms_channel_rates(channel) VALUES ('website'),('phone'),('walkin'),('third_party');
INSERT INTO hms_services(code,name) VALUES
 ('pool','Swimming Pool'),('parking','Parking'),('spa','Spa'),('gym','Gym'),('breakfast','Breakfast'),('lunch','Lunch'),('dinner','Dinner');
CREATE TABLE hms_bookings (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, reference VARCHAR(40) NOT NULL UNIQUE,
 user_id BIGINT UNSIGNED NULL, room_id BIGINT UNSIGNED NOT NULL,
 guest_name VARCHAR(160) NOT NULL, guest_email VARCHAR(190) NOT NULL, guest_phone VARCHAR(32) NOT NULL,
 source ENUM('website','phone','walkin','third_party') NOT NULL, external_reference VARCHAR(120) NULL,
 check_in DATE NOT NULL, check_out DATE NOT NULL, guests TINYINT UNSIGNED NOT NULL,
 status ENUM('held','confirmed','checked_in','checkout_pending','completed','cancelled','expired') NOT NULL,
 hold_expires_at DATETIME NULL, room_amount DECIMAL(12,2) NOT NULL, extras_amount DECIMAL(12,2) NOT NULL,
 total_amount DECIMAL(12,2) NOT NULL, final_total DECIMAL(12,2) NULL,
 confirmed_at DATETIME NULL, checked_in_at DATETIME NULL, checkout_started_at DATETIME NULL,
 checked_out_at DATETIME NULL, cancelled_at DATETIME NULL, cancellation_reason VARCHAR(255) NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX room_dates(room_id,check_in,check_out,status), INDEX hold_expiry(status,hold_expires_at),
 FOREIGN KEY(user_id) REFERENCES hms_users(id), FOREIGN KEY(room_id) REFERENCES hms_rooms(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE hms_booking_services (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, booking_id BIGINT UNSIGNED NOT NULL,
 service_id BIGINT UNSIGNED NOT NULL, quantity SMALLINT UNSIGNED NOT NULL DEFAULT 1,
 unit_price DECIMAL(12,2) NOT NULL, billing_unit ENUM('per_booking','per_night') NOT NULL,
 line_total DECIMAL(12,2) NOT NULL, added_by ENUM('guest','admin') NOT NULL DEFAULT 'guest',
 FOREIGN KEY(booking_id) REFERENCES hms_bookings(id), FOREIGN KEY(service_id) REFERENCES hms_services(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE hms_payments (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, booking_id BIGINT UNSIGNED NOT NULL,
 phase ENUM('booking','checkout') NOT NULL, method ENUM('payhere','cash','third_party') NOT NULL,
 status ENUM('pending','paid','failed','reconciliation_required','chargeback_review','refund_pending','refunded') NOT NULL DEFAULT 'pending',
 amount DECIMAL(12,2) NOT NULL, currency CHAR(3) NOT NULL DEFAULT 'LKR',
 order_reference VARCHAR(120) NULL UNIQUE, provider_payment_id VARCHAR(120) NULL,
 paid_at DATETIME NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY provider_id(method,provider_payment_id), FOREIGN KEY(booking_id) REFERENCES hms_bookings(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE hms_refunds (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, payment_id BIGINT UNSIGNED NOT NULL UNIQUE,
 amount DECIMAL(12,2) NOT NULL, status ENUM('pending','processing','refunded','failed') NOT NULL DEFAULT 'pending',
 provider_reference VARCHAR(120) NULL, completed_at DATETIME NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY(payment_id) REFERENCES hms_payments(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE hms_otps (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id BIGINT UNSIGNED NOT NULL,
 code_hash VARCHAR(255) NOT NULL, attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
 expires_at DATETIME NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, used_at DATETIME NULL,
 INDEX user_created(user_id,created_at), FOREIGN KEY(user_id) REFERENCES hms_users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE hms_password_resets (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id BIGINT UNSIGNED NOT NULL,
 token_hash CHAR(64) NOT NULL UNIQUE, expires_at DATETIME NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, used_at DATETIME NULL,
 INDEX user_created(user_id,created_at), FOREIGN KEY(user_id) REFERENCES hms_users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE hms_notifications (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, booking_id BIGINT UNSIGNED NULL,
 channel ENUM('email','sms') NOT NULL, event_name VARCHAR(60) NOT NULL, recipient VARCHAR(190) NOT NULL,
 status ENUM('sent','failed') NOT NULL, error_detail VARCHAR(200) NOT NULL DEFAULT '',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY(booking_id) REFERENCES hms_bookings(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE hms_audit (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, admin_id BIGINT UNSIGNED NOT NULL, booking_id BIGINT UNSIGNED NULL,
 action VARCHAR(60) NOT NULL, detail VARCHAR(255) NOT NULL DEFAULT '', created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(admin_id) REFERENCES hms_users(id), FOREIGN KEY(booking_id) REFERENCES hms_bookings(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE hms_reviews (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, booking_id BIGINT UNSIGNED NOT NULL UNIQUE,
 user_id BIGINT UNSIGNED NOT NULL, room_id BIGINT UNSIGNED NOT NULL, rating TINYINT UNSIGNED NOT NULL,
 comment TEXT NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(booking_id) REFERENCES hms_bookings(id), FOREIGN KEY(user_id) REFERENCES hms_users(id), FOREIGN KEY(room_id) REFERENCES hms_rooms(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE hms_hotel_reviews (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, booking_id BIGINT UNSIGNED NOT NULL UNIQUE,
 user_id BIGINT UNSIGNED NOT NULL, rating TINYINT UNSIGNED NOT NULL, comment TEXT NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(booking_id) REFERENCES hms_bookings(id), FOREIGN KEY(user_id) REFERENCES hms_users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE hms_staff (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, staff_code VARCHAR(20) NOT NULL UNIQUE,
 full_name VARCHAR(150) NOT NULL, phone VARCHAR(30) NOT NULL DEFAULT '', email VARCHAR(190) NULL UNIQUE,
 job_title VARCHAR(100) NOT NULL, employment_status VARCHAR(30) NOT NULL DEFAULT 'active'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE hms_staff_services (
 staff_id BIGINT UNSIGNED NOT NULL, service_name VARCHAR(30) NOT NULL,
 PRIMARY KEY(staff_id,service_name), FOREIGN KEY(staff_id) REFERENCES hms_staff(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE hms_staff_shifts (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, staff_id BIGINT UNSIGNED NOT NULL,
 service_name VARCHAR(30) NOT NULL, starts_at DATETIME NOT NULL, ends_at DATETIME NOT NULL,
 work_description VARCHAR(255) NOT NULL DEFAULT '', shift_status VARCHAR(30) NOT NULL DEFAULT 'scheduled',
 INDEX staff_times(staff_id,starts_at,ends_at), FOREIGN KEY(staff_id) REFERENCES hms_staff(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Simulated checkout only. Real provider transactions stay in hms_payments.
CREATE TABLE IF NOT EXISTS hms_demo_payments (
 booking_id BIGINT UNSIGNED NOT NULL, phase VARCHAR(12) NOT NULL,
 method VARCHAR(48) NOT NULL, amount DECIMAL(12,2) NOT NULL,
 reference VARCHAR(40) NOT NULL UNIQUE, created_at DATETIME NOT NULL,
 refunded_at DATETIME NULL, PRIMARY KEY (booking_id,phase),
 FOREIGN KEY (booking_id) REFERENCES hms_bookings(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Administrator-only payroll and attendance; demo and actual liabilities are separate.
CREATE TABLE IF NOT EXISTS gl_staff_profiles(
        staff_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
        monthly_salary DECIMAL(12,2) NOT NULL DEFAULT 0,
        start_time TIME NULL,end_time TIME NULL,
        FOREIGN KEY(staff_id) REFERENCES hms_staff(id) ON DELETE RESTRICT
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS gl_salary_months(
        staff_id BIGINT UNSIGNED NOT NULL,pay_month DATE NOT NULL,mode ENUM('actual','demo') NOT NULL,salary_amount DECIMAL(12,2) NOT NULL,
        PRIMARY KEY(staff_id,pay_month,mode),FOREIGN KEY(staff_id) REFERENCES hms_staff(id) ON DELETE RESTRICT
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS gl_salary_payments(
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        staff_id BIGINT UNSIGNED NOT NULL,pay_month DATE NOT NULL,
        mode ENUM('actual','demo') NOT NULL,method ENUM('cash','bank_transfer','card') NOT NULL,
        amount DECIMAL(12,2) NOT NULL,receipt_reference VARCHAR(100) NOT NULL,
        request_key CHAR(32) NOT NULL UNIQUE,recorded_by BIGINT UNSIGNED NOT NULL,
        paid_at DATETIME NOT NULL,
        UNIQUE KEY gl_salary_receipt(staff_id,mode,receipt_reference),
        INDEX gl_salary_month(pay_month,staff_id,mode),INDEX gl_salary_time(paid_at,mode),
        FOREIGN KEY(staff_id,pay_month,mode) REFERENCES gl_salary_months(staff_id,pay_month,mode) ON DELETE RESTRICT
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS gl_staff_attendance(
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,staff_id BIGINT UNSIGNED NOT NULL,
        work_date DATE NOT NULL,arrived_at DATETIME NOT NULL,left_at DATETIME NULL,
        recorded_by BIGINT UNSIGNED NOT NULL,UNIQUE KEY gl_attendance_day(staff_id,work_date),
        FOREIGN KEY(staff_id) REFERENCES hms_staff(id) ON DELETE RESTRICT
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- Staff portal identities are deliberately separate from customer/admin JWT users.
CREATE TABLE IF NOT EXISTS gl_staff_accounts (
 staff_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
 password_hash VARCHAR(255) NOT NULL,
 enabled TINYINT(1) NOT NULL DEFAULT 1,
 must_change_password TINYINT(1) NOT NULL DEFAULT 1,
 session_key CHAR(32) NOT NULL,
 failed_logins TINYINT UNSIGNED NOT NULL DEFAULT 0,
 locked_until DATETIME NULL,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 FOREIGN KEY(staff_id) REFERENCES hms_staff(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Hotel operations: leave and guest service requests.
CREATE TABLE IF NOT EXISTS gl_staff_leave_requests (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        staff_id BIGINT UNSIGNED NOT NULL,start_date DATE NOT NULL,end_date DATE NOT NULL,
        leave_type ENUM('annual','medical','personal','other') NOT NULL,
        reason VARCHAR(1000) NOT NULL,
        status ENUM('pending','approved','rejected','withdrawn') NOT NULL DEFAULT 'pending',
        decision_note VARCHAR(1000) NOT NULL DEFAULT '',decided_by BIGINT UNSIGNED NULL,
        decision_role ENUM('admin','manager') NULL,decided_at DATETIME NULL,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX gl_leave_dates(staff_id,status,start_date,end_date),INDEX gl_leave_queue(status,created_at),
        FOREIGN KEY(staff_id) REFERENCES hms_staff(id) ON DELETE RESTRICT
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS gl_guest_requests (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,booking_id BIGINT UNSIGNED NOT NULL,
        request_type ENUM('room_cleaning','maintenance','room_service','other','complaint') NOT NULL,
        description VARCHAR(1000) NOT NULL,
        priority ENUM('normal','high','urgent') NOT NULL DEFAULT 'normal',
        status ENUM('pending','assigned','in_progress','resolved','rejected','cancelled') NOT NULL DEFAULT 'pending',
        assigned_staff_id BIGINT UNSIGNED NULL,public_note VARCHAR(1000) NOT NULL DEFAULT '',
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        resolved_at DATETIME NULL,
        INDEX gl_request_booking(booking_id,status,request_type),INDEX gl_request_staff(assigned_staff_id,status),
        INDEX gl_request_queue(status,priority,created_at),
        FOREIGN KEY(booking_id) REFERENCES hms_bookings(id) ON DELETE CASCADE,
        FOREIGN KEY(assigned_staff_id) REFERENCES hms_staff(id) ON DELETE RESTRICT
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS gl_guest_request_events (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        request_id BIGINT UNSIGNED NOT NULL,
        actor_role ENUM('customer','admin','staff','manager') NOT NULL,actor_id BIGINT UNSIGNED NOT NULL,
        status ENUM('pending','assigned','in_progress','resolved','rejected','cancelled') NOT NULL,
        note VARCHAR(1000) NOT NULL DEFAULT '',created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY(request_id) REFERENCES gl_guest_requests(id) ON DELETE CASCADE,
        INDEX gl_request_timeline(request_id,id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;



-- Manager access is granted by an administrator; it is not inferred from job title.
CREATE TABLE IF NOT EXISTS gl_manager_access (
 staff_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,enabled TINYINT(1) NOT NULL DEFAULT 1,changed_by BIGINT UNSIGNED NOT NULL,
 changed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 FOREIGN KEY(staff_id) REFERENCES hms_staff(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS gl_manager_audit (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,staff_id BIGINT UNSIGNED NOT NULL,booking_id BIGINT UNSIGNED NULL,
 action VARCHAR(60) NOT NULL,detail VARCHAR(255) NOT NULL DEFAULT '',created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX gl_manager_audit_staff(staff_id,created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- Staff self-registration: no enabled account until verified admin approval.
CREATE TABLE IF NOT EXISTS gl_staff_applications (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 full_name VARCHAR(150) NOT NULL,email VARCHAR(190) NOT NULL UNIQUE,phone VARCHAR(30) NOT NULL,
 requested_role VARCHAR(100) NOT NULL,requested_department VARCHAR(30) NOT NULL,
 password_hash VARCHAR(255) NULL,status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
 staff_id BIGINT UNSIGNED NULL,decision_note VARCHAR(500) NOT NULL DEFAULT '',decided_by BIGINT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,decided_at DATETIME NULL,
 INDEX gl_application_queue(status,created_at),FOREIGN KEY(staff_id) REFERENCES hms_staff(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
