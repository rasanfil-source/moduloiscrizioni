// Eseguire solo su un WordPress locale di prova. Il test non salva eventi.
const assert = require('node:assert/strict');
const {chromium} = require(process.env.MI_PLAYWRIGHT_MODULE || 'playwright');
const origin = new URL(process.env.MI_WP_TEST_URL);
assert.equal(origin.protocol,'https:');
assert.equal(origin.hostname, '127.0.0.1');
const cents = n => (n / 100).toFixed(2).replace('.', ',') + ' €';
async function run(browser) {
  const page = await browser.newPage({viewport:{width:1280,height:960},ignoreHTTPSErrors:true});
  page.setDefaultTimeout(15000);
  page.setDefaultNavigationTimeout(60000);
  const errors = [];
  page.on('pageerror', e => errors.push(e.stack));
  await page.route('**/*', route => new URL(route.request().url()).origin === origin.origin ? route.continue() : route.abort());
  const url = origin.origin+'/?mi_portal=1&mi_portal_view=create';
  await page.goto(origin.origin+'/wp-login.php?redirect_to='+encodeURIComponent(url));
  await page.fill('#user_login',process.env.MI_WP_TEST_USER);
  await page.fill('#user_pass',process.env.MI_WP_TEST_PASSWORD);
  await Promise.all([page.waitForURL(url),page.click('#wp-submit')]);
  const form = page.locator('.mi-event-wizard');
  const field = name => form.locator('[name="'+name+'"]');
  const step = name => form.locator('[data-mi-step="'+name+'"]');
  const next = async name => {
    await form.locator('[data-mi-next]').click();
    try { await step(name).waitFor({state:'visible'}); }
    catch (e) {
      console.error('Atteso',name,await form.locator('.is-active :invalid').evaluateAll(nodes=>nodes.map(el=>[el.name,el.validationMessage])));
      throw e;
    }
  };
  const year = new Date().getFullYear()+1;
  async function begin(mode){
    if (page.url()!==url) await page.goto(url); else await page.reload();
    if(!await form.count()) throw Error((await page.locator('body').innerText()).slice(0,600));
    await field('title').fill('Verifica locale delle quote');
    await field('activity_id').selectOption({index:1});
    await next('presentation');
    await next('dates');
    await field('starts_at_display').fill('12/11/'+year+' 12:00');
    await field('capacity').fill('50');
    await next('quotes');
    await field('pricing_mode').selectOption(mode);
  }
  async function preview(go,base,maximum,deposit){
    const pending = page.waitForResponse(r=>r.url()===origin.origin+'/wp-admin/admin-ajax.php' &&
      r.request().method()==='POST' && r.request().postDataBuffer()?.includes('mi_wizard_payment_preview'));
    await go();
    const response = await pending;
    assert.equal(response.fromServiceWorker(),false);
    assert.equal(response.status(),200);
    const result = await response.json();
    assert.equal(result.success,true);
    const data = result.data;
    assert.equal(data.base_max,base);
    assert.equal(data.maximum,maximum);
    assert.equal(data.positive,maximum>0);
    if(deposit!==undefined) assert.equal(data.deposit_fixed,deposit);
    return data;
  }
  async function review(label,base,maximum,due,percentage){
    const data = await preview(()=>next('review'),base,maximum,percentage ? null : due);
    assert.deepEqual(data.issues,[]);
    const text = (await form.locator('[data-mi-review]').innerText()).replace(/\s+/g,' ');
    const fixed = await field('pricing_mode').inputValue()==='FIXED';
    const expected = [(fixed?'Quota per persona: ':'Quota base massima: ')+cents(base)];
    if(!fixed) expected.push('Quota massima con le opzioni selezionabili: '+cents(maximum));
    if(due!==null) expected.push('Caparra per persona: '+(percentage?percentage+'%':cents(due)),
      'caparra '+cents(due)+', saldo '+cents(maximum-due));
    for(const line of expected) assert.ok(text.includes(line),line+' — '+text);
    console.log('PASS',label,expected.join(' | '));
  }
  async function payment(base,maximum,amount,percentage){
    await preview(()=>next('payments'),base,maximum);
    await field('economic_mode').selectOption(amount?'DEPOSIT_BALANCE':'FULL_PAYMENT');
    if(amount){
      await field('deposit_mode').selectOption(percentage?'PERCENTAGE':'FIXED');
      await field(percentage?'deposit_percentage':'deposit_fixed').fill(amount);
      await field('deposit_payment_deadline_at_display').fill('01/11/'+year+' 12:00');
      await field('balance_payment_deadline_at_display').fill('10/11/'+year+' 12:00');
    }else{
      await field('full_payment_deadline_at_display').fill('10/11/'+year+' 12:00');
    }
    await field('payment_methods[]').and(page.locator('[value="CASH"]')).check();
    await next('data');
    await next('links');
  }
  await begin('CALCULATED');
  await field('participation_price').fill('300');
  await form.locator('[data-mi-accessory-enabled]').check();
  await field('service_enabled[colazione]').check();
  await field('service_price[colazione]').fill('5');
  await next('transport');
  await field('bus_enabled').check();
  await field('bus_route_code[]').fill('Roma');
  await field('bus_route_price[]').fill('15');
  await payment(30000,32000,'150,00');
  await review('base + colazione + pullman',30000,32000,15000);
  const progress = form.locator('.mi-wizard-progress button');
  await progress.nth(4).click();
  await field('bus_route_price[]').fill('18,75');
  await preview(()=>progress.nth(7).click(),30000,32375,15000);
  await step('links').waitFor({state:'visible'});
  await review('variazione della tratta nella stessa sessione',30000,32375,15000);
  await begin('FIXED');
  await field('fixed_price').fill('99,95');
  await next('transport');
  await payment(9995,9995,'30',true);
  await review('arrotondamento 30% di 99,95',9995,9995,2999,30);
  await begin('FIXED');
  await field('fixed_price').fill('42,70');
  await next('transport');
  await payment(4270,4270);
  await review('quota unica',4270,4270,null);
  await begin('CALCULATED');
  await field('participation_price').fill('10,10');
  await field('overnight').check();
  for(const [code,price] of [['SINGOLA','80,90'],['TRIPLA','45']]){
    await field('accommodations[]').and(page.locator('[value="'+code+'"]')).check();
    await field('accommodation_price['+code+']').fill(price);
  }
  for(const [name,price,group] of [['Visita A','22,50','visite'],['Visita B','12','visite'],['Guida','4,25','']]){
    await form.locator('[data-mi-add-extra]').click();
    await field('extra_service_label[]').last().fill(name);
    await field('extra_service_price[]').last().fill(price);
    await field('extra_service_group[]').last().fill(group);
  }
  await next('transport');
  await field('bus_enabled').check();
  for(const [name,price] of [['Andata','5'],['Ritorno','7,50']]){
    if(name==='Ritorno') await form.locator('[data-mi-add-bus-route]').click();
    await field('bus_route_code[]').last().fill(name);
    await field('bus_route_price[]').last().fill(price);
  }
  // 10,10 + max(80,90;45) + max(22,50;12) + 4,25 + 5 + 7,50
  await payment(1010,13025,'50',true);
  await review('alternative e supplementi',1010,13025,6513,50);
  await begin('CALCULATED');
  await field('participation_price').fill('0');
  await next('transport');
  await preview(()=>next('data'),0,0);
  await next('links');
  await preview(()=>next('review'),0,0);
  assert.match(await form.locator('[data-mi-review]').innerText(),/Iscrizione gratuita/);
  console.log('PASS importo zero e salto del passaggio Pagamenti');
  assert.deepEqual(errors,[]);
}
(async()=>{
  const browser=await chromium.launch({channel:'msedge',headless:true});
  try { await run(browser); } finally { await browser.close(); }
})().catch(err=>{console.error(err);process.exitCode=1;});
