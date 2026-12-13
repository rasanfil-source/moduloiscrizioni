const fs=require('node:fs'),assert=require('node:assert/strict');
const engine=require(process.env.MI_PLAYWRIGHT_MODULE||'playwright')[process.env.MI_BROWSER||'webkit'];
const js=fs.readFileSync('wordpress-plugin/modulo-iscrizioni/assets/portal-management.js','utf8');
const section=(a,b)=>js.slice(js.indexOf(a),js.indexOf(b,js.indexOf(a)));
(async()=>{
 const browser=await engine.launch({headless:true,executablePath:process.env.MI_BROWSER_PATH});
 try{
  const page=await browser.newPage({viewport:{width:390,height:840}});
  page.setDefaultTimeout(3500);
  const errors=[];
  page.on('pageerror',err=>errors.push(err.message));
  await page.setContent('<main id="host"></main><section id="content"><form data-adjust-due><input name="total"><input name="participant_id" value="1"><button>Rettifica</button></form><form data-change-options="0" data-shares-ready="1"><input data-share="1"><button type="submit">Ripartisci</button></form></section>');
  await page.addScriptTag({content:[
   "let busy=false,pending=false;const typeSelect={value:''},assignmentFilter={value:'all'},esc=String,types={single:{name:'Singola',prefix:'S',capacity:1}},admitted=[1,2].map(id=>({id,room:'S'+id,number:id,code:'A',name:'Persona '+id})),rooms=admitted.map(p=>({code:p.room,capacity:1,occupied:1,available:0}));",
   "window.saved=[];window.asked=[];window.previews=[];const booking={version:'v',participants:[{id:1,first_name:'Ada',last_name:'Rossi'}]},say=()=>{},mutate=(op,data)=>saved.push({op,data}),ask=async text=>{asked.push(text);return true},request=async(op,details)=>{const change=JSON.parse(details.data);previews.push(change);return {allocations:change.allocations,delta:0,before_total:null}};",
   section('const renderAssignments=()=>','assignmentFilter.onchange='),'renderAssignments();',
   section('function managementCents(','const emailContact ='),
   section('function readAmount(field)',"content.addEventListener('click',async e=>")
  ].join('\n')});
  assert.deepEqual(errors,[]);
  const selects=page.locator('[data-room-person]');
  await selects.first().selectOption('2');
  assert.equal(await selects.first().evaluate(el=>el.checkValidity()),false);
  await selects.last().selectOption('1');
  await page.locator('[data-room-assign-form]').evaluate(f=>f.requestSubmit());
  assert.deepEqual(await page.evaluate(()=>saved[0].data.map(c=>c.after)),['S2','S1']);
  for(const [selector,button] of [['[name=total]','Rettifica'],['[data-share]','Ripartisci']]){
   const field=page.locator(selector),submit=page.getByRole('button',{name:button});
   await field.fill('12xyz');await submit.click();
   assert.equal(await field.getAttribute('aria-invalid'),'true');
   await field.fill('1.200,50');await submit.click();
  }
  assert.deepEqual(errors,[]);
  assert.deepEqual(await page.evaluate(()=>[asked.length,previews.length,saved.length,saved[1].data.total_cents,saved[2].data.allocations[1]]),[2,1,3,120050,120050]);
  console.log('PASS scambio singole, rettifica e ripartizione con input italiano.');
 }finally{await browser.close();}
})().catch(err=>{console.error(err);process.exitCode=1;});
