import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';

const script = readFileSync(new URL('../modulo-iscrizioni/assets/form-submit.js', import.meta.url), 'utf8');

for (const accepted of [true, false]) {
  test('conferma distruttiva nel wizard, risposta ' + accepted, () => {
    let capture;
    let blocked = false;
    let stopped = false;
    const document = { addEventListener(type, handler, useCapture) { if (useCapture) capture = handler; } };
    const window = { confirm(message) { assert.equal(message, 'Eliminare?'); return accepted; } };
    vm.runInNewContext(script, { window, document });
    capture({
      target: { matches: selector => selector === 'form[data-mi-confirm]', dataset: { miConfirm: 'Eliminare?' } },
      preventDefault() { blocked = true; },
      stopImmediatePropagation() { stopped = true; }
    });
    assert.equal(blocked, !accepted);
    assert.equal(stopped, !accepted);
  });
}
