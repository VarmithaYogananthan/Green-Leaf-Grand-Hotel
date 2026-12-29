// Tests the real demo-card JS without a payment provider or real card credentials.
const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
const path=require('node:path');
const root=path.join(__dirname,'..');
function el(props={}){
    return {value:'',dataset:{},disabled:false,hidden:false,textContent:'',events:{},...props,
        addEventListener(k,fn){(this.events[k]??=[]).push(fn);},
        fire(k,e={}){for(const fn of this.events[k]??[])fn(e);},
        setCustomValidity(s){this.error=s;}};
}
const holder=el(),number=el(),expiry=el(),cvv=el(),token=el(),sample=el(),status=el(),fill=el({disabled:true});
const methods={
    visa:{value:'visa',dataset:{demoCardNumber:'0000 0000 0000 4242'}},
    mastercard:{value:'mastercard',dataset:{demoCardNumber:'0000 0000 0000 5555'}},
    credit:{value:'credit',dataset:{demoCardNumber:'0000 0000 0000 1234'}},
    debit:{value:'debit',dataset:{demoCardNumber:'0000 0000 0000 5678'}},
    bank:{value:'bank',dataset:{}},online:{value:'online',dataset:{}}
};
let chosen=methods.visa;
const form=el({querySelector:()=>chosen,reportValidity(){this.reported=true;}});
const panel=el({closest:()=>form});
const map={'gl-card-preview':panel,'gl-cardholder':holder,'gl-cardnumber':number,'gl-cardexpiry':expiry,'gl-cardcvv':cvv,'gl-demo-card-check':token,'gl-demo-number':sample,'gl-card-status':status,'gl-demo-fill':fill};
const document={getElementById:id=>map[id]},window=el();
vm.runInNewContext(fs.readFileSync(path.join(root,'assets/demo-card.js'),'utf8'),{document,window});
assert.equal(panel.hidden,false);assert.equal(token.value,'');assert.equal(fill.disabled,false);
let blocked=false;form.fire('submit',{submitter:{value:'success'},preventDefault(){blocked=true;}});assert.equal(blocked,true);assert.equal(form.reported,true);
holder.value='DEMO GUEST';number.value='0000000000004242';expiry.value='12/35';cvv.value='000';number.fire('input');
assert.equal(token.value,'demo:visa');assert.equal(status.dataset.ready,'true');
number.value='0000 0000 0000 0000';number.fire('input');assert.equal(token.value,'');assert.ok(number.error);
fill.fire('click');assert.equal(number.value,methods.visa.dataset.demoCardNumber);assert.equal(token.value,'demo:visa');
for(const key of ['mastercard','credit','debit']){
    chosen=methods[key];form.fire('change');assert.equal(token.value,'');assert.equal(number.value,'');assert.equal(sample.textContent,chosen.dataset.demoCardNumber);
    fill.fire('click');assert.equal(token.value,'demo:'+key);assert.equal(cvv.value,'000');
}
for(const key of ['bank','online']){
    chosen=methods[key];form.fire('change');assert.equal(panel.hidden,true);assert.equal(token.disabled,true);assert.equal(number.disabled,true);assert.equal(token.value,'');
}
chosen=methods.visa;form.fire('change');assert.equal(panel.hidden,false);assert.equal(token.value,'');assert.equal(number.value,'');
blocked=false;form.fire('submit',{submitter:{value:'declined'},preventDefault(){blocked=true;}});assert.equal(blocked,false,'test decline does not collect payment');
const html=fs.readFileSync(path.join(root,'greenleaf_card_preview.php'),'utf8');
const rawInputs=[...html.matchAll(/<input\b[^>]*\bdata-demo-field\b[^>]*>/g)].map(m=>m[0]);
assert.equal(rawInputs.length,4);for(const input of rawInputs)assert.ok(!/\sname\s*=/.test(input),'raw test data never submitted');
console.log('Demo card fields, all four types, safe marker, online/bank switching, decline, and private form fields passed.');
