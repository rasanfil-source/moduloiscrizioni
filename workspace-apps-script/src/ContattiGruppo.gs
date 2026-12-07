/** Il registro WordPress è autorevole. Il foglio viene creato privato nel Drive del progetto. */
function sincronizzaContattiGruppo_(payload) {
  const group = String(payload.group_id || '');
  if (!/^[1-9]\d*$/.test(group)) throw new Error('Gruppo non valido.');
  const lock = LockService.getScriptLock();
  lock.waitLock(5000);
  try {
    const data = inviaComandoWordPress_('GET_GROUP_CONTACTS', {group_id:group});
    if (data.ok !== true || !Array.isArray(data.contacts)) throw new Error('Elenco contatti non disponibile.');
    const properties = PropertiesService.getScriptProperties();
    const key = 'MI_GROUP_CONTACT_SHEET_' + group;
    const saved = properties.getProperty(key);
    if (saved && payload.sheet_id && saved !== payload.sheet_id) throw new Error('Foglio di gruppo non coerente.');
    const id = saved || payload.sheet_id;
    const book = id ? SpreadsheetApp.openById(id) : SpreadsheetApp.create('Contatti eventi simili · ' + (data.title || group));
    if (!saved) properties.setProperty(key, book.getId());
    const sheet = book.getSheets().find(tab => tab.getSheetId() === 0) || book.getSheetByName('Contatti');
    if (!sheet) throw new Error('Scheda contatti non disponibile.');
    if (!id) sheet.setName('Contatti');
    const headers = ['Numero contatto', 'Nome', 'Email', 'Cellulare', 'Ultimo consenso (UTC)', 'Evento'];
    const values = [headers].concat(data.contacts.map(row => [row.id, row.name, row.email, row.phone, row.accepted_at, row.event_title].map(value => neutralizzaFormula_(value, 500))));
    const previous = sheet.getLastRow();
    estendiGrigliaProiezione_(sheet, values.length, headers.length);
    sheet.getRange(1, 1, values.length, headers.length).setNumberFormat('@').setValues(values);
    if (previous > values.length) sheet.getRange(values.length + 1, 1, previous - values.length, headers.length).clearContent();
    sheet.getRange(1, 1, 1, headers.length).setFontWeight('bold');
    sheet.setFrozenRows(1);
    SpreadsheetApp.flush();
    return {ok:true, sheet_id:book.getId()};
  } finally { lock.releaseLock(); }
}
