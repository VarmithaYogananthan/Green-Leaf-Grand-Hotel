<?php
// Local demo only. Inputs deliberately have no name, so the browser never submits
// the card number, expiry, CVV or cardholder text to PHP. No real credentials accepted.
if (empty($demoEnabled) || empty($b) || !isset($demoCardNumbers)) return;
?>
<link rel="stylesheet" href="assets/demo-card.css?v=1">
<section class="gl-card-preview" id="gl-card-preview" aria-labelledby="gl-card-heading">
    <div class="gl-card-preview-heading">
        <div>
            <h2 id="gl-card-heading">Test card details</h2>
            <p>Enter the fictional details below for your selected card.</p>
        </div>
        <button type="button" class="gl-demo-fill" id="gl-demo-fill" disabled>Fill test details</button>
    </div>
    <div class="gl-demo-example">
        <strong>Demo values only</strong>
        <div><span>Card number: <b id="gl-demo-number"><?=h($demoCardNumbers['visa'])?></b></span><span>Cardholder: <b>DEMO GUEST</b></span><span>Expiry: <b>12/35</b></span><span>CVV: <b>000</b></span></div>
    </div>
    <div class="gl-card-preview-grid">
        <div class="gl-card-full">
            <label for="gl-cardholder">Cardholder name</label>
            <input id="gl-cardholder" type="text" data-demo-field required disabled maxlength="24" autocomplete="off" placeholder="DEMO GUEST">
        </div>
        <div class="gl-card-full">
            <label for="gl-cardnumber">Card number</label>
            <input id="gl-cardnumber" type="text" data-demo-field required disabled inputmode="numeric" maxlength="19" autocomplete="off" placeholder="0000 0000 0000 4242">
        </div>
        <div>
            <label for="gl-cardexpiry">Expiry date (MM/YY)</label>
            <input id="gl-cardexpiry" type="text" data-demo-field required disabled inputmode="numeric" maxlength="5" autocomplete="off" placeholder="12/35">
        </div>
        <div>
            <label for="gl-cardcvv">CVV / security code</label>
            <input id="gl-cardcvv" type="text" data-demo-field required disabled inputmode="numeric" maxlength="3" autocomplete="off" placeholder="000">
        </div>
    </div>
    <input type="hidden" id="gl-demo-card-check" name="demo_card_check" value="">
    <p class="gl-card-status" id="gl-card-status" aria-live="polite">Use the matching test details to continue.</p>
    <p class="small">No real card, PIN or bank account is needed. These fields stay in your browser and are never sent to the server. No money will be charged.</p>
    <noscript><p class="alert error">Enable JavaScript for the test card exercise, or choose another payment method.</p></noscript>
</section>
<script src="assets/demo-card.js?v=1" defer></script>
