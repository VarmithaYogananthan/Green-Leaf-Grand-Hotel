(() => {
    document.querySelectorAll('[data-staff-password-toggle]').forEach(button => {
        const input = document.getElementById(button.getAttribute('aria-controls'));
        if (!input) return;
        const label = button.getAttribute('aria-label') || 'Show password';
        button.hidden = false;
        button.addEventListener('click', () => {
            const reveal = input.type === 'password';
            input.type = reveal ? 'text' : 'password';
            button.textContent = reveal ? 'Hide' : 'Show';
            button.setAttribute('aria-pressed', String(reveal));
            button.setAttribute('aria-label', reveal ? label.replace(/^Show/, 'Hide') : label);
        });
    });
    const p = document.getElementById('staffNewPassword');
    const c = document.getElementById('staffConfirmPassword');
    const r = document.getElementById('staffPasswordRules');
    const m = document.getElementById('staffPasswordMatch');
    if (!p || !c || !r || !m) return;
    const rules = '12–72 characters, uppercase, lowercase, number, symbol; no spaces.';
    const update = () => {
        const v = p.value;
        const ok = v.length >= 12 && v.length <= 72 && /^[\x21-\x7E]+$/.test(v)
            && /[A-Z]/.test(v) && /[a-z]/.test(v) && /[0-9]/.test(v) && /[^A-Za-z0-9]/.test(v);
        const match = c.value.length > 0 && c.value === v;
        r.textContent = (ok ? '✓ ' : '') + rules;
        r.dataset.valid = v ? String(ok) : '';
        m.textContent = c.value ? (match ? '✓ Passwords match' : 'Passwords do not match') : '';
        m.dataset.valid = c.value ? String(match) : '';
        p.setCustomValidity(ok ? '' : 'Meet the password requirements.');
        c.setCustomValidity(!c.value || match ? '' : 'Passwords do not match.');
    };
    p.addEventListener('input', update);
    c.addEventListener('input', update);
    window.addEventListener('pageshow', update);
    update();
})();
