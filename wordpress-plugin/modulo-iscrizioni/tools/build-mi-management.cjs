// I frammenti condividono la chiusura del portale. Non vanno accodati in WordPress.
const fs=require('node:fs');
const path=require('node:path');
const vm=require('node:vm');
const root=path.resolve(__dirname,'..');
const dir=path.join(root,'src','management');
const used=new Set();
function expand(name){
  if(used.has(name))throw Error('Inclusione doppia o circolare: '+name);
  used.add(name);
  return fs.readFileSync(path.join(dir,name),'utf8').replace(/\r\n/g,'\n')
    .replace(/^ *\/\/ @include ([a-z0-9-]+\.js)\n/gm,(_,child)=>expand(child));
}
const code=expand('management-core.js');
new vm.Script(code,{filename:'portal-management.js'});
for(const file of fs.readdirSync(dir)){
  if(file.endsWith('.js')&&!used.has(file))throw Error('Sorgente non incluso: '+file);
}
const dest=path.join(root,'assets','portal-management.js');
if(process.argv.includes('--check')){
  if(fs.readFileSync(dest,'utf8').replace(/\r\n/g,'\n')!==code)throw Error('Rigenerare '+dest);
}else fs.writeFileSync(dest,code);
