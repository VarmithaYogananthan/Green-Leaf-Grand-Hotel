(() => {
    const panel = document.getElementById('gl-card-preview');
    if (!panel) return;
    const form = panel.closest('form');
    if (!form) return;
    const fields = {
        holder: document.getElementById('gl-cardholder'),
        number: document.getElementById('gl-cardnumber'),
        expiry: document.getElementById('gl-cardexpiry'),
        cvv: document.getElementById('gl-cardcvv')
    };
    const token = document.getElementById('gl-demo-card-check');
    const sampleNumber = document.getElementById('gl-demo-number');
    const status = document.getElementById('gl-card-status');
    const fill = document.getElementById('gl-demo-fill');
    if (!token || !sampleNumber || !status || !fill || Object.values(fields).some(field => !field)) return;
    const selected = () => form.querySelector('input[name="method"]:checked');
    const test = {holder: 'DEMO GUEST', expiry: '12/35', cvv: '000'};
    const digits = value => value.replace(/[ -]/g, '');
    let current = null;

    const validate = () => {
        const method = selected();
        const number = method?.dataset.demoCardNumber;
        if (!number) {
            token.value = '';
            token.disabled = true;
            return true;
        }
        const matches = {
            holder: fields.holder.value.trim().toUpperCase() === test.holder,
            number: digits(fields.number.value) === digits(number),
            expiry: fields.expiry.value.trim() === test.expiry,
            cvv: fields.cvv.value.trim() === test.cvv
        };
        const instructions = {
            holder: 'Enter the fictional name DEMO GUEST.',
            number: 'Use the displayed fictional number for this card.',
            expiry: 'Use the demo expiry 12/35.',
            cvv: 'Use the demo CVV 000.'
        };
        for (const key of Object.keys(fields)) fields[key].setCustomValidity(matches[key] ? '' : instructions[key]);
        const ready = Object.values(matches).every(Boolean);
        token.disabled = false;
        // Only this public simulation marker is submitted, never the input values.
        token.value = ready ? 'demo:' + method.value : '';
        status.dataset.ready = String(ready);
        status.textContent = ready ? 'Test details complete. Ready for demo payment.' : 'Use the matching test details to continue.';
        return ready;
    };
    const sync = () => {
        const method = selected();
        const number = method?.dataset.demoCardNumber;
        const next = number ? method.value : null;
        if (next !== current) {
            for (const field of Object.values(fields)) field.value = '';
            current = next;
        }
        panel.hidden = !number;
        for (const field of Object.values(fields)) {
            field.disabled = !number;
            if (!number) field.setCustomValidity('');
        }
        if (number) {
            sampleNumber.textContent = number;
            fields.number.placeholder = number;
        }
        validate();
    };
    fill.disabled = false;
    fill.addEventListener('click', () => {
        const method = selected();
        if (!method?.dataset.demoCardNumber) return;
        fields.holder.value = test.holder;
        fields.number.value = method.dataset.demoCardNumber;
        fields.expiry.value = test.expiry;
        fields.cvv.value = test.cvv;
        validate();
    });
    for (const field of Object.values(fields)) field.addEventListener('input', validate);
    form.addEventListener('change', sync);
    form.addEventListener('submit', event => {
        if (event.submitter?.value === 'declined') return;
        if (!validate()) {
            event.preventDefault();
            form.reportValidity();
        }
    });
    // Revalidate restored pages; mismatched values cannot set the simulation marker.
    window.addEventListener('pageshow', sync);
    sync();
})();
