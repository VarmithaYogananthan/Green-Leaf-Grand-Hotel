(() => {
    'use strict';
    const clocks=[...document.querySelectorAll('[data-hold-seconds]')];
    const sessionSeconds=Number(document.currentScript?.dataset.sessionHoldSeconds);
    const trackSession=Number.isFinite(sessionSeconds)&&sessionSeconds>=0;
    if(!clocks.length&&!trackSession)return;
    const started=Date.now();
    const entries=clocks.map(node=>({node,seconds:Math.max(0,Number(node.dataset.holdSeconds)||0)}));
    let checking=false;
    function update(){
        const elapsed=Math.max(0,Math.floor((Date.now()-started)/1000));
        for(const {node,seconds} of entries){
            const remaining=Math.max(0,seconds-elapsed);
            if(remaining){
                const m=Math.floor(remaining/60),s=remaining%60;
                node.textContent='Hold expires in '+m+':'+String(s).padStart(2,'0');
            }else{
                node.dataset.expired='1';
                node.textContent='Hold expired — checking reservation';
                const notice=node.closest('.gl-hold-notice');
                if(notice){
                    notice.dataset.expired='1';
                    document.querySelectorAll('form[data-hold-payment] button[type=submit],form[data-hold-payment] button:not([type])').forEach(b=>b.disabled=true);
                    const refresh=notice.querySelector('[data-hold-refresh]');
                    if(refresh)refresh.hidden=false;
                }
            }
        }
        if(trackSession&&elapsed>=sessionSeconds&&!checking){
            checking=true;
            // Navigate using GET. The server will verify the actual DB status and
            // sign out only if the tracked hold is still unconfirmed and expired.
            // A different tab may already have confirmed it.
            const url=new URL(window.location.href);
            url.hash='';
            url.searchParams.set('_hold_check',String(Date.now()));
            window.location.replace(url.href);
        }
    }
    update();setInterval(update,1000);
    document.addEventListener('visibilitychange',()=>{if(!document.hidden)update();});
    window.addEventListener('focus',update);
    window.addEventListener('pageshow',update);
})();
