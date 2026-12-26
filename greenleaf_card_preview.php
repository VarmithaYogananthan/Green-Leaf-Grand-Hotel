<?php
// Demo-only display. No card number, expiry, security code, PIN or real credentials are accepted.
if (empty($demoEnabled) || empty($b) || !isset($methods)) return;
$glCards = [];
foreach ($methods as $glKey => $glMethod) {
    if ($glMethod[2] === 'card') {
        $glCards[$glKey] = ['brand'=>$glMethod[0], 'number'=>$glMethod[3]];
    }
}
?>
<style>
.gl-card-preview{padding:18px;border:1px solid #dfd3c7;border-radius:12px;background:#fbf8f4;margin:18px 0}
.gl-card-preview h2{margin-top:0}
.gl-card-preview-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:12px}
.gl-card-preview label{margin:0}
.gl-card-preview input[readonly]{color:#27211e;background:#fff;cursor:default}
.gl-card-preview [hidden],.gl-card-preview[hidden]{display:none!important}
</style>
<section class="gl-card-preview" id="gl-card-preview">
    <h2>Test card details</h2>
    <p class="small">A prefilled demo card is selected. This is not a real bank card. You do not need to enter any actual card details.</p>
    <div class="gl-card-preview-grid">
        <label>Card type<input id="gl-preview-type" readonly value="Visa" aria-label="Selected test card type"></label>
        <label>Demo card number<input id="gl-preview-number" readonly value="DEMO •••• 4242" aria-label="Masked test card number"></label>
        <label>Cardholder<input readonly value="<?=h((string)$b['guest_name'])?>"></label>
    </div>
    <p class="small">Press Pay below to complete the card payment simulation. No money will be charged.</p>
</section>
<script>
(() => {
    const preview=document.getElementById('gl-card-preview');
    const form=preview.closest('form');
    if(!form) return;
    const cards=<?=json_encode($glCards,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_THROW_ON_ERROR)?>;
    const render=()=>{
        const selected=form.querySelector('input[name="method"]:checked');
        const card=selected && cards[selected.value];
        preview.hidden=!card;
        if(card){
            document.getElementById('gl-preview-type').value=card.brand;
            document.getElementById('gl-preview-number').value=card.number;
        }
    };
    form.addEventListener('change',render);
    window.addEventListener('pageshow',render);
    render();
})();
</script>
