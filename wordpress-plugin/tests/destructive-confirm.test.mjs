import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';

const script = readFileSync(new URL('../modulo-iscrizioni/assets/form-submit.js', import.meta.url), 'utf8');

for (const accepted of [true, false]) {
  test('conferma distruttiva nel wizard, risposta ' + accepted, async () => {
    let capture;
    let blocked = false;
    let stopped = false;
    const document = { addEventListener(type, handler, useCapture) { if (useCapture) capture = handler; } };
    let submitted=0;
    const window = { MIDialog: { async confirm(message) { assert.equal(message, 'Eliminare?'); return accepted; } } };
    vm.runInNewContext(script, { window, document });
    const event={
      target: { requestSubmit(){submitted++;}, matches: selector => selector === 'form[data-mi-confirm]', dataset: { miConfirm: 'Eliminare?' } },
      preventDefault() { blocked = true; },
      stopImmediatePropagation() { stopped = true; }
    };
    await Promise.all([capture(event),capture(event)]);
    assert.equal(blocked,true);
    assert.equal(stopped,true);
    assert.equal(submitted,Number(accepted));
  });
}
