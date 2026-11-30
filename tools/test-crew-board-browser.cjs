const assert = require('node:assert/strict');
const { webkit } = require(process.env.MI_PLAYWRIGHT_MODULE);
(async () => {
  const browser = await webkit.launch({headless:true});
  try {
    for(const width of [390,1280]){
    const page = await browser.newPage({hasTouch:true,viewport:{width,height:800}});
    await page.route('https://equipaggi.test/',route=>route.fulfill({contentType:'text/html',body:'<details open></details>'}));
    await page.goto('https://equipaggi.test/');
    await page.addStyleTag({path:'wordpress-plugin/modulo-iscrizioni/assets/crew-board.css'});
    await page.addScriptTag({path:'wordpress-plugin/modulo-iscrizioni/assets/crew-board.js'});
    await page.evaluate(() => {
      const car = (id,driver,members) => ({driver_id:id,driver,editable:true,seats:2,assigned:members.length,reserved:0,available:2-members.length,members});
      const p={participant_id:3,name:'Maria Rossi',movable:true,state:'ASSIGNED',status:'Passaggio confermato'};
      window.saved=[];
      const independent=[{code:'TEST1',names:['Ada']},{code:'TEST2',multiple:true,names:['Luca','Emma']}];
      window.MIMountCrews(document.querySelector('details'),async()=>({version:'v',crews:[car(1,'Anna',[p]),car(2,'Bruno',[]),{...car(4,'Carlo',[]),available:0},{independent}]}),async payload=>{window.saved.push(payload);return {message:'Salvato'};},String,()=>true);
    });
    const source=page.locator('[data-person="3"]'),dest=page.locator('[data-car="2"]');
    assert.deepEqual(await page.locator('.mi-crew-group').allTextContents(),['Ada','PrenotazioneLucaEmma']);
    const bar=page.locator('.mi-crew-toolbar'),full=page.locator('[data-car="4"]');
    await source.dispatchEvent('dragstart',{dataTransfer:await page.evaluateHandle(()=>new DataTransfer())});
    assert.equal(await bar.isVisible(),true);
    const rect=await bar.boundingBox();assert.equal(Math.round(rect.y+rect.height),800);
    await full.dispatchEvent('dragover');assert.equal(await full.evaluate(el=>el.classList.contains('mi-drop-invalid')),true);
    await full.dispatchEvent('drop');await source.dispatchEvent('dragend');
    assert.equal(await full.locator('[data-person]').count(),0);
    await source.dragTo(dest);
    await dest.locator('[data-person]').waitFor();
    await page.getByRole('button',{name:'Annulla',exact:true}).click();
    assert.equal(await source.locator('select,summary,button').count(),0);
    await source.focus();
    await page.keyboard.press('ArrowRight');
    await page.keyboard.press('Enter');
    const save=page.getByText('Conferma modifica equipaggi');
    page.once('dialog',d=>d.dismiss());await save.click();
    assert.equal(await page.evaluate(()=>window.saved.length),0);
    page.once('dialog',d=>d.accept());await save.click();
    await page.waitForFunction(()=>window.saved.length===1);
    assert.deepEqual(await page.evaluate(()=>JSON.parse(window.saved[0].data)),[{participant_id:3,from_driver:1,to_driver:2}]);
    await page.close();}
    console.log('PASS trascinamento, annullamento, tastiera, bozza e conferma.');
  } finally { await browser.close(); }
})().catch(e=>{console.error(e);process.exitCode=1;});
