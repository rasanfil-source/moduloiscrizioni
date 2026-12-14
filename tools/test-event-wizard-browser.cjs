// Procedura guidata generata da PHP con dati sintetici, aperta soltanto nel browser locale.
const fs=require('fs'),http=require('http'),assert=require('node:assert/strict'),{execFileSync}=require('child_process');
const chromium=require(process.env.MI_PLAYWRIGHT_MODULE||'playwright')[process.env.MI_BROWSER_ENGINE||'chromium'];
const php=process.env.MI_PHP_BINARY||'php';
const server=http.createServer((req,res)=>{
 const pathname=new URL(req.url,'http://localhost').pathname;
 // Risposta locale per la quota di 300 euro più colazione e pullman.
 if(pathname==='/wp-admin/admin-ajax.php' && req.method==='POST'){
   req.resume();
   res.setHeader('Content-Type','application/json');
   return res.end(JSON.stringify({success:true,data:{positive:true,issues:[],base_max:30000,maximum:32000,deposit_fixed:15000}}));
 }
 if(['/portal.js','/portal.css'].includes(pathname)){res.setHeader('Content-Type',pathname.endsWith('.js')?'text/javascript':'text/css');return res.end(fs.readFileSync('wordpress-plugin/modulo-iscrizioni/assets/'+(process.env.MI_TEST_MIN?'min/':'')+pathname.slice(1)));}
 if(pathname!=='/'){res.writeHead(404);return res.end();}
 const id=new URL(req.url,'http://localhost').searchParams.get('mi_copy_from')||'0';
 const html=execFileSync(php,['wordpress-plugin/tests/event-wizard.php',id,'--html','--standard-ticket',...(req.url.includes('transport-model')?['--transport-model']:[])],{encoding:'utf8'});
 res.setHeader('Content-Type','text/html; charset=utf-8');res.end('<!doctype html><html lang="it"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/portal.css"><style>body{margin:0;background:#f5f7fa;font:16px/1.5 system-ui}*{box-sizing:border-box}.mi-portal{max-width:960px;margin:auto;padding:20px}[hidden]{display:none!important}</style><main class="mi-portal" data-mi-portal-scope="reserved">'+html+'</main><script src="/portal.js"></script></html>');
});
const year=new Date().getFullYear()+1;
const output='.tmp/wizard-browser';
const steps=['event','presentation','dates','quotes','transport','payments','data','links','review'];
async function wizard(page){
 page.setDefaultTimeout(5000);
 const field=name=>page.locator('[name="'+name+'"]');
 const active=page.locator('.mi-wizard-step.is-active');
 assert.deepEqual(await page.locator('.mi-wizard-step').evaluateAll(nodes=>nodes.map(el=>el.dataset.miStep)),steps);
 async function move(direction,expected){
   await page.locator('[data-mi-'+direction+']').click();
   try {await page.locator('.mi-wizard-step.is-active[data-mi-step="'+expected+'"]').waitFor({state:'visible',timeout:2000});}
   catch {
     const invalid=await active.locator(':invalid').evaluateAll(nodes=>nodes.map(n=>[n.name,n.validationMessage]));
     assert.fail('Atteso '+expected+', trovato '+await active.getAttribute('data-mi-step')+' '+JSON.stringify(invalid));
   }
 }
 return {field,next:step=>move('next',step),back:step=>move('back',step)};
}
(async()=>{await new Promise(r=>server.listen(0,'127.0.0.1',r));const browser=await chromium.launch({...(process.env.MI_BROWSER_ENGINE?{}:{channel:'msedge'}),headless:true});try{
 const page=await browser.newPage(),errors=[];page.on('pageerror',e=>errors.push(e.message));page.setDefaultTimeout(6000);await page.goto('http://127.0.0.1:'+server.address().port);
 await page.locator('[name=title]').fill('Nuovo ciclo');await page.locator('[data-mi-copy-event]').selectOption('42');await page.waitForURL('**mi_copy_from=42');
 assert.equal(await page.locator('[name=title]').inputValue(),'Nuovo ciclo');assert.equal(await page.locator('[name=capacity]').inputValue(),'77');assert.equal(await page.locator('[name=max_per_order]').inputValue(),'8');
 assert.equal(await page.locator('[name="custom_question_label[]"]').first().inputValue(),'Allergie');assert.equal(await page.locator('[name=closes_at]').inputValue(),'');
 const copy=await wizard(page);
 await copy.field('activity_id').selectOption('12');
 await copy.next('presentation');await copy.next('dates');
 await page.locator('[name=booking_limit_mode][value=MULTIPLE]').check();
 await copy.field('closes_at_display').fill('01/11/'+year+' 12:00');
 await copy.field('starts_at_display').fill('02/11/'+year+' 12:00');
 await copy.next('quotes');
 await copy.field('pricing_mode').selectOption('ZERO');
 await copy.next('transport');
 assert.equal(await copy.field('travel_deadline').isDisabled(),true);
 assert.equal(await page.locator('[data-mi-bus-enabled]').isVisible(),false);
 await page.locator('[data-mi-transport-none]').check();
 await copy.next('data');
 assert.equal(await page.locator('[data-mi-participant-scope]').isVisible(),true);
 await copy.back('transport');await copy.back('quotes');await copy.back('dates');
 await page.locator('[name=booking_limit_mode][value=ONE]').check();
 await copy.next('quotes');await copy.next('transport');await copy.next('data');
 assert.equal(await page.locator('[data-mi-participant-scope]').isVisible(),false);assert.deepEqual(errors,[]);
 await page.close();
 fs.mkdirSync(output,{recursive:true});
 for(const width of [390,1280]){
  const demo=await browser.newPage({viewport:{width,height:1000}}),faults=[];demo.on('pageerror',e=>faults.push(e.message));
  await demo.goto('http://127.0.0.1:'+server.address().port);
  const {field,next,back}=await wizard(demo);
  await field('title').fill('Giornata ad Assisi <img src=x onerror=alert(1)>');await field('activity_id').selectOption('12');
  assert.equal(await field('group_link').inputValue(),'');assert.equal(await field('group_link').evaluate(el=>el.required),false);
  await next('presentation');await next('dates');
  assert.equal(await field('waitlist_enabled').isChecked(),false);
  assert.equal(await field('waitlist_fast').isVisible(),false);assert.equal(await field('waitlist_fast').isDisabled(),true);
  assert.equal(await field('waitlist_capacity').isVisible(),false);assert.equal(await field('waitlist_capacity').isDisabled(),true);
  await field('waitlist_enabled').check();assert.equal(await field('waitlist_capacity').isVisible(),true);
  assert.equal(await field('waitlist_fast').isVisible(),true);assert.equal(await field('waitlist_fast').isChecked(),false);
  await field('waitlist_fast').check();assert.equal(await field('waitlist_fast').isChecked(),true);
  await field('waitlist_capacity').fill('35');await field('waitlist_enabled').uncheck();assert.equal(await field('waitlist_capacity').isVisible(),false);
  await field('waitlist_enabled').check();assert.equal(await field('waitlist_capacity').inputValue(),'35');assert.equal(await field('waitlist_capacity').isDisabled(),false);
  await field('starts_at_display').fill('02/11/'+year+' 12:00');
  await demo.screenshot({path:`${output}/date-posti-${width}${process.env.MI_TEST_MIN?'-min':''}.png`,fullPage:true});
  await next('quotes');
  await demo.locator('[data-mi-pricing]').selectOption('CALCULATED');
  await field('participation_price').fill('300');
  await field('overnight').check();
  const management=demo.locator('[name=accommodation_management][value=PREBOOKED]');
  assert.equal(await demo.locator('[name=accommodation_management]:checked').count(),1);
  await management.check();await field('overnight').uncheck();await field('overnight').check();
  assert.equal(await management.isChecked(),true);await field('overnight').uncheck();
  assert.equal(await demo.locator('[data-mi-pricing]').evaluate(el=>Boolean(el.compareDocumentPosition(document.querySelector('[data-mi-bus-enabled]'))&Node.DOCUMENT_POSITION_FOLLOWING)),true);
  await demo.locator('[data-mi-accessory-enabled]').check();
  assert.equal(await demo.locator('[data-mi-accessory-details]').isVisible(),true);
  await demo.locator('[data-mi-service-fee]').first().check();
  assert.equal(await demo.locator('[name="service_price[colazione]"]').isVisible(),true);
  await demo.locator('[name="service_price[colazione]"]').fill('5');
  await next('transport');
  assert.equal(await demo.locator('[data-mi-transport-none]').isChecked(),true);
  assert.equal(await demo.locator('[data-mi-bus-enabled]').isVisible(),true);
  await field('travel_enabled').check();assert.equal(await demo.locator('[data-mi-transport-none]').isChecked(),false);
  await field('travel_price_mode').selectOption('DRIVER');assert.equal(await field('travel_price').isDisabled(),true);
  await next('transport');
  assert.equal(await field('travel_deadline').evaluate(el=>el.validity.valueMissing),true);
  await field('travel_deadline').fill('31/02/'+year+' 10:00');await next('transport');
  assert.equal(await field('travel_deadline').evaluate(el=>el.validity.customError),true);
  await field('travel_deadline').fill('0111'+year+'1000');
  assert.equal(await field('travel_deadline').inputValue(),'01/11/'+year+' 10:00');
  await demo.screenshot({path:`${output}/spostamenti-${width}${process.env.MI_TEST_MIN?'-min':''}.png`,fullPage:true});
  await demo.locator('[data-mi-bus-enabled]').check();assert.equal(await demo.locator('.mi-bus-route').count(),1);
  await field('bus_route_code[]').fill('Roma — Assisi');await field('bus_route_price[]').fill('15,00');
  assert.match(await demo.locator('[data-mi-bus-price-help]').last().innerText(),/si aggiunge/);
  await back('quotes');
  await demo.locator('[data-mi-pricing]').selectOption('FIXED');await field('fixed_price').fill('40');
  assert.equal(await demo.locator('[data-mi-accessory-details]').isHidden(),true);
  assert.equal(await demo.locator('[data-mi-service-fee]').first().isDisabled(),true);
  assert.equal(await demo.locator('[data-mi-bus-enabled]').isVisible(),false);assert.equal(await field('bus_route_price[]').isDisabled(),true);
  await demo.locator('[data-mi-pricing]').selectOption('ZERO');assert.equal(await demo.locator('[data-mi-bus-enabled]').isVisible(),false);
  await demo.locator('[data-mi-pricing]').selectOption('CALCULATED');assert.equal(await demo.locator('[data-mi-bus-enabled]').isChecked(),true);assert.equal(await field('bus_route_price[]').inputValue(),'15,00');
  await next('transport');await next('payments');
  await field('economic_mode').selectOption('DEPOSIT_BALANCE');assert.equal(await field('deposit_mode').inputValue(),'FIXED');
  await field('deposit_payment_deadline_at_display').fill('31/10/'+year+' 12:00');
  await field('balance_payment_deadline_at_display').fill('01/11/'+year+' 12:00');
  await demo.locator('[name="payment_methods[]"]').first().check();
  for(const amount of ['', '0', '0,00', '-1', 'abc', '0,000']) {
    await field('deposit_fixed').fill(amount);await next('payments');
    assert.equal(await field('deposit_fixed').evaluate(el=>el.validity.valid),false,'Caparra accettata: '+amount);
  }
  await field('deposit_fixed').fill('150,00');
  await next('data');await next('links');
  await demo.locator('[name=event_link_mode][value=PERMANENT]').check();assert.equal(await field('group_link').isVisible(),true);assert.equal(await field('group_link').inputValue(),'');
  await field('group_link').selectOption('gite');assert.match(await demo.locator('[data-mi-event-group-link-address]').innerText(),/\/gite$/);
  await demo.evaluate(()=>window.scrollTo(0,document.documentElement.scrollHeight));
  await next('review');await demo.waitForFunction(()=>document.activeElement===document.querySelector('.mi-wizard-step.is-active h2')&&document.querySelector('.mi-event-wizard').getBoundingClientRect().top>=-2);
  assert.equal(await demo.locator('.mi-wizard-step.is-active h2').evaluate(el=>el.getBoundingClientRect().top<200),true,'Passaggio 9 non riportato in alto');
  const review=await demo.locator('[data-mi-review]').innerText();
  assert.ok(review.includes('31/10/'+year+' 12:00 (automatica: alla scadenza del pagamento)'),review);
  assert.ok(review.includes('Saldo entro: 01/11/'+year+' 12:00'));
  assert.match(review,/Trasferimenti organizzati in pullman/);
  assert.equal(await demo.locator('[data-mi-review] img').count(),0);assert.match(await demo.locator('[data-mi-review]').innerText(),/Passaggi condivisi/);
  assert.equal(await demo.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true,'Wizard overflows viewport');
  await demo.screenshot({path:`${output}/controllo-${width}${process.env.MI_TEST_MIN?'-min':''}.png`,fullPage:true});
  // Le quote non devono cancellare le scelte di trasporto. Torna da 9 a 5.
  await back('links');await back('data');await back('payments');await back('transport');
  assert.equal(await field('bus_route_code[]').inputValue(),'Roma — Assisi');assert.equal(await field('bus_route_price[]').inputValue(),'15,00');
  await field('travel_enabled').uncheck();assert.equal(await field('travel_deadline').isDisabled(),true);assert.equal(await demo.locator('[data-mi-bus-enabled]').isChecked(),true,'Autonomous arrival must not disable the organized bus');
  await next('payments');assert.equal(await demo.locator('[data-mi-travel-waitlist-notice]').isHidden(),true);assert.equal(await field('waitlist_enabled').isChecked(),true);
  await back('transport');await field('travel_enabled').check();assert.equal(await field('travel_deadline').inputValue(),'01/11/'+year+' 10:00');
  await back('quotes');await back('dates');await back('presentation');await back('event');
  await field('activity_id').selectOption('13');assert.equal(await field('group_link').inputValue(),'unico');
  await field('activity_id').selectOption('14');assert.equal(await field('group_link').isDisabled(),false);
  assert.equal(await demo.locator('[data-mi-event-group-link-panel]').evaluate(el=>el.hidden),false);
  await demo.goto('http://127.0.0.1:'+server.address().port+'/?mi_copy_from=42&transport-model=1');
  assert.equal(await field('group_link').inputValue(),'gite');assert.equal(await field('travel_enabled').isChecked(),true);
  assert.equal(await demo.locator('[data-mi-bus-enabled]').isChecked(),true);assert.equal(await field('bus_route_code[]').inputValue(),'Roma');
  assert.equal(await field('bus_route_price[]').inputValue(),'15,00');assert.equal(await field('travel_price_mode').inputValue(),'DRIVER');
  assert.equal(await field('travel_deadline').isDisabled(),false);assert.deepEqual(faults,[]);await demo.close();
 }
 console.log('PASS wizard browser: model copy, nine-step navigation, mixed transport, conditional validation, independent waitlists, pricing changes, safe review, group links, desktop/mobile'+(process.env.MI_TEST_MIN?' (minified)':''));
}finally{await browser.close();server.close();}})().catch(e=>{console.error(e);server.close();process.exitCode=1;});
