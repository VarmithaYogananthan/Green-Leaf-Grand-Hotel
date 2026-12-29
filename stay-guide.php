<?php
declare(strict_types=1);
const GL_LEVELS=['Ground floor','First floor','Second floor','Third floor','Ask reception'];
const GL_EXTRAS=[
'parking'=>[0,'Entrance courtyard','Complimentary parking for hotel guests. Choose a bike bay or a shared car, auto or van space at review.'],
'breakfast'=>[0,'Dining room','Start the morning with breakfast near reception.'],
'lunch'=>[0,'Dining room','Add a midday meal to your stay.'],
'dinner'=>[0,'Dining room','Join us in the dining room for your evening meal.'],
'gym'=>[1,'Fitness room','Plan a workout between outings. Ask reception for opening hours.'],
'spa'=>[2,'Wellness lounge','Choose a treatment time with reception before your visit.'],
'pool'=>[3,'Pool terrace','Bring your swimwear for a dip on the upper terrace.']];
function glLevel(array $r): int {
    $number=trim((string)($r['room_number']??''));
    // The hotel's original 45-room catalogue uses plain numbers 101–145.
    // Allocate its existing physical rooms over three floors without renumbering.
    if(preg_match('/^1[0-4][0-9]$/D',$number)){
        $n=(int)$number;
        if($n>=101&&$n<=145)return 1+intdiv($n-101,15);
    }
    return preg_match('/^F?([0-3])\d{2}[a-z]?$/i',$number,$m)?(int)$m[1]:4;
}
function glType(array $r): string {
    return str_replace('non ac','non-ac',strtolower(trim(preg_replace('/\s+/',' ',$r['room_type']))));
}
function glRoomPhoto(array $r): string {
    $path=roomImage($r);
    if (!in_array(strtolower(basename($path)),['hotel1photo.webp','single-non-ac.jpg','single-ac.jpg','double-non-ac.jpg','double-ac.jpg','family-non-ac.jpg','family-ac.jpg','master-bedroom.jpg','deluxe-room.jpg','guest-room.jpg'],true)) return $path;
    $n=(int)preg_replace('/\D/','',$r['room_number']);
    $idx=match(glType($r)){
        'single non-ac'=>($n+4)%5,'single ac'=>5+$n%2,'double non-ac'=>7,'double ac'=>8,
        'family non-ac'=>9,'family ac'=>10,'master bedroom'=>11,'deluxe room'=>12,default=>13};
    $file='gl-gallery/r'.$idx.'.webp';
    return is_file(__DIR__.'/'.$file)?$file:$path;
}
function glDescription(array $r):string {
    return match(glType($r)){
        'single non-ac'=>'A simple private room for a solo stay without air conditioning.',
        'single ac'=>'A cool, private retreat for one after a day exploring Jaffna.',
        'double non-ac'=>'Share a room for two while keeping your nightly rate down.',
        'double ac'=>'Air-conditioned comfort for two, with meals available separately.',
        'family non-ac'=>'Keep your family together in one room without the AC supplement.',
        'family ac'=>'A shared space for the family to cool off between outings.',
        'master bedroom'=>'A private bedroom for a longer visit or a quiet weekend away.',
        'deluxe room'=>'Our premium choice for a special stay in Jaffna.',
        default=>trim((string)($r['description']??''))?:'Choose your dates to check availability.'};
}
function glExtra(array $s):array {
    $k=strtolower(trim($s['code']??''));
    if(!isset(GL_EXTRAS[$k])) foreach(GL_EXTRAS as $candidate=>$info) if(stripos($s['name'],$candidate)!==false){$k=$candidate;break;}
    [$floor,$area,$text]=GL_EXTRAS[$k]??[4,'','Please check details with reception.'];
    return ['photo'=>'gl-gallery/'.(isset(GL_EXTRAS[$k])?$k:'lobby').'.webp','location'=>GL_LEVELS[$floor].($area?' · '.$area:''),'text'=>$text,'floor'=>$floor];
}


// Facilities remain visible even if their paid service is disabled or missing.
function glFacilityDirectory(array $services): array {
    $found=[];
    foreach($services as $s){
        $key=strtolower((string)$s['code']);
        if($key==='swimming_pool'||stripos((string)$s['name'],'swimming pool')!==false)$key='pool';
        if(glIsParking($s))$key='parking';
        if(empty($s['is_active'])&&!in_array($key,['pool','parking'],true))continue;
        if(!isset($found[$key])||!empty($s['is_active']))$found[$key]=$s;
    }
    foreach(['pool'=>'Swimming Pool','parking'=>'Parking'] as $code=>$name){
        if(!isset($found[$code]))$found[$code]=['code'=>$code,'name'=>$name,'price'=>0,'billing_unit'=>'per_booking','is_active'=>0];
    }
    return array_values($found);
}
