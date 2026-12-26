(() => {
  const toggle = document.getElementById('gl-nav-toggle'), nav=document.getElementById('gl-admin-nav');
  if(toggle&&nav){
    const layout=nav.closest('.gl-admin-layout'), mobile=window.matchMedia('(max-width:900px)');
    layout.classList.add('gl-nav-enhanced');
    const setOpen=open=>{nav.classList.toggle('gl-nav-open',open);toggle.setAttribute('aria-expanded',String(open));};
    const sync=()=>toggle.setAttribute('aria-expanded',String(!mobile.matches||nav.classList.contains('gl-nav-open')));
    sync();mobile.addEventListener('change',sync);
    toggle.addEventListener('click',()=>setOpen(!nav.classList.contains('gl-nav-open')));
    nav.querySelectorAll('a').forEach(a=>a.addEventListener('click',()=>{if(mobile.matches)setOpen(false);}));
    document.addEventListener('keydown',e=>{if(e.key==='Escape'&&mobile.matches&&nav.classList.contains('gl-nav-open')){setOpen(false);toggle.focus();}});
    const content=layout.querySelector('.gl-dashboard-views');
    if(content){
      const screens=[...content.querySelectorAll(':scope > .gl-screen')];
      const screenIds=new Set(screens.map(screen=>screen.id));
      const route=hash=>hash==='#activity-prices'?'gl-activities':hash.slice(1);
      const showScreen=(scroll=false)=>{
        const requested=route(location.hash);
        const current=screenIds.has(requested)?requested:'gl-dashboard';
        screens.forEach(screen=>{screen.hidden=screen.id!==current;});
        content.classList.add('gl-views-ready');
        nav.querySelectorAll('[data-gl-nav]').forEach(a=>{
          const active=a.dataset.glNav===current;
          a.classList.toggle('gl-active',active);
          if(active)a.setAttribute('aria-current','page');else a.removeAttribute('aria-current');
        });
        const link=nav.querySelector('[aria-current="page"]');
        if(link)document.title=link.textContent.trim()+' | Green Leaf Grand';
        if(scroll)window.scrollTo(0,0);
      };
      layout.addEventListener('click',e=>{
        const link=e.target.closest('a[href^="#"]');
        if(!link||e.defaultPrevented||e.button!==0||e.ctrlKey||e.metaKey||e.altKey||e.shiftKey||!screenIds.has(route(link.hash)))return;
        e.preventDefault();
        if(location.hash!==link.hash)history.pushState(null,'',link.hash);
        showScreen(true);
        if(nav.contains(link)&&mobile.matches)toggle.focus({preventScroll:true});
      });
      window.addEventListener('hashchange',()=>showScreen(true));
      window.addEventListener('popstate',()=>showScreen(true));
      showScreen();
      if(location.hash)window.addEventListener('load',()=>window.scrollTo(0,0),{once:true});
    }
  }
  document.querySelectorAll('.gl-admin-content > .panel,.gl-admin-content > .gl-screen > .panel,.gl-searchable').forEach((panel,index)=>{
    const tables=[...panel.querySelectorAll('table')].filter(t=>!t.closest('tr'));
    const forms=[...panel.querySelectorAll(':scope > .grid > form')];
    const items=[];
    tables.forEach(t=>[...t.rows].forEach(row=>{if(!row.querySelector('th'))items.push(row);}));
    items.push(...forms);
    if(!items.length)return;
    const wrap=document.createElement('div');wrap.className='gl-local-search';
    const label=document.createElement('label'); const field=document.createElement('input');
    field.type='search';field.id='gl-filter-'+index;field.placeholder='Search this section…';field.autocomplete='off';
    label.htmlFor=field.id;label.textContent='Search '+(panel.querySelector('h2,h3')?.textContent.trim()||'records');
    const output=document.createElement('small');output.setAttribute('aria-live','polite');
    wrap.append(label,field,output);
    const heading=panel.querySelector('h2,h3');
    if(heading){const parent=heading.closest('.gl-overview-head');(parent||heading).after(wrap);}else panel.prepend(wrap);
    function filter(){
      const words=field.value.toLocaleLowerCase().trim().split(/\s+/).filter(Boolean);let count=0;
      items.forEach(item=>{
        const content=(item.textContent+' '+[...item.querySelectorAll('input,select')].filter(x=>x.type!=='hidden'&&x.type!=='password').map(x=>x.value).join(' ')).toLocaleLowerCase();
        const match=words.every(w=>content.includes(w));item.hidden=!match;if(match)count++;
      });
      output.textContent=words.length?`${count} of ${items.length} visible records`:'';
    }
    field.addEventListener('input',filter);
  });
})();
