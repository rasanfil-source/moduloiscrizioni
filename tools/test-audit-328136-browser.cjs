// Procedura guidata generata da PHP con dati sintetici, aperta soltanto nel browser locale.
const fs=require('fs'),http=require('http'),assert=require('node:assert/strict'),{execFileSync}=require('child_process');
const chromium=require(process.env.MI_PLAYWRIGHT_MODULE||'playwright')[process.env.MI_BROWSER_ENGINE||'chromium'];
const php=process.env.MI_PHP_BINARY||'php';
const server=http.createServer((req,res)=>{
 const pathname=new URL(req.url,'http://localhost').pathname;
 if(['/portal.js','/portal.css'].includes(pathname)){res.setHeader('Content-Type',pathname.endsWith('.js')?'text/javascript':'text/css');const code=fs.readFileSync('wordpress-plugin/modulo-iscrizioni/assets/'+(process.env.MI_TEST_MIN?'min/':'')+pathname.slice(1),'utf8');
 // La sonda legge lo stato della funzione senza cambiare la logica di confronto.
 return res.end(!process.env.MI_TEST_MIN && pathname==='/portal.js' ? code.replace('initialEconomicSnapshot = economicSnapshot();','initialEconomicSnapshot = economicSnapshot(); window.economicChanged=()=>initialEconomicSnapshot!==economicSnapshot();') : code);}
 const id=new URL(req.url,'http://localhost').searchParams.get('mi_copy_from')||'0';
 const html=execFileSync(php,['wordpress-plugin/tests/event-wizard.php',id,'--html',...(req.url.includes('transport-model')?['--transport-model']:[])],{encoding:'utf8'});
 res.setHeader('Content-Type','text/html; charset=utf-8');res.end('<!doctype html><html lang="it"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/portal.css"><style>body{margin:0;background:#f5f7fa;font:16px/1.5 system-ui}*{box-sizing:border-box}.mi-portal{max-width:960px;margin:auto;padding:20px}[hidden]{display:none!important}</style><main class="mi-portal" data-mi-portal-scope="reserved">'+html+'</main><script src="/portal.js"></script></html>');
});
(async()=>{await new Promise(r=>server.listen(0,'127.0.0.1',r));const browser=await chromium.launch({...(process.env.MI_BROWSER_ENGINE?{}:{channel:'msedge'}),headless:true});try{
 const page=await browser.newPage(),errors=[];page.on('pageerror',e=>errors.push(e.message));await page.goto('http://127.0.0.1:'+server.address().port+'/?mi_copy_from=42&transport-model');
 assert.deepEqual(errors,[]);
 if(!process.env.MI_TEST_MIN){
   const results=await page.evaluate(()=>{
     document.querySelector('[name="title"]').value='Solo titolo';
     const before=window.economicChanged();
     document.querySelector('[name="bus_route_price[]"]').value='25,00';
     return [before,window.economicChanged()];
   });
   assert.deepEqual(results,[false,true]);
 }
 const actual=await page.evaluate(()=>{
   const el=s=>document.querySelector(s);
   function change(s,value){
     const f=el(s);
     f.value=value;
     f.dispatchEvent(new Event('change',{bubbles:true}));
   }
   const bus=el('[data-mi-bus-enabled]');
   const before=bus.checked;
   for(const mode of ['FIXED','ZERO','CALCULATED']) change('[data-mi-pricing]',mode);
   const routes=[before,bus.checked,el('[name="bus_route_code[]"]').value,el('[name="bus_route_price[]"]').disabled];
   const invalid=[];
   for(const kind of ['full','deposit','balance']){
     change('[data-mi-economic]',kind==='full'?'FULL_PAYMENT':'DEPOSIT_BALANCE');
     const name='[name="'+kind+'_payment_deadline_at_display"]';
     change(name,'99/99/2028 99:99');
     invalid.push(el(name).validity.customError);
     change(name,'');
   }
   change('[name="custom_question_type[]"]','select');
   el('[data-mi-remove-question]').click();
   return {routes,invalid,removed:el('[data-mi-question-removed]').value,label:el('[name="custom_question_label[]"]').value,valid:el('[name="custom_question_options[0]"]').validity.valid};
 });
 assert.deepEqual(errors,[]);
 assert.deepEqual(actual,{routes:[true,true,'Roma',false],invalid:[true,true,true],removed:'1',label:'',valid:true});
 console.log('PASS wizard: tratte, scadenze e rimozione domanda a scelta');
 }finally{await browser.close();server.close();}
})().catch(error=>{console.error(error);server.close();process.exitCode=1;});
