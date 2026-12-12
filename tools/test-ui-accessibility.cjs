const assert = require('node:assert/strict');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const engine = process.env.MI_BROWSER || 'webkit';
const browserType = require(process.env.MI_PLAYWRIGHT_MODULE || 'playwright')[engine];
const assets = path.resolve('wordpress-plugin/modulo-iscrizioni/assets',process.env.MI_TEST_MIN ? 'min' : '');
const luminance = rgb => rgb.match(/\d+/g).slice(0,3).reduce((sum,c,i)=>{
  const v=Number(c)/255;
  return sum+[.2126,.7152,.0722][i]*(v<=.04045?v/12.92:((v+.055)/1.055)**2.4);
},0);
const ratio = (a,b) => (Math.max(a,b)+.05)/(Math.min(a,b)+.05);
(async()=>{
 const browser=await browserType.launch({headless:true,executablePath:process.env.MI_BROWSER_PATH});
 try {
  for(const [width,accent] of [[320,'#fff291'],[390,'#ffffff'],[1280,'#17224a']]){
   const page=await browser.newPage({viewport:{width,height:820}});
   page.setDefaultTimeout(3500);
   const errors=[];
   page.on('pageerror',err=>errors.push(err.message));
   const html=execFileSync(process.env.MI_PHP||'.tmp/php-runtime/php.exe',['wordpress-plugin/tests/public-travel-preview.php'],{encoding:'utf8',env:{...process.env,MI_TEST_ACCENT:accent}});
   await page.route('**/*',route=>route.fulfill({contentType:'text/html',body:'<!doctype html><html lang="it"><body style="margin:0">'+html+'</body></html>'}));
   await page.goto('https://test.invalid/');
   const styles=async names=>{for(const name of ['ui-tokens',...names])await page.addStyleTag({path:path.join(assets,name+'.css')});};
   await styles(['public']);
   await page.locator('.mi-registration').evaluate(el=>{
    const config=JSON.parse(el.dataset.miConfig);
    Object.assign(config.event,{travel:{enabled:false},options:[{scope:'TICKET',name:'Doppia',code:'alloggio-doppia',choice_group:'alloggio',price_cents:500,max_quantity:1}]});
    el.dataset.miConfig=JSON.stringify(config);
   });
   for(const name of ['core','public'])await page.addScriptTag({path:path.join(assets,name+'.js')});
   assert.deepEqual(errors,[]);
   const [fg,bg,text]=await page.locator('[aria-current=step] span').evaluate(el=>[getComputedStyle(el).color,getComputedStyle(el).backgroundColor,getComputedStyle(el.parentElement).color]);
   assert.ok(ratio(luminance(fg),luminance(bg))>=4.5 && ratio(luminance(text),1)>=4.5,accent);
   await page.locator('[data-mi-next]').click();
   for(const [field,value] of Object.entries({FirstName:'Ada',LastName:'Rossi',Email:'ada@example.invalid',Phone:'3331234567'}))await page.locator('[name=buyer'+field+']').fill(value);
   await page.locator('[data-mi-next]').click();
   const notice=page.getByRole('group',{name:'Manca la scelta dell’alloggio'});
   await notice.waitFor();
   assert.ok(await notice.evaluate(el=>el===document.activeElement));
   await page.keyboard.press('Tab');
   await page.keyboard.press('Enter');
   assert.ok(await page.locator('[data-mi-choice-group=alloggio]').first().evaluate(el=>el===document.activeElement && getComputedStyle(el.closest('label')).outlineWidth==='3px'));
   assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'overflow '+width);
   await page.locator('[data-mi-next]').click();
   await page.getByRole('button',{name:'Continua senza alloggio'}).click();
   assert.ok(await page.locator('[data-mi-step="3"]').isVisible());
   for(const [css,wrap] of [[['public-balance'],'mi-balance-page'],[['portal','portal-payments'],'mi-portal'],[['travel-page'],'mi-travel-page'],[['admin'],'post-type-mi_event']]){
    await page.setContent('<body class="'+wrap+'"><main class="wrap"><label>Nome<input></label></main></body>');
    await styles(css);
    await page.keyboard.press('Tab');
    assert.equal(await page.locator('input').evaluate(el=>getComputedStyle(el).outlineWidth),'3px',wrap);
    if(wrap==='mi-portal'){
     await page.locator('main').evaluate(el=>el.insertAdjacentHTML('beforeend','<section class="mi-payments"><label class="mi-payment-search__control">Cerca<input type="search"></label></section>'));
     await page.keyboard.press('Tab');
     assert.equal(await page.locator('.mi-payment-search__control').evaluate(el=>getComputedStyle(el).outlineWidth),'3px','Ricerca pagamento');
    }
   }
   assert.deepEqual(errors,[]);
   console.log(engine,width,accent,'OK');
   await page.close();
  }
 } finally {await browser.close();}
})().catch(err=>{console.error(err);process.exitCode=1;});
