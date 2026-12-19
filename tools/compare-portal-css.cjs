// Input: directory of trusted, synthetic MI_Portal::render() fragments.
const fs = require('node:fs');
const path = require('node:path');
const playwright = require(process.env.MI_PLAYWRIGHT_MODULE || 'playwright');
const assets = path.resolve(__dirname, '../wordpress-plugin/modulo-iscrizioni/assets');
const read = file => fs.readFileSync(file, 'utf8');
const css = ['', 'min'].map(dir => ['ui-tokens', 'portal'].map(name =>
  read(path.join(assets, dir, name + '.css'))).join('\n'));

async function main() {
  const browser = process.env.MI_BROWSER_ENGINE
    ? await playwright[process.env.MI_BROWSER_ENGINE].launch()
    : await playwright.chromium.launch({channel: process.env.MI_BROWSER_CHANNEL || 'msedge'});
  try {
    for (const width of [390, 1366]) {
      const page = await browser.newPage({viewport: {width, height: 844}});
      await page.route('**/*', route => route.abort());
      for (const view of ['create', 'events', 'card']) {
        const html = read(path.join(process.argv[2], view + '-base.html'));
        await page.setContent('<!doctype html><meta http-equiv="Content-Security-Policy" content="default-src \'none\'; style-src \'unsafe-inline\'"><style></style>' + html);
        await page.locator('main.mi-portal').waitFor();
        const medians = await page.evaluate(styles => {
          const sheet = document.querySelector('style');
          const samples = [[], []];
          for (let i = 0; i < 22; i++) {
            for (const index of [i % 2, 1 - i % 2]) {
              sheet.textContent = '';
              void document.body.offsetHeight;
              const start = performance.now();
              sheet.textContent = styles[index];
              void document.body.offsetHeight;
              if (i >= 2) samples[index].push(performance.now() - start);
            }
          }
          return samples.map(values => {
            values.sort((a,b) => a-b);
            return ((values[9] + values[10])/2).toFixed(2);
          });
        }, css);
        const shots = [];
        for (const style of css) {
          await page.evaluate(value => { document.querySelector('style').textContent = value; }, style);
          shots.push(await page.screenshot({fullPage:true, animations:'disabled'}));
        }
        const identical = shots[0].equals(shots[1]);
        console.log(width, view, medians, identical, await page.evaluate(() => document.documentElement.scrollWidth));
        if (!identical) process.exitCode = 1;
      }
      await page.close();
    }
  } finally { await browser.close(); }
}
main().catch(error => { console.error(error); process.exitCode = 1; });
