<?php
declare(strict_types=1);
require __DIR__.'/config.php';
$b=viewBooking((int)($_GET['id']??0));
$held=canConfirmAtReception($b,time());
$checkout=$b['status']==='checkout_pending';
if (!$held && !$checkout) errorPage('Payment not available','This reservation cannot accept a payment in its current status.');
$due=checkoutDue((float)($checkout?$b['final_total']:$b['total_amount']),netPaidAmount((int)$b['id']));
if ($due<0.01) errorPage('No balance due','There is no remaining balance for this reservation.');
$gatewayReady=cfg('payhere_merchant_id') && cfg('payhere_merchant_secret') && str_starts_with((string)cfg('base_url'),'https://');
// Local simulator only. Never call the gateway, write to the ledger or confirm a stay.
$demoEnabled=!$gatewayReady && cfg('payhere_sandbox',true)
    && in_array(parse_url((string)cfg('base_url'),PHP_URL_HOST),['localhost','127.0.0.1','[::1]'],true)
    && in_array($_SERVER['REMOTE_ADDR']??'', ['127.0.0.1','::1','::ffff:127.0.0.1'],true);
$paymentPath='payment.php?id='.(int)$b['id'];
if ($_SERVER['REQUEST_METHOD']==='POST' || isset($_GET['demo'])) {
    if (!$demoEnabled) errorPage('Demo unavailable','This simulator is for local testing only.',403);
    $methods=['card'=>'Demo card •••• 4242','online'=>'Demo online banking'];
    $outcomes=['success'=>'Demo payment successful','declined'=>'Demo payment declined','cancelled'=>'Demo payment cancelled'];
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        verifyCsrf();
        $method=$_POST['method']??'';
        $result=$_POST['result']??'';
        if (!is_string($method) || !isset($methods[$method]) || !is_string($result) || !isset($outcomes[$result])) {
            errorPage('Invalid demo choice','Please choose a demo method and result.');
        }
        if (($_POST['quote']??'')!==number_format($due,2,'.','')) {
            flash('The amount has changed. Review the balance before trying again.','error');
            redirect($paymentPath);
        }
        $_SESSION['demo_receipt']=[
            'booking'=>(int)$b['id'],'method'=>$method,'result'=>$result,'amount'=>$due,
            'reference'=>'DEMO-'.strtoupper(bin2hex(random_bytes(5)))
        ];
        redirect($paymentPath.'&demo=result');
    }
    $receipt=$_SESSION['demo_receipt']??null;
    $showResult=$_GET['demo']==='result';
    if ($showResult && (!$receipt || $receipt['booking']!==(int)$b['id'] || $receipt['amount']!==$due)) redirect($paymentPath);
    uiHeader('PayHere demo');
    ?>
    <section class="panel" style="max-width:540px;margin:24px auto">
        <span class="tag">LOCAL DEMO · NO REAL MONEY</span>
        <h1><?= $showResult ? $outcomes[$receipt['result']] : 'PayHere demo checkout' ?></h1>
        <p><?=h($b['reference'])?> · Room <?=h((string)$b['room_number'])?></p>
        <h2><?=money($due)?></h2>
        <?php if ($showResult): ?>
            <p><?=h($methods[$receipt['method']])?> · <?=h($receipt['reference'])?></p>
            <div class="alert">No money was collected. Your reservation and balance are unchanged.
                <?= $held ? 'Your room hold still expires at '.h(hotelLocalTime($b['hold_expires_at'])).'.' : 'Please settle the balance at reception.' ?>
            </div>
            <a class="btn" href="<?=h($paymentPath)?>">Back to payment options</a>
            <a class="btn muted" href="<?=h($paymentPath)?>&amp;demo=start">Try again</a>
        <?php else: ?>
            <p>Choose a test method. No card or bank details are needed.</p>
            <form method="post" action="<?=h($paymentPath)?>">
                <?=csrfInput()?>
                <input type="hidden" name="quote" value="<?=number_format($due,2,'.','')?>">
                <?php foreach ($methods as $key=>$label): ?>
                    <label class="panel" style="display:block;padding:14px;cursor:pointer">
                        <input type="radio" name="method" value="<?=$key?>" <?=$key==='card'?'checked':''?>> <?=h($label)?>
                    </label>
                <?php endforeach; ?>
                <button name="result" value="success" style="width:100%;margin-bottom:12px">Simulate payment · <?=money($due)?></button>
                <button class="muted" name="result" value="declined">Simulate decline</button>
                <button class="muted" name="result" value="cancelled">Cancel demo</button>
            </form>
            <p class="small">This simulation does not confirm the room or settle your bill.</p>
        <?php endif; ?>
        <p><a href="booking_details.php?id=<?=(int)$b['id']?>">View reservation</a></p>
    </section>
    <?php
    uiFooter();
    exit;
}
uiHeader('Payment options');
?>
<section class="panel">
    <p><a href="booking_details.php?id=<?=(int)$b['id']?>">← Reservation</a></p>
    <h1>Choose payment method</h1>
    <p><?=h($b['reference'])?> · Room <?=h($b['room_number'])?> · <?=h($b['room_name'])?></p>
    <h2>Amount due: <?=money($due)?></h2>
    <?php if ($held):?><p>Room hold ends <?=h(hotelLocalTime($b['hold_expires_at']))?>.</p><?php endif;?>
    <div class="grid">
        <section class="panel">
            <h2>Online / card payment</h2>
            <?php if ($demoEnabled): ?>
                <p><span class="tag">LOCAL DEMO</span></p>
                <p>Test a card or online payment without spending money. The simulation leaves the room and balance unchanged.</p>
                <a class="btn" href="<?=h($paymentPath)?>&amp;demo=start">Try PayHere demo →</a>
            <?php else: ?>
            <p>Pay using Visa, Mastercard or other online methods offered by the secure PayHere gateway. Available methods depend on merchant configuration.</p>
            <?php if (!$gatewayReady):?>
                <div class="alert error">Online/card payment unavailable: configure PayHere merchant credentials and a public HTTPS callback URL.</div>
            <?php else:?>
                <form method="post" action="payhere_start.php">
                    <?=csrfInput()?><input type="hidden" name="booking_id" value="<?=(int)$b['id']?>">
                    <fieldset><legend>Preferred gateway option</legend><label><input type="radio" name="payment_choice" value="online" checked> Online payment</label><label><input type="radio" name="payment_choice" value="card"> Debit / credit card</label></fieldset>
                    <label>Billing address<input name="address" maxlength="160" required autocomplete="street-address"></label>
                    <label>Billing city<input name="city" maxlength="100" required autocomplete="address-level2"></label>
                    <button>Continue to secure payment</button>
                </form>
                <p class="small">Card details are entered on PayHere only. Confirmation requires a verified payment notification.</p>
            <?php endif;?>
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
