<?php
declare(strict_types=1);
require __DIR__.'/config.php';
require_once __DIR__.'/stay-guide.php';
$user=requireCustomer();
$flow=$_SESSION['booking_flow']??null;
if (!$flow || (int)($flow['user_id']??0)!==(int)$user['id'] || !($room=activeRoom((int)$flow['room_id']))) redirect('rooms.php');
try { $nights=validateDates($flow['check_in'],$flow['check_out']); }
catch (DomainException $e) { flash($e->getMessage(),'error'); redirect('booking.php?room_id='.(int)$room['id']); }
$services=activityCatalogue();
$selected=array_map('intval',(array)($flow['services']??[]));
if ($_SERVER['REQUEST_METHOD']==='POST') {
    verifyCsrf();
    try {
        $values=isset($_POST['room_only']) ? [] : ($_POST['services']??[]);
        if (!is_array($values)) throw new DomainException('Invalid activities.');
        foreach($values as $value) if (!is_scalar($value) || !ctype_digit((string)$value) || (int)$value<=0) throw new DomainException('Invalid activity.');
        $chosen=servicesForIds($values);
        $_SESSION['booking_flow']['services']=array_map('intval',array_column($chosen,'id'));
        redirect('booking_payment.php');
    } catch (DomainException $e) { flash($e->getMessage(),'error'); redirect('booking_activities.php'); }
}
$discount=(float)($pdo->query("SELECT discount_percent FROM hms_channel_rates WHERE channel='website'")->fetchColumn()?:0);
$roomTotal=channelPrice((float)$room['price_per_night'],$nights,$discount);
$icons=['pool'=>'🏊','spa'=>'🧖','gym'=>'🏋️','parking'=>'🚗','breakfast'=>'🥐','lunch'=>'🍽️','dinner'=>'🌙'];
// Reuse the gallery photos. The local sheet supplies illustrative offline fallbacks.
$photos=[
    'pool'=>'1576013551627-0cc20b96c2a7',
    'spa'=>'1540555700478-4be289fbecef',
    'gym'=>'1534438327276-14e5300c3a48',
    'parking'=>'1506521781263-d8422e82f27a',
    'breakfast'=>'1533089860892-a7c6f0a88666',
    'lunch'=>'1517248135467-4c7edcad34c4',
    'dinner'=>'1414235077428-338989a2e8c0',
];
$positions=['breakfast'=>'14.32% 0.5%','dinner'=>'85.68% 0.5%','gym'=>'14.32% 33.5%','lunch'=>'85.68% 33.5%','parking'=>'14.32% 66.5%','spa'=>'85.68% 66.5%','pool'=>'14.32% 99.5%'];
$details=[
    'pool'=>'Enjoy a swim during your stay. Ask reception for pool hours.',
    'spa'=>'Ask reception to arrange your preferred treatment time.',
    'gym'=>'Use the hotel fitness facilities during opening hours.',
    'parking'=>'Parking is complimentary. Request a free bay for your vehicle.',
    'breakfast'=>'Start your morning with breakfast at the hotel.',
    'lunch'=>'Enjoy a midday meal at the hotel restaurant.',
    'dinner'=>'Enjoy an evening meal at the hotel restaurant.'
];
foreach ($services as &$entry) {
    $key=$entry['code'];
    if (!isset($photos[$key])) {
        foreach ($photos as $candidate=>$photo) {
            if (stripos($entry['name'],$candidate)!==false) { $key=$candidate; break; }
        }
    }
    $entry['picture']=$key;
}
unset($entry);
$order=array_flip(array_keys($photos));
usort($services,static fn($a,$b)=>($order[$a['picture']]??99)<=>($order[$b['picture']]??99));
$extrasCents=0;
$roomCents=(int)round($roomTotal*100);
uiHeader('Extra Activities');
?>
<style>
.extras-heading{margin:12px 0 4px;font:700 clamp(30px,4vw,42px) Georgia,serif;color:var(--maroon)}
.extras-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:22px;margin-top:22px;align-items:start}
.extra-card{border:1px solid var(--line);border-radius:17px;overflow:hidden;background:white;box-shadow:0 8px 25px #22000012;overflow-wrap:anywhere}
.extra-card:hover{border-color:#968252}
.extra-card:has(:checked){border-color:var(--maroon);background:#fdf2f0;box-shadow:0 0 0 2px var(--maroon)}
.extra-card:focus-within{outline:3px solid #a88b47;outline-offset:2px}
.extra-card label{margin:0;cursor:pointer}
.extra-photo{display:block;position:relative;aspect-ratio:1.22;overflow:hidden;background:#eee3d6}
.extra-photo::before{content:"";position:absolute;inset:0;background:url(activity-photos.webp) var(--position) / 334% 406% no-repeat}
.extra-photo img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover}
.extra-copy{display:grid;gap:5px;padding:15px 18px}
.extra-top,.bill-line{display:flex;justify-content:space-between;align-items:center;gap:10px}
.extra-icon{font-size:28px}
.extra-card input[type=checkbox]{width:23px;height:23px;accent-color:var(--maroon);cursor:pointer}
.extra-name{font:700 23px Georgia,serif;color:var(--maroon)}
.extra-price{font-weight:700;color:var(--maroon)}
.extra-card small{font-weight:400;color:#64594f}
.extra-card details{margin:0 18px 16px;padding-top:12px;border-top:1px solid #eee;font-size:14px}
.extra-card summary{cursor:pointer;font-weight:bold;color:var(--maroon)}
.extra-bill{margin:0;padding:18px}
.extra-bill h2{font:700 25px Georgia,serif;margin:0 0 12px;color:var(--maroon)}
.bill-line{font-size:14px;margin:12px 0;flex-wrap:wrap}
.bill-total{border-top:1px solid var(--line);padding-top:16px;font-size:17px}
.extra-bill button{width:100%;margin-top:9px}
.extra-bill ul{padding-left:20px;overflow-wrap:anywhere;font-size:14px}
@media(max-width:1050px){.extras-grid{grid-template-columns:repeat(3,minmax(0,1fr))}}
@media(max-width:790px){.extras-grid{grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}}
@media(max-width:510px){.extras-grid{grid-template-columns:1fr}.extra-photo{aspect-ratio:1.22}}
</style>
<p><a href="booking.php?room_id=<?=(int)$room['id']?>">← Edit stay</a> · Step 2 of 3</p>
<form method="post" class="extras-layout" id="activities-form">
    <?=csrfInput()?>
    <section aria-labelledby="extras-title">
        <h1 id="extras-title" class="extras-heading">Extra Activities</h1>
        <p>Choose one or more activities, or continue with just your room.</p>
        <div class="extras-grid">
        <?php foreach ($services as $service):
            $id=(int)$service['id'];
            $name=$service['name'];
            $iconCode=$service['picture'];
            $nightly=$service['billing_unit']==='per_night';
            $cents=(int)round((float)$service['price']*100)*($nightly ? $nights : 1);
            $checked=in_array($id,$selected,true);
            if ($checked) $extrasCents+=$cents;
        ?>
            <article class="extra-card">
                <label>
                <span class="extra-photo" style="--position:<?= $positions[$iconCode] ?? '85.68% 99.5%' ?>">
                    <?php if (isset($photos[$iconCode])): ?>
                    <img loading="lazy" alt="" referrerpolicy="no-referrer" src="<?=h(glExtra($service)['photo'])?>" data-fallback="https://images.unsplash.com/photo-<?=h($photos[$iconCode])?>?auto=format&amp;fit=crop&amp;w=800&amp;q=75" onerror="this.onerror=null;this.src=this.dataset.fallback">
                    <?php endif; ?>
                </span>
                <span class="extra-copy">
                <span class="extra-top">
                    <span class="extra-icon" aria-hidden="true"><?= $icons[$iconCode] ?? '✨' ?></span>
                    <input type="checkbox" name="services[]" value="<?= $id ?>" data-cents="<?= $cents ?>" <?= $checked ? 'checked' : '' ?>>
                </span>
                <strong class="extra-name"><?= h(['Spa'=>'Spa & Wellness','Gym'=>'Fitness Gym'][$name] ?? $name) ?></strong>
                <small><?=h(glExtra($service)['location'])?></small><span class="extra-price"><?=glIsParking($service)?'Free · LKR 0.00':money($cents/100)?></span>
                <small><?=glIsParking($service)?'No parking charge':($nightly ? money((float)$service['price']).' × '.$nights.($nights===1?' night':' nights') : 'Per booking')?></small>
                </span>
                </label>
                <details><summary>View details</summary>
                    <p><?=h($details[$iconCode] ?? 'Ask reception for availability and details.')?></p>
                    <p>Charge for this stay: <?=money($cents/100)?></p>
                </details>
            </article>
        <?php endforeach; ?>
        <?php if (!$services): ?><p class="alert">No activities are available for this stay. You can continue with your room.</p><?php endif; ?>
    <aside class="panel extra-bill">
        <h2>Your stay</h2><img src="<?=h(glRoomPhoto($room))?>" style="width:100%;max-height:145px;object-fit:cover;border-radius:12px" alt="Room preview"><p><?=h(GL_LEVELS[glLevel($room)])?></p>
        <strong><?= h((string)$room['room_type']) ?> · Room <?= h((string)$room['room_number']) ?></strong>
        <p class="small"><?= h($flow['check_in']) ?> → <?= h($flow['check_out']) ?></p>
        <div class="bill-line"><span>Room · <?= $nights ?> <?= $nights===1?'night':'nights' ?></span><strong><?= money($roomTotal) ?></strong></div>
        <ul id="selected-names" hidden></ul>
        <div aria-live="polite">
            <div class="bill-line"><span>Activities</span><strong id="extras-total"><?= money($extrasCents/100) ?></strong></div>
            <div class="bill-line bill-total"><strong>Total</strong><strong id="booking-total" data-room="<?= $roomCents ?>"><?= money(($roomCents+$extrasCents)/100) ?></strong></div>
        </div>
        <button type="submit">Review booking &amp; pay →</button>
        <?php if ($services): ?><button class="muted" type="submit" name="room_only" value="1">Skip activities</button><?php endif; ?>
        <noscript>Updated prices appear on the review page.</noscript>
    </aside>
        </div>
        <p class="small">Photos are illustrative. Review your choices before payment.</p>
    </section>
</form>
<script>
(() => {
    const form=document.getElementById('activities-form');
    const items=[...form.querySelectorAll('input[data-cents]')];
    const total=document.getElementById('booking-total');
    const list=document.getElementById('selected-names');
    const format=c=>'LKR '+(c/100).toLocaleString('en-LK',{minimumFractionDigits:2,maximumFractionDigits:2});
    function refresh(){
        const selected=items.filter(item=>item.checked);
        const cents=selected.reduce((sum,item)=>sum+Number(item.dataset.cents),0);
        list.replaceChildren();
        list.hidden=!selected.length;
        for (const item of selected) {
            const row=document.createElement('li');
            row.textContent=item.closest('label').querySelector('.extra-name').textContent;
            list.append(row);
        }
        document.getElementById('extras-total').textContent=format(cents);
        total.textContent=format(Number(total.dataset.room)+cents);
    }
    form.addEventListener('change',refresh);
    window.addEventListener('pageshow',refresh);
    refresh();
})();
</script>
<?php uiFooter(); ?>
