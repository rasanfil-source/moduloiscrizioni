import test from 'node:test';
import assert from 'node:assert/strict';
import vm from 'node:vm';
import {readFileSync} from 'node:fs';
const source=readFileSync(new URL('../src/CronWordPress.gs',import.meta.url),'utf8');
test('attivatore esterno installa un solo trigger temporale ogni cinque minuti',()=>{
 let installed=false,created=0;
 const builder={timeBased(){return this;},everyMinutes(value){assert.equal(value,5);return this;},create(){created++;installed=true;}};
 const ctx=vm.createContext({ScriptApp:{getProjectTriggers:()=>installed?[{getHandlerFunction:()=> 'avviaCronWordPress'}]:[],newTrigger(name){assert.equal(name,'avviaCronWordPress');return builder;}}});
 vm.runInContext(source,ctx);
 assert.equal(ctx.attivaCronWordPress().creato,true);
 assert.equal(ctx.attivaCronWordPress().creato,false);
 assert.equal(created,1);
});
test('cron bounds fetch time and maintains receipts on success, HTTP error and timeout',()=>{
 for(const failure of ['', 'http', 'timeout']){
  let maintained=0;
  const ctx=vm.createContext({console,PropertiesService:{getScriptProperties:()=>({getProperty:()=> 'https://example.org/wp-json/modulo-iscrizioni/v1/workspace/commands'})},manutenzioneRicevuteEmail:()=>{maintained++;},UrlFetchApp:{fetch(url,options){assert.equal(options.timeoutSeconds,30);if(failure==='timeout')throw new Error('Timed out');return {getResponseCode:()=>failure==='http'?503:200};}}});
  vm.runInContext(source,ctx);
  if(failure)assert.throws(()=>ctx.avviaCronWordPress(),failure==='timeout'?/Timed out/:/HTTP 503/);else assert.equal(ctx.avviaCronWordPress().ok,true);
  assert.equal(maintained,1);
 }
});
test('cron usa solo il sito configurato e segnala errori HTTP',()=>{
 let endpoint='https://example.org/wp-json/modulo-iscrizioni/v1/workspace/commands',status=200;
 const ctx=vm.createContext({PropertiesService:{getScriptProperties:()=>({getProperty:()=>endpoint})},UrlFetchApp:{fetch(url,options){assert.equal(url,'https://example.org/wp-cron.php');assert.equal(options.followRedirects,true);return {getResponseCode:()=>status};}}});vm.runInContext(source,ctx);
 assert.equal(ctx.avviaCronWordPress().ok,true);status=503;assert.throws(()=>ctx.avviaCronWordPress(),/HTTP 503/);
 endpoint='https://example.org/unrelated';assert.throws(()=>ctx.avviaCronWordPress(),/non valido/);
});

test('cron segue il redirect canonico e verifica lo stato finale',()=>{
 let finalStatus=200;
 const ctx=vm.createContext({PropertiesService:{getScriptProperties:()=>({getProperty:()=> 'https://example.org/wp-json/modulo-iscrizioni/v1/workspace/commands'})},UrlFetchApp:{fetch(url,options){return {getResponseCode:()=>options.followRedirects?finalStatus:301};}}});
 vm.runInContext(source,ctx);
 assert.equal(ctx.avviaCronWordPress().http_status,200);
 finalStatus=503;assert.throws(()=>ctx.avviaCronWordPress(),/HTTP 503/);
});
