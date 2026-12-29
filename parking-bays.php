<?php
declare(strict_types=1);

function includesParking(array $services): bool {
    foreach ($services as $s) {
        if (glIsParking($s)) return true;
    }
    return false;
}

// Website reservations already have a nullable external reference. Give parking
// requests a unique reference so the existing booking transaction saves both.
function parkingDetails(array $b): ?array {
    if (($b['source']??'')!=='website' ||
        !preg_match('/^GLP-(B[01][0-9]|B20|P[0-2][0-9]|P30)-(bike|car|auto|van)-[a-f0-9]{16}$/D',(string)($b['external_reference']??''),$m)) return null;
    return ['bay'=>$m[1],'vehicle'=>$m[2]];
}
function parkingTaken(string $start,string $end): array {
    global $pdo;
    $today=(new DateTimeImmutable('today',new DateTimeZone('Asia/Colombo')))->format('Y-m-d');
    $q=$pdo->prepare("SELECT source,external_reference FROM hms_bookings
        WHERE source='website' AND external_reference LIKE 'GLP-%'
        AND check_in < ?
        AND (check_out > ? OR (status IN ('checked_in','checkout_pending') AND ? <= ?))
        AND (status IN ('confirmed','checked_in','checkout_pending') OR
        (status='held' AND hold_expires_at>UTC_TIMESTAMP()) OR status IS NULL)");
    // A current guest still occupies their space on departure day until reception
    // completes checkout, even if the scheduled end date has already passed.
    // Completed/cancelled/expired reservations never reserve the space.
    $q->execute([$end,$start,$start,$today]);
    $taken=[];
    foreach ($q->fetchAll() as $b) {
        if ($info=parkingDetails($b)) $taken[]=$info['bay'];
    }
    return array_values(array_unique($taken));
}
function chooseParkingBay(string $vehicle,string $bay,array $taken): string {
    if (!in_array($vehicle,['bike','car','auto','van'],true)) throw new DomainException('Choose a vehicle.');
    $bike=$vehicle==='bike';
    for ($i=1;$i<=($bike?20:30);$i++) {
        $key=sprintf('%s%02d',$bike?'B':'P',$i);
        if (($bay==='' || $bay===$key) && !in_array($key,$taken,true)) return $key;
    }
    throw new DomainException('Space unavailable for this vehicle. Choose another green bay or edit activities.');
}
function createWebsiteHold(array $data,bool $parking): int {
    global $pdo;
    if (!$parking) return createBooking($data);
    if (($data['source']??'')!=='website' || !empty($data['external_reference']) || !includesParking(servicesForIds($data['services']))) {
        throw new DomainException('Review your parking selection again.');
    }
    // Serialize bay allocation through the commit inside createBooking.
    $key='greenleaf.bays.'.substr(hash('sha256',(string)$pdo->query('SELECT DATABASE()')->fetchColumn()),0,32);
    $lock=$pdo->prepare('SELECT GET_LOCK(?,5)');
    $lock->execute([$key]);
    if ((int)$lock->fetchColumn()!==1) throw new DomainException('Parking is busy. Please try again.');
    try {
        $bay=chooseParkingBay($data['vehicle'],$data['bay'],parkingTaken($data['check_in'],$data['check_out']));
        $data['external_reference']='GLP-'.$bay.'-'.$data['vehicle'].'-'.bin2hex(random_bytes(8));
        return createBooking($data);
    } finally {
        $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$key]);
    }
}
function bookingParkingRoute(array $b): string {
    $p=parkingDetails($b);
    if (!$p) return '';
    $n=(int)substr($p['bay'],1);
    $lane=($p['vehicle']==='bike'?1:3)+intdiv($n-1,10);
    return ucfirst($p['vehicle']).' · Gate → Lane '.$lane.' → turn right → bay '.$p['bay'];
}
