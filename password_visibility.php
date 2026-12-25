<?php if (!function_exists('uiFooter')) exit; ?>
<style>
.reset-password-field {position:relative}
.reset-password-field input,.password-wrapper input,.password-field input {box-sizing:border-box;width:100%;padding-right:54px;margin:0}
button.toggle-password {position:absolute;right:5px;top:50%;transform:translateY(-50%);display:grid;place-items:center;width:40px;height:36px;padding:0;margin:0;border:0;border-radius:7px;background:transparent;color:#540f16;cursor:pointer}
button.toggle-password:hover {background:#f5eceb;color:#540f16}
button.toggle-password:focus-visible {outline:2px solid #540f16;outline-offset:1px}
button.toggle-password .slash {display:none}
button.toggle-password[data-visible="true"] .slash {display:block}
</style>
<script>
(() => {
    for (const button of document.querySelectorAll('button.toggle-password')) {
        const id = button.getAttribute('aria-controls') || button.dataset.target;
        const field = document.getElementById(id);
        if (!field || field.type !== 'password') continue;
        const label = button.getAttribute('aria-label').replace(/^Show /, '');
        button.setAttribute('aria-controls', id);
        button.innerHTML = '<svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M2 12Q12 -3 22 12Q12 27 2 12Z"/><circle cx="12" cy="12" r="3"/><path class="slash" d="M3 3L21 21"/></svg>';
        function setVisible(visible) {
            field.type = visible ? 'text' : 'password';
            button.dataset.visible = String(visible);
            button.title = (visible ? 'Hide ' : 'Show ') + label;
            button.setAttribute('aria-label', button.title);
        }
        const hide = () => setVisible(false);
        hide();
        button.addEventListener('click', () => setVisible(field.type === 'password'));
        field.form.addEventListener('submit', hide);
        field.form.addEventListener('reset', hide);
        window.addEventListener('pagehide', hide);
        document.addEventListener('visibilitychange', () => { if (document.hidden) hide(); });
    }
})();
</script>
