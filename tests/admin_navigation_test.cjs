// Exercise the actual navigation code in isolated DOM-shaped fixtures.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path=require('node:path');
const root=path.join(__dirname,'..');
const script=fs.readFileSync(path.join(root,'greenleaf_admin_tools.js'),'utf8');
const css=fs.readFileSync(path.join(root,'greenleaf_admin_pro.css'),'utf8');
const ids=['gl-dashboard','gl-growth','gl-calendar','gl-frontdesk','gl-rooms','gl-bookings','gl-reception','staff-details','gl-payroll','payment-records','gl-activities','gl-rates','gl-refunds','gl-reconciliation','gl-chargebacks','gl-notifications'];
function element(props = {}) {
  const classes = new Set(), attrs = new Map(), events = {};
  return {
    dataset:{}, ...props, events, classList: {
      add: k=>classes.add(k), contains:k=>classes.has(k),
      toggle(k,on = !classes.has(k)){if(on)classes.add(k);else classes.delete(k);}
    },
    setAttribute(k,v){attrs.set(k,v);},getAttribute:k=>attrs.get(k),removeAttribute:k=>attrs.delete(k),
    addEventListener(k,fn){(events[k]??=[]).push(fn);},
    fire(k,e={}){for(const fn of events[k]??[])fn(e);}, focus(){this.focused=true;}
  };
}
function fixture(initialHash='',viewIds=ids,secondary=null){
  const screens=viewIds.map(id=>element({id,hidden:false}));
  const links=(secondary?[...viewIds,secondary]:viewIds).map(id=>element({hash:'#'+id,dataset:{glNav:id},textContent:id}));
  if(secondary){const link=links.find(x=>x.dataset.glNav===secondary);link.classList.add('gl-active');link.setAttribute('aria-current','page');}
  const content=secondary?null:element({querySelectorAll:()=>screens});
  const toggle=element(), layout=element({querySelector:()=>content});
  const nav=element({closest:()=>layout,querySelectorAll:()=>links,querySelector:()=>links.find(x=>x.getAttribute('aria-current')==='page'),contains:x=>links.includes(x)});
  const location={hash:initialHash};
  const mobile=element({matches:false});
  const window=element({matchMedia:()=>mobile,scrollTo:()=>{}});
  const document=element({getElementById:id=>id==='gl-nav-toggle'?toggle:nav,querySelectorAll:()=>[]});
  const history={pushState:(_state,_title,hash)=>location.hash=hash};
  const context={window,document,location,history};
  vm.runInNewContext(script,context);
  function check(id){
    assert.deepEqual(screens.filter(e=>!e.hidden).map(e=>e.id),[id]);
    assert.deepEqual(links.filter(e=>e.getAttribute('aria-current')==='page').map(e=>e.dataset.glNav),[id]);
    assert.deepEqual(links.filter(e=>e.classList.contains('gl-active')).map(e=>e.dataset.glNav),[id]);
    assert.equal(document.title,id+' | Green Leaf Grand');
  }
  function click(id){
    const link=links.find(x=>x.dataset.glNav===id);
    let prevented=false;link.fire('click');
    layout.fire('click',{target:{closest:()=>link},button:0,preventDefault:()=>prevented=true});
    assert.ok(prevented);assert.equal(location.hash,'#'+id);check(id);
  }
  return {screens,links,toggle,nav,layout,location,mobile,window,document,context,check,click};
}
const f=fixture();f.check('gl-dashboard');
for(const id of ids){f.click(id);assert.ok(css.includes('> #'+id+':target) > .gl-admin-nav a[data-gl-nav="'+id+'"]'),'CSS-only highlight for '+id);}
f.location.hash='#gl-bookings';f.window.fire('popstate');f.check('gl-bookings');
f.location.hash='#staff-details';f.window.fire('hashchange');f.check('staff-details');
f.location.hash='#activity-prices';f.window.fire('hashchange');f.check('gl-activities');
f.location.hash='#invalid';f.window.fire('hashchange');f.check('gl-dashboard');
const frontdesk=fixture('#gl-frontdesk');frontdesk.check('gl-frontdesk');
vm.runInNewContext(script,frontdesk.context);assert.equal(frontdesk.layout.events.click.length,1,'duplicate load does not bind duplicate handlers');
const manager=fixture('#gl-rooms',['gl-dashboard','gl-calendar','gl-frontdesk','gl-rooms','gl-bookings','gl-reception']);manager.check('gl-rooms');manager.click('gl-frontdesk');
const secondary=fixture('',ids,'housekeeping');assert.deepEqual(secondary.links.filter(x=>x.getAttribute('aria-current')==='page').map(x=>x.dataset.glNav),['housekeeping']);
f.mobile.matches=true;f.mobile.fire('change');assert.equal(f.toggle.getAttribute('aria-expanded'),'false');
f.toggle.fire('click');assert.equal(f.toggle.getAttribute('aria-expanded'),'true');
f.click('gl-payroll');assert.equal(f.toggle.getAttribute('aria-expanded'),'false');assert.ok(f.toggle.focused);
f.toggle.fire('click');f.document.fire('keydown',{key:'Escape'});assert.equal(f.toggle.getAttribute('aria-expanded'),'false');
assert.ok(css.includes('#activity-prices:target) > .gl-admin-nav a[data-gl-nav="gl-activities"]'));
const shell=fs.readFileSync(path.join(root,'greenleaf_admin_shell.php'),'utf8');
assert.ok(shell.indexOf('greenleaf_admin_tools.js?v=3')<shell.indexOf('class="gl-admin-layout"'),'script loaded in shared shell before all content');
assert.ok(shell.includes("$glActive=!$glIsDashboard && $glKey===$glAdminPage;"),'server does not falsely select overview on fragment-routed dashboard');
console.log('Admin navigation: all 16 views, active classes, CSS fallback coverage, direct links, history, manager and mobile passed.');
