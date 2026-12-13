const assert=require('node:assert/strict');
const fs=require('node:fs');
const type=require(process.env.MI_PLAYWRIGHT_MODULE||'playwright')[process.env.MI_BROWSER||'webkit'];
const root='wordpress-plugin/modulo-iscrizioni/';
const assets=root+'assets/'+(process.env.MI_TEST_MIN?'min/':'');
const source=fs.readFileSync(root+'includes/class-mi-portal-payments.php','utf8');
const markup=source.slice(source.indexOf('<section class="mi-payments"'),source.lastIndexOf('</section>')+10)
 .replace(/<\?php[\s\S]*?\?>/g,'').replace('data-endpoint=""','data-endpoint="/ajax"')
 .replace('Tutte le attività</option>','Tutte le attività</option><option value="42">Gita</option>');
(async()=>{
 const browser=await type.launch({headless:true,executablePath:process.env.MI_BROWSER_PATH});
 try{
  const page=await browser.newPage({viewport:{width:360,height:800}});
  page.setDefaultTimeout(4500);
  let retry=true;
  const errors=[];
  page.on('pageerror',e=>errors.push(e.message));
  await page.route('https://demo.invalid/**',route=>{
   if(!route.request().url().endsWith('/ajax'))return route.fulfill({contentType:'text/html',body:'<!doctype html><main class="mi-portal">'+markup+'</main>'});
   const params=new URLSearchParams(route.request().postData());
   const next=params.get('cursor')==='second';
   if(next&&retry){retry=false;return route.fulfill({status:503,json:{success:false}});}
   const more=!next&&params.get('event_id')!=='42';
   const items=Array.from({length:next?1:6},(_,i)=>({id:i+(next?7:1),nome:'Ada',evento:'Gita',codice:'A'+(i+(next?7:1)),importo_da_incassare:1000}));
   if(!next&&more){delete items[0].importo_da_incassare;items[0].importo_da_verificare=true;items[1].scadenza='15/01/2027 10:00';}
   return route.fulfill({json:{success:true,data:{iscrizioni:items,has_more:more,next_cursor:more?'second':''}}});
  });
  await page.goto('https://demo.invalid/');
  for(const name of ['ui-tokens','portal','portal-payments'])await page.addStyleTag({path:assets+name+'.css'});
  await page.addScriptTag({path:assets+'portal-payments.js'});
  await page.evaluate(()=>document.dispatchEvent(new Event('DOMContentLoaded')));
  const rows=page.locator('[data-pending-list] button'),more=page.locator('[data-pending-more]');
  await more.waitFor();
  assert.equal(await rows.count(),6);
  assert.equal(await rows.first().locator('.mi-payment-choice__due').textContent(),'Importo da verificare');
  assert.match(await rows.nth(1).textContent(),/15\/01\/2027 10:00/);
  await more.click();
  await page.getByRole('button',{name:'Riprova',exact:true}).click();
  await rows.nth(6).waitFor();
  assert.equal(await rows.count(),7);
  assert.ok(await more.isHidden());
  await page.locator('[data-payment-event]').selectOption('42');
  await page.locator('[data-pending-status]').getByText('Iscrizioni da incassare: 6.').waitFor();
  assert.equal(await rows.count(),6);
  assert.ok(await more.isHidden());
  assert.deepEqual(errors,[]);
  console.log('OK elenco, ripresa dopo errore, cambio evento e sei esatte.');
 }finally{await browser.close();}
})().catch(err=>{console.error(err);process.exitCode=1;});
