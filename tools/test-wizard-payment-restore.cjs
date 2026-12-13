// Riproduce il ritorno dal server nella stessa scheda con il markup del wizard.
const assert=require('node:assert/strict');
const fs=require('node:fs');
const engine=require(process.env.MI_PLAYWRIGHT_MODULE||'playwright')[process.env.MI_BROWSER||'webkit'];
const root='wordpress-plugin/modulo-iscrizioni/';
const php=fs.readFileSync(root+'includes/class-mi-portal.php','utf8');
const js=fs.readFileSync(root+'assets/portal.js','utf8');
const fields=php.slice(php.indexOf('<label data-mi-full-payment-deadline'),php.indexOf('<label>Luogo per la consegna del contante',php.indexOf('<label data-mi-full-payment-deadline'))).replace(/<\?php[\s\S]*?\?>/g,'');
const storage=js.slice(js.indexOf('const wizardRestoreStorageKey'),js.indexOf("if (!form.elements.namedItem('operational_profile'))"));
const dates=js.slice(js.indexOf('const parseItalianDate ='),js.indexOf('const validateFourDigitYear ='));
const setup="const form=document.querySelector('form'),steps=[1,2],allDateFields=[...form.querySelectorAll('[data-mi-payment-deadline-display]')];let index=1;";
(async()=>{
 const browser=await engine.launch({headless:true,executablePath:process.env.MI_BROWSER_PATH});
 try {
  const page=await browser.newPage();
  const errors=[];
  page.on('pageerror',err=>errors.push(err.message));
  await page.route('https://demo.invalid/**',route=>route.fulfill({contentType:'text/html',body:'<form>'+fields+'</form>'}));
  await page.goto('https://demo.invalid/');
  await page.addScriptTag({content:setup+storage+dates});
  const expected=['2028-04-10T09:30','2028-04-11T12:15','2028-04-20T18:00'];
  await page.evaluate(values=>{
   [...document.querySelectorAll('[data-mi-date-picker]')].forEach((el,i)=>{
    el.value=values[i];el.dispatchEvent(new Event('change'));
   });
   sessionStorage.setItem(wizardRestoreStorageKey,JSON.stringify(captureWizardState()));
  },expected);
  await page.goto('https://demo.invalid/?mi_wizard_restore=1');
  await page.addScriptTag({content:setup+storage+'restoreWizardState();'+dates});
  assert.deepEqual(errors,[]);
  assert.deepEqual(await page.locator('[data-mi-date-picker]').evaluateAll(els=>els.map(el=>el.value)),expected);
  assert.deepEqual(await page.locator('[data-mi-payment-deadline-display]').evaluateAll(els=>els.map(el=>el.value)),['10/04/2028 09:30','11/04/2028 12:15','20/04/2028 18:00']);
  console.log('PASS ripristino delle scadenze di quota, caparra e saldo.');
 } finally {await browser.close();}
})().catch(err=>{console.error(err);process.exitCode=1;});
