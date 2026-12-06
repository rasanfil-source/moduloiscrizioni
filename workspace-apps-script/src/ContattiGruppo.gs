/** Il registro WordPress è autorevole. Il foglio resta protetto e nel Drive operativo del progetto. */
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
    let saved = properties.getProperty(key) || '';
    let sheetReplaced = false;
    let id = '';
    let book = null;
    const forceRecreate = payload.force_recreate === true;
    let repairOperationKey = '';
    if (forceRecreate) {
      const repairToken = String(payload.repair_token || '');
      if (!/^[A-Za-z0-9]{32,64}$/.test(repairToken)) throw new Error('Operazione di ripristino non valida.');
      repairOperationKey = 'MI_GROUP_CONTACT_REPAIR_' + group + '_' + repairToken;
      id = properties.getProperty(repairOperationKey) || '';
      if (id) {
        try {
          const repairMetadata = metadatiFileDriveOperativo_(id);
          if (!repairMetadata || repairMetadata.trashed === true) id = '';
        } catch (error) { throw new Error('Foglio di ripristino non verificabile su Drive. ID conservato; riprova.'); }
      }
      if (!id) {
        id = saved || String(payload.sheet_id || '');
        if (id) {
          try {
            const currentMetadata = metadatiFileDriveOperativo_(id);
            if (!currentMetadata || currentMetadata.trashed === true) id = '';
          } catch (error) { throw new Error('Foglio di gruppo non verificabile su Drive. ID conservato; riprova.'); }
        }
      }
      if (id) book = SpreadsheetApp.openById(id);
      else {
        book = SpreadsheetApp.create('Contatti eventi simili · ' + (data.title || group));
        id = book.getId();
      }
      // Salva subito l'ID: i retry, anche con una nuova richiesta del portale, riusano il foglio anche se la proiezione si interrompe.
      properties.setProperty(repairOperationKey, id);
      properties.setProperty(key, id);
      sheetReplaced = true;
    } else {
      const requested = saved || String(payload.sheet_id || '');
      if (saved && payload.sheet_id && saved !== payload.sheet_id) {
        let oldFileMissing = false;
        try {
          const oldMetadata = metadatiFileDriveOperativo_(String(payload.sheet_id));
          oldFileMissing = !oldMetadata || oldMetadata.trashed === true;
        }
        catch (error) { throw new Error('Foglio di gruppo non verificabile su Drive. ID conservato; controlla accessi e cestino, poi riprova.'); }
        if (!oldFileMissing) throw new Error('Foglio di gruppo non coerente.');
        sheetReplaced = true;
      }
      id = requested;
      if (id) {
        let metadata = null;
        try { metadata = metadatiFileDriveOperativo_(id); }
        catch (error) { throw new Error('Foglio di gruppo non verificabile su Drive. ID conservato; controlla accessi e cestino, poi riprova.'); }
        if (!metadata) throw new Error('Foglio di gruppo non trovato su Drive. ID conservato; usa il ripristino esplicito prima di ricrearlo.');
        if (metadata.trashed === true) {
          sheetReplaced = true;
          if (saved === id) properties.deleteProperty(key);
          saved = '';
          id = '';
        }
      }
      book = id ? SpreadsheetApp.openById(id) : SpreadsheetApp.create('Contatti eventi simili · ' + (data.title || group));
      if (!id) { id = book.getId(); properties.setProperty(key, id); sheetReplaced = true; }
    }
    spostaFoglioAccantoAlDatabase_(book.getId());
    const sheet = book.getSheetByName('Contatti') || book.getSheets()[0];
    if (!sheet) throw new Error('Scheda contatti non disponibile.');
    if (sheet.getName() !== 'Contatti') sheet.setName('Contatti');
    const headers = ['Numero contatto', 'Nome', 'Email', 'Cellulare', 'Ultimo consenso (UTC)', 'Evento'];
    const values = [headers].concat(data.contacts.map(row => [row.id, row.name, row.email, row.phone, row.accepted_at, row.event_title].map(value => neutralizzaFormula_(value, 500))));
    const previous = sheet.getLastRow();
    estendiGrigliaProiezione_(sheet, values.length, headers.length);
    sheet.getRange(1, 1, values.length, headers.length).setNumberFormat('@').setValues(values);
    if (previous > values.length) sheet.getRange(values.length + 1, 1, previous - values.length, headers.length).clearContent();
    sheet.getRange(1, 1, 1, headers.length).setFontWeight('bold');
    sheet.setFrozenRows(1);
    proteggiProiezione_(sheet);
    SpreadsheetApp.flush();
    properties.setProperty(key, book.getId());
    if (repairOperationKey) properties.deleteProperty(repairOperationKey);
    return {ok:true, sheet_id:book.getId(), sheet_replaced:sheetReplaced};
  } finally { lock.releaseLock(); }
}
