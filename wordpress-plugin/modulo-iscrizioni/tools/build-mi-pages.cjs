'use strict';
// I due entry point restano script classici. L'ordine fa parte del contratto con il DOM.
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const crypto = require('node:crypto');
const root = path.resolve(__dirname, '..');
const pages = ['portal', 'public-balance'];
const normalize = text => text.replace(/\r\n/g, '\n');
const digest = data => crypto.createHash('sha256').update(data).digest('hex');

function compose(base, page) {
  if (!pages.includes(page)) throw Error('Pagina sconosciuta');
  const dir = path.join(base, 'src', page);
  const files = fs.readdirSync(dir, {withFileTypes:true});
  const names = new Set();
  for (const file of files) {
    if (!file.name.endsWith('.js') && !file.isDirectory()) continue;
    if (!file.isFile() || !/^[a-z0-9-]+\.js$/.test(file.name)) throw Error('Sorgente inatteso: ' + file.name);
    names.add(file.name);
  }
  const seen = new Set();
  function expand(name) {
    if (!names.has(name)) throw Error('Modulo assente: ' + name);
    if (seen.has(name)) throw Error('Inclusione doppia o circolare: ' + name);
    seen.add(name);
    const text = normalize(fs.readFileSync(path.join(dir, name), 'utf8'));
    if (!text.trim() || !text.endsWith('\n') || text.includes('\r') || text.startsWith('\uFEFF'))
      throw Error('Controllare contenuto, BOM e fine riga di ' + name);
    return text.replace(/^[ \t]*\/\/[ \t]*@include[^\n]*\n/gm, line => {
      const match = /^[ \t]*\/\/ @include ([a-z0-9-]+\.js)\n$/.exec(line);
      if (!match) throw Error('Direttiva non valida in ' + name);
      return expand(match[1]);
    });
  }
  const code = expand(page + '-core.js');
  for (const file of names) if (!seen.has(file)) throw Error('Modulo escluso: ' + file);
  new vm.Script(code, {filename:page + '.js'});
  return code;
}

function run(base, mode) {
  if (!['--check', '--check-assets', '--write'].includes(mode)) throw Error('Usare --check, --check-assets o --write');
  const assets = path.join(base, 'assets');
  const manifest = mode === '--check-assets' && JSON.parse(fs.readFileSync(path.join(assets, 'min', 'manifest.json'), 'utf8'));
  // Validare entrambe le pagine prima di scrivere il primo file.
  const outputs = pages.map(page => {
    const name = page + '.js';
    const dest = path.join(assets, name);
    const code = compose(base, page);
    const old = fs.existsSync(dest) ? fs.readFileSync(dest,'utf8') : null;
    const same = old !== null && normalize(old) === code;
    if (!same && mode !== '--write') throw Error('Bundle divergente: ' + name + '. Verificare le varianti locali prima di rigenerare.');
    if (manifest) {
      const entry = manifest[name];
      if (entry?.file !== 'min/' + name) throw Error('Manifest incompleto: ' + name);
      const min = fs.readFileSync(path.join(assets, entry.file));
      if (digest(Buffer.from(old)) !== entry.source || digest(min) !== entry.hash)
        throw Error('Hash non coerenti: ' + name + '. Controllare anche le terminazioni LF/CRLF.');
      new vm.Script(min.toString('utf8'), {filename:entry.file});
    }
    return {dest,code,same};
  });
  for (const {dest,code,same} of outputs) if (!same) fs.writeFileSync(dest,code,'utf8');
}
if (require.main === module) {
  if (process.argv.length > 3) throw Error('Specificare una sola modalità');
  run(root, process.argv[2] || '--check');
  console.log('OK portal.js + public-balance.js');
}
module.exports = {compose,run};
