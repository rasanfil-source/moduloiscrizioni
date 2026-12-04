const assert = require('node:assert/strict');
const path = require('node:path');
const { execFileSync } = require('node:child_process');
const { chromium } = require(process.env.MI_PLAYWRIGHT_MODULE || 'playwright');
const php = process.env.MI_PHP_BINARY || path.resolve('.tmp/php-runtime/php.exe');
const markup = execFileSync(php, ['wordpress-plugin/tests/public-travel-preview.php'], { encoding: 'utf8' });
const assets = path.resolve('wordpress-plugin/modulo-iscrizioni/assets/min');

(async () => {
  const browser = await chromium.launch({ channel: 'msedge', headless: true });
  try {
    for (const quantity of [1, 2]) {
      const page = await browser.newPage();
      await page.setContent(markup);
      await page.locator('.mi-registration').evaluate(root => {
        const config = JSON.parse(root.dataset.miConfig);
        Object.assign(config.event, { travel: { enabled: false }, economic_mode: 'DEPOSIT_BALANCE', deposit_mode: 'PERCENTAGE', deposit_percentage: 25 });
        root.dataset.miConfig = JSON.stringify(config);
      });
      for (const file of ['core.js', 'public.js']) await page.addScriptTag({ path: path.join(assets, file) });
      await page.locator('[data-mi-ticket]').fill(String(quantity));
      await page.locator('[data-mi-next]').click();
      for (const [field, value] of Object.entries({ FirstName: 'Ada', LastName: 'Verdi', Email: 'ada@example.invalid', Phone: '3331234567' })) {
        await page.locator('[name="buyer' + field + '"]').fill(value);
      }
      if (quantity === 2) {
        const second = page.locator('.mi-registration__participant').nth(1);
        await second.locator('[data-mi-first-name]').fill('Luca');
        await second.locator('[data-mi-last-name]').fill('Verdi');
      }
      await page.locator('[data-mi-next]').click();
      const summary = page.locator('[data-mi-confirmation-summary]');
      await summary.waitFor();
      const text = (await summary.innerText()).replace(/\s+/g, ' ');
      for (const [label, amount] of [['Totale', 20], ['Caparra', 5], ['Saldo', 15]]) {
        assert.match(text, new RegExp(label + '\\s*€?\\s*' + amount * quantity + ',00'));
        assert.equal(await summary.getByText(label, { exact: true }).count(), 1);
      }
      await page.close();
    }
    console.log('PASS quota unica per uno e due iscritti, totale e caparra al 25%.');
  } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
