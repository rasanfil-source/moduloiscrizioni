import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';
import test from 'node:test';

const script = readFileSync(new URL('../modulo-iscrizioni/assets/portal-management.js', import.meta.url), 'utf8');
const preferences = script.slice(script.indexOf('  const registrationSortOptions'), script.indexOf('  function registrationSortMenu'));

test('ricerca e ordinamento locali conservano stato, camere numeriche e pagina del server', () => {
  const start = script.indexOf('const query=listContext.query.trim()');
  const code = script.slice(start, script.indexOf('exportRows=all;', start));
  const people = [
    {id:1, room:'D10', name:'Anna', email:'a@example.invalid', status:'CONFIRMED'},
    {id:2, room:'D1', name:'Bea', phone:'331222', status:'CANCELLED'},
    {id:3, room:'D2', name:'Carlo', status:'CONFIRMED'}
  ];
  const match = () => true;
  const run = (options = {}, server = false) => runInNewContext(code + '\n({list,total})', {
    data: server ? {server_paging:true} : {people},
    pageRows: people, pageTotal: 61,
    listContext: {query:'', view:'people', filter:'all', shown:30, sort:'room', ...options},
    personLogistics:match, deadlineMatch:match, requestMatch:match
  });
  const ids = result => Array.from(result.list, p => p.id);
  assert.deepEqual(ids(run({includeClosed:true})), [3,1,2]);
  assert.deepEqual(ids(run({direction:'desc'})), [1,3]);
  assert.deepEqual(ids(run({query:' A@EXAMPLE '})), [1]);
  assert.deepEqual(ids(run({query:'331222'})), []);
  assert.deepEqual(ids(run({query:'331222', state:'CANCELLED'})), [2]);
  const first = run({shown:1});
  assert.equal(first.total, 2);
  assert.deepEqual(ids(first), [3]);
  const page = run({query:'server', shown:1}, true);
  assert.equal(page.total, 61);
  assert.deepEqual(ids(page), [1,2,3]);
});

test('stampa: titolo e filtri restano testo e le righe non alterano la struttura', () => {
  const panels = readFileSync(new URL('../modulo-iscrizioni/templates/portal-management-panels.php', import.meta.url), 'utf8');
  const root = {querySelector: () => ({innerHTML: panels.split('data-mi-panel="print-list">')[1].split('</template>')[0]})};
  const render = runInNewContext(script.match(/const esc = v => .*;/)[0] +
    script.slice(script.indexOf('function fillPanel'), script.indexOf('function renderAccommodationPreview')) +
    script.slice(script.indexOf('function printTable'), script.indexOf('  const ask=')) + '\nprintTable');
  const html = render(root, false, {title:'<Evento>', filters:'A & B {{title}}', count:1, unit:'persone'},
    '<th>Nome</th>', '<tr><td>$&</td></tr>');
  assert.match(html, /&lt;Evento&gt;/);
  assert.match(html, /A &amp; B {{title}}/);
  assert.ok(html.includes('<tbody><tr><td>$&</td></tr></tbody>'));
});

test('payment filter excludes unknown totals but preserves known balances with inconsistent deposits', () => {
  const filter = script.match(/const depositMatch=x=>[^\n]+/)[0];
  const accepts = (row, deposit = 'settled') => runInNewContext(filter + '\ndepositMatch(row)', {row, listContext:{deposit}});
  const row = {status:'PENDING_PAYMENT', balance:0, paid:0, totals_known:false, economics_known:false};
  assert.equal(accepts(row), false);
  assert.equal(accepts(row, ''), true);
  assert.equal(accepts({...row, totals_known:true}), true);
  assert.equal(accepts({...row, totals_known:true, balance:10000}), false);
  assert.equal(accepts({...row, totals_known:true, balance:10000}, 'unpaid'), true);
  assert.equal(accepts({status:'CONFIRMED', balance:0, paid:10000}), true);
});

