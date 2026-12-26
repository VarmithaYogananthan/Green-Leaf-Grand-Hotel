<?php
declare(strict_types=1);
// Optional repair: create missing staff tables only. Existing records and tables are untouched.
if (PHP_SAPI!=='cli') { http_response_code(403); exit('CLI only.'); }
require __DIR__.'/config.php';
function staffTableExists(PDO $pdo,string $table): bool {
    $q=$pdo->prepare('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');
    $q->execute([$table]); return (bool)$q->fetchColumn();
}
try {
    if (!staffTableExists($pdo,'hms_staff')) {
        $pdo->exec("CREATE TABLE IF NOT EXISTS hms_staff (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            staff_code VARCHAR(20) NOT NULL UNIQUE,
            full_name VARCHAR(150) NOT NULL,
            phone VARCHAR(30) NOT NULL DEFAULT '',
            email VARCHAR(190) NULL UNIQUE,
            job_title VARCHAR(100) NOT NULL,
            employment_status VARCHAR(20) NOT NULL DEFAULT 'active'
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }
    $q=$pdo->query("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='hms_staff' AND COLUMN_NAME='id'");
    $staffIdType=strtolower((string)$q->fetchColumn());
    if (!preg_match('/^(?:tinyint|smallint|mediumint|int|bigint)(?:\([0-9]+\))?(?: unsigned)?$/D',$staffIdType)) throw new DomainException('Unsupported staff ID type.');
    if (!staffTableExists($pdo,'hms_staff_services')) {
        $pdo->exec("CREATE TABLE IF NOT EXISTS hms_staff_services (
            staff_id {$staffIdType} NOT NULL, service_name VARCHAR(30) NOT NULL,
            PRIMARY KEY(staff_id,service_name),
            FOREIGN KEY(staff_id) REFERENCES hms_staff(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }
    if (!staffTableExists($pdo,'hms_staff_shifts')) {
        $pdo->exec("CREATE TABLE IF NOT EXISTS hms_staff_shifts (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            staff_id {$staffIdType} NOT NULL, service_name VARCHAR(30) NOT NULL,
            starts_at DATETIME NOT NULL, ends_at DATETIME NOT NULL,
            work_description VARCHAR(255) NOT NULL DEFAULT '',
            shift_status VARCHAR(20) NOT NULL DEFAULT 'scheduled',
            INDEX(staff_id,starts_at,ends_at),
            FOREIGN KEY(staff_id) REFERENCES hms_staff(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }
    echo "Staff tables are available. No staff records were inserted or deleted.".PHP_EOL;
} catch(Throwable $e) {
    fwrite(STDERR,"Staff table setup stopped: ".$e->getMessage().PHP_EOL);
    exit(1);
}
