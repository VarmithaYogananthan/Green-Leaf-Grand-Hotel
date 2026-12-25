<?php
declare(strict_types=1);
require __DIR__.'/config.php';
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
$extrasCents=0;
$roomCents=(int)round($roomTotal*100);
uiHeader('Extra Activities');
?>
<style>
.extras-layout{display:grid;grid-template-columns:minmax(0,1fr) minmax(285px,31%);gap:26px;align-items:start}
.extras-heading{margin:12px 0 4px;font:700 clamp(30px,4vw,42px) Georgia,serif;color:var(--maroon)}
.extras-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(210px,100%),1fr));gap:15px;margin-top:22px}
.extra-card{display:grid;gap:5px;padding:18px;border:1px solid var(--line);border-radius:15px;cursor:pointer;background:white;margin:0;overflow-wrap:anywhere}
.extra-card:hover{border-color:#968252}
.extra-card:has(:checked){border-color:#216146;background:#f1faf4;box-shadow:inset 0 0 0 1px #216146}
.extra-card:focus-within{outline:3px solid #a88b47;outline-offset:2px}
.extra-top,.bill-line{display:flex;justify-content:space-between;align-items:center;gap:10px}
.extra-icon{font-size:29px;background:#faf4e9;border-radius:12px;width:53px;text-align:center;line-height:53px}
.extra-card input[type=checkbox]{width:23px;height:23px;accent-color:#216146;cursor:pointer}
.extra-name{font:700 22px Georgia,serif;color:var(--maroon);margin-top:9px}
.extra-price{font-weight:700;color:#22563e}
.extra-card small{font-weight:400;color:#64594f}
.extra-bill{position:sticky;top:16px;margin:0;padding:21px}
.extra-bill h2{font:700 25px Georgia,serif;margin:0 0 12px;color:var(--maroon)}
.bill-line{font-size:14px;margin:12px 0;flex-wrap:wrap}
.bill-total{border-top:1px solid var(--line);padding-top:16px;font-size:17px}
.extra-bill button{width:100%;margin-top:9px}
.extra-bill ul{padding-left:20px;overflow-wrap:anywhere;font-size:14px}
@media(max-width:800px){.extras-layout{grid-template-columns:1fr}.extra-bill{position:static}.extras-grid{gap:10px}}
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
            $iconCode=$service['code'];
            if (!isset($icons[$iconCode])) {
                foreach ($icons as $key=>$symbol) {
                    if (stripos($name,$key)!==false) { $iconCode=$key; break; }
                }
            }
            $nightly=$service['billing_unit']==='per_night';
            $cents=(int)round((float)$service['price']*100)*($nightly ? $nights : 1);
            $checked=in_array($id,$selected,true);
            if ($checked) $extrasCents+=$cents;
        ?>
            <label class="extra-card">
                <span class="extra-top">
                    <span class="extra-icon" aria-hidden="true"><?= $icons[$iconCode] ?? '✨' ?></span>
                    <input type="checkbox" name="services[]" value="<?= $id ?>" data-cents="<?= $cents ?>" <?= $checked ? 'checked' : '' ?>>
                </span>
                <strong class="extra-name"><?= h($name) ?></strong>
                <span class="extra-price"><?= money($cents/100) ?></span>
                <small><?= $nightly ? money((float)$service['price']).' × '.$nights.($nights===1?' night':' nights') : 'Per booking' ?></small>
            </label>
        <?php endforeach; ?>
        </div>
        <?php if (!$services): ?><p class="alert">No activities are available for this stay. You can continue with your room.</p><?php endif; ?>
    </section>
    <aside class="panel extra-bill">
        <h2>Your stay</h2>
        <strong><?= h((string)$room['room_type']) ?> · Room <?= h((string)$room['room_number']) ?></strong>
        <p class="small"><?= h($flow['check_in']) ?> → <?= h($flow['check_out']) ?></p>
        <div class="bill-line"><span>Room · <?= $nights ?> <?= $nights===1?'night':'nights' ?></span><strong><?= money($roomTotal) ?></strong></div>
        <ul id="selected-names" hidden></ul>
        <div aria-live="polite">
            <div class="bill-line"><span>Activities</span><strong id="extras-total"><?= money($extrasCents/100) ?></strong></div>
            <div class="bill-line bill-total"><strong>Total</strong><strong id="booking-total" data-room="<?= $roomCents ?>"><?= money(($roomCents+$extrasCents)/100) ?></strong></div>
        </div>
        <button type="submit">Review booking →</button>
        <?php if ($services): ?><button class="muted" type="submit" name="room_only" value="1">Skip activities</button><?php endif; ?>
        <noscript>Updated prices appear on the review page.</noscript>
    </aside>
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
