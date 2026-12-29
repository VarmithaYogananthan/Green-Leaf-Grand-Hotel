<?php
// Local simulation only: card inputs deliberately have no name, so their contents
// never enter the submitted form, PHP, payment ledger or receipts.
if (empty($demoEnabled) || empty($b) || !isset($demoCardNumbers)) return;
?>
<link rel="stylesheet" href="assets/demo-card.css?v=2">
<section class="gl-card-preview" id="gl-card-preview" aria-labelledby="gl-card-heading">
    <div class="gl-card-preview-heading">
        <div>
            <h2 id="gl-card-heading">Enter card details</h2>
            <p>Type your test card information yourself. No card details are prefilled.</p>
        </div>
        <span class="gl-card-demo-tag">DEMO ONLY</span>
    </div>
    <div class="gl-demo-example">
        <strong>Use public sandbox test numbers only</strong>
        <div><span id="gl-demo-number"><?=h(implode(' or ',$demoCardNumbers['visa']))?></span></div>
        <div><span>Example name: <b>TEST GUEST</b></span><span>Expiry: <b>12/35</b></span><span>CVV: <b>123</b></span></div>
        <p>Use a fictional name, future expiry and any three test digits. Do not use a real bank card.</p>
    </div>
    <div class="gl-card-preview-grid">
        <div class="gl-card-full">
            <label for="gl-cardholder">Cardholder name</label>
            <input id="gl-cardholder" type="text" data-demo-field required disabled maxlength="64" autocomplete="off" placeholder="Name on test card">
        </div>
        <div class="gl-card-full">
            <label for="gl-cardnumber">Card number</label>
            <input id="gl-cardnumber" type="text" data-demo-field required disabled inputmode="numeric" maxlength="19" autocomplete="off" placeholder="XXXX XXXX XXXX XXXX" spellcheck="false">
        </div>
        <div>
            <label for="gl-cardexpiry">Expiry date (MM/YY)</label>
            <input id="gl-cardexpiry" type="text" data-demo-field required disabled inputmode="numeric" maxlength="5" autocomplete="off" placeholder="MM/YY">
        </div>
        <div>
            <label for="gl-cardcvv">CVV / security code</label>
            <input id="gl-cardcvv" type="password" data-demo-field required disabled inputmode="numeric" maxlength="3" autocomplete="off" placeholder="•••">
        </div>
    </div>
    <input type="hidden" id="gl-demo-card-check" name="demo_card_check" value="">
    <p class="gl-card-status" id="gl-card-status" aria-live="polite">Enter all four test card details to continue.</p>
    <p class="small">Local simulation only. Card inputs stay in your browser; no real payment is processed. Never enter your actual card details, PIN or bank login.</p>
    <noscript><p class="alert error">Enable JavaScript for the test card exercise, or choose another payment method.</p></noscript>
</section>
<script src="assets/demo-card.js?v=2" defer></script>
