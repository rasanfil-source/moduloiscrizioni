import test from 'node:test';
import assert from 'node:assert/strict';
import vm from 'node:vm';
import { readFileSync } from 'node:fs';

const asset = name => readFileSync(new URL('../modulo-iscrizioni/assets/'+name+'.js', import.meta.url),'utf8');

test('Sessione scaduta distinta dai permessi, nessuna navigazione automatica', async () => {
  const script = asset('portal');
  let notice, destination, consent = false;
  const location = { href:'https://example.test/?mi_portal=1#draft', assign(url){destination=url;} };
  const document = {
    querySelector:()=>notice, body:{append(el){notice=el;}},
    createElement:()=>({dataset:{},setAttribute(){},addEventListener(key,fn){this[key]=fn;},
      append(...children){this.children=children;},remove(){notice=null;}})
  };
  const handle = vm.runInNewContext(script.slice(script.lastIndexOf('function miPortalSession('))+'\nmiPortalSession',
    {document, location, window:{MIDialog:{confirm:async()=>consent}}, URL});
  const expired = {success:false,data:{code:'mi_session_expired'}};
  assert.equal(handle({status:403},{success:false,data:{message:'Accesso negato'}}),false);
  assert.equal(handle({status:500},expired),false);
  assert.equal(notice,undefined);
  assert.equal(handle({status:401},expired),true);
  const first = notice;
  assert.equal(handle({status:403},expired),true);
  assert.equal(notice,first);
  const [message,open,reload,close] = notice.children;
  assert.match(message.textContent,/storico/);
  assert.equal(open.target,'_blank');
  assert.equal(open.href,location.href);
  await reload.click();
  assert.equal(destination,undefined);
  consent=true;
  await reload.click();
  assert.equal(destination,'https://example.test/?mi_portal=1');
  close.click();
  assert.equal(notice,null);
  assert.equal(handle({status:403},-1),true);
});

test('Il ritorno alla pagina delle comunicazioni ripristina i pulsanti senza ripetere invii', () => {
  const button = {textContent:'Invia prova',disabled:false};
  const form = {classList:{contains:()=>true},querySelectorAll:()=>[button],addEventListener(k,f){this[k]=f;}};
  const window = {addEventListener(k,f){this[k]=f;}};
  const document = {querySelectorAll:s=>s.includes('.mi-communication-test')?[form]:[]};
  const script=asset('portal-communications');
  vm.runInNewContext(script.slice(0,script.indexOf("  document.querySelectorAll('[data-mi-email-progress]"))+'})();',{window,document});
  form.submit({});
  assert.equal(button.disabled,true);
  window.pageshow();
  assert.deepEqual(button,{textContent:'Invia prova',disabled:false});
});
