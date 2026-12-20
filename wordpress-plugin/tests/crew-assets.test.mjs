import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';
const read = file => fs.readFileSync(new URL('../modulo-iscrizioni/assets/'+file,import.meta.url),'utf8');
const source = read('portal-management.js');
const manifest = JSON.parse(read('min/manifest.json'));
test('Equipaggi: URL indipendenti, fallback misto e markup precedente',()=>{
  const base='https://cdn.test/plugin/assets/';
  const resolve = path=>vm.runInNewContext(source.slice(source.indexOf('  function crewAsset'),source.indexOf('  function createTravelCrewsPanel'))+';crewAsset',{URL,crewScript:base+path+'portal-management.js?mi_asset=aaaaaaaaaaaaaaaa&ver=3.29.37'});
  for(const path of ['','min/']){
    const asset=resolve(path);
    for(const ext of ['css','js']){
      const file='crew-board.'+ext;
      const version='mi_asset='+manifest[file].hash.slice(0,16);
      assert.equal(asset(ext,version),base+'min/'+file+'?'+version);
      assert.equal(asset(ext,'ver=3.29.37'),base+file+'?ver=3.29.37');
      assert.equal(asset(ext,undefined),base+path+file+'?ver=3.29.37');
      assert.equal(asset(ext,'https://other.test/x'),asset(ext,undefined));
    }
  }
});
test('Equipaggi: apertura differita, stile unico e rotazione indipendente',async()=>{
  const imports=[], links=[];
  const document={currentScript:{src:'https://test.invalid/assets/min/portal-management.js?mi_asset=aaaaaaaaaaaaaaaa'},
    createElement:()=>({dataset:{},append(){},addEventListener(_,fn){this.toggle=fn;},removeEventListener(){}}),
    querySelector:()=>links[0],head:{append:link=>links.push(link)}};
  const code=source.slice(source.indexOf('  const crewScript'),source.indexOf('  const registrationSortOptions')).replace('await import(','await mockImport(');
  const create=vm.runInNewContext(code+';createTravelCrewsPanel',{document,URL,panelFragment(){},MIMountCrews(){},mockImport:url=>imports.push(url)});
  const version=n=>'mi_asset='+String(n).repeat(16);
  for(const [js,css] of [[1,2],[3,2],[3,4]]){
    const panel=create({dataset:{crewJs:version(js),crewCss:version(css)}},null,null,()=>true);
    const count=imports.length;
    await panel.toggle();
    assert.equal(imports.length,count);
    panel.open=true;await panel.toggle();
    assert.equal(links.length,1);
    assert.ok(links[0].href.endsWith('crew-board.css?'+version(css)));
    assert.ok(imports.at(-1).endsWith('crew-board.js?'+version(js)));
  }
});