test('registration ordering defaults to newest first and retains explicit choices', () => {
  for (const stored of [null, '', 'invalid', 'name', 'created_at']) {
    const localStorage = { getItem: () => stored };
    assert.equal(runInNewContext(preferences + '\nreadRegistrationSort()', { localStorage }), stored === 'name' ? 'name' : 'created_at');
  }
  const localStorage = { getItem() { throw new Error('Storage disabled'); } };
  assert.equal(runInNewContext(preferences + '\nreadRegistrationSort()', { localStorage }), 'created_at');
  let saved;
  runInNewContext(preferences + '\nsaveRegistrationSort("name")', { localStorage: { setItem: (key, value) => { saved = [key, value]; } } });
  assert.deepEqual(saved, ['mi-registration-sort', 'name']);
});

test('both event views initialize from the same sorting preference', () => {
  assert.match(script, /allSort=readRegistrationSort\(\)/);
  assert.match(script, /let listContext=\{[^\n]*sort:readRegistrationSort\(\)/);
  assert.match(script, /if\(listEvent!==event\)\{listContext=\{[^\n]*sort:readRegistrationSort\(\)/);
});

test('attendance switches to surname before paging without overwriting the saved preference', () => {
  let writes=0;
  const context={sort:'created_at',direction:'desc',shown:90,query:'Rossi'};
  const env={context,localStorage:{getItem:()=> 'created_at',setItem:()=>writes++}};
  const apply=available=>runInNewContext(preferences+'\napplyAttendanceSort(context,'+available+')',{...env});
  apply(false);
  assert.equal(context.sort,'created_at');
  assert.equal(context.shown,90);
  apply(true);
  assert.equal(context.sort,'name');
  assert.equal(context.direction,'asc');
  assert.equal(context.shown,30);
  assert.equal(context.query,'Rossi');
  // Aggiornare o salvare le presenze conserva la successiva scelta manuale dell'ordine.
  context.sort='created_at';context.direction='desc';context.shown=60;
  apply(true);
  assert.equal(context.sort,'created_at');
  assert.equal(context.shown,60);
  apply(false);
  assert.equal(context.sort,'created_at');
  assert.equal(context.direction,'desc');
  apply(true);
  assert.equal(context.sort,'name');
  assert.equal(writes,0);
  const initial={sort:'created_at',direction:'desc',shown:30};
  runInNewContext(preferences+'\napplyAttendanceSort(context,true)',{...env,context:initial});
  assert.equal(initial.sort,'name');
  assert.equal(initial.direction,'asc');
  assert.ok(script.indexOf('applyAttendanceSort(listContext,data.attendance_availability?.available)')<script.indexOf("request('list_page'"));
});

test('Prima pagina: riuso solo con filtri, ordinamento e dimensione coerenti',()=>{
  const {initialPage,initialContext,applyAttendanceSort}=runInNewContext(preferences+';({initialPage,initialContext,applyAttendanceSort})');
  const current={view:'people',sort:'created_at',shown:30,filter:'all'};
  const page={version:'v',fingerprint:'f',context:{view:'people',sort:'created_at',direction:'desc'},total:31,offset:0,limit:30,rows:Array(30).fill({})};
  assert.equal(initialPage(page,current),page);
  assert.equal(initialPage(undefined,current),null);
  for (const change of [{query:'x'},{state:'CONFIRMED'},{filter:'requests'},{deposit:'partial'},{deadline:'expired'},
    {room:'A'},{requests:'yes'},{service:'bus'},{orderService:'bus'},{includeClosed:true},{shown:60},{direction:'asc'},{view:'orders'}]){
    assert.equal(initialPage(page,{...current,...change}),null);
  }
  for(const change of [{version:null},{fingerprint:null},{offset:30},{limit:200},{total:20},{rows:[]}]){
    assert.equal(initialPage({...page,...change},current),null);
  }
  applyAttendanceSort(current,true);
  assert.equal(initialPage(page,current),null);
  const byName={...page,context:{view:'people',sort:'name',direction:'asc'}};
  assert.equal(initialPage(byName,current),byName);
  assert.equal(JSON.stringify(initialContext({...current,shown:60})),JSON.stringify(byName.context));
  assert.equal(initialPage({...byName,rows:[],total:0},current)?.total,0);
});
