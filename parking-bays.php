<?php
declare(strict_types=1);

function includesParking(array $services): bool {
    foreach ($services as $s) {
        if ($s['code']==='parking' || strtolower(trim($s['name']))==='parking') return true;
    }
    return false;
}
function parkingSetup(): void {
    global $pdo;
    static $ready=false;
    if ($ready) return;
    if ($pdo->inTransaction()) throw new LogicException('Prepare parking before booking.');
    $pdo->exec("CREATE TABLE IF NOT EXISTS hms_parking_bays (
        booking_id BIGINT UNSIGNED PRIMARY KEY, bay CHAR(3) NOT NULL,
        vehicle VARCHAR(8) NOT NULL, INDEX (bay)
    ) ENGINE=InnoDB");
    $ready=true;
}
function parkingTaken(string $start,string $end,bool $lock=false): array {
    global $pdo;
    $q=$pdo->prepare("SELECT p.bay FROM hms_parking_bays p JOIN hms_bookings b ON b.id=p.booking_id
        WHERE b.check_in < ? AND b.check_out > ? AND
        (b.status IN ('confirmed','checked_in','checkout_pending') OR
        (b.status='held' AND b.hold_expires_at>UTC_TIMESTAMP()))".($lock?' FOR UPDATE':''));
    $q->execute([$end,$start]);
    return $q->fetchAll(PDO::FETCH_COLUMN);
}
function parkingClaim(int $id,string $start,string $end,string $vehicle,string $bay): void {
    global $pdo;
    if (!$pdo->inTransaction()) throw new LogicException('Parking requires booking transaction.');
    if (!in_array($vehicle,['bike','car','auto','van'],true)) throw new DomainException('Choose a vehicle.');
    // Serialize writers before the current read, even when no bays are occupied.
    $pdo->query('SELECT id FROM hms_services ORDER BY id FOR UPDATE')->fetchAll();
    $taken=parkingTaken($start,$end,true);
    $bike=$vehicle==='bike';
    for ($i=1;$i<=($bike?20:30);$i++) {
        $key=sprintf('%s%02d',$bike?'B':'P',$i);
        if (($bay==='' || $bay===$key) && !in_array($key,$taken,true)) {
            $pdo->prepare('INSERT INTO hms_parking_bays(booking_id,bay,vehicle) VALUES(?,?,?)')->execute([$id,$key,$vehicle]);
            return;
        }
    }
    throw new DomainException('Space unavailable for this vehicle. Choose another green bay or edit activities.');
}
function parkingInfo(int $id): string {
    global $pdo;
    $q=$pdo->prepare('SELECT bay,vehicle FROM hms_parking_bays WHERE booking_id=?');
    $q->execute([$id]); $p=$q->fetch();
    if (!$p) return '';
    $n=(int)substr($p['bay'],1);
    $lane=($p['vehicle']==='bike'?1:3)+intdiv($n-1,10);
    return ucfirst($p['vehicle']).' · Gate → Lane '.$lane.' → turn right → bay '.$p['bay'];
}
function bookingParkingRoute(int $id): string {
    global $pdo;
    static $present=false;
    if (!$present) $present=(bool)$pdo->query("SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='hms_parking_bays'")->fetchColumn();
    return $present?parkingInfo($id):'';
}
