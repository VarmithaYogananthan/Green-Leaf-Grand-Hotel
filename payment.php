<?php
declare(strict_types=1);
require __DIR__.'/config.php';
$user=requireCustomer();
$b=viewBooking((int)($_GET['id']??0));$id=(int)$b['id'];
if(glBookingStatus($b)===null)glBookingReviewPage($b);
// Expire this reservation first, even if many other overdue holds exist.
expireDueHolds(1,$id);
$b=viewBooking($id);
if(glBookingStatus($b)===null)glBookingReviewPage($b);
$held=canConfirmAtReception($b,time());
$checkout=$b['status']==='checkout_pending';
$ledger=demoLedger($id);
$due=checkoutDue((float)($checkout?$b['final_total']:$b['total_amount']),netPaidAmount($id)+$ledger['net']);
$prepay=glCanDemoPrepay($b)&&$due>=0.01;
// Refreshing a completed transaction opens its receipt rather than showing an error.
if(!$held&&!$checkout&&!$prepay){
    if(in_array($b['status'],['confirmed','checked_in','completed','cancelled'],true))redirect('booking_details.php?id='.$id);
    unset($_SESSION['payment_resume'],$_SESSION['flash']);
    uiHeader('Room hold unavailable');
    ?><section class="panel"><h1><?=$b['status']==='expired'||$b['status']==='held'?'Room hold expired':'Reservation cannot be paid'?></h1>
    <p>Reference <?=h($b['reference'])?> · Room <?=h((string)$b['room_number'])?> · Status <?=h($b['status'])?>.</p>
    <p>No new payment was collected. Check the room and dates again to create a new hold.</p>
    <div class="actions"><a class="btn" href="bookroom.php?id=<?=(int)$b['room_id']?>">Choose dates again</a><a class="btn muted" href="booking_details.php?id=<?=$id?>">View reservation</a><a href="mybooking.php">My dashboard</a></div></section><?php
    uiFooter();exit;
}
if($due<0.01)redirect('booking_details.php?id='.$id);
$gatewayReady=cfg('payhere_merchant_id') && cfg('payhere_merchant_secret') && str_starts_with((string)cfg('base_url'),'https://');
if(localDemoEnabled())$gatewayReady=false;
$demoEnabled=localDemoEnabled()&&($held||$prepay||($checkout&&$ledger['rows']))&&!glHasRealPaymentRecords($id);
if($ledger['rows']&&!$demoEnabled)errorPage('Demo reservation','Only the customer can pay a demo balance in the local demo environment.',403);
$methods=[
    'visa'=>['Visa','#17396f','card','Enter Visa card details'],
    'mastercard'=>['Mastercard','#e0b65f','card','Enter Mastercard details'],
    'credit'=>['Credit card','#693d8d','card','Visa or Mastercard'],
    'debit'=>['Debit card','#287c79','card','Visa or Mastercard'],
    'online'=>['Online payment','#25586b','other','Demo wallet'],
    'bank'=>['Bank transfer','#440101','other','Demo bank payment']
];
// Public PayHere sandbox success test numbers; never a real customer card.
// https://support.payhere.lk/sandbox-and-testing
$testVisa='4916 2175 0161 1292';$testMastercard='5307 7321 2553 1191';
$demoCardNumbers=['visa'=>[$testVisa],'mastercard'=>[$testMastercard],'credit'=>[$testVisa,$testMastercard],'debit'=>[$testVisa,$testMastercard]];
$providers=[
    'online'=>['Demo wallet','Google Pay','Apple Pay','PayPal','LankaQR','FriMi','eZ Cash','mCash'],
    'bank'=>['Demo bank','BOC','People’s Bank','Commercial Bank','HNB','Sampath Bank','NDB']
];
if ($_SERVER['REQUEST_METHOD']==='POST') {
    verifyCsrf();
    if (!$demoEnabled) errorPage('Demo unavailable','Local customer demo only.',403);
    $key=$_POST['method']??'';
    $result=$_POST['result']??'';
    if (!is_string($key) || !isset($methods[$key]) || !in_array($result,['success','declined'],true)) errorPage('Invalid choice','Select a demo payment option.');
    // The browser never submits raw card fields. This only gates the local simulation,
    // not real card verification or authorization.
    if ($result==='success' && $methods[$key][2]==='card' && ($_POST['demo_card_check']??null)!==('demo:'.$key)) {
        flash('Complete the test card details before paying. Use the displayed demo values only.','error');
        redirect('payment.php?id='.$id);
    }
    $methodName=$methods[$key][0];
    if ($methods[$key][2]==='card'&&!str_ends_with(strtolower($methodName),' card')) $methodName.=' card';
    if (isset($providers[$key])) {
        $provider=$_POST[$key.'_provider']??$providers[$key][0];
        if (!in_array($provider,$providers[$key],true)) errorPage('Invalid method','Select one of the demo providers.');
        $methodName.=' · '.$provider;
    }
    if ($result==='declined') {
        flash('Demo payment declined. Your balance has not changed.','error');
        redirect('payment.php?id='.$id);
    }
    try {
        $ref=recordDemoPayment($id,(int)guest()['id'],$methodName,input('quote',24));
    } catch(Throwable $e) {
        error_log('Demo payment: '.$e->getMessage());
        flash($e instanceof DomainException?$e->getMessage():'Could not save the demo. Check database table permissions.','error');
        redirect('booking_details.php?id='.$id);
    }
    try {
        if($held)bookingNotice($id,'confirmed');
        elseif($prepay)bookingNotice($id,'confirmed',true);
        elseif($checkout)bookingNotice($id,'checkout_payment');
    }catch(Throwable $e){error_log('Demo notice failure: '.$e->getMessage());}
    unset($_SESSION['payment_resume']);
    flash('Demo payment successful · '.$ref.'. No real money collected.','success');
    redirect('booking_details.php?id='.$id);
}
uiHeader('Payment options');
if($held):
?>
<div class="gl-hold-notice" role="status"><div><strong>Room reserved temporarily</strong><div class="small">Payment hold ends <?=h(hotelLocalTime($b['hold_expires_at']))?>. Confirm before then.</div></div><strong data-hold-seconds="<?=max(0,strtotime($b['hold_expires_at'].' UTC')-time())?>">Payment hold</strong><a href="payment.php?id=<?=$id?>" data-hold-refresh hidden>Refresh reservation</a></div>
<script src="assets/hold-clock.js?v=1" defer></script>
<?php endif; ?>
<?php
if ($demoEnabled):
?>
<style>
.demo-wrap{max-width:970px;margin:auto}
.demo-head{display:flex;align-items:center;justify-content:space-between;gap:15px;flex-wrap:wrap}
.demo-head h1,.demo-pay h2{font-family:Georgia,serif;color:#440101;margin:10px 0}
.demo-head strong{font-size:25px;color:var(--maroon)}
.demo-pay fieldset{border:0;padding:0;margin:18px 0;min-width:0}
.demo-pay legend{font-weight:bold;margin-bottom:9px}
.methods{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(180px,100%),1fr));gap:14px}
.method{position:relative;color:white;padding:16px;min-height:112px;border-radius:12px;cursor:pointer;margin:0;display:flex;flex-direction:column;justify-content:space-between;background:radial-gradient(circle at 105% 0%,#ffffff32 0 32%,transparent 33%),linear-gradient(125deg,var(--tone),color-mix(in srgb,var(--tone),#000 42%));box-shadow:0 4px 10px #241c130e}
.method:has(input[value="mastercard"]){color:#211900;background:radial-gradient(circle at 105% 0%,#ffffff52 0 32%,transparent 33%),linear-gradient(125deg,var(--tone),#f7d68b)}
.method:has(input[value="mastercard"]) small{color:inherit}
.method:has(input:checked){outline:3px solid var(--maroon);outline-offset:3px}
.method:focus-within{box-shadow:0 0 0 6px #e8c575}
.method b{font:bold 21px Georgia,serif;max-width:85%}
.method input[type=radio]{position:absolute;right:12px;top:14px;width:19px;height:19px;accent-color:var(--maroon)}
.method small{color:#fff;font-weight:500;letter-spacing:1px}
.method i{display:block;width:30px;height:21px;border-radius:5px;background:linear-gradient(135deg,#d9ac57,#fff0b5,#b9914d);border:1px solid #ffe4a6}
.demo-actions{display:flex;flex-wrap:wrap;gap:10px;margin-top:20px}
.demo-actions button:first-child{flex:1;background:var(--maroon);font-weight:bold}
</style>
<div class="demo-wrap">
<a href="booking_details.php?id=<?=$id?>">← Reservation</a>
<section class="panel">
<span class="tag">Local payment demo · No real money</span>
<div class="demo-head"><h1>Choose payment method</h1><strong><?=money($due)?></strong></div>
<p>Room <?=h((string)$b['room_number'])?> · <?=h($b['reference'])?> · <?=h($b['check_in'])?> → <?=h($b['check_out'])?></p>
<p class="small"><?= $held ? 'A successful simulation confirms this room in the local booking calendar.' : ($prepay?'Pay the confirmed reservation balance using the demo.':'Pay the extra balance here. Reception completes checkout.') ?> Use fictional test card details only; never enter actual card information, PINs or bank logins.</p>
<form class="demo-pay" autocomplete="off" <?=$held?'data-hold-payment':''?> method="post" action="payment.php?id=<?=$id?>">
<?=csrfInput()?>
<input type="hidden" name="quote" value="<?=number_format($due,2,'.','')?>">
<?php foreach (['card'=>'Credit or debit card','other'=>'Online and bank payments'] as $group=>$title): ?>
<fieldset><legend><?=$title?></legend><div class="methods">
<?php foreach ($methods as $key=>[$label,$color,$type,$caption]): if ($group!==$type) continue; ?>
<label class="method" style="--tone:<?=$color?>">
<input type="radio" name="method" value="<?=$key?>" required <?=$key==='visa'?'checked':''?><?=isset($demoCardNumbers[$key])?' data-demo-card-numbers="'.h(implode('|',$demoCardNumbers[$key])).'"':''?>>
<b><?=h($label)?></b>
<?php if ($type==='card'): ?><i aria-hidden="true"></i><?php endif; ?>
<small><?=h($caption)?></small>
</label>
<?php endforeach; ?>
</div></fieldset>
<?php if($group==='card')require __DIR__.'/greenleaf_card_preview.php'; ?>
<?php endforeach; ?>
<?php foreach ($providers as $group=>$choices): ?>
<label class="provider" data-provider="<?=$group?>"><?= $group==='bank'?'Choose a demo bank':'Choose a demo wallet or QR method' ?>
<select name="<?=$group?>_provider"><?php foreach ($choices as $choice): ?><option><?=h($choice)?></option><?php endforeach; ?></select>
<small>Simulation only. No connection to this provider.</small></label>
<?php endforeach; ?>
<script>
(() => {
    const form=document.querySelector('.demo-pay');
    const update=()=>{
        const selected=form.querySelector('input[name=method]:checked');
        for (const label of form.querySelectorAll('.provider')) {
            label.hidden=label.dataset.provider!==selected?.value;
            label.style.display=label.hidden?'none':'block';
            label.querySelector('select').disabled=label.hidden;
        }
    };
    form.addEventListener('change',update);
    window.addEventListener('pageshow',update);
    update();
})();
</script>
<div class="demo-actions">
<button name="result" value="success">Pay <?=money($due)?> · Demo</button>
<button class="muted" name="result" value="declined" formnovalidate>Test decline</button>
</div>
</form>
</section>
<?php if ($held && cfg('allow_pay_at_reception',true)): ?>
<section class="panel"><h2>Normal payment at reception</h2>
<p>Reserve now and pay at the hotel. The balance stays unpaid.</p>
<form <?=$held?'data-hold-payment':''?> method="post" action="customer_booking_action.php"><?=csrfInput()?>
<input type="hidden" name="action" value="pay_at_reception"><input type="hidden" name="booking_id" value="<?=$id?>">
<button>Confirm booking · Pay at hotel</button></form></section>
<?php endif; ?>
</div>
<?php uiFooter(); exit; endif; ?>
<section class="panel">
    <p><a href="booking_details.php?id=<?=(int)$b['id']?>">← Reservation</a></p>
    <h1>Choose payment method</h1>
    <p><?=h($b['reference'])?> · Room <?=h((string)$b['room_number'])?> · <?=h($b['room_name'])?></p>
    <h2>Amount due: <?=money($due)?></h2>
    <?php if ($held):?><p>Room hold ends <?=h(hotelLocalTime($b['hold_expires_at']))?>.</p><?php endif;?>
    <div class="grid">
        <section class="panel">
            <h2>Online / card payment</h2>
            <p>Pay using Visa, Mastercard or other online methods offered by the secure PayHere gateway. Available methods depend on merchant configuration.</p>
            <?php if (!$gatewayReady):?>
                <div class="alert error">Online/card payment unavailable. On localhost, enable the local sandbox demo in the external hotel configuration. For live payments, configure PayHere merchant credentials and a public HTTPS callback URL.</div>
            <?php else:?>
                <form <?=$held?'data-hold-payment':''?> method="post" action="payhere_start.php">
                    <?=csrfInput()?><input type="hidden" name="booking_id" value="<?=(int)$b['id']?>">
                    <fieldset><legend>Preferred gateway option</legend><label><input type="radio" name="payment_choice" value="online" checked> Online payment</label><label><input type="radio" name="payment_choice" value="card"> Debit / credit card</label></fieldset>
                    <label>Billing address<input name="address" maxlength="160" required autocomplete="street-address"></label>
                    <label>Billing city<input name="city" maxlength="100" required autocomplete="address-level2"></label>
                    <button>Continue to secure payment</button>
                </form>
                <p class="small">Card details are entered on PayHere only. Confirmation requires a verified payment notification.</p>
            <?php endif;?>
        </section>
        <section class="panel">
            <h2>Normal payment at reception</h2>
            <p>Pay in cash at the hotel. Reception records the actual received payment; choosing this option does not mark your bill paid.</p>
            <?php if ($held && cfg('allow_pay_at_reception',true) && (int)$b['user_id']===(int)guest()['id'] && guest()['role']==='customer'):?>
                <form method="post" action="customer_booking_action.php" onsubmit="return confirm('Confirm room without prepayment? You must pay the balance at reception.')">
                    <?=csrfInput()?><input type="hidden" name="action" value="pay_at_reception"><input type="hidden" name="booking_id" value="<?=(int)$b['id']?>">
                    <button>Confirm booking · Pay at hotel</button>
                </form>
            <?php elseif ($checkout):?><p>Ask reception to collect the remaining <?=money($due)?> and complete checkout.</p>
            <?php else:?><p>This option is currently unavailable.</p><?php endif;?>
        </section>
    </div>
</section>
<?php uiFooter();?>
