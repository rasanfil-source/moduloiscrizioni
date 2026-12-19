import test from 'node:test';
import assert from 'node:assert/strict';
import { consolidate } from '../../tools/asset-build/consolidate.mjs';

test('mantiene precedenza, fallback e valori contenenti punti e virgola', () => {
  const result = consolidate('a{color:red!important;display:block;margin-left:4px}a{margin:0;color:blue;display:grid;content:"a;b"}');
  assert.equal(result.css, 'a{color:red!important;display:block;margin-left:4px;margin:0;color:blue;display:grid;content:"a;b"}');
});

test('rispetta commenti, ordine, font e regole annidate', () => {
  const css = '@font-face{font-family:a}@font-face{font-family:b}a{x:1}/* pausa */a{x:2}b{x:3}a{x:4}a{b{x:5}}';
  assert.equal(consolidate(css).css, css);
});

test('unisce solo media consecutivi identici e conserva tutte le dichiarazioni', () => {
  const result = consolidate('@media screen{a{x:1}}@media screen{a{x:2}}@media print{a{x:3}}');
  assert.equal(result.css, '@media screen{a{x:1;x:2}}@media print{a{x:3}}');
  assert.equal(consolidate(result.css).merged, 0);
  assert.throws(() => consolidate('a{color:red'));
});
