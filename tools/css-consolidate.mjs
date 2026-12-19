import fs from 'node:fs';
import { consolidate } from './asset-build/consolidate.mjs';

const root = new URL('../wordpress-plugin/modulo-iscrizioni/assets/', import.meta.url);
const files = ['portal.css', 'portal-management.css', 'public.css', 'public-balance.css'];

const dryRun = process.argv.includes('--dry-run');
const results = files.map(name => {
  const path = new URL(name, root);
  const source = fs.readFileSync(path, 'utf8');
  return { path, name, ...consolidate(source) };
});
for (const {path, name, merged, css} of results) {
  if (merged && !dryRun) fs.writeFileSync(path, css);
  console.log(`${name}: ${merged} blocchi consecutivi ${dryRun ? 'da consolidare' : 'consolidati'}`);
}
