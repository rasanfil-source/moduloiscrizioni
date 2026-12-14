import test from 'node:test';
import assert from 'node:assert/strict';
import vm from 'node:vm';
import fs from 'node:fs';
const source=name=>fs.readFileSync(new URL('../modulo-iscrizioni/assets/'+name+'.js',import.meta.url),'utf8');
function section(file,from,to){
 const js=source(file),start=js.indexOf(from),end=js.indexOf(to,start);
 assert.ok(start>=0&&end>start);
 return js.slice(start,end);
}

test('saldo: rimozione e sblocco riallineano la maschera e conservano un indirizzo manuale',()=>{
 const first={index:1,loaded:true,model:{email_masked:'a***@example.invalid'}};
 const second={index:2,loaded:true,model:{email_masked:'b***@example.invalid'}};
 const emailInput={value:'',dataset:{}},persone=[first,second];
 const noop=()=>{};
 const ctx={emailInput,persone,cancelLookup:noop,updateCardTitles:noop,resetCalcState:noop,setSearchBtnVisible:noop,setCardStatus:noop};
 vm.runInNewContext(section('public-balance','function syncRegisteredEmail','function updateCardTitles'),ctx);
 ctx.syncRegisteredEmail();
 assert.equal(emailInput.value,second.model.email_masked);
 ctx.removeCard(2);
 assert.equal(emailInput.value,first.model.email_masked);
 persone.push(second);ctx.syncRegisteredEmail();
 const card={style:{},querySelector:()=>card,querySelectorAll:()=>[],classList:{remove:noop},focus:noop};
 card.parentElement=card;ctx.unlockCard(card,2);
 assert.equal(emailInput.value,first.model.email_masked);
 emailInput.value='scelto@example.invalid';ctx.removeCard(1);
 assert.equal(emailInput.value,'scelto@example.invalid');assert.equal(emailInput.dataset.registeredMask,'');
});

test('passaggi: prevale la nuova auto capiente in entrambe le direzioni',()=>{
 const js=section('travel','if(party.length>1&&event.target','if (loadedOnce) host.dataset.travelBackupAssignments');
 for(const index of [1,0]){
   const cars=[3,4].map(seats=>({checked:true,matches:()=>true,dataset:{seats}}));
   vm.runInNewContext(js,{party:[1,2],event:{target:cars[index]},rides:{querySelectorAll:()=>cars}});
   assert.equal(cars[index].checked,true);assert.equal(cars[1-index].checked,false);
 }
});

test('rettifiche: partecipanti delle prenotazioni chiuse e solo attivi nelle aperte',()=>{
 const js=section('portal-management','const adjustmentForm=',"content.insertAdjacentHTML('beforeend',adjustmentForm)");
 for(const status of ['EXPIRED','CANCELLED','CONFIRMED','PENDING_PAYMENT']){
   const b={status,can_adjust_due:true,participants:[{id:2,status:'CANCELLED',first_name:'Anna',last_name:'Rossi'}]};
   const html=vm.runInNewContext(js+';adjustmentForm',{b,esc:s=>s});
   assert.equal(html.includes('Anna Rossi'),['CANCELLED','EXPIRED'].includes(status));
 }
});
