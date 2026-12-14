const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const { execFileSync } = require('node:child_process');
const { chromium } = require(process.env.PWCORE || 'playwright');
async function run() {
  const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'mi-banner-'));
  let browser;
  try {
    const phpArgs = process.env.MI_PHP_EXT ? ['-d', 'extension_dir=' + process.env.MI_PHP_EXT, '-d', 'extension=mbstring'] : [];
    execFileSync(process.env.MI_PHP_BINARY || 'php', [...phpArgs, path.join(__dirname, 'confirmation-variants.php')], {
      env: { ...process.env, MI_CONFIRMATION_PREVIEW_DIR: dir }
    });
    browser = await chromium.launch({ channel: 'msedge', headless: true });
    for (const width of [320, 360, 375, 800]) {
      const page = await browser.newPage({ viewport: { width, height: 820 } });
      await page.route('**/*', route => route.abort());
      for (const file of fs.readdirSync(dir).filter(name => name.endsWith('.html'))) {
        await page.setContent(fs.readFileSync(path.join(dir, file), 'utf8'));
        const bounds = await page.evaluate(() => ({
          width: document.documentElement.scrollWidth,
          links: [...document.links].filter(a => a.innerText.trim()).map(a => a.getBoundingClientRect().right)
        }));
        assert.ok(bounds.width <= width, file + ' occupa ' + bounds.width + ' px a ' + width);
        assert.ok(bounds.links.length && bounds.links.every(right => right <= width + 1), file + ': collegamento fuori schermo');
      }
      await page.close();
    }
    console.log('PASS sette anteprime a 320, 360, 375 e 800 px, immagini bloccate.');
  } finally {
    if (browser) await browser.close();
    fs.rmSync(dir, {recursive:true, force:true});
  }
}
run().catch(error => { console.error(error); process.exitCode = 1; });
