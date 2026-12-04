import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';

test('un errore prima della verifica della richiesta resta nei log', () => {
  const logged = [];
  const context = vm.createContext({console: {error: (...args) => logged.push(args)}});
  vm.runInContext(readFileSync(new URL('../src/WebApp.gs', import.meta.url), 'utf8'), context);
  context.creaRispostaJson_ = value => value;
  const response = context.doPost({postData: {contents: '{'}});
  assert.deepEqual({...response}, {ok: false, error: 'REQUEST_FAILED'});
  assert.equal(logged.length, 1);
});
