(() => {
const root=document.querySelector('#leafLot');
if(!root) return;
const find=s=>root.querySelector(s), vehicle=find('select'), bay=find('[name=bay]'), map=find('.deck');
let taken=new Set(JSON.parse(root.dataset.busy));
const pad=i=>String(i).padStart(2,'0');
const free=k=>Array.from({length:k==='B'?20:30},(_,i)=>k+pad(i+1)).filter(n=>!taken.has(n));
function render(){
 find('.counts').textContent=free('B').length+' / 20 bikes free  ·  '+free('P').length+' / 30 shared free';
 const prefix=vehicle.value==='bike'?'B':'P', options=free(prefix);
 if(!options.includes(bay.value)) bay.value=options[0]||'';
 const n=Number(bay.value.slice(1)), lane=bay.value?(prefix==='B'?1:3)+Math.floor((n-1)/10):0, column=(n-1)%10;
 let html='<div class="gate">↑ GATE</div><div class="hotel">GREEN LEAF  ·  RECEPTION</div>';
 for(let row=5;row>=1;row--){
   const type=row<3?'B':'P';
   html+='<div class="bays"><b>'+row+'</b>';
   for(let c=0;c<10;c++){
     const code=type+pad((row-(type==='B'?1:3))*10+c+1), busy=taken.has(code);
     html+='<button type="button" data-code="'+code+'" aria-pressed="'+(bay.value===code)+'" aria-label="'+code+(busy?' occupied':' free')+'" class="'+(busy?'busy':type===prefix?'open':'other')+'" '+(busy||type!==prefix?'disabled':'')+'>'+code+'</button>';
   }
   html+='</div><div class="road"></div>';
 }
 if(lane) html+='<svg viewBox="0 0 1100 500" preserveAspectRatio="none" aria-hidden="true"><path d="M50 500 V'+(580-lane*100)+' H'+(150+column*100)+' v-23" stroke="#ffd476" stroke-width="9" fill="none" stroke-linejoin="round"/><path fill="#ffd476" d="M'+(150+column*100)+' '+(544-lane*100)+' l-16 22 h32 Z"/></svg>';
 map.innerHTML=html;
 find('output').textContent=lane?'Gate → Lane '+lane+' → turn right → '+bay.value+' (space '+(column+1)+')':'No spaces available. Change vehicle or remove parking.';
}
map.addEventListener('click',e=>{if(e.target.dataset.code && !e.target.disabled){bay.value=e.target.dataset.code;render();find('[aria-pressed=true]').focus({preventScroll:true});}});
vehicle.onchange=render;
find('.angle').onclick=e=>{e.currentTarget.textContent=map.classList.toggle('flat')?'3D view':'Top view';};
render();
let refreshing=false;
async function refreshParking(){
 if(refreshing||document.hidden)return;
 refreshing=true;
 try{
   const response=await fetch('parking_availability.php',{cache:'no-store',credentials:'same-origin',headers:{Accept:'application/json'}});
   if(!response.ok||response.redirected)return;
   const result=await response.json();
   if(!Array.isArray(result.taken)||!result.taken.every(code=>/^(?:B(?:0[1-9]|1[0-9]|20)|P(?:0[1-9]|[12][0-9]|30))$/.test(code)))return;
   const next=new Set(result.taken);
   if(next.size!==taken.size||[...next].some(code=>!taken.has(code))){
     const selectedTaken=next.has(bay.value)&&!taken.has(bay.value);
     taken=next;render();
     find('.parking-updates').textContent=selectedTaken?'Your selected bay became occupied. Review the newly selected bay.':'Parking availability updated.';
   }else find('.parking-updates').textContent='Parking availability is up to date.';
 }catch(_){find('.parking-updates').textContent='Availability could not refresh. It will be checked again when you reserve.';}
 finally{refreshing=false;}
}
setInterval(refreshParking,15000);
document.addEventListener('visibilitychange',()=>{if(!document.hidden)refreshParking();});
})();
