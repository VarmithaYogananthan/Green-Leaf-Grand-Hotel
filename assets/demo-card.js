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
    if (!token || !sampleNumber || !status || Object.values(fields).some(field => !field)) return;
    const selected = () => form.querySelector('input[name="method"]:checked');
    const numbers = method => (method?.dataset.demoCardNumbers || '').split('|').filter(Boolean);
    const digits = value => value.replace(/\D/g, '');
    const validExpiry = value => {
        if (!/^(0[1-9]|1[0-2])\/\d{2}$/.test(value)) return false;
        const [month,year] = value.split('/').map(Number);
        const now = new Date();
        return 2000 + year > now.getFullYear() || (2000 + year === now.getFullYear() && month >= now.getMonth() + 1);
    };
    // Group digits while preserving the caret when editing within a value.
    const format = (field, max, formatter) => {
        const original = field.value;
        const before = field.selectionStart ?? original.length;
        const count = digits(original.slice(0,before)).length;
        const clean = formatter(digits(original).slice(0,max));
        if (clean === original) return;
        field.value = clean;
        let at = 0, seen = 0;
        while (at < clean.length && seen < count) {
            if (/\d/.test(clean[at])) seen++;
            at++;
        }
        if (typeof field.setSelectionRange === 'function') field.setSelectionRange(at,at);
    };
    let current = null;
    const validate = () => {
        const method = selected();
        const allowed = numbers(method);
        if (!allowed.length) {
            token.value = '';
            token.disabled = true;
            return true;
        }
        const matches = {
            holder: /^[\p{L}\p{M}][\p{L}\p{M} .'-]{1,63}$/u.test(fields.holder.value.trim()),
            number: allowed.some(number => digits(number) === digits(fields.number.value)) && /^[\d ]+$/.test(fields.number.value),
            expiry: validExpiry(fields.expiry.value.trim()),
            cvv: /^\d{3}$/.test(fields.cvv.value)
        };
        const instructions = {
            holder: 'Enter a fictional cardholder name (at least two letters).',
            number: 'Only the displayed public sandbox card number(s) are accepted.',
            expiry: 'Enter a valid, unexpired month and year (MM/YY).',
            cvv: 'Enter three fictional security-code digits.'
        };
        for (const key of Object.keys(fields)) fields[key].setCustomValidity(matches[key] ? '' : instructions[key]);
        const ready = Object.values(matches).every(Boolean);
        token.disabled = false;
        // This non-sensitive marker gates the simulation only; no raw fields are submitted.
        token.value = ready ? 'demo:' + method.value : '';
        status.dataset.ready = String(ready);
        status.textContent = ready ? 'Test card details complete. Ready for demo payment.' : 'Enter all four test card details to continue.';
        return ready;
    };
    const sync = () => {
        const method = selected();
        const allowed = numbers(method);
        const next = allowed.length ? method.value : null;
        if (next !== current) {
            for (const field of Object.values(fields)) field.value = '';
            current = next;
        }
        panel.hidden = !allowed.length;
        for (const field of Object.values(fields)) {
            field.disabled = !allowed.length;
            if (!allowed.length) field.setCustomValidity('');
        }
        if (allowed.length) sampleNumber.textContent = allowed.join(' or ');
        validate();
    };
    fields.holder.addEventListener('input', validate);
    fields.number.addEventListener('input', () => {
        format(fields.number,16,value => value.match(/.{1,4}/g)?.join(' ') || '');
        validate();
    });
    fields.expiry.addEventListener('input', () => {
        format(fields.expiry,4,value => value.length > 2 ? value.slice(0,2)+'/'+value.slice(2) : value);
        validate();
    });
    fields.cvv.addEventListener('input', () => {
        format(fields.cvv,3,value => value);
        validate();
    });
    form.addEventListener('change', sync);
    form.addEventListener('submit', event => {
        if (event.submitter?.value === 'declined') return;
        if (!validate()) {
            event.preventDefault();
            form.reportValidity();
        }
    });
    window.addEventListener('pageshow', sync);
    sync();
})();
