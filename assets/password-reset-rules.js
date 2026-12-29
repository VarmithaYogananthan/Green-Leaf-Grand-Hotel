(() => {
    const password=document.getElementById('password'), confirm=document.getElementById('confirm'), match=document.getElementById('glResetMatch');
    if(!password||!confirm||!match)return;
    const rules={
        length:v=>v.length>=8&&v.length<=72,
        upper:v=>/[A-Z]/.test(v),
        lower:v=>/[a-z]/.test(v),
        number:v=>/[0-9]/.test(v),
        symbol:v=>/[^A-Za-z0-9\s]/.test(v),
        allowed:v=>/^[\x21-\x7E]+$/.test(v)
    };
    function update(){
        let all=true;
        document.querySelectorAll('#glResetRules [data-rule]').forEach(li=>{
            const valid=rules[li.dataset.rule](password.value);
            all=all&&valid;li.classList.toggle('valid',valid);
        });
        password.setCustomValidity(all?'':'Meet all password requirements.');
        const same=confirm.value!==''&&confirm.value===password.value;
        match.classList.toggle('ready',same);
        match.textContent=confirm.value?(same?'✓ Passwords match':'Passwords do not match'):'';
        confirm.setCustomValidity(!confirm.value||same?'':'Passwords do not match.');
    }
    for(const field of [password,confirm])for(const event of ['input','change','focus'])field.addEventListener(event,update);
    window.addEventListener('pageshow',update);
    update();
})();
