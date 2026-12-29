<?php
declare(strict_types=1);

// Read-only property-management views. Dates are Sri Lankan hotel dates, not UTC timestamps.
function glDeskToday(): DateTimeImmutable {
    return new DateTimeImmutable('today', new DateTimeZone('Asia/Colombo'));
}
function glDeskDate(mixed $input, DateTimeImmutable $fallback): DateTimeImmutable {
    if (!is_string($input) || !preg_match('/\A\d{4}-\d{2}-\d{2}\z/D', $input)) return $fallback;
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $input, $fallback->getTimezone());
    return $date && $date->format('Y-m-d') === $input && $date >= $fallback->modify('-5 years') && $date <= $fallback->modify('+5 years') ? $date : $fallback;
}
function glDeskDays(DateTimeImmutable $start): array {
    $days=[];
    for ($i=0;$i<7;$i++) $days[]=$start->modify("+$i days")->format('Y-m-d');
    return $days;
}
function glDeskGrid(array $bookings, array $days): array {
    $grid=[];
    foreach($bookings as $b) {
        foreach($days as $day) {
            // Checkout date does not consume another booked night.
            if($b['check_in'] <= $day && $b['check_out'] > $day) $grid[(int)$b['room_id']][$day][]=$b;
        }
    }
    return $grid;
}
function glDeskWeek(PDO $pdo, DateTimeImmutable $start): array {
    $days=glDeskDays($start);
    $q=$pdo->prepare("SELECT id,room_id,reference,guest_name,status,check_in,check_out,hold_expires_at
        FROM hms_bookings WHERE check_in < ? AND check_out > ?
        AND ".glBlockingBookingSql()."
        ORDER BY check_in,id");
    $q->execute([$start->modify('+7 days')->format('Y-m-d'),$days[0]]);
    $rows=$q->fetchAll();
    // Display-only review label: unknown records still block the room in the calendar.
    foreach($rows as &$row)$row['status']=glBookingStatus($row)??'needs_review';
    unset($row);
    return glDeskGrid($rows,$days);
}
function glDeskAvailability(array $rooms,array $grid,string $day): array {
    $active=$busy=$disabled=0;
    foreach($rooms as $r){
        if(!$r['is_active']){$disabled++;continue;}
        $active++;
        if(!empty($grid[(int)$r['id']][$day]))$busy++;
    }
    return ['active'=>$active,'booked'=>$busy,'available'=>$active-$busy,'disabled'=>$disabled];
}
function glDeskDay(PDO $pdo,string $today): array {
    $base="SELECT b.id,b.reference,b.guest_name,b.check_in,b.check_out,b.status,r.room_number FROM hms_bookings b JOIN hms_rooms r ON r.id=b.room_id ";
    // Overdue arrivals/departures stay visible until resolved; do not disguise them as today's arrivals.
    $groups=[];
    foreach (['arrivals'=>["b.status='confirmed' AND b.check_in<=?",'b.check_in'],
              'departures'=>["b.status IN ('checked_in','checkout_pending') AND b.check_out<=?",'b.check_out'],
              'in_house'=>["b.status IN ('checked_in','checkout_pending')",'b.check_out']] as $key=>[$where,$order]){
        $query=$pdo->prepare($base.'WHERE '.$where.' ORDER BY '.$order.',b.id');
        $query->execute($key==='in_house'?[]:[$today]);
        $groups[$key]=$query->fetchAll();
    }
    return $groups;
}
function glDeskWork(PDO $pdo): ?array {
    try {
        return $pdo->query("SELECT gr.id,gr.request_type,gr.status,gr.priority,r.room_number,s.full_name AS assignee
            FROM gl_guest_requests gr JOIN hms_bookings b ON b.id=gr.booking_id JOIN hms_rooms r ON r.id=b.room_id
            LEFT JOIN hms_staff s ON s.id=gr.assigned_staff_id
            WHERE gr.status IN ('pending','assigned','in_progress')
            ORDER BY FIELD(gr.priority,'urgent','high','normal'),gr.created_at,gr.id LIMIT 8")->fetchAll();
    }catch(PDOException $e){error_log('Front desk work: '.$e->getMessage());return null;}
}
function glDeskStatus(string $status): string {
    return ['held'=>'Payment hold','confirmed'=>'Reserved','checked_in'=>'Checked in','checkout_pending'=>'Checkout pending','completed'=>'Completed','needs_review'=>'Needs review'][$status]??ucwords(str_replace('_',' ',$status));
}
