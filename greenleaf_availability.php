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

/** Find the first contiguous available stay without exposing other guests. */
function glNextStay(string $start,string $end,array $blocks): string {
    $length=nights($start,$end);
    $candidate=new DateTimeImmutable($start,new DateTimeZone('Asia/Colombo'));
    usort($blocks,fn($a,$b)=>strcmp($a['check_in'],$b['check_in']));
    foreach($blocks as $block){
        $day=$candidate->format('Y-m-d');
        if($block['check_out']<=$day)continue;
        if($block['check_in'] >= $candidate->modify('+'.$length.' days')->format('Y-m-d'))break;
        $candidate=new DateTimeImmutable($block['check_out'],new DateTimeZone('Asia/Colombo'));
    }
    return $candidate->format('Y-m-d');
}
function glAvailabilityBlocks(PDO $pdo,string $start,?int $roomId=null): array {
    $sql="SELECT room_id,check_in,check_out FROM hms_bookings WHERE check_out>?
      AND (status IN ('confirmed','checked_in','checkout_pending','completed') OR (status='held' AND hold_expires_at>UTC_TIMESTAMP()))";
    $q=$pdo->prepare($sql.($roomId===null?'':' AND room_id=?').' ORDER BY room_id,check_in,check_out');
    $q->execute($roomId===null?[$start]:[$start,$roomId]);$blocks=[];
    foreach($q->fetchAll() as $row)$blocks[(int)$row['room_id']][]=$row;
    return $blocks;
}
function glNextRoomStay(PDO $pdo,int $roomId,string $start,string $end): string {
    return glNextStay($start,$end,glAvailabilityBlocks($pdo,$start,$roomId)[$roomId]??[]);
}
