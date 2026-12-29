<?php
declare(strict_types=1);

/** Six calendar months in the hotel timezone, with the current month through today. */
function glGrowthPeriods(DateTimeImmutable $today): array {
    $start=$today->modify('first day of this month')->setTime(0,0);
    $periods=[];
    for($i=5;$i>=0;$i--){
        $month=$start->modify('-'.$i.' months');
        $next=$i===0?$today->modify('+1 day')->setTime(0,0):$month->modify('+1 month');
        $periods[]=['label'=>$month->format('M Y').($i===0?'*':''),'start'=>$month,'end'=>$next];
    }
    return $periods;
}
function glGrowthData(PDO $pdo,DateTimeImmutable $today,bool $demoExists): array {
    $utc=new DateTimeZone('UTC');
    $confirm=$pdo->prepare("SELECT COUNT(*) FROM hms_bookings WHERE confirmed_at>=? AND confirmed_at<? AND status IN ('confirmed','checked_in','checkout_pending','completed')");
    $nights=$pdo->prepare("SELECT COALESCE(SUM(DATEDIFF(LEAST(check_out,?),GREATEST(check_in,?))),0) FROM hms_bookings
        WHERE check_in<? AND check_out>? AND status IN ('confirmed','checked_in','checkout_pending','completed')");
    $actual=$pdo->prepare("SELECT COALESCE(SUM(amount),0) FROM hms_payments WHERE status='paid' AND COALESCE(paid_at,created_at)>=? AND COALESCE(paid_at,created_at)<?");
    $demo=$demoExists?$pdo->prepare("SELECT COALESCE(SUM(amount),0) FROM hms_demo_payments WHERE refunded_at IS NULL AND created_at>=? AND created_at<?"):null;
    $rows=[];
    foreach(glGrowthPeriods($today) as $p){
        $begin=$p['start']->setTimezone($utc)->format('Y-m-d H:i:s');$end=$p['end']->setTimezone($utc)->format('Y-m-d H:i:s');
        $in=$p['start']->format('Y-m-d');$out=$p['end']->format('Y-m-d');
        $confirm->execute([$begin,$end]);$nights->execute([$out,$in,$out,$in]);$actual->execute([$begin,$end]);
        if($demo)$demo->execute([$begin,$end]);
        $rows[]=['label'=>$p['label'],'bookings'=>(int)$confirm->fetchColumn(),'nights'=>(int)$nights->fetchColumn(),
            'actual'=>(float)$actual->fetchColumn(),'demo'=>$demo?(float)$demo->fetchColumn():0.0];
    }
    return $rows;
}
