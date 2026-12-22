'use strict';
// I file CSS sono concatenati in ordine esplicito, senza aggiungere @import o nuove richieste.
const path = require('node:path');
const fs = require('node:fs');
const {createHash} = require('node:crypto');
const pages = ['portal','portal-management','portal-payments','public','public-balance'];
const normalize = s => s.replace(/\r\n/g,'\n');
const digest = s => createHash('sha256').update(s).digest('hex');
const read = f => fs.readFileSync(f,'utf8');
function validate(css, file) {
  if (!css.trim() || !css.endsWith('\n') || /[\r\uFEFF\0]/.test(css)) throw Error('Formato CSS: '+file);
  const stack=[];
  const pairs={')':'(',']':'[','}':'{'};
  // Controllo strutturale, il minificatore convalida la sintassi completa.
  for(let i=0;i<css.length;i++) {
    const ch=css[i];
    if(ch==='\\'){i++;continue;}
    if(ch==='/' && css[i+1]==='*'){
      const end=css.indexOf('*/',i+2);
      if(end<0) throw Error('Commento aperto: '+file);
      i=end+1;continue;
    }
    if(ch==='"' || ch==="'"){
      for(i++;i<css.length && css[i]!==ch;i++){
        if(css[i]==='\\')i++;
        else if(css[i]==='\n')throw Error('Stringa CSS: '+file);
      }
      if(i>=css.length)throw Error('Stringa aperta: '+file);
      continue;
    }
    if(ch==='@' && /^@(import|charset)\b/i.test(css.slice(i)))throw Error('Direttiva esterna: '+file);
    if('([{'.includes(ch))stack.push(ch);
    if(pairs[ch] && stack.pop()!==pairs[ch])throw Error('Delimitatore: '+file);
  }
  if(stack.length)throw Error('Blocco incompleto: '+file);
}
function compose(base,name) {
  if(!pages.includes(name))throw Error('Foglio sconosciuto');
  const dir=path.join(base,'src','styles',name);
  const order=JSON.parse(read(path.join(dir,'order.json')));
  const entries=fs.readdirSync(dir,{withFileTypes:true});
  if(!Array.isArray(order)||!order.length||new Set(order).size!==order.length)throw Error('Ordine vuoto o doppio: '+name);
  const present=new Set();
  for(const entry of entries){
    if(!entry.isFile() || (entry.name!=='order.json'&&!order.includes(entry.name)))throw Error('Sorgente fuori indice: '+entry.name);
    present.add(entry.name);
  }
  return order.map(file=>{
    if(typeof file!=='string'|| !/^[a-z0-9-]+\.css$/.test(file)||!present.has(file))throw Error('Modulo non valido: '+file);
    const css=normalize(read(path.join(dir,file)));
    validate(css,file);
    return css;
  }).join('');
}
function run(base,mode='--check'){
  if(!['--check','--write','--check-assets'].includes(mode))throw Error('Modalità sconosciuta');
  const assets=path.join(base,'assets');
  const manifest=mode==='--check-assets' && JSON.parse(read(path.join(assets,'min','manifest.json')));
  const builds=pages.map(name=>{
    const f=name+'.css',dest=path.join(assets,f);
    const css=compose(base,name);
    const original=fs.existsSync(dest)?read(dest):null;
    const changed=original===null||normalize(original)!==css;
    if(changed&&mode!=='--write')throw Error('CSS divergente: '+f+' — verificare le modifiche locali');
    if(manifest){
      const m=manifest[f];
      if(m?.file!=='min/'+f||m.source!==digest(original)||m.hash!==digest(fs.readFileSync(path.join(assets,m.file))))
        throw Error('Manifest o minificato incoerente: '+f);
    }
    return {dest,changed,css};
  });
  for (const {changed,dest,css} of builds)if(changed)fs.writeFileSync(dest,css);
}
if(require.main===module){
  if(process.argv.length>3)throw Error('Usare --check, --write o --check-assets');
  run(path.resolve(__dirname,'..'),process.argv[2]);
  console.log('OK CSS: '+pages.join(', '));
}
module.exports={pages,compose,run,validate};
