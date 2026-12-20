import test from 'node:test';
import assert from 'node:assert/strict';
import vm from 'node:vm';
import fs from 'node:fs';
import {webcrypto} from 'node:crypto';

const read = file => fs.readFileSync(new URL('../modulo-iscrizioni/assets/'+file,import.meta.url),'utf8');

test('Push: cambio operatore, scadenza, chiavi, riattivazione e memoria indisponibile',async()=>{
  const values = new Map(), posts = [];
  let endpoint='mock1', revision='0', publicKey='AQ', key=1, active=true, fail=false;
  const subscription = {
    get options(){return {applicationServerKey:Uint8Array.of(key).buffer};},
    toJSON:()=>({endpoint}),get endpoint(){return endpoint;},unsubscribe:async()=>{active=false;}
  };
  const registration={active:{state:'activated'},pushManager:{
    getSubscription:async()=>active?subscription:null,
    subscribe:async options=>{key=options.applicationServerKey[0];active=true;return subscription;}
  }};
  async function open(user,blocked=false){
    let click, idle=false;
    const button={setAttribute(k,v){this[k]=v;},getAttribute(k){return this[k];},addEventListener(k,f){click=f;}};
    const root={dataset:{user,revision,publicKey},querySelector:s=>s.includes('toggle')?button:null};
    const Notification={permission:'granted'};
    vm.runInNewContext(read('portal-push.js'),{
      document:{querySelector:()=>root,readyState:'complete'},crypto:webcrypto,TextEncoder,atob,URLSearchParams,Notification,
      window:{Notification,isSecureContext:true,PushManager:{},requestIdleCallback:f=>{idle=true;f();},setTimeout(){}},
      navigator:{serviceWorker:{register:async()=>registration}},
      localStorage:blocked?null:{getItem:k=>values.get(k),setItem:(k,v)=>values.set(k,v),removeItem:k=>values.delete(k)},
      fetch:async(_,opts)=>{posts.push(user+opts.body.get('operation'));return {ok:!fail,json:async()=>({success:!fail})};}
    });
    for(let i=0;i<100 && button.disabled;i++) await new Promise(r=>setTimeout(r,2));
    assert.equal(button.disabled,false);
    return {idle,click};
  }
  await open('A');
  assert.equal((await open('A')).idle,true);
  assert.equal((await open('B')).idle,false);
  await open('A');
  assert.deepEqual(posts,['Asubscribe','Bsubscribe','Asubscribe']);
  endpoint='mock2';await open('A');
  revision='1';await open('A');
  publicKey='Ag';const page=await open('A');
  assert.equal(key,2);assert.equal(posts.length,6);
  await page.click();await page.click();
  assert.deepEqual(posts.slice(-2),['Aunsubscribe','Asubscribe']);
  await open('A',true);
  fail=true;await open('B');fail=false;await open('B');
  assert.equal(posts.length,11);
  const k=[...values.keys()].find(k=>k.endsWith(':verified'));
  values.set(k,JSON.stringify({...JSON.parse(values.get(k)),time:1}));
  await open('B');assert.equal(posts.length,12);
  assert.ok(!values.get(k).includes(endpoint));
});
