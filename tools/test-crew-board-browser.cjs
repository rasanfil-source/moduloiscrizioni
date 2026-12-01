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
      const car = (id,driver,members,seats=2) => ({driver_id:id,driver,editable:true,seats,assigned:members.filter(x=>x.state==='ASSIGNED').length,reserved:members.filter(x=>x.state==='OFFERED').length,available:seats-members.length,members});
      const p={participant_id:3,name:'Maria Rossi',registration_id:3,driver_id:1,mode:'NEED',economic_mode:'FULL_PAYMENT',movable:true,state:'ASSIGNED',status:'Passaggio confermato'};
      window.saved=[];
      const independent=[{code:'TEST1',names:['Ada'],people:[{participant_id:5,registration_id:5,name:'Ada',mode:'OWN',economic_mode:'DEPOSIT_BALANCE',movable:true}]},{code:'TEST2',multiple:true,names:['Luca','Emma']}];
      window.MIMountCrews(document.querySelector('details'),async()=>({version:'v',crews:[car(1,'Anna',[p]),car(2,'Bruno',[]),{...car(4,'Carlo',[]),available:0},{independent}]}),async payload=>{window.saved.push(payload);return {message:'Salvato'};},String,()=>true,async()=>({message:'Ok'}));
    });
    const source=page.locator('[data-person="3"]'),dest=page.locator('[data-car="2"]');
    assert.deepEqual(await page.locator('.mi-crew-group').allTextContents(),['Ada','PrenotazioneLucaEmma']);
    await source.dispatchEvent('contextmenu',{bubbles:true,clientX:30,clientY:30});
    let cancelWarning='';page.once('dialog',dialog=>{cancelWarning=dialog.message();dialog.dismiss();});
    await page.getByRole('menuitem',{name:'Annulla prenotazione'}).evaluate(element=>element.click());
    assert.match(cancelWarning,/non riduce automaticamente gli importi/i);await page.keyboard.press('Escape');
    const bar=page.locator('.mi-crew-toolbar'),full=page.locator('[data-car="4"]');
    await source.dispatchEvent('dragstart',{dataTransfer:await page.evaluateHandle(()=>new DataTransfer())});
    assert.equal(await bar.isVisible(),true);
    const rect=await bar.boundingBox();assert.equal(Math.round(rect.y+rect.height),800);
    await full.dispatchEvent('dragover');assert.equal(await full.evaluate(el=>el.classList.contains('mi-drop-invalid')),true);
    await full.dispatchEvent('drop');await source.dispatchEvent('dragend');
    assert.equal(await full.locator('[data-person="3"]').count(),0);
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
    await page.locator('[data-add-seat="2"]').click();
    assert.equal(await page.locator('[data-car="2"]').getAttribute('data-free'),'3');
    assert.equal(await page.evaluate(()=>window.saved.length),1);
    await page.locator('[data-person="5"]').dragTo(page.locator('[data-car="2"]'));
    await page.locator('[data-car="2"] [data-person="5"]').waitFor();
    assert.equal(await page.locator('[data-car="2"] [data-person="5"]').count(),1);
    const staged=await page.locator('.mi-crew-toolbar').boundingBox();assert.equal(Math.round(staged.y+staged.height),800);
    page.once('dialog',d=>d.accept());await page.getByText('Conferma modifica equipaggi').click();
    await page.waitForFunction(()=>window.saved.length===2);
    assert.deepEqual(await page.evaluate(()=>JSON.parse(window.saved[1].data)),[{participant_id:5,from_driver:0,to_driver:2}]);
    assert.deepEqual(await page.evaluate(()=>JSON.parse(window.saved[1].seat_increases)),[{driver_id:2,seats:3}]);
    await page.close();}
    {
      const page=await browser.newPage({viewport:{width:1280,height:800}});
      await page.route('https://scambio.test/',route=>route.fulfill({contentType:'text/html',body:'<details open></details>'}));await page.goto('https://scambio.test/');
      await page.addStyleTag({path:'wordpress-plugin/modulo-iscrizioni/assets/crew-board.css'});await page.addScriptTag({path:'wordpress-plugin/modulo-iscrizioni/assets/crew-board.js'});
      await page.evaluate(()=>{const person=(id,driver)=>({participant_id:id,registration_id:id,driver_id:driver,name:'Persona '+id,mode:'NEED',state:'ASSIGNED',status:'Passaggio confermato',movable:true});const car=(id,member)=>({driver_id:id,driver:'Auto '+id,editable:true,seats:1,assigned:1,reserved:0,available:0,members:[member]});window.MIMountCrews(document.querySelector('details'),async()=>({version:'v',crews:[car(11,person(12,11)),car(21,person(22,21))]}),async()=>({message:'Salvato'}),String,()=>true);});
      await page.locator('[data-person="12"]').dragTo(page.locator('[data-car="21"]'));await page.locator('[data-car="21"] [data-person="12"]').waitFor();
      assert.match(await page.locator('[data-crews-status]').textContent(),/sovraccapienza/i);assert.equal(await page.getByText('Conferma modifica equipaggi').isDisabled(),true);
      await page.locator('[data-person="22"]').dragTo(page.locator('[data-car="11"]'));await page.locator('[data-car="11"] [data-person="22"]').waitFor();
      assert.doesNotMatch(await page.locator('[data-crews-status]').textContent(),/sovraccapienza/i);assert.equal(await page.getByText('Conferma modifica equipaggi').isDisabled(),false);await page.close();
    }
    console.log('PASS trascinamento, annullamento, tastiera, bozza, posto aggiuntivo e conferma combinata.');
  } finally { await browser.close(); }
})().catch(e=>{console.error(e);process.exitCode=1;});
