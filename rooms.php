<?php
require __DIR__.'/config.php';
require_once __DIR__.'/stay-guide.php';
require_once __DIR__.'/greenleaf_availability.php';
header('Cache-Control: no-store');
$currentUser=guest();$canBook=($currentUser['role']??'')==='customer';
$dateError='';$reserved=[];$valid=false;$start='';$end='';
[$today,$tomorrow]=glStayDates([]);
if($canBook && (isset($_GET['check_in'])||isset($_GET['check_out']))){
    $start=is_string($_GET['check_in']??null)?$_GET['check_in']:'';
    $end=is_string($_GET['check_out']??null)?$_GET['check_out']:'';
    try{[$start,$end]=glStayDates($_GET,false);$reserved=glBookedRooms($pdo,$start,$end);$valid=true;}
    catch(DomainException $e){$dateError=$e->getMessage();}
}
$suffix=$valid?glStayQuery($start,$end):'';
$availabilityStart=$valid?$start:$today;$availabilityEnd=$valid?$end:$tomorrow;
$blocks=$canBook?glAvailabilityBlocks($pdo,$availabilityStart):[];
$rooms=$pdo->query('SELECT * FROM hms_rooms WHERE is_active=1 ORDER BY room_number')->fetchAll();
$groups=[];$locations=[0=>['Reception','Lobby']];
foreach(glFacilityDirectory(activityCatalogue(false)) as $s) if(!empty($s['is_active'])||in_array($s['code'],['pool','swimming_pool','parking'],true)||stripos($s['name'],'swimming pool')!==false) $locations[glExtra($s)['floor']][]=$s['name'];
foreach($rooms as $r) $groups[glLevel($r)][glType($r).'|'.$r['max_guests'].'|'.$r['price_per_night']][]=$r;
uiHeader('Rooms');
?>
<style>
.gl-guide{background:var(--maroon);border-radius:18px;padding:22px;color:#fff;margin:22px 0}
.gl-guide h2{color:white;font:28px Georgia;margin:0 0 14px}
.gl-guide nav{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:10px;position:static;background:none}
.gl-guide a{color:white;padding:13px;background:#ffffff10;border:1px solid #ffffff30;border-radius:12px;line-height:1.5;text-decoration:none}
.gl-guide a:hover{background:#ffffff20}.gl-guide b{display:block;color:#ffdc98}
.gl-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(min(100%,278px),1fr));gap:18px}
.gl-tile{background:white;border:1px solid #eadfd4;border-radius:16px;overflow:hidden;display:flex;flex-direction:column}
.gl-tile img{width:100%;aspect-ratio:4/3;object-fit:cover}
.gl-tile section{padding:16px;display:flex;flex-direction:column;flex:1}
.gl-tile h3{margin:6px 0;color:#46120f;font-size:21px}
.gl-tile p{font-size:14px;line-height:1.5;flex:1}
.gl-tile strong{color:#570e0e}.gl-tile summary{cursor:pointer;background:#550e10;color:white;margin-top:14px;padding:12px;border-radius:8px}
.gl-tile footer{background:white;color:#4c1214;padding:10px 0;display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap}
.gl-tile footer a:not(.btn){color:#4c1214;text-decoration:underline}
.room-availability{display:inline-block;font-size:13px;font-weight:700;padding:5px 9px;border-radius:12px;background:#e6f3e9;color:#204d2d}.room-availability.unavailable{background:#fbe6e3;color:#8b2520}.room-availability.unknown{background:#f4eee5;color:#695746}.gl-floor{scroll-margin-top:100px;margin:28px 0}.gl-floor h2{font:28px Georgia;color:#491919}
</style>
<h1>Find your room</h1>
<p>Rates are per room, per night.</p>
<?php if($canBook):?>
<form class="panel" method="get" action="rooms.php">
<div class="fields"><label>Check-in<input type="date" name="check_in" min="<?=h($today)?>" value="<?=h($start)?>" required></label><label>Check-out<input type="date" name="check_out" min="<?=h($tomorrow)?>" value="<?=h($end)?>" required></label></div><button>Check availability</button>
<?php if($dateError):?><p class="alert error" role="alert"><?=h($dateError)?></p><?php elseif($valid):?><p><strong><?=count(array_filter($rooms,fn($r)=>!isset($reserved[(int)$r['id']])))?> of <?=count($rooms)?> rooms available</strong> · <?=h($start.' to '.$end)?></p><?php endif;?>
</form>
<?php else:?><div class="panel"><p>Explore the rooms below. Sign in to select dates and check availability.</p><a class="btn" href="login.php">Customer login</a></div><?php endif;?>
<div class="gl-guide"><h2>Hotel directory</h2><nav>
<?php foreach(GL_LEVELS as $i=>$label): if($i===4 && empty($groups[$i]) && empty($locations[$i]))continue; ?>
<a href="#level<?=$i?>"><b><?=h($label)?> ↓</b><?=h(implode(' · ',$locations[$i]??[]))?>
<?php if(!empty($groups[$i])): ?><br><?=array_sum(array_map('count',$groups[$i]))?> rooms<?php endif;?></a>
<?php endforeach;?></nav></div>
<small>Illustrative photos and sample floor plan. Confirm facilities with reception.</small>
<?php foreach(GL_LEVELS as $i=>$label): if($i===4 && empty($groups[$i]) && empty($locations[$i]))continue; ?>
<div id="level<?=$i?>" class="gl-floor"><h2><?=h($label)?></h2>
<?php if($i===0):?><img src="gl-gallery/r14.webp" alt="Reception" style="width:100%;max-height:215px;object-fit:cover;border-radius:14px"><?php endif;?>
<?php if(!empty($locations[$i])):?><p><?=h(implode(' · ',$locations[$i]))?> &nbsp; <a href="activities.php">Explore activities →</a></p><?php endif;?>
<div class="gl-grid">
<?php foreach($groups[$i]??[] as $list): $r=$list[0]; ?>
<article class="gl-tile"><img loading="lazy" src="<?=h(glRoomPhoto($r))?>" alt="<?=h($r['room_type'])?>">
<section><small><?=h($label)?> · Sleeps <?=(int)$r['max_guests']?></small>
<h3><?=h($r['room_type'])?></h3><p><?=h(glDescription($r))?></p>
<strong><?=money($r['price_per_night'])?> / night</strong>
<details open><summary>Choose room · <?=$valid?count(array_filter($list,fn($unit)=>!isset($reserved[(int)$unit['id']]))).' available':count($list).' rooms'?></summary>
<?php foreach($list as $unit): $id=(int)$unit['id']; ?>
<footer><strong>Room <?=h((string)$unit['room_number'])?></strong>
<?php if(!$canBook):?><a class="btn" href="bookroom.php?id=<?=$id?>">View room</a>
<?php else:$next=glNextStay($availabilityStart,$availabilityEnd,$blocks[$id]??[]);$free=$next===$availabilityStart;?>
<span class="room-availability <?=$free?'':'unavailable'?>"><?=$valid?'':'Tonight: '?><?=$free?'Available':'Not available'?></span>
<?php if(!$free):?><small>Next available<?=$valid?' for this stay':''?>: <?=h($next)?> · subject to change</small><?php if($valid&&($own=glOwnHold($pdo,(int)$currentUser['id'],$id,$start,$end))):?><a class="btn" href="payment.php?id=<?=$own?>">Resume your hold</a><?php else:?><a class="btn" href="bookroom.php?id=<?=$id?>">Choose other dates</a><?php endif;?>
<?php else:?><a class="btn" href="bookroom.php?id=<?=$id?><?=h($suffix)?>">Book <?=h((string)$unit['room_number'])?></a><?php endif;endif;?>
<a href="room_reviews.php?id=<?=$id?>">Reviews</a></footer>
<?php endforeach;?></details></section></article>
<?php endforeach;?></div></div>
<?php endforeach; uiFooter(); ?>
