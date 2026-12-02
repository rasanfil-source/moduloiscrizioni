(function () {
  'use strict';
  const money = cents => new Intl.NumberFormat('it-IT', { style: 'currency', currency: 'EUR' }).format(cents / 100);
  function capture(row) {
    const host = row.querySelector('[data-mi-travel]');
    if (!host) return undefined;
    const value = key => host.querySelector(`[data-travel="${key}"]`)?.value || '';
    let assignments = Array.from(host.querySelectorAll('[data-travel="ride_offer"]:checked')).map(input => ({ route_key: input.dataset.routeKey, driver_id: Number(input.dataset.driverId), seats: Number(input.dataset.seats), price_cents: Number(input.dataset.priceCents) }));
    if (!assignments.length && host.dataset.travelAvailability !== 'ready') {
      try { assignments = JSON.parse(host.dataset.travelBackupAssignments || '[]'); } catch (error) { assignments = []; }
    }
    const together = assignments.find(ride => ride.seats >= Number(host.dataset.partySize));
    if (together) assignments = [together];
    return { mode: value('mode'), seats: value('seats'), origin: value('mode') === 'NEED' ? '' : value('origin'), departure: value('departure'), price: value('price'), fallback: value('fallback'), driver_id: 0, price_cents: 0, assignments, waitlist: value('mode') === 'NEED' };
  }
  function render(config, previous = {}, index, party = []) {
    const host = document.createElement('fieldset');
    host.dataset.miTravel = '';
    host.dataset.partySize = String(party.length || 1);
    host.dataset.travelAvailability = 'loading';
    host.dataset.travelBackupAssignments = JSON.stringify(previous.assignments || []);
    host.className = 'mi-registration__travel';
    const legend = document.createElement('legend'); legend.textContent = party.length > 1 ? 'Come raggiungerete l’evento?' : 'Come raggiungerai l’evento?'; host.append(legend);
    function note(text, parent = host) { const p = document.createElement('p'); p.textContent = text; parent.append(p); return p; }
    function field(label, key, type = 'text', parent = host) {
      const wrap = document.createElement('label');
      const input = document.createElement(type === 'select' ? 'select' : 'input');
      if (type !== 'select') input.type = type;
      input.dataset.travel = key; input.name = `travel-${index}-${key}`;
      if (type === 'checkbox') { wrap.className = 'mi-registration__travel-checkbox'; wrap.append(input, document.createTextNode(label)); }
      else { wrap.append(document.createTextNode(label), input); }
      parent.append(wrap); return input;
    }
    function option(select, value, label) { const o = document.createElement('option'); o.value = value; o.textContent = label; select.append(o); return o; }
    const mode = field('Modalità di spostamento', 'mode', 'select');
    const plural = party.length > 1;
    [['', 'Scegli come viaggiare'], ['DRIVER', plural ? 'Veniamo in auto' : 'Vengo in auto'], ['NEED', plural ? 'Cerchiamo un passaggio in auto' : 'Cerco un passaggio in auto'], ['OWN', plural ? 'Ci organizziamo diversamente' : 'Mi organizzo diversamente']].forEach(([v, t]) => option(mode, v, t));
    mode.value = previous.mode || ''; mode.required = true;
    if (config.travelEventWaitlist) note('Sei in lista d’attesa per l’evento: registriamo la richiesta di passaggio, senza riservare posti auto. Cercheremo il passaggio dopo l’ammissione.');
    if (config.event.travel.instructions) note(config.event.travel.instructions);
    const driver = document.createElement('div'); host.append(driver);
    const cutoffNotice = note('', host); cutoffNotice.dataset.travel = 'closed_notice'; cutoffNotice.hidden = true;
    const closedDriverNote = note('In questo momento puoi venire in auto, ma non attivare nuovi posti per altre persone.', driver); closedDriverNote.hidden = true;
    const seats = field(plural ? 'Volete mettere a disposizione qualche posto per altri iscritti? (esclusi conducente e accompagnatori già previsti)' : 'Vuoi mettere a disposizione qualche posto per altri iscritti? (esclusi conducente e accompagnatori già previsti)', 'seats', 'select', driver);
    for (let n = 0; n <= 8; n++) option(seats, String(n), n === 0 ? (plural ? '0 — Non offriamo posti' : '0 — Non offro posti') : String(n));
    seats.value = String(previous.seats || 0);
    const details = document.createElement('div'); driver.append(details);
    const origin = field('Località e punto di partenza', 'origin', 'text', details); origin.maxLength = 180; origin.value = previous.mode === 'DRIVER' ? previous.origin || '' : '';
    const driverNote = note(plural ? 'Segnaleremo che offrite posti in auto e comunicheremo i vostri recapiti a chi riceverà un’offerta, così potrete accordarvi sui dettagli del viaggio.' : 'Segnaleremo che offri posti in auto e comunicheremo i tuoi recapiti a chi riceverà un’offerta, così potrete accordarvi sui dettagli del viaggio.', details);
    const departure = field('Data e ora di partenza (gg/mm/aaaa hh:mm)', 'departure', 'text', details); departure.placeholder = 'gg/mm/aaaa hh:mm'; departure.value = previous.departure || '';
    departure.maxLength = 16; departure.pattern = '[0-9]{2}/[0-9]{2}/[0-9]{4} [0-9]{2}:[0-9]{2}';
    note('Indica la partenza effettiva verso l’evento; non viene usata la località né l’ora di inizio dell’evento come partenza.', details);
    const price = field('Contributo per persona, andata e ritorno (€)', 'price', 'text', details); price.inputMode = 'decimal'; price.value = config.event.travel.price_mode === 'FIXED' ? String(config.event.travel.price_cents / 100).replace('.', ',') : previous.price || '0'; price.readOnly = config.event.travel.price_mode === 'FIXED';
    const priceField = price.closest('label');
    price.pattern = '[0-9]+([.,][0-9]{1,2})?';
    if (price.readOnly) price.value = (Number(config.event.travel.price_cents) / 100).toFixed(2).replace('.', ',');
    const need = document.createElement('div'); host.append(need);
    note('I passaggi comprendono andata e ritorno. L’eventuale contributo si versa direttamente al conducente ed è separato dalle eventuali quote.', need);
    const ridesLabel = document.createElement('strong'); ridesLabel.textContent = 'Passaggi disponibili'; need.append(ridesLabel);
    const ridePrompt = note(party.length > 1
      ? 'Se vuoi, puoi scegliere uno o più equipaggi per il gruppo; altrimenti il sistema proporrà i passaggi in base ai posti disponibili.'
      : 'Se vuoi, scegli l\'equipaggio da cui ricevere il passaggio; altrimenti il sistema te ne proporrà uno.', need);
    ridePrompt.hidden = true;
    const rides = document.createElement('div'); rides.dataset.travelOffers = ''; need.append(rides);
    const status = note('', host); status.setAttribute('role', 'status');
    const reload = document.createElement('button'); reload.type = 'button'; reload.textContent = 'Riprova'; reload.hidden = true; host.append(reload);
    const fallback = field(party.length > 1 ? 'Se una o più persone restano senza passaggio' : 'Se il passaggio non è più disponibile', 'fallback', 'select', need);
    option(fallback, '', party.length > 1 ? 'Che farete?' : 'Che farai?');
    option(fallback, 'REQUIRED', party.length > 1 ? 'Annulla la partecipazione delle persone senza passaggio' : 'Parteciperò solo se trovo un passaggio');
    option(fallback, 'ANYWAY', party.length > 1 ? 'Parteciperanno comunque e si organizzeranno diversamente' : 'Parteciperò comunque e mi organizzerò diversamente'); fallback.value = previous.fallback || '';
    let loading = false; let loadedOnce = false; let acceptingNewRequests = true;let availabilityError='';let selectionNotice='';
    async function load() {
      if (loading) return;
      loading = true; availabilityError='';host.dataset.travelAvailability = 'loading'; update(); reload.disabled = true; reload.hidden = true;
      const selected = new Set(Array.from(rides.querySelectorAll('[data-travel="ride_offer"]:checked')).map(input => input.dataset.driverId + ':' + input.dataset.routeKey));
      if (!loadedOnce) for (const item of previous.assignments || []) selected.add(String(item.driver_id) + ':' + (item.route_key || ''));
      status.textContent = 'Caricamento dei passaggi…';
      try {
        const endpoint = config.endpoint.replace(/\/registrations\/?$/, '/travel');
        const response = await fetch(endpoint, { cache: 'no-store', credentials: 'same-origin' });
        const data = await response.json();
        if (!response.ok) throw new Error(data.message || 'Disponibilità non disponibile.');
        if (!Array.isArray(data.rides)) throw new Error('Risposta passaggi incompleta.');
        acceptingNewRequests = data.accepting_new_requests !== false;
        const needOption = mode.querySelector('option[value="NEED"]');
        if (needOption) needOption.disabled = !acceptingNewRequests;
        if (!acceptingNewRequests && mode.value === 'NEED') mode.value = '';
        cutoffNotice.textContent = acceptingNewRequests ? '' : 'Il termine per i nuovi passaggi è arrivato: non puoi inviare richieste o attivare nuovi posti. Puoi ancora partecipare organizzandoti autonomamente.';
        cutoffNotice.hidden = acceptingNewRequests;
        Array.from(seats.options).forEach(item => { if (Number(item.value) > 0) item.disabled = !acceptingNewRequests; });
        if (!acceptingNewRequests) seats.value = '0';
        closedDriverNote.hidden = acceptingNewRequests;
        rides.replaceChildren();
        const available = acceptingNewRequests && !config.travelEventWaitlist ? (data.rides || []).filter(ride => Number(ride.seats) > 0) : [];
        for (const ride of available) {
          const label = document.createElement('label'); label.className = 'mi-registration__travel-checkbox mi-registration__travel-offer';
          const input = document.createElement('input'); input.type = 'checkbox'; input.dataset.travel = 'ride_offer'; input.dataset.driverId = String(ride.id); input.dataset.seats = String(ride.seats); input.dataset.priceCents = String(ride.price_cents); input.dataset.routeKey = ride.route_key || ''; input.checked = selected.has(String(ride.id) + ':' + input.dataset.routeKey);
          label.append(input, document.createTextNode(`${ride.origin} · ${ride.departure} · ${ride.seats} ${Number(ride.seats) === 1 ? 'posto' : 'posti'} · ${money(ride.price_cents)} A/R per persona`));
          if (party.length === 1) {input.type='radio';input.name='mi-single-ride';}
          rides.append(label);
        }
        if (party.length === 1 && available.length) {
          const label=document.createElement('label');label.className='mi-registration__travel-checkbox mi-registration__travel-offer mi-registration__travel-none';
          const input=document.createElement('input');input.type='radio';input.name='mi-single-ride';input.dataset.travel='ride_none';input.checked=!selected.size;
          label.append(input,document.createTextNode('Nessun passaggio: entra in attesa'));rides.append(label);
        }
        host.dataset.travelAvailability = 'ready';
        host.dataset.travelBackupAssignments = JSON.stringify(Array.from(rides.querySelectorAll('[data-travel="ride_offer"]:checked')).map(input => ({ route_key: input.dataset.routeKey, driver_id: Number(input.dataset.driverId), seats: Number(input.dataset.seats), price_cents: Number(input.dataset.priceCents) })));
        status.textContent = !acceptingNewRequests
          ? 'Le nuove richieste e offerte di passaggio sono chiuse. Se avevi già scelto un passaggio, rivedi la scelta e seleziona come vuoi partecipare.'
          : available.length ? (party.length > 1 ? 'Puoi selezionare una o più auto.' : 'Puoi selezionare un passaggio.') : 'Al momento non ci sono passaggi disponibili.';
        if (selected.size && Array.from(rides.querySelectorAll('[data-travel="ride_offer"]:checked')).length < selected.size) {
          fallback.value = '';
          availabilityError='Una partenza selezionata non è più disponibile. Rivedi il viaggio e conferma cosa fare se manca il passaggio.';
          status.textContent = availabilityError;
        }
        loadedOnce = true;
      } catch (error) {
        host.dataset.travelAvailability = 'failed';
        availabilityError='Non è stato possibile verificare i passaggi disponibili. È possibile riprovare.';
        status.textContent = availabilityError;
        reload.hidden = false;
      } finally { loading = false; reload.disabled = false; update(); host.dispatchEvent(new Event('change', {bubbles:true})); }
    }
    function toggle(parent, visible) {
      parent.hidden = !visible;
      parent.querySelectorAll('input,select,button').forEach(input => { input.disabled = !visible; });
    }
    function update() {
      const driving = mode.value === 'DRIVER';
      const offeringSeats = Number(seats.value) > 0;
      const recordsDeparture = driving && (offeringSeats || party.length > 1);
      toggle(driver, driving); toggle(details, recordsDeparture); toggle(need, mode.value === 'NEED');
      driverNote.textContent = offeringSeats
        ? (plural ? 'Segnaleremo che offrite posti in auto e comunicheremo i vostri recapiti a chi riceverà un’offerta, così potrete accordarvi sui dettagli del viaggio.' : 'Segnaleremo che offri posti in auto e comunicheremo i tuoi recapiti a chi riceverà un’offerta, così potrete accordarvi sui dettagli del viaggio.')
        : 'Indica la partenza effettiva dell’auto. Il conducente e gli accompagnatori viaggeranno insieme, senza offrire posti ad altri iscritti.';
      origin.required = recordsDeparture;
      price.required = driving && offeringSeats;
      priceField.hidden = !offeringSeats;
      departure.required = recordsDeparture;
      seats.setCustomValidity(mode.value === 'DRIVER' && Number(seats.value) > 0 && host.dataset.travelAvailability !== 'ready' ? 'Riprova a verificare la disponibilità del servizio passaggi.' : '');
      const selectedSeats = Array.from(host.querySelectorAll('[data-travel="ride_offer"]:checked')).reduce((sum, input) => sum + Number(input.dataset.seats || 0), 0);
      const unassigned = Math.max(0, (party.length || 1) - selectedSeats);
      status.hidden=mode.value!=='NEED';
      ridePrompt.hidden = mode.value !== 'NEED' || host.dataset.travelAvailability !== 'ready' || !acceptingNewRequests || config.travelEventWaitlist || !rides.querySelector('[data-travel="ride_offer"]');
      if(mode.value!=='NEED'){
        status.textContent='';
      }else if(availabilityError){
        status.textContent=availabilityError;
      }else if(selectionNotice){
        status.textContent=selectionNotice;
      }else if(host.dataset.travelAvailability==='failed'){
        status.textContent='Non è stato possibile verificare i passaggi disponibili. È possibile riprovare.';
      }else if(host.dataset.travelAvailability==='ready'&&mode.value==='NEED'&&!acceptingNewRequests){
        status.textContent='Il termine per i nuovi passaggi è arrivato. Seleziona un’altra modalità di partecipazione.';
      }else if(host.dataset.travelAvailability==='ready'&&mode.value==='NEED'&&!rides.querySelector('[data-travel="ride_offer"]')){
        status.textContent='Al momento non ci sono passaggi disponibili.';
      }else if (host.dataset.travelAvailability === 'ready' && mode.value === 'NEED' && selectedSeats > 0) status.textContent = party.length > 1
        ? `Hai selezionato posti per ${Math.min(selectedSeats, party.length)} persone su ${party.length}.${unassigned ? ' Continueremo a cercare per le persone rimanenti.' : ' Tutte le persone hanno un posto selezionato.'}`
        : 'Passaggio selezionato. La disponibilità sarà verificata al momento dell’iscrizione.';
      else if (host.dataset.travelAvailability === 'ready' && mode.value === 'NEED' && selectedSeats === 0) status.textContent = 'Nessun passaggio selezionato: la richiesta entrerà in attesa.';
      fallback.setCustomValidity(mode.value === 'NEED' && (loading || host.dataset.travelAvailability === 'failed') ? 'Riprova a caricare i passaggi.' : '');
      fallback.required = mode.value === 'NEED';
      fallback.closest('label').hidden = mode.value !== 'NEED';
    }
    mode.addEventListener('change', () => { availabilityError='';selectionNotice='';update(); if (mode.value === 'NEED') load(); });
    seats.addEventListener('change', update); rides.addEventListener('change', (event) => {
      selectionNotice='';
      if(party.length>1&&event.target.matches('[data-travel="ride_offer"]')&&event.target.checked){
        const checked=Array.from(rides.querySelectorAll('[data-travel="ride_offer"]:checked'));
        const whole=checked.find(input=>Number(input.dataset.seats)>=party.length);
        if(whole){for(const input of checked)if(input!==whole)input.checked=false;}
      }
      if (loadedOnce) host.dataset.travelBackupAssignments = JSON.stringify(Array.from(rides.querySelectorAll('[data-travel="ride_offer"]:checked')).map(input => ({ route_key: input.dataset.routeKey, driver_id: Number(input.dataset.driverId), seats: Number(input.dataset.seats), price_cents: Number(input.dataset.priceCents) })));
      availabilityError='';update();
    }); reload.addEventListener('click', load);
    host.addEventListener('mi-refresh-rides', load);
    update();
    load();
    return host;
  }
  globalThis.MITravel = { capture, render };
}());
