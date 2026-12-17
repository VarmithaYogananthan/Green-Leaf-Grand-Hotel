<?php
require __DIR__.'/config.php';$b=viewBooking((int)($_GET['id']??0));
$held=$b['status']==='held' && strtotime((string)$b['hold_expires_at'])>time();
$checkout=$b['status']==='checkout_pending';
if (!$held && !$checkout) errorPage('Payment not available','This reservation cannot accept a payment in its current status.');
$due=checkoutDue((float)($checkout?$b['final_total']:$b['total_amount']),paidAmount((int)$b['id']));
if ($due<0.01) errorPage('No balance due','There is no remaining balance for this reservation.');
uiHeader('Payment');?>
<style>
.payment-showcase{margin:18px 0 24px;padding:22px;border-radius:20px;background:linear-gradient(135deg,#19161c,#33202b);color:white}.payment-brands{display:flex;gap:9px;flex-wrap:wrap;margin:16px 0}.payment-brands button{border:1px solid #ffffff70;background:#ffffff18;border-radius:20px;padding:7px 14px}.payment-brands button[aria-pressed="true"]{outline:2px solid #eaca77}.payment-card{max-width:390px;min-height:200px;background:linear-gradient(135deg,#1a1f71,#3669c6);border:1px solid #ffffff60;border-radius:18px;padding:22px;box-shadow:0 13px 40px #0007;transition:background .25s}.payment-card .card-line{letter-spacing:3px;font-size:22px;margin-top:40px}.payment-card .payment-brand{font-weight:bold;text-align:right}.payment-disclaimer{font-size:13px;color:#f0e5de;margin-top:18px}
</style>
<section class="panel" style="max-width:690px;margin:auto"><h1>Secure card payment</h1><p>Booking <?=h($b['reference'])?> · <?=h($b['room_name'])?></p><h2><?=money($due)?></h2>
<div class="payment-showcase"><strong>Card design preview</strong><p class="payment-disclaimer">Choose a card design below to preview its colour. This does NOT save, verify or charge a card; real card entry happens only on PayHere.</p><div class="payment-brands" role="group" aria-label="Card design preview"><button type="button" data-card-theme="visa" aria-pressed="true">Visa</button><button type="button" data-card-theme="mastercard" aria-pressed="false">Mastercard</button><button type="button" data-card-theme="amex" aria-pressed="false">Amex</button><button type="button" data-card-theme="other" aria-pressed="false">Other</button></div><div id="paymentCardPreview" class="payment-card" role="img" aria-label="Illustrative card preview"><div id="paymentCardBrand" class="payment-brand">VISA</div><div class="card-line">•••• •••• •••• ••••</div><div>GREEN LEAF GRAND · CARD PREVIEW</div></div></div>
<p><?php if($held):?>Your room is held until <?=h($b['hold_expires_at'])?> UTC. Payment must be verified before the hold expires.<?php else:?>Pay the remaining final bill after hotel staff have prepared checkout.<?php endif;?></p>
<?php if(!cfg('payhere_merchant_id') || !cfg('payhere_merchant_secret') || !str_starts_with((string)cfg('base_url'),'https://')):?><div class="alert error">Card payments are not configured. Ask reception to enable HTTPS and PayHere merchant credentials. Never enter card details into this website directly.</div><?php else:?>
<form method="post" action="payhere_start.php"><?=csrfInput()?><input type="hidden" name="booking_id" value="<?=(int)$b['id']?>"><label>Billing address<input name="address" maxlength="160" required autocomplete="street-address"></label><label>Billing city<input name="city" maxlength="100" required autocomplete="address-level2"></label><button>Continue to PayHere — <?=money($due)?></button></form>
<?php endif;?><script>
(() => {
const themes={visa:['VISA','#1a1f71','#3669c6'],mastercard:['MASTERCARD','#65120f','#ed772e'],amex:['AMEX','#005c78','#00a5ca'],other:['CARD','#2e313b','#636978']};
const preview=document.getElementById('paymentCardPreview');const brand=document.getElementById('paymentCardBrand');
document.querySelectorAll('[data-card-theme]').forEach(button=>button.addEventListener('click',()=>{
 const [label,a,b]=themes[button.dataset.cardTheme];brand.textContent=label;preview.style.background=`linear-gradient(135deg,${a},${b})`;
 document.querySelectorAll('[data-card-theme]').forEach(item=>item.setAttribute('aria-pressed',String(item===button)));
}));
})();
</script><p><a href="booking_details.php?id=<?=(int)$b['id']?>">Return to reservation</a></p></section><?php uiFooter();?>
