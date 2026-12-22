process.chdir(require('node:path').resolve(__dirname, '../modulo-iscrizioni'));
// Eseguire dalla radice plugin. DOM minimo per testare gli stati, senza CSS.
const fs=require('node:fs'),vm=require('node:vm'),assert=require('node:assert/strict');
class Element {
  constructor(tag){this.tag=tag;this.nodes=[];this.dataset={};this.handlers={};this.selectedIndex=0;this.isConnected=true;}
  setAttribute(k,v){this[k]=v;}
  append(...items){this.nodes.push(...items);}
  replaceChildren(...items){this.nodes=items;}
  addEventListener(name,fn){this.handlers[name]=fn;}
  set innerHTML(x){throw Error('HTML dinamico vietato');}
  all(tag){return [...(this.tag===tag?[this]:[]),...this.nodes.flatMap(x=>x.all(tag))];}
}
const min = process.argv.includes('--min');
const js=fs.readFileSync(min?'assets/min/portal-management.js':'assets/portal-management.js','utf8');
const start=js.indexOf('function roomDiagnostics(');
assert(start>0);
const src=js.slice(start,js.indexOf('function notifyPayment(',start)).trim();
const create=vm.runInNewContext('('+src+')',{document:{createElement:t=>new Element(t)}});
const flush=()=>new Promise(resolve=>setImmediate(resolve));
(async()=>{
 let called=0,active=true;
 const person={level:'info',issues:{unassigned:'Da assegnare'},name:'<img onerror=alert(1)>',type:'Singola',order:'A123',number:2,booking:'CONFIRMED'};
 const data={alerts:[{level:'critical',text:'301 su 300'}],people:Array.from({length:25},()=>({...person,context:true})),payments:true,minutes:30,enforced:true,checked:'10:00'};
 data.people.push({...person,level:'critical',issues:{capacity:'Capienza superata'},order:'B007'});
 let load=async()=>data;
 const panel=create(()=>{called++;return load()},()=>active);
 assert.equal(called,0);
 const toggle=async open=>{panel.open=open;panel.handlers.toggle();await flush()};
 await toggle(true);assert.equal(called,1);
 assert.equal(panel.all('li').length,20);
 assert.equal(panel.all('strong')[0].textContent,person.name);
 const first=panel.all('button').find(b=>b.dataset.open);
 assert.equal(first.dataset.open,'B007');assert.equal(first.dataset.personFocus,'2');
 const more=panel.all('button').at(-1);more.onclick();
 assert.equal(panel.all('li').length,26);assert(more.hidden);
 const filter=panel.all('select')[0];filter.selectedIndex=1;filter.onchange();
 assert.equal(panel.all('li').length,1);
 filter.selectedIndex=2;filter.onchange();assert.equal(panel.all('li').length,20);
 const refresh=panel.all('button')[0];
 load=async()=>{throw Error('Errore di rete')};await refresh.onclick();
 assert.equal(panel.all('li').length,0);assert.equal(panel.all('span')[0].textContent,'Errore di rete');
 load=async()=>({...data,people:[],alerts:[],payments:false});
 await refresh.onclick();assert(panel.all('p').some(p=>p.textContent.includes('permesso')));
 let resolve;load=()=>new Promise(done=>{resolve=done});
 const old=refresh.onclick();await toggle(false);resolve(data);await old;
 assert.equal(panel.all('li').length,0);
 load=async()=>data;await toggle(true);assert.equal(panel.all('li').length,20);
 load=()=>new Promise(done=>{resolve=done});
 const stale=refresh.onclick();active=false;resolve(data);await stale;
 assert.equal(panel.all('li').length,0);
 console.log('OK • apertura, ordinamento, testo, link, filtri, pagine, errore, ripresa, permessi, chiusura e risposta tardiva');
})().catch(err=>{console.error(err);process.exitCode=1});
