import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import test from 'node:test';
import vm from 'node:vm';

const bundle = fs.readFileSync(
  path.resolve('wordpress-plugin/modulo-iscrizioni/assets/public-balance.js'),
  'utf8'
);

function extractFunction(name) {
  const start = bundle.indexOf('function ' + name + '(');
  assert.ok(start >= 0, 'Function not found: ' + name);
  let depth = 0;
  let i = bundle.indexOf('{', start);
  for (; i < bundle.length; i++) {
    if (bundle[i] === '{') depth++;
    else if (bundle[i] === '}' && !--depth) return bundle.slice(start, i + 1);
  }
  throw new Error('Unclosed function: ' + name);
}

function makeHarness(scenario) {
  const listeners = {};
  const input = {
    value: 'Mario',
    classList: { remove() {}, add() {} },
    addEventListener(type, fn) { listeners[type] = fn; },
  };
  const card = {
    dataset: {},
    querySelector(sel) {
      if (sel === '.person-nome') return input;
      if (sel === '.person-cognome') return { value: 'Rossi', addEventListener() {}, classList: { remove() {}, add() {} } };
      if (sel === '.card-status') return { textContent: '', className: '' };
      if (sel === '.btn-search-person') return { addEventListener() {}, disabled: false };
      return null;
    },
    addEventListener() {},
  };
  const person = { index: 0, loaded: scenario === 'loaded', candidate: 11 };
  const sent = [];
  const ctx = {
    persone: [person],
    selected: {},
    lookupControllers: new Map(),
    lookupTimers: new Map(),
    balanceRequestToken: 0,
    setCardStatus() {},
    cancelLookup() {},
    debounce() { return () => {}; },
    fetchPerson(c, idx, cognome, nome) {
      sent.push({ cognome, nome, candidate: person.candidate });
      return Promise.resolve({ ok: true, id: person.candidate === 11 ? 11 : 22 });
    },
  };
  vm.createContext(ctx);
  vm.runInContext(extractFunction('bindLookupEvents'), ctx);
  ctx.bindLookupEvents(card, 0);
  return { input, listeners, person, sent, ctx };
}

for (const scenario of ['error', 'phone', 'in_flight']) {
  test(`omonimi: cambio nome azzera candidate (${scenario})`, () => {
    const { input, listeners, person } = makeHarness(scenario);
    input.value = 'Marco';
    listeners.input();
    assert.equal(person.candidate, null, 'candidate must be cleared when user edits nome');
  });
}

test('omonimi: scheda già caricata conserva candidate', () => {
  const { input, listeners, person } = makeHarness('loaded');
  input.value = 'Marco';
  listeners.input();
  assert.equal(person.candidate, 11);
});
