(() => {
    'use strict';
    const clocks=[...document.querySelectorAll('[data-hold-seconds]')];
    if(!clocks.length)return;
    const started=Date.now();
    const entries=clocks.map(node=>({node,seconds:Math.max(0,Number(node.dataset.holdSeconds))}));
    function update(){
        const elapsed=Math.max(0,Math.floor((Date.now()-started)/1000));
        for(const {node,seconds} of entries){
            const remaining=Math.max(0,seconds-elapsed);
            if(remaining){
                const m=Math.floor(remaining/60),s=remaining%60;
                node.textContent='Hold expires in '+m+':'+String(s).padStart(2,'0');
            }else{
                node.dataset.expired='1';
                node.textContent='Hold expired — refresh';
                const notice=node.closest('.gl-hold-notice');
                if(notice){
                    notice.dataset.expired='1';
                    document.querySelectorAll('form[data-hold-payment] button[type=submit],form[data-hold-payment] button:not([type])').forEach(b=>b.disabled=true);
                    const refresh=notice.querySelector('[data-hold-refresh]');
                    if(refresh)refresh.hidden=false;
                }
            }
        }
    }
    update();setInterval(update,1000);
    document.addEventListener('visibilitychange',()=>{if(!document.hidden)update();});
})();
