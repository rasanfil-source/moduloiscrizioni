import test from 'node:test';
import assert from 'node:assert/strict';
import vm from 'node:vm';
import {readFile} from 'node:fs/promises';

const source = await readFile(new URL('../src/ContattiGruppo.gs', import.meta.url), 'utf8');

function fixture({savedId = '', trashed = false, missing = false, accessDenied = false, failRename = false} = {}) {
  const properties = new Map(savedId ? [['MI_GROUP_CONTACT_SHEET_42', savedId]] : []);
  const files = new Map();
  const books = new Map();
  const counters = {created: 0, moved: 0, protected: 0, flushed: 0};
  let renameFailures = failRename ? 1 : 0;
  class Sheet {
    constructor(name = 'Foglio1') { this.name = name; this.rows = []; }
    getSheetId() { return 0; }
    getName() { return this.name; }
    setName(name) { if (renameFailures) { renameFailures--; throw new Error('injected rename interruption'); } this.name = name; }
    getLastRow() { return this.rows.length; }
    getRange(_row, _column, _height, _width) {
      const sheet = this;
      return {
        setNumberFormat() { return this; },
        setValues(values) { sheet.rows = values; return this; },
        clearContent() { sheet.rows = []; return this; },
        setFontWeight() { return this; },
      };
    }
    setFrozenRows() {}
  }
  class Book {
    constructor(id) { this.id = id; this.sheet = new Sheet(); }
    getId() { return this.id; }
    getSheets() { return [this.sheet]; }
    getSheetByName(name) { return this.sheet.name === name ? this.sheet : null; }
  }
  const makeBook = () => {
    const id = 'sheet-' + (++counters.created);
    const book = new Book(id);
    books.set(id, book);
    files.set(id, {trashed: false, isTrashed() { return this.trashed; }, moveTo() { counters.moved++; }});
    return book;
  };
      if (savedId && !missing && !accessDenied) {
    const book = new Book(savedId);
    book.sheet.name = 'Foglio1';
    books.set(savedId, book);
    files.set(savedId, {trashed, isTrashed() { return this.trashed; }, moveTo() { counters.moved++; }});
  }
  const context = vm.createContext({
    LockService: {getScriptLock: () => ({waitLock() {}, releaseLock() {}})},
    PropertiesService: {getScriptProperties: () => ({getProperty: key => properties.get(key) || null, setProperty: (key, value) => properties.set(key, String(value)), deleteProperty: key => properties.delete(key)})},
    DriveApp: {getFileById: id => { const file = files.get(id); if (!file) throw new Error(accessDenied ? 'No item with the given ID could be found, or you do not have permission to access it.' : 'File not found'); return file; }},
    metadatiFileDriveOperativo_: id => { const file = files.get(id); if (!file) { if (accessDenied) throw new Error('Permission denied'); return null; } return {id: String(id), trashed: file.isTrashed()}; },
    SpreadsheetApp: {
      create: () => makeBook(),
      openById: id => { const book = books.get(id); if (!book) throw new Error('Spreadsheet not found'); return book; },
      flush: () => { counters.flushed++; },
    },
    inviaComandoWordPress_: () => ({ok: true, title: 'Gruppo prova', contacts: [{id: 5, name: 'Persona', email: 'persona@example.invalid', phone: '+39 3331234567', accepted_at: '2026-12-05 10:00:00', event_title: 'Evento'}]}),
    spostaFoglioAccantoAlDatabase_: () => { counters.moved++; },
    estendiGrigliaProiezione_: () => {},
    neutralizzaFormula_: value => String(value ?? ''),
    proteggiProiezione_: () => { counters.protected++; },
  });
  vm.runInContext(source, context);
  return {context, properties, books, counters};
}

test('group sheet is renamed, moved, protected and filled from the WordPress snapshot', () => {
  const f = fixture();
  const result = f.context.sincronizzaContattiGruppo_({group_id: '42'});
  assert.equal(result.ok, true);
  assert.equal(result.sheet_replaced, true);
  assert.equal(f.properties.get('MI_GROUP_CONTACT_SHEET_42'), 'sheet-1');
  assert.equal(f.books.get('sheet-1').sheet.name, 'Contatti');
  assert.equal(f.books.get('sheet-1').sheet.rows[1][2], 'persona@example.invalid');
  assert.equal(f.counters.moved, 1);
  assert.equal(f.counters.protected, 1);
  assert.equal(f.counters.flushed, 1);
});

test('a retry repairs a creation interrupted after saving the file id', () => {
  const f = fixture({failRename: true});
  assert.throws(() => f.context.sincronizzaContattiGruppo_({group_id: '42'}), /injected rename interruption/);
  const saved = f.properties.get('MI_GROUP_CONTACT_SHEET_42');
  assert.ok(saved);
  const result = f.context.sincronizzaContattiGruppo_({group_id: '42'});
  assert.equal(result.sheet_id, saved);
  assert.equal(result.sheet_replaced, false);
  assert.equal(f.counters.created, 1);
  assert.equal(f.books.get(saved).sheet.name, 'Contatti');
});

test('trashed sheet is replaced, while missing or inaccessible ids fail closed without losing the saved id', () => {
  const trashed = fixture({savedId: 'old-sheet', trashed: true});
  const result = trashed.context.sincronizzaContattiGruppo_({group_id: '42', sheet_id: 'old-sheet'});
  assert.equal(result.sheet_id, 'sheet-1');
  assert.equal(result.sheet_replaced, true);
  assert.equal(trashed.properties.get('MI_GROUP_CONTACT_SHEET_42'), 'sheet-1');
  assert.equal(trashed.books.get('sheet-1').sheet.name, 'Contatti');

  for (const options of [{savedId: 'missing-sheet', missing: true}, {savedId: 'private-sheet', accessDenied: true}]) {
    const f = fixture(options);
    assert.throws(() => f.context.sincronizzaContattiGruppo_({group_id: '42', sheet_id: options.savedId}), /ID conservato/);
    assert.equal(f.properties.get('MI_GROUP_CONTACT_SHEET_42'), options.savedId);
    assert.equal(f.counters.created, 0);
  }
});

test('explicit repair replaces a permanently missing sheet and reuses the same file on retry', () => {
  const f = fixture({savedId: 'missing-sheet', missing: true, failRename: true});
  const payload = {group_id: '42', sheet_id: 'missing-sheet', force_recreate: true, repair_token: 'a'.repeat(48)};
  assert.throws(() => f.context.sincronizzaContattiGruppo_(payload), /injected rename interruption/);
  const operationKey = 'MI_GROUP_CONTACT_REPAIR_42_' + payload.repair_token;
  const recoveredId = f.properties.get(operationKey);
  assert.ok(recoveredId);
  assert.equal(f.properties.get('MI_GROUP_CONTACT_SHEET_42'), recoveredId);

  const result = f.context.sincronizzaContattiGruppo_(payload);
  assert.equal(result.sheet_id, recoveredId);
  assert.equal(result.sheet_replaced, true);
  assert.equal(f.counters.created, 1);
  assert.equal(f.properties.get('MI_GROUP_CONTACT_SHEET_42'), recoveredId);

  const repeated = f.context.sincronizzaContattiGruppo_(payload);
  assert.equal(repeated.sheet_id, recoveredId);
  assert.equal(f.counters.created, 1);

  const secondRequest = f.context.sincronizzaContattiGruppo_({...payload, repair_token: 'b'.repeat(48)});
  assert.equal(secondRequest.sheet_id, recoveredId);
  assert.equal(f.counters.created, 1);
});
