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
