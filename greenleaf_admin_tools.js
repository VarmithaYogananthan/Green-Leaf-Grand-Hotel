(() => {
  const toggle = document.getElementById('gl-nav-toggle'), nav=document.getElementById('gl-admin-nav');
  if(toggle&&nav){
    const layout=nav.closest('.gl-admin-layout'), mobile=window.matchMedia('(max-width:900px)');
    const setOpen=open=>{nav.classList.toggle('gl-nav-open',open);toggle.setAttribute('aria-expanded',String(open));};
    const sync=()=>toggle.setAttribute('aria-expanded',String(mobile.matches?nav.classList.contains('gl-nav-open'):!layout.classList.contains('gl-nav-collapsed')));
    sync();mobile.addEventListener('change',sync);
    toggle.addEventListener('click',()=>{if(mobile.matches)setOpen(!nav.classList.contains('gl-nav-open'));else{layout.classList.toggle('gl-nav-collapsed');sync();}});
    nav.querySelectorAll('a').forEach(a=>a.addEventListener('click',()=>{if(mobile.matches)setOpen(false);}));
    document.addEventListener('keydown',e=>{if(e.key==='Escape'&&mobile.matches)setOpen(false);});
    const highlight=()=>nav.querySelectorAll('a[href^="#"]').forEach(a=>a.classList.toggle('gl-active',a.hash===(location.hash||'#gl-dashboard')));
    window.addEventListener('hashchange',highlight);highlight();
  }
  document.querySelectorAll('.gl-admin-content > .panel,.gl-admin-content > section.panel,.gl-searchable').forEach((panel,index)=>{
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
