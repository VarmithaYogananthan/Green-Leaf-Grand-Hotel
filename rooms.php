<?php
require __DIR__.'/config.php';
require_once __DIR__.'/stay-guide.php';
$rooms=$pdo->query('SELECT * FROM hms_rooms WHERE is_active=1 ORDER BY room_number')->fetchAll();
$groups=[];$locations=[0=>['Reception','Lobby']];
foreach(activityCatalogue() as $s) $locations[glExtra($s)['floor']][]=$s['name'];
foreach($rooms as $r) $groups[glLevel($r)][glType($r).'|'.$r['max_guests'].'|'.$r['price_per_night']][]=$r;
$currentUser=guest();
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
.gl-floor{scroll-margin-top:100px;margin:28px 0}.gl-floor h2{font:28px Georgia;color:#491919}
</style>
<h1>Find your room</h1>
<p>Rates are per room, per night. Select a room number and enter your dates to check availability.</p>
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
<details><summary>Choose room · <?=h(implode(', ',array_column($list,'room_number')))?></summary>
<?php foreach($list as $unit): $id=(int)$unit['id']; ?>
<footer><img loading="lazy" style="width:54px;height:42px;object-fit:cover;border-radius:5px" src="<?=h(glRoomPhoto($unit))?>" alt=""><a class="btn" href="<?=$currentUser?'bookroom.php?id=':'login.php?room_id='?><?=$id?>">Book <?=h((string)$unit['room_number'])?></a>
<a href="room_reviews.php?id=<?=$id?>">Reviews</a></footer>
<?php endforeach;?></details></section></article>
<?php endforeach;?></div></div>
<?php endforeach; uiFooter(); ?>
