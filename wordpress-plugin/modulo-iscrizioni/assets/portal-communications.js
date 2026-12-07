// Suggerimenti locali e bozze distinte per tipo.
(() => {
  document.querySelectorAll('.mi-communication-test, .mi-communication-send').forEach((form) => {
    form.addEventListener('submit', () => {
      form.querySelectorAll('button[type="submit"]').forEach((button) => {
        button.disabled = true;
        button.textContent = form.classList.contains('mi-communication-test') ? 'Invio della prova in corso…' : 'Preparazione in corso…';
      });
    });
  });
  document.querySelectorAll('[data-mi-email-progress]').forEach((panel) => {
    let failures = 0;
    const poll = async () => {
      const controller = new AbortController();
      const timeout = setTimeout(() => controller.abort(), 10000);
      const data = new FormData();
      data.set('action', 'mi_email_progress'); data.set('nonce', panel.dataset.nonce); data.set('job', panel.dataset.job);
      try {
        const response = await fetch(panel.dataset.url, {method: 'POST', credentials: 'same-origin', body: data, signal: controller.signal});
        const result = await response.json();
        if (!response.ok || !result.success) throw new Error('Stato non disponibile');
        failures = 0;
        const s = result.data;
        panel.textContent = 'Preparati: ' + s.prepared + '/' + s.total + ' destinatari. Accettate da Google: ' + s.sent + '. In attesa: ' + s.pending + '. Errori: ' + s.failed + '.' +
          (s.preview ? ' Solo anteprima: ' + s.preview + '.' : '') +
          (s.excluded ? ' Escluse senza recapito valido: ' + s.excluded + '.' : '') +
          (s.test_sent ? ' Invii di prova: ' + s.test_sent + '.' : '') +
          (Number.isInteger(s.quota_remaining) ? ' Ultima quota Google rilevata: ' + s.quota_remaining + '.' : '') +
          (s.paused ? ' Preparazione sospesa: la modalità di invio è cambiata.' : '') +
          (s.retry_after ? ' Ripresa automatica tra circa ' + Math.ceil(s.retry_after / 60) + ' minuti.' : '') +
          (s.error ? ' ' + s.error : '') + (s.done && !s.error ? ' Elaborazione conclusa.' : '');
        if (s.done && Number.isFinite(s.dismiss_after)) {
          if (s.dismiss_after <= 0) panel.hidden = true;
          else setTimeout(() => { panel.hidden = true; }, s.dismiss_after * 1000);
        }
        if (!s.done) setTimeout(poll, s.retry_after ? 15000 : 3000);
      } catch (error) {
        failures += 1;
        panel.textContent = 'Aggiornamento dello stato non disponibile. La richiesta resta salvata; aggiorna la pagina per ricontrollare.';
        if (failures < 5) setTimeout(poll, 10000);
      } finally { clearTimeout(timeout); }
    };
    poll();
  });
  const form = document.querySelector('[data-mi-communication-messages]');
  if (!form) return;
  const select = form.querySelector('[data-mi-communication-type]');
  const field = form.querySelector('[data-mi-communication-message]');
  const help = form.querySelector('[data-mi-communication-help]');
  const reset = form.querySelector('[data-mi-communication-reset]');
  if (!select || !field || !help || !reset) return;
  const audience = form.querySelector('[name="future_only"]');
  const audienceHelp = form.querySelector('[data-mi-audience-help]');
  const defaultAudienceLabel = 'Senza filtro di consenso';
  const consentAudience = audience?.querySelector('option[value="1"]');
  const groupAudience = audience?.querySelector('option[value="group"]');
  const subject = form.querySelector('[data-mi-communication-subject]');
  const subjectField = subject?.querySelector('input');
  const subjects = new Map([[select.value, subjectField?.value || '']]);
  let subjectType = select.value;
  const audienceChoices = new Map();
  audienceChoices.set(select.value, select.value === 'SIMILAR_EVENTS_INVITE' ? (audience?.value === 'group' ? 'group' : '1') : (audience && ['0', '1'].includes(audience.value) ? audience.value : '0'));
  let audienceType = select.value;
  const syncAudience = () => {
    const nextType = select.value;
    const invite = select.value === 'SIMILAR_EVENTS_INVITE';
    const drivers = select.value === 'TRAVEL_DRIVER_SUMMARY';
    if (audience) {
      if (audienceType !== nextType) {
        if (!audience.disabled) audienceChoices.set(audienceType, audience.value);
        audienceType = nextType;
        const savedAudience = audienceChoices.get(nextType);
        audience.value = drivers ? '0' : (invite ? (savedAudience === 'group' ? 'group' : '1') : (['0', '1'].includes(savedAudience) ? savedAudience : '0'));
      } else if (drivers) audience.value = '0';
      else if (invite) audience.value = 'group' === audience.value ? 'group' : '1';
      audience.disabled = drivers;
      if (audience.options[0]) audience.options[0].disabled = invite;
      if (consentAudience) consentAudience.textContent = invite ? 'Interessati tra gli iscritti a questo evento' : 'Prenotazioni con consenso a inviti futuri';
      if (groupAudience) {
        groupAudience.textContent = 'Tutti gli interessati del gruppo';
        groupAudience.hidden = !invite;
        groupAudience.disabled = !invite;
      }
      audience.options[0].textContent = drivers ? 'Solo conducenti con posti offerti' : (invite ? 'Senza filtro (non disponibile per inviti)' : defaultAudienceLabel);
    }
    if (audienceHelp) {
      if (drivers) audienceHelp.textContent = 'Solo conducenti con posti offerti.';
      else if (invite && audience.value === 'group') audienceHelp.textContent = 'Consenso attivo; include anche i non iscritti a questo evento.';
      else if (invite) audienceHelp.textContent = 'Consenso attivo tra gli iscritti a questo evento.';
      else if (audience.value === '1') audienceHelp.textContent = 'Solo prenotazioni con consenso attivo agli inviti.';
      else audienceHelp.textContent = 'Il consenso agli inviti futuri non limita i destinatari.';
    }
    if (subjectField) {
      subjects.set(subjectType, subjectField.value);
      subjectType = select.value;
      subjectField.value = subjects.get(subjectType) || '';
      subject.hidden = false;
    }
  };
  syncAudience();
  audience?.addEventListener('change', () => {
    if (!audience.disabled) audienceChoices.set(select.value, audience.value);
    syncAudience();
  });
  select.addEventListener('change', syncAudience);
  const drafts = new Map();
  let activeType = select.value;
  const saveCurrent = () => { if (activeType) drafts.set(activeType, field.value); };
  const showSelected = (restore = false) => {
    const option = select.selectedOptions[0];
    field.value = !restore && drafts.has(select.value) ? drafts.get(select.value) : (option?.dataset.miMessage || '');
    help.textContent = option?.dataset.miHelp || 'Scrivi il messaggio per gli iscritti.';
    reset.hidden = !option?.dataset.miMessage;
    saveCurrent();
  };
  saveCurrent();
  reset.hidden = !select.selectedOptions[0]?.dataset.miMessage;
  select.addEventListener('change', () => { saveCurrent(); activeType = select.value; showSelected(); });
  field.addEventListener('input', saveCurrent);
  reset.addEventListener('click', () => showSelected(true));

  const events = form.querySelector('select[name="event_id"]');
  const status = form.querySelector('[data-mi-events-help]');
  if (!events || !status) return;
  const syncTravelType = () => {
    const option = select.querySelector('option[value="TRAVEL_DRIVER_SUMMARY"]');
    if (!option) return;
    const enabled = events.selectedOptions[0]?.dataset.miTravelShared === '1';
    option.hidden = !enabled;
    option.disabled = !enabled;
    if (!enabled && select.value === option.value) {
      select.value = 'PRE_DEPARTURE_REMINDER';
      select.dispatchEvent(new Event('change'));
    }
  };
  syncTravelType();
  let showingPast = form.dataset.eventsPast === '1';
  const pastOnlyTypes = new Set(['PRE_DEPARTURE_REMINDER', 'PARTICIPATION_CANCELLATION_REMINDER', 'BALANCE_REMINDER', 'TRAVEL_DRIVER_SUMMARY']);
  const syncPastTypes = () => {
    const hasEvent = Boolean(events.value && events.value !== '__mi_toggle_events__');
    const isPast = showingPast && hasEvent;
    pastOnlyTypes.forEach((type) => {
      const option = select.querySelector('option[value="' + type + '"]');
      if (!option) return;
      option.hidden = isPast;
      option.disabled = isPast;
    });
    if (isPast && pastOnlyTypes.has(select.value)) {
      const fallback = select.querySelector('option[value="SIMILAR_EVENTS_INVITE"]');
      if (fallback && !fallback.disabled) {
        select.value = fallback.value;
        select.dispatchEvent(new Event('change'));
      }
    }
  };
  syncPastTypes();
  const cache = new Map([[showingPast, [...events.options].filter((option) => option.value && option.value !== '__mi_toggle_events__').map((option) => ({id: option.value, title: option.textContent, travel_shared: option.dataset.miTravelShared === '1'}))]]);
  const renderEvents = (items) => {
    events.replaceChildren(new Option('Scegli un evento', ''));
    items.forEach((item) => {
      const option = new Option(item.title, String(item.id));
      option.dataset.miTravelShared = item.travel_shared ? '1' : '0';
      events.add(option);
    });
    events.add(new Option(showingPast ? 'Torna agli eventi attivi' : 'Visualizza eventi passati', '__mi_toggle_events__'));
    syncTravelType();
    syncPastTypes();
  };
  events.addEventListener('change', async () => {
    syncTravelType();
    syncPastTypes();
    if (events.value !== '__mi_toggle_events__') return;
    events.value = '';
    const target = !showingPast;
    if (cache.has(target)) { showingPast = target; renderEvents(cache.get(target)); status.textContent = ''; return; }
    events.disabled = true;
    status.textContent = 'Caricamento degli eventi passati…';
    const controller = new AbortController();
    const timeout = setTimeout(() => controller.abort(), 15000);
    const data = new FormData();
    data.set('action', 'mi_communication_events');
    data.set('nonce', form.dataset.eventsNonce || '');
    data.set('past', target ? '1' : '0');
    try {
      const response = await fetch(form.dataset.eventsAjax, {method: 'POST', credentials: 'same-origin', body: data, signal: controller.signal});
      const result = await response.json();
      if (!response.ok || !result.success || !Array.isArray(result.data.events)) throw new Error(result.data?.message || 'Elenco non disponibile. Riprova.');
      cache.set(target, result.data.events);
      showingPast = target;
      renderEvents(result.data.events);
      status.textContent = result.data.events.length ? 'Eventi caricati: scegli dalla tendina.' : 'Non ci sono eventi in questo elenco.';
    } catch (error) { status.textContent = error.name === 'AbortError' ? 'Il caricamento ha impiegato troppo tempo. Riprova.' : error.message; }
    finally { clearTimeout(timeout); events.disabled = false; }
  });
})();
