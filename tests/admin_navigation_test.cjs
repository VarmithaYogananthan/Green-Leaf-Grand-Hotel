// Exercise the real navigation script in an isolated DOM-shaped fixture.
// HTTP tests separately check that every PHP screen and menu link exists.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const ids = ['gl-dashboard','gl-calendar','gl-frontdesk','gl-rooms','gl-bookings','gl-reception','staff-details','gl-payroll','payment-records','gl-activities','gl-rates','gl-refunds','gl-reconciliation','gl-chargebacks','gl-notifications'];
function element(props = {}) {
  const classes = new Set(), attrs = new Map(), events = {};
  return {
    ...props, events, classList: {
      add: k=>classes.add(k), contains:k=>classes.has(k),
      toggle(k,on = !classes.has(k)){if(on)classes.add(k);else classes.delete(k);}
    },
    setAttribute(k,v){attrs.set(k,v);},getAttribute:k=>attrs.get(k),removeAttribute:k=>attrs.delete(k),
    addEventListener(k,fn){(events[k]??=[]).push(fn);},
    fire(k,e={}){for(const fn of events[k]??[])fn(e);}, focus(){this.focused=true;}
  };
}
const screens=ids.map(id=>element({id,hidden:false}));
const links=ids.map(id=>element({hash:'#'+id,dataset:{glNav:id},textContent:id}));
const content=element({querySelectorAll:()=>screens});
const toggle=element(), layout=element({querySelector:()=>content});
const nav=element({closest:()=>layout,querySelectorAll:()=>links,querySelector:()=>links.find(x=>x.getAttribute('aria-current')==='page'),contains:x=>links.includes(x)});
const location={hash:''};
const mobile=element({matches:false});
const window=element({matchMedia:()=>mobile,scrollTo:()=>{}});
const document=element({getElementById:id=>id==='gl-nav-toggle'?toggle:nav,querySelectorAll:()=>[]});
const history={pushState:(_state,_title,hash)=>location.hash=hash};
vm.runInNewContext(fs.readFileSync(require('node:path').join(__dirname,'../greenleaf_admin_tools.js'),'utf8'),{window,document,location,history});
function check(id){
  assert.deepEqual(screens.filter(e=>!e.hidden).map(e=>e.id),[id]);
  assert.deepEqual(links.filter(e=>e.getAttribute('aria-current')==='page').map(e=>e.dataset.glNav),[id]);
}
function click(id){
  const link=links.find(x=>x.dataset.glNav===id);
  let prevented=false;
  link.fire('click');
  layout.fire('click',{target:{closest:()=>link},button:0,preventDefault:()=>prevented=true});
  assert.ok(prevented);assert.equal(location.hash,'#'+id);check(id);
}
check('gl-dashboard');
for(const id of ids)click(id);
location.hash='#gl-bookings';window.fire('popstate');check('gl-bookings');
location.hash='#staff-details';window.fire('hashchange');check('staff-details');
location.hash='#activity-prices';window.fire('hashchange');check('gl-activities');
location.hash='#invalid';window.fire('hashchange');check('gl-dashboard');
mobile.matches=true;mobile.fire('change');assert.equal(toggle.getAttribute('aria-expanded'),'false');
toggle.fire('click');assert.equal(toggle.getAttribute('aria-expanded'),'true');
click('gl-payroll');assert.equal(toggle.getAttribute('aria-expanded'),'false');assert.ok(toggle.focused);
toggle.fire('click');document.fire('keydown',{key:'Escape'});assert.equal(toggle.getAttribute('aria-expanded'),'false');
console.log('Admin navigation: all 15 views isolated; active links, history, legacy links and mobile menu passed.');
