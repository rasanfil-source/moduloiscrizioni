const fs=require('fs'),assert=require('node:assert/strict');
const {chromium}=require(process.env.MI_PLAYWRIGHT_MODULE||'playwright');
const assets='wordpress-plugin/modulo-iscrizioni/assets/'+(process.env.MI_TEST_MIN?'min/':'');
let template=fs.readFileSync('wordpress-plugin/modulo-iscrizioni/includes/class-mi-portal-payments.php','utf8');template=template.slice(template.indexOf('<section class="mi-payments"'),template.lastIndexOf('</section>')+10).replace(/<\?php[\s\S]*?\?>/g,'').replace('data-endpoint=""','data-endpoint="/ajax"');
let payments=[],attempts=[],lose=true;
const people=()=>[1,2].map(id=>{const paid=payments.filter(p=>JSON.parse(p.participant_ids).includes(id)).reduce((n,p)=>n+(p.tipo==='INCASSO'?1:-1)*Math.round(Number(p.importo.replace(',','.'))*100)/JSON.parse(p.participant_ids).length,0);return{id,name:id===1?'Ada Esempio':'Luca Dimostrativo',active:true,total:30000,deposit:10000,saldo:20000,paid,balance:30000-paid,deposit_missing:Math.max(0,10000-paid)};});
(async()=>{const b=await chromium.launch({channel:'msedge',headless:true});try{const page=await b.newPage({viewport:{width:1024,height:900}});const errors=[];page.on('pageerror',e=>errors.push(e.message));await page.route('https://payment-demo.invalid/**',async route=>{const request=route.request();if(request.url().endsWith('/ajax')){const p=Object.fromEntries(new URLSearchParams(request.postData()));let data;
if(p.operation==='pending')data={iscrizioni:[],has_more:false};
else if(p.operation==='search')data={iscrizioni:[{id:1,nome:'Luca Dimostrativo',matched_participant_ids:[2],codice:'DEMO',evento:'Evento esempio',partecipanti:['Ada Esempio','Luca Dimostrativo']}],has_more:false};
else if(p.operation==='detail'){const list=people();data={data:'2026-09-14',saldo:{evento:'Evento esempio',totale:60000,versato:list.reduce((n,p)=>n+p.paid,0),residuo:list.reduce((n,p)=>n+p.balance,0),deposit_plan:true,deposit_due:20000,deposit_missing:list.reduce((n,p)=>n+p.deposit_missing,0),individual:{ready:true,payments_known:true,requires_refund_allocation:true,deposit_plan:true,people:list},movimenti:payments.map((entry,i)=>({id:'mysql_'+(i+1),data_locale:'14/09/2026',tipo:entry.tipo,importo:(entry.tipo==='INCASSO'?1:-1)*Math.round(Number(entry.importo.replace(',','.'))*100),metodo:entry.metodo,reverses_payment_id:entry.reverses_payment_id||0,nota:entry.reverses_payment_id?'Incasso di riferimento #'+entry.reverses_payment_id:''}))}};}
else{attempts.push(p);if(!payments.some(x=>x.request_id===p.request_id))payments.push(p);if(lose){lose=false;return route.fulfill({status:500,json:{success:false,data:{message:'Interruzione simulata'}}});}data={saved:true,message:'Registrato'};}
return route.fulfill({json:{success:true,data}});}
return route.fulfill({body:'<!doctype html><meta name="viewport" content="width=device-width"><main class="mi-portal">'+template+'</main>',contentType:'text/html'});});await page.goto('https://payment-demo.invalid/');for(const css of ['portal.css','portal-payments.css'])await page.addStyleTag({content:fs.readFileSync(assets+css,'utf8')});await page.addScriptTag({content:fs.readFileSync(assets+'portal-payments.js','utf8')});await page.evaluate(()=>document.dispatchEvent(new Event('DOMContentLoaded')));
await page.locator('input[type=search]').fill('Luca');await page.locator('.mi-payment-choice').click();await page.locator('.mi-payment-person').first().waitFor();assert.match(await page.locator('.mi-payment-person').first().innerText(),/Luca/);assert.equal(await page.locator('[name=rata]').inputValue(),'DEPOSIT');assert.equal(await page.locator('[name=importo]').inputValue(),'200,00');assert.ok(await page.locator('[name=rata] option[value=BALANCE]').evaluate(e=>e.disabled));
await page.locator('.mi-payment-person input[value="1"]').uncheck();assert.equal(await page.locator('[name=importo]').inputValue(),'100,00');await page.locator('[name=rata]').selectOption('FULL');assert.equal(await page.locator('[name=importo]').inputValue(),'300,00');await page.locator('[name=rata]').selectOption('DEPOSIT');
assert.equal(await page.locator('[name=importo]').evaluate(e=>e.readOnly),false);
for(const amount of ['100,01','1.500,00','1,500.00']){await page.locator('[name=importo]').fill(amount);assert.equal(await page.locator('[data-save]').isDisabled(),true);}
await page.locator('[name=importo]').fill('40,00');assert.equal(await page.locator('[data-save]').isDisabled(),false);assert.equal(await page.locator('[name=importo]').inputValue(),'40,00');
await page.locator('[name=importo]').fill('100,00');
await page.route('https://payment-demo.invalid/ajax', route => route.fulfill({
  status:403, json:{success:false,data:{message:'Sessione scaduta. Riapri la sezione Pagamenti.'}}
}), {times:1});
await page.locator('[name=conferma]').check();
await page.locator('[data-save]').click();
await page.getByText(/Operazione non registrata.*Sessione scaduta/).waitFor();
assert.equal(await page.locator('[name=importo]').isEnabled(),true);
assert.equal(await page.locator('[data-save]').innerText(),'Registra pagamento');
await page.locator('[name=conferma]').check();await page.locator('[data-save]').click();await page.getByRole('button',{name:'Riprova registrazione',exact:true}).waitFor();assert.ok(await page.locator('.mi-payment-person input').first().isDisabled());await page.locator('[data-save]').click();await page.locator('[data-new]').waitFor();assert.equal(attempts.length,2);assert.equal(attempts[0].request_id,attempts[1].request_id);assert.equal(attempts[0].participant_ids,'[2]');assert.equal(payments.length,1);
await page.locator('[data-new]').click();await page.locator('input[type=search]').fill('Luca');await page.locator('.mi-payment-choice').click();await page.locator('.mi-payment-person').first().waitFor();await page.locator('.mi-payment-person input[value="1"]').uncheck();await page.locator('[name=rata]').selectOption('BALANCE');assert.equal(await page.locator('[name=importo]').inputValue(),'200,00');
for(const width of [1024,390,320]){await page.setViewportSize({width,height:900});assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'overflow '+width);await page.screenshot({path:'.tmp/payment-people-'+width+'.png',fullPage:true});}
await page.locator('[name=tipo]').selectOption('RIMBORSO');
await page.locator('.mi-payment-person input[value="2"]').check();
for(const amount of ['1.500,00','1,500.00']){
 await page.locator('[name=importo]').fill(amount);
 assert.equal(await page.locator('[name=importo]').evaluate(input=>input.validity.patternMismatch),false,'Thousands format rejected');
 assert.match(await page.locator('[name=importo]').evaluate(input=>input.validationMessage),/supera quanto versato/,'Thousands bypassed refund limit');
 assert.equal(await page.locator('[data-save]').isDisabled(),true);
}
await page.locator('[name=importo]').fill('75,00');
assert.equal(await page.locator('[name=importo]').evaluate(input=>input.checkValidity()),true);
assert.equal(await page.locator('[data-save]').isDisabled(),false);
await page.locator('[name=tipo]').selectOption('STORNO');
await page.locator('.mi-payment-person input[value="2"]').check();
assert.ok(await page.locator('[name=reverses_payment_id]').isVisible());
await page.locator('[name=reverses_payment_id]').selectOption('1');
await page.locator('[name=importo]').fill('75,00');
await page.locator('[name=conferma]').check();lose=true;
await page.locator('[data-save]').click();await page.getByRole('button',{name:'Riprova registrazione',exact:true}).waitFor();
assert.equal(await page.locator('[name=reverses_payment_id]').inputValue(),'1');
await page.route('https://payment-demo.invalid/ajax', route => route.fulfill({
  status:403, json:{success:false,data:{message:'Sessione scaduta.'}}
}), {times:1});
await page.locator('[data-save]').click();
await page.getByText(/Il primo tentativo resta senza conferma/).waitFor();
assert.ok(await page.locator('[name=importo]').isDisabled());
await page.locator('[data-save]').click();await page.locator('[data-new]').waitFor();
assert.equal(attempts.length,4);assert.deepEqual(attempts[2],attempts[3]);assert.equal(attempts[2].reverses_payment_id,'1');assert.equal(payments.length,2);
assert.match(await page.locator('[data-payment-history]').innerText(),/Incasso di riferimento #1/);
for(const width of [1024,390,320]){await page.setViewportSize({width,height:900});assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'reversal overflow '+width);}
assert.deepEqual(errors,[]);console.log('PASS browser: persona cercata, quote, retry incasso/storno collegato, responsive e limite rimborsi'+(process.env.MI_TEST_MIN?' (minificato)':''));
}finally{await b.close();}})().catch(e=>{console.error(e);process.exitCode=1;});
