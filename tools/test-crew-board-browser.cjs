const assert = require('node:assert/strict');
const { webkit } = require(process.env.MI_PLAYWRIGHT_MODULE);
(async () => {
  const browser = await webkit.launch({headless:true});
  try {
    const page = await browser.newPage({hasTouch:true});
    await page.route('https://equipaggi.test/',route=>route.fulfill({contentType:'text/html',body:'<details open></details>'}));
    await page.goto('https://equipaggi.test/');
    await page.addStyleTag({path:'wordpress-plugin/modulo-iscrizioni/assets/crew-board.css'});
    await page.addScriptTag({path:'wordpress-plugin/modulo-iscrizioni/assets/crew-board.js'});
    await page.evaluate(() => {
      const car = (id,driver,members) => ({driver_id:id,driver,editable:true,seats:2,assigned:members.length,reserved:0,available:2-members.length,members});
      const p={participant_id:3,name:'Maria Rossi',movable:true,state:'ASSIGNED',status:'Passaggio confermato'};
      window.saved=[];
      window.MIMountCrews(document.querySelector('details'),async()=>({version:'v',crews:[car(1,'Anna',[p]),car(2,'Bruno',[])]}),async payload=>{window.saved.push(payload);return {message:'Salvato'};},String,()=>true);
    });
    const source=page.locator('[data-person="3"]'),dest=page.locator('[data-car="2"]');
    await source.dragTo(dest);
    await dest.locator('[data-person]').waitFor();
    await page.getByText('Annulla ultima modifica').click();
    assert.equal(await source.locator('select,summary,button').count(),0);
    await source.focus();
    await page.keyboard.press('ArrowRight');
    await page.keyboard.press('Enter');
    const save=page.getByText('Salva spostamenti');
    page.once('dialog',d=>d.dismiss());await save.click();
    assert.equal(await page.evaluate(()=>window.saved.length),0);
    page.once('dialog',d=>d.accept());await save.click();
    await page.waitForFunction(()=>window.saved.length===1);
    assert.deepEqual(await page.evaluate(()=>JSON.parse(window.saved[0].data)),[{participant_id:3,from_driver:1,to_driver:2}]);
    console.log('PASS trascinamento, annullamento, tastiera, bozza e conferma.');
  } finally { await browser.close(); }
})().catch(e=>{console.error(e);process.exitCode=1;});
