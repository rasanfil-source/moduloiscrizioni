import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import test from 'node:test';
import vm from 'node:vm';

const pluginRoot = path.resolve(import.meta.dirname, '..', 'modulo-iscrizioni');
const src = fs.readFileSync(path.join(pluginRoot, 'src/portal/wizard-payments-progress.js'), 'utf8');
const submitSrc = fs.readFileSync(path.join(pluginRoot, 'src/portal/wizard-submit.js'), 'utf8');

function setup() {
  const answers = [];
  const states = [];
  const formListeners = {};
  const btn = () => ({ setAttribute() {}, addEventListener() {}, append() {} });
  const steps = ['start', 'prices', 'payments', 'review'].map((miStep) => ({
    dataset: { miStep },
    querySelector: () => null,
    contains: (target) => target?.step === miStep,
  }));
  const context = {
    form: {
      dataset: {},
      elements: { namedItem: () => ({ value: 'PAID' }) },
      querySelectorAll: () => steps,
      querySelector: () => btn(),
      insertBefore() {},
      addEventListener(name, fn) { formListeners[name] = fn; },
    },
    formListeners,
    document: { createElement: btn },
    FormData: class { set() {} delete() {} },
    index: 1,
    setTimeout() {},
    validateWizardRelations() {},
    scrollToWizardStart() {},
    show() { states.push(context.index); },
    fetch: () => new Promise((resolve, reject) => answers.push((id) => (
      id === null
        ? reject(Error('offline'))
        : resolve({ json: async () => ({ success: true, data: { positive: true, issues: [], id } }) })
    ))),
  };
  const invalidSlice = submitSrc.slice(
    submitSrc.indexOf('let firstInvalidField = null;'),
    submitSrc.indexOf("save?.addEventListener('click'")
  );
  const api = vm.runInNewContext(
    `${src}\n${invalidSlice}\n;({goTo,quote:()=>quotePreview?.id,issues:()=>paymentIssues.length,triggerInvalid:target=>formListeners.invalid({target,preventDefault(){}})})`,
    context
  );
  return { ...api, states, answers };
}

test('ritorno a una pagina senza anteprima durante la richiesta', async () => {
  const w = setup();
  const old = w.goTo(2);
  await w.goTo(0, -1);
  w.answers[0](1);
  await old;
  assert.deepEqual(w.states, [0]);
  assert.equal(w.quote(), undefined);
});

test('due richieste con risposte invertite', async () => {
  const w = setup();
  const a = w.goTo(2);
  const b = w.goTo(3);
  w.answers[1](2);
  await b;
  w.answers[0](1);
  await a;
  assert.deepEqual(w.states, [3]);
  assert.equal(w.quote(), 2);
});

test('anteprima corrente valida', async () => {
  const w = setup();
  const p = w.goTo(2);
  w.answers[0](1);
  await p;
  assert.deepEqual(w.states, [2]);
  assert.equal(w.quote(), 1);
});

test('errore corrente, la verifica resta possibile al salvataggio', async () => {
  const w = setup();
  const p = w.goTo(2);
  w.answers[0](null);
  await p;
  assert.deepEqual(w.states, [2]);
  assert.equal(w.issues(), 1);
});

test('errore superato, nessun cambio di pagina', async () => {
  const w = setup();
  const p = w.goTo(2);
  await w.goTo(0);
  w.answers[0](null);
  await p;
  assert.deepEqual(w.states, [0]);
  assert.equal(w.issues(), 0);
});

test('campo non valido durante attesa anteprima mantiene il passo del campo', async () => {
  const w = setup();
  const p = w.goTo(2);
  w.triggerInvalid({ step: 'start', closest: () => null });
  w.answers[0](1);
  await p;
  assert.deepEqual(w.states, [0]);
});
