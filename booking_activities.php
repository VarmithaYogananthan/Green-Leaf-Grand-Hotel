<?php
declare(strict_types=1);
require __DIR__.'/config.php';
$user=requireCustomer();
$flow=$_SESSION['booking_flow']??null;
if (!$flow || (int)($flow['user_id']??0)!==(int)$user['id'] || !($room=activeRoom((int)$flow['room_id']))) redirect('rooms.php');
try { $nights=validateDates($flow['check_in'],$flow['check_out']); }
catch (DomainException $e) { flash($e->getMessage(),'error'); redirect('booking.php?room_id='.(int)$room['id']); }
$services=$pdo->query('SELECT * FROM hms_services WHERE is_active=1 ORDER BY name')->fetchAll();
$selected=array_map('intval',(array)($flow['services']??[]));
if ($_SERVER['REQUEST_METHOD']==='POST') {
    verifyCsrf();
    try {
        $values=$_POST['services']??[];
        if (!is_array($values)) throw new DomainException('Invalid activities.');
        foreach($values as $value) if (!is_scalar($value) || !ctype_digit((string)$value) || (int)$value<=0) throw new DomainException('Invalid activity.');
        $chosen=servicesForIds($values);
        $_SESSION['booking_flow']['services']=array_map('intval',array_column($chosen,'id'));
        redirect('booking_payment.php');
    } catch (DomainException $e) { flash($e->getMessage(),'error'); redirect('booking_activities.php'); }
}
$discount=(float)($pdo->query("SELECT discount_percent FROM hms_channel_rates WHERE channel='website'")->fetchColumn()?:0);
$roomTotal=channelPrice((float)$room['price_per_night'],$nights,$discount);
uiHeader('Select activities');
?>
<style>
.extra-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:14px;margin:20px 0}.extra-choice{display:flex;align-items:center;gap:12px;padding:16px;border:1px solid #d5d0c8;border-radius:12px;background:#fff;cursor:pointer}.extra-choice:has(input:checked){border-color:#466e50;background:#ecf6ed}.extra-choice input{width:20px;height:20px;flex:none}.extra-choice span{display:grid;gap:5px}.extra-total{padding:18px;background:#f2f5ee;border-radius:12px;margin:16px 0}.extra-controls{display:flex;flex-wrap:wrap;gap:10px;align-items:center}
</style>
<section class="panel">
    <p><a href="booking.php?room_id=<?=(int)$room['id']?>">← Edit stay</a> · Step 2 of 3</p>
    <h1>Choose your extra activities</h1>
    <p><?=h($room['room_name'])?> (<?=h($room['room_number'])?>) · <?=$nights?> night(s)</p>
    <p>Choose as many available activities as you like, or skip all. You can change your selection before confirming.</p>
    <form method="post">
        <?=csrfInput()?>
        <div class="extra-grid">
        <?php foreach($services as $service):
            $line=round((float)$service['price']*($service['billing_unit']==='per_night'?$nights:1),2); ?>
            <label class="extra-choice"><input type="checkbox" name="services[]" value="<?=(int)$service['id']?>" data-cents="<?=(int)round($line*100)?>" <?=in_array((int)$service['id'],$selected,true)?'checked':''?>>
                <span><strong><?=h($service['name'])?></strong><small><?=money($service['price'])?> / <?=h(str_replace('_',' ',$service['billing_unit']))?></small><strong><?=money($line)?></strong></span>
            </label>
        <?php endforeach;?>
        </div>
        <?php if (!$services):?><p>No extra activities are currently available. Continue with your room only.</p><?php endif;?>
        <div class="extra-total" aria-live="polite"><p>Room: <?=money($roomTotal)?></p><p>Selected extras: <strong id="extras-total"></strong></p><h2>Estimated total: <span id="booking-total"><?=money($roomTotal)?></span></h2><small>Final prices are checked on the server.</small></div>
        <div class="extra-controls"><button type="submit">Review booking →</button><button type="button" class="muted" id="clear-extras">Clear all / skip</button></div>
    </form>
</section>
<script>
const items=[...document.querySelectorAll('input[data-cents]')];
const format=c=>'LKR '+(c/100).toLocaleString('en-LK',{minimumFractionDigits:2,maximumFractionDigits:2});
function refresh(){const cents=items.filter(x=>x.checked).reduce((a,x)=>a+Number(x.dataset.cents),0);document.getElementById('extras-total').textContent=format(cents);document.getElementById('booking-total').textContent=format(<?=(int)round($roomTotal*100)?>+cents);}
items.forEach(x=>x.addEventListener('change',refresh));
document.getElementById('clear-extras').addEventListener('click',()=>{items.forEach(x=>x.checked=false);refresh();});
refresh();
</script>
<?php uiFooter(); ?>
