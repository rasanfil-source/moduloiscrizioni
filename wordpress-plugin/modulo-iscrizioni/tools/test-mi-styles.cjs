'use strict';
const fs=require('node:fs'),path=require('node:path'),os=require('node:os');
const {test}=require('node:test');
const assert=require('node:assert/strict');
const {run,compose,pages,validate}=require('./build-mi-styles.cjs');
const base=path.resolve(__dirname,'..');
function temp(t){
  const dir=fs.mkdtempSync(path.join(os.tmpdir(),'mi-css-'));
  t.after(()=>fs.rmSync(dir,{recursive:true,force:true}));
  fs.cpSync(path.join(base,'src/styles'),path.join(dir,'src/styles'),{recursive:true});
  fs.mkdirSync(path.join(dir,'assets'));
  return dir;
}
test('i cinque fogli sono allineati',()=>run(base,'--check'));
test('ricostruzione e nessuna riscrittura su seconda esecuzione',t=>{
  const dir=temp(t);
  run(dir,'--write');
  for(const name of pages){
    const f=path.join(dir,'assets',name+'.css');
    assert.equal(fs.readFileSync(f,'utf8'),fs.readFileSync(path.join(base,'assets',name+'.css'),'utf8').replace(/\r\n/g,'\n'));
    fs.utimesSync(f,1000,1000);
  }
  run(dir,'--write');
  for(const name of pages)assert.equal(fs.statSync(path.join(dir,'assets',name+'.css')).mtimeMs,1000000);
});
test('modifica di modulo non ricomposta',t=>{
  const dir=temp(t);run(dir,'--write');
  fs.appendFileSync(path.join(dir,'src/styles/portal/events.css'),'/* prova */\n');
  assert.throws(()=>run(dir,'--check'),/divergente/);
  run(dir,'--write');run(dir,'--check');
});
test('origine sconosciuta, orfana, doppia, mancante o esterna',t=>{
  const dir=temp(t),idx=path.join(dir,'src/styles/portal/order.json');
  const list=JSON.parse(fs.readFileSync(idx));
  assert.throws(()=>compose(dir,'altro'),/sconosciuto/);
  for(const bad of [list.slice(1),[...list,list[0]],[...list,'manca.css'],[...list,'../x.css']]){
    fs.writeFileSync(idx,JSON.stringify(bad));
    assert.throws(()=>compose(dir,'portal'));
  }
});
test('nessuna uscita parziale se un modulo finale contiene errori',t=>{
  const dir=temp(t);
  fs.appendFileSync(path.join(dir,'src/styles/public-balance/fields.css'),'.test{\n');
  assert.throws(()=>run(dir,'--write'),/incompleto/);
  assert.deepEqual(fs.readdirSync(path.join(dir,'assets')),[]);
});
test('stringhe, commenti e parentesi',()=>{
  validate('a{content:"}";color:var(--x,#fff)}/* } */\n','example');
  for(const text of ['/* x','a{content:"x','a{color:var(--x]}','@import "x";','@charset "UTF-8";','a{}'])
    assert.throws(()=>validate(text+'\n'.repeat(Number(text!=='a{}')),'bad'));
});
test('rileva asset minificati divergenti',t=>{
  const dir=temp(t);run(dir,'--write');
  const min=path.join(dir,'assets/min');fs.mkdirSync(min);
  const manifest={};
  const hash=s=>require('node:crypto').createHash('sha256').update(s).digest('hex');
  for(const name of pages){
    const f=name+'.css',data=fs.readFileSync(path.join(dir,'assets',f));
    fs.writeFileSync(path.join(min,f),data);
    manifest[f]={file:'min/'+f,hash:hash(data),source:hash(data)};
  }
  fs.writeFileSync(path.join(min,'manifest.json'),JSON.stringify(manifest));
  run(dir,'--check-assets');
  fs.appendFileSync(path.join(min,'portal.css'),'X');
  assert.throws(()=>run(dir,'--check-assets'),/incoerente/);
});
