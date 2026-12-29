(() => {
    'use strict';
    const script=document.currentScript;
    const csrf=script.dataset.csrf;
    const target='admin_session.php';
    let active=false, busy=false, ended=false, navigatingAt=0, lastContact=Date.now();
    const idleMs=Number(script.dataset.idle)*1000, presenceMs=Number(script.dataset.presence)*1000;
    let lastActivity=Date.now();
    const payload=(action,wasActive=false)=>new URLSearchParams({csrf,action,active:wasActive?'1':'0'});
    const notifyLogout=()=>{
        const body=payload('logout');
        if(!navigator.sendBeacon || !navigator.sendBeacon(target,body))
            fetch(target,{method:'POST',body,credentials:'same-origin',keepalive:true}).catch(()=>{});
    };
    const veil=()=>{
        document.documentElement.classList.add('gl-admin-locked');
    };
    const logout=()=>{
        if(ended)return;
        ended=true;veil();notifyLogout();
        location.replace('admin_login.php?session=expired');
    };
    const ping=async()=>{
        if(ended||busy||document.hidden)return;
        const now=Date.now();
        if(now-lastActivity>=idleMs || now-lastContact>=presenceMs){logout();return;}
        busy=true;
        const wasActive=active;active=false;
        const abort=new AbortController();
        const timer=setTimeout(()=>abort.abort(),6000);
        try{
            const response=await fetch(target,{method:'POST',body:payload('heartbeat',wasActive),credentials:'same-origin',cache:'no-store',signal:abort.signal});
            if(!response.ok || !(await response.json()).ok){logout();return;}
            lastContact=Date.now();
            if(!document.hidden&&!ended)document.documentElement.classList.remove('gl-admin-locked');
        }catch(_){active=active||wasActive;veil();}
        finally{clearTimeout(timer);busy=false;}
    };
    for(const type of ['pointerdown','pointermove','keydown','touchstart','scroll','input']){
        window.addEventListener(type,event=>{
            if(event.isTrusted&&!document.hidden&&!ended){lastActivity=Date.now();active=true;}
        },{passive:true});
    }
    const sameSite=url=>url.origin===location.origin && url.pathname.startsWith(location.pathname.substring(0,location.pathname.lastIndexOf('/')+1));
    document.addEventListener('click',event=>{
        const a=event.target?.closest?.('a[href]');
        if(!a||event.defaultPrevented||event.button!==0||event.ctrlKey||event.shiftKey||event.metaKey||event.altKey||a.download||(a.target&&a.target!=='_self'))return;
        const url=new URL(a.href,location.href);
        if(sameSite(url)&&!(url.pathname===location.pathname&&url.search===location.search&&url.hash))navigatingAt=Date.now();
    });
    document.addEventListener('submit',event=>{
        if(!event.defaultPrevented&&sameSite(new URL(event.target.action,location.href))&&(!event.target.target||event.target.target==='_self'))navigatingAt=Date.now();
    });
    window.addEventListener('pagehide',()=>{
        veil();
        // Normal in-app links and forms retain the session. Closing or leaving the app signs out.
        if(!ended&&Date.now()-navigatingAt>10000){ended=true;notifyLogout();}
    });
    document.addEventListener('visibilitychange',()=>{
        if(document.hidden){veil();}
        else {navigatingAt=0;ping();}
    });
    window.addEventListener('pageshow',event=>{
        if(event.persisted){veil();if(ended)location.replace('admin_login.php?session=expired');else ping();}
    });
    setInterval(ping,15000);
    if(document.hidden)veil();else ping();
})();
