// MODULI AUTONOMO — soli punti di ingresso operativi.
function urlGestioneWeb_(vista, evento, ordine) {
  const endpoint = String(PropertiesService.getScriptProperties().getProperty("MI_WORDPRESS_COMMAND_URL") || ""), base = endpoint.replace(/\/wp-json\/modulo-iscrizioni\/v1\/workspace\/commands\/?$/, "/");
  if (base === endpoint || !/^https:\/\//.test(base)) throw new Error("Configura prima il collegamento WordPress.");
  return base + "?mi_portal=1&mi_portal_view=" + encodeURIComponent(vista || "management") + (evento ? "&mi_portal_event=" + encodeURIComponent(evento) : "") + (ordine ? "&mi_order=" + encodeURIComponent(ordine) : "");
}
function proteggiProiezione_(scheda, modificabili) {
  const p = scheda.getProtections(SpreadsheetApp.ProtectionType.SHEET).find(function(item) {
    return item.getDescription() === "MI_PROIEZIONE";
  }) || scheda.protect().setDescription("MI_PROIEZIONE");
  p.setWarningOnly(!1), p.addEditor(Session.getEffectiveUser());
  const me = Session.getEffectiveUser().getEmail();
  p.removeEditors(p.getEditors().filter(function(u) {
    return u.getEmail() !== me;
  })), p.canDomainEdit() && p.setDomainEdit(!1), p.setUnprotectedRanges(modificabili || []);
}
function preparaAccessoGestioneEvento_(foglio, idEvento) {
  const scheda = foglio.getSheetByName("Gestione evento") || foglio.insertSheet("Gestione evento", 0);
  scheda.clear(), scheda.getRange("A1").setValue("Gestione evento").setFontSize(24).setFontWeight("bold"), scheda.getRange("A2").setValue("Modifica le celle azzurre in Dati operativi, poi sincronizza. I pagamenti si registrano dal portale.");
  try {
    scheda.getRange("A4").setRichTextValue(SpreadsheetApp.newRichTextValue().setText("Apri gestione e riepilogo evento").setLinkUrl(urlGestioneWeb_("management", idEvento)).build()), scheda.getRange("A8").setRichTextValue(SpreadsheetApp.newRichTextValue().setText("SINCRONIZZA").setLinkUrl(urlGestioneWeb_("management", idEvento) + "&mi_sheet_sync=1").build()).setFontSize(22).setFontWeight("bold").setBackground("#174c78").setFontColor("#ffffff"), scheda.setRowHeight(8, 54), scheda.getRange("A9").setValue("Apri il riepilogo delle modifiche e conferma con il tuo accesso al portale.");
  } catch (e) {
    scheda.getRange("A4").setValue(e.message);
  }
  scheda.getRange("A6").setValue("Collegamento gestione configurato il"), scheda.getRange("B6").setValue(/* @__PURE__ */ new Date()).setNumberFormat("dd/mm/yyyy hh:mm"), scheda.setColumnWidth(1, 650), scheda.setColumnWidth(2, 220), scheda.getRange("A4").setFontSize(16).setFontWeight("bold").setWrap(!0), scheda.getRange("A6:B6").setFontSize(16).setWrap(!0), scheda.getRange("A9").setFontSize(16).setWrap(!0), scheda.getRange("A1:B9").setVerticalAlignment("middle"), scheda.getRange("A8").setHorizontalAlignment("center").setVerticalAlignment("middle"), scheda.setRowHeight(1, 44), scheda.setRowHeight(4, 48), scheda.setRowHeight(6, 40), scheda.setRowHeight(9, 64), proteggiProiezione_(scheda);
}
function scriviProiezioneEvento_(scheda, vista) {
  riprendiScritturaProiezione_(scheda);
  const precedenteProtezione = scheda.getProtections(SpreadsheetApp.ProtectionType.SHEET).find((p) => p.getDescription() === "MI_PROIEZIONE"), intervalliPrecedenti = precedenteProtezione ? precedenteProtezione.getUnprotectedRanges() : [];
  proteggiProiezione_(scheda), SpreadsheetApp.flush();
  try {
    allineaBaseConVista_(scheda, vista);
    const pending = modificheCorrentiFoglio_(scheda);
    if (pending.changes.length || pending.errors.length)
      return proteggiProiezione_(scheda, intervalliPrecedenti), { aggiunte: 0, manuali: pending.changes.length, conflitti: pending.errors.length };
    const result = scriviVistaIncrementale_(scheda, vista);
    return result.scritto || proteggiProiezione_(scheda, intervalliPrecedenti), result;
  } catch (error) {
    throw PropertiesService.getScriptProperties().getProperty("MI_WRITE_" + scheda.getParent().getId()) || proteggiProiezione_(scheda, intervalliPrecedenti), error;
  }
}
const MI_SCHEMA_VERSION = "1.14.1", MI_SHEETS = Object.freeze({
  CONFIG: "Configurazione",
  GROUPS: "Gruppi",
  EVENTS: "Eventi",
  REGISTRATIONS: "Iscrizioni",
  PARTICIPANTS: "Partecipanti",
  REGISTRATION_FORM: "Registra iscrizione",
  PAYMENTS: "Pagamenti",
  EMAIL_OUTBOX: "Coda email",
  SECRETARY_OPERATIONS: "Operazioni segreteria",
  OPERATIONAL_STATE: "Stato operativo",
  EVENT_WORKSPACES: "Fogli iniziative",
  OPERATIONAL_VIEWS: "Viste operative",
  OPERATIONAL_LIST: "Elenco operativo",
  REPORT_TEMPLATES: "Modelli report",
  ACCOMMODATIONS: "Sistemazioni",
  REPLICA_REVISIONS: "Revisioni replica",
  AUDIT_LOG: "Registro controlli"
}), MI_HEADERS = Object.freeze({
  Configurazione: ["chiave", "valore", "descrizione"],
  Gruppi: ["id_gruppo", "nome", "slug", "stato", "logo_url", "immagine_url", "data_aggiornamento"],
  Eventi: ["id_evento", "id_gruppo", "titolo", "stato", "capienza", "apertura_iscrizioni", "chiusura_iscrizioni", "modalita_prezzo", "data_aggiornamento", "servizi_json", "domande_json", "profilo_operativo", "schema_vista_json"],
  Iscrizioni: ["codice_ordine", "id_evento", "stato", "nome_referente", "cognome_referente", "email_referente", "telefono_referente", "richieste_particolari", "numero_partecipanti", "totale_centesimi", "chiave_idempotenza", "data_creazione", "modalita_economica", "primo_versamento_centesimi", "saldo_centesimi", "fonti_pagamento_json", "id_revisione_evento", "hash_revisione_evento", "snapshot_json", "id_consenso_privacy", "versione_informativa_privacy", "data_accettazione_privacy", "biglietti_json", "id_consenso_marketing", "data_accettazione_marketing", "opzioni_ordine_json", "workspace_revision", "versato_centesimi", "replica_completa_revision"],
  Partecipanti: ["codice_ordine", "numero_partecipante", "codice_tipologia", "indice_tipologia", "nome", "cognome", "dati_aggiuntivi_json", "opzioni_json", "stato_partecipante", "data_annullamento", "totale_centesimi", "versato_centesimi", "saldo_centesimi", "caparra_centesimi", "caparra_residua_centesimi"],
  Pagamenti: ["id_pagamento", "codice_ordine", "tipo_movimento", "tipo_rata", "data_effettiva", "importo_centesimi", "valuta", "fonte_pagamento", "riferimento_esterno", "etichetta_operatore", "canale_registrazione", "id_inserimento_origine", "data_creazione", "nota_amministrativa", "attribuzioni_partecipanti_json"],
  "Coda email": ["id_messaggio", "codice_ordine", "destinatario", "tipo_modello", "contenuto_json", "stato", "data_creazione"],
  "Operazioni segreteria": ["id_operazione", "data_richiesta", "codice_ordine", "numero_partecipante", "tipo_operazione", "dati_json", "motivo", "etichetta_operatore", "stato", "messaggio", "data_esito"],
  "Stato operativo": ["codice_ordine", "numero_partecipante", "chiave", "valore", "data_aggiornamento", "etichetta_operatore", "id_ultima_operazione"],
  "Fogli iniziative": ["id_evento", "titolo", "id_foglio", "url_foglio", "url_iscrizione", "url_saldo", "data_creazione"],
  "Viste operative": ["id_evento", "campi_json", "data_aggiornamento", "etichetta_operatore"],
  "Elenco operativo": ["evento", "codice_ordine", "numero_partecipante", "nome", "cognome", "stato"],
  "Modelli report": ["id_modello", "nome", "tipo", "id_evento", "colonne_json", "filtri_json", "raggruppamenti_json", "ordinamento_json", "predefinito", "data_aggiornamento", "etichetta_operatore"],
  Sistemazioni: ["id_evento", "codice", "nome", "capienza", "attiva", "note"],
  "Revisioni replica": ["id_evento", "revisione_camere"],
  "Registro controlli": ["id_controllo", "data_evento", "canale", "azione", "tipo_entita", "riferimento_entita", "esito", "etichetta_attore", "codice_dettaglio"]
}), MI_LEGACY_SHEET_NAMES = Object.freeze({
  Config: MI_SHEETS.CONFIG,
  Events: MI_SHEETS.EVENTS,
  Registrations: MI_SHEETS.REGISTRATIONS,
  Participants: MI_SHEETS.PARTICIPANTS,
  Payments: MI_SHEETS.PAYMENTS,
  EmailOutbox: MI_SHEETS.EMAIL_OUTBOX,
  AuditLog: MI_SHEETS.AUDIT_LOG
}), MI_INTESTAZIONI_PRECEDENTI = Object.freeze({
  Eventi: ["id_evento", "id_attivita", "titolo", "stato", "capienza", "apertura_iscrizioni", "chiusura_iscrizioni", "modalita_prezzo", "data_aggiornamento"],
  Iscrizioni: ["codice_ordine", "id_evento", "stato", "nome_referente", "cognome_referente", "email_referente", "telefono_referente", "numero_partecipanti", "totale_centesimi", "chiave_idempotenza", "data_creazione", "modalita_economica", "primo_versamento_centesimi", "saldo_centesimi", "fonti_pagamento_json"],
  Partecipanti: ["codice_ordine", "numero_partecipante", "nome", "cognome", "dati_aggiuntivi_json"],
  Pagamenti: ["id_pagamento", "codice_ordine", "tipo_movimento", "tipo_rata", "data_effettiva", "importo_centesimi", "valuta", "fonte_pagamento", "riferimento_esterno", "etichetta_operatore", "canale_registrazione", "id_inserimento_origine", "data_creazione"]
}), MI_LEGACY_HEADERS = Object.freeze({
  Configurazione: ["key", "value", "description"],
  Eventi: ["event_id", "activity_id", "title", "status", "capacity", "opens_at", "closes_at", "pricing_mode", "updated_at"],
  Iscrizioni: ["order_code", "event_id", "status", "buyer_first_name", "buyer_last_name", "buyer_email", "buyer_phone", "total_qty", "total_cents", "idempotency_key", "created_at"],
  Partecipanti: ["order_code", "participant_index", "first_name", "last_name", "fields_json"],
  Pagamenti: ["payment_id", "order_code", "transaction_kind", "installment_kind", "effective_at", "amount_cents", "currency", "payment_source", "external_reference", "operator_label", "recording_channel", "source_intake_id", "created_at"],
  "Coda email": ["message_id", "order_code", "recipient", "template_type", "payload_json", "status", "created_at"],
  "Registro controlli": ["audit_id", "occurred_at", "channel", "action", "entity_type", "entity_ref", "outcome", "actor_label", "detail_code"]
});
let miFoglioMemo_ = null, miSchedeMemo_ = /* @__PURE__ */ Object.create(null);
function ottieniFoglioDiLavoroAssociato_() {
  throw new Error("CENTRAL_WORKBOOK_RETIRED");
}
function ottieniSchedaObbligatoria_(name) {
  if (miSchedeMemo_[name]) return miSchedeMemo_[name];
  const sheet = ottieniFoglioDiLavoroAssociato_().getSheetByName(name);
  if (!sheet) throw new Error("Foglio mancante: " + name + ". Esegui configuraCartellaDiLavoro().");
  return miSchedeMemo_[name] = sheet;
}
function ottieniSegretoScript_() {
  const secret = PropertiesService.getScriptProperties().getProperty("MI_SHARED_SECRET");
  if (!secret || secret.length < 32) throw new Error("MI_SHARED_SECRET non configurato o troppo corto.");
  return secret;
}
function sincronizzaContattiGruppo_(payload) {
  const group = String(payload.group_id || "");
  if (!/^[1-9]\d*$/.test(group)) throw new Error("Gruppo non valido.");
  const lock = LockService.getScriptLock();
  lock.waitLock(5e3);
  try {
    const data = inviaComandoWordPress_("GET_GROUP_CONTACTS", { group_id: group });
    if (data.ok !== !0 || !Array.isArray(data.contacts)) throw new Error("Elenco contatti non disponibile.");
    const properties = PropertiesService.getScriptProperties(), key = "MI_GROUP_CONTACT_SHEET_" + group;
    let saved = properties.getProperty(key) || "", sheetReplaced = !1, id = "", book = null;
    if (payload.force_recreate === !0) {
      const repairToken = String(payload.repair_token || "");
      if (!/^[A-Za-z0-9]{32,64}$/.test(repairToken)) throw new Error("Operazione di ripristino non valida.");
      const operationKey = "MI_GROUP_CONTACT_REPAIR_" + group + "_" + repairToken;
      if (id = properties.getProperty(operationKey) || "", id)
        try {
          const repairMetadata = metadatiFileDriveOperativo_(id);
          (!repairMetadata || repairMetadata.trashed === !0) && (id = "");
        } catch {
          id = "";
        }
      if (!id && (id = saved || String(payload.sheet_id || ""), id))
        try {
          const currentMetadata = metadatiFileDriveOperativo_(id);
          (!currentMetadata || currentMetadata.trashed === !0) && (id = "");
        } catch {
          id = "";
        }
      id ? book = SpreadsheetApp.openById(id) : (book = SpreadsheetApp.create("Contatti eventi simili · " + (data.title || group)), id = book.getId()), properties.setProperty(operationKey, id), properties.setProperty(key, id), sheetReplaced = !0;
    } else {
      const requested = saved || String(payload.sheet_id || "");
      if (saved && payload.sheet_id && saved !== payload.sheet_id) {
        let oldFileMissing = !1;
        try {
          const oldMetadata = metadatiFileDriveOperativo_(String(payload.sheet_id));
          oldFileMissing = !oldMetadata || oldMetadata.trashed === !0;
        } catch {
          throw new Error("Foglio di gruppo non verificabile su Drive. ID conservato; controlla accessi e cestino, poi riprova.");
        }
        if (!oldFileMissing) throw new Error("Foglio di gruppo non coerente.");
        sheetReplaced = !0;
      }
      if (id = requested, id) {
        let metadata = null;
        try {
          metadata = metadatiFileDriveOperativo_(id);
        } catch {
          throw new Error("Foglio di gruppo non verificabile su Drive. ID conservato; controlla accessi e cestino, poi riprova.");
        }
        (!metadata || metadata.trashed === !0) && (sheetReplaced = !0, saved === id && properties.deleteProperty(key), saved = "", id = "");
      }
      book = id ? SpreadsheetApp.openById(id) : SpreadsheetApp.create("Contatti eventi simili · " + (data.title || group)), id || (id = book.getId(), properties.setProperty(key, id), sheetReplaced = !0);
    }
    spostaFoglioAccantoAlDatabase_(book.getId());
    const sheet = book.getSheetByName("Contatti") || book.getSheets()[0];
    if (!sheet) throw new Error("Scheda contatti non disponibile.");
    sheet.getName() !== "Contatti" && sheet.setName("Contatti");
    const headers = ["Numero contatto", "Nome", "Email", "Cellulare", "Ultimo consenso (UTC)", "Evento"], values = [headers].concat(data.contacts.map((row) => [row.id, row.name, row.email, row.phone, row.accepted_at, row.event_title].map((value) => neutralizzaFormula_(value, 500)))), previous = sheet.getLastRow();
    return estendiGrigliaProiezione_(sheet, values.length, headers.length), sheet.getRange(1, 1, values.length, headers.length).setNumberFormat("@").setValues(values), previous > values.length && sheet.getRange(values.length + 1, 1, previous - values.length, headers.length).clearContent(), sheet.getRange(1, 1, 1, headers.length).setFontWeight("bold"), sheet.setFrozenRows(1), proteggiProiezione_(sheet), SpreadsheetApp.flush(), properties.setProperty(key, book.getId()), { ok: !0, sheet_id: book.getId(), sheet_replaced: sheetReplaced };
  } finally {
    lock.releaseLock();
  }
}
function normalizzaTesto_(value, maxLength) {
  let text = String(value ?? "").replace(/[\u0000-\u001f\u007f]/g, " ").replace(/\s+/g, " ").trim();
  return text.length > maxLength && (text = text.slice(0, maxLength)), text;
}
function neutralizzaFormula_(value, maxLength) {
  const text = normalizzaTesto_(value, maxLength);
  return /^[=+\-@]/.test(text) ? "'" + text : text;
}
function metadatiFileDriveOperativo_(fileId) {
  const id = String(fileId || "");
  if (!/^[A-Za-z0-9_-]{20,}$/.test(id)) throw new Error("INVALID_DRIVE_FILE_ID");
  const response = UrlFetchApp.fetch("https://www.googleapis.com/drive/v3/files/" + encodeURIComponent(id) + "?fields=id%2Cname%2CmimeType%2Ctrashed", {
    method: "get",
    headers: { Authorization: "Bearer " + ScriptApp.getOAuthToken() },
    muteHttpExceptions: !0
  }), status = response.getResponseCode();
  if (status === 404) return null;
  if (status !== 200) throw new Error("DRIVE_FILE_CHECK_FAILED_" + status);
  const metadata = JSON.parse(response.getContentText());
  if (!metadata || metadata.id !== id) throw new Error("DRIVE_FILE_CHECK_MISMATCH");
  return metadata;
}
function testoCellaOperativa_(value) {
  const text = String(value ?? "").replace(/\r\n?/g, `
`).replace(/[\u0000-\u0008\u000b-\u001f\u007f]/g, " ").trim();
  return /^[=+@-]/.test(text) ? "'" + text : text;
}
function serializzaInModoStabile_(value) {
  return value === null || typeof value != "object" ? JSON.stringify(value) : Array.isArray(value) ? "[" + value.map(serializzaInModoStabile_).join(",") + "]" : "{" + Object.keys(value).sort().map(function(key) {
    return JSON.stringify(key) + ":" + serializzaInModoStabile_(value[key]);
  }).join(",") + "}";
}
function creaRispostaJson_(payload) {
  return ContentService.createTextOutput(JSON.stringify(payload)).setMimeType(ContentService.MimeType.JSON);
}
function convertiRigheInOggetti_(sheet) {
  if (sheet.getLastRow() < 2) return [];
  const headers = sheet.getRange(1, 1, 1, sheet.getLastColumn()).getDisplayValues()[0];
  return sheet.getRange(2, 1, sheet.getLastRow() - 1, headers.length).getValues().map(function(row, offset) {
    const object = { _row: offset + 2 };
    return headers.forEach(function(header, index) {
      object[header] = row[index];
    }), object;
  });
}
function avviaCronWordPress() {
  const endpoint = String(PropertiesService.getScriptProperties().getProperty("MI_WORDPRESS_COMMAND_URL") || ""), base = endpoint.replace(/\/wp-json\/modulo-iscrizioni\/v1\/workspace\/commands\/?$/, "/");
  if (base === endpoint || !/^https:\/\/[^/?#]+(?:\/[^?#]*)?\/$/.test(base)) throw new Error("Collegamento WordPress non valido.");
  try {
    const code = UrlFetchApp.fetch(base + "wp-cron.php", { method: "get", followRedirects: !0, muteHttpExceptions: !0, timeoutSeconds: 30 }).getResponseCode();
    if (code < 200 || code >= 300) throw new Error("Avvio cron WordPress: HTTP " + code);
    return { ok: !0, http_status: code };
  } finally {
    if (typeof manutenzioneRicevuteEmail == "function")
      try {
        manutenzioneRicevuteEmail();
      } catch (error) {
        console.error("EMAIL_MAINTENANCE_DEFERRED", String(error));
      }
  }
}
function attivaCronWordPress() {
  const exists = ScriptApp.getProjectTriggers().some((t) => t.getHandlerFunction() === "avviaCronWordPress");
  return exists || ScriptApp.newTrigger("avviaCronWordPress").timeBased().everyMinutes(5).create(), { ok: !0, creato: !exists };
}
function aggiungiColonneDomande_(colonne, evento, iscrizioni, partecipanti, cache) {
  const decode = cache ? cache.object : decodificaOggetto_, definitions = /* @__PURE__ */ new Map(), add = (field) => {
    !field || !/^custom_[A-Za-z0-9_-]+$/.test(String(field.key || "")) || definitions.set(field.key, String(field.label || field.key));
  };
  iscrizioni.forEach((r) => {
    ((decode(r.snapshot_json).event || {}).participant_fields || []).forEach(add);
  }), decodificaElenco_(evento.domande_json).forEach(add), partecipanti.forEach((p) => Object.keys(decode(p.dati_aggiuntivi_json)).forEach((key) => {
    definitions.has(key) || add({ key, label: key.replace(/^custom_/, "").replace(/_/g, " ") });
  })), definitions.forEach((label, key) => {
    const existing = colonne.find((c) => c.key === key);
    existing ? existing.label = label : colonne.push({ key, label, gruppo: "Domande", comprimibile: !1 });
  });
}
function vistaEventoSolaLettura_(evento, colonne) {
  const schema = decodificaOggetto_(evento.schema_vista_json);
  return Array.isArray(schema.fields) && Array.isArray(schema.options) && ["NONE", "ZERO"].includes(schema.pricing) && !colonne.some((c) => c.key === "total");
}
function applicaSchemaColonneEvento_(colonne, evento, iscrizioni, partecipanti, pagamenti, cache) {
  const schema = decodificaOggetto_(evento.schema_vista_json);
  if (!Array.isArray(schema.fields) || !Array.isArray(schema.options)) return;
  const catalogo = campiElencoOperativo_(!1), result = [], add = (key, label) => {
    if (!/^[a-z][a-z0-9_-]*$/.test(String(key)) || result.some((c) => c.key === key)) return;
    const known = catalogo.find((c) => c.key === key);
    result.push({ key, label: String(label || known && known.label || key), gruppo: gruppoCampoVistaOperativa_(key), comprimibile: ["paid_cash", "paid_transfer", "paid_card"].includes(key) });
  };
  ["last_name", "first_name", "phone"].forEach((key) => add(key)), schema.fields.forEach((field) => {
    field && add(field.key, field.label);
  }), aggiungiColonneDomande_(result, Object.assign({}, evento, { domande_json: JSON.stringify(schema.fields) }), iscrizioni, partecipanti, cache), schema.room && add("room"), schema.transport && add("transport"), iscrizioni.some((r) => ["TRAVEL_PENDING", "WAITLISTED", "WAITLIST_OFFERED", "LISTA_ATTESA", "POSTO_PROPOSTO"].includes(String(r.stato).toUpperCase())) && add("status"), aggiungiColonneServizi_(result, schema.options), partecipanti.forEach((person) => {
    const options = cache ? cache.list(person.opzioni_json) : decodificaElenco_(person.opzioni_json);
    aggiungiColonneServizi_(result, options.filter((option) => Number(option.quantity) > 0).map((option) => Object.assign({}, option, { scope: "TICKET" })));
  });
  const travelLabels = { travel_mode: "Spostamento", travel_seats: "Posti auto offerti", travel_origin: "Partenza", travel_departure: "Orario partenza", travel_state: "Stato passaggio", travel_driver: "Conducente", travel_required: "Partecipa solo con passaggio", travel_contribution: "Contributo al conducente A/R", travel_offer_expiry: "Scadenza proposta auto" };
  Object.keys(travelLabels).forEach((key) => {
    (schema.travel || partecipanti.some((p) => Object.prototype.hasOwnProperty.call(cache ? cache.object(p.dati_aggiuntivi_json) : decodificaOggetto_(p.dati_aggiuntivi_json), key))) && add(key, travelLabels[key]);
  }), schema.special_requests && add("special_requests");
  const codes = new Set(iscrizioni.map((r) => String(r.codice_ordine)));
  (!["NONE", "ZERO"].includes(schema.pricing) || iscrizioni.some((r) => Number(r.totale_centesimi) > 0 || Number(r.versato_centesimi) > 0) || pagamenti.some((p) => codes.has(String(p.codice_ordine)))) && ["total", "paid", "paid_cash", "paid_transfer", "paid_card", "balance"].forEach((key) => add(key)), partecipanti.some((p) => ["PRESENT", "ABSENT", "UNRECORDED"].includes((cache ? cache.object(p.dati_aggiuntivi_json) : decodificaOggetto_(p.dati_aggiuntivi_json)).attendance)) && add("attendance", "Presenza effettiva"), colonne.splice(0, colonne.length, ...result);
}
function eventoInEliminazione_(id) {
  return !!PropertiesService.getScriptProperties().getProperty("MI_DELETED_EVENT_" + String(id));
}
function eliminaDatiEventoDaWordPress_(payload) {
  payload = payload || {};
  const id = String(payload.id_evento || ""), request = String(payload.request_id || ""), mode = String(payload.mode || "");
  if (payload.direct_projection !== !0) return { ok: !1, error: "USE_DIRECT_PROJECTION" };
  if (!/^\d+$/.test(id) || !/^[a-f0-9-]{36}$/.test(request) || !["keep", "trash"].includes(mode)) return { ok: !1, error: "INVALID_DELETION" };
  const lock = LockService.getScriptLock();
  if (!lock.tryLock(5e3)) return { ok: !1, error: "EVENT_BUSY" };
  try {
    const props = PropertiesService.getScriptProperties(), key = "MI_DELETED_EVENT_" + id;
    let job = JSON.parse(props.getProperty(key) || "null");
    if (job && job.request !== request) return { ok: !1, error: "DELETION_CONFLICT" };
    if (job && job.mode !== mode) {
      const supplied = String(payload.id_foglio || ""), registered = String(props.getProperty("MI_DIRECT_SHEET_" + id) || "");
      if (job.mode !== "trash" || mode !== "keep" || payload.preserve_file !== !0 || (supplied || registered) !== String(job.files[0] || "")) return { ok: !1, error: "DELETION_CONFLICT" };
      job.previous_mode = job.mode, job.mode = "keep", job.preserve_file = !0, props.setProperty(key, JSON.stringify(job));
    }
    if (!job) {
      const registered = String(props.getProperty("MI_DIRECT_SHEET_" + id) || ""), supplied = String(payload.id_foglio || "");
      if (registered && supplied && registered !== supplied) return { ok: !1, error: "EVENT_SHEET_MISMATCH" };
      const files = Array.from(new Set([registered, supplied].filter(Boolean)));
      job = { request, mode, files, fileIndex: 0, complete: !1 }, props.setProperty(key, JSON.stringify(job));
    }
    const sheetUrl = job.files.length ? "https://docs.google.com/spreadsheets/d/" + job.files[0] + "/edit" : "";
    if (job.complete) return { ok: !0, complete: !0, sheet_url: sheetUrl };
    for (; job.fileIndex < job.files.length; ) {
      if (mode === "trash") {
        const fileId = job.files[job.fileIndex];
        if (!seriaIdFoglioDiretto_(fileId)) return { ok: !1, error: "EVENT_SHEET_MISMATCH" };
        const file = DriveApp.getFileById(fileId), registered = props.getProperty("MI_DIRECT_SHEET_" + id);
        if (registered && registered !== fileId) return { ok: !1, error: "EVENT_SHEET_MISMATCH" };
        if (!registered) {
          const markers = SpreadsheetApp.openById(fileId).createDeveloperMetadataFinder().withKey("MI_ID_EVENTO").withLocationType(SpreadsheetApp.DeveloperMetadataLocationType.SHEET).find();
          if (!markers.length || markers.some((marker) => marker.getValue() !== id)) return { ok: !1, error: "EVENT_SHEET_MISMATCH" };
        }
        file.isTrashed() || file.setTrashed(!0);
      }
      job.fileIndex++, props.setProperty(key, JSON.stringify(job));
    }
    return job.files.forEach((file) => {
      props.deleteProperty("MI_DIRECT_VIEW_" + file), props.deleteProperty("MI_READ_ONLY_" + file), props.deleteProperty("MI_MONEY_FORMAT_" + file), props.deleteProperty("MI_DIRECT_MANAGEMENT_" + file), props.deleteProperty("MI_WRITE_" + file);
    }), props.deleteProperty("MI_DIRECT_GENERATION_" + id), props.deleteProperty("MI_DIRECT_SHEET_" + id), job.complete = !0, props.setProperty(key, JSON.stringify(job)), { ok: !0, complete: !0, removed: 0, sheet_url: sheetUrl };
  } finally {
    lock.releaseLock();
  }
}
const MI_TEST_EMAIL_PROPERTY = "MI_EMAIL_TEST_RECIPIENT";
function archivioRicevuteEmail_(props, context, create) {
  if (context.ledger) return context.ledger;
  let id = String(props.getProperty("MI_EMAIL_LEDGER_SPREADSHEET_ID") || "");
  if (!id && !create) return null;
  let book;
  if (id)
    book = SpreadsheetApp.openById(id);
  else {
    book = SpreadsheetApp.create("Modulo Iscrizioni — Registro tecnico consegne");
    const sheet = book.getSheets()[0];
    sheet.setName("Consegne"), sheet.getRange(1, 1, 1, 2).setValues([["Chiave tecnica", "Stato consegna"]]), SpreadsheetApp.flush(), id = book.getId(), props.setProperty("MI_EMAIL_LEDGER_SPREADSHEET_ID", id);
  }
  if (context.ledger = book.getSheetByName("Consegne"), !context.ledger) throw new Error("EMAIL_LEDGER_UNAVAILABLE");
  return context.ledger;
}
function cercaRicevutaEmail_(props, context, key) {
  const current = String(props.getProperty(key) || "");
  if (current) return current;
  const sheet = archivioRicevuteEmail_(props, context, !1);
  if (!sheet || sheet.getLastRow() < 2) return "";
  const found = sheet.getRange(2, 1, sheet.getLastRow() - 1, 1).createTextFinder(key).matchEntireCell(!0).findAll();
  return found.length ? String(sheet.getRange(found[found.length - 1].getRow(), 2).getValue() || "") : "";
}
function assicuraSpazioRicevuteEmail_(props, context) {
  const all = props.getProperties();
  if (Object.keys(all).reduce((n, k) => n + 2 * (k.length + String(all[k]).length), 0) < 3e5) return;
  const keys = Object.keys(all).filter((k) => /^MI_EMAIL_DELIVERY_[a-f0-9]{64}$/.test(k) && /^(ACCEPTED|SENDING)\|/.test(String(all[k]))).sort();
  if (!keys.length) throw new Error("EMAIL_LEDGER_CAPACITY");
  const sheet = archivioRicevuteEmail_(props, context, !0), rows = keys.map((k) => [k, String(all[k])]), required = sheet.getLastRow() + rows.length;
  sheet.getMaxRows() < required && sheet.insertRowsAfter(sheet.getMaxRows(), required - sheet.getMaxRows()), sheet.getRange(sheet.getLastRow() + 1, 1, rows.length, 2).setValues(rows), SpreadsheetApp.flush(), keys.forEach((k) => props.deleteProperty(k));
}
function statoCanaleEmail_() {
  const sender = String(Session.getEffectiveUser().getEmail() || "").trim().toLowerCase(), expected = String(PropertiesService.getScriptProperties().getProperty("MI_EMAIL_SENDER") || "").trim().toLowerCase(), authorized = expected && sender === expected;
  return { ok: !!authorized, error: authorized ? "" : "EMAIL_SENDER_NOT_AUTHORIZED", channel: "GOOGLE_WORKSPACE", sender };
}
function pulisciRicevuteEmail_(props, context) {
  context = context || {};
  const now = Date.now(), last = Number(props.getProperty("MI_EMAIL_LEDGER_CLEANED_AT") || 0);
  if (now - last < 864e5) return;
  const all = props.getProperties(), sheet = archivioRicevuteEmail_(props, context, !1), rows = sheet && sheet.getLastRow() > 1 ? sheet.getRange(2, 1, sheet.getLastRow() - 1, 2).getValues() : [], keys = Object.keys(all).filter((key) => /^MI_EMAIL_DELIVERY_[a-f0-9]{64}$/.test(key)), events = /* @__PURE__ */ new Map(), bind = (key, value) => {
    const parts = String(value || "").split("|");
    /^MI_EMAIL_DELIVERY_[a-f0-9]{64}$/.test(key) && /^[1-9][0-9]*$/.test(parts[2] || "") && events.set(key, parts[2]);
  };
  rows.forEach((row) => bind(String(row[0]), row[1])), keys.forEach((key) => bind(key, all[key]));
  const ids = [...new Set(events.values())], deadlines = {};
  try {
    for (let i = 0; i < ids.length; i += 100) {
      const result = inviaComandoWordPress_("GET_EMAIL_RETENTION", { event_ids: ids.slice(i, i + 100) });
      if (!result || result.ok !== !0 || !result.deadlines || typeof result.deadlines != "object") throw new Error("EMAIL_RETENTION_UNAVAILABLE");
      Object.assign(deadlines, result.deadlines);
    }
  } catch (error) {
    console.error("EMAIL_RETENTION_DEFERRED", String(error)), props.setProperty("MI_EMAIL_LEDGER_CLEANED_AT", String(now));
    return;
  }
  const lock = LockService.getScriptLock();
  if (!lock.tryLock(100)) return { ok: !1, busy: !0 };
  try {
    const currentSheet = archivioRicevuteEmail_(props, {}, !1), currentRows = currentSheet && currentSheet.getLastRow() > 1 ? currentSheet.getRange(2, 1, currentSheet.getLastRow() - 1, 2).getValues() : [], currentProperties = props.getProperties(), expired = (key, value) => {
      const parts = String(value || "").split("|"), sent = Number(parts[1]), deadline = Number(deadlines[parts[2]] || 0);
      return parts[0] === "ACCEPTED" && sent > 0 && Number.isFinite(sent) && deadline > 0 && now > deadline && now - sent > 90 * 864e5;
    };
    let end = -1;
    for (let i = currentRows.length - 1; i >= -1; i--)
      i >= 0 && expired(String(currentRows[i][0]), currentRows[i][1]) ? end < 0 && (end = i) : end >= 0 && (currentSheet.deleteRows(i + 3, end - i), end = -1);
    currentSheet && SpreadsheetApp.flush(), Object.keys(currentProperties).filter((key) => /^MI_EMAIL_DELIVERY_[a-f0-9]{64}$/.test(key)).forEach((key) => {
      expired(key, currentProperties[key]) && props.deleteProperty(key);
    }), props.setProperty("MI_EMAIL_LEDGER_CLEANED_AT", String(now));
  } finally {
    lock.releaseLock();
  }
}
function manutenzioneRicevuteEmail() {
  const props = PropertiesService.getScriptProperties();
  return Date.now() - Number(props.getProperty("MI_EMAIL_LEDGER_CLEANED_AT") || 0) < 864e5 ? { ok: !0, invariato: !0 } : pulisciRicevuteEmail_(props, {}) || { ok: !0 };
}
function inviaEmailConfermaStandardDaWordPress_(payload) {
  const sender = statoCanaleEmail_();
  return sender.ok ? String(payload && payload.indirizzo_mittente || sender.sender).trim().toLowerCase() !== String(sender.sender || "").trim().toLowerCase() ? { ok: !1, error: "INVALID_SENDER_EMAIL" } : inviaEmailConfermaDaWordPress_(payload, { sender, senderPolicy: "DEFAULT" }) : sender;
}
function inviaEmailConfermaMittenteDaWordPress_(payload) {
  const sender = statoCanaleEmail_();
  if (!sender.ok) return sender;
  const requested = String(payload && payload.indirizzo_mittente || "").trim().toLowerCase();
  return !requested || requested === String(sender.sender || "").trim().toLowerCase() ? { ok: !1, error: "INVALID_SENDER_EMAIL" } : inviaEmailConfermaDaWordPress_(payload, { sender, senderPolicy: "EXPLICIT" });
}
function inviaEmailConfermaDaWordPress_(payload, context) {
  context = context || {}, context.transportStarted = !1;
  try {
    return eseguiConsegnaEmail_(payload, context);
  } catch (error) {
    return console.error("EMAIL_PREPARE_FAILED", String(error)), { ok: !1, error: context.transportStarted ? "EMAIL_DELIVERY_UNCERTAIN" : "EMAIL_STORAGE_UNAVAILABLE" };
  }
}
function eseguiConsegnaEmail_(payload, context) {
  const p = payload || {}, sender = context.sender || (context.sender = statoCanaleEmail_());
  if (!sender.ok) return sender;
  const recipient = String(p.destinatario || "").trim().toLowerCase();
  if (recipient.length > 254 || !/^[^\s@,;<>]+@[^\s@,;<>]+\.[^\s@,;<>]+$/.test(recipient) || !/^[a-f0-9]{64}$/.test(String(p.delivery_key || "")) || !["PROVA", "PROVA_PUNTUALE", "OPERATIVO"].includes(p.mode)) return { ok: !1, error: "INVALID_EMAIL_PAYLOAD" };
  if (p.mode === "PROVA_PUNTUALE" && p.test_only !== !0) return { ok: !1, error: "INVALID_EMAIL_PAYLOAD" };
  const props = PropertiesService.getScriptProperties();
  if (p.mode === "PROVA" && recipient !== String(props.getProperty(MI_TEST_EMAIL_PROPERTY) || "").trim().toLowerCase()) return { ok: !1, error: "TEST_RECIPIENT_MISMATCH" };
  const replyTo = String(p.reply_to || sender.sender).trim().toLowerCase();
  if (p.mode === "OPERATIVO" && (replyTo.length > 254 || !/^[^\s@,;<>]+@[^\s@,;<>]+\.[^\s@,;<>]+$/.test(replyTo))) return { ok: !1, error: "INVALID_REPLY_TO" };
  if (!p.oggetto || !p.testo || !p.html || String(p.oggetto).length > 250 || String(p.testo).length > 1e5 || String(p.html).length > 3e5 || /[\r\n]/.test(String(p.oggetto))) return { ok: !1, error: "INVALID_EMAIL_PAYLOAD" };
  const lock = LockService.getScriptLock(), senderName = String(p.nome_mittente || "").trim() || "Parrocchia Sant’Eugenio";
  if (senderName.length > 120 || /[\r\n\x00]/.test(senderName)) return { ok: !1, error: "INVALID_SENDER_NAME" };
  const requestedSender = String(p.indirizzo_mittente || sender.sender).trim().toLowerCase();
  if (requestedSender.length > 254 || !/^[^\s@,;<>]+@[^\s@,;<>]+\.[^\s@,;<>]+$/.test(requestedSender)) return { ok: !1, error: "INVALID_SENDER_EMAIL" };
  if (context.senderPolicy === "DEFAULT" && requestedSender !== String(sender.sender || "").trim().toLowerCase()) return { ok: !1, error: "INVALID_SENDER_EMAIL" };
  if (context.senderPolicy === "EXPLICIT" && requestedSender === String(sender.sender || "").trim().toLowerCase()) return { ok: !1, error: "INVALID_SENDER_EMAIL" };
  if (!lock.tryLock(1e3)) return { ok: !1, error: "EMAIL_BUSY" };
  try {
    const key = "MI_EMAIL_DELIVERY_" + p.delivery_key;
    let previous;
    try {
      assicuraSpazioRicevuteEmail_(props, context), previous = cercaRicevutaEmail_(props, context, key);
    } catch {
      return { ok: !1, error: "EMAIL_STORAGE_UNAVAILABLE" };
    }
    if (previous)
      return previous.startsWith("ACCEPTED|") && previous.split("|").length === 2 && /^[1-9][0-9]*$/.test(String(p.event_id || "")) && props.setProperty(key, previous + "|" + p.event_id), previous.startsWith("ACCEPTED|") ? { ok: !0, channel: "GOOGLE_WORKSPACE", replayed: !0 } : { ok: !1, error: "EMAIL_DELIVERY_UNCERTAIN" };
    let alias = "";
    if (requestedSender !== sender.sender) {
      try {
        alias = (context.aliases || (context.aliases = GmailApp.getAliases())).find((address) => String(address).toLowerCase() === requestedSender) || "";
      } catch {
        return { ok: !1, error: "EMAIL_ALIAS_CHECK_FAILED" };
      }
      if (!alias) return { ok: !1, error: "EMAIL_ALIAS_NOT_AUTHORIZED" };
    }
    if (MailApp.getRemainingDailyQuota() < 1) return { ok: !1, error: "EMAIL_QUOTA_EXCEEDED" };
    const options = { to: recipient, subject: String(p.oggetto), body: String(p.testo), htmlBody: String(p.html), name: senderName, replyTo: ["PROVA", "PROVA_PUNTUALE"].includes(p.mode) ? recipient : replyTo };
    p.codice_svg && (options.inlineImages = { "mi-registration-code": Utilities.newBlob(String(p.codice_svg), "image/svg+xml", "codice-iscrizione.svg") });
    const eventSuffix = /^[1-9][0-9]*$/.test(String(p.event_id || "")) ? "|" + p.event_id : "";
    try {
      props.setProperty(key, "SENDING|" + Date.now() + eventSuffix);
    } catch {
      return { ok: !1, error: "EMAIL_STORAGE_UNAVAILABLE" };
    }
    context.transportStarted = !0;
    try {
      alias ? (options.from = alias, GmailApp.sendEmail(recipient, options.subject, options.body, options)) : MailApp.sendEmail(options);
    } catch (error) {
      return console.error("EMAIL_SEND_FAILED", String(error)), { ok: !1, error: "EMAIL_DELIVERY_UNCERTAIN" };
    }
    try {
      props.setProperty(key, "ACCEPTED|" + Date.now() + eventSuffix);
    } catch {
      return { ok: !1, error: "EMAIL_DELIVERY_UNCERTAIN" };
    }
    return { ok: !0, channel: "GOOGLE_WORKSPACE", sender: requestedSender };
  } finally {
    lock.releaseLock();
  }
}
function verificaMittentiEmailAutorizzati() {
  const state = statoCanaleEmail_();
  if (!state.ok) throw new Error(state.error);
  const aliases = GmailApp.getAliases();
  return console.log("Mittenti aggiuntivi autorizzati: " + aliases.join(", ")), { sender: state.sender, aliases };
}
function inviaEmailProvaDaWordPress_(payload) {
  payload = payload && typeof payload == "object" ? payload : {};
  const sender = statoCanaleEmail_();
  if (!sender.ok) return sender;
  const destinatarioConfigurato = String(PropertiesService.getScriptProperties().getProperty(MI_TEST_EMAIL_PROPERTY) || "").trim().toLowerCase(), destinatario = normalizzaTesto_(payload.destinatario, 254).trim().toLowerCase();
  if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(destinatarioConfigurato)) return { ok: !1, error: "TEST_RECIPIENT_NOT_CONFIGURED" };
  if (destinatario !== destinatarioConfigurato) return { ok: !1, error: "TEST_RECIPIENT_MISMATCH" };
  const oggetto = normalizzaTesto_(payload.oggetto, 180), testo = String(payload.testo || "").slice(0, 12e3), html = String(payload.html || "").slice(0, 6e4);
  return !oggetto || !testo || !html ? { ok: !1, error: "INVALID_EMAIL_PAYLOAD" } : MailApp.getRemainingDailyQuota() < 1 ? { ok: !1, error: "EMAIL_QUOTA_EXCEEDED" } : inviaEmailConfermaDaWordPress_({
    destinatario: destinatarioConfigurato,
    oggetto,
    testo,
    html,
    delivery_key: payload.delivery_key,
    indirizzo_mittente: payload.indirizzo_mittente || sender.sender,
    mode: "PROVA",
    nome_mittente: "Modulo Iscrizioni",
    reply_to: destinatarioConfigurato
  });
}
function inviaEmailLottoDaWordPress_(payload) {
  const messages = payload && payload.messages;
  if (!Array.isArray(messages) || messages.length < 1 || messages.length > 10 || messages.some((p) => !p || !/^[a-f0-9]{64}$/.test(String(p.delivery_key || ""))) || new Set(messages.map((p) => p.delivery_key)).size !== messages.length) return { ok: !1, error: "INVALID_EMAIL_PAYLOAD" };
  const results = {}, started = Date.now(), context = {};
  let stop = "";
  for (const message of messages) {
    const key = message.delivery_key;
    if (stop || Date.now() - started >= 2e4) {
      results[key] = { ok: !1, error: stop || "EMAIL_DEFERRED" };
      continue;
    }
    try {
      results[key] = inviaEmailConfermaDaWordPress_(message, context);
    } catch (error) {
      console.error("EMAIL_BATCH_ITEM_FAILED", String(error)), results[key] = { ok: !1, error: "EMAIL_DELIVERY_UNCERTAIN" };
    }
    ["EMAIL_QUOTA_EXCEEDED", "EMAIL_BUSY", "WORKSPACE_BUSY", "EMAIL_STORAGE_UNAVAILABLE"].includes(results[key].error) && (stop = results[key].error);
  }
  const response = { ok: !0, channel: "GOOGLE_WORKSPACE", results };
  try {
    response.quota_remaining = MailApp.getRemainingDailyQuota();
  } catch {
    console.error("EMAIL_QUOTA_UNAVAILABLE");
  }
  return response;
}
function abilitaLetturaFoglioEventoConLink_(idFoglio) {
  const file = DriveApp.getFileById(String(idFoglio));
  (file.getSharingAccess() !== DriveApp.Access.ANYONE_WITH_LINK || file.getSharingPermission() !== DriveApp.Permission.VIEW) && file.setSharing(DriveApp.Access.ANYONE_WITH_LINK, DriveApp.Permission.VIEW);
}
function verificaFoglioEventoDaWordPress_(payload) {
  const idEvento = normalizzaTesto_((payload || {}).id_evento, 40);
  if ((payload || {}).direct_projection !== !0) return { ok: !1, error: "USE_DIRECT_PROJECTION" };
  if (!/^\d+$/.test(idEvento)) return { ok: !1, error: "EVENTO_NON_VALIDO" };
  try {
    const opened = apriFoglioEventoFirmato_({ event_id: idEvento, sheet_id: String((payload || {}).id_foglio || "") }, !1);
    return abilitaLetturaFoglioEventoConLink_(opened.book.getId()), { ok: !0, esiste: !0, id_evento: idEvento, id_foglio: opened.book.getId(), url_foglio: opened.book.getUrl() };
  } catch (error) {
    return String(error && error.message ? error.message : error) === "EVENT_SHEET_MISSING" ? { ok: !0, esiste: !1, id_evento: idEvento } : { ok: !1, error: "SHEET_UNAVAILABLE", id_evento: idEvento };
  }
}
function verificaFogliEventoDaWordPress_(payload) {
  if ((payload || {}).direct_projection !== !0 || !Array.isArray((payload || {}).fogli)) return { ok: !1, error: "USE_DIRECT_PROJECTION" };
  const stati = [];
  return payload.fogli.slice(0, 100).forEach((item) => {
    const id = normalizzaTesto_((item || {}).id_evento, 40);
    if (!/^\d+$/.test(id)) return;
    const stato = verificaFoglioEventoDaWordPress_({ id_evento: id, id_foglio: String((item || {}).id_foglio || ""), direct_projection: !0 });
    stati.push(stato.ok ? { ok: !0, id_evento: id, esiste: !!stato.esiste, id_foglio: String(stato.id_foglio || ""), url_foglio: String(stato.url_foglio || "") } : { ok: !1, id_evento: id, error: String(stato.error || "SHEET_UNAVAILABLE") });
  }), { ok: !0, stati };
}
function organizzaFogliEventoDaWordPress_(payload) {
  if (payload = payload || {}, payload.direct_projection !== !0 || !Array.isArray(payload.fogli_correnti) && !Array.isArray(payload.fogli_passati)) return { ok: !1, error: "USE_DIRECT_PROJECTION" };
  const cartelle = ottieniCartelleEventi_(), risultati = [], move = (items, folder, destination) => (Array.isArray(items) ? items : []).slice(0, 200).forEach((item) => {
    const id = normalizzaTesto_((item || {}).id_evento, 40), sheetId = String((item || {}).id_foglio || "");
    try {
      if (!/^\d+$/.test(id) || !seriaIdFoglioDiretto_(sheetId)) throw new Error("FOGLIO_NON_DISPONIBILE");
      const opened = apriFoglioEventoFirmato_({ event_id: id, sheet_id: sheetId }, !1);
      DriveApp.getFileById(opened.book.getId()).moveTo(folder), risultati.push({ id_evento: id, ok: !0, cartella: destination });
    } catch (error) {
      risultati.push({ id_evento: id, ok: !1, errore: normalizzaTesto_(error && error.message ? error.message : error, 200) });
    }
  });
  return move(payload.fogli_correnti, cartelle.eventi, "EVENTI"), move(payload.fogli_passati, cartelle.passati, "EVENTI/EVENTI PASSATI"), { ok: !0, risultati };
}
function seriaIdFoglioDiretto_(value) {
  return /^[A-Za-z0-9_-]{20,}$/.test(String(value || ""));
}
function ottieniCartelleEventi_() {
  const principale = DriveApp.getRootFolder(), esistenti = principale.getFoldersByName("EVENTI"), eventi = esistenti.hasNext() ? esistenti.next() : principale.createFolder("EVENTI"), archivi = eventi.getFoldersByName("EVENTI PASSATI"), passati = archivi.hasNext() ? archivi.next() : eventi.createFolder("EVENTI PASSATI");
  return { eventi, passati };
}
function spostaFoglioAccantoAlDatabase_(idFoglio) {
  const cartella = ottieniCartelleEventi_().eventi;
  return DriveApp.getFileById(String(idFoglio)).moveTo(cartella), "EVENTI";
}
function mappaColonneEvento_(scheda) {
  const mappa = /* @__PURE__ */ Object.create(null), posizioni = {};
  return scheda.createDeveloperMetadataFinder().withKey("MI_CAMPO").find().forEach(function(meta) {
    const range = meta.getLocation().getColumn();
    if (!range) throw new Error("Metadato campo senza colonna.");
    const key = meta.getValue(), col = range.getColumn();
    if (mappa[key] || posizioni[col]) throw new Error("Identificativi di colonna duplicati: correggere il foglio.");
    mappa[key] = col, posizioni[col] = !0;
  }), mappa;
}
function identificaColonnaEvento_(scheda, colonna, key) {
  intervalloColonnaEvento_(scheda, colonna).addDeveloperMetadata("MI_CAMPO", key);
}
function intervalloColonnaEvento_(scheda, colonna) {
  let lettere = "";
  for (let n = colonna; n > 0; n = Math.floor((n - 1) / 26))
    lettere = String.fromCharCode(65 + (n - 1) % 26) + lettere;
  return scheda.getRange(lettere + ":" + lettere);
}
function decodificaProiezioneDiretta_(payload) {
  const encoded = String((payload || {}).projection_gzip || ""), expected = String((payload || {}).projection_hash || "").toLowerCase();
  if (!encoded || encoded.length > 8e6 || !/^[a-f0-9]{64}$/.test(expected)) throw new Error("INVALID_EVENT_PROJECTION");
  let json;
  try {
    const bytes = Utilities.base64Decode(encoded);
    json = Utilities.ungzip(Utilities.newBlob(bytes, "application/gzip", "event-projection.gz")).getDataAsString("UTF-8");
  } catch {
    throw new Error("INVALID_EVENT_PROJECTION");
  }
  if (json.length > 12e6) throw new Error("EVENT_PROJECTION_TOO_LARGE");
  const actual = Utilities.computeDigest(Utilities.DigestAlgorithm.SHA_256, json, Utilities.Charset.UTF_8).map((value) => ("0" + (value & 255).toString(16)).slice(-2)).join("");
  if (!confrontaInTempoCostante_(actual, expected)) throw new Error("INVALID_EVENT_PROJECTION_HASH");
  let projection;
  try {
    projection = JSON.parse(json);
  } catch {
    throw new Error("INVALID_EVENT_PROJECTION");
  }
  if (!projection || typeof projection != "object" || Array.isArray(projection)) throw new Error("INVALID_EVENT_PROJECTION");
  return projection;
}
function caricaProiezioneDiretta_(payload) {
  if ((payload || {}).projection_pull !== !0) return decodificaProiezioneDiretta_(payload);
  if ((payload || {}).projection_gzip) throw new Error("INVALID_EVENT_PROJECTION");
  const expected = String(payload.projection_hash || "").toLowerCase(), fingerprint = String(payload.fingerprint || "").toLowerCase();
  if (!/^[a-f0-9]{64}$/.test(expected) || !/^[a-f0-9]{64}$/.test(fingerprint)) throw new Error("INVALID_EVENT_PROJECTION");
  const result = inviaComandoWordPress_("GET_EVENT_PROJECTION", { event_id: String(payload.event_id || ""), projection_hash: expected, fingerprint });
  if (!result || result.ok !== !0 || String(result.projection_hash || "").toLowerCase() !== expected) throw new Error("INVALID_EVENT_PROJECTION_HASH");
  return decodificaProiezioneDiretta_({ projection_gzip: result.projection_gzip, projection_hash: expected });
}
function validaProiezioneDiretta_(eventId, projection) {
  const event = projection.event || {}, registrations = projection.registrations, participants = projection.participants, payments = projection.payments;
  if (String(event.id_evento) !== eventId || !Array.isArray(registrations) || !Array.isArray(participants) || !Array.isArray(payments) || registrations.length > 1e4 || participants.length > 5e4 || payments.length > 1e5) throw new Error("INVALID_EVENT_PROJECTION");
  const orders = /* @__PURE__ */ new Set();
  registrations.forEach((row) => {
    const code = String(row.codice_ordine || "");
    if (!/^[A-Za-z0-9_-]{3,64}$/.test(code) || String(row.id_evento) !== eventId || orders.has(code) || !/^(0|[1-9][0-9]{0,19})$/.test(String(row.workspace_revision))) throw new Error("INVALID_EVENT_PROJECTION");
    orders.add(code);
  });
  const identities = /* @__PURE__ */ new Set();
  participants.forEach((row) => {
    const id = JSON.stringify([String(row.codice_ordine || ""), Number(row.numero_partecipante)]);
    if (!orders.has(String(row.codice_ordine)) || !Number.isInteger(Number(row.numero_partecipante)) || Number(row.numero_partecipante) < 1 || identities.has(id)) throw new Error("INVALID_EVENT_PROJECTION");
    identities.add(id);
  }), payments.forEach((row) => {
    if (!orders.has(String(row.codice_ordine)) || !String(row.id_pagamento || "")) throw new Error("INVALID_EVENT_PROJECTION");
  });
}
function generaVistaDaProiezioneDiretta_(projection) {
  const cache = creaCacheDecodificaVista_(), evento = projection.event, idEvento = String(evento.id_evento), iscrizioni = projection.registrations, partecipanti = projection.participants, pagamenti = projection.payments, iscrizioniPerCodice = iscrizioni.reduce((index, row) => (index[String(row.codice_ordine)] = row, index), {}), cronologia = cache.object(evento.schema_vista_json).registration_timestamps === !0, attive = partecipanti.filter((row) => {
    const ordine = iscrizioniPerCodice[String(row.codice_ordine)];
    if (!ordine) return !1;
    const stato = String(ordine.stato).toUpperCase(), persona = String(row.stato_partecipante || "ACTIVE").toUpperCase();
    return cronologia ? !["SCADUTO", "EXPIRED"].includes(stato) && ["ACTIVE", "CANCELLED"].includes(persona) : !["ANNULLATO", "SCADUTO", "CANCELLED", "EXPIRED"].includes(stato) && persona === "ACTIVE";
  }), profilo = determinaProfiloVistaOperativa_(iscrizioni, attive, evento.profilo_operativo, cache), catalogo = campiElencoOperativo_(!0, attive, cache).reduce((index, field) => (index[field.key] = field, index), {}), colonne = profilo.campi.filter((key) => !!catalogo[key]).map((key) => ({ key, label: catalogo[key].label, gruppo: gruppoCampoVistaOperativa_(key), comprimibile: ["paid_cash", "paid_transfer", "paid_card"].includes(key) }));
  aggiungiColonneServizi_(colonne, decodificaElenco_(evento.servizi_json)), aggiungiColonneDomande_(colonne, evento, iscrizioni, attive, cache), applicaSchemaColonneEvento_(colonne, evento, iscrizioni, attive, pagamenti, cache), aggiungiColonneCronologiaEvento_(colonne, evento);
  const scelte = /* @__PURE__ */ new Map(), ordiniVisibili = new Set(attive.map((row) => String(row.codice_ordine)));
  iscrizioni.forEach((row) => {
    if (!ordiniVisibili.has(String(row.codice_ordine))) return;
    const scelta = cache.object(row.snapshot_json).consents?.marketing?.group_choice;
    (scelta === "YES" || scelta === "UNSELECTED") && scelte.set(String(row.codice_ordine), scelta === "YES" ? "Sì" : "Non selezionato");
  }), scelte.size && colonne.push({ key: "group_choice", label: "Eventi simili (scelta all’iscrizione)", gruppo: "Prenotazione" }), anteponiColonnaProgressiva_(colonne);
  const referentiImporti = referentiImportiOrdine_(attive), righe = attive.map((persona, indice) => {
    const iscrizione = iscrizioniPerCodice[String(persona.codice_ordine)], dati = cache.object(persona.dati_aggiuntivi_json), valori = {};
    colonne.forEach((colonna) => valori[colonna.key] = valoreCampoElenco_(colonna.key, evento, iscrizione, persona, dati, pagamenti, cache)), Object.prototype.hasOwnProperty.call(valori, "participant_number") && (valori.participant_number = indice + 1);
    const personale = { total: "totale_centesimi", paid: "versato_centesimi", balance: "saldo_centesimi" }, referente = referentiImporti.get(String(persona.codice_ordine)) === persona;
    return Object.keys(personale).forEach((key) => {
      const amount = persona[personale[key]];
      amount !== "" && amount != null && Number.isFinite(Number(amount)) ? valori[key] = Number(amount) / 100 : referente || (valori[key] = "");
    }), scelte.size && (valori.group_choice = referente && scelte.get(String(persona.codice_ordine)) || ""), referente || ["paid_cash", "paid_transfer", "paid_card"].forEach((key) => valori[key] = ""), { codice_ordine: String(persona.codice_ordine), numero_partecipante: Number(persona.numero_partecipante), valori, workspace_revision: String(iscrizione.workspace_revision || "") };
  });
  return { evento: { id: idEvento, titolo: String(evento.titolo || idEvento) }, sola_lettura: vistaEventoSolaLettura_(evento, colonne), profilo: profilo.id, nome_profilo: profilo.nome, personalizzata: !1, conservata: !1, colonne, righe, revisioniOrdini: Object.fromEntries(iscrizioni.map((row) => [row.codice_ordine, row.workspace_revision])) };
}
function apriFoglioEventoFirmato_(payload, create, title) {
  const eventId = String((payload || {}).event_id || ""), properties = PropertiesService.getScriptProperties(), registryKey = "MI_DIRECT_SHEET_" + eventId, explicit = String((payload || {}).sheet_id || "");
  let requested = String(explicit || properties.getProperty(registryKey) || "");
  if (!/^[1-9][0-9]*$/.test(eventId) || requested && !/^[A-Za-z0-9_-]{20,}$/.test(requested)) throw new Error("INVALID_EVENT_SHEET");
  let book, created = !1;
  if (requested) {
    const metadata = metadatiFileDriveOperativo_(requested);
    if (metadata)
      if (metadata.trashed === !0) {
        if (explicit || !create) throw new Error("EVENT_SHEET_MISSING");
        properties.deleteProperty(registryKey), requested = "";
      } else book = SpreadsheetApp.openById(requested);
    else {
      if (!create) throw new Error("EVENT_SHEET_MISSING");
      properties.deleteProperty(registryKey), requested = "";
    }
  }
  if (!book) {
    if (!create) throw new Error("EVENT_SHEET_MISSING");
    book = SpreadsheetApp.create("Evento " + eventId + " - " + String(title || eventId).replace(/[\\/:*?"<>|#%{}]/g, " ").replace(/\s+/g, " ").trim().slice(0, 140)), properties.setProperty(registryKey, book.getId()), spostaFoglioAccantoAlDatabase_(book.getId()), created = !0;
  }
  const markers = book.createDeveloperMetadataFinder().withKey("MI_ID_EVENTO").withLocationType(SpreadsheetApp.DeveloperMetadataLocationType.SHEET).find(), named = book.getSheetByName("Dati operativi");
  let sheet;
  if (markers.length) {
    if (sheet = markers[0].getLocation().getSheet(), markers.some((marker) => marker.getValue() !== eventId || marker.getLocation().getSheet().getSheetId() !== sheet.getSheetId())) throw new Error("EVENT_SHEET_MISMATCH");
    if (named && named.getSheetId() !== sheet.getSheetId()) throw new Error("EVENT_SHEET_MISMATCH");
  } else {
    if (sheet = named, !sheet) {
      const tabs = book.getSheets(), registeredBlank = create && requested === properties.getProperty(registryKey) && tabs.length === 1 && /^(Sheet1|Foglio1)$/.test(tabs[0].getName()) && tabs[0].getLastRow() === 0;
      if (!created && !registeredBlank) throw new Error("EVENT_SHEET_MISMATCH");
      sheet = tabs[0];
    }
    sheet.addDeveloperMetadata("MI_ID_EVENTO", eventId);
  }
  return named || sheet.setName("Dati operativi"), properties.getProperty(registryKey) !== book.getId() && properties.setProperty(registryKey, book.getId()), { book, sheet, created, eventId };
}
function aggiornaPagamentiDaProiezione_(book, projection, readOnly) {
  const schema = decodificaOggetto_(projection.event.schema_vista_json), payments = projection.payments, props = PropertiesService.getScriptProperties(), management = book.getSheetByName("Gestione evento"), managementKey = "MI_DIRECT_MANAGEMENT_" + book.getId(), managementVersion = String(props.getProperty("MI_WORDPRESS_COMMAND_URL") || "");
  if (readOnly) {
    const data = book.getSheetByName("Dati operativi");
    data && data.showSheet(), data && management && !management.isSheetHidden() && management.hideSheet();
  } else
    management && management.isSheetHidden() && management.showSheet(), (!management || props.getProperty(managementKey) !== managementVersion) && (preparaAccessoGestioneEvento_(book, String(projection.event.id_evento)), props.setProperty(managementKey, managementVersion));
  let sheet = book.getSheetByName("Pagamenti");
  if (["NONE", "ZERO"].includes(schema.pricing) && !payments.length) {
    sheet && book.getSheets().some((s) => s.getName() !== "Pagamenti" && !s.isSheetHidden()) && sheet.hideSheet();
    return;
  }
  sheet = sheet || book.insertSheet("Pagamenti"), sheet.isSheetHidden() && sheet.showSheet(), proteggiProiezione_(sheet), sheet.setFrozenRows(1);
  const headers = ["Movimento", "Prenotazione", "Data", "Tipo", "Importo (€)", "Metodo", "Riferimento", "Operatore", "Nota"], rows = payments.slice().sort((a, b) => (Date.parse(a.data_effettiva) || 0) - (Date.parse(b.data_effettiva) || 0)).map((row) => [row.id_pagamento, row.codice_ordine, row.data_effettiva, row.tipo_movimento, (["RIMBORSO", "STORNO", "REFUND"].includes(String(row.tipo_movimento).toUpperCase()) ? -1 : 1) * Math.abs(Number(row.importo_centesimi) || 0) / 100, row.fonte_pagamento, row.riferimento_esterno, row.etichetta_operatore, row.nota_amministrativa].map((value) => typeof value == "string" ? testoCellaOperativa_(value) : value));
  estendiGrigliaProiezione_(sheet, rows.length + 1, headers.length);
  const oldCount = Math.max(0, sheet.getLastRow() - 1), old = oldCount ? sheet.getRange(2, 1, oldCount, headers.length).getValues() : [];
  righeProiezioneUguali_(sheet.getRange(1, 1, 1, headers.length).getValues()[0], headers) || sheet.getRange(1, 1, 1, headers.length).setValues([headers]).setFontWeight("bold"), blocchiRigheProiezione_(old, rows, 2).forEach((block) => {
    const height = block.values.length;
    sheet.getRange(block.row, 1, height, 4).setNumberFormat("@"), sheet.getRange(block.row, 6, height, 4).setNumberFormat("@"), sheet.getRange(block.row, 5, height, 1).setNumberFormat("#,##0.00"), sheet.getRange(block.row, 1, height, headers.length).setValues(block.values);
  }), oldCount > rows.length && sheet.getRange(rows.length + 2, 1, oldCount - rows.length, headers.length).clearContent();
}
function proiettaEventoDaWordPress_(payload) {
  const started = Date.now(), timings = {};
  if (payload && payload.background === !0 && Number(PropertiesService.getScriptProperties().getProperty("MI_INTERACTIVE_OPEN_UNTIL") || 0) > started) return { ok: !0, ready: !1, busy: !0, retry_after: 3 };
  const projection = caricaProiezioneDiretta_(payload), eventId = String((payload || {}).event_id || "");
  validaProiezioneDiretta_(eventId, projection), timings.load_ms = Date.now() - started;
  const previousGeneration = JSON.parse(PropertiesService.getScriptProperties().getProperty("MI_DIRECT_GENERATION_" + eventId) || "null"), incomingGeneration = String(payload.projection_generation || "");
  if (incomingGeneration && (!/^[1-9][0-9]{0,15}$/.test(incomingGeneration) || !Number.isSafeInteger(Number(incomingGeneration)))) throw new Error("INVALID_PROJECTION_GENERATION");
  if (previousGeneration && !incomingGeneration) throw new Error("PROJECTION_GENERATION_REQUIRED");
  if (previousGeneration && Number(incomingGeneration) <= Number(previousGeneration.generation) && (Number(incomingGeneration) < Number(previousGeneration.generation) || String(payload.projection_hash) !== previousGeneration.hash)) {
    const advanced = inviaComandoWordPress_("ADVANCE_PROJECTION_GENERATION", { event_id: eventId, generation: previousGeneration.generation, fingerprint: String(payload.fingerprint || "") });
    if (!advanced || advanced.ok !== !0) throw new Error("PROJECTION_RECOVERY_DEFERRED");
    return { ok: !0, ready: !1, busy: !0, retry_after: 3 };
  }
  const lock = LockService.getScriptLock();
  if ((payload || {}).background === !0) {
    if (!lock.tryLock(100)) return { ok: !0, ready: !1, busy: !0, retry_after: 3 };
  } else if (!lock.tryLock(1e3)) return { ok: !0, ready: !1, busy: !0, retry_after: 3 };
  const lockedAt = Date.now();
  timings.lock_wait_ms = lockedAt - started - timings.load_ms;
  try {
    if (typeof eventoInEliminazione_ == "function" && eventoInEliminazione_(eventId)) throw new Error("EVENT_DELETED");
    verificaGenerazioneProiezione_(eventId, payload);
    const opened = apriFoglioEventoFirmato_(payload, !0, projection.event.titolo), properties = PropertiesService.getScriptProperties(), key = "MI_DIRECT_VIEW_" + opened.book.getId(), fingerprint = String(payload.fingerprint || payload.projection_hash);
    let receipt;
    try {
      receipt = JSON.parse(properties.getProperty(key) || "null");
    } catch {
      receipt = null;
    }
    typeof riprendiScritturaProiezione_ == "function" && riprendiScritturaProiezione_(opened.sheet), abilitaLetturaFoglioEventoConLink_(opened.book.getId()), (!receipt || receipt.layout_version !== 3) && typeof riparaProgressivoSuIdentitaLegacy_ == "function" && riparaProgressivoSuIdentitaLegacy_(opened.sheet);
    const pending = modificheCorrentiFoglio_(opened.sheet);
    let result = { aggiunte: 0, manuali: pending.changes.length, conflitti: pending.errors.length };
    const changed = !receipt || receipt.fingerprint !== fingerprint || receipt.layout_version !== 3 || typeof receipt.read_only != "boolean" || pending.changes.length || pending.errors.length;
    timings.inspect_ms = Date.now() - lockedAt;
    const viewStarted = Date.now(), view = changed ? generaVistaDaProiezioneDiretta_(projection) : null, readOnly = view ? view.sola_lettura === !0 : receipt.read_only;
    timings.view_ms = Date.now() - viewStarted;
    const writeStarted = Date.now();
    changed && (properties.deleteProperty(key), result = scriviProiezioneEvento_(opened.sheet, view), aggiornaPagamentiDaProiezione_(opened.book, projection, readOnly)), SpreadsheetApp.flush();
    const complete = !result.manuali && !result.conflitti;
    changed && complete && properties.setProperty(key, JSON.stringify({ fingerprint, read_only: readOnly, layout_version: 3 })), timings.write_ms = Date.now() - writeStarted, timings.lock_ms = Date.now() - lockedAt, timings.total_ms = Date.now() - started;
    const response = { ok: !0, ready: complete, event_sheet_complete: complete, read_only: readOnly, id_foglio: opened.book.getId(), url_foglio: opened.book.getUrl(), pending_changes: !complete, creato: opened.created, projection_hash: String(payload.projection_hash || ""), fingerprint, event_schema: decodificaOggetto_(projection.event.schema_vista_json), operational_profile: String(projection.event.profilo_operativo || ""), esito: result };
    return (payload || {}).measure_performance === !0 && (response.performance = Object.assign(timings, { view_built: !!changed, registrations: projection.registrations.length, participants: projection.participants.length, payments: projection.payments.length })), response;
  } finally {
    lock.releaseLock();
  }
}
function verificaGenerazioneProiezione_(eventId, payload) {
  const props = PropertiesService.getScriptProperties(), key = "MI_DIRECT_GENERATION_" + eventId, stored = JSON.parse(props.getProperty(key) || "null"), generation = String(payload.projection_generation || "");
  if (!generation) {
    if (stored) throw new Error("PROJECTION_GENERATION_REQUIRED");
    return;
  }
  if (!/^[1-9][0-9]{0,15}$/.test(generation) || !Number.isSafeInteger(Number(generation))) throw new Error("INVALID_PROJECTION_GENERATION");
  const hash = String(payload.projection_hash || "");
  if (stored && (Number(generation) < Number(stored.generation) || generation === stored.generation && hash !== stored.hash)) throw new Error("STALE_EVENT_PROJECTION");
  (!stored || generation !== stored.generation) && props.setProperty(key, JSON.stringify({ generation, hash }));
}
function valoreConfrontoProiezione_(value) {
  return value instanceof Date ? value.getTime() : typeof value == "string" ? value.replace(/^'(?=[=+@-])/, "") : value ?? "";
}
function righeProiezioneUguali_(a, b) {
  return !!a && a.length === b.length && a.every((value, i) => valoreConfrontoProiezione_(value) === valoreConfrontoProiezione_(b[i]));
}
function blocchiRigheProiezione_(prima, dopo, primaRiga) {
  const blocks = [];
  return dopo.forEach((row, index) => {
    if (righeProiezioneUguali_(prima[index], row)) return;
    const last = blocks[blocks.length - 1], position = index + primaRiga;
    last && last.row + last.values.length === position ? last.values.push(row) : blocks.push({ row: position, values: [row] });
  }), blocks;
}
function estendiGrigliaProiezione_(sheet, rows, columns) {
  sheet.getMaxRows() < rows && sheet.insertRowsAfter(sheet.getMaxRows(), rows - sheet.getMaxRows()), sheet.getMaxColumns() < columns && sheet.insertColumnsAfter(sheet.getMaxColumns(), columns - sheet.getMaxColumns());
}
function pianoProiezioneIncrementale_(vista, mappa, correnti, intestazioni) {
  const dichiarate = vista.colonne.filter((c) => c.key !== "participant_number"), canoniche = [{ key: "participant_number", label: "N.", gruppo: "persona", comprimibile: !1 }].concat(dichiarate, [{ key: "_numero", label: "Partecipante interno" }, { key: "_ordine", label: "Prenotazione" }]), keys = Object.keys(mappa), same = keys.length === canoniche.length && canoniche.every((c) => Number.isInteger(mappa[c.key]) && mappa[c.key] >= 1 && mappa[c.key] <= canoniche.length) && new Set(Object.values(mappa)).size === canoniche.length, columns = same ? canoniche.slice().sort((a, b) => mappa[a.key] - mappa[b.key]) : canoniche, schemaChanged = !same, order = columns.findIndex((c) => c.key === "_ordine"), number = columns.findIndex((c) => c.key === "_numero"), progressive = columns.findIndex((c) => c.key === "participant_number"), identity = (row) => JSON.stringify([String(row[order]), Number(row[number])]), incoming = vista.righe.map((r, i) => columns.map((c) => c.key === "_numero" ? r.numero_partecipante : c.key === "_ordine" ? r.codice_ordine : c.key === "participant_number" ? i + 1 : typeof r.valori[c.key] == "number" && Number.isFinite(r.valori[c.key]) ? r.valori[c.key] : testoCellaOperativa_(r.valori[c.key]))), savedNumbers = /* @__PURE__ */ new Map();
  let maximum = 0;
  mappa._ordine && mappa._numero && mappa.participant_number && correnti.forEach((row) => {
    const value = Number(row[mappa.participant_number - 1]);
    Number.isSafeInteger(value) && value > 0 && (savedNumbers.set(JSON.stringify([String(row[mappa._ordine - 1]), Number(row[mappa._numero - 1])]), value), maximum = Math.max(maximum, value));
  }), incoming.forEach((row) => {
    const saved = savedNumbers.get(identity(row));
    if (saved !== void 0) row[progressive] = saved;
    else {
      if (maximum >= Number.MAX_SAFE_INTEGER) throw new Error("PARTICIPANT_NUMBER_EXHAUSTED");
      row[progressive] = ++maximum;
    }
  });
  let rows = incoming;
  if (same) {
    const remaining = new Map(incoming.map((row) => [identity(row), row]));
    rows = [], correnti.forEach((row) => {
      const key = identity(row);
      remaining.has(key) && (rows.push(remaining.get(key)), remaining.delete(key));
    }), remaining.forEach((row) => rows.push(row));
  }
  return {
    columns,
    rows,
    structural: schemaChanged,
    header: columns.map((c) => c.label),
    header_changed: schemaChanged || !righeProiezioneUguali_(intestazioni.slice(0, columns.length), columns.map((c) => c.label)),
    blocks: blocchiRigheProiezione_(schemaChanged ? [] : correnti.map((row) => row.slice(0, columns.length)), rows, 2),
    old_rows: correnti.length,
    read_only: vista.sola_lettura === !0
  };
}
function preparaScritturaProiezione_(sheet, plan) {
  const book = sheet.getParent(), props = PropertiesService.getScriptProperties(), key = "MI_WRITE_" + book.getId(), journal = book.getSheetByName("_MI_WRITE") || book.insertSheet("_MI_WRITE"), entries = [];
  plan.blocks.forEach((block) => block.values.forEach((row, index) => entries.push([block.row + index].concat(row.map((value) => JSON.stringify(value))))));
  const metadata = {
    columns: plan.columns,
    structural: plan.structural,
    header: plan.header,
    header_changed: plan.header_changed,
    target_rows: plan.rows.length,
    old_rows: plan.old_rows,
    read_only: plan.read_only,
    entries: entries.length
  };
  return estendiGrigliaProiezione_(journal, entries.length + 1, plan.columns.length + 1), journal.getRange(1, 1).setValue(JSON.stringify(metadata)), entries.length && journal.getRange(2, 1, entries.length, plan.columns.length + 1).setNumberFormat("@").setValues(entries), proteggiProiezione_(journal), journal.hideSheet(), SpreadsheetApp.flush(), props.setProperty(key, "READY"), metadata;
}
function aggiornaBaseIncrementale_(sheet, columns, count) {
  const book = sheet.getParent(), base = book.getSheetByName("_MI_BASE") || book.insertSheet("_MI_BASE"), display = count ? sheet.getRange(2, 1, count, columns.length).getDisplayValues() : [], order = columns.findIndex((c) => c.key === "_ordine"), number = columns.findIndex((c) => c.key === "_numero"), rows = display.map((row) => {
    const values = {};
    return columns.forEach((c, i) => {
      c.key !== "_ordine" && c.key !== "_numero" && (values[c.key] = row[i]);
    }), [row[order], Number(row[number]), JSON.stringify(values), ""];
  }), oldCount = Math.max(0, base.getLastRow() - 1), old = oldCount ? base.getRange(2, 1, oldCount, 4).getValues() : [];
  estendiGrigliaProiezione_(base, rows.length + 1, 4), base.getLastRow() || base.getRange(1, 1, 1, 4).setValues([["Prenotazione", "Partecipante", "Valori confermati", "Ricevute"]]), blocchiRigheProiezione_(old, rows, 2).forEach((block) => base.getRange(block.row, 1, block.values.length, 4).setValues(block.values)), oldCount > rows.length && base.getRange(rows.length + 2, 1, oldCount - rows.length, 4).clearContent(), proteggiProiezione_(base), base.hideSheet();
}
function riprendiScritturaProiezione_(sheet) {
  const book = sheet.getParent(), props = PropertiesService.getScriptProperties(), key = "MI_WRITE_" + book.getId(), stage = props.getProperty(key);
  if (!stage) return !1;
  const journal = book.getSheetByName("_MI_WRITE");
  if (!journal) throw new Error("PROJECTION_JOURNAL_MISSING");
  const plan = JSON.parse(String(journal.getRange(1, 1).getValue())), width = plan.columns.length, entries = plan.entries ? journal.getRange(2, 1, plan.entries, width + 1).getValues() : [];
  if (proteggiProiezione_(sheet), SpreadsheetApp.flush(), stage !== "COMMITTED") {
    estendiGrigliaProiezione_(sheet, plan.target_rows + 1, width), plan.structural && (sheet.createDeveloperMetadataFinder().withKey("MI_CAMPO").find().forEach((m) => m.remove()), sheet.clear(), sheet.getRange(1, 1, sheet.getMaxRows(), sheet.getMaxColumns()).clearDataValidations().breakApart(), sheet.showColumns(1, sheet.getMaxColumns()), plan.columns.forEach((c, i) => identificaColonnaEvento_(sheet, i + 1, c.key)), plan.columns.forEach((c, i) => {
      (c.key === "_numero" || c.key === "_ordine") && sheet.hideColumns(i + 1);
    })), plan.header_changed && sheet.getRange(1, 1, 1, width).setValues([plan.header]).setFontWeight("bold");
    let blocks = [];
    entries.forEach((entry) => {
      const position = Number(entry[0]), row = entry.slice(1).map((value) => JSON.parse(String(value))), last = blocks[blocks.length - 1];
      last && last.row + last.values.length === position ? last.values.push(row) : blocks.push({ row: position, values: [row] });
    }), blocks.forEach((block) => sheet.getRange(block.row, 1, block.values.length, width).setNumberFormat("@").setValues(block.values)), !plan.structural && plan.old_rows > plan.target_rows && sheet.getRange(plan.target_rows + 2, 1, plan.old_rows - plan.target_rows, width).clearContent().setBackground(null);
  }
  plan.columns.forEach((column, i) => {
    if (!plan.target_rows) return;
    const format = ["total", "paid", "balance", "paid_cash", "paid_transfer", "paid_card"].includes(column.key) ? "#,##0.00" : ["participant_number", "_numero"].includes(column.key) ? "0" : column.key.startsWith("option_") ? "0.########" : null;
    format && sheet.getRange(2, i + 1, plan.target_rows, 1).setNumberFormat(format);
  }), SpreadsheetApp.flush(), stage !== "COMMITTED" && (aggiornaBaseIncrementale_(sheet, plan.columns, plan.target_rows), SpreadsheetApp.flush(), props.setProperty(key, "COMMITTED"));
  const editable = [];
  return plan.columns.forEach((column, i) => {
    if ((!plan.read_only && campoModificabileFoglio_(column.key) || campoLocaleFoglio_(column.key)) && plan.target_rows) {
      const range = sheet.getRange(2, i + 1, plan.target_rows, 1);
      editable.push(range), plan.structural ? range.setBackground("#eef5fc") : plan.target_rows > plan.old_rows && sheet.getRange(plan.old_rows + 2, i + 1, plan.target_rows - plan.old_rows, 1).setBackground("#eef5fc");
    }
  }), plan.structural && sheet.setFrozenRows(1), proteggiProiezione_(sheet, editable), SpreadsheetApp.flush(), props.setProperty("MI_READ_ONLY_" + book.getId(), String(plan.read_only)), stage !== "COMMITTED" && props.setProperty("MI_MONEY_FORMAT_" + book.getId(), "2"), props.deleteProperty(key), journal.clearContents(), !0;
}
function scriviVistaIncrementale_(sheet, vista) {
  const map = mappaColonneEvento_(sheet), count = Math.max(0, sheet.getLastRow() - 1), width = sheet.getLastColumn(), old = count && width ? sheet.getRange(2, 1, count, width).getValues() : [], header = width ? sheet.getRange(1, 1, 1, width).getValues()[0] : [], plan = pianoProiezioneIncrementale_(vista, map, old, header), modeKey = "MI_READ_ONLY_" + sheet.getParent().getId(), props = PropertiesService.getScriptProperties();
  props.getProperty(modeKey) !== String(plan.read_only) && (plan.structural = !0), plan.structural && (plan.blocks = blocchiRigheProiezione_([], plan.rows, 2), plan.header_changed = !0);
  const changed = plan.blocks.reduce((sum, block) => sum + block.values.length, 0), written = !!(changed || plan.structural || plan.header_changed || plan.old_rows !== plan.rows.length || props.getProperty("MI_MONEY_FORMAT_" + sheet.getParent().getId()) !== "2");
  return written && (preparaScritturaProiezione_(sheet, plan), riprendiScritturaProiezione_(sheet), props.setProperty(modeKey, String(plan.read_only))), { aggiunte: Math.max(0, plan.rows.length - plan.old_rows), aggiornate: changed, manuali: 0, conflitti: 0, struttura: plan.structural, scritto: written };
}
function inviaComandoWordPress_(action, payload) {
  const properties = PropertiesService.getScriptProperties(), url = String(properties.getProperty("MI_WORDPRESS_COMMAND_URL") || "").trim();
  if (!/^https:\/\//.test(url)) throw new Error("Configura prima il collegamento WordPress dal menu Modulo iscrizioni.");
  const timestamp = Date.now(), nonce = Utilities.getUuid().replace(/-/g, "") + Utilities.getUuid().replace(/-/g, ""), payloadFirmato = serializzaInModoStabile_(payload || {}), payloadHash = Utilities.computeDigest(Utilities.DigestAlgorithm.SHA_256, payloadFirmato, Utilities.Charset.UTF_8).map((value) => ("0" + (value & 255).toString(16)).slice(-2)).join(""), message = timestamp + `
` + nonce + `
` + action + `
` + payloadHash, signature = Utilities.base64EncodeWebSafe(Utilities.computeHmacSha256Signature(message, ottieniSegretoScript_())).replace(/=+$/, ""), response = UrlFetchApp.fetch(url, { method: "post", contentType: "application/json", payload: JSON.stringify({ protocollo: 2, timestamp, nonce, action, payload_firmato: payloadFirmato, payload_hash: payloadHash, signature }), muteHttpExceptions: !0 }), status = response.getResponseCode();
  let body = {};
  try {
    body = JSON.parse(response.getContentText() || "{}");
  } catch {
  }
  if (status < 200 || status >= 300 || body.ok === !1) throw new Error(String(body.message || body.error || "WordPress non ha accettato la richiesta."));
  return body;
}
function posizioneEconomicaRegistrazione_(registration, paidFallback) {
  const total = Math.max(0, Number(registration.totale_centesimi) || 0), rawBalance = registration.saldo_centesimi, balance = rawBalance !== "" && rawBalance !== null && rawBalance !== void 0 && Number.isFinite(Number(rawBalance)) ? Math.max(0, Number(rawBalance)) : Math.max(0, total - Math.max(0, Number(paidFallback) || 0)), rawPaid = registration.versato_centesimi, paid = rawPaid !== "" && rawPaid != null && Number.isFinite(Number(rawPaid)) ? Math.max(0, Number(rawPaid)) : Math.max(0, Number(paidFallback) || 0);
  return { total, paid, balance };
}
function determinaProfiloVistaOperativa_(iscrizioni, partecipanti, profiloEvento, cache) {
  const decode = cache ? cache.object : decodificaOggetto_, list = cache ? cache.list : decodificaElenco_, profiliEspliciti = ["MINIMO", "QUOTA_UNICA", "SERVIZI_MULTIPLI", "VIAGGIO_COMPLESSO"];
  let profiloEsplicito = profiliEspliciti.includes(profiloEvento) ? profiloEvento : "";
  profiloEsplicito || iscrizioni.some(function(riga) {
    const istantanea = decode(riga.snapshot_json), candidato = normalizzaTesto_((istantanea.event || {}).operational_profile, 30).toUpperCase();
    return profiliEspliciti.indexOf(candidato) < 0 ? !1 : (profiloEsplicito = candidato, !0);
  });
  let haDocumenti = !1, haServizi = !1;
  partecipanti.forEach(function(riga) {
    const dati = decode(riga.dati_aggiuntivi_json), opzioni = JSON.stringify(list(riga.opzioni_json)).toLowerCase();
    (dati.document_number || dati.numero_documento || dati.document_issue_date || dati.data_rilascio_documento || dati.document_expiry || dati.document_country || dati.document_expiry_date || dati.scadenza_documento || dati.room || dati.camera || dati.alloggio) && (haDocumenti = !0), (dati.transport || dati.pullman || dati.lunch || dati.pranzo || /pullman|pranzo|colazione|cena/.test(opzioni)) && (haServizi = !0);
  });
  const profili = {
    VIAGGIO_COMPLESSO: { id: "VIAGGIO_COMPLESSO", nome: "Viaggio complesso", campi: ["last_name", "first_name", "phone", "birth_date", "document_type", "document_number", "document_issue_date", "document_expiry", "nationality", "transport", "room", "lunch", "insurance", "total", "paid", "paid_cash", "paid_transfer", "paid_card", "balance"] },
    SERVIZI_MULTIPLI: { id: "SERVIZI_MULTIPLI", nome: "Gita con più servizi", campi: ["last_name", "first_name", "phone", "transport", "lunch", "options", "total", "paid", "paid_cash", "paid_transfer", "paid_card", "balance"] },
    QUOTA_UNICA: { id: "QUOTA_UNICA", nome: "Evento con quota unica", campi: ["last_name", "first_name", "phone", "total", "paid", "paid_cash", "paid_transfer", "paid_card", "balance"] },
    MINIMO: { id: "MINIMO", nome: "Elenco minimo", campi: ["last_name", "first_name", "phone"] }
  };
  return profiloEsplicito ? profili[profiloEsplicito] : haDocumenti ? profili.VIAGGIO_COMPLESSO : haServizi ? profili.SERVIZI_MULTIPLI : iscrizioni.some(function(riga) {
    return Number(riga.totale_centesimi) > 0;
  }) ? profili.QUOTA_UNICA : profili.MINIMO;
}
function gruppoCampoVistaOperativa_(chiave) {
  return ["total", "paid", "paid_cash", "paid_transfer", "paid_card", "balance"].indexOf(chiave) >= 0 ? "pagamenti" : ["birth_date", "document_type", "document_number", "document_issue_date", "document_expiry_date", "document_expiry", "document_country", "nationality"].indexOf(chiave) >= 0 ? "documenti" : ["room", "transport", "breakfast", "lunch", "insurance", "options"].indexOf(chiave) >= 0 ? "servizi" : "persona";
}
function campiElencoOperativo_(includiDinamici, partecipantiLetti, cache) {
  const fields = [
    { key: "event", label: "Evento" },
    { key: "order_code", label: "Codice prenotazione" },
    { key: "participant_number", label: "N." },
    { key: "first_name", label: "Nome" },
    { key: "last_name", label: "Cognome" },
    { key: "status", label: "Stato" },
    { key: "email", label: "Email" },
    { key: "phone", label: "Cellulare" },
    { key: "birth_date", label: "Data di nascita" },
    { key: "document_type", label: "Tipo documento" },
    { key: "document_number", label: "Numero documento" },
    { key: "document_issue_date", label: "Data di rilascio del documento" },
    { key: "document_expiry", label: "Scadenza documento" },
    { key: "document_country", label: "Paese di rilascio" },
    { key: "nationality", label: "Nazionalità" },
    { key: "room", label: "Alloggio" },
    { key: "transport", label: "Pullman/trasporto" },
    { key: "breakfast", label: "Colazione" },
    { key: "lunch", label: "Pranzo" },
    { key: "insurance", label: "Assicurazione" },
    { key: "emergency_contact", label: "Contatto di emergenza" },
    { key: "options", label: "Altre opzioni" },
    { key: "total", label: "Totale" },
    { key: "paid", label: "Incassato" },
    { key: "paid_cash", label: "Contanti (prenotazione)" },
    { key: "paid_transfer", label: "Bonifico (prenotazione)" },
    { key: "paid_card", label: "Carta/PayPal (prenotazione)" },
    { key: "balance", label: "Da incassare" },
    { key: "special_requests", label: "Richieste particolari" }
  ], travelLabels = { travel_mode: "Spostamento", travel_seats: "Posti auto offerti", travel_origin: "Partenza", travel_departure: "Orario partenza", travel_state: "Stato passaggio", travel_driver: "Conducente", travel_required: "Partecipa solo con passaggio", travel_contribution: "Contributo al conducente A/R", travel_offer_expiry: "Scadenza proposta auto" };
  if (Object.keys(travelLabels).forEach((key) => fields.push({ key, label: travelLabels[key] })), includiDinamici === !1) return fields.concat([{ key: "document_expiry_date", label: "Scadenza documento" }]);
  const known = fields.reduce(function(result, field) {
    return result[field.key] = !0, result;
  }, {});
  return (partecipantiLetti || convertiRigheInOggetti_(ottieniSchedaObbligatoria_(MI_SHEETS.PARTICIPANTS))).forEach(function(participant) {
    const data = cache ? cache.object(participant.dati_aggiuntivi_json) : decodificaOggetto_(participant.dati_aggiuntivi_json);
    Object.keys(data).forEach(function(key) {
      if (key === "document_expiry_date" || known[key] || data[key] == null || String(data[key]).trim() === "" || !/^[A-Za-z0-9_-]{1,80}$/.test(key)) return;
      known[key] = !0;
      const labels = { birth_date: "Data di nascita", room: "Alloggio", transport: "Pullman/trasporto", breakfast: "Colazione", lunch: "Pranzo", insurance: "Assicurazione" };
      fields.push({ key, label: labels[key] || key.replace(/[_-]+/g, " ").replace(/^./, function(letter) {
        return letter.toUpperCase();
      }) });
    });
  }), fields;
}
function anteponiColonnaProgressiva_(colonne) {
  const indice = colonne.findIndex(function(colonna2) {
    return colonna2.key === "participant_number";
  }), colonna = indice >= 0 ? colonne.splice(indice, 1)[0] : { key: "participant_number", label: "N.", gruppo: "persona", comprimibile: !1 };
  colonna.label = "N.", colonne.unshift(colonna);
}
function aggiungiColonneCronologiaEvento_(colonne, evento) {
  if (decodificaOggetto_(evento.schema_vista_json).registration_timestamps !== !0) return;
  const codici = colonne.filter((c) => c.key === "order_code"), dati = colonne.filter((c) => !["order_code", "registration_time", "cancellation_time"].includes(c.key));
  dati.some((c) => c.key === "status") || dati.push({ key: "status", label: "Stato", gruppo: "persona", comprimibile: !1 }), dati.push({ key: "registration_time", label: "Iscrizione (data e ora)", gruppo: "persona", comprimibile: !1 }, { key: "cancellation_time", label: "Cancellazione (data e ora)", gruppo: "persona", comprimibile: !1 }), colonne.splice(0, colonne.length, ...dati, ...codici);
}
function valoreCampoElenco_(field, event, registration, participant, data, payments, cache) {
  if (field === "attendance") return { PRESENT: "Presente", ABSENT: "Assente", UNRECORDED: "Non rilevata" }[data.attendance] || "Non rilevata";
  if (field === "status") {
    const participantStatus = String(participant.stato_partecipante || "").toUpperCase();
    return etichettaStatoIscrizione_(["CANCELLED", "CANCELLED_PARTICIPANT"].indexOf(participantStatus) >= 0 ? "CANCELLED" : participantStatus === "EXPIRED" ? "EXPIRED" : registration.stato);
  }
  if (String(field).indexOf("option_") === 0) {
    const option = cache ? cache.option(participant.opzioni_json, field) : decodificaElenco_(participant.opzioni_json).find((o) => "option_" + String(o.code) === field);
    return option && Number(option.quantity) || 0;
  }
  const aliases = { email: ["participant_email", "email"], phone: ["participant_phone", "phone", "mobile"], birth_date: ["birth_date", "data_nascita"], document_type: ["document_type", "tipo_documento"], document_number: ["document_number", "numero_documento"], document_issue_date: ["document_issue_date", "data_rilascio_documento", "data_emissione_documento"], document_expiry: ["document_expiry", "document_expiry_date"], document_expiry_date: ["document_expiry_date", "document_expiry"], nationality: ["nationality", "nazionalita"], room: ["room", "camera", "alloggio"], transport: ["pullman", "transport"], breakfast: ["colazione", "breakfast"], lunch: ["pranzo", "lunch"], insurance: ["assicurazione", "insurance"], emergency_contact: ["emergency_contact", "emergency_phone", "contatto_emergenza", "telefono_emergenza"] }, direct = { event: event.titolo || registration.id_evento, order_code: registration.codice_ordine, participant_number: participant.numero_partecipante, first_name: participant.nome, last_name: participant.cognome, status: participant.stato_partecipante || registration.stato, special_requests: registration.richieste_particolari || "" };
  if (Object.prototype.hasOwnProperty.call(direct, field)) return direct[field];
  if (field === "options") return (cache ? cache.list(participant.opzioni_json) : decodificaElenco_(participant.opzioni_json)).map(function(option) {
    return option.name || option.label || option.code || "";
  }).filter(Boolean).join(", ");
  if (["total", "paid", "paid_cash", "paid_transfer", "paid_card", "balance"].includes(field)) {
    const totals = riepilogoPagamentiIndicizzato_(payments)[String(registration.codice_ordine)] || {}, economic = posizioneEconomicaRegistrazione_(registration, totals.total || 0);
    return field === "total" ? (Number(registration.totale_centesimi) || 0) / 100 : field === "paid" ? economic.paid / 100 : field === "balance" ? economic.balance / 100 : (totals[{ paid_cash: "CONTANTE", paid_transfer: "BONIFICO", paid_card: "CARTA" }[field]] || 0) / 100;
  }
  const candidates = aliases[field] || [field];
  for (let index = 0; index < candidates.length; index += 1) if (data[candidates[index]] != null && data[candidates[index]] !== "") return data[candidates[index]];
  return ["email", "phone"].includes(field) && candidates.some((key) => Object.prototype.hasOwnProperty.call(data, key)) ? "" : field === "email" ? registration.email_referente || "" : field === "phone" && registration.telefono_referente || "";
}
function etichettaStatoIscrizione_(value) {
  return { PENDING_PAYMENT: "Da pagare", IN_ATTESA_PAGAMENTO: "Da pagare", CONFIRMED: "Confermata", CONFERMATA: "Confermata", TRAVEL_PENDING: "In attesa di passaggio", WAITLISTED: "Lista d’attesa", WAITLIST_OFFERED: "Posto proposto", CANCELLED: "Annullata", EXPIRED: "Scaduta per mancato pagamento", ACTIVE: "Attiva", CANCELLED_PARTICIPANT: "Annullata" }[String(value || "").toUpperCase()] || String(value || "");
}
function decodificaOggetto_(value) {
  try {
    const parsed = JSON.parse(String(value || "{}"));
    return parsed && typeof parsed == "object" && !Array.isArray(parsed) ? parsed : {};
  } catch {
    return {};
  }
}
function decodificaElenco_(value) {
  try {
    const parsed = JSON.parse(String(value || "[]"));
    return Array.isArray(parsed) ? parsed : [];
  } catch {
    return [];
  }
}
function creaCacheDecodificaVista_() {
  const objects = /* @__PURE__ */ new Map(), lists = /* @__PURE__ */ new Map(), options = /* @__PURE__ */ new Map(), object = (value) => {
    const key = String(value || "{}");
    return objects.has(key) || objects.set(key, decodificaOggetto_(key)), objects.get(key);
  }, list = (value) => {
    const key = String(value || "[]");
    return lists.has(key) || lists.set(key, decodificaElenco_(key)), lists.get(key);
  };
  return { object, list, option: (value, field) => {
    const key = String(value || "[]");
    if (!options.has(key)) {
      const index = /* @__PURE__ */ new Map();
      list(value).forEach((item) => {
        const name = "option_" + String(item.code);
        index.has(name) || index.set(name, item);
      }), options.set(key, index);
    }
    return options.get(key).get(field);
  } };
}
function referentiImportiOrdine_(partecipanti) {
  const result = /* @__PURE__ */ new Map();
  return partecipanti.forEach((persona) => {
    const code = String(persona.codice_ordine), previous = result.get(code);
    (!previous || String(previous.stato_partecipante || "ACTIVE").toUpperCase() !== "ACTIVE" && String(persona.stato_partecipante || "ACTIVE").toUpperCase() === "ACTIVE") && result.set(code, persona);
  }), result;
}
const miPaymentTotals_ = /* @__PURE__ */ new WeakMap();
function riepilogoPagamentiIndicizzato_(payments) {
  if (miPaymentTotals_.has(payments)) return miPaymentTotals_.get(payments);
  const totals = /* @__PURE__ */ Object.create(null);
  return payments.forEach((p) => {
    const key = String(p.codice_ordine), source = String(p.fonte_pagamento).toUpperCase(), amount = Math.abs(Number(p.importo_centesimi) || 0) * (["RIMBORSO", "STORNO", "REFUND"].includes(String(p.tipo_movimento).toUpperCase()) ? -1 : 1), item = totals[key] || (totals[key] = /* @__PURE__ */ Object.create(null));
    item.total = (item.total || 0) + amount, item[source] = (item[source] || 0) + amount;
  }), miPaymentTotals_.set(payments, totals), totals;
}
function onOpen() {
}
function campoModificabileFoglio_(key) {
  return /^[a-z][a-z0-9_-]*$/.test(key) && !String(key).startsWith("option_") && !String(key).startsWith("travel_") && !["_ordine", "_numero", "event", "order_code", "participant_number", "registration_time", "cancellation_time", "status", "options", "total", "paid", "paid_cash", "paid_transfer", "paid_card", "balance", "special_requests", "attendance", "constructor", "prototype"].includes(key);
}
function campoLocaleFoglio_(key) {
  return key === "participant_number";
}
function aggiungiColonneServizi_(columns, options) {
  (Array.isArray(options) ? options : []).forEach((option) => {
    if (option.scope !== "TICKET" || !/^[a-z0-9_-]{1,64}$/.test(String(option.code))) return;
    const key = "option_" + option.code;
    columns.some((column) => column.key === key) || columns.push({ key, label: String(option.name || option.code), gruppo: "servizi", comprimibile: !1 });
  });
}
function confrontaModificheFoglio_(base, current) {
  const changes = [], errors = [], seen = /* @__PURE__ */ new Set();
  return current.forEach((row) => {
    const identity = JSON.stringify([String(row.order), Number(row.number)]);
    if (seen.has(identity)) {
      errors.push("Partecipante duplicato nel foglio: " + row.order);
      return;
    }
    seen.add(identity);
    const original = base[identity];
    if (!original) {
      errors.push("Riga senza prenotazione riconosciuta. Inserisci nuove iscrizioni dal portale.");
      return;
    }
    Object.keys(original).forEach((key) => {
      if (!Object.prototype.hasOwnProperty.call(row.values, key)) {
        errors.push("Colonna mancante: " + key);
        return;
      }
      const before = String(original[key] ?? ""), after = String(row.values[key] ?? "");
      if (before !== after) {
        if (campoLocaleFoglio_(key)) return;
        campoModificabileFoglio_(key) ? changes.push({ order_code: String(row.order), number: Number(row.number), key, before, after }) : errors.push("Colonna non modificabile: " + key);
      }
    });
  }), Object.keys(base).forEach((key) => {
    seen.has(key) || errors.push("Riga rimossa: annulla la partecipazione dal portale.");
  }), { changes, errors };
}
function leggiBaseFoglio_(foglio, ricevute) {
  const sheet = foglio.getSheetByName("_MI_BASE");
  if (!sheet) return null;
  const base = /* @__PURE__ */ Object.create(null);
  return sheet.getLastRow() < 2 || sheet.getRange(2, 1, sheet.getLastRow() - 1, ricevute ? 4 : 3).getValues().forEach((row) => {
    const key = JSON.stringify([String(row[0]), Number(row[1])]);
    if (base[key]) throw new Error("Base del foglio duplicata.");
    base[key] = JSON.parse(String(row[2])), ricevute && row[3] && ricevute.set(key, JSON.parse(String(row[3])));
  }), base;
}
function riparaProgressivoSuIdentitaLegacy_(sheet) {
  const columns = mappaColonneEvento_(sheet);
  if (columns.participant_number || columns._numero !== 1 || !columns._ordine) return !1;
  const baseSheet = sheet.getParent().getSheetByName("_MI_BASE"), count = Math.max(0, sheet.getLastRow() - 1);
  if (!baseSheet || count < 1 || baseSheet.getLastRow() - 1 !== count) return !1;
  const current = sheet.getRange(2, 1, count, sheet.getLastColumn()).getDisplayValues(), baseRows = baseSheet.getRange(2, 1, count, 3).getValues(), keys = Object.keys(columns).filter((key) => !["_ordine", "_numero"].includes(key)), identities = /* @__PURE__ */ new Set();
  for (let index = 0; index < count; index += 1) {
    const row = current[index], baseRow = baseRows[index], number = Number(baseRow[1]);
    if (String(row[0]).trim() !== String(index + 1) || String(row[columns._ordine - 1]) !== String(baseRow[0]) || !Number.isInteger(number) || number < 1) return !1;
    const identity = JSON.stringify([String(baseRow[0]), number]);
    if (identities.has(identity)) return !1;
    identities.add(identity);
    let values;
    try {
      values = JSON.parse(String(baseRow[2]));
    } catch {
      return !1;
    }
    if (!values || typeof values != "object" || Array.isArray(values) || keys.some((key) => !Object.prototype.hasOwnProperty.call(values, key) || String(row[columns[key] - 1]) !== String(values[key] ?? ""))) return !1;
  }
  const protection = sheet.getProtections(SpreadsheetApp.ProtectionType.SHEET).find((item) => item.getDescription() === "MI_PROIEZIONE"), editable = protection ? protection.getUnprotectedRanges() : [];
  proteggiProiezione_(sheet), SpreadsheetApp.flush();
  try {
    sheet.getRange(2, columns._numero, count, 1).setValues(baseRows.map((row) => [Number(row[1])])), SpreadsheetApp.flush();
  } finally {
    proteggiProiezione_(sheet, editable);
  }
  return !0;
}
function centesimiBaseFoglio_(value) {
  let text = String(value ?? "").trim(), sign = 1;
  if (text.startsWith("-") && (sign = -1, text = text.slice(1)), /^\d{1,3}(?:\.\d{3})+,\d{1,2}$/.test(text)) text = text.replace(/\./g, "").replace(",", ".");
  else if (/^\d{1,3}(?:,\d{3})+\.\d{1,2}$/.test(text)) text = text.replace(/,/g, "");
  else if (/^\d+(?:[.,]\d{1,2})?$/.test(text)) text = text.replace(",", ".");
  else return null;
  const parts = text.split("."), cents = Number(parts[0]) * 100 + Number((parts[1] || "").padEnd(2, "0"));
  return Number.isSafeInteger(cents) && cents <= 1e8 ? sign * cents : null;
}
function modificheCorrentiFoglio_(sheet) {
  const ricevute = /* @__PURE__ */ new Map(), base = leggiBaseFoglio_(sheet.getParent(), ricevute);
  if (!base) return { changes: [], errors: [], initialized: !1 };
  const columns = mappaColonneEvento_(sheet);
  if (!columns._ordine || !columns._numero) return { changes: [], errors: ["Identificativi del foglio mancanti."], initialized: !0 };
  const rows = sheet.getLastRow() > 1 ? sheet.getRange(2, 1, sheet.getLastRow() - 1, sheet.getLastColumn()).getDisplayValues() : [];
  let raw = null;
  const current = rows.map((row, index) => {
    if (!row.some((v) => String(v) !== "")) return null;
    const values = {};
    Object.keys(columns).filter((key) => !["_ordine", "_numero"].includes(key)).forEach((key) => values[key] = row[columns[key] - 1]);
    const identity = JSON.stringify([String(row[columns._ordine - 1]), Number(row[columns._numero - 1])]), original = base[identity];
    return Object.entries(ricevute.get(identity) || {}).forEach(([key, receipt]) => {
      original && original[key] === receipt.before && values[key] === receipt.before && (original[key] = receipt.accepted);
    }), original && ["total", "paid", "balance", "paid_cash", "paid_transfer", "paid_card"].forEach((key) => {
      const before = String(original[key] ?? "");
      if (!Object.prototype.hasOwnProperty.call(values, key)) return;
      const cents = centesimiBaseFoglio_(before);
      if (cents === null) return;
      raw || (raw = sheet.getRange(2, 1, rows.length, sheet.getLastColumn()).getValues());
      const value = raw[index][columns[key] - 1];
      typeof value == "number" && (Number.isFinite(value) && value === cents / 100 ? values[key] = before : values[key] = String(value));
    }), { order: String(row[columns._ordine - 1]), number: Number(row[columns._numero - 1]), values };
  }).filter(Boolean);
  return Object.assign({ initialized: !0 }, confrontaModificheFoglio_(base, current));
}
function allineaBaseConVista_(sheet, vista) {
  pulisciRicevuteInvariate_(sheet);
  const pending = modificheCorrentiFoglio_(sheet);
  if (!pending.changes.length || pending.errors.length) return;
  const incoming = /* @__PURE__ */ Object.create(null);
  vista.righe.forEach((row) => incoming[JSON.stringify([String(row.codice_ordine), Number(row.numero_partecipante)])] = row);
  const base = sheet.getParent().getSheetByName("_MI_BASE");
  if (!base || base.getLastRow() < 2) return;
  const baseRows = base.getRange(2, 1, base.getLastRow() - 1, 4).getValues(), receipts = /* @__PURE__ */ Object.create(null);
  baseRows.forEach((row) => receipts[JSON.stringify([String(row[0]), Number(row[1])])] = JSON.parse(String(row[3] || "{}")));
  const confirmed = /* @__PURE__ */ Object.create(null);
  pending.changes.forEach((change) => {
    const id = JSON.stringify([change.order_code, change.number]), row = incoming[id], values = row && row.valori, receipt = receipts[id] && receipts[id][change.key];
    if (receipt) {
      const revision = Number(row ? row.workspace_revision : vista.revisioniOrdini?.[change.order_code]);
      Number.isSafeInteger(revision) && revision >= receipt.revision && (change.before === receipt.before || change.before === receipt.accepted && change.after === receipt.before) && (confirmed[id] || (confirmed[id] = {}), confirmed[id][change.key] = receipt.accepted, delete receipts[id][change.key]);
    } else values && Object.prototype.hasOwnProperty.call(values, change.key) && (String(values[change.key]) === change.after || normalizzaTesto_(values[change.key], 5e3) === change.after) && (confirmed[id] || (confirmed[id] = {}), confirmed[id][change.key] = change.after);
  }), baseRows.forEach((row, index) => {
    const id = JSON.stringify([String(row[0]), Number(row[1])]), changes = confirmed[id];
    changes && (base.getRange(index + 2, 3).setValue(JSON.stringify(Object.assign(JSON.parse(String(row[2])), changes))), base.getRange(index + 2, 4).setValue(JSON.stringify(receipts[id])));
  });
}
function pulisciRicevuteInvariate_(sheet) {
  const base = sheet.getParent().getSheetByName("_MI_BASE");
  !base || base.getLastRow() < 2 || base.getRange(2, 1, base.getLastRow() - 1, 4).getValues().forEach((row, index) => {
    let values, receipts;
    try {
      values = JSON.parse(String(row[2] || "{}")), receipts = JSON.parse(String(row[3] || "{}"));
    } catch {
      return;
    }
    if (!values || !receipts || typeof receipts != "object" || Array.isArray(receipts)) return;
    let changed = !1;
    Object.keys(receipts).forEach((key) => {
      const r = receipts[key];
      r && typeof r.before == "string" && r.accepted === r.before && Object.prototype.hasOwnProperty.call(values, key) && String(values[key]) === r.before && (delete receipts[key], changed = !0);
    }), changed && base.getRange(index + 2, 4).setValue(JSON.stringify(receipts));
  });
}
function leggiModificheEventoMysql_(payload) {
  const eventId = String(payload.event_id || "");
  if (payload.direct_projection !== !0) throw new Error("USE_DIRECT_PROJECTION");
  if (!/^[1-9][0-9]*$/.test(eventId)) throw new Error("Evento non valido.");
  const lock = LockService.getScriptLock();
  lock.waitLock(3e4);
  try {
    const sheet = apriFoglioEventoFirmato_(payload, !1).sheet;
    if (!sheet) throw new Error("Scheda Dati operativi non disponibile.");
    typeof riprendiScritturaProiezione_ == "function" && riprendiScritturaProiezione_(sheet);
    const result = modificheCorrentiFoglio_(sheet), ledger = sheet.getParent().getSheetByName("_MI_BASE"), accepted = /* @__PURE__ */ new Map();
    if (ledger && ledger.getLastRow() > 1 && ledger.getRange(2, 1, ledger.getLastRow() - 1, 4).getValues().forEach((row) => accepted.set(JSON.stringify([String(row[0]), Number(row[1])]), JSON.parse(String(row[3] || "{}")))), result.changes = result.changes.flatMap((change) => {
      const receipt = accepted.get(JSON.stringify([change.order_code, change.number]))?.[change.key];
      return receipt ? change.after === receipt.accepted ? [] : [Object.assign({}, change, { before: receipt.accepted })] : [change];
    }), !result.initialized) throw new Error("Aggiorna il foglio evento prima di sincronizzarlo.");
    return { ok: !0, changes: result.changes, errors: result.errors };
  } finally {
    lock.releaseLock();
  }
}
function confermaModificheFoglio_(payload) {
  const eventId = String(payload.event_id || ""), receipts = payload.confirmations;
  if (payload.direct_projection !== !0) throw new Error("USE_DIRECT_PROJECTION");
  if (!/^[1-9][0-9]*$/.test(eventId) || !Array.isArray(receipts)) throw new Error("INVALID_SHEET_RECEIPT");
  const lock = LockService.getScriptLock();
  lock.waitLock(3e4);
  try {
    const sheet = apriFoglioEventoFirmato_(payload, !1).sheet;
    if (!sheet) throw new Error("EVENT_SHEET_MISSING");
    typeof riprendiScritturaProiezione_ == "function" && riprendiScritturaProiezione_(sheet);
    let updated = 0;
    const protection = sheet.getProtections(SpreadsheetApp.ProtectionType.SHEET).find((p) => p.getDescription() === "MI_PROIEZIONE"), editable = protection ? protection.getUnprotectedRanges() : [];
    proteggiProiezione_(sheet), SpreadsheetApp.flush();
    try {
      const base = leggiBaseFoglio_(sheet.getParent()), columns = mappaColonneEvento_(sheet);
      if (!base || !columns._ordine || !columns._numero) throw new Error("SHEET_BASE_MISSING");
      const rows = sheet.getLastRow() > 1 ? sheet.getRange(2, 1, sheet.getLastRow() - 1, sheet.getLastColumn()).getDisplayValues() : [], positions = /* @__PURE__ */ new Map();
      rows.forEach((row, index) => {
        const id = JSON.stringify([String(row[columns._ordine - 1]), Number(row[columns._numero - 1])]);
        positions.set(id, positions.has(id) ? null : index);
      });
      const baseSheet = sheet.getParent().getSheetByName("_MI_BASE"), baseRows = baseSheet.getLastRow() > 1 ? baseSheet.getRange(2, 1, baseSheet.getLastRow() - 1, 4).getValues() : [], basePositions = /* @__PURE__ */ new Map();
      baseRows.forEach((row, index) => basePositions.set(JSON.stringify([String(row[0]), Number(row[1])]), index)), receipts.forEach((receipt) => {
        if (!campoModificabileFoglio_(receipt.key) || !columns[receipt.key] || typeof receipt.accepted != "string") return;
        const identity = JSON.stringify([String(receipt.order_code), Number(receipt.number)]);
        if (!base[identity]) return;
        const position = positions.get(identity), basePosition = basePositions.get(identity);
        if (position == null || basePosition == null) return;
        const revision = Number(receipt.workspace_revision), versioned = Number.isSafeInteger(revision) && revision > 0, stored = JSON.parse(String(baseRows[basePosition][3] || "{}")), previous = stored[receipt.key];
        if ((previous ? previous.accepted : String(base[identity][receipt.key] ?? "")) !== receipt.before && !(versioned && previous && previous.revision === revision && previous.accepted === receipt.accepted)) return;
        const cell = sheet.getRange(position + 2, columns[receipt.key]);
        if (!(cell.getDisplayValue() !== receipt.after && !(versioned && cell.getDisplayValue() === receipt.accepted)))
          if (cell.setNumberFormat("@").setValue(testoCellaOperativa_(receipt.accepted)), updated++, versioned) {
            const original = previous ? previous.before : receipt.before;
            receipt.accepted === original ? delete stored[receipt.key] : stored[receipt.key] = { before: original, accepted: receipt.accepted, revision }, baseRows[basePosition][3] = JSON.stringify(stored), baseSheet.getRange(basePosition + 2, 4).setValue(baseRows[basePosition][3]);
          } else {
            const values = JSON.parse(String(baseRows[basePosition][2]));
            values[receipt.key] = receipt.accepted, baseRows[basePosition][2] = JSON.stringify(values), baseSheet.getRange(basePosition + 2, 3).setValue(baseRows[basePosition][2]);
          }
      }), SpreadsheetApp.flush();
    } finally {
      proteggiProiezione_(sheet, editable);
    }
    return { ok: !0, updated };
  } finally {
    lock.releaseLock();
  }
}
function doGet(event) {
  return creaRispostaJson_({ ok: !0, service: "modulo-iscrizioni-workspace", schema_version: MI_SCHEMA_VERSION, standalone: progettoAutonomo_(), mode: "PREVIEW" });
}
function progettoAutonomo_() {
  return !0;
}
function doPost(event) {
  try {
    if (!event || !event.postData || !event.postData.contents) return creaRispostaJson_({ ok: !1, error: "EMPTY_PAYLOAD" });
    const envelope = JSON.parse(event.postData.contents), verified = verificaBusta_(envelope);
    return verified.ok ? envelope.action === "STATO_SCHEMA" ? creaRispostaJson_({ ok: !0, schema_version: MI_SCHEMA_VERSION, direct_projection: progettoAutonomo_(), standalone: progettoAutonomo_(), central_workbook: !progettoAutonomo_(), projection_pull: progettoAutonomo_(), mode: "PREVIEW" }) : ["PROIETTA_EVENTO", "ELIMINA_DATI_EVENTO", "VERIFICA_FOGLIO_EVENTO", "VERIFICA_FOGLI_EVENTO", "ORGANIZZA_FOGLI_EVENTO", "LEGGI_MODIFICHE_FOGLIO", "CONFERMA_MODIFICHE_FOGLIO"].includes(envelope.action) && !progettoAutonomo_() ? creaRispostaJson_({ ok: !1, error: "USE_STANDALONE_PROJECT" }) : envelope.action === "ELIMINA_DATI_EVENTO" ? creaRispostaJson_(envelope.payload.direct_projection === !0 ? eliminaDatiEventoDaWordPress_(envelope.payload) : { ok: !1, error: "USE_DIRECT_PROJECTION" }) : envelope.action === "SYNC_GROUP_CONTACTS" && progettoAutonomo_() ? creaRispostaJson_(sincronizzaContattiGruppo_(envelope.payload)) : envelope.action === "PING" ? creaRispostaJson_({ ok: !0, service: "modulo-iscrizioni-workspace", schema_version: MI_SCHEMA_VERSION, mode: "PREVIEW" }) : envelope.action === "VERIFICA_FOGLIO_EVENTO" ? creaRispostaJson_(envelope.payload.direct_projection === !0 ? verificaFoglioEventoDaWordPress_(envelope.payload) : { ok: !1, error: "USE_DIRECT_PROJECTION" }) : envelope.action === "VERIFICA_FOGLI_EVENTO" ? creaRispostaJson_(envelope.payload.direct_projection === !0 ? verificaFogliEventoDaWordPress_(envelope.payload) : { ok: !1, error: "USE_DIRECT_PROJECTION" }) : envelope.action === "ORGANIZZA_FOGLI_EVENTO" ? creaRispostaJson_(envelope.payload.direct_projection === !0 ? organizzaFogliEventoDaWordPress_(envelope.payload) : { ok: !1, error: "USE_DIRECT_PROJECTION" }) : envelope.action === "INVIA_EMAIL_LOTTO" ? creaRispostaJson_(inviaEmailLottoDaWordPress_(envelope.payload)) : envelope.action === "INVIA_EMAIL_PROVA" ? creaRispostaJson_(inviaEmailProvaDaWordPress_(envelope.payload)) : envelope.action === "INVIA_EMAIL_CONFERMA" ? creaRispostaJson_(inviaEmailConfermaStandardDaWordPress_(envelope.payload)) : envelope.action === "INVIA_EMAIL_CONFERMA_MITTENTE" ? creaRispostaJson_(inviaEmailConfermaMittenteDaWordPress_(envelope.payload)) : envelope.action === "STATO_CANALE_EMAIL" ? creaRispostaJson_(statoCanaleEmail_()) : envelope.action === "PROIETTA_EVENTO" ? creaRispostaJson_(proiettaEventoDaWordPress_(envelope.payload)) : envelope.action === "REGISTRA_PAGAMENTO_PORTALE" ? creaRispostaJson_({ ok: !1, error: "USE_MYSQL_PAYMENT_LEDGER" }) : envelope.action === "LEGGI_MODIFICHE_FOGLIO" ? creaRispostaJson_(envelope.payload.direct_projection === !0 ? leggiModificheEventoMysql_(envelope.payload) : { ok: !1, error: "USE_DIRECT_PROJECTION" }) : envelope.action === "CONFERMA_MODIFICHE_FOGLIO" ? creaRispostaJson_(envelope.payload.direct_projection === !0 ? confermaModificheFoglio_(envelope.payload) : { ok: !1, error: "USE_DIRECT_PROJECTION" }) : envelope.action === "SCHEDA_GESTIONE_PORTALE" ? creaRispostaJson_({ ok: !1, error: "USE_MYSQL_MANAGEMENT" }) : envelope.action === "AGGIORNA_GESTIONE_PORTALE" ? creaRispostaJson_({ ok: !1, error: "USE_MYSQL_MANAGEMENT" }) : creaRispostaJson_({ ok: !1, error: "ACTION_NOT_ALLOWED" }) : creaRispostaJson_(verified.error === "WORKSPACE_BUSY" && envelope.action === "PROIETTA_EVENTO" ? { ok: !0, ready: !1, busy: !0, retry_after: 3 } : { ok: !1, error: verified.error });
  } catch (error) {
    return console.error("WEBAPP_REQUEST_FAILED", error && error.stack ? error.stack : String(error)), creaRispostaJson_({ ok: !1, error: "REQUEST_FAILED" });
  }
}
function verificaBusta_(envelope) {
  if (!envelope || typeof envelope != "object" || Array.isArray(envelope)) return { ok: !1, error: "INVALID_ENVELOPE" };
  const protocol = envelope.protocollo === void 0 || envelope.protocollo === null ? 1 : Number(envelope.protocollo);
  if (![1, 2].includes(protocol)) return { ok: !1, error: "INVALID_PROTOCOL" };
  if (protocol === 2 && typeof envelope.payload_firmato != "string") return { ok: !1, error: "INVALID_SIGNATURE" };
  const timestamp = Number(envelope.timestamp || 0), nonce = normalizzaTesto_(envelope.nonce, 80), signature = normalizzaTesto_(envelope.signature, 200);
  if (!timestamp || Math.abs(Date.now() - timestamp) > 12e4) return { ok: !1, error: "STALE_REQUEST" };
  if (nonce.length < 16 || signature.length < 32) return { ok: !1, error: "INVALID_SIGNATURE" };
  let payloadFirmato = "";
  if (typeof envelope.payload_firmato == "string") {
    if (envelope.payload_firmato.length > 2e6) return { ok: !1, error: "PAYLOAD_TOO_LARGE" };
    payloadFirmato = envelope.payload_firmato;
    let payloadDecodificato;
    try {
      payloadDecodificato = JSON.parse(payloadFirmato);
    } catch {
      return { ok: !1, error: "INVALID_SIGNATURE" };
    }
    if (!payloadDecodificato || typeof payloadDecodificato != "object" || Array.isArray(payloadDecodificato)) return { ok: !1, error: "INVALID_SIGNATURE" };
    envelope.payload = payloadDecodificato;
  } else
    payloadFirmato = serializzaInModoStabile_(envelope.payload || {});
  let contenutoFirma = payloadFirmato;
  if (protocol === 2) {
    const payloadHash = normalizzaTesto_(envelope.payload_hash, 64).toLowerCase(), hashCalcolato = Utilities.computeDigest(Utilities.DigestAlgorithm.SHA_256, payloadFirmato, Utilities.Charset.UTF_8).map(function(valore) {
      return ("0" + (valore & 255).toString(16)).slice(-2);
    }).join("");
    if (!/^[a-f0-9]{64}$/.test(payloadHash) || !confrontaInTempoCostante_(hashCalcolato, payloadHash)) return { ok: !1, error: "INVALID_PAYLOAD_HASH" };
    contenutoFirma = payloadHash;
  }
  const message = timestamp + `
` + nonce + `
` + String(envelope.action || "") + `
` + contenutoFirma, digest = Utilities.computeHmacSha256Signature(message, ottieniSegretoScript_()), expected = Utilities.base64EncodeWebSafe(digest).replace(/=+$/, "");
  if (!confrontaInTempoCostante_(expected, signature)) return { ok: !1, error: "INVALID_SIGNATURE" };
  const lock = LockService.getScriptLock();
  if (!lock.tryLock(1e3)) return { ok: !1, error: "WORKSPACE_BUSY" };
  try {
    const cache = CacheService.getScriptCache(), nonceKey = Utilities.base64EncodeWebSafe(Utilities.computeDigest(Utilities.DigestAlgorithm.SHA_256, nonce)).replace(/=+$/, ""), properties = PropertiesService.getScriptProperties(), bucketKey = "MI_USED_NONCES_" + nonceKey.charAt(0), durableNonces = JSON.parse(properties.getProperty(bucketKey) || "{}"), legacy = JSON.parse(properties.getProperty("MI_USED_NONCES") || "{}");
    if (Object.keys(durableNonces).forEach((key) => {
      Number(durableNonces[key]) < Date.now() && delete durableNonces[key];
    }), cache.get("nonce_" + nonce) || durableNonces[nonceKey] || Number(legacy[nonceKey]) > Date.now() - 25e4) return { ok: !1, error: "REPLAYED_REQUEST" };
    durableNonces[nonceKey] = timestamp + 121e3;
    const encoded = JSON.stringify(durableNonces);
    if (encoded.length > 8e3) return { ok: !1, error: "WORKSPACE_BUSY" };
    if (properties.setProperty(bucketKey, encoded), cache.put("nonce_" + nonce, "1", 250), envelope.action === "PROIETTA_EVENTO" && (envelope.payload || {}).background !== !0)
      try {
        properties.setProperty("MI_INTERACTIVE_OPEN_UNTIL", String(Date.now() + 9e4));
      } catch (error) {
        console.warn("INTERACTIVE_PAUSE_UNAVAILABLE", String(error));
      }
  } finally {
    lock.releaseLock();
  }
  return { ok: !0 };
}
function confrontaInTempoCostante_(left, right) {
  left = String(left), right = String(right);
  let result = left.length ^ right.length;
  const length = Math.max(left.length, right.length);
  for (let index = 0; index < length; index += 1) result |= (left.charCodeAt(index % Math.max(1, left.length)) || 0) ^ (right.charCodeAt(index % Math.max(1, right.length)) || 0);
  return result === 0;
}
