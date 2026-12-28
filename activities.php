<?php require __DIR__.'/config.php'; require_once __DIR__.'/stay-guide.php'; $u=guest(); $flow=$_SESSION['booking_flow']??[]; $bookLink=$u && $u['role']==='customer' && (int)($flow['user_id']??0)===(int)$u['id']?'booking_activities.php':'rooms.php'; uiHeader('Extra Activities'); ?>
<style>
.activity-intro{text-align:center;padding:28px 10px}.activity-intro h1{color:#440101;font:700 clamp(30px,5vw,46px) Georgia,serif;margin:0}.activity-gallery{display:grid;grid-template-columns:repeat(auto-fit,minmax(250px,1fr));gap:22px;margin:24px 0 50px}.activity-card{border-radius:17px;overflow:hidden;background:#fff;box-shadow:0 8px 25px #22000012;border:1px solid #e7ddd3}.activity-card>img{display:block;width:100%;height:215px;object-fit:cover;background:#e5dcd5}.activity-copy{padding:18px}.activity-copy h2{font:700 23px Georgia,serif;color:#440101;margin:7px 0 12px}.activity-icon{font-size:28px}.activity-copy details{border-top:1px solid #eee;padding-top:12px}.activity-copy summary{cursor:pointer;font-weight:700;color:#440101}.activity-copy p{font-size:14px;line-height:1.65}.activity-copy .btn{margin:5px 0}
</style>
<section class="activity-intro"><h1>Extra Activities</h1><p>Choose your extras when you reserve a room. <a href="rooms.php">View floor guide</a></p><small>Illustrative photos and sample locations</small></section>
<section class="activity-gallery" aria-label="Hotel activities">
<?php foreach(glFacilityDirectory(activityCatalogue(false)) as $s): $info=glExtra($s); ?>
<article class="activity-card" id="<?=h($s['code'])?>"><img loading="lazy" src="<?=h($info['photo'])?>" alt="<?=h($s['name'])?>">
<div class="activity-copy"><small><?=h($info['location'])?></small><h2><?=h($s['name'])?></h2>
<?php if(glIsParking($s)):?><strong>Complimentary parking · LKR 0.00</strong><?php elseif(!empty($s['is_active'])):?><strong><?=money($s['price'])?> <?= $s['billing_unit']==='per_night'?'per night':'per booking'?></strong><?php endif;?>
<details><summary>View details</summary><p><?=h($info['text'])?></p><?php if(!empty($s['is_active'])):?><a class="btn" href="<?=h($bookLink)?>">Choose activities</a><?php else:?><p>Not currently bookable online. Ask reception.</p><?php endif;?></details></div></article>
<?php endforeach;?></section><?php uiFooter(); ?>
