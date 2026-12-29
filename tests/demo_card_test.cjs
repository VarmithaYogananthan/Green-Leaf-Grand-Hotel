// Verify manual entry, formatting, expiry, sandbox-only validation and no raw POST fields.
const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
const path=require('node:path');
const root=path.join(__dirname,'..');
function el(props={}){
    return {value:'',dataset:{},disabled:false,hidden:false,textContent:'',events:{},...props,
        addEventListener(k,fn){(this.events[k]??=[]).push(fn);},
        fire(k,e={}){for(const fn of this.events[k]??[])fn(e);},
        setCustomValidity(s){this.error=s;},setSelectionRange(){}};
}
const holder=el(),number=el(),expiry=el(),cvv=el(),token=el(),sample=el(),status=el();
const visa='4916 2175 0161 1292',mc='5307 7321 2553 1191';
const methods={
    visa:{value:'visa',dataset:{demoCardNumbers:visa}},
    mastercard:{value:'mastercard',dataset:{demoCardNumbers:mc}},
    credit:{value:'credit',dataset:{demoCardNumbers:visa+'|'+mc}},
    debit:{value:'debit',dataset:{demoCardNumbers:visa+'|'+mc}},
    bank:{value:'bank',dataset:{}},online:{value:'online',dataset:{}}
};
let chosen=methods.visa;
const form=el({querySelector:()=>chosen,reportValidity(){this.reported=true;}});
const panel=el({closest:()=>form});
const map={'gl-card-preview':panel,'gl-cardholder':holder,'gl-cardnumber':number,'gl-cardexpiry':expiry,'gl-cardcvv':cvv,'gl-demo-card-check':token,'gl-demo-number':sample,'gl-card-status':status};
const document={getElementById:id=>map[id]},window=el();
vm.runInNewContext(fs.readFileSync(path.join(root,'assets/demo-card.js'),'utf8'),{document,window});
assert.equal(panel.hidden,false);assert.equal(token.value,'');
for(const field of [holder,number,expiry,cvv])assert.equal(field.value,'','manual fields start empty');
let blocked=false;form.fire('submit',{submitter:{value:'success'},preventDefault(){blocked=true;}});assert.equal(blocked,true);assert.equal(form.reported,true);
const enter=(card,name='Test Customer',date='1235',code='123')=>{
    holder.value=name;holder.fire('input');
    number.value=card.replace(/ /g,'');number.fire('input');
    expiry.value=date;expiry.fire('input');
    cvv.value=code;cvv.fire('input');
};
enter(visa);assert.equal(number.value,visa);assert.equal(expiry.value,'12/35');assert.equal(token.value,'demo:visa');assert.equal(status.dataset.ready,'true');
number.value='0000000000000000';number.fire('input');assert.equal(token.value,'');assert.ok(number.error);
enter(mc);assert.equal(token.value,'','Visa selection rejects Mastercard number');
enter(visa,'Test Person','1399');assert.equal(token.value,'','invalid month rejected');
enter(visa,'Test Person','0120');assert.equal(token.value,'','expired card rejected');
enter(visa,'Test Person','1235','12');assert.equal(token.value,'','short CVV rejected');
enter(visa,'123','1235','123');assert.equal(token.value,'','invalid name rejected');
enter(visa,'Example Guest','1235','987');assert.equal(token.value,'demo:visa');
for(const key of ['mastercard','credit','debit']){
    chosen=methods[key];form.fire('change');
    assert.equal(token.value,'');assert.equal(number.value,'');assert.equal(holder.value,'');assert.equal(expiry.value,'');assert.equal(cvv.value,'');
    assert.equal(sample.textContent,chosen.dataset.demoCardNumbers.split('|').join(' or '));
    enter(mc);assert.equal(token.value,'demo:'+key);
    if(key==='mastercard'){enter(visa);assert.equal(token.value,'');}
    else{enter(visa);assert.equal(token.value,'demo:'+key);}
}
for(const key of ['bank','online']){
    chosen=methods[key];form.fire('change');assert.equal(panel.hidden,true);assert.equal(token.disabled,true);assert.equal(number.disabled,true);assert.equal(token.value,'');assert.equal(number.value,'');
}
chosen=methods.visa;form.fire('change');assert.equal(panel.hidden,false);assert.equal(token.value,'');assert.equal(number.value,'');
blocked=false;form.fire('submit',{submitter:{value:'declined'},preventDefault(){blocked=true;}});assert.equal(blocked,false,'test decline does not collect payment');
const html=fs.readFileSync(path.join(root,'greenleaf_card_preview.php'),'utf8');
const rawInputs=[...html.matchAll(/<input\b[^>]*\bdata-demo-field\b[^>]*>/g)].map(m=>m[0]);
assert.equal(rawInputs.length,4);for(const input of rawInputs){assert.ok(!/\sname\s*=/.test(input),'raw test data never submitted');assert.ok(!/\svalue\s*=/.test(input),'nothing prefilled');}
assert.match(html,/id="gl-cardcvv" type="password"/);
assert.ok(!html.includes('Fill test details'));
console.log('Manual card entry, formatting, network matching, expiry and CVV validation, private inputs and online/bank switching passed.');
