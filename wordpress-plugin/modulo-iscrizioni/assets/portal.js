// Cache volatile: nessun dato delle schede viene salvato nello storage del browser.
function miPanelCache(load, { ttl = 30000, limit = 12 } = {}) {
  const values = new Map();
  const requests = new Map();
  let generation = 0;
  const peek = (key) => {
    const entry = values.get(key);
    if (!entry) return null;
    if (Date.now() - entry.time >= ttl) { values.delete(key); return null; }
    values.delete(key);
    values.set(key, entry);
    return entry.value;
  };
  const get = (key, prefetch = false) => {
    const cached = peek(key);
    if (cached) return Promise.resolve(cached);
    if (requests.has(key)) return requests.get(key).promise;
    // Il passaggio del mouse non deve riempire la coda PHP del server.
    if (prefetch && requests.size) return Promise.resolve(null);
    if (!prefetch) {
      for (const [otherKey, other] of requests) {
        if (otherKey !== key) { other.controller.abort(); requests.delete(otherKey); }
      }
    }
    const controller = new AbortController();
    const requestGeneration = generation;
    const timeout = setTimeout(() => controller.abort(), 15000);
    const entry = { controller, promise: null };
    entry.promise = Promise.resolve().then(() => load(key, controller.signal)).then((value) => {
      if (controller.signal.aborted) throw new DOMException('Richiesta annullata', 'AbortError');
      if (requestGeneration === generation) values.set(key, { value, time: Date.now() });
      while (values.size > limit) values.delete(values.keys().next().value);
      return value;
    }).finally(() => {
      clearTimeout(timeout);
      if (requests.get(key) === entry) requests.delete(key);
    });
    requests.set(key, entry);
    return entry.promise;
  };
  return { get, peek, clear: () => {
    generation++; values.clear();
    for (const entry of requests.values()) entry.controller.abort();
    requests.clear();
  } };
}

function bindPanelInvalidation(cache) {
  document.addEventListener('visibilitychange', () => { if (document.hidden) cache.clear(); });
  document.addEventListener('mi:operational-saved', cache.clear);
  window.addEventListener('pageshow', event => { if (event.persisted) cache.clear(); });
}

