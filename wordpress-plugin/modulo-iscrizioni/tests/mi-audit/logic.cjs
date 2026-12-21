const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
const test=require('node:test');
const src=fs.readFileSync('assets/portal-management.js','utf8');
const balance=fs.readFileSync('assets/public-balance.js','utf8');
function part(text,start,end){
  const a=text.indexOf(start),b=text.indexOf(end,a+1);
  assert(a>=0 && b>a,start);
  return text.slice(a,b);
}
function setup(code,context={}){
  vm.runInNewContext(code,context);
  return context;
}
test('camera propria, capienza, obbligo e cambio tipologia',()=>{
  const type={value:'S',options:[{}],addEventListener(_,fn){this.update=fn}};
  const room={options:[],add(o){this.options.push(o)},replaceChildren(o){this.value='';this.options=[o]}};
  const form={elements:{namedItem:n=>n==='room'?room:type}};
  const booking={room_required:true,accommodations:[
    {code:'S1',available:0,compatible_types:['S']},
    {code:'D1',available:0,compatible_types:['D']},
    {code:'D2',available:1,compatible_types:['D']}]};
  const ctx=setup(part(src,'  function bindRooms','  function notifyPayment'),{Option:class{constructor(text,value){Object.assign(this,{text,value})}}});
  ctx.bindRooms(form,booking,{room:'S1'});
  assert.equal(type.required,true);assert.equal(type.options[0].disabled,true);
  assert.equal(room.value,'S1');assert.equal(room.options.length,3);
  type.value='D';type.update();assert.equal(room.value,'');
  assert.equal(room.options[2].disabled,true);assert.equal(room.options[3].disabled,false);
  room.value='D2';type.update();assert.equal(room.value,'D2');
  type.value='';type.update();assert.equal(room.disabled,true);assert.equal(room.value,'');
});
test('ripartizione esatta in centesimi',()=>{
  const ctx=setup(part(src,'  function managementCents','  function participantTable')+part(src,'    function checkShares','    content.addEventListener'));
  const fields=[{value:'1.000,01'},{value:'2,00'}];
  const editor={dataset:{total:100201},querySelectorAll:()=>fields,querySelector:()=>({})};
  const form={querySelector:()=>editor};
  assert(ctx.checkShares(form));
  for(const s of ['1,99','2,01','','2,0000','-1']){fields[1].value=s;assert(!ctx.checkShares(form));}
});
test('rifiuto definitivo consuma il tentativo e ripristina la selezione',async()=>{
  let recovery;
  const ctx=setup(part(src,'    async function mutate','    content.addEventListener'),{
    pending:{operation:'change_accommodation'},root:{querySelectorAll:()=>[]},select:{},busy:false,dirty:true,dirtyForm:{},
    say(){},request:async()=>({saved:false,rejected:true,message:'conflitto'}),summary:async draft=>{recovery=draft;}
  });
  const payload={type:'S',number:'1'};
  await ctx.mutate('change_accommodation',payload);
  assert.equal(ctx.pending,null);assert.equal(recovery.data,payload);assert.equal(ctx.busy,false);
  assert.match(src,/invalidate\(\);mutate\('change_accommodation'/);
});
test('errore ordinario e conflitto di versione',async()=>{
  let conflict=false,reloads=0;
  const ctx=setup(part(src,'    async function mutate','    content.addEventListener'),{
    pending:null,booking:{version:'v'},requestId:()=>1,root:{querySelectorAll:()=>[]},select:{},busy:false,dirty:true,
    say(){},request:async()=>({saved:false,rejected:true,conflict}),recoverConflict:async()=>reloads++
  });
  await ctx.mutate('participant',{});assert.equal(reloads,0);assert(ctx.dirty);
  conflict=true;await ctx.mutate('participant',{});assert.equal(reloads,1);
});
test('saldo, doppio clic e ripetizione dopo risposta persa',async()=>{
  const requests=[],control={disabled:false},noop=()=>{};
  const ctx=setup(part(balance,'async function confermaEInvia','function resetAll'),{
    FETCH_TIMEOUT_EMAIL_MS:35000,_calcInProgress:false,lastCalcResult:null,_pendingBalanceSave:null,_livePreviewRevision:1,lockedBalanceControls:null,
    persone:[{loaded:true,model:{},row:1}],MIBalance:{methods:[]},document:{querySelectorAll:()=>[control],getElementById:()=>({})},
    getValidatedEmail:()=>'',setCalcButtons:noop,cancelLivePreview:noop,getTransfer:()=>({}),setGlobalStatus:noop,
    showAmounts:noop,escapeHtml:String,formatEuro:String,showConfirmModal:async()=>true,crypto:require('node:crypto'),
    applyConfirmedModels:noop,renderLoadedSummary:noop,setBookingStatus:noop,clearCalcButtonsHideTimer:noop,
    _calcButtonsHideTimer:null,setTimeout:noop,hideRecalcBanner:noop,emailSection:{style:{}},btnPay:{},actionSection:{style:{}},
    CAN_PAY_CARD:false,LABELS:{},updatePaymentMethods:noop,
    gasPost:async req=>{
      requests.push(req);
      if(requests.length===2)throw Error('timeout');
      return {success:true,people:[],balance:1,fingerprint:'x'};
    }
  });
  await Promise.all([ctx.confermaEInvia(),ctx.confermaEInvia()]);
  assert.equal(requests.length,2);assert(control.disabled);
  await ctx.confermaEInvia();await ctx.confermaEInvia();
  assert.equal(requests.length,3);assert.equal(requests[1].requestId,requests[2].requestId);
  assert(ctx.lastCalcResult);assert(!control.disabled);
});
test('cache del portale con 300 persone, rifiuto delle risposte tardive',async()=>{
  const portal=fs.readFileSync('assets/portal.js','utf8');
  const {miPanelCache}=setup(part(portal,'function miPanelCache','function bindPanelInvalidation'),{AbortController,DOMException,setTimeout,clearTimeout});
  let release;
  const people=Array.from({length:300},(_,i)=>({id:i+1}));
  const cache=miPanelCache(key=>key==='late'?new Promise(resolve=>release=resolve):people);
  await cache.get('evento');
  assert.equal(cache.peek('evento').length,300);
  const old=cache.get('late');
  await Promise.resolve();
  cache.clear();release(people);
  await assert.rejects(old,{name:'AbortError'});
  assert.equal(cache.peek('evento'),null);
  assert.equal(cache.peek('late'),null);
});
test('movimenti della stessa iscrizione, precedenza alla risposta più recente',async()=>{
  let refresh,shown;
  const responses=[],view={open:true};
  const ctx=setup(fs.readFileSync('src/management/management-payments.js','utf8'),{
    order:'X',booking:{registration_id:3,version:'v1'},currentPerson:2,generation:1,
    root:{isConnected:true,addEventListener:(_,callback)=>refresh=callback},
    content:{querySelector:key=>key==='[data-booking-overview]'?view:null,prepend(){}},
    document:{createElement:()=>({dataset:{}})},
    renderEconomics:(b,p)=>{shown=[b.paid_cents,p.number]},
    request:()=>new Promise(resolve=>responses.push(resolve))
  });
  await refresh({detail:5});assert.equal(responses.length,0);
  const a=refresh({detail:3}),b=refresh({detail:3});
  const result={registration_id:3,participants:[{number:1},{number:2}],version:'v2'};
  responses[1]({...result,paid_cents:800});await b;
  responses[0]({...result,paid_cents:1200});await a;
  assert.deepEqual(shown,[800,2]);assert.equal(ctx.booking.version,'v1');assert(view.open);
  const c=refresh({detail:3});ctx.generation++;responses[2]({...result,paid_cents:100});await c;
  assert.deepEqual(shown,[800,2]);
});
test('timeout durante la lettura del corpo HTTP e interruzione esplicita',async()=>{
  const {fetchWithTimeout}=setup(part(balance,'async function fetchWithTimeout','async function gasPost'),{
    AbortController,setTimeout,clearTimeout,fetch:async(url,{signal})=>({
      text:()=>new Promise((resolve,reject)=>{
        if(signal.aborted)reject(signal.reason);
        else signal.addEventListener('abort',()=>reject(signal.reason));
      })
    })
  });
  await assert.rejects(fetchWithTimeout('/',{},5),{name:'TimeoutError'});
  const ac=new AbortController();ac.abort();
  await assert.rejects(fetchWithTimeout('/',{signal:ac.signal},100),{name:'AbortError'});
});
test('cache del portale invalidata da salvataggio, ripristino e cambio scheda',()=>{
  const portal=fs.readFileSync('assets/portal.js','utf8');
  const document=new EventTarget(),window=new EventTarget();
  const {bindPanelInvalidation}=setup(part(portal,'function bindPanelInvalidation',"document.addEventListener('DOMContentLoaded'"),{document,window});
  let clears=0;bindPanelInvalidation({clear:()=>clears++});
  document.dispatchEvent(new Event('mi:operational-saved'));
  window.dispatchEvent(Object.assign(new Event('pageshow'),{persisted:true}));
  document.hidden=true;document.dispatchEvent(new Event('visibilitychange'));
  assert.equal(clears,3);
});
