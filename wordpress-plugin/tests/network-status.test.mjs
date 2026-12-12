import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import test from 'node:test';
import vm from 'node:vm';

const asset = name => readFileSync(new URL('../modulo-iscrizioni/assets/'+name, import.meta.url), 'utf8');
const balance = asset('public-balance.js');
const management = asset('portal-management.js');
const balanceRequest = balance.slice(balance.indexOf('async function fetchWithTimeout'), balance.indexOf('// ─── STATO APPLICAZIONE'));
const managementRequest = management.slice(management.indexOf('async function managementResponse'), management.indexOf('function initGroupAttendance'));

for (const [page, source, call] of [
  ['saldo',balanceRequest,'gasPost({})'], ['gestione',managementRequest,'managementResponse("/")']
]) {
  test(page+' traduce errore di rete, lettura interrotta e risposta HTML', async () => {
    const disconnected = async () => { throw new TypeError('Failed to fetch'); };
    for (const fetch of [disconnected, async () => ({text:disconnected,json:disconnected}), async () => new Response('<html>Errore</html>')]) {
      const context = {fetch, AbortController, setTimeout, clearTimeout, GAS_ENDPOINT:'/saldo', FETCH_TIMEOUT_MS:1000, MIBalance:{nonce:'test'}};
      await assert.rejects(vm.runInNewContext(source+'\n'+call,context), /Connessione interrotta|[Rr]isposta non (valida|leggibile)/);
    }
  });
}

test('annullamento riuscito con istruzioni contabili e successivo errore',async()=>{
  const classes = new Set();
  const status = {classList:{toggle(name,on){if(on)classes.add(name);else classes.delete(name);}}};
  let handler;
  const button = {dataset:{cancel:'1'},matches:()=>false,closest:()=>null,hasAttribute:()=>false};
  const message = 'Prenotazione annullata. Controlla Pagamenti per eventuali rimborsi da registrare.';
  let fail = false;
  const context = {status, content:{addEventListener(_,fn){handler=fn;}}, busy:false, pending:null, dirty:false, order:'ABC',
    ask:async()=>true, detail:async()=>{}, request:async()=>{if(fail)throw new Error('Sessione scaduta.');return {message};}};
  const start = management.indexOf("content.addEventListener('click',async e=>{const b=e.target.closest('button,.mi-participant-row");
  assert.ok(start>0);
  vm.runInNewContext(management.slice(management.indexOf('const say='),management.indexOf('const attendanceRetries'))+management.slice(start,management.indexOf('\n',start)),context);
  const click = ()=>handler({target:{closest:()=>button}});
  await click();
  assert.equal(status.textContent,message);
  assert.deepEqual([...classes],['mi-management-status--success']);
  fail=true;
  await click();
  assert.equal(status.textContent,'Sessione scaduta.');
  assert.deepEqual([...classes],['mi-management-status--error']);
});
