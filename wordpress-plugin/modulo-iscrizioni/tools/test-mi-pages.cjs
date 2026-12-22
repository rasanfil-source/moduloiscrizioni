'use strict';
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const test = require('node:test');
const {compose,run} = require('./build-mi-pages.cjs');
const base = path.resolve(__dirname,'..');
function sandbox(page, min) {
  const events = {}, ids = new Map(), noop = () => {};
  const obj = () => ({
    style:{setProperty:noop},dataset:{},classList:{add:noop,remove:noop,toggle:noop,contains:()=>false},
    setAttribute:noop,removeAttribute:noop,focus:noop,append:noop,appendChild:noop,value:'',
    addEventListener:noop,querySelector:obj,querySelectorAll:()=>[]
  });
  const doc = {body:obj(),documentElement:obj(),readyState:'loading',
    getElementById(id) {
      if (page === "portal") return null;
      if(!ids.has(id)) ids.set(id,{...obj(),content:{cloneNode:obj}});
      return ids.get(id);
    },
    querySelector:()=>null,querySelectorAll:()=>[],createComment:obj,createElement:obj,
    addEventListener:(key,fn)=>(events[key]??=[]).push(fn)
  };
  const ctx=vm.createContext({
    document:doc,console,URL,URLSearchParams,AbortController,DOMException,setTimeout,clearTimeout,
    MutationObserver:class {observe(){}},matchMedia:()=>({matches:false}),
    addEventListener:doc.addEventListener,location:new URL('https://example.invalid/'),
    MIBalance:{endpoint:'/offline',nonce:'test',methods:[]},crypto:{randomUUID:()=> 'synthetic-id'}
  });
  ctx.window=ctx;
  const file=path.join(base,'assets',min?'min':'',page+'.js');
  vm.runInContext(fs.readFileSync(file,'utf8'),ctx,{filename:file});
  return {ctx,events,read:expr=>vm.runInContext(expr,ctx)};
}
test('bundle, manifest e minificati',()=>run(base,'--check-assets'));
test('include mancanti, doppi, ciclici, orfani, percorsi e sintassi',t=>{
  const dir=fs.mkdtempSync(path.join(os.tmpdir(),'mi-pages-'));
  t.after(()=>fs.rmSync(dir,{recursive:true,force:true}));
  const src=path.join(dir,'src','portal');
  fs.mkdirSync(src,{recursive:true});
  const put=(name,data)=>fs.writeFileSync(path.join(src,name+'.js'),data);
  const build=()=>compose(dir,'portal');
  const include='// @include one.js\n';
  put('portal-core',include);
  assert.throws(build,/assente/);
  put('one','let n=1;\r\n');
  assert.equal(build(),'let n=1;\n');
  put('portal-core',include.repeat(2));assert.throws(build,/doppia/);
  put('portal-core','// @include portal-core.js\n');assert.throws(build,/circolare/);
  put('portal-core','// @include ../one.js\n');assert.throws(build,/Direttiva/);
  put('portal-core','void 0;\n');assert.throws(build,/escluso/);
  put('portal-core',include);put('one','let = ;\n');assert.throws(build,SyntaxError);
});
for (const min of [false,true]) {
  const label=min?'min':'src';
  test(label+' portale, bootstrap, sessione e invalidazione',async()=>{
    const {ctx,events}=sandbox('portal',min);
    for(const fn of events.DOMContentLoaded) await fn();
    assert.equal(ctx.miPortalSession({status:403},{data:{code:'denied'}}),false);
    assert.equal(ctx.miPortalSession({status:403},-1),true);
    assert.equal(ctx.miPortalSession({status:401},{data:{code:'mi_session_expired'}}),true);
    let count=0;
    const c=ctx.miPanelCache(async()=>({n:++count}),{limit:2});
    ctx.bindPanelInvalidation(c);
    assert.deepEqual(await Promise.all([c.get('a'),c.get('a')]),[{n:1},{n:1}]);
    await c.get('b');c.peek('a');await c.get('c');assert.equal(c.peek('b'),null);
    for(const name of ['mi:operational-saved','visibilitychange','pageshow']){
      ctx.document.hidden=true;
      await c.get('a');
      for(const fn of events[name]) fn({persisted:true});
      assert.equal(c.peek('a'),null);
    }
  });
  test(label+' cache, una risposta obsoleta non sovrascrive quella nuova',async()=>{
    const {ctx}=sandbox('portal',min);
    let resolve;
    const c=ctx.miPanelCache(()=>new Promise(r=>{resolve=r;}));
    const old=c.get('x');await Promise.resolve();const finish=resolve;
    c.clear();const current=c.get('x');await Promise.resolve();
    resolve('new');await current;finish('old');
    await assert.rejects(old,{name:'AbortError'});assert.equal(c.peek('x'),'new');
  });
  test(label+' saldo, prima scheda, API del template, nonce e risposta non valida',async()=>{
    const {ctx,read}=sandbox('public-balance',min);
    assert.equal(read('persone.length'),1);
    for(const f of ['resetAll','copyPopupField'])assert.equal(typeof ctx[f],'function');
    let body;
    ctx.fetch=async(url,opt)=>{body=JSON.parse(opt.body);return {text:async()=>'{"success":true}'};};
    assert.equal((await ctx.gasPost({action:'preview'})).success,true);
    assert.deepEqual(body,{action:'preview',nonce:'test'});
    ctx.fetch=async()=>({text:async()=>'<html>'});
    await assert.rejects(ctx.gasPost({}),/Risposta non valida/);
  });
  test(label+' saldo, timeout durante la lettura e annullamento esterno',async()=>{
    const {ctx}=sandbox('public-balance',min);
    ctx.fetch=async(url,{signal})=>({text:()=>new Promise((resolve,reject)=>{
      if(signal.aborted)reject(signal.reason);
      else signal.addEventListener('abort',()=>reject(signal.reason),{once:true});
    })});
    await assert.rejects(ctx.fetchWithTimeout('/',{},5),{name:'TimeoutError'});
    const ac=new AbortController();const p=ctx.fetchWithTimeout('/',{signal:ac.signal},100);
    ac.abort();await assert.rejects(p,{name:'AbortError'});
  });
  test(label+' saldo, retry con stesso payload e richiesta singola',async()=>{
    const {ctx,read}=sandbox('public-balance',min);
    read("Object.assign(persone[0],{loaded:true,row:12,model:{token:'x',version:7}})");
    const calls=[];
    let uuid=0;
    ctx.crypto.randomUUID=()=>String(++uuid);
    ctx.getValidatedEmail=()=> 'test@example.invalid';
    ctx.showConfirmModal=async()=>true;
    for(const k of ['showAmounts','setCalcButtons','renderLoadedSummary','applyConfirmedModels','updatePaymentMethods','setBookingStatus'])ctx[k]=()=>{};
    ctx.gasPost=async payload=>{
      calls.push(JSON.stringify(payload));
      if(calls.length===2)throw Error('offline');
      return {success:true,people:[],balance:0,fingerprint:'fp',emailQueued:true};
    };
    await Promise.all([ctx.confermaEInvia(),ctx.confermaEInvia()]);
    assert.equal(calls.length,2);
    assert.equal(read('_pendingBalanceSave.fingerprint'),'fp');
    ctx.resetAll();
    assert.equal(read('_pendingBalanceSave.requestId'),'1');
    await ctx.confermaEInvia();
    assert.equal(calls.length,3);assert.equal(calls[1],calls[2]);assert.equal(uuid,1);
    assert.equal(read('_pendingBalanceSave'),null);assert.equal(read('lastCalcResult.success'),true);
    read('clearCalcButtonsHideTimer()');
  });
}
test('wizard, recupero campi senza nonce, revisione, consenso o dati del file',()=>{
  const text=fs.readFileSync(path.join(base,'src/portal/wizard-restore.js'),'utf8');
  const elements=['title','mi_portal_nonce','event_edit_version','economic_change_confirmed','cover_image'].map(
    name=>({name,value:'demo',type:name==='cover_image'?'file':'text',files:[{}]}));
  const result=vm.runInNewContext(text+'\nJSON.stringify(captureWizardState())',{
    form:{elements},index:2,URLSearchParams,window:{location:{search:''}}
  });
  assert.deepEqual(JSON.parse(result),{fields:{title:[{value:'demo'}]},step:2,fileSelected:true});
});
test('wizard, date italiane e anno bisestile',()=>{
  const text=fs.readFileSync(path.join(base,'src/portal/wizard-dates.js'),'utf8');
  const api=vm.runInNewContext(text+'\n;({parseItalianDate,parseLocalDateTime,dateToLocalValue,dateToItalianValue})',{
    form:{querySelector:()=>null,querySelectorAll:()=>[]},skipPayments:true,validateWizardRelations:null
  });
  assert.equal(api.parseItalianDate('29/02/2025 12:00'),null);
  assert.equal(api.dateToLocalValue(api.parseItalianDate('29/02/2024 12:00')),'2024-02-29T12:00');
  assert.equal(api.dateToItalianValue(api.parseLocalDateTime('2024-02-29T12:00')),'29/02/2024 12:00');
});
for(const min of [false,true]){
  const label=min?'min':'src';
  test(label+' ricerca, una risposta superata non sostituisce la persona nuova',async()=>{
    const {ctx,read}=sandbox('public-balance',min);
    const card=read('persone[0].cardEl');
    let value='Rossi';card.querySelector=()=>({value});
    const answers=[],seen=[];
    ctx.setCardStatus=()=>{};
    ctx.gasPost=()=>new Promise(resolve=>answers.push(resolve));
    ctx.applyResult=(el,p,data)=>seen.push(data.row);
    const first=ctx.lookupPersona(card,0);value='Verdi';
    const second=ctx.lookupPersona(card,0);
    answers[1]({success:true,row:2});await second;
    answers[0]({success:true,row:1});await first;
    assert.deepEqual(seen,[2]);
  });
  test(label+' saldo, anteprima superata ignorata anche se il trasporto non si interrompe',async()=>{
    const {ctx}=sandbox('public-balance',min);
    let invoke,answer;
    ctx.setTimeout=fn=>{invoke=fn;return 0;};
    ctx.gasPost=()=>new Promise(resolve=>{answer=resolve;});
    const seen=[];ctx.showAmounts=r=>seen.push(r.balance);
    ctx.scheduleLivePreview([]);const first=invoke();
    const old=answer;ctx.cancelLivePreview();
    ctx.scheduleLivePreview([]);const second=invoke();
    answer({success:true,balance:2});await second;
    old({success:true,balance:1});await first;
    assert.deepEqual(seen,[2]);
  });
}
