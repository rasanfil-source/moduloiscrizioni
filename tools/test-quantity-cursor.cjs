const assert = require('node:assert/strict');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const engine = require(process.env.MI_PLAYWRIGHT_MODULE || 'playwright')[process.env.MI_BROWSER_ENGINE || 'chromium'];
const html = execFileSync(process.env.MI_PHP_BINARY || path.resolve('.tmp/php-runtime/php.exe'), ['wordpress-plugin/tests/public-travel-preview.php'], {encoding:'utf8'});

(async () => {
  const browser = await engine.launch();
  try {
    for (const width of [1280,390]) for (const variant of ['', 'min']) {
      const assets = path.resolve('wordpress-plugin/modulo-iscrizioni/assets',variant);
      const page = await browser.newPage({viewport:{width,height:900}});
      await page.route('**/*', route => route.abort());
      await page.setContent('<!doctype html><body>'+html+'</body>');
      await page.addStyleTag({path:path.join(assets,'public.css')});
      for (const file of ['core.js','public.js']) await page.addScriptTag({path:path.join(assets,file)});
      const plus = page.locator('[data-mi-quantity-delta="1"]').first();
      const minus = page.locator('[data-mi-quantity-delta="-1"]').first();
      const cursor = button => button.evaluate(el => getComputedStyle(el).cursor);
      for (const button of [plus,minus]) {
        assert.equal(await cursor(button),'pointer');
        while (await button.isEnabled()) {
          const previous = await page.locator('[data-mi-ticket]').first().inputValue();
          await button.click({timeout:3000});
          assert.notEqual(await page.locator('[data-mi-ticket]').first().inputValue(),previous);
        }
        assert.equal(await cursor(button),'default');
      }
      await plus.click();
      assert.equal(await cursor(minus),'pointer');
      const submit = page.locator('.mi-registration button[type=submit]').first();
      await submit.evaluate(el => {el.disabled=true;el.setAttribute('aria-busy','true');},{},{timeout:2000});
      assert.equal(await cursor(submit),'wait');
      await page.close();
      console.log(width,variant || 'source','OK');
    }
  } finally {await browser.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