document.addEventListener('DOMContentLoaded', () => {
  document.querySelectorAll('[data-mi-group-links]').forEach(panel => {
    const rows = panel.querySelector('[data-mi-link-rows]'), add = panel.querySelector('[data-mi-add-link]');
    let next = rows.children.length;
    const refresh = () => { add.disabled = rows.children.length >= 20; };
    add.addEventListener('click', () => {
      if (rows.children.length >= 20) return;
      const fragment = panel.querySelector('template').content.cloneNode(true);
      fragment.querySelectorAll('[name]').forEach(input => { input.name = input.name.replace('__INDEX__', String(next)); });
      next++;
      rows.append(fragment);
      refresh();
      rows.lastElementChild.querySelector('input:not([type="hidden"])').focus();
    });
    panel.addEventListener('click', event => {
      const remove = event.target.closest('[data-mi-remove-link]');
      if (remove) { remove.closest('[data-mi-link-row]').remove(); refresh(); }
    });
    panel.addEventListener('input', event => {
      if (event.target.name && event.target.name.endsWith('[slug]')) event.target.closest('[data-mi-link-row]').querySelector('[data-mi-link-slug]').textContent = event.target.value.toLowerCase() || 'nome-del-link';
    });
    // I campi obbligatori devono poter ricevere il focus anche nei pannelli richiusi.
    panel.closest('form').addEventListener('invalid', event => {
      let parent = event.target.parentElement;
      while (parent && parent !== panel.parentElement) { if (parent.tagName === 'DETAILS') parent.open = true; parent = parent.parentElement; }
    }, true);
  });
  document.querySelectorAll('[data-mi-event-group-link]').forEach(select => {
    const group = select.form.querySelector('[name="activity_id"]');
    if (!group) return;
    const refresh = () => {
      Array.from(select.options).forEach(option => {
        const foreign = !!option.value && option.dataset.group !== group.value;
        option.disabled = foreign;
        option.hidden = foreign;
      });
      if (select.selectedOptions[0] && select.selectedOptions[0].disabled) select.value = '';
      const available = Array.from(select.options).filter(option => option.value && !option.disabled);
      if (!select.value && available.length === 1) select.value = available[0].value;
      const permanent = select.form.querySelector('[name="event_link_mode"]:checked')?.value === 'PERMANENT';
      select.required = permanent && available.length > 0;
      select.disabled = !permanent || !available.length;
      const panel = select.closest('[data-mi-event-group-link-panel]');
      if (panel) panel.hidden = !permanent || !available.length;
      const address = panel?.querySelector('[data-mi-event-group-link-address]');
      if (address) address.textContent = select.selectedOptions[0]?.dataset.address || '';
    };
    group.addEventListener('change', refresh);
    select.addEventListener('change', refresh);
    refresh();
  });
  // Sposta la navigazione esistente e i relativi collegamenti autorizzati, senza duplicare le azioni.
  document.querySelectorAll('.mi-portal').forEach((portal, index) => {
    const header=portal.querySelector('.mi-portal-header'), nav=portal.querySelector('.mi-portal-switcher[aria-label="Segreteria eventi"]');
    if(!header||!nav)return;
    if(!portal.dataset.miPortalScope)portal.dataset.miPortalScope='reserved';
    if(portal.dataset.miPortalScope!=='reserved')return;
    const mobile=window.matchMedia('(max-width:760px)'), logout=header.querySelector('.mi-portal-logout');
    const logoutAnchor=document.createComment('portal logout position');
    if(logout)logout.before(logoutAnchor);
    const current=nav.querySelector('.is-active,[aria-current="page"]');
    const section=current?.textContent.trim();
    const toggle=document.createElement('button');toggle.type='button';toggle.className='mi-portal-menu-toggle';
    const menuLabel=document.createElement('span');menuLabel.className='mi-portal-menu-label';
    menuLabel.textContent=section?'Menu · '+section:'Menu';
    toggle.append('☰',menuLabel);
    toggle.setAttribute('aria-label',section?'Menu · '+section:'Menu');
    const actions=header.querySelector('.mi-portal-header__actions')||header;
    nav.id=nav.id||'mi-portal-navigation-'+index;toggle.setAttribute('aria-controls',nav.id);toggle.setAttribute('aria-expanded','false');actions.append(toggle);
    portal.classList.add('mi-portal--responsive-nav');
    const layout=()=>{
      const hadFocus=nav.contains(document.activeElement)||document.activeElement===toggle;
      nav.classList.remove('is-open');toggle.setAttribute('aria-expanded','false');
      if(logout){if(mobile.matches)nav.append(logout);else logoutAnchor.after(logout);}
      if(hadFocus){if(mobile.matches)toggle.focus();else nav.querySelector('.is-active,a')?.focus();}
    };
    toggle.onclick=()=>{const open=nav.classList.toggle('is-open');toggle.setAttribute('aria-expanded',String(open));};
    nav.addEventListener('keydown',event=>{if(event.key==='Escape'&&mobile.matches){nav.classList.remove('is-open');toggle.setAttribute('aria-expanded','false');toggle.focus();}});
    if(mobile.addEventListener)mobile.addEventListener('change',layout);else mobile.addListener(layout);
    layout();
  });
  const bindPanelIntent = (link, preload) => {
    let timer;
    const cancel = () => clearTimeout(timer);
    const schedule = () => {
      cancel();
      const connection = navigator.connection;
      if (document.hidden || connection?.saveData || /(^|-)2g$/.test(connection?.effectiveType || '')) return;
      timer = setTimeout(() => preload().catch(() => {}), 120);
    };
    link.addEventListener('pointerenter', schedule, { passive: true });
    link.addEventListener('focus', schedule);
    link.addEventListener('pointerleave', cancel, { passive: true });
    link.addEventListener('blur', cancel);
    link.addEventListener('click', cancel);
  };
  const form = document.querySelector('.mi-event-wizard');
  if (form) {
    const wizardRestoreStorageKey = 'mi-event-wizard-restore';
    const wizardRestoreRequested = new URLSearchParams(window.location.search).get('mi_wizard_restore') === '1';
    const captureWizardState = () => {
      const fields = {};
      let fileSelected = false;
      [...form.elements].forEach((field) => {
        if (!field.name || ['mi_portal_action', 'mi_portal_nonce', 'event_id', 'event_edit_version', 'economic_change_detected', 'economic_change_confirmed'].includes(field.name)) return;
        if (field.type === 'file') { fileSelected = fileSelected || Boolean(field.files?.length); return; }
        if (!fields[field.name]) fields[field.name] = [];
        const state = { value: field.value };
        if (field.type === 'checkbox' || field.type === 'radio') state.checked = field.checked;
        if (field.tagName === 'SELECT' && field.multiple) state.selected = [...field.selectedOptions].map((option) => option.value);
        fields[field.name].push(state);
      });
      return { fields, fileSelected, step: index };
    };
    const restoreWizardState = () => {
      if (!wizardRestoreRequested) { try { sessionStorage.removeItem(wizardRestoreStorageKey); } catch (_) {} return; }
      let state = null;
      try { state = JSON.parse(sessionStorage.getItem(wizardRestoreStorageKey) || 'null'); } catch (_) {}
      try { sessionStorage.removeItem(wizardRestoreStorageKey); } catch (_) {}
      if (state?.fields) {
        [
          { field: 'extra_service_label[]', list: '[data-mi-extra-list]', template: '[data-mi-extra-template]', row: '.mi-extra-service' },
          { field: 'bus_route_code[]', list: '[data-mi-bus-routes-list]', template: '[data-mi-bus-route-template]', row: '.mi-bus-route' },
        ].forEach(({ field, list: listSelector, template: templateSelector, row }) => {
          const list = form.querySelector(listSelector);
          const template = form.querySelector(templateSelector);
          const wanted = state.fields[field]?.length;
          if (!list || !template || !Number.isInteger(wanted)) return;
          while (list.querySelectorAll(row).length < wanted) list.append(template.content.firstElementChild.cloneNode(true));
          while (list.querySelectorAll(row).length > wanted) list.querySelector(row + ':last-of-type')?.remove();
        });
        Object.entries(state.fields).forEach(([name, values]) => {
          const controls = [...form.elements].filter((field) => field.name === name);
          values.forEach((saved, index) => {
            const field = controls[index];
            if (!field) return;
            if (field.type === 'checkbox' || field.type === 'radio') field.checked = Boolean(saved.checked);
            else if (field.tagName === 'SELECT' && field.multiple) [...field.options].forEach((option) => { option.selected = (saved.selected || []).includes(option.value); });
            else if (typeof saved.value === 'string') field.value = saved.value;
          });
        });
      }
      const restoreUrl = new URL(window.location.href);
      restoreUrl.searchParams.delete('mi_wizard_restore');
      window.history.replaceState(null, '', restoreUrl.href);
      if (state?.fileSelected) {
        const status = form.querySelector('[data-mi-image-status]');
        if (status) status.textContent = 'Per sicurezza, seleziona di nuovo il file immagine: il browser non può ripristinarlo.';
      }
      if (Number.isInteger(state?.step)) {
        index = Math.min(steps.length - 1, Math.max(0, state.step));
      }
    };
    if (!form.elements.namedItem('operational_profile')) {
      const profileField = document.createElement('input');
      profileField.type = 'hidden'; profileField.name = 'operational_profile';
      profileField.value = form.dataset.miOperationalProfile || 'AUTOMATICO';
      form.prepend(profileField);
    }

    form.querySelectorAll('.mi-custom-question').forEach((row) => {
      const type = row.querySelector('select[name="custom_question_type[]"]');
      const options = row.querySelector('[data-mi-custom-question-options]');
      const input = options?.querySelector('textarea');
      if (!type || !options || !input) return;
      const updateOptions = () => {
        const enabled = type.value === 'select';
        options.hidden = !enabled;
        input.disabled = !enabled;
        const label = row.querySelector('[name="custom_question_label[]"]');
        label.setCustomValidity(enabled && !label.value.trim() ? 'Inserisci il testo della domanda a scelta.' : '');
        const choices = new Set(input.value.split(/[\r\n|]+/).map(option => option.trim()).filter(Boolean));
        input.setCustomValidity(enabled && choices.size < 2 ? 'Inserisci almeno due opzioni diverse, una per riga.' : '');
      };
      const removed = row.querySelector('[data-mi-question-removed]');
      const retired = row.querySelector('[data-mi-question-retired-key]');
      const keyField = row.querySelector('[name="custom_question_key[]"]');
      row.querySelector('[data-mi-remove-question]')?.addEventListener('click', () => {
        row.querySelector('[name="custom_question_label[]"]').value = '';
        row.querySelector('input[type="checkbox"]').checked = false;
        input.value = '';
        type.value = 'text';
        removed.value = '1';
        updateOptions();
        row.querySelector('[name="custom_question_label[]"]').focus();
      });
      row.addEventListener('input', () => {
        if (removed && removed.value === '1' && keyField && keyField.value) {
          if (retired) retired.value = keyField.value;
          keyField.value = '';
        }
        if (removed) removed.value = '0';
        updateOptions();
      });
      type.addEventListener('change', updateOptions);
      updateOptions();
    });
    const questions = [...form.querySelectorAll('.mi-custom-question')];
    const addQuestion = form.querySelector('[data-mi-add-question]');
    if (addQuestion) {
      let visible = Math.max(1, ...questions.map((row, i) => row.querySelector('[name="custom_question_label[]"]').value.trim() ? i + 1 : 0));
      const showQuestions = () => {
        questions.forEach((row, i) => { row.hidden = i >= visible; });
        addQuestion.hidden = visible >= questions.length;
      };
      addQuestion.addEventListener('click', () => {
        visible++;
        showQuestions();
        questions[visible - 1]?.querySelector('[name="custom_question_label[]"]')?.focus();
      });
      showQuestions();
      form.addEventListener('change', () => {
        const filled = questions.findLastIndex(row => row.querySelector('[name="custom_question_label[]"]').value.trim()) + 1;
        if (filled > visible) { visible = filled; showQuestions(); }
      });
    }
    const steps = [...form.querySelectorAll('.mi-wizard-step')];
    const paymentStep = steps.findIndex(step => step.dataset.miStep === 'payments');
    const paymentFields = form.querySelector('[data-mi-payment-fields]');
    let skipPayments = false;
    let previewId = 0;
    let paymentIssues = [];
    let quotePreview = null;
    const refreshPayments = async (requestId) => {
      quotePreview = null;
      if (form.elements.namedItem('pricing_mode')?.value === 'ZERO') {
        skipPayments = true;
        paymentIssues = [];
        if (paymentFields) paymentFields.disabled = true;
        return true;
      }
      if (paymentFields) paymentFields.disabled = false;
      const data = new FormData(form);
      data.delete('cover_image');
      data.set('action', 'mi_wizard_payment_preview');
      if (paymentFields) paymentFields.disabled = skipPayments;
      try {
        const response = await fetch(form.dataset.miPaymentPreview, {method: 'POST', body: data});
        const result = await response.json();
        if (requestId !== previewId) return false;
        globalThis.miPortalSession?.(response,result);
        if (!result.success) throw new Error('Anteprima non disponibile');
        quotePreview = result.data;
        skipPayments = !result.data.positive;
        paymentIssues = result.data.issues;
        if (paymentFields) paymentFields.disabled = skipPayments;
        return true;
      } catch {
        if (requestId === previewId && paymentFields) { skipPayments = false; paymentFields.disabled = false; }
        if (requestId === previewId) paymentIssues = ['Verifica dei pagamenti non disponibile. I controlli saranno ripetuti al salvataggio.'];
        return false;
      }
    };
    const goTo = async (target, direction = 1) => {
      // Anche un ritorno senza anteprima rende obsoleta la navigazione in sospeso.
      const navigationId = ++previewId;
      if (target >= paymentStep) await refreshPayments(navigationId);
      if (navigationId !== previewId) return;
      index = skipPayments && target === paymentStep ? target + direction : target;
      validateWizardRelations();
      show();
      scrollToWizardStart();
    };
    const progress = document.createElement('nav');
    progress.className = 'mi-wizard-progress';
    progress.setAttribute('aria-label', 'Passaggi della configurazione evento');
    progress.setAttribute('aria-orientation', 'horizontal');
    const progressButtons = steps.map((step, stepIndex) => {
      const button = document.createElement('button');
      button.type = 'button';
      const title = step.querySelector('h2')?.textContent.trim() || 'Passaggio';
      button.textContent = `${stepIndex + 1}. ${title}`;
      button.addEventListener('click', () => goTo(stepIndex));
      progress.append(button);
      return button;
    });
    form.insertBefore(progress, steps[0]);
    const back = form.querySelector('[data-mi-back]');
    const next = form.querySelector('[data-mi-next]');
    const save = form.querySelector('button[type="submit"]');
	const economicSteps = [...form.querySelectorAll('[data-mi-step=quotes], [data-mi-step=transport], [data-mi-step=payments]')];
	const economicChangeConfirmed = form.elements.namedItem('economic_change_confirmed');
	const economicSnapshot = () => JSON.stringify([...economicSteps.flatMap(step => [...step.querySelectorAll('input,select,textarea')])].map((field) => ({
		name: field.name,
		type: field.type,
		value: field.value,
		checked: field.type === 'checkbox' || field.type === 'radio' ? field.checked : null,
		selected: field.tagName === 'SELECT' && field.multiple ? [...field.selectedOptions].map((option) => option.value) : null,
	})));
	let initialEconomicSnapshot = null;
	// Lo snapshot si acquisisce dopo aver renderizzato i campi dinamici e prima del ripristino.
	const resetEconomicConfirmation = () => {

		if (economicChangeConfirmed) economicChangeConfirmed.value = '0';
	};
	['input', 'change'].forEach((eventName) => economicSteps.forEach(step => step.addEventListener(eventName, resetEconomicConfirmation)));
	let validateWizardRelations = () => {};
    if (save) next.parentElement.append(save);
	const backUrl = form.dataset.miBackUrl || '';
	const coverImage = form.querySelector('[name="cover_image"][data-mi-max-bytes]');
	const coverImageStatus = form.querySelector('[data-mi-image-status]');
	let coverImagePreparing = false;
	const validateCoverImage = () => {
	  if (!coverImage) return true;
	  const file = coverImage.files?.[0];
	  const maximum = Number.parseInt(coverImage.dataset.miMaxBytes || '0', 10);
	  coverImage.setCustomValidity(coverImagePreparing ? 'Attendi il completamento della preparazione dell’immagine.' : (file && maximum && file.size > maximum ? 'L’immagine in evidenza non può superare 2 MB.' : ''));
	  return coverImage.reportValidity();
	};
	const resizeCoverImage = async () => {
	  const file = coverImage?.files?.[0];
	  if (!file || !file.type.startsWith('image/')) return validateCoverImage();
	  const maximum = Number.parseInt(coverImage.dataset.miMaxBytes || '0', 10);
	  coverImagePreparing = true;
	  if (coverImageStatus) coverImageStatus.textContent = 'Preparazione dell’immagine…';
	  try {
		const bitmap = await createImageBitmap(file);
		if (file.size <= maximum && bitmap.width <= 2400 && bitmap.height <= 2400) {
		  bitmap.close();
		  if (coverImageStatus) coverImageStatus.textContent = 'Immagine pronta.';
		  return true;
		}
		const scale = Math.min(1, 2400 / bitmap.width, 2400 / bitmap.height);
		const canvas = document.createElement('canvas');
		canvas.width = Math.max(1, Math.round(bitmap.width * scale));
		canvas.height = Math.max(1, Math.round(bitmap.height * scale));
		canvas.getContext('2d').drawImage(bitmap, 0, 0, canvas.width, canvas.height);
		bitmap.close();
		const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', .84));
		if (!blob) throw new Error('conversione-non-riuscita');
		const files = new DataTransfer();
		files.items.add(new File([blob], file.name.replace(/\.[^.]+$/, '') + '.jpg', { type: 'image/jpeg', lastModified: Date.now() }));
		coverImage.files = files.files;
		if (coverImageStatus) coverImageStatus.textContent = 'Immagine ottimizzata e pronta.';
		return true;
	  } catch (error) {
		coverImage.setCustomValidity('Non è stato possibile preparare l’immagine. Scegline una più piccola.');
		if (coverImageStatus) coverImageStatus.textContent = 'Non è stato possibile preparare l’immagine.';
		return false;
	  } finally {
		coverImagePreparing = false;
	  }
	};
	coverImage?.addEventListener('change', resizeCoverImage);
    let index = Math.min(steps.length - 1, Math.max(0, Number.parseInt(form.dataset.miInitialStep || '0', 10) || 0));
	const renderConfirmationPreview = () => {
	  const subjectInput = form.querySelector('[name="confirmation_email_subject"]');
	  const textInput = form.querySelector('[name="confirmation_email_text"]');
	  const subjectPreview = form.querySelector('[data-mi-confirmation-subject]');
	  const textPreview = form.querySelector('[data-mi-confirmation-text]');
	  if (!subjectInput || !textInput || !subjectPreview || !textPreview) return;
	  const replacements = {
		'{{sottoscrittore.nome_completo}}': 'Nome di chi sottoscrive l’iscrizione',
		'{{sottoscrittore.nome}}': 'Solo nome di chi sottoscrive l’iscrizione',
		'{{evento.titolo}}': form.querySelector('[name="title"]')?.value || 'Titolo dell’evento',
		'{{evento.data}}': form.querySelector('[name="starts_at"]')?.value || 'Data da definire',
		'{{evento.luogo}}': form.querySelector('[name="location"]')?.value || 'Luogo da definire',
		'{{ordine.codice}}': 'Codice assegnato all’iscrizione',
		'{{ordine.riepilogo}}': 'Riepilogo dei partecipanti e delle scelte',
		'{{ordine.riepilogo_economico}}': 'Riepilogo delle quote',
		'{{pagamento.riepilogo}}': 'Totale, caparra ed eventuale saldo',
		'{{pagamento.scelta}}': 'Scelta di pagamento',
		'{{pagamento.istruzioni}}': 'IBAN, intestatario e modalità disponibili',
		'{{pagamento.scadenza}}': 'Scadenza del versamento',
		'{{pagamento.causale}}': 'Codice da indicare nella causale',
		'{{pagamento.link_carta}}': 'Collegamento per pagare con carta',
	  };
	  const fill = (value) => Object.entries(replacements).reduce((result, [placeholder, replacement]) => result.split(placeholder).join(replacement), value);
	  if (form.querySelector('[name="mi_confirmation_mode"]')?.value === 'standard') {
		subjectPreview.textContent = 'Conferma standard';
		textPreview.textContent = 'Il messaggio riporta i dati della prenotazione e le eventuali istruzioni di pagamento in base alla quota dovuta.';
		return;
	  }
	  subjectPreview.textContent = fill(subjectInput.value);
	  textPreview.textContent = fill(textInput.value);
	};
	const paymentEmailPlaceholders = ['{{ordine.riepilogo_economico}}', '{{pagamento.riepilogo}}', '{{pagamento.scelta}}', '{{pagamento.istruzioni}}', '{{pagamento.scadenza}}', '{{pagamento.causale}}', '{{pagamento.link_carta}}'];
	const removeFreePaymentEmailReferences = (text) => text
	  .split(/\r?\n/)
	  .filter((line) => !paymentEmailPlaceholders.some((placeholder) => line.includes(placeholder)))
	  .join('\n')
	  .replace(/\n{3,}/g, '\n\n')
	  .trim();
    const show = () => {
      steps.forEach((step, stepIndex) => {
        step.classList.toggle('is-active', stepIndex === index);
        const progressButton = progressButtons[stepIndex];
        if (progressButton) {
          progressButton.hidden = skipPayments && stepIndex === paymentStep;
          progressButton.setAttribute('aria-current', stepIndex === index ? 'step' : 'false');
          progressButton.classList.toggle('is-current', stepIndex === index);
        }
      });
      progressButtons[index]?.scrollIntoView?.({ block: 'nearest', inline: 'center', behavior: 'smooth' });
	  back.disabled = index === 0 && !backUrl;
      next.hidden = index === steps.length - 1;
      if (save) save.hidden = index !== steps.length - 1;
      if (index === steps.length - 1) {
        const value = (name) => form.querySelector(`[name="${name}"]`)?.value || 'Da definire';
		const multipleBooking = form.querySelector('[name="booking_limit_mode"]:checked')?.value === 'MULTIPLE';
		const bookingLimit = multipleBooking ? value('max_per_order') : '1';
        const review = form.querySelector('[data-mi-review]');
		if (review) {
		  const transports = [];
		  if (form.elements.namedItem('travel_enabled')?.checked) transports.push('Passaggi condivisi in auto');
		  const busChoice = form.querySelector('[data-mi-bus-enabled]');
		  if (busChoice?.checked && !busChoice.disabled) transports.push('Trasferimenti organizzati in pullman');
		  const category = form.querySelector('[data-mi-event-group-link]');
		  const dateText = name => value(name).replace(/^(\d{4})-(\d{2})-(\d{2})T(\d{2}:\d{2}).*$/, '$3/$2/$1 $4');
		  const lines = [value('title'), 'Luogo: ' + value('location'), `Inizio: ${dateText('starts_at')}`, `Chiusura iscrizioni: ${effectiveClosingText()}`, `Posti all’evento: ${value('capacity')}`, `Massimo per iscrizione: ${bookingLimit}`, `Lista d’attesa per partecipare all’evento: ${form.querySelector('[data-mi-waitlist]')?.checked ? 'attiva' : 'non attiva'}`];
		  const pricingChoice = form.querySelector('[data-mi-pricing]');
		  const paymentSettings = form.querySelector('[data-mi-payment]');
		  const paymentApplicable = !skipPayments && ['FIXED', 'CALCULATED'].includes(pricingChoice?.value) && paymentSettings && !paymentSettings.hidden;
		  const economicMode = form.querySelector('[data-mi-economic]')?.value;
		  if (paymentApplicable && economicMode === 'FULL_PAYMENT') lines.push(`Pagamento unico entro: ${dateText('full_payment_deadline_at')}`);
		  if (paymentApplicable && economicMode === 'DEPOSIT_BALANCE') lines.push(`Caparra entro: ${dateText('deposit_payment_deadline_at')}`, `Saldo entro: ${dateText('balance_payment_deadline_at')}`);
		  if (transports.length) lines.splice(5, 0, 'Come ci si organizza per arrivare: ' + transports.join(' e '));
		  if (pricingChoice) lines.push(`Quote: ${pricingChoice.selectedOptions[0].textContent.trim()}`);
		  if (pricingChoice?.value === 'CALCULATED' && form.querySelector('[data-mi-bus-enabled]')?.checked) lines.push('Pullman: si applicano i supplementi delle tratte scelte.');
		  if (category?.value && !category.disabled) lines.push(`Link del gruppo: ${category.selectedOptions[0].textContent.trim()}`, category.selectedOptions[0].dataset.address || '');
		  const euros = cents => (cents / 100).toLocaleString('it-IT', {style:'currency', currency:'EUR'});
          const fixed = pricingChoice?.value === 'FIXED';
          if (skipPayments) lines.push('Iscrizione gratuita');
          else if (quotePreview && Number.isInteger(quotePreview.maximum)) {
            lines.push((fixed ? 'Quota per persona: ' : 'Quota base massima: ') + euros(quotePreview.base_max));
            const variableTotal = !fixed || quotePreview.maximum > quotePreview.base_max;
            if (variableTotal) lines.push('Quota massima con le opzioni selezionabili: ' + euros(quotePreview.maximum));
            if (paymentApplicable && economicMode === 'DEPOSIT_BALANCE') {
              const percentage = Number(form.elements.deposit_percentage.value);
              const percentMode = form.elements.deposit_mode.value === 'PERCENTAGE';
              const total = quotePreview.maximum;
              const due = percentMode ? Math.round(total * percentage / 100) : quotePreview.deposit_fixed;
              lines.push('Caparra per persona: ' + (percentMode ? percentage + '%' : Number.isInteger(due) ? euros(due) : 'Da correggere'));
              const limit = fixed ? quotePreview.base_max : total;
              if (!percentMode && (!Number.isInteger(due) || due < 1 || due >= limit)) {
                lines.push('Correggi la caparra fissa prima di salvare. Deve essere positiva e inferiore a ' + euros(limit) + (fixed ? ' (quota senza supplementi).' : ' (quota massima selezionabile).'));
              } else if (Number.isInteger(due) && due >= 0 && due <= total) {
                lines.push((variableTotal ? 'Sulla quota massima' : 'Sulla quota per persona') + ': caparra ' + euros(due) + ', saldo ' + euros(total - due));
              }
            }
          }
          if (paymentApplicable) {
            const methods = [...form.querySelectorAll('[name="payment_methods[]"]:checked')].map(field => field.closest('label').textContent.trim());
            lines.push('Metodi di pagamento: ' + (methods.join(', ') || 'Nessuno selezionato'));
          } else if (economicMode === 'PRICE_ONLY' && !skipPayments) lines.push('Prezzo informativo, senza riscossione');
          lines.push(...paymentIssues);
          review.replaceChildren(...lines.map((text, lineIndex) => { const node = document.createElement(lineIndex ? 'span' : 'strong'); node.textContent = text; return node; }));
          const editSection = document.createElement('section');
          editSection.className = 'mi-wizard-review-edits';
          const editHeading = document.createElement('h3');
          editHeading.textContent = 'Modifica';
          const edits = document.createElement('div');
          edits.className = 'mi-wizard-review-edit-buttons';
          steps.slice(0, -1).forEach((step, stepIndex) => {
            if (skipPayments && stepIndex === paymentStep) return;
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'mi-secondary';
            button.textContent = step.querySelector('h2').textContent.trim();
            button.addEventListener('click', () => goTo(stepIndex));
            edits.append(button);
          });
          editSection.append(editHeading, edits);
          review.append(editSection);
		}
		renderConfirmationPreview();
      }
    };
	form.querySelectorAll('[name="confirmation_email_subject"], [name="confirmation_email_text"]').forEach((field) => field.addEventListener('input', renderConfirmationPreview));
	const scrollToWizardStart = () => window.requestAnimationFrame(() => {
	  const heading = steps[index].querySelector('h2');
	  if (heading) { heading.tabIndex = -1; heading.focus({preventScroll:true}); }
	  form.scrollIntoView({block:'start',behavior:'instant'});
	});
    const advance = () => {
	  validateWizardRelations();
	  const fields = [...steps[index].querySelectorAll('input, select, textarea')].filter((field) => !field.disabled);
      if (fields.some((field) => !field.reportValidity())) return;
	  if (coverImage && steps[index].contains(coverImage) && !validateCoverImage()) return;
      void goTo(Math.min(steps.length - 1, index + 1));
    };
    next.addEventListener('click', advance);
    back.addEventListener('click', () => {
	  if (index === 0 && backUrl) {
		window.location.assign(backUrl);
		return;
	  }
      void goTo(Math.max(0, index - 1), -1);
    });
    let wizardPending=false, wizardApproved=false;
    form.addEventListener('submit', async (event) => {
      validateWizardRelations();
      if (index < steps.length - 1) {
        event.preventDefault();
        advance();
        return;
      }
      const invalid = [...form.elements].find((field) => !field.disabled && field.validity && !field.validity.valid);
      if (!invalid) {
        if (!wizardApproved) {
          const removed = savedBusIds.some(id => pricing.value !== 'CALCULATED' || !busEnabled?.checked ||
            ![...form.querySelectorAll('[name="bus_route_id[]"]')].some(field => field.value === id));
          const changed = serverEconomicReview || (form.dataset.miHasRegistrations === '1' && initialEconomicSnapshot !== null && initialEconomicSnapshot !== economicSnapshot());
          if (removed || changed) {
            event.preventDefault();
            event.stopImmediatePropagation();
            if (wizardPending) return;
            wizardPending = true;
            try {
              if (removed && !await window.MIDialog.confirm('Il salvataggio eliminerà una o più tratte del pullman. Vuoi continuare?', 'Elimina tratte')) return;
              if (changed) {
                const modeImpact = pricing?.value !== 'CALCULATED' && pricing?.querySelector('option[value="CALCULATED"]')?.defaultSelected
                  ? ' Servizi a scelta, tipi di alloggio e tratte del pullman configurati nel wizard non saranno più proposti.' : '';
                const warning = serverEconomicReview
                  ? 'Il server ha segnalato differenze economiche. Se non le hai verificate o volevi cambiare solo il titolo, annulla.'
                  : 'Hai modificato quote o condizioni di pagamento.';
                if (!await window.MIDialog.confirm(warning + ' Le iscrizioni già salvate mantengono gli importi registrati. Le nuove condizioni si applicheranno alle nuove iscrizioni.' + modeImpact + ' Vuoi salvare?', 'Salva')) return;
                if (economicChangeConfirmed) economicChangeConfirmed.value = '1';
              }
              wizardApproved = true;
              window.MIFormSubmit(form,event.submitter);
            } finally {
              wizardApproved = wizardPending = false;
              if (economicChangeConfirmed) economicChangeConfirmed.value = '0';
            }
            return;
          }
        }
        try { sessionStorage.setItem(wizardRestoreStorageKey, JSON.stringify(captureWizardState())); } catch (_) {}
		return;
	  }
      event.preventDefault();
      const invalidStep = steps.findIndex((step) => step.contains(invalid));
      if (invalidStep >= 0) { ++previewId; index = invalidStep; }
      invalid.closest('details')?.setAttribute('open', '');
      show();
      invalid.reportValidity();
    });
    // La validazione nativa precede submit: rendi visibile il campo prima del focus.
    let firstInvalidField = null;
    form.addEventListener('invalid', (event) => {
      if (firstInvalidField && firstInvalidField !== event.target) { event.preventDefault(); return; }
      firstInvalidField = event.target;
      setTimeout(() => { firstInvalidField = null; }, 0);
      const invalidStep = steps.findIndex((step) => step.contains(event.target));
      if (invalidStep < 0) return;
      ++previewId;
      index = invalidStep;
      event.target.closest('details')?.setAttribute('open', '');
      show();
    }, true);
    save?.addEventListener('click', () => validateWizardRelations());
    const linkChoices = form.querySelectorAll('[name="event_link_mode"]');
    const updateLinkChoice = () => {
      const permanent = form.querySelector('[name="event_link_mode"]:checked')?.value === 'PERMANENT';
      const select = form.querySelector('[data-mi-event-group-link]');
      const hasLinks = select && Array.from(select.options).some(o => o.value && !o.disabled);
      const panel = form.querySelector('[data-mi-event-group-link-panel]');
      if (panel) panel.hidden = !permanent;
      if (select) { select.disabled = !permanent || !hasLinks; select.required = permanent; select.setCustomValidity(permanent && !hasLinks ? 'Configura prima un link permanente nella sezione Gruppi.' : ''); if(permanent && !hasLinks) select.disabled=false; }
      const individual = form.querySelector('[data-mi-individual-link]');
      if (individual) { individual.hidden = permanent; individual.querySelector('input').disabled = permanent; }
    };
    linkChoices.forEach(choice => choice.addEventListener('change', () => { updateLinkChoice(); show(); }));
    form.querySelector('[data-mi-event-group-link]')?.addEventListener('change', show);
    form.querySelector('[name="activity_id"]')?.addEventListener('change', updateLinkChoice);
    updateLinkChoice();
    const pricing = form.querySelector('[data-mi-pricing]');
	const updateLogoGroupLabel = () => {
	  const group = form.querySelector('[name="activity_id"]');
	  const label = form.querySelector('[data-mi-email-logo-label]');
	  if (label) label.textContent = 'Logo nelle email (' + (group?.value ? 'Gruppo ' + group.selectedOptions[0].textContent.trim() : 'Parrocchia') + ')';
	};
	form.querySelector('[name="activity_id"]')?.addEventListener('change', updateLogoGroupLabel);
	updateLogoGroupLabel();
	// Non mostrare un recapito email che il backend non salva.
	form.querySelector('[name="event_email_contact"]')?.closest('label')?.remove();
	const bindEmailAppearanceToggle = (name) => {
	  const checkbox = form.querySelector(`[name="${name}"]`);
	  const panel = checkbox?.closest('label')?.nextElementSibling;
	  if (!checkbox || !panel) return;
	  const update = () => {
	    panel.hidden = !checkbox.checked;
	    panel.querySelectorAll('input,select,textarea').forEach((field) => { field.disabled = !checkbox.checked; });
	  };
	  checkbox.addEventListener('change', update);
	  update();
	};
	['event_email_identity_enabled', 'event_email_colors_enabled', 'event_email_banner_enabled'].forEach(bindEmailAppearanceToggle);
	const waitlist = form.querySelector('[data-mi-waitlist]');
	const waitlistOffers = form.querySelectorAll('[data-mi-waitlist-offer]');
	const waitlistCapacity = form.querySelector('[data-mi-waitlist-capacity]');
	const updateWaitlist = () => {
	  for (const panel of [...waitlistOffers, waitlistCapacity]) {
	    if (!panel) continue;
	    panel.hidden = !waitlist?.checked;
	    const input = panel.querySelector('input');
	    if (input) input.disabled = !waitlist?.checked;
	  }
	};
	waitlist?.addEventListener('change', updateWaitlist);
	updateWaitlist();
	const bookingLimit = form.querySelector('[data-mi-booking-limit]');
	const bookingLimitValue = form.querySelector('[data-mi-booking-limit-value]');
	if (form.dataset.miBookingLimitSupported === '0' && bookingLimit) {
	  bookingLimit.hidden = true;
	  bookingLimit.querySelectorAll('input').forEach((input) => { input.disabled = true; });
	  const note = document.createElement('p');
	  note.className = 'mi-portal-muted';
	  note.textContent = 'Questo evento usa limiti distinti per tipo di biglietto. Il wizard li conserva; per modificarli usa l’editor WordPress.';
	  bookingLimit.after(note);
	}
	const updateBookingLimit = () => {
	  const multiple = bookingLimit?.querySelector('[name="booking_limit_mode"]:checked')?.value === 'MULTIPLE';
	  if (bookingLimitValue) bookingLimitValue.hidden = !multiple;
	  const scope = form.querySelector('[data-mi-participant-scope]');
	  if (scope) { scope.hidden = !multiple; scope.disabled = !multiple; }
	  const input = bookingLimitValue?.querySelector('input');
	  if (input) input.disabled = !multiple;
	};
	bookingLimit?.querySelectorAll('[name="booking_limit_mode"]').forEach((option) => option.addEventListener('change', updateBookingLimit));
	const copyEvent = form.querySelector('[data-mi-copy-event]');
	const activitySelector = form.querySelector('[name="activity_id"]');
	const filterCopyEventsByGroup = () => {
	  if (!copyEvent) return;
	  const groupId = activitySelector?.value || '';
	  const selected = copyEvent.selectedOptions[0];
	  if (groupId && selected?.value && selected.dataset.miGroupId !== groupId) {
	    copyEvent.value = '';
	    const url = new URL(window.location.href);
	    url.searchParams.delete('mi_copy_from'); window.history.replaceState(null, '', url.href);
	  }
	  [...copyEvent.options].forEach((option) => {
	    const matchesGroup = !groupId || !option.value || option.dataset.miGroupId === groupId;
	    option.hidden = !matchesGroup; option.disabled = !matchesGroup;
	  });
	};
	filterCopyEventsByGroup();
	activitySelector?.addEventListener('change', filterCopyEventsByGroup);
	copyEvent?.addEventListener('change', () => {
	  const url = new URL(window.location.href);
	  if (copyEvent.value) url.searchParams.set('mi_copy_from', copyEvent.value); else url.searchParams.delete('mi_copy_from');
	  try { sessionStorage.setItem('mi-copy-title', JSON.stringify({path: url.pathname, title: form.elements.title.value})); } catch (_) {}
	  window.location.assign(url.href);
	});
	if (copyEvent) { try { const saved = JSON.parse(sessionStorage.getItem('mi-copy-title') || 'null'); sessionStorage.removeItem('mi-copy-title'); if (saved?.path === location.pathname) form.elements.title.value = saved.title; } catch (_) {} }

	updateBookingLimit();
    const overnight = form.querySelector('[data-mi-overnight]');
    const rooms = form.querySelector('[data-mi-accommodations]');
    const management = rooms?.querySelector('[data-mi-accommodation-management]');
    const inventoryBox = rooms?.querySelector('[data-mi-accommodation-inventory]');
    const rowTemplate = rooms?.querySelector('[data-mi-inventory-row]');
    if (management && inventoryBox && rowTemplate) {
      const mode = form.dataset.miAccommodationManagementMode === 'PREBOOKED' ? 'PREBOOKED' : 'ON_DEMAND';
      management.querySelector('input[value="'+mode+'"]').checked = true;
      const requiredInput = inventoryBox.querySelector('[name="room_required"]');
      requiredInput.checked = form.dataset.miRoomRequired === '1';

      const savedInvMode = form.dataset.miAccommodationInventoryMode || '';
      if (['KNOWN', 'DEFERRED'].includes(savedInvMode)) {
        inventoryBox.querySelector('input[name="accommodation_inventory_mode"][value="' + savedInvMode + '"]').checked = true;
      }
      let savedQty = {}, requiredQty = {};
      try { savedQty = JSON.parse(form.dataset.miAccommodationQuantities || '{}') || {}; } catch (_) { savedQty = {}; }
      try { requiredQty = JSON.parse(form.dataset.miAccommodationRequired || '{}') || {}; } catch (_) { requiredQty = {}; }

      const renderInventoryTable = () => {
        const tbody = inventoryBox.querySelector('[data-mi-inventory-rows]');
        const selected = new Set([...rooms.querySelectorAll('[data-mi-accommodation]:checked')].map(el => el.value));
        const rows = [];
        if (selected.has('SINGOLA')) rows.push({ key: 'SINGOLA', label: 'Singola', factor: 1 });
        if (selected.has('DOPPIA_SEPARATI') || selected.has('DOPPIA_MATRIMONIALE')) rows.push({ key: 'DOPPIA', label: 'Doppia (matrimoniale e letti separati)', factor: 2 });
        if (selected.has('TRIPLA')) rows.push({ key: 'TRIPLA', label: 'Tripla', factor: 3 });
        if (selected.has('MULTIPLA')) rows.push({ key: 'MULTIPLA_BEDS', label: 'Multipla (posti letto complessivi)', factor: 1, bedsOnly: true });
        tbody.querySelectorAll('input[name^="accommodation_qty["]').forEach(inp => {
          const m = inp.name.match(/\[([A-Z_]+)\]$/);
          if (m && inp.value !== '') savedQty[m[1]] = inp.value;
        });
        tbody.replaceChildren(...rows.map(r => {
          const tr = rowTemplate.content.firstElementChild.cloneNode(true);
          tr.cells[0].textContent = r.label;
          const input = tr.querySelector('input');
          input.name = 'accommodation_qty[' + r.key + ']';
          input.dataset.miQtyKey = r.key;
          input.dataset.miQtyLabel = r.label;
          input.dataset.miQtyFactor = String(r.factor);
          input.dataset.miQtyBedsOnly = r.bedsOnly ? '1' : '0';
          input.defaultValue = savedQty[r.key] ?? '';
          return tr;
        }));
        updateInventoryTotals();
      };

      const updateInventoryTotals = () => {
        let totalRooms = 0, totalBeds = 0;
        const warnings = [];
        inventoryBox.querySelectorAll('[data-mi-inventory-rows] tr').forEach(tr => {
          const inp = tr.querySelector('input');
          const n = Math.max(0, Number.parseInt(inp.value, 10) || 0);
          const factor = Number(inp.dataset.miQtyFactor) || 1;
          const beds = n * factor;
          tr.querySelector('[data-mi-qty-beds]').textContent = String(beds);
          if (inp.dataset.miQtyBedsOnly !== '1') totalRooms += n;
          totalBeds += beds;
          const req = Number(requiredQty[inp.dataset.miQtyKey] || 0);
          if (req > 0 && n < req) {
            const diff = req - n;
            const unit = inp.dataset.miQtyBedsOnly === '1' ? 'posti' : 'camere';
            warnings.push(inp.dataset.miQtyLabel + ': impegnate ' + req + ', indicate ' + n + ' (mancano ' + diff + ' ' + unit + ').');
          }
        });
        inventoryBox.querySelector('[data-mi-inventory-total-rooms]').textContent = String(totalRooms);
        inventoryBox.querySelector('[data-mi-inventory-total-beds]').textContent = String(totalBeds);
        const preview = inventoryBox.querySelector('[data-mi-inventory-preview]');
        if (warnings.length) {
          const prefix = savedInvMode === 'KNOWN'
            ? 'Riduzione non consentita sotto gli impegni già assunti: '
            : 'Confronto con le preferenze già raccolte (eccedenze da gestire in Gestione camere dopo il salvataggio): ';
          preview.textContent = prefix + warnings.join(' ');
          preview.hidden = false;
        } else {
          preview.hidden = true;
          preview.textContent = '';
        }
      };

      const updateInventoryVisibility = () => {
        const active = pricing?.value === 'CALCULATED' && overnight?.checked && management.querySelector('input[name="accommodation_management"]:checked')?.value === 'PREBOOKED';
        inventoryBox.hidden = !active;
        const modeRadios = [...inventoryBox.querySelectorAll('input[name="accommodation_inventory_mode"]')];
        modeRadios.forEach(r => { r.disabled = !active; r.required = active && !(mode === 'PREBOOKED' && !savedInvMode && Number(form.elements.event_id.value)); });
        const invMode = active ? (inventoryBox.querySelector('input[name="accommodation_inventory_mode"]:checked')?.value || '') : '';
        inventoryBox.querySelector('[data-mi-inventory-deferred-note]').hidden = invMode !== 'DEFERRED';
        const tableWrap = inventoryBox.querySelector('[data-mi-inventory-table]');
        tableWrap.hidden = invMode !== 'KNOWN';
        tableWrap.querySelectorAll('input').forEach(inp => { inp.disabled = invMode !== 'KNOWN'; inp.required = invMode === 'KNOWN'; });
        requiredInput.closest('label').hidden = !invMode;
        requiredInput.disabled = !invMode;
        if (invMode === 'KNOWN') {
          renderInventoryTable();
          tableWrap.querySelectorAll('input').forEach(input => { input.required = true; });
        }
      };

      management.addEventListener('change', updateInventoryVisibility);
      inventoryBox.addEventListener('change', e => { if(e.target.name==='accommodation_inventory_mode') updateInventoryVisibility(); });
      inventoryBox.addEventListener('input', e => { if (e.target.matches('input[name^="accommodation_qty["]')) updateInventoryTotals(); });
      rooms.querySelectorAll('[data-mi-accommodation]').forEach(el => el.addEventListener('change', () => { if (!inventoryBox.querySelector('[data-mi-inventory-table]').hidden) renderInventoryTable(); }));
      overnight?.addEventListener('change', updateInventoryVisibility);
      pricing?.addEventListener('change', updateInventoryVisibility);
      updateInventoryVisibility();
    }
    const updateOvernight = () => {
      const servicePricing = pricing?.value === 'CALCULATED';
      rooms.hidden = !servicePricing || !overnight.checked;
      if (!overnight.checked) rooms.querySelectorAll('[data-mi-accommodation]').forEach((input) => { input.checked = false; });
	  rooms.querySelectorAll('[data-mi-accommodation]').forEach((accommodation) => {
		const price = accommodation.closest('.mi-accommodation-fee')?.querySelector('input[name^="accommodation_price"]');
		if (!price) return;
		const active = servicePricing && overnight.checked && accommodation.checked;
		price.disabled = !active;
		price.required = active;
		if (!accommodation.checked) price.value = '';
	  });
    };
    if (overnight) {
      overnight.addEventListener('change', updateOvernight);
      updateOvernight();
    }
	form.querySelectorAll('[data-mi-accommodation]').forEach((accommodation) => accommodation.addEventListener('change', updateOvernight));
	const serviceUpdaters = [];
	form.querySelectorAll('[data-mi-service-fee]').forEach((service) => {
	  const price = service.closest('.mi-service-fee')?.querySelector('input[name^="service_price"]');
	  const updateService = () => {
		if (!price) return;
        price.closest('label').hidden = !service.checked;
		const active = pricing?.value === 'CALCULATED' && service.checked && Boolean(form.querySelector('[data-mi-accessory-enabled]')?.checked);
		price.disabled = !active;
		price.required = active;
		if (!service.checked) price.value = '';
	  };
	  serviceUpdaters.push(updateService);
	  service.addEventListener('change', updateService);
	  updateService();
	});
	const busRoutes = form.querySelector('[data-mi-bus-routes]');
	const busRoutesList = form.querySelector('[data-mi-bus-routes-list]');
	const busRouteTemplate = form.querySelector('[data-mi-bus-route-template]');
	const busEnabled = form.querySelector('[data-mi-bus-enabled]');
	const travelEnabled = form.querySelector('[name="travel_enabled"]');
	const transportNone = form.querySelector('[data-mi-transport-none]');
	const savedBusIds = [...form.querySelectorAll('[name="bus_route_id[]"]')].map(field => field.value).filter(Boolean);
	const updateBusRoutes = () => {
	  const active = pricing?.value === 'CALCULATED';
      // La modalità temporanea non modifica la scelta salvata.
	  const extra = form.querySelector('[data-mi-extra-services]');
	  if(extra){extra.hidden=!active;extra.querySelectorAll('input,select').forEach(input=>{input.disabled=!active;});}
	  const panel = form.querySelector('[data-mi-bus-services]');
	  if (panel) panel.hidden = !active;
	  if (busEnabled) busEnabled.disabled = !active;
	  const enabled = active && Boolean(busEnabled?.checked);
	  if (busRoutes) busRoutes.hidden = !enabled;
	  busRoutes?.querySelectorAll('input,select').forEach((input) => {
	    const isPrice = input.name === 'bus_route_price[]';
	    input.disabled = !enabled;
	    if (isPrice) input.required = enabled && active;
	  });
	  form.querySelectorAll('[data-mi-bus-price-help]').forEach(note => {
	    note.hidden = !enabled;
	    note.textContent = 'La quota di ogni tratta si aggiunge ai servizi scelti.';
	  });
	};
	const addBusRoute = () => {
	  if (!busRouteTemplate || !busRoutesList || busRoutesList.children.length >= 12) return null;
	  const row = busRouteTemplate.content.firstElementChild.cloneNode(true);
	  row.querySelector('input[name="bus_route_price[]"]').value = '0,00';
	  busRoutesList.append(row);
	  updateBusRoutes();
	  return row;
	};
	const updateTransport = () => {
	  const enabled = Boolean(travelEnabled?.checked);
	  const details = form.querySelector('[data-mi-travel-settings-details]');
	  const priceMode = form.querySelector('[name="travel_price_mode"]');
	  if (details) {
	    details.hidden = !enabled;
	    details.querySelectorAll('input, select, textarea').forEach(input => { input.disabled = !enabled || (input.name === 'travel_price' && priceMode?.value !== 'FIXED'); });
	    const price = details.querySelector('[name="travel_price"]');
	    if (price) { price.closest('label').hidden = priceMode?.value !== 'FIXED'; price.required = enabled && priceMode?.value === 'FIXED'; }
	    const deadline = details.querySelector('[name="travel_deadline"]');
	    if (deadline) deadline.required = enabled;
	  }
	  form.querySelectorAll('[data-mi-travel-waitlist-notice]').forEach(note => { note.hidden = !enabled; });
	  const requiresTransportChoice = !enabled && !(pricing?.value === 'CALCULATED' && busEnabled?.checked);
	  if (transportNone) { transportNone.checked=requiresTransportChoice; transportNone.required=requiresTransportChoice; }
	  if (pricing?.value === 'CALCULATED' && busEnabled?.checked && !busRoutesList?.children.length) addBusRoute();
	  updateBusRoutes();
	};
	transportNone?.addEventListener('change', () => {
	  if (transportNone.checked) { if (travelEnabled) travelEnabled.checked = false; if (busEnabled) busEnabled.checked = false; }
	  updateTransport();
	});
	busEnabled?.addEventListener('change', updateTransport);
	travelEnabled?.addEventListener('change', updateTransport);
	form.querySelector('[name="travel_price_mode"]')?.addEventListener('change', updateTransport);
	updateTransport();
	form.querySelector('[data-mi-add-extra]')?.addEventListener('click',()=>{
	  const list=form.querySelector('[data-mi-extra-list]'),template=form.querySelector('[data-mi-extra-template]');
	  if(!list||!template||list.children.length>=20)return;
	  const row=template.content.firstElementChild.cloneNode(true);list.append(row);row.querySelector('input[name="extra_service_label[]"]').focus();
	});
	form.querySelector('[data-mi-extra-list]')?.addEventListener('click',event=>{event.target.closest('[data-mi-remove-extra]')?.closest('.mi-extra-service')?.remove();});
	form.querySelector('[data-mi-add-bus-route]')?.addEventListener('click', () => {
	  addBusRoute()?.querySelector('input[name="bus_route_code[]"]')?.focus();
	});
	busRoutesList?.addEventListener('click', (event) => {
	  const remove = event.target.closest('[data-mi-remove-bus-route]');
	  if (remove) { remove.closest('.mi-bus-route')?.remove(); updateTransport(); }
	});
    form.querySelectorAll('[data-mi-required]').forEach((required) => required.addEventListener('change', () => {
      const enabled = form.querySelector(`[data-mi-field="${required.dataset.miRequired}"]`);
      if (required.checked && enabled) enabled.checked = true;
    }));
    form.querySelectorAll('[data-mi-field]').forEach((enabled) => enabled.addEventListener('change', () => {
      const required = form.querySelector(`[data-mi-required="${enabled.dataset.miField}"]`);
      if (!enabled.checked && required) required.checked = false;
    }));
    const fixedFee = form.querySelector('[data-mi-fixed-price]');
    const fixedPrice = form.querySelector('[data-mi-fixed-price-input]');
    const participationFee = form.querySelector('[data-mi-participation-fee]');
    const participationPrice = form.querySelector('[data-mi-participation-price]');
    const serviceFees = [...form.querySelectorAll('.mi-service-fee')];
    const serviceIntroduction = serviceFees.length ? [serviceFees[0].previousElementSibling, serviceFees[0].previousElementSibling?.previousElementSibling] : [];
	const servicePricingNodes = [overnight?.closest('label'), rooms, ...serviceIntroduction, form.querySelector('[data-mi-accessory-enabled]')?.closest('label'), participationFee].filter(Boolean);

    const economic = form.querySelector('[data-mi-economic]');
    const payment = form.querySelector('[data-mi-payment]');
	const fullPaymentDeadline = form.querySelector('[data-mi-full-payment-deadline]');
	const depositPaymentDeadline = form.querySelector('[data-mi-deposit-payment-deadline]');
	const balancePaymentDeadline = form.querySelector('[data-mi-balance-payment-deadline]');
	const syncDeadlineField = (label, visible) => {
	  if (!label) return;
	  const field = label.querySelector('[data-mi-payment-deadline-display]');
	  const picker = label.querySelector('[data-mi-date-picker]');
	  label.hidden = !visible;
	  if (field) { field.disabled = !visible; field.required = visible; }
	  if (picker) picker.disabled = !visible;
	};
	const updatePaymentDeadlines = () => {
	  const paidEvent = !skipPayments && pricing && ['FIXED', 'CALCULATED'].includes(pricing.value);
	  const mode = paidEvent ? economic?.value : '';
	  syncDeadlineField(fullPaymentDeadline, mode === 'FULL_PAYMENT');
	  syncDeadlineField(depositPaymentDeadline, mode === 'DEPOSIT_BALANCE');
	  syncDeadlineField(balancePaymentDeadline, mode === 'DEPOSIT_BALANCE');
	  const depositDate = depositPaymentDeadline?.querySelector('[data-mi-date-picker]');
	  const balanceDate = balancePaymentDeadline?.querySelector('[data-mi-date-picker]');
	  const balanceDisplay = balancePaymentDeadline?.querySelector('[data-mi-payment-deadline-display]');
	  const startsAt = form.querySelector('[name="starts_at"]')?.value || '';
	  const opensAt = form.querySelector('[name="opens_at"]')?.value || '';
	  [[fullPaymentDeadline, mode === 'FULL_PAYMENT'], [depositPaymentDeadline, mode === 'DEPOSIT_BALANCE'], [balancePaymentDeadline, mode === 'DEPOSIT_BALANCE']].forEach(([label, visible]) => {
		const field = label?.querySelector('[data-mi-payment-deadline-display]');
		const picker = label?.querySelector('[data-mi-date-picker]');
		if (!field || !picker) return;
		let message = visible && field.value && !picker.value ? 'Inserisci una data e un’ora valide.' : '';
		if (visible && picker.value) {
			const parsed = new Date(picker.value).getTime();
			if (!Number.isFinite(parsed)) message = 'Inserisci una scadenza valida.';
			else if (startsAt && picker.value > startsAt) message = 'La scadenza deve essere uguale o precedente all’inizio dell’evento.';
			else if (opensAt && picker.value <= opensAt) message = 'La scadenza deve essere successiva all’apertura delle iscrizioni.';
		}
		field.setCustomValidity(message);
	  });
	  if (depositDate && balanceDate) {
	    const bothSet = depositDate.value && balanceDate.value;
	    const validBalance = !balanceDisplay?.value || Boolean(parseItalianDate(balanceDisplay.value));
	    const balanceDeadlineMessage = balanceDisplay?.validationMessage || '';
	    balanceDisplay?.setCustomValidity(balanceDeadlineMessage || (!validBalance ? 'Inserisci una data e un’ora valide.' : (bothSet && balanceDate.value <= depositDate.value ? 'La scadenza del saldo deve essere successiva a quella della caparra.' : '')));
	  }
	};
	[fullPaymentDeadline, depositPaymentDeadline, balancePaymentDeadline].forEach((label) => label?.querySelector('[data-mi-payment-deadline-display]')?.addEventListener('change', updatePaymentDeadlines));
	form.querySelectorAll('[name="starts_at"], [name="opens_at"]').forEach((field) => field.addEventListener('change', updatePaymentDeadlines));
	const balancePhoneSetting = form.querySelector('[data-mi-balance-phone-setting]');
	const balancePhoneCheck = form.querySelector('[name="balance_phone_check"]');
	const reopenedPaymentSetting = form.querySelector('[data-mi-reopened-payment-setting]');
	const reopenedPaymentHours = form.querySelector('[name="reopened_payment_hours"]');
	const deposit = form.querySelector('[data-mi-deposit]');
	const depositMode = form.querySelector('select[name="deposit_mode"]');
	const depositPercentage = form.querySelector('[data-mi-deposit-percentage]');
	const depositFixed = form.querySelector('[data-mi-deposit-fixed]');
	const updateDeposit = () => {
	  const fixed = depositMode?.value === 'FIXED';
	  const plan = pricing?.value !== 'ZERO' && economic?.value === 'DEPOSIT_BALANCE';
	  if (depositPercentage) depositPercentage.hidden = fixed;
	  if (depositFixed) depositFixed.hidden = !fixed;
	  const percentageInput = depositPercentage?.querySelector('input');
	  const fixedInput = depositFixed?.querySelector('input');
	  if (percentageInput) percentageInput.disabled = !plan || fixed;
	  if (fixedInput) {
	    fixedInput.disabled = !plan || !fixed; fixedInput.required = plan && fixed;
	    let value = fixedInput.value.trim().replace(/\s/g,'');
	    if (/^\d{1,3}(?:\.\d{3})+(?:,\d{1,2})?$/.test(value)) value=value.replace(/\./g,'').replace(',','.');
	    else if (!/^\d{1,3},\d{3}$/.test(value) && /^\d{1,3}(?:,\d{3})+(?:\.\d{1,2})?$/.test(value)) value=value.replace(/,/g,'');
	    else if (/^\d+(?:[.,]\d{1,2})?$/.test(value)) value=value.replace(',','.');
	    else value='';
	    const valid = value!=='' && Number(value)>=0.01 && Number(value)<=1000000;
	    fixedInput.setCustomValidity(plan && fixed && !valid ? 'Indica un importo della caparra maggiore di zero.' : '');
	  }
	};
	depositFixed?.querySelector('input')?.addEventListener('input', updateDeposit);
	const economicLabel = economic?.closest('label');
    const updateEconomic = () => {
	  const paidEvent = Boolean(pricing && ['FIXED', 'CALCULATED'].includes(pricing.value));
	  if (balancePhoneSetting) balancePhoneSetting.hidden = !paidEvent;
	  if (balancePhoneCheck) balancePhoneCheck.disabled = !paidEvent;
	  if (economicLabel) economicLabel.hidden = !paidEvent;
	  const collects = paidEvent && ['FULL_PAYMENT', 'DEPOSIT_BALANCE'].includes(economic?.value);
      if (payment) payment.hidden = !collects;
	  const showReopenedHours = collects && !skipPayments;
	  if (reopenedPaymentSetting) reopenedPaymentSetting.hidden = !showReopenedHours;
	  if (reopenedPaymentHours) reopenedPaymentHours.disabled = !showReopenedHours;
      if (deposit) deposit.hidden = economic?.value !== 'DEPOSIT_BALANCE';
	  updateDeposit();
	  updatePaymentDeadlines();
    };
	const updatePricing = () => {
	  if (!pricing) return;
	  const pricingHelp = form.querySelector('#mi-pricing-help');
	  const pricingMessages = {
	    ZERO: 'Il modulo raccoglie i dati senza calcolare importi. Scegli questa modalità se l’evento è gratuito o se quote e pagamenti si gestiscono fuori dal modulo, per esempio con un’agenzia.',
	    FIXED: 'La stessa quota si applica a ogni iscritto. Inserisci l’importo per persona; caparra e modalità di pagamento si configurano separatamente.',
	    CALCULATED: 'Il totale dipende dai servizi scelti. Se prevista, la quota di partecipazione si aggiunge per ogni iscritto; caparra e modalità di pagamento si configurano separatamente.'
	  };
	  if (pricingHelp) pricingHelp.textContent = pricingMessages[pricing.value] || 'Scegli come calcolare gli importi dell’iscrizione.';
	  if (fixedFee) fixedFee.hidden = pricing.value !== 'FIXED';
	  if (fixedPrice) { fixedPrice.disabled = pricing.value !== 'FIXED'; fixedPrice.required = pricing.value === 'FIXED'; }
	  if (participationFee) participationFee.hidden = pricing.value !== 'CALCULATED';
	  if (participationPrice) participationPrice.disabled = pricing.value !== 'CALCULATED';
	  servicePricingNodes.forEach((node) => { node.hidden = pricing.value !== 'CALCULATED'; });
	  updateOvernight();
	  serviceUpdaters.forEach((updateService) => updateService());
      const accessory = form.querySelector('[data-mi-accessory-details]');
      if (accessory) accessory.hidden = pricing.value !== 'CALCULATED' || !form.querySelector('[data-mi-accessory-enabled]')?.checked;
      form.querySelectorAll('[data-mi-service-fee]').forEach(input => { input.disabled = pricing.value !== 'CALCULATED' || !form.querySelector('[data-mi-accessory-enabled]')?.checked; });
	  updateTransport();
	  updateEconomic();
	  const freeEvent = pricing.value === 'ZERO';
	  const confirmationText = form.querySelector('[name="confirmation_email_text"]');
	  const freePlaceholders = form.querySelector('[data-mi-email-free-placeholders]');
	  const paidPlaceholders = form.querySelector('[data-mi-email-paid-placeholders]');
	  if (freeEvent && confirmationText && form.querySelector('[name="mi_confirmation_mode"]')?.value !== 'standard') {
		const cleanedText = removeFreePaymentEmailReferences(confirmationText.value);
		if (cleanedText !== confirmationText.value) confirmationText.value = cleanedText;
	  }
	  if (freePlaceholders) freePlaceholders.hidden = !freeEvent;
	  if (paidPlaceholders) paidPlaceholders.hidden = freeEvent;
	  renderConfirmationPreview();
	};
    form.querySelector('[name="mi_confirmation_mode"]')?.addEventListener('change', updatePricing);
    pricing?.addEventListener('change', () => { updatePricing(); updateDateLimits(); });
    form.querySelector('[data-mi-accessory-enabled]')?.addEventListener('change', updatePricing);
    economic?.addEventListener('change', () => { updateEconomic(); updateDateLimits(); });
	form.addEventListener('input', (event) => { if (event.target.matches('input[name="fixed_price"],input[name="participation_price"],input[name^="accommodation_price["],input[name^="service_price["],input[name="bus_route_price[]"],input[name="extra_service_price[]"]')) updateEconomic(); });
	form.addEventListener('change', (event) => { if (event.target.matches('input[name="fixed_price"],input[name="participation_price"],input[name^="accommodation_price["],input[name^="service_price["],input[name="bus_route_price[]"],input[name="extra_service_price[]"],input[name="overnight"],[data-mi-accommodation],[data-mi-service-fee]')) updateEconomic(); });
	depositMode?.addEventListener('change', updateDeposit);
    const opensAt = form.querySelector('[data-mi-opens]');
    const closesAt = form.querySelector('[data-mi-closes]');
    const startsAt = form.querySelector('[data-mi-starts]');
    const endsAt = form.querySelector('[data-mi-ends]');
    const travelDeadlineField = form.querySelector('[name="travel_deadline"]');
    const paymentDeadlineDisplayFields = [...form.querySelectorAll('[data-mi-payment-deadline-display]')];
    const originalTravelDeadlineValue = travelDeadlineField?.value ?? '';
    const dateFields = [opensAt, closesAt, startsAt, endsAt, travelDeadlineField].filter(Boolean);
    const allDateFields = [...dateFields, ...paymentDeadlineDisplayFields];
    const lateRegistrationNotice = form.querySelector('[data-mi-late-registration-notice]');
    if (lateRegistrationNotice) lateRegistrationNotice.hidden = true;
    const formatItalianDateInput = (field) => {
      const cursor = field.selectionStart ?? field.value.length;
      const digitsBeforeCursor = field.value.slice(0, cursor).replace(/\D/g, '').length;
      const digits = field.value.replace(/\D/g, '').slice(0, 12);
      const chunks = [digits.slice(0, 2), digits.slice(2, 4), digits.slice(4, 8), digits.slice(8, 10), digits.slice(10, 12)].filter(Boolean);
      let formatted = chunks.reduce((value, chunk, chunkIndex) => {
        if (!value) return chunk;
        return value + (chunkIndex === 2 ? '/' : (chunkIndex === 3 ? ' ' : (chunkIndex === 4 ? ':' : '/'))) + chunk;
      }, '');
      if (digits.length === 8 && digitsBeforeCursor === 8) formatted += ' ';
      if (field.value === formatted) { syncDatePickerFromDisplay(field); return; }
      field.value = formatted;
      let selection = 0;
      let remainingDigits = digitsBeforeCursor;
      while (selection < formatted.length && remainingDigits > 0) {
        if (/\d/.test(formatted[selection])) remainingDigits -= 1;
        selection += 1;
      }
      if (digits.length === 8 && digitsBeforeCursor >= 8) selection = formatted.length;
      field.setSelectionRange(selection, selection);
      syncDatePickerFromDisplay(field);
    };
    const enforceFourDigitYear = (field) => {
      const match = field.value.match(/^(\d{2}\/\d{2}\/)(\d{5,})(.*)$/);
      if (!match) return;
      const selection = field.selectionStart;
      field.value = `${match[1]}${match[2].slice(0, 4)}${match[3]}`;
      if (selection !== null) field.setSelectionRange(Math.min(selection - 1, field.value.length), Math.min(selection - 1, field.value.length));
    };
    const parseItalianDate = (value) => {
      const match = value.match(/^(\d{2})\/(\d{2})\/(\d{4}) (\d{2}):(\d{2})$/);
      if (!match) return null;
      const date = new Date(Number(match[3]), Number(match[2]) - 1, Number(match[1]), Number(match[4]), Number(match[5]), 0, 0);
      if (date.getFullYear() !== Number(match[3]) || date.getMonth() !== Number(match[2]) - 1 || date.getDate() !== Number(match[1]) || date.getHours() !== Number(match[4]) || date.getMinutes() !== Number(match[5])) return null;
      return date;
    };
    const parseLocalDateTime = (value) => {
      const match = value.match(/^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})$/);
      if (!match) return null;
      const date = new Date(Number(match[1]), Number(match[2]) - 1, Number(match[3]), Number(match[4]), Number(match[5]), 0, 0);
      if (date.getFullYear() !== Number(match[1]) || date.getMonth() !== Number(match[2]) - 1 || date.getDate() !== Number(match[3]) || date.getHours() !== Number(match[4]) || date.getMinutes() !== Number(match[5])) return null;
      return date;
    };
    const parseDateField = (field) => {
      if (!field?.value) return null;
      return 'datetime-local' === field.type ? parseLocalDateTime(field.value) : parseItalianDate(field.value);
    };
    const padDatePart = (value) => String(value).padStart(2, '0');
    const dateToLocalValue = (date) => String(date.getFullYear()) + '-' + padDatePart(date.getMonth() + 1) + '-' + padDatePart(date.getDate()) + 'T' + padDatePart(date.getHours()) + ':' + padDatePart(date.getMinutes());
    const dateToItalianValue = (date) => padDatePart(date.getDate()) + '/' + padDatePart(date.getMonth() + 1) + '/' + String(date.getFullYear()) + ' ' + padDatePart(date.getHours()) + ':' + padDatePart(date.getMinutes());
    const syncDatePickerFromDisplay = (field) => {
      const picker = field?.closest('.mi-wizard-date-control')?.querySelector('[data-mi-date-picker]');
      if (!picker) return;
      const date = parseItalianDate(field.value);
      picker.value = date ? dateToLocalValue(date) : '';
    };
    const datePickerControls = allDateFields.map((field) => ({
      field,
      picker: field.closest('.mi-wizard-date-control')?.querySelector('[data-mi-date-picker]'),
      button: field.closest('.mi-wizard-date-control')?.querySelector('[data-mi-date-picker-button]'),
    })).filter(({ picker, button }) => picker && button);
    datePickerControls.forEach(({ field, picker, button }) => {
      button.addEventListener('click', () => {
        syncDatePickerFromDisplay(field);
        try {
          if (typeof picker.showPicker === 'function') picker.showPicker();
          else { picker.focus(); picker.click(); }
        } catch (error) { picker.focus(); picker.click(); }
      });
      picker.addEventListener('change', () => {
        const date = picker.value ? parseLocalDateTime(picker.value) : null;
        field.value = date ? dateToItalianValue(date) : '';
        field.dispatchEvent(new Event('input', { bubbles: true }));
        field.dispatchEvent(new Event('change', { bubbles: true }));
      });
      syncDatePickerFromDisplay(field);
    });
    const validateFourDigitYear = (field) => {
      const value = field.value;
      if (!value) { field.setCustomValidity(''); return; }
      const date = parseDateField(field);
      if (!date) { field.setCustomValidity('Inserisci una data e un’ora valide.'); return; }
      const latest = new Date();
      latest.setFullYear(latest.getFullYear() + 10);
      field.setCustomValidity(date > latest ? 'La data dell’evento non può essere oltre dieci anni nel futuro.' : '');
    };
    const firstPaymentDeadline = () => {
      if (skipPayments) return null;
      if (!['FIXED', 'CALCULATED'].includes(form.querySelector('[data-mi-pricing]')?.value) || form.querySelector('[data-mi-payment]')?.hidden) return null;
      const mode = form.querySelector('[data-mi-economic]')?.value;
      const name = mode === 'DEPOSIT_BALANCE' ? 'deposit_payment_deadline_at' : (mode === 'FULL_PAYMENT' ? 'full_payment_deadline_at' : '');
      const raw = name ? form.querySelector('[name="' + name + '"]')?.value : '';
      return raw ? parseLocalDateTime(raw) : null;
    };
    const originalCloseValue = closesAt?.value ?? '';
    const originalFirstDeadline = firstPaymentDeadline()?.getTime() ?? null;
    const effectiveClosingDate = () => {
      if (closesAt?.value) return parseDateField(closesAt);
      const start = parseDateField(startsAt);
      if (!start) return null;
      start.setMinutes(start.getMinutes() - 30);
      const first = firstPaymentDeadline();
      return first && first < start && first >= new Date() ? first : start;
    };
    const effectiveClosingText = () => {
      const date = effectiveClosingDate();
      if (!date) return 'Da definire';
      const pad = value => String(value).padStart(2, '0');
      const start = parseDateField(startsAt);
      const loweredByPayment = !closesAt?.value && start && date.getTime() < start.getTime() - 30 * 60000;
      return pad(date.getDate())+'/'+pad(date.getMonth()+1)+'/'+date.getFullYear()+' '+pad(date.getHours())+':'+pad(date.getMinutes())+(closesAt?.value ? '' : (loweredByPayment ? ' (automatica: alla scadenza del pagamento)' : ' (automatica)'));
    };
    const updateDateLimits = () => {
      dateFields.forEach((field) => validateFourDigitYear(field));
      const opening = parseDateField(opensAt);
      const closing = effectiveClosingDate();
      const start = parseDateField(startsAt);
      const end = parseDateField(endsAt);
      paymentDeadlineDisplayFields.forEach((field) => {
        field.setCustomValidity(field.value && !parseItalianDate(field.value) ? 'Inserisci una data e un’ora valide.' : '');
      });
      const earliestStart = startsAt?.dataset.miMin ? parseLocalDateTime(startsAt.dataset.miMin) : null;
      const startBeforeMinimum = 'La data di inizio non può essere precedente a oggi.';
      if (start && earliestStart && start < earliestStart) startsAt.setCustomValidity(startBeforeMinimum);
      else if (startsAt?.validity.customError && startsAt.validationMessage === startBeforeMinimum) startsAt.setCustomValidity('');
      const travelDeadline=travelDeadlineField;
      const deadline=parseDateField(travelDeadline);
      if(travelDeadline && !travelDeadline.validity.customError){
        if(deadline&&deadline<=new Date()&&travelDeadline.value!==originalTravelDeadlineValue)travelDeadline.setCustomValidity('Il termine dei passaggi deve essere nel futuro.');
        else if(deadline&&start&&deadline>=start)travelDeadline.setCustomValidity('Il termine dei passaggi deve precedere l’inizio dell’evento.');
      }
      if (start && end && end < start) endsAt.setCustomValidity('La conclusione deve essere uguale o successiva all’inizio dell’evento.');
      const firstDeadline = firstPaymentDeadline();
      const legacyDatesUnchanged = (closesAt?.value ?? '') === originalCloseValue && (firstDeadline?.getTime() ?? null) === originalFirstDeadline;
      if (closesAt?.value && closing && firstDeadline && closing > firstDeadline && !legacyDatesUnchanged) closesAt.setCustomValidity('La chiusura non può essere successiva alla scadenza di pagamento.');
      else if (!closesAt?.value && firstDeadline && opening && firstDeadline <= opening) closesAt.setCustomValidity('La scadenza di pagamento cade prima dell’apertura delle iscrizioni.');
      else if (opening && closing && closing <= opening) closesAt.setCustomValidity('La chiusura deve essere successiva all’apertura delle iscrizioni.');
      if (lateRegistrationNotice) lateRegistrationNotice.hidden = !(closing && start && start < closing);
      updatePaymentDeadlines();
    };
	validateWizardRelations = updateDateLimits;
	allDateFields.forEach((field) => {
	  field.addEventListener('input', () => { formatItalianDateInput(field); enforceFourDigitYear(field); updateDateLimits(); });
	  field.addEventListener('change', updateDateLimits);
	});
	updatePricing();
    updateDateLimits();
    initialEconomicSnapshot = economicSnapshot();
    restoreWizardState();
    if (wizardRestoreRequested) {
      questions.forEach(row => row.querySelector('select').dispatchEvent(new Event('change', {bubbles:true})));
      updatePricing();
      updateDateLimits();
    }
    show();
    const url = new URL(window.location.href);
    const rejectedName = form.dataset.miWizardField || '';
    const serverEconomicReview = wizardRestoreRequested && rejectedName === 'economic_change_confirmed';
    const fieldName = serverEconomicReview ? 'pricing_mode' : rejectedName;
    const fields = [...form.elements];
    const indexed = fieldName?.match(/^(\w+)\[(\d+)\]$/);
    const rejected = wizardRestoreRequested && (fields.find(field => field.name === fieldName) || (indexed && fields.filter(field => field.name === indexed[1] + '[]')[Number(indexed[2])]));
    if (rejected) {
      url.searchParams.delete('mi_wizard_field');
      url.searchParams.delete('mi_portal_notice');
      window.history.replaceState(null, '', url.href);
      if (rejected.closest('.mi-custom-question')) rejected.closest('.mi-custom-question').hidden = false;
      const field = rejected.closest('.mi-wizard-date-control')?.querySelector('[data-mi-date-display]') || rejected;
      const step = steps.findIndex(panel => panel.contains(field));
      if (step >= 0) {
        index = step;
        show();
        field.closest('details')?.setAttribute('open', '');
        const message = document.createElement('p');
        message.id = 'mi-wizard-field-error';
        message.className = 'mi-portal-notice mi-portal-error';
        message.setAttribute('role', 'alert');
        message.textContent = form.dataset.miWizardMessage || 'Controlla questo campo.';
        (field.closest('label') || field).after(message);
        field.setAttribute('aria-invalid', 'true');
        const previous = field.getAttribute('aria-describedby');
        field.setAttribute('aria-describedby', [previous, message.id].filter(Boolean).join(' '));
        field.addEventListener('input', () => {
          field.removeAttribute('aria-invalid');
          if (previous) field.setAttribute('aria-describedby', previous); else field.removeAttribute('aria-describedby');
          message.remove();
        }, {once:true});
        field.focus();
      }
    } else if (index >= paymentStep) void goTo(index);
  }

  const portalSwitcher = document.querySelector('.mi-portal-switcher');
  if (portalSwitcher) {
    const links = [...portalSwitcher.querySelectorAll('a')];
    let switcherTouchStart = null;
    portalSwitcher.addEventListener('touchstart', (event) => {
      if (event.touches.length !== 1) return;
      switcherTouchStart = { x: event.touches[0].clientX, y: event.touches[0].clientY };
    }, { passive: true });
    portalSwitcher.addEventListener('touchend', (event) => {
      if (!switcherTouchStart || event.changedTouches.length !== 1) return;
      const deltaX = event.changedTouches[0].clientX - switcherTouchStart.x;
      const deltaY = event.changedTouches[0].clientY - switcherTouchStart.y;
      switcherTouchStart = null;
      if (Math.abs(deltaX) < 70 || Math.abs(deltaX) < Math.abs(deltaY) * 1.5) return;
      const activeIndex = links.findIndex((link) => link.classList.contains('is-active'));
      const destination = links[activeIndex + (deltaX < 0 ? 1 : -1)];
      if (destination) window.location.assign(destination.href);
    }, { passive: true });
  }

  const selectedEvent = document.querySelector('[data-mi-selected-event]');
  const eventOutputs = document.querySelector('[data-mi-event-outputs]');
	const placeEventPanel = (panel, selectedCard) => {
	  const grid = selectedCard?.closest('.mi-event-grid');
	  if (!grid || !panel) return;
	  document.querySelector('[data-mi-event-inline-panel]')?.remove();
	  panel.remove();
	  const selectedTop = selectedCard.offsetTop;
	  let lastCard = selectedCard;
	  while (lastCard.nextElementSibling?.classList.contains('mi-event-card-shell') && Math.abs(lastCard.nextElementSibling.offsetTop - selectedTop) < 2) {
		lastCard = lastCard.nextElementSibling;
	  }
	  lastCard.after(panel);
	};
	const inlineEventPanel = document.querySelector('[data-mi-event-inline-panel]');
	if (inlineEventPanel) {
	  const grid = inlineEventPanel.closest('.mi-event-grid');
	  const eventId = inlineEventPanel.dataset.miEventId;
	  const selectedCard = grid?.querySelector(`.mi-event-card[data-mi-event-id="${eventId}"]`)?.closest('.mi-event-card-shell');
	  if (grid && selectedCard) {
		placeEventPanel(inlineEventPanel, selectedCard);
	  }
	}

  const outputStatus = (control) => {
	let status = control?.nextElementSibling;
	if (!status || !status.classList.contains('mi-output-copy-status')) {
	  status = document.createElement('p');
	  status.className = 'mi-output-copy-status';
	  status.setAttribute('role', 'status');
	  status.setAttribute('aria-live', 'polite');
	  control?.after(status);
	}
	return status;
  };

	const bindCopyButtons = (root = document) => root.querySelectorAll('[data-mi-copy]').forEach((copyButton) => {
	if (copyButton.dataset.miCopyBound === '1') return;
	copyButton.dataset.miCopyBound = '1';
	copyButton.addEventListener('click', async () => {
	  if (copyButton.getAttribute('aria-busy') === 'true') return;
	  const copyControl = copyButton.closest('.mi-output-copy') || copyButton.closest('.mi-output-copy-action');
	  const copyInput = copyControl?.querySelector('input');
	  const value = copyButton.dataset.miCopy || copyInput?.value || '';
	  const status = outputStatus(copyControl);
	  copyButton.setAttribute('aria-busy', 'true');
	  copyButton.disabled = true;
	  try {
		if (!navigator.clipboard?.writeText) throw new Error('clipboard-unavailable');
		await navigator.clipboard.writeText(value);
		status.classList.remove('is-error');
		if (copyButton.dataset.miCopySuccessLabel) {
		  copyButton.textContent = copyButton.dataset.miCopySuccessLabel;
		  status.textContent = '';
		} else {
		  status.textContent = 'Copiato negli appunti.';
		}
	  } catch (error) {
		if (copyInput) { copyInput.focus(); copyInput.select(); }
		status.classList.add('is-error');
		status.textContent = 'Copia automatica non disponibile. Il testo è selezionato: usa Ctrl+C oppure il comando Copia del dispositivo.';
	  } finally {
		copyButton.removeAttribute('aria-busy');
		copyButton.disabled = false;
	  }
	});
	});
	bindCopyButtons();

	const bindShareButtons = (root = document) => root.querySelectorAll('[data-mi-share]').forEach((shareButton) => {
	if (shareButton.dataset.miShareBound === '1') return;
	shareButton.dataset.miShareBound = '1';
	shareButton.addEventListener('click', async () => {
	  if (shareButton.getAttribute('aria-busy') === 'true') return;
	  const shareControl = shareButton.closest('.mi-output-copy');
	  const shareInput = shareControl?.querySelector('input');
	  const url = shareButton.dataset.miShare || shareInput?.value || '';
	  const title = shareButton.dataset.miShareTitle || 'Iscrizione all’evento';
	  const status = outputStatus(shareControl);
	  shareButton.setAttribute('aria-busy', 'true');
	  shareButton.disabled = true;
	  try {
		if (navigator.share) {
		  await navigator.share({ title, text: `Iscriviti a ${title}`, url });
		  status.classList.remove('is-error');
		  status.textContent = 'Condivisione completata.';
		} else {
		  if (!navigator.clipboard?.writeText) throw new Error('condivisione-non-disponibile');
		  await navigator.clipboard.writeText(url);
		  status.classList.remove('is-error');
		  status.textContent = 'Le modalità di condivisione non sono disponibili su questo dispositivo. Il link è stato copiato.';
		}
	  } catch (error) {
		if (error?.name === 'AbortError') {
		  status.classList.remove('is-error');
		  status.textContent = 'Condivisione annullata.';
		} else {
		  if (shareInput) { shareInput.focus(); shareInput.select(); }
		  status.classList.add('is-error');
		  status.textContent = 'Condivisione non disponibile. Il link è selezionato e può essere copiato manualmente.';
		}
	  } finally {
		shareButton.removeAttribute('aria-busy');
		shareButton.disabled = false;
	  }
	});
	});
	bindShareButtons();

	const bindProgressForms = (root = document) => root.querySelectorAll('form').forEach((actionForm) => {
	if (actionForm.dataset.miProgressBound === '1') return;
	const action = actionForm.querySelector('input[name="mi_portal_action"]')?.value;
	if (!['create_event', 'publish_event_portal', 'prepare_event_outputs'].includes(action)) return;
	actionForm.dataset.miProgressBound = '1';
	actionForm.addEventListener('submit', (event) => {
	  if (event.defaultPrevented || !actionForm.checkValidity()) return;
	  const button = event.submitter || actionForm.querySelector('button[type="submit"]');
	  if (button) {
		button.disabled = true;
		if (action !== 'create_event') button.textContent = 'Attendere, prego…';
	  }
	  actionForm.setAttribute('aria-busy', 'true');
	  let progress = actionForm.querySelector('.mi-action-progress');
	  if (!progress) {
		progress = document.createElement('span');
		progress.className = 'mi-action-progress';
		progress.setAttribute('role', 'status');
		progress.setAttribute('aria-live', 'polite');
		actionForm.append(progress);
	  }
	  progress.hidden = false;
	  if (!progress.textContent.trim()) {
		progress.textContent = action === 'publish_event_portal'
		  ? 'Sto creando il foglio Google e pubblicando l’evento.'
		  : 'Salvataggio in corso…';
	  }
	});
	});
	bindProgressForms();

	const quickEventFormSnapshot = (form) => new URLSearchParams(new FormData(form)).toString();
	const bindQuickEventForms = (root = document) => root.querySelectorAll('[data-mi-event-quick-form]').forEach((quickForm) => {
		if (quickForm.dataset.miQuickFormBound === '1') return;
		const submit = quickForm.querySelector('[data-mi-event-quick-submit]');
		if (!submit) return;
		quickForm.dataset.miQuickFormBound = '1';
		const initialSnapshot = quickEventFormSnapshot(quickForm);
		const lateRegistrationNotice = quickForm.querySelector('[data-mi-late-registration-notice]');
		const startsAt = quickForm.querySelector('[name="starts_at"]');
		const closesAt = quickForm.querySelector('[name="closes_at"]');
		const endsAt = quickForm.querySelector('[name="ends_at"]');
		const initialCloseValue = closesAt?.value ?? '';
		const updateLateRegistrationNotice = () => {
			if (endsAt) endsAt.setCustomValidity(endsAt.value && startsAt?.value && new Date(endsAt.value) < new Date(startsAt.value) ? 'La conclusione deve essere uguale o successiva all’inizio dell’evento.' : '');
			const deadline = quickForm.dataset.miFirstDeadline ? new Date(quickForm.dataset.miFirstDeadline) : null;
			const close = closesAt?.value ? new Date(closesAt.value) : null;
			const changedManualClose = Boolean(close && closesAt.value !== initialCloseValue);
			if (closesAt) closesAt.setCustomValidity(changedManualClose && deadline && !Number.isNaN(deadline.getTime()) && close > deadline ? 'La chiusura non può essere successiva alla scadenza di pagamento.' : '');
			const start = startsAt?.value ? new Date(startsAt.value) : null;
			let effectiveClose = close;
			if (!effectiveClose && start) {
				effectiveClose = new Date(start);
				effectiveClose.setMinutes(effectiveClose.getMinutes() - 30);
				if (deadline && !Number.isNaN(deadline.getTime()) && deadline < effectiveClose && deadline >= new Date()) effectiveClose = deadline;
			}
			if (lateRegistrationNotice) lateRegistrationNotice.hidden = !(effectiveClose && start && effectiveClose > start);
		};
		const updateSubmitVisibility = () => {
			submit.hidden = quickEventFormSnapshot(quickForm) === initialSnapshot;
		};
		quickForm.addEventListener('input', updateSubmitVisibility);
		quickForm.addEventListener('change', updateSubmitVisibility);
		quickForm.addEventListener('input', updateLateRegistrationNotice);
		quickForm.addEventListener('change', updateLateRegistrationNotice);
		updateLateRegistrationNotice();
		updateSubmitVisibility();
	});
	bindQuickEventForms();

	const descriptionField = document.querySelector('.mi-event-wizard textarea[name="description"]');
	if (descriptionField) {
	  const applyDescriptionBold = () => {
		const value = descriptionField.value;
		const start = descriptionField.selectionStart;
		const end = descriptionField.selectionEnd;
		const before = value.slice(0, start);
		const selected = value.slice(start, end);
		const after = value.slice(end);
		let nextValue; let selectionStart; let selectionEnd;
		if (start === end) {
		  nextValue = before + '****' + after;
		  selectionStart = selectionEnd = start + 2;
		} else if (before.endsWith('**') && after.startsWith('**')) {
		  nextValue = before.slice(0, -2) + selected + after.slice(2);
		  selectionStart = start - 2; selectionEnd = end - 2;
		} else if (selected.startsWith('**') && selected.endsWith('**')) {
		  nextValue = before + selected.slice(2, -2) + after;
		  selectionStart = start; selectionEnd = end - 4;
		} else {
		  nextValue = before + '**' + selected + '**' + after;
		  selectionStart = start + 2; selectionEnd = end + 2;
		}
		if (nextValue.length > descriptionField.maxLength) {
		  const caption = descriptionField.closest('.mi-wizard-step')?.querySelector('.mi-description-format small');
		  if (caption) { const original = caption.textContent; caption.textContent = 'Non c’è spazio sufficiente per aggiungere il grassetto.'; window.setTimeout(() => { caption.textContent = original; }, 1800); }
		  return;
		}
		descriptionField.value = nextValue;
		descriptionField.focus();
		descriptionField.setSelectionRange(selectionStart, selectionEnd);
		descriptionField.dispatchEvent(new Event('input', { bubbles: true }));
	  };
	  document.querySelectorAll('.mi-event-wizard [data-mi-description-bold]').forEach((button) => button.addEventListener('click', applyDescriptionBold));
	  descriptionField.addEventListener('keydown', (event) => {
		if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'b') { event.preventDefault(); applyDescriptionBold(); }
	  });
	}

	document.addEventListener('click', (event) => {
	  const opener = event.target.closest('[data-mi-cancel-dialog-open]');
	  if (opener) {
		const dialog = document.getElementById(opener.dataset.miCancelDialogOpen);
		if (dialog?.showModal) dialog.showModal();
		return;
	  }
	  const closer = event.target.closest('[data-mi-cancel-dialog-close]');
	  if (closer) closer.closest('dialog')?.close();
	});

  document.querySelectorAll('textarea[data-mi-max-lines]').forEach((field) => {
	const maximum = Math.max(1, Number(field.dataset.miMaxLines) || 6);
	field.addEventListener('input', () => {
	  const lines = field.value.split(/\r?\n/);
	  field.setCustomValidity(lines.length > maximum ? 'Puoi inserire al massimo ' + maximum + ' righe.' : '');
	});
  });

  if (eventOutputs) {
	const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
	window.requestAnimationFrame(() => {
	  eventOutputs.scrollIntoView({ behavior: reducedMotion ? 'auto' : 'smooth', block: 'start' });
	  eventOutputs.focus({ preventScroll: true });
	});
  } else if (selectedEvent) {
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    window.requestAnimationFrame(() => selectedEvent.scrollIntoView({ behavior: reducedMotion ? 'auto' : 'smooth', block: 'start' }));
  }

  document.querySelectorAll('.mi-registrations-toolbar select[data-mi-auto-submit]').forEach((filter) => {
    filter.addEventListener('change', () => {
      const toolbar = filter.closest('form');
      if (!toolbar) return;
	  if (toolbar.dataset.miSubmitting === '1') return;
	  toolbar.dataset.miSubmitting = '1';
      window.MIFormSubmit(toolbar);
    });
  });

  document.querySelectorAll('.mi-event-card-menu').forEach((menu) => {
	menu.addEventListener('toggle', () => {
	  if (!menu.open) return;
	  document.querySelectorAll('.mi-event-card-menu[open]').forEach((other) => {
		if (other !== menu) other.open = false;
	  });
	});
  });

  document.querySelectorAll('[data-mi-operator-form]').forEach((operatorForm) => {
	const role = operatorForm.querySelector('select[name="operator_role"]');
	const groups = operatorForm.querySelector('[data-mi-operator-groups]');
	const events = operatorForm.querySelector('[data-mi-operator-events]');
	if (!role || !groups || !events) return;
	const updateOperatorScope = () => {
	  const usesGroups = role.value === 'mi_group_manager';
	  const usesEvents = role.value === 'mi_assigned_event_manager';
	  groups.hidden = !usesGroups;
	  events.hidden = !usesEvents;
	  groups.querySelectorAll('input[name="operator_groups[]"]').forEach((field) => { field.disabled = !usesGroups; });
	  events.querySelectorAll('input[name="operator_events[]"]').forEach((field) => { field.disabled = !usesEvents; });
	};
	role.addEventListener('change', updateOperatorScope);
	updateOperatorScope();
  });

	const eventLinks = [...document.querySelectorAll('[data-mi-event-open]')];
	if (eventLinks.length) {
	  const eventPanelCache = miPanelCache(async (href, signal) => {
		const response = await fetch(href, { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' }, signal });
		if (!response.ok) throw new Error('event_panel_unavailable');
		const panel = new DOMParser().parseFromString(await response.text(), 'text/html').querySelector('[data-mi-event-inline-panel]');
		if (!panel) throw new Error('event_panel_missing');
		return panel;
	  });

  bindPanelInvalidation(eventPanelCache);
  const listUrl = new URL(window.location.href);
	  listUrl.searchParams.set('mi_portal_event', '0');
	  listUrl.searchParams.delete('mi_portal_event_panel');
	  let eventNavigationId = 0;
	  const fetchEventPanel = (link, prefetch = false) => {
		const eventId = link.dataset.miEventId;
		const endpoint = new URL(link.href);
		endpoint.searchParams.set('mi_portal_event', eventId);
		endpoint.searchParams.set('mi_portal_event_panel', '1');
		return eventPanelCache.get(endpoint.href, prefetch);
	  };
	  const clearEventSelection = () => {
		document.querySelector('[data-mi-event-inline-panel]')?.remove();
		eventLinks.forEach((candidate) => {
		  candidate.closest('.mi-event-card-shell')?.classList.remove('is-selected');
		  candidate.setAttribute('aria-expanded', 'false');
		  candidate.removeAttribute('aria-controls');
		  candidate.removeAttribute('aria-busy');
		});
	  };
	  const showEventPanel = async (link, historyMode = 'push') => {
		const shell = link.closest('.mi-event-card-shell');
		const eventId = link.dataset.miEventId;
		const currentPanel = document.querySelector(`[data-mi-event-inline-panel][data-mi-event-id="${eventId}"]`);
		if (currentPanel && shell?.classList.contains('is-selected')) {
		  if ('none' === historyMode) return;
		  eventNavigationId++;
		  clearEventSelection();
		  if ('none' !== historyMode) window.history.pushState({}, '', listUrl);
		  link.focus();
		  return;
		}
		const navigationId = ++eventNavigationId;
		clearEventSelection();
		shell?.classList.add('is-selected');
		link.setAttribute('aria-expanded', 'true');
		link.setAttribute('aria-controls', `mi-event-inline-panel-${eventId}`);
		link.setAttribute('aria-busy', 'true');
		const loading = document.createElement('div');
		loading.className = 'mi-event-inline-panel mi-event-inline-panel--loading';
		loading.dataset.miEventInlinePanel = '';
		loading.dataset.miEventId = eventId;
		loading.setAttribute('role', 'status');
		const spinner = document.createElement('span');
		spinner.setAttribute('aria-hidden', 'true');
		const message = document.createElement('strong');
		message.textContent = 'Apro la scheda dell’evento…';
		loading.append(spinner, message);
		placeEventPanel(loading, shell);
		try {
		  const cachedPanel = await fetchEventPanel(link);
		  if (navigationId !== eventNavigationId) return;
		  const panel = cachedPanel.cloneNode(true);
		  bindQuickEventForms(panel);
		  placeEventPanel(panel, shell);
		  bindCopyButtons(panel);
		  bindShareButtons(panel);
		  bindProgressForms(panel);
		  link.removeAttribute('aria-busy');
		  const selectedUrl = new URL(link.href);
		  selectedUrl.searchParams.set('mi_portal_event', eventId);
		  if ('push' === historyMode) window.history.pushState({}, '', selectedUrl);
		  if ('replace' === historyMode) window.history.replaceState({}, '', selectedUrl);
		  panel.querySelector('[data-mi-selected-event]')?.focus({ preventScroll: true });
		  panel.scrollIntoView({ behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth', block: 'nearest' });
		} catch (error) {
		  if (navigationId !== eventNavigationId) return;
		  window.location.assign(link.href);
		}
	  };
	  eventLinks.forEach((link) => {
		bindPanelIntent(link, () => fetchEventPanel(link, true));
		link.addEventListener('click', (event) => {
		  if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
		  event.preventDefault();
		  showEventPanel(link);
		});
	  });
	  document.addEventListener('click', (event) => {
		const backLink = event.target.closest('.mi-event-management__back');
		if (!backLink || !backLink.closest('[data-mi-event-inline-panel]')) return;
		event.preventDefault();
		const selectedLink = document.querySelector('.mi-event-card-shell.is-selected [data-mi-event-open]');
		eventNavigationId++;
		clearEventSelection();
		window.history.pushState({}, '', listUrl);
		selectedLink?.focus();
	  });
	  window.addEventListener('popstate', () => {
		const eventId = new URL(window.location.href).searchParams.get('mi_portal_event');
		const target = eventLinks.find((link) => link.dataset.miEventId === eventId);
		if (target) showEventPanel(target, 'none');
		else { eventNavigationId++; clearEventSelection(); }
	  });
	}

  const bookingLinks = [...document.querySelectorAll('[data-mi-portal-booking-open]')]
    .filter((link, index, links) => links.findIndex((candidate) => candidate.href === link.href) === index);
  const inlineDetail = document.getElementById('mi-portal-booking-detail');
  if (!bookingLinks.length && !inlineDetail) return;

  const listUrl = new URL(window.location.href);
  listUrl.searchParams.delete('mi_portal_booking');
  const modal = document.createElement('div');
  modal.className = 'mi-portal-modal';
  modal.dataset.miPortalScope = 'reserved';
  modal.hidden = true;
  function modalPart(tag, name, attributes = {}) {
    const node = document.createElement(tag);
    node.className = 'mi-portal-modal__' + name;
    for (const [key, value] of Object.entries(attributes)) node.setAttribute(key, value);
    return node;
  }
  function modalButton(name, action, label, symbol) {
    const button = modalPart('button', name, { type: 'button', [action]: '', 'aria-label': label });
    button.textContent = symbol;
    return button;
  }
  const backdrop = modalPart('div', 'backdrop', { 'data-mi-portal-booking-close': '' });
  const dialog = modalPart('section', 'dialog', {
    role: 'dialog', 'aria-modal': 'true', 'aria-label': 'Scheda iscrizione'
  });
  const toolbar = modalPart('div', 'toolbar');
  const previousButton = modalButton('nav mi-portal-modal__nav--previous', 'data-mi-portal-booking-previous', 'Scheda precedente', '◀');
  const nextButton = modalButton('nav mi-portal-modal__nav--next', 'data-mi-portal-booking-next', 'Scheda successiva', '▶');
  for (const button of [previousButton, nextButton]) button.title = button.getAttribute('aria-label');
  const closeButton = modalButton('close', 'data-mi-portal-booking-close', 'Chiudi la scheda', '×');
  const content = modalPart('div', 'content', { 'aria-live': 'polite' });
  toolbar.append(previousButton, nextButton, closeButton);
  dialog.append(toolbar, content);
  modal.append(backdrop, dialog);
  document.body.append(modal);
  let previousFocus = null;
  let bookingNavigationId = 0;
  let activeBookingIndex = -1;
  const detailCache = miPanelCache(async (href, signal) => {
    const response = await fetch(href, { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' }, signal });
    if (!response.ok) throw new Error('detail_unavailable');
    const detail = parseDetail(await response.text());
    if (!detail) throw new Error('detail_missing');
    return detail;
  });

  bindPanelInvalidation(detailCache);

  const parseDetail = (html) => new DOMParser().parseFromString(html, 'text/html').getElementById('mi-portal-booking-detail');

  const updateNavigation = () => {
    previousButton.disabled = activeBookingIndex <= 0;
    nextButton.disabled = activeBookingIndex < 0 || activeBookingIndex >= bookingLinks.length - 1;
  };
  const showBooking = (detail, url = '', historyMode = '') => {
    content.replaceChildren(detail);
    modal.hidden = false;
    content.scrollTop = 0;
    document.body.classList.add('mi-portal-modal-open');
    closeButton.focus();
    updateNavigation();
    if ('push' === historyMode && url) window.history.pushState({}, '', url);
    if ('replace' === historyMode && url) window.history.replaceState({}, '', url);
  };
  const canNavigateBooking = () => [...content.querySelectorAll('[data-mi-management]')].every(root => root.dispatchEvent(new CustomEvent('mi:before-booking-navigation', {cancelable:true})));
  const closeBooking = (replaceHistory = true) => {
    if (modal.hidden) return;
    if (!canNavigateBooking()) {
      if (!replaceHistory && bookingLinks[activeBookingIndex]) window.history.pushState({}, '', bookingLinks[activeBookingIndex].href);
      return;
    }
    bookingNavigationId++;
    modal.hidden = true;
    content.replaceChildren();
    document.body.classList.remove('mi-portal-modal-open');
    if (replaceHistory) window.history.replaceState({}, '', listUrl);
    previousFocus?.focus();
  };
  const openBooking = async (link, historyMode = 'push') => {
	if (!canNavigateBooking()) return;
	const navigationId = ++bookingNavigationId;
	previousFocus = link;
	activeBookingIndex = bookingLinks.indexOf(link);
	updateNavigation();
	const cachedDetail = detailCache.peek(link.href);
	if (cachedDetail) {
	  showBooking(cachedDetail.cloneNode(true), link.href, historyMode);
	  return;
	}
	modal.hidden = false;
    document.body.classList.add('mi-portal-modal-open');
    const placeholder = modalPart('p', 'loading');
    placeholder.textContent = 'Apertura dell’iscrizione…';
    content.replaceChildren(placeholder);
    closeButton.focus();
    try {
      const detail = await detailCache.get(link.href);
      if (navigationId !== bookingNavigationId) return;
	  showBooking(detail.cloneNode(true), link.href, historyMode);
    } catch (error) {
      if (navigationId !== bookingNavigationId) return;
      window.location.assign(link.href);
    }
  };

  bookingLinks.forEach((link) => {
    bindPanelIntent(link, () => detailCache.get(link.href, true));
    link.addEventListener('click', (event) => {
    if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    openBooking(link);
    });
  });
  const moveBooking = (offset) => {
    const targetIndex = activeBookingIndex + offset;
    if (targetIndex < 0 || targetIndex >= bookingLinks.length) return;
    openBooking(bookingLinks[targetIndex], 'replace');
  };
  previousButton.addEventListener('click', () => moveBooking(-1));
  nextButton.addEventListener('click', () => moveBooking(1));
  modal.addEventListener('click', (event) => {
    if (event.target.closest('[data-mi-portal-booking-close]')) closeBooking();
  });
  document.addEventListener('keydown', (event) => {
    if (event.defaultPrevented || document.querySelector('dialog[open]')) return;
    if ('Escape' === event.key && !modal.hidden) closeBooking();
    const editing = event.target.closest('input, textarea, select, [contenteditable="true"]');
    if (!modal.hidden && !editing && 'ArrowLeft' === event.key) { event.preventDefault(); moveBooking(-1); }
    if (!modal.hidden && !editing && 'ArrowRight' === event.key) { event.preventDefault(); moveBooking(1); }
    if ('Tab' !== event.key || modal.hidden) return;
    const focusable = [...modal.querySelectorAll('a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])')]
      .filter((element) => !element.hidden && null !== element.offsetParent);
    if (!focusable.length) {
      event.preventDefault();
      closeButton.focus();
      return;
    }
    const first = focusable[0];
    const last = focusable[focusable.length - 1];
    if (event.shiftKey && document.activeElement === first) {
      event.preventDefault();
      last.focus();
    } else if (!event.shiftKey && document.activeElement === last) {
      event.preventDefault();
      first.focus();
    }
  });
  window.addEventListener('popstate', () => closeBooking(false));

  if (inlineDetail) {
    inlineDetail.remove();
    activeBookingIndex = bookingLinks.findIndex((link) => new URL(link.href).searchParams.get('mi_portal_booking') === new URL(window.location.href).searchParams.get('mi_portal_booking'));
    showBooking(inlineDetail);
  }
});

// Conserva la scelta esplicita di eliminazione e impedisce invii ripetuti.
// Mantiene una sola richiesta attiva; un nuovo tentativo richiede una scelta dell'operatore.
function miSetupDeletion(form) {
  if (!form || !form.dataset.miDeleteAjax) return;
  const button=form.querySelector('button[type="submit"]');
  if (!button) return;
  const status=document.createElement('p');status.setAttribute('role','status');status.setAttribute('aria-live','polite');form.after(status);
  let busy=false,timer=null;
  const run=async()=>{
    if(busy)return;
    clearTimeout(timer);busy=true;
    const body=new FormData(form);
    form.setAttribute('aria-busy','true');button.disabled=true;button.textContent='Eliminazione in corso…';
    status.textContent='Pulizia in corso. Attendo la risposta del server…';
    try {
      const response=await fetch(form.dataset.miDeleteAjax,{method:'POST',body,credentials:'same-origin'});
      const result=await response.json().catch(()=>null);
      if(globalThis.miPortalSession?.(response,result)){status.textContent='Sessione scaduta. Riapri il portale per verificare lo stato dell’eliminazione.';return;}
      if(!response.ok||!result)throw new Error('Risposta del server non disponibile.');
      if(!result.success)throw new Error(result.data?.message||'Eliminazione non completata.');
      if(result.data.complete){status.textContent='Eliminazione completata.';location.assign(result.data.url);return;}
      status.textContent=result.data.message;
      timer=setTimeout(run,2000);
    } catch(error) {
      status.textContent=error.message+' Premi Riprendi per verificare e continuare: il lavoro già eseguito sarà conservato.';
    } finally {
      busy=false;form.removeAttribute('aria-busy');button.disabled=false;button.textContent='Riprendi eliminazione';
    }
  };
  form.addEventListener('submit',event=>{event.preventDefault();run();});
  if(form.hasAttribute('data-mi-delete-continue'))timer=setTimeout(run,2000);
}
miSetupDeletion(document.querySelector('[data-mi-delete-form]'));
// La selezione dell'evento aggiorna la navigazione e resta coerente con l'URL corrente.
document.addEventListener('click', event => {
  const link=event.target.closest('.mi-portal-switcher a');if(!link)return;
  const destination=new URL(link.href),current=new URL(location.href);
  if(!['management','registrations','payments'].includes(destination.searchParams.get('mi_portal_view')))return;
  const selected=current.searchParams.get('mi_portal_event')??document.querySelector('.mi-event-card-shell.is-selected [data-mi-event-id]')?.dataset.miEventId;
  if(selected!==undefined&&selected!==null)destination.searchParams.set('mi_portal_event',selected);
  else destination.searchParams.delete('mi_portal_event');
  destination.searchParams.set('mi_portal_period',current.searchParams.get('mi_portal_period')||(current.searchParams.get('mi_portal_history')==='1'?'past':'current'));
  link.href=destination.href;
},true);

// Configurazione strutturata: il wizard salva soltanto gli override scelti.
if(window.miEmailAppearance){const form=document.querySelector('.mi-event-wizard'),before=form&&form.querySelector('.mi-confirmation-email');if(before){const data=window.miEmailAppearance,style=data.style||{},resolved=data.resolved||{},hasIdentity=['identity_name','identity_detail','contact_email','signature'].some(key=>style[key]),hasColors=['primary_color','secondary_color'].some(key=>style[key]);const esc=value=>String(value||'').replace(/[&<>"']/g,char=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[char]));const panel=document.createElement('details');panel.className='mi-email-appearance';panel.innerHTML='<summary>Aspetto email</summary><input type="hidden" name="event_email_style_present" value="1"><p><strong>Usa lo stile ereditato</strong> · '+esc(data.groupName?'Gruppo: '+data.groupName:'Default parrocchia')+'</p><p class="mi-portal-muted">'+(data.eventImage?'Banner email: immagine dell’evento.':'Banner email: gruppo/default.')+' Attiva solo le proprietà da sovrascrivere.</p><label class="mi-check"><input type="checkbox" name="event_email_identity_enabled" value="1" '+(hasIdentity?'checked':'')+'> Personalizza identità e firma</label><div class="mi-wizard-grid"><label>Nome visualizzato<input name="event_email_identity_name" maxlength="120" value="'+esc(style.identity_name)+'"></label><label>Dettaglio<input name="event_email_identity_detail" maxlength="180" value="'+esc(style.identity_detail)+'"></label><label>Email di contatto<input type="email" name="event_email_contact" value="'+esc(style.contact_email)+'"></label><label>Firma<input name="event_email_signature" maxlength="240" value="'+esc(style.signature)+'"></label></div><label class="mi-check"><input type="checkbox" name="event_email_colors_enabled" value="1" '+(hasColors?'checked':'')+'> Personalizza colori</label><div class="mi-wizard-grid"><label>Colore principale<input type="color" name="event_email_primary_color" value="'+esc(style.primary_color||resolved.primary_color||'#151b38')+'"></label><label>Colore CTA<input type="color" name="event_email_secondary_color" value="'+esc(style.secondary_color||resolved.secondary_color||'#337ab7')+'"></label></div><label class="mi-check"><input type="checkbox" name="event_email_banner_enabled" value="1" '+(style.banner_url?'checked':'')+'> Sostituisci solo il banner</label><label>URL HTTPS del banner<input type="url" name="event_email_banner_url" value="'+esc(style.banner_url)+'" placeholder="https://…"></label>';before.before(panel);}}

(function () {
  function setupCommunicationFormatting() {
    document.querySelectorAll('.mi-portal-communications textarea[name="message"]').forEach(function (field) {
      if (field.dataset.formattingReady) return;
      field.dataset.formattingReady = '1';
      var toolbar = document.createElement('div');
      toolbar.setAttribute('role', 'group');
      toolbar.setAttribute('aria-label', 'Formattazione messaggio');
      [['Grassetto', '**'], ['Corsivo', '*'], ['Elenco', '- ']].forEach(function (format) {
        var button = document.createElement('button');
        button.type = 'button'; button.className = 'mi-secondary'; button.textContent = format[0];
        button.addEventListener('click', function () {
          var start = field.selectionStart, end = field.selectionEnd;
          var selected = field.value.slice(start, end) || 'testo';
          var replacement = format[1] === '- ' ? selected.split('\n').map(function (line) { return '- ' + line; }).join('\n') : format[1] + selected + format[1];
          if (field.value.length - (end - start) + replacement.length > field.maxLength) return;
          field.setRangeText(replacement, start, end, 'select'); field.focus();
          field.dispatchEvent(new Event('input', { bubbles: true }));
        });
        toolbar.appendChild(button);
      });
      field.parentNode.insertBefore(toolbar, field);
    });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', setupCommunicationFormatting);
  else setupCommunicationFormatting();
}());

// Il report presenze disattivato non blocca le modifiche indipendenti ai gruppi.
document.querySelectorAll('[name="mi_annual_attendance_report"]').forEach(toggle=>{
 const fields=toggle.form?.querySelectorAll('[data-mi-attendance-period] input')||[];
 const update=()=>fields.forEach(field=>{field.disabled=!toggle.checked;field.required=toggle.checked;});
 toggle.addEventListener('change',update);update();
});

// Il generatore QR amministrativo arriva solo quando viene aperta una scheda
// che contiene il controllo, anche se quella scheda è stata caricata via AJAX.
(() => {
  let loadPromise = null;
  const loadScript = (source) => new Promise((resolve, reject) => {
    if (!source) { reject(new Error('Sorgente QR non disponibile.')); return; }
    const script = document.createElement('script');
    script.src = source;
    script.async = true;
    script.addEventListener('load', resolve, { once: true });
    script.addEventListener('error', () => reject(new Error('Caricamento QR non riuscito.')), { once: true });
    document.head.append(script);
  });
  const scan = () => {
    const root = document.querySelector('[data-mi-event-qr]');
    if (!root || loadPromise) return;
    loadPromise = (async () => {
      if (typeof globalThis.qrcode !== 'function') await loadScript(root.dataset.miQrGeneratorSrc || '');
      await loadScript(root.dataset.miEventQrSrc || '');
    })().catch((error) => {
      loadPromise = null;
      const status = root.querySelector('[data-mi-qr-status]');
      const button = root.querySelector('[data-mi-qr-download]');
      if (status) status.textContent = error instanceof Error ? error.message : 'Il controllo QR non è disponibile.';
      if (button) {
        button.disabled = false;
        button.textContent = 'Riprova a caricare il QR';
        button.addEventListener('click', () => {
          loadPromise = null;
          button.disabled = true;
          button.textContent = 'Caricamento QR…';
          scan();
        }, { once: true });
      }
    });
  };
  const observer = new MutationObserver(records => {
    if (loadPromise) return;
    for (const record of records) for (const node of record.addedNodes) {
      if (node.nodeType === 1 && node.isConnected &&
          (node.matches('[data-mi-event-qr]') || node.querySelector('[data-mi-event-qr]'))) return scan();
    }
  });
  if (document.body) observer.observe(document.body, { childList: true, subtree: true });
  scan();
})();

// I 403 per permessi mancanti restano distinti dai controlli WordPress scaduti.
function miPortalSession(response, result) {
  const expired = ((response.status === 401 || response.status === 403) && result?.data?.code === 'mi_session_expired')
    || (response.status === 403 && result === -1);
  if (!expired) return false;
  if (document.querySelector('[data-mi-session-expired]')) return true;
  const notice = document.createElement('aside');
  notice.className = 'mi-session-expired';
  notice.dataset.miSessionExpired = '1';
  notice.setAttribute('aria-label', 'Sessione scaduta');
  const message = document.createElement('p');
  message.setAttribute('role', 'alert');
  const open = document.createElement('a');
  open.href = location.href;
  open.target = '_blank';
  open.rel = 'noopener noreferrer';
  open.textContent = 'Apri in una nuova scheda';
  const reload = document.createElement('button');
  reload.type = 'button';
  reload.textContent = 'Ricarica il portale';
  reload.addEventListener('click', async () => {
    if (await window.MIDialog.confirm('Ricaricando la pagina perderai le modifiche non salvate. Continuare?')) {
      const url = new URL(location.href);
      url.hash = '';
      location.assign(url.href);
    }
  });
  const close = document.createElement('button');
  close.type = 'button';
  close.textContent = 'Chiudi';
  close.addEventListener('click', () => notice.remove());
  notice.append(message, open, reload, close);
  document.body.append(notice);
  message.textContent = 'Sessione scaduta. Riapri il portale per continuare. Per conservare le modifiche in questa pagina usa una nuova scheda. Se un pagamento è senza conferma, controlla lo storico prima di riprovare.';
  return true;
}
