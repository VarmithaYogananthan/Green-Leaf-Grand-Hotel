<?php
declare(strict_types=1);
// Public date-range availability; actual reservation still rechecks under the room lock.
function glStayDates(array $input,bool $defaults=true): array {
    $today=new DateTimeImmutable('today',new DateTimeZone('Asia/Colombo'));
    $start=$input['check_in']??($defaults?$today->format('Y-m-d'):'');
    $end=$input['check_out']??($defaults?$today->modify('+1 day')->format('Y-m-d'):'');
    if(!is_string($start)||!is_string($end))throw new DomainException('Choose valid stay dates.');
    validateDates($start,$end);return [$start,$end];
}
function glStayQuery(string $start,string $end): string {return '&'.http_build_query(['check_in'=>$start,'check_out'=>$end]);}
function glBookedRooms(PDO $pdo,string $start,string $end): array {
    validateDates($start,$end);
    $q=$pdo->prepare("SELECT DISTINCT room_id FROM hms_bookings WHERE check_in < ? AND check_out > ? AND (status IN ('confirmed','checked_in','checkout_pending','completed') OR (status='held' AND hold_expires_at>UTC_TIMESTAMP()))");
    $q->execute([$end,$start]);return array_fill_keys(array_map('intval',$q->fetchAll(PDO::FETCH_COLUMN)),true);
}
function glOwnHold(PDO $pdo,int $uid,int $roomId,string $start,string $end): int {
    $q=$pdo->prepare("SELECT id FROM hms_bookings WHERE user_id=? AND room_id=? AND check_in=? AND check_out=? AND status='held' AND hold_expires_at>UTC_TIMESTAMP() ORDER BY id DESC LIMIT 1");
    $q->execute([$uid,$roomId,$start,$end]);return (int)$q->fetchColumn();
}
function glDateSuffix(array $data): string {
    try {[$start,$end]=glStayDates($data,false);return glStayQuery($start,$end);}catch(DomainException $e){return '';}
}
