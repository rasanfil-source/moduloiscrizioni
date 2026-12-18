(function () {
  'use strict';

  let qrGeneratorPromise = null;
  let fieldErrorSequence = 0;

  document.querySelectorAll('.mi-registration[data-mi-config]').forEach((root) => {
    const core = globalThis.MIRegistrationCore;
    if (!core) throw new Error('Modulo iscrizioni: funzioni di base non disponibili.');
    const config = JSON.parse(root.dataset.miConfig || '{}');
    const form = root.querySelector('.mi-registration__form');
    if (!form) return;
    // Misura il tempo dalla reale inizializzazione nel browser. Il timestamp
    // inserito nell'HTML può diventare vecchio se una cache serve la pagina.

    const participantsRoot = root.querySelector('[data-mi-participants]');
    const errorBox = root.querySelector('[data-mi-error]');
    const successBox = root.querySelector('[data-mi-success]');
    const submitButton = root.querySelector('[data-mi-standard-submit]');
	const payNowButton = root.querySelector('[data-mi-pay-choice="PAY_NOW"]');
	const payLaterButton = root.querySelector('[data-mi-pay-choice="PAY_LATER"]');
	const payLaterGroup = root.querySelector('[data-mi-pay-later-group]');
	const payLaterNote = root.querySelector('[data-mi-pay-later-note]');
	const submissionButtons = [payLaterButton, payNowButton, submitButton].filter(Boolean);
    const activeSubmitButton = () => submissionButtons.find((button) => !button.hidden) || submitButton;
    const paymentInstructions = root.querySelector('[data-mi-payment-instructions]');
	const buyerFirstName = form.elements.namedItem('buyerFirstName');
	const buyerLastName = form.elements.namedItem('buyerLastName');
	const buyerEmail = form.elements.namedItem('buyerEmail');
	const buyerPhone = form.elements.namedItem('buyerPhone');
	const steps = Array.from(root.querySelectorAll('[data-mi-step]'));
	const nextButton = root.querySelector('[data-mi-next]');
	const backButton = root.querySelector('[data-mi-back]');
	const stickySummary = root.querySelector('[data-mi-sticky-summary]');
	const capacityNotice = document.createElement('section');
	capacityNotice.className = 'mi-registration__capacity-choice';
	capacityNotice.dataset.miCapacityChoice = '';capacityNotice.hidden = true;capacityNotice.tabIndex = -1;
	const capacityMessage = document.createElement('p');capacityMessage.setAttribute('role','status');
	const capacityDetails = document.createElement('p');
	const reduceSelection = document.createElement('button');reduceSelection.type = 'button';reduceSelection.dataset.miReduceSelection = '';
	const waitlistLabel = document.createElement('label');waitlistLabel.className = 'mi-registration__consent';
	const waitlistChoice = document.createElement('input');waitlistChoice.type = 'checkbox';waitlistChoice.dataset.miWaitlistChoice = '';
	const waitlistText = document.createElement('span');
	waitlistLabel.append(waitlistChoice,waitlistText);
	capacityNotice.append(capacityMessage,capacityDetails,reduceSelection,waitlistLabel);steps[0].append(capacityNotice);
	let capacitySelectionKey = '';
	const selectionCapacity = () => core.selectionCapacity(config.event,ticketSelection());
	const isWaitlistSelection = () => { const capacity = selectionCapacity();return Boolean(capacity && !capacity.fits); };
	function updateCapacityChoice() {
	  const key = JSON.stringify(ticketSelection());
	  if (key !== capacitySelectionKey) waitlistChoice.checked = false;
	  capacitySelectionKey = key;
	  const capacity = selectionCapacity();
	  const remainingLabel = root.querySelector('[data-mi-remaining]');
	  if (remainingLabel) {
	    const remaining = Number(config.event.availability?.remaining);
	    if (Number.isFinite(remaining)) {
	      remainingLabel.textContent = remaining === 0 ? 'Posti ordinari esauriti'
	        : remaining === 1 ? 'Rimane 1 posto'
	        : remaining <= 5 ? 'Rimangono ' + remaining + ' posti' : remaining + ' posti ancora disponibili';
	    }
	  }
	  const needsChoice = Boolean(capacity?.quantity && !capacity.fits);
	  capacityNotice.hidden = !needsChoice;
	  waitlistChoice.disabled = !needsChoice || !capacity.canWait;
	  waitlistChoice.required = !waitlistChoice.disabled;
	  if (waitlistChoice.disabled) waitlistChoice.checked = false;
	  if (needsChoice) {
	    capacityMessage.textContent = `Hai richiesto ${capacity.quantity} ${capacity.quantity === 1 ? 'posto' : 'posti'}. Per questa selezione ${capacity.available === 1 ? 'è disponibile solo 1 posto' : 'sono disponibili '+capacity.available+' posti'}.`;
	    capacityDetails.textContent = capacity.canWait ? 'Per confermare la partecipazione dovrai accettare la proposta entro la scadenza indicata.' : config.event.waitlist_enabled ? `La lista d’attesa non può accogliere tutta la richiesta: restano ${capacity.waitlistRemaining} posti in attesa. Riduci il numero degli iscritti.` : 'La lista d’attesa non è attiva. Riduci il numero degli iscritti ai posti disponibili.';
	    for (const type of capacity.types.filter(type => type.available < type.requested)) {
	      const name = (config.event.ticket_types || []).find(ticket => ticket.code === type.code)?.name || type.code;
	      capacityDetails.textContent += ` ${name}: ${type.available} posti disponibili.`;
	    }
	    reduceSelection.hidden = capacity.available < 1;
	    reduceSelection.textContent = capacity.types.length === 1 ? `Riduci a ${capacity.available} ${capacity.available === 1 ? 'iscritto' : 'iscritti'}` : 'Modifica il numero degli iscritti';
	    waitlistLabel.hidden = !capacity.canWait;
	    waitlistText.textContent = capacity.quantity === 1 ? 'Accetto di inserire la richiesta in lista d’attesa.' : `Accetto di inserire tutti e ${capacity.quantity} gli iscritti in lista d’attesa.`;
	  }
	  updateContactEmailRequirement();
	}
	reduceSelection.addEventListener('click', () => {
	  const capacity = selectionCapacity();if (!capacity?.available) return;
	  const inputs = [...root.querySelectorAll('[data-mi-ticket]')];
	  if (capacity.types.length === 1) {
	    const input = inputs.find(input => input.dataset.miTicket === capacity.types[0].code);
	    input.value = String(capacity.available);
      input.dispatchEvent(new Event('change', { bubbles: true }));
      input.closest('.mi-registration__quantity')?.querySelector('button:not(:disabled)')?.focus();
	  } else inputs.find(input => Number(input.value) > 0)?.closest('.mi-registration__quantity')?.querySelector('button:not(:disabled)')?.focus();
	});
	waitlistChoice.addEventListener('change', () => { if (waitlistChoice.dataset.miErrorShown === '1') updateFieldError(waitlistChoice); });
	function updateContactEmailRequirement() {
	  if (!buyerEmail) return;
	  const paymentRequired=['FULL_PAYMENT','DEPOSIT_BALANCE'].includes(config.event.economic_mode);
	  const required=Boolean(participantEmail?.required) || paymentRequired || Boolean(config.event.marketing_enabled) || isWaitlistSelection() && Boolean(config.event.waitlist_enabled) || Array.from(participantsRoot.querySelectorAll('.mi-registration__participant')).some(row => {
	    const travel = travelForRow(row);return travel?.mode === 'NEED' || (travel?.mode === 'DRIVER' && Number(travel.seats) > 0);
	  });
	  buyerEmail.required=required;
	  const emailLabel = buyerEmail.closest('label');
	  if (emailLabel?.firstChild?.nodeType === Node.TEXT_NODE) emailLabel.firstChild.textContent = `Indirizzo email${required ? ' *' : ''}`;
	  const missingEmailMessage=config.event.marketing_enabled?'Per questo evento è necessario indicare l’email del referente; la scelta di ricevere informazioni future resta facoltativa.':paymentRequired?'Indica un indirizzo email per ricevere la conferma, gli importi e le modalità di pagamento.':'Inserisci l’indirizzo email del primo partecipante.';
	  buyerEmail.setCustomValidity(required&&!buyerEmail.value.trim()?missingEmailMessage:'');
	  if (buyerEmail.dataset.miErrorShown === '1') updateFieldError(buyerEmail);
	}
	buyerEmail?.addEventListener('input',updateContactEmailRequirement);
	if (config.event.special_requests_enabled) {
	  const specialRequestsLabel = document.createElement('label');
	  specialRequestsLabel.className = 'mi-registration__special-requests';
	  specialRequestsLabel.textContent = 'Richieste particolari (facoltativo)';
	  const specialRequestsInput = document.createElement('textarea');
	  specialRequestsInput.name = 'specialRequests';
	  specialRequestsInput.rows = 2;
	  specialRequestsInput.maxLength = 2000;
	  specialRequestsInput.placeholder = 'Segnala esigenze organizzative, alimentari o di accessibilità che ritieni utile comunicare.';
	  specialRequestsLabel.append(specialRequestsInput);
	  steps[2]?.querySelector('h2')?.after(specialRequestsLabel);
	}
	let currentStep = 1;
    let requestKey = makeRequestKey();
    let participantValues = [];
    const draftKey = 'mi-public-draft-v1:' + config.event.id + ':' + root.id + (config.preview ? ':preview' : '');
    const draftLifetime = 30 * 60 * 1000;
    let draftStarted = false;
    let draftFinished = false;
    let bookingTravel;
    function travelForRow(row) {
      const choice = globalThis.MITravel?.capture(participantsRoot) || bookingTravel;
      if (!choice) return undefined;
      if (choice.mode === 'NEED' && Array.isArray(choice.assignments)) {
        const rows = Array.from(participantsRoot.querySelectorAll('.mi-registration__participant'));
        let seatIndex = rows.indexOf(row);
        for (const offer of choice.assignments) {
          if (seatIndex < Number(offer.seats || 0)) { const {assignments,...bookingChoice}=choice; return {...bookingChoice, route_key:offer.route_key, driver_id:Number(offer.driver_id)||0, price_cents:Number(offer.price_cents)||0}; }
          seatIndex -= Number(offer.seats || 0);
        }
        const {assignments,...bookingChoice}=choice; return {...bookingChoice, driver_id:0, price_cents:0};
      }
      if (choice.mode !== 'DRIVER') return choice;
      const first = participantsRoot.querySelector('.mi-registration__participant');
      return row === first ? choice : {mode:'OWN'};
    }
	const contactFields = [
	  { key: 'firstName', source: buyerFirstName },
	  { key: 'lastName', source: buyerLastName },
	  { key: 'email', source: buyerEmail },
	  { key: 'phone', source: buyerPhone },
	];
	const contactLabels = contactFields.map(({ source }) => source?.closest('label')).filter(Boolean);
	const participantFields = config.event.participant_fields || [];
	const participantEmail = participantFields.find(field => field.key === 'email');
	const emailRequiredForAll = config.event.participant_extra_scope === 'ALL' && Boolean(participantEmail?.required);
	if (buyerFirstName) buyerFirstName.dataset.miFirstName = '';
	if (buyerLastName) buyerLastName.dataset.miLastName = '';
	for (const { key, source } of contactFields.slice(2)) {
	  if (source && participantFields.some(field => field.key === key)) source.dataset.miParticipantField = key;
	}

	function updateParticipantLegend(row) {
	  const legend = row.querySelector('legend');
	  const name = ['[data-mi-first-name]', '[data-mi-last-name]']
	    .map(selector => row.querySelector(selector)?.value.trim()).filter(Boolean).join(' ');
	  if (legend?.dataset.miParticipantHeading) {
	    legend.textContent = legend.dataset.miParticipantHeading + (name ? ' — ' + name : '');
	  }
	}
	for (const type of ['input', 'change']) participantsRoot.addEventListener(type, (event) => {
	  const row = event.target.closest('.mi-registration__participant');
	  if (row && event.target.matches('[data-mi-first-name], [data-mi-last-name]')) updateParticipantLegend(row);
	});
	preparePhoneField(buyerPhone);

	function validatePhoneField(input, reveal = false, normalize = false) {
	  if (!input) return true;
	  const originalValue = String(input.value || '').trim();
	  const value = normalize ? core.normalizePhone(originalValue) : originalValue;
	  if (normalize && value !== originalValue) input.value = value;
	  const invalid = Boolean(value) && !core.isValidPhone(value);
	  const message = 'Inserisci un numero di cellulare completo.';
	  input.setCustomValidity(invalid ? message : '');
	  const showError = invalid && (reveal || input.dataset.miPhoneTouched === '1');
	  if (showError || input.dataset.miErrorShown === '1') updateFieldError(input);
	  return !invalid;
	}

	function preparePhoneField(input) {
	  if (!input || input.dataset.miPhoneValidation === '1') return;
	  input.dataset.miPhoneValidation = '1';
	  input.addEventListener('blur', () => { input.dataset.miPhoneTouched = '1'; validatePhoneField(input, true, true); });
	  input.addEventListener('input', () => validatePhoneField(input));
	  validatePhoneField(input);
	}

    function makeRequestKey() {
      if (globalThis.crypto && typeof globalThis.crypto.randomUUID === 'function') {
        return globalThis.crypto.randomUUID().replaceAll('-', '');
      }
      return `${Date.now()}_${Math.random().toString(36).slice(2)}_${Math.random().toString(36).slice(2)}`;
    }

	function ensureQrGenerator() {
	  if (typeof globalThis.qrcode === 'function') return Promise.resolve();
	  if (qrGeneratorPromise) return qrGeneratorPromise;
	  const source = String(config.qrScriptUrl || '');
	  if (!source) return Promise.reject(new Error('Generatore QR non disponibile.'));
	  qrGeneratorPromise = new Promise((resolve, reject) => {
		const existing = document.querySelector('script[data-mi-qrcode-generator]');
		if (existing) existing.remove();
		const script = document.createElement('script');
		script.src = source;
		script.async = true;
		script.dataset.miQrcodeGenerator = '';
		script.addEventListener('load', () => {
		  if (typeof globalThis.qrcode === 'function') resolve();
		  else reject(new Error('Generatore QR non disponibile.'));
		}, { once: true });
		script.addEventListener('error', () => reject(new Error('Generatore QR non disponibile.')), { once: true });
		document.head.append(script);
	  }).catch((error) => {
		qrGeneratorPromise = null;
		throw error;
	  });
	  return qrGeneratorPromise;
	}

    function ticketSelection() {
      const tickets = {};
      root.querySelectorAll('[data-mi-ticket]').forEach((input) => {
        tickets[input.dataset.miTicket] = { value: input.value, max: input.getAttribute('max') || input.dataset.miTicketMax };
      });
      return core.normalizeSelection(tickets);
    }

    function totalQuantity() {
      return core.sumQuantities(ticketSelection());
    }

    function formatCurrency(cents) {
      return new Intl.NumberFormat('it-IT', { style: 'currency', currency: 'EUR' }).format(Math.max(0, cents) / 100);
    }

    function amountCents(value) {
      let amount = String(value ?? '').trim().replace(/\s+/g, '');
      if (/^\d{1,3}(?:\.\d{3})+(?:,\d{1,2})?$/.test(amount)) amount = amount.replace(/\./g, '').replace(',', '.');
      else if (!/^\d{1,3},\d{3}$/.test(amount) && /^\d{1,3}(?:,\d{3})+(?:\.\d{1,2})?$/.test(amount)) amount = amount.replace(/,/g, '');
      else if (/^\d+(?:[.,]\d{1,2})?$/.test(amount)) amount = amount.replace(',', '.');
      else return 0;
      const numeric = Number(amount);
      return Number.isFinite(numeric) && numeric > 0 ? Math.round(numeric * 100) : 0;
    }

	function pendingPaymentConfirmation(name, economicSummary = {}, paymentChoice = 'PAY_LATER') {
	  const total = Math.max(0, Number(economicSummary.total_cents) || 0);
	  const due = Math.max(0, Number(economicSummary.initial_due_cents) || 0);
	  if (economicSummary.mode === 'DEPOSIT_BALANCE') {
		const deposit = Math.min(total, due);
		const balance = Math.max(0, total - deposit);
		const choice = paymentChoice === 'PAY_NOW' ? `Ha scelto di versare subito ${formatCurrency(deposit)} di caparra.` : `Ha scelto di versare la caparra in seguito.`;
		return `Iscrizione registrata a nome di ${name}. Quota totale: ${formatCurrency(total)}. ${choice} Saldo successivo: ${formatCurrency(balance)}. Le scadenze e le modalità di pagamento sono indicate nell’email di conferma.`;
	  }
	  const choice = paymentChoice === 'PAY_NOW' ? `Ha scelto di versare subito ${formatCurrency(due || total)}.` : 'Ha scelto di versare in seguito.';
	  return `Iscrizione registrata a nome di ${name}. Quota da versare: ${formatCurrency(total)}. ${choice} La scadenza e le modalità di pagamento sono indicate nell’email di conferma.`;
	}

	function localDateWithYearOffset(yearOffset = 0) {
	  const date = new Date();
	  date.setFullYear(date.getFullYear() + yearOffset);
	  const year = String(date.getFullYear()).padStart(4, '0');
	  const month = String(date.getMonth() + 1).padStart(2, '0');
	  const day = String(date.getDate()).padStart(2, '0');
	  return `${year}-${month}-${day}`;
	}

    function totalCents() {
	  const prices = Object.fromEntries((config.event.ticket_types || []).map((ticket) => [ticket.code, config.event.pricing_mode === 'FIXED' ? Number(config.event.fixed_price_cents) || 0 : (config.event.pricing_mode === 'CALCULATED' ? Number(ticket.price_cents) || 0 : 0)]));
      const optionPrices = config.event.pricing_mode === 'ZERO'
        ? {}
        : Object.fromEntries((config.event.options || []).map((option) => [option.code, Number(option.price_cents) || 0]));
      const ticketTotal = Object.entries(ticketSelection()).reduce((total, [code, quantity]) => total + (prices[code] || 0) * quantity, 0);
      const orderTotal = Object.entries(orderOptionSelection()).reduce((total, [code, quantity]) => total + (optionPrices[code] || 0) * quantity, 0);
      const participantTotal = Array.from(participantsRoot.querySelectorAll('[data-mi-participant-option]')).reduce((total, input) => total + (optionPrices[input.dataset.miParticipantOption] || 0) * participantOptionQuantity(input), 0);
      return ticketTotal + orderTotal + participantTotal;
    }

    function orderOptionSelection() {
      return Object.fromEntries(Array.from(root.querySelectorAll('[data-mi-order-option]')).map((input) => [input.dataset.miOrderOption, core.clampQuantity(input.value, input.max)]));
    }

    function showPaymentWaitingPage(paymentWindow) {
      const doc = paymentWindow.document;
      doc.title = 'Pagamento dell’iscrizione';
      doc.documentElement.lang = 'it';
      const viewport = doc.createElement('meta');
      viewport.name = 'viewport';
      viewport.content = 'width=device-width, initial-scale=1';
      doc.head.append(viewport);
      Object.assign(doc.body.style, {
        margin: '0',
        minHeight: '100vh',
        display: 'grid',
        placeItems: 'center',
        background: '#f5f7fa',
        color: '#151b38',
        fontFamily: 'system-ui, sans-serif',
      });

      const main = doc.createElement('main');
      Object.assign(main.style, { maxWidth: '34rem', padding: '2rem 1.25rem', textAlign: 'center' });
      const groupLogo = root.querySelector('.mi-registration__logo');
      if (groupLogo?.src) {
        const logo = doc.createElement('img');
        logo.src = groupLogo.currentSrc || groupLogo.src;
        logo.alt = groupLogo.alt || '';
        Object.assign(logo.style, { display: 'block', maxWidth: 'min(180px, 100%)', maxHeight: '80px', margin: '0 auto 1.25rem', objectFit: 'contain' });
        main.append(logo);
      }
      const heading = doc.createElement('h1');
      heading.textContent = 'Stiamo salvando l’iscrizione…';
      Object.assign(heading.style, { fontSize: 'clamp(1.4rem, 5vw, 2rem)', lineHeight: '1.2', margin: '0' });
      const message = doc.createElement('p');
      message.textContent = 'Tra poco si aprirà la pagina per pagare con carta.';
      Object.assign(message.style, { fontSize: '1.1rem', lineHeight: '1.5', margin: '.75rem 0 0' });
      main.append(heading, message);
      doc.body.replaceChildren(main);
    }

    function fixedDepositEstimate(total) {
      const rows = Array.from(participantsRoot.querySelectorAll('.mi-registration__participant'));
      const fixed = Math.max(0, Number(config.event.deposit_fixed_cents) || 0);
      if (!rows.length) return Math.min(total, fixed * totalQuantity());
      const options = config.event.pricing_mode === 'ZERO' ? [] : (config.event.options || []);
      const optionPrices = Object.fromEntries(options.map((option) => [option.code, Number(option.price_cents) || 0]));
      const ticketTypes = Object.fromEntries((config.event.ticket_types || []).map((ticket) => [ticket.code, ticket]));
      const personTotals = rows.map((row) => {
        const ticket = ticketTypes[row.dataset.miTicketType];
        const base = config.event.pricing_mode === 'FIXED'
          ? Number(config.event.fixed_price_cents) || 0
          : (config.event.pricing_mode === 'CALCULATED' ? Number(ticket?.price_cents) || 0 : 0);
        const selected = Array.from(row.querySelectorAll('[data-mi-participant-option]')).reduce((sum, input) => sum + (optionPrices[input.dataset.miParticipantOption] || 0) * participantOptionQuantity(input), 0);
        return base + selected;
      });
      const sharedTotal = Object.entries(orderOptionSelection()).reduce((sum, [code, quantity]) => sum + quantity * (optionPrices[code] || 0), 0);
      return Math.min(total, core.fixedDepositCents(personTotals, sharedTotal, fixed));
    }

	function paymentAmountCents() {
	  const total = totalCents();
	  if (config.event.economic_mode !== 'DEPOSIT_BALANCE') return total;
	  return config.event.deposit_mode === 'FIXED'
		? fixedDepositEstimate(total)
		: Math.min(total, Math.round(total * Number(config.event.deposit_percentage || 30) / 100));
	}
	function updatePaymentChoiceButtons() {
	  const available = totalCents() > 0 && ['FULL_PAYMENT', 'DEPOSIT_BALANCE'].includes(config.event.economic_mode) && !isWaitlistSelection() && !travelPending();
	  const visible = currentStep === 3 && available && paymentAmountCents() > 0;
	  if (payNowButton) payNowButton.hidden = !visible || !config.payNowCardUrl;
	  if (payLaterButton) payLaterButton.hidden = !visible;
	  if (payLaterGroup) payLaterGroup.hidden = !visible;
	  if (payLaterNote) {
	    payLaterNote.hidden = !visible;
	    if (visible) {
	      const reserved = totalQuantity() === 1 ? 'Il posto viene riservato subito' : 'I posti vengono riservati subito';
	      payLaterNote.textContent = reserved + '. Nell’email troverai le istruzioni e la scadenza per il versamento.';
	    }
	  }
	  if (submitButton) {
		submitButton.hidden = currentStep !== 3 || visible;
		submitButton.textContent = isWaitlistSelection() ? 'Invia richiesta di lista d’attesa' : 'Invia iscrizione';
	  }
	  const amount = payNowButton?.querySelector('[data-mi-pay-now-amount]');
	  if (amount) amount.textContent = formatCurrency(paymentAmountCents()) + (config.event.economic_mode === 'DEPOSIT_BALANCE' ? ' di caparra' : '');
	}

    function travelPending() {
      return Array.from(participantsRoot.querySelectorAll('.mi-registration__participant')).some(row => {
        const travel = travelForRow(row);
        return travel?.mode === 'NEED' && travel.fallback === 'REQUIRED' && !travel.driver_id;
      });
    }

    function renderPaymentInstructions() {
      updatePaymentChoiceButtons();
      if (!paymentInstructions) return;
      let text = '';
      if (totalCents() > 0 && !isWaitlistSelection() && !travelPending()) {
        const mode = config.event.economic_mode;
        if (['FULL_PAYMENT', 'DEPOSIT_BALANCE'].includes(mode)) {
          const methods = config.event.payment_methods || [];
          const later = [];
          if (methods.includes('BANK_TRANSFER')) later.push('con bonifico');
          if (methods.includes('CASH')) later.push('in contanti');
          const immediateCard = methods.includes('CARD') && Boolean(config.payNowCardUrl);
          const deposit = mode === 'DEPOSIT_BALANCE';
          if (immediateCard) {
            const now = deposit ? 'Puoi versare subito la caparra con carta' : 'Puoi pagare subito con carta';
            const payLater = deposit ? 'versarla dopo' : 'pagare dopo';
            text = now + ' oppure ' + payLater + ' ' + (later.length ? later.join(' o ') : 'con carta') + '.';
          } else if (later.length) {
            text = (deposit ? 'Puoi versare la caparra ' : 'Puoi pagare ') + later.join(' o ') + '.';
          }
          if (text) text += ' Se paghi dopo, riceverai le istruzioni per email.';
        } else if (mode === 'PRICE_ONLY') {
          text = 'L’importo è informativo. Il modulo non richiede un pagamento.';
        }
      }
      paymentInstructions.textContent = text;
      paymentInstructions.hidden = !text;
    }

	function updateStickySummary() {
	  const quantity = totalQuantity();
	  if (!stickySummary) return;
	  const quantityLabel = quantity === 1 ? '1 persona' : `${quantity} persone`;
	  const total = totalCents();
	  stickySummary.textContent = quantity ? `${quantityLabel}${currentStep >= 2 && total > 0 ? ` · ${formatCurrency(total)}` : ''}` : 'Nessuna persona selezionata';
	  root.querySelectorAll('[data-mi-ticket]').forEach((input) => {
		input.closest('.mi-registration__ticket')?.classList.toggle('is-selected', Number(input.value) > 0);
	  });
	}

	function showStep(step, focusHeading = true) {
	  const previousStep = currentStep;
	  currentStep = Math.min(3, Math.max(1, step));
	  if (previousStep === 1 || currentStep === 1) {
	    const programme = root.querySelector('.mi-registration__programme');
	    if (programme) programme.open = currentStep === 1;
	  }
	  root.classList.toggle('mi-registration--compact', currentStep > 1);
	  const stepCount = root.querySelector('[data-mi-step-count]');
	  if (stepCount) stepCount.textContent = `Passaggio ${currentStep} di 3`;
	  const payLaterGroup = root.querySelector('[data-mi-pay-later-group]');
	  if (currentStep === 3 && payLaterGroup) payLaterGroup.after(backButton);
	  else nextButton.before(backButton);
	  if (currentStep === 3) renderConfirmationSummary();
	  steps.forEach((section) => { section.hidden = Number(section.dataset.miStep) !== currentStep; });
	  root.querySelectorAll('[data-mi-progress]').forEach((item) => {
		const itemStep = Number(item.dataset.miProgress);
		if (itemStep === currentStep) item.setAttribute('aria-current', 'step');
		else item.removeAttribute('aria-current');
		item.classList.toggle('is-complete', itemStep < currentStep);
        const marker = item.querySelector('span');
        if (marker) marker.textContent = itemStep < currentStep ? '✓' : String(itemStep);
	  });
	  backButton.hidden = currentStep === 1;
	  nextButton.hidden = currentStep === 3;
	  renderPaymentInstructions();
	  nextButton.textContent = currentStep === 2 ? 'Rivedi l’iscrizione' : 'Continua';
	  updateStickySummary();
	  saveDraft();
	  if (focusHeading) steps[currentStep - 1]?.querySelector('h2')?.focus();
	}

    function renderConfirmationSummary() {
      captureParticipants();
      let summary = steps[2].querySelector('[data-mi-confirmation-summary]');
      if (!summary) {
        summary = document.createElement('div');
        summary.dataset.miConfirmationSummary = '';
        summary.className = 'mi-registration__confirmation-summary';
        (steps[2].querySelector('[data-mi-review-intro]') || steps[2].querySelector('h2')).after(summary);
      }
      summary.replaceChildren();
      if(config.event.room_availability?.deferred){
        const note=document.createElement('p');
        note.textContent='La sistemazione richiesta è soggetta a conferma da parte dell’organizzazione.';
        summary.append(note);
      }
      if (isWaitlistSelection()) {
        const notice = document.createElement('p');
        notice.className = 'mi-registration__waitlist-summary';
        notice.textContent = selectionCapacity().quantity === 1
          ? 'Stai inviando una richiesta di iscrizione alla lista d’attesa. Il tuo posto non è ancora confermato.'
          : 'Stai inviando una richiesta di lista d’attesa per tutti gli iscritti. Nessun posto è ancora confermato.';
        summary.append(notice);
      }
      const line = (parent, title, value, emphasizeValue = false) => {
        const row = document.createElement('p');
        const label = document.createElement('strong');
        label.textContent = title;
        const detail = document.createElement(emphasizeValue ? 'strong' : 'span');
        detail.textContent = value;
        row.append(label, detail);
        parent.append(row);
        return row;
      };
      const buyerName = [buyerFirstName.value, buyerLastName.value].filter(Boolean).join(' ');
      const total = totalCents();
      let pendingTravelNote = '';
      summary.classList.toggle('is-free', total === 0);
      if (config.event.travel?.enabled) {
        if (travelPending() && total !== 0) {
          const pending = document.createElement('p');
          pending.textContent = 'La partecipazione è subordinata al passaggio. Il posto all’evento resta riservato fino al termine delle assegnazioni. Nessun pagamento dell’evento è richiesto durante l’attesa.';
          summary.append(pending);
        }
        const travel = globalThis.MITravel?.capture(participantsRoot) || bookingTravel;
        if (travel?.mode) {
          const detail = document.createElement('p');
          const offeredSeats = Number(travel.seats) || 0;
          const assignedRides = Array.isArray(travel.assignments) ? travel.assignments.reduce((sum, ride) => sum + (Number(ride.seats) || 0), 0) : (travel.driver_id ? 1 : 0);
          const assignedPeople = Math.min(totalQuantity(), assignedRides);
          const allHaveRide = assignedPeople >= totalQuantity();
          const needSummary = isWaitlistSelection() ? 'Richiesta di passaggio da valutare dopo l’ammissione all’evento; nessun posto auto riservato' : allHaveRide ? 'Passaggio selezionato per ' + assignedPeople + (assignedPeople === 1 ? ' persona' : ' persone') : (assignedPeople > 0 ? 'Passaggio selezionato per ' + assignedPeople + ' su ' + totalQuantity() + ' persone; gli altri posti sono in attesa' : 'Richiesta di passaggio in attesa');
          const offeredSeatsText = offeredSeats > 0 ? ` · Offre ${offeredSeats} ${offeredSeats === 1 ? 'posto' : 'posti'} auto` : '';
          const contributionCents = amountCents(travel.price);
          const contributionText = offeredSeats > 0 && contributionCents > 0 ? ` (riceverà ${formatCurrency(contributionCents)} da ciascun passeggero che accetterà il passaggio)` : '';
          const names = {
            OWN: 'Viaggio organizzato autonomamente',
            DRIVER: `Viaggio in auto${offeredSeatsText}${contributionText}`,
            NEED: needSummary
          };
          detail.textContent = names[travel.mode] || '';
          if (travel.mode === 'NEED' && travel.fallback === 'REQUIRED') detail.textContent += ' · Partecipazione subordinata al passaggio';
          if (total === 0 && travel.mode === 'NEED' && !allHaveRide) {
            pendingTravelNote = travel.fallback === 'REQUIRED'
              ? ' (Richiesta di passaggio in attesa · Partecipazione subordinata al passaggio)'
              : ' (Richiesta di passaggio in attesa)';
          } else {
            summary.append(detail);
          }
        }
      }
      if (total === 0) {
        const freeRegistration = document.createElement('p');
        freeRegistration.className = 'mi-registration__free-confirmation';
        const freeRegistrationText = document.createElement('strong');
        freeRegistrationText.textContent = `Iscrizione di ${buyerName}`;
        freeRegistration.append(freeRegistrationText);
        if (pendingTravelNote) freeRegistration.append(document.createElement('br'), document.createTextNode(pendingTravelNote.trimStart()));
        summary.append(freeRegistration);
        return;
      }
      const options = config.event.options || [];
      const participantCosts = participantValues.map((participant) => {
        const ticket = (config.event.ticket_types || []).find((item) => item.code === participant.key.split(':')[0]);
		const base = config.event.pricing_mode === 'FIXED' ? Number(config.event.fixed_price_cents) || 0 : (config.event.pricing_mode === 'CALCULATED' ? Number(ticket?.price_cents) || 0 : 0);
        const selected = options.filter((option) => option.scope === 'TICKET').map((option) => ({ option, quantity: Number(participant.options?.[option.code]) || 0 })).filter((item) => item.quantity > 0).map((item) => ({ ...item, cost: item.quantity * (Number(item.option.price_cents) || 0) }));
        return { participant, base, selected, subtotal: selected.reduce((total, item) => total + item.cost, base) };
      });
      const orderSelection = orderOptionSelection();
      const selectedOrderOptions = options.filter((option) => option.scope === 'ORDER').map((option) => ({ option, quantity: Number(orderSelection[option.code]) || 0 })).filter((item) => item.quantity > 0).map((item) => ({ ...item, cost: item.quantity * (Number(item.option.price_cents) || 0) }));
      const singleQuotaOnly = participantCosts.length > 0
        && participantCosts.every(({ base, selected }) => base === participantCosts[0].base && selected.length === 0)
        && selectedOrderOptions.length === 0;
      const amountDue = paymentAmountCents();
      const deposit = !isWaitlistSelection() && !travelPending() && config.event.economic_mode === 'DEPOSIT_BALANCE'
        ? amountDue : 0;
      const optionCategory = (option) => {
        const code = String(option.code || ''), name = String(option.name || ''), category = String(option.category || '');
        if (code.startsWith('alloggio-') || category === 'alloggio') return 'alloggio';
        if (code === 'colazione' || code.startsWith('assicurazione-') || /assicurazione|disdetta/i.test(name) || category === 'supplemento') return 'supplemento';
        if (code.startsWith('pullman') || ['pullman', 'trasferimento'].includes(category)) return 'trasferimento';
        if (code === 'pranzo' || category === 'pranzo') return 'pranzo';
        return 'altro';
      };
      const compactDescription = ({ base, selected }) => {
        const grouped = selected.reduce((all, item) => { const category = optionCategory(item.option); (all[category] ??= []).push(item); return all; }, {});
        const parts = [];
        if (base > 0) parts.push('quota di partecipazione');
        if (grouped.alloggio?.length) parts.push(...grouped.alloggio.map(({ option }) => String(option.name || 'Alloggio').replace(/^Alloggio:\s*/i, '').toLocaleLowerCase('it')));
        const transferCount = (grouped.trasferimento || []).reduce((count, item) => count + item.quantity, 0);
        if (transferCount) parts.push(`${transferCount} ${transferCount === 1 ? 'trasferimento' : 'trasferimenti'}`);
        const supplements = grouped.supplemento || [];
        if (supplements.some(({ option }) => option.code === 'colazione' || /colazione/i.test(option.name || ''))) parts.push('colazione');
        const insuranceCount = supplements.filter(({ option }) => String(option.code || '').startsWith('assicurazione-') || /assicurazione|disdetta/i.test(option.name || '')).length;
        if (insuranceCount) parts.push(insuranceCount === 1 ? 'assicurazione' : `${insuranceCount} assicurazioni`);
        const otherSupplements = supplements.filter(({ option }) => option.code !== 'colazione' && !/colazione|assicurazione|disdetta/i.test(String(option.code || '') + ' ' + String(option.name || '')));
        parts.push(...otherSupplements.map(({ option }) => String(option.name || 'Supplemento').toLocaleLowerCase('it')));
        const mealCount = (grouped.pranzo || []).reduce((count, item) => count + item.quantity, 0);
        if (mealCount) parts.push(mealCount === 1 ? 'pasto' : `${mealCount} pasti`);
        parts.push(...(grouped.altro || []).map(({ option }) => String(option.name || 'Altra voce').toLocaleLowerCase('it')));
        return parts.join(' · ') || 'quota compresa';
      };
      const renderParticipantDetail = (parent, cost) => {
        const { participant, base, selected, subtotal } = cost;
        const section = document.createElement('section');
        const heading = document.createElement('h3');
        heading.textContent = `${participant.firstName} ${participant.lastName}`;
        section.append(heading);
        if (base > 0) line(section, 'Quota di partecipazione', formatCurrency(base));
        selected.forEach(({ option, quantity, cost: optionCost }) => {
          line(section, `${option.name}${quantity > 1 ? ` × ${quantity}` : ''}`, formatCurrency(optionCost));
        });
        if (participantCosts.length > 1 || subtotal !== total) {
          line(section, 'Totale partecipante', subtotal > 0 ? formatCurrency(subtotal) : 'Gratuito');
        }
        parent.append(section);
      };
      const renderTotals = (parent, showOrderDetails = false, primary = false) => {
        if (showOrderDetails) selectedOrderOptions.forEach(({ option, quantity, cost }) => line(parent, `${option.name}${quantity > 1 ? ` × ${quantity}` : ''}`, formatCurrency(cost)));
        else if (selectedOrderOptions.length) line(parent, 'Voci comuni', formatCurrency(selectedOrderOptions.reduce((sum, item) => sum + item.cost, 0)));
        line(parent, 'Totale iscrizione', total > 0 ? formatCurrency(total) : 'Gratuito', true);
        if (primary && !isWaitlistSelection() && !travelPending()) {
          const deadlines = config.event.economic_mode === 'DEPOSIT_BALANCE'
            ? [[deposit > 0, 'Scadenza caparra', config.event.payment_deadline_deposit_at], [total > deposit, 'Scadenza saldo', config.event.payment_deadline_balance_at]]
            : [[config.event.economic_mode === 'FULL_PAYMENT', 'Scadenza pagamento', config.event.payment_deadline_full_at]];
          for (const [due, label, date] of deadlines) {
            if (due && date) line(parent, label, date.slice(0, 10).split('-').reverse().join('/') + ' ' + date.slice(11, 16));
          }
        }
        if (deposit > 0) {
          line(parent, 'Caparra da versare', formatCurrency(deposit), true);
          line(parent, 'Saldo successivo', formatCurrency(total - deposit), true);
        }
      };
      if (participantCosts.length > 1 && total > 0) {
        const overview = document.createElement('section');
        overview.className = 'mi-registration__booking-overview';
        const title = document.createElement('h3');
        title.textContent = 'Riepilogo dell’iscrizione';
        const bookingName = document.createElement('p');
        bookingName.className = 'mi-registration__booking-name';
        const bookingNameLabel = document.createElement('span');
        bookingNameLabel.textContent = 'Iscrizione a nome di';
        const bookingNameValue = document.createElement('strong');
        bookingNameValue.textContent = buyerName;
        bookingName.append(bookingNameLabel, bookingNameValue);
        const list = document.createElement('ul');
        participantCosts.forEach((cost) => {
          const item = document.createElement('li');
          const identity = document.createElement('div');
          identity.className = 'mi-registration__booking-person';
          const heading = document.createElement('strong');
          heading.textContent = `${cost.participant.firstName} ${cost.participant.lastName}`;
          identity.append(heading);
          if (!singleQuotaOnly) {
            const description = document.createElement('span');
            description.textContent = compactDescription(cost);
            const amount = document.createElement('strong');
            amount.className = 'mi-registration__booking-amount';
            amount.textContent = formatCurrency(cost.subtotal);
            identity.append(description);
            item.append(identity, amount);
          } else item.append(identity);
          list.append(item);
        });
        const totals = document.createElement('div');
        totals.className = 'mi-registration__booking-totals';
        renderTotals(totals, false, true);
        overview.append(title, bookingName, list, totals);
        summary.append(overview);
        if (!singleQuotaOnly) {
          const details = document.createElement('details');
          details.className = 'mi-registration__cost-details';
          const detailsSummary = document.createElement('summary');
          detailsSummary.textContent = 'Dettaglio dei costi';
          const detailedCosts = document.createElement('div');
          participantCosts.forEach((cost) => renderParticipantDetail(detailedCosts, cost));
          renderTotals(detailedCosts, true);
          details.append(detailsSummary, detailedCosts);
          summary.append(details);
        }
      } else {
        const personName = participantCosts.length === 1 ? `${participantCosts[0].participant.firstName} ${participantCosts[0].participant.lastName}`.trim() : '';
        const samePerson = personName && personName.replace(/\s+/g, ' ').toLocaleLowerCase('it') === buyerName.trim().replace(/\s+/g, ' ').toLocaleLowerCase('it');
        if (!samePerson || singleQuotaOnly) line(summary, 'Iscrizione a nome di', buyerName);
        if (!singleQuotaOnly) {
          participantCosts.forEach((cost) => renderParticipantDetail(summary, cost));
        } else if (!samePerson) participantCosts.forEach(({ participant }) => line(summary, 'Partecipante', `${participant.firstName} ${participant.lastName}`));
        renderTotals(summary, true, true);
      }
    }

	function currentStepIsValid() {
	  updateCapacityChoice();
	  errorBox.hidden = true;
	  const capacity = selectionCapacity();
	  if (currentStep === 1 && capacity?.quantity && !capacity.fits && !capacity.canWait) { showError(capacityDetails.textContent);capacityNotice.focus();return false; }
	  if (currentStep === 1 && totalQuantity() > 20) {
		showError('Puoi includere al massimo 20 persone nella stessa iscrizione.');
		return false;
	  }
	  if (currentStep === 1 && totalQuantity() < 1) {
		showError('Seleziona almeno una iscrizione per continuare.');
		return false;
	  }
	  const fields = Array.from(steps[currentStep - 1].querySelectorAll('input, select, textarea'));
	  fields.filter((field) => field.type === 'tel').forEach((field) => validatePhoneField(field, true, true));
	  fields.forEach(updateFieldError);
	  const invalid = fields.find((field) => field.willValidate && !field.validity.valid);
	  if (invalid) { revealInvalidField(invalid); return false; }
	  return true;
	}

	function updateFieldError(field) {
	  if (!field.willValidate) return;
	  if (field.matches('[data-mi-ticket]')) {
	    const maximum = Number(field.getAttribute('max') || field.dataset.miTicketMax);
	    field.setCustomValidity(Number.isFinite(maximum) && Number(field.value) > maximum ? (maximum === 1 ? 'Per questo evento è ammessa 1 sola iscrizione per volta.' : `Per questo evento sono ammesse solo ${maximum} iscrizioni per volta.`) : '');
	  }
	  const invalid = !field.validity.valid;
	  let error = field._miFieldError;
	  if (invalid && !error) {
	    error = document.createElement('small');
	    error.id = `mi-field-error-${++fieldErrorSequence}`;
	    error.className = 'mi-registration__field-error';
	    field.after(error);
	    field._miFieldError = error;
	    const descriptions = (field.getAttribute('aria-describedby') || '').split(/\s+/).filter(Boolean);
	    field.setAttribute('aria-describedby', [...descriptions, error.id].join(' '));
	  }
	  if (invalid) {
	    field.setAttribute('aria-invalid', 'true');
	    field.dataset.miErrorShown = '1';
	  } else {
	    field.removeAttribute('aria-invalid');
	  }
	  if (error) {
	    error.textContent = invalid
	      ? (field.type === 'email' && field.validity.typeMismatch ? 'Controlla che l’indirizzo email contenga la @ e un dominio valido.' : field.validationMessage)
	      : '';
	    error.hidden = !invalid;
	  }
	}
	form.noValidate = true;
	['input', 'change'].forEach((type) => form.addEventListener(type, (event) => {
	  const field = event.target;
	  if (field.dataset.miErrorShown === '1') {
	    if (field.type === 'tel') validatePhoneField(field);
	    updateFieldError(field);
	  }
	}));
	function revealInvalidField(field) {
	  const step = field.closest('[data-mi-step]');
	  const index = steps.indexOf(step);
	  if (index >= 0 && currentStep !== index + 1) showStep(index + 1, false);
	  field.closest('details')?.setAttribute('open', '');
	  updateFieldError(field);
	  field.focus({ preventScroll: true });
	  field.scrollIntoView({ behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth', block: 'center' });
	}
	const singleLineField = field => field instanceof HTMLInputElement && ['text','email','tel','number','date','url','search'].includes(field.type);
	function prepareFieldNavigation() {
	  form.querySelectorAll('input').forEach(field => { if (singleLineField(field)) field.enterKeyHint = 'next'; });
	}
	form.addEventListener('focusin', (event) => { if (singleLineField(event.target)) event.target.enterKeyHint = 'next'; });
	form.addEventListener('keydown', (event) => {
	  const field = event.target;
	  if (event.key !== 'Enter' || event.isComposing || event.keyCode === 229 || event.altKey || event.ctrlKey || event.metaKey || event.shiftKey || !singleLineField(field)) return;
	  event.preventDefault();
	  if (event.repeat) return;
	  if (field.type === 'tel') validatePhoneField(field, true, true);
	  if (field.willValidate && !field.validity.valid) { revealInvalidField(field); return; }
	  const section = field.closest('[data-mi-step]');
	  if (!section || section.hidden) return;
	  const fields = [...section.querySelectorAll('input,select,textarea')].filter(input => !input.matches(':disabled') && !input.readOnly && input.type !== 'hidden' && input.tabIndex >= 0 && input.getClientRects().length && getComputedStyle(input).visibility === 'visible');
	  const index = fields.indexOf(field);
	  if (index < 0) return;
	  const next = fields[index + 1] || (currentStep < 3 ? nextButton : activeSubmitButton());
	  if (!next.disabled && !next.hidden) next.focus();
	});

    function captureParticipants() {
      bookingTravel = globalThis.MITravel?.capture(participantsRoot) || bookingTravel;
	  const previousValues = participantValues;
      participantValues = Array.from(participantsRoot.querySelectorAll('.mi-registration__participant')).map((row) => {
		const key = `${row.dataset.miTicketType}:${row.dataset.miTicketIndex}`;
		const previous = previousValues.find((value) => value.key === key) || {};
		return {
        key,
        firstName: row.querySelector('[data-mi-first-name]')?.value || '',
        lastName: row.querySelector('[data-mi-last-name]')?.value || '',
		fields: Object.fromEntries(Array.from(row.querySelectorAll('[data-mi-participant-field]')).map((input) => [input.dataset.miParticipantField, input.type === 'tel' ? core.normalizePhone(input.value) : input.value.trim()])),
		options: Object.fromEntries(Array.from(row.querySelectorAll('[data-mi-participant-option]')).map((input) => [input.dataset.miParticipantOption, String(participantOptionQuantity(input))])),
		travel: travelForRow(row) || previous.travel,
		noAccommodation: Boolean(row.querySelector('[data-mi-no-accommodation]')?.checked)
		};
	  });
    }

    function renderParticipants(restore = false) {
      if (restore !== true) captureParticipants();
      updateCapacityChoice();
      const quantity = totalQuantity();
	  const hasCalculatedServiceChoices = config.event.pricing_mode === 'CALCULATED' && (config.event.options || []).some((option) => option.scope === 'TICKET');
      renderPaymentInstructions();
	  updateStickySummary();
      participantsRoot.replaceChildren();
      if (!quantity) {
        const hint = document.createElement('p');
        hint.className = 'mi-registration__hint';
        hint.textContent = 'Seleziona almeno una iscrizione.';
        participantsRoot.append(hint);
        return;
      }
      const tickets = [];
      (config.event.ticket_types || []).forEach((ticket) => {
        const selected = ticketSelection()[ticket.code] || 0;
        for (let position = 1; position <= selected; position += 1) tickets.push({ ...ticket, position });
      });
      tickets.forEach((ticket, index) => {
        const key = `${ticket.code}:${ticket.position}`;
        const previous = participantValues.find((value) => value.key === key) || {};
        const row = document.createElement('fieldset');
        row.className = 'mi-registration__participant';
        row.dataset.miTicketType = ticket.code;
        row.dataset.miTicketIndex = String(ticket.position);
        const legend = document.createElement('legend');
		const singleRegistration = config.event.ticket_types?.length === 1 && Number(ticket.max_per_order) === 1;
        legend.textContent = singleRegistration ? 'Partecipante' : `Partecipante ${index + 1}`;
        if (!singleRegistration) legend.dataset.miParticipantHeading = legend.textContent;
        const grid = document.createElement('div');
        grid.className = 'mi-registration__grid';
        if (index === 0) {
          if (quantity > 1 && !emailRequiredForAll) {
            const contactHint = document.createElement('p');
            contactHint.className = 'mi-registration__field-help mi-registration__participant-contact-hint';
            contactHint.textContent = 'Riferimento per i contatti';
            grid.append(contactHint);
          }
          grid.append(...contactLabels);
        } else {
          grid.append(
            participantField('Nome', 'given-name', 'firstName', previous.firstName || '', index),
            participantField('Cognome', 'family-name', 'lastName', previous.lastName || '', index)
          );
        }
        const allRequired = config.event.participant_extra_scope === 'ALL';
        participantFields
          .filter(field => !String(field.key || '').startsWith('custom_') && (index !== 0 || !['email', 'phone'].includes(field.key)))
          .forEach(field => grid.append(configuredParticipantField(field, previous.fields?.[field.key] || '', index, allRequired || index === 0)));
		const answerFields = participantFields.filter((field) => String(field.key || '').startsWith('custom_'));
		const participantOptions = (config.event.options || []).filter((option) => option.scope === 'TICKET');
		if (hasCalculatedServiceChoices && participantOptions.length) {
		  const servicesHeading = document.createElement('h3');
		  servicesHeading.className = 'mi-registration__participant-service-heading';
		  const servicesIcon = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
		  servicesIcon.setAttribute('viewBox', '0 0 24 24');
		  servicesIcon.setAttribute('class', 'mi-registration__participant-service-icon');
		  servicesIcon.setAttribute('aria-hidden', 'true');
		  servicesIcon.setAttribute('focusable', 'false');
		  servicesIcon.setAttribute('fill', 'none');
		  servicesIcon.setAttribute('stroke', 'currentColor');
		  servicesIcon.setAttribute('stroke-width', '1.8');
		  servicesIcon.setAttribute('stroke-linecap', 'round');
		  servicesIcon.setAttribute('stroke-linejoin', 'round');
		  const servicesIconPath = document.createElementNS('http://www.w3.org/2000/svg', 'path');
		  servicesIconPath.setAttribute('d', 'm3.5 6 1.5 1.5L7.5 5M10 6h10M3.5 12l1.5 1.5L7.5 11M10 12h10M3.5 18l1.5 1.5L7.5 17M10 18h10');
		  servicesIcon.appendChild(servicesIconPath);
		  servicesHeading.append(servicesIcon, document.createTextNode('Scegli i servizi'));
		  grid.append(servicesHeading);
		}
		appendParticipantOptionGroups(grid, participantOptions, previous, index);
		if (answerFields.length) {
		  const answers = document.createElement('fieldset');
		  answers.className = 'mi-registration__answers';
		  const answersLegend = document.createElement('legend');
		  answersLegend.textContent = 'Domande per la partecipazione';
		  const answersGrid = document.createElement('div');
		  answersGrid.className = 'mi-registration__answers-grid';
		  answerFields.forEach((field) => answersGrid.append(configuredParticipantQuestion(field, previous.fields?.[field.key] || '', index, allRequired || index === 0)));
		  answers.append(answersLegend, answersGrid);
		  grid.append(answers);
		}

        row.append(legend, grid);
        updateParticipantLegend(row);
		participantsRoot.append(row);
      });
      if (config.event.travel?.enabled) {
        const party = [...participantsRoot.querySelectorAll('.mi-registration__participant')].map((row,index) => ({key:row.dataset.miTicketType+':'+row.dataset.miTicketIndex,label:([row.querySelector('[data-mi-first-name]').value,row.querySelector('[data-mi-last-name]').value].filter(Boolean).join(' ') || 'Partecipante '+(index+1))}));
        participantsRoot.append(globalThis.MITravel.render({...config,travelEventWaitlist:isWaitlistSelection()}, bookingTravel, 'booking', party));
      }
      updateAccommodationAvailabilityUI();
      prepareFieldNavigation();
      renderPaymentInstructions();
      updateStickySummary();
	  updateContactEmailRequirement();
    }

    function participantField(labelText, autocomplete, key, value, index) {
      const label = document.createElement('label');
      label.textContent = `${labelText} *`;
      const input = document.createElement('input');
      input.name = `participant-${index}-${key}`;
      input.maxLength = 80;
      input.autocomplete = `section-participant-${index + 1} ${autocomplete}`;
	  input.required = true;
      input.value = value;
      input.dataset[key === 'firstName' ? 'miFirstName' : 'miLastName'] = '';
      label.append(input);
      return label;
    }

    function configuredParticipantField(field, value, index, required = false) {
      const label = document.createElement('label');
	  const fieldLabel = field.key === 'document_issue_date' ? 'Data rilascio documento identità' : field.label;
	  label.textContent = required && field.required ? `${fieldLabel} *` : fieldLabel;
      let input;
      if (field.type === 'select' || field.type === 'yesno') {
        input = document.createElement('select');
        const empty = document.createElement('option');
        empty.value = '';
        empty.textContent = field.type === 'yesno' ? 'Scegli la risposta appropriata' : 'Seleziona';
        input.append(empty);
        (field.options || []).forEach((choice) => {
          const option = document.createElement('option');
          option.value = choice;
          option.textContent = choice;
          input.append(option);
        });
      } else if (field.type === 'textarea') {
        input = document.createElement('textarea');
        input.rows = 2;
	  } else {
		input = document.createElement('input');
		input.type = ['date', 'email', 'tel'].includes(field.type) ? field.type : 'text';
      }
      input.name = `participant-${index}-field-${field.key}`;
	  input.required = required && Boolean(field.required);
      input.value = value;
      input.dataset.miParticipantField = field.key;
      if (field.max_length) input.maxLength = field.max_length;
      if (field.autocomplete) input.autocomplete = `section-participant-${index + 1} ${field.autocomplete}`;
	  if (field.type === 'date') {
		const dateRule = field.date_rule ?? (field.key.startsWith('custom_') ? 'any' : 'past');
		if (dateRule !== 'any') {
			const futureDate = dateRule === 'future';
			input.min = localDateWithYearOffset(futureDate ? 0 : -120);
			input.max = localDateWithYearOffset(futureDate ? 20 : 0);
		}
	  }
      label.append(input);
	  if (field.type === 'tel') preparePhoneField(input);
	  if (field.help && field.key !== 'birth_date') {
        const help = document.createElement('small');
        help.className = 'mi-registration__field-help';
        help.textContent = field.help;
        label.append(help);
      }
      return label;
    }

    function configuredParticipantQuestion(field, value, index, requiredScope) {
      const response = configuredParticipantField(field, value, index, requiredScope);
      if (requiredScope && field.required) return response;
      const control = response.querySelector('input, select, textarea');
      if (!control) return response;
      const question = response.firstChild?.textContent?.trim() || field.label || 'Domanda facoltativa';
      const details = document.createElement('details');
      details.className = 'mi-registration__optional-question';
      details.open = null !== value && undefined !== value && '' !== String(value);
      const summary = document.createElement('summary');
      summary.id = 'mi-custom-question-' + index + '-' + field.key;
      summary.textContent = question;
      control.setAttribute('aria-labelledby', summary.id);
      const answer = document.createElement('div');
      answer.className = 'mi-registration__optional-question-answer';
      answer.append(control);
      response.querySelectorAll('small').forEach((help) => answer.append(help));
      details.append(summary, answer);
      return details;
    }

    function participantOptionQuantity(input) {
      return ['radio', 'checkbox'].includes(input.type) ? (input.checked ? 1 : 0) : (Number.parseInt(input.value, 10) || 0);
    }

    function participantOptionGroup(option) {
      const code = String(option.code || '').toLowerCase();
      const category = String(option.category || '').toLowerCase();
      if (code.startsWith('alloggio-') || category === 'alloggio') return 'alloggio';
      if (code === 'colazione' || code.startsWith('assicurazione-') || category === 'supplemento') return 'supplemento';
      if (code.startsWith('pullman') || category === 'pullman' || category === 'trasferimento') return 'trasferimento';
      if (code === 'pranzo' || ['pranzo', 'pasto', 'pasti'].includes(category)) return 'pasti';
      return 'altro';
    }

    function appendParticipantOptionGroups(grid, options, previous, index) {
      const serviceGroups = document.createElement('div');
      serviceGroups.className = 'mi-registration__service-groups';
      const definitions = [['alloggio', 'Alloggio'], ['supplemento', 'Supplementi'], ['trasferimento', 'Trasferimenti'], ['pasti', 'Pasti'], ['altro', 'Altro']];
      definitions.forEach(([groupCode, groupLabel]) => {
        const groupOptions = options.filter((option) => participantOptionGroup(option) === groupCode);
        if (!groupOptions.length) return;
        const fieldset = document.createElement('fieldset');
        fieldset.className = 'mi-registration__service-group';
        fieldset.dataset.miServiceGroup = groupCode;
        const legend = document.createElement('legend');
        legend.textContent = groupLabel;
        const choices = document.createElement('div');
        choices.className = 'mi-registration__service-options';
        groupOptions.forEach((option) => choices.append(configuredParticipantOption(option, previous.options?.[option.code] || '0', index)));
        if (groupCode === 'alloggio' && config.event.room_availability?.deferred) { const note = document.createElement('p'); note.className = 'mi-registration__field-help'; note.textContent = 'La sistemazione richiesta è soggetta a conferma da parte dell’organizzazione.'; fieldset.append(note); }
        const choiceGroups = new Set(groupOptions.map((option) => option.choice_group || (String(option.code || '').startsWith('alloggio-') ? 'alloggio' : '')).filter(Boolean));
        choiceGroups.forEach((choiceGroup) => {
          if (choiceGroup === 'alloggio' && !config.event.room_availability?.required) {
            const none = document.createElement('label');
            none.className = 'mi-registration__no-accommodation';
            const checkbox = document.createElement('input');
            checkbox.type = 'checkbox';
            checkbox.dataset.miNoAccommodation = '1';
            checkbox.checked = Boolean(previous.noAccommodation) && !choices.querySelector('[data-mi-choice-group="alloggio"]:checked');
            const text = document.createElement('span');
            text.textContent = 'Non mi serve alloggio';
            checkbox.addEventListener('change', () => {
              if (checkbox.checked) choices.querySelectorAll('[data-mi-choice-group="alloggio"]').forEach((input) => { input.checked = false; });
              renderPaymentInstructions(); updateStickySummary();
            });
            none.append(checkbox, text);
            choices.append(none);
            return;
          }
          const clear = document.createElement('button');
          clear.type = 'button';
          clear.className = 'mi-registration__clear-choice';
          clear.textContent = `Nessuna scelta: ${choiceGroup}`;
          clear.addEventListener('click', () => {
            choices.querySelectorAll('[data-mi-choice-group]').forEach((input) => { if (input.dataset.miChoiceGroup === choiceGroup) input.checked = false; });
            renderPaymentInstructions(); updateStickySummary();
          });
          choices.append(clear);
        });
        fieldset.append(legend, choices);
        serviceGroups.append(fieldset);
      });
      if (serviceGroups.childElementCount) grid.append(serviceGroups);
    }

    function canFitAccommodation(extraCode, excludeRow) {
      const rows = [...participantsRoot.querySelectorAll('.mi-registration__participant')];
      const ra = config.event.room_availability;
      if (ra?.matrimonial_requires_pair && extraCode === 'alloggio-doppia-matrimoniale' && rows.length < 2) {
        return { ok: false, reason: 'Richiede 2 persone nella stessa iscrizione' };
      }
      if (!ra || !ra.enforced || (waitlistChoice.checked && !waitlistChoice.disabled)) return { ok: true, reason: '' };
      const q = ra.quantities || {};
      const occ = ra.occupied_rooms || {};
      const partial = ra.partial_slots || {};
      const ug = ra.unassigned_groups || {};
      const comm = ra.committed_by_option || {};
      const added = {};
      rows.forEach((row) => {
        if (row === excludeRow) return;
        const checked = row.querySelector('[data-mi-choice-group="alloggio"]:checked');
        if (checked) added[checked.dataset.miParticipantOption] = (added[checked.dataset.miParticipantOption] || 0) + 1;
      });
      added[extraCode] = (added[extraCode] || 0) + 1;

      if (extraCode === 'alloggio-singola') {
        const ok = (Number(occ.SINGOLA) || 0) + (Number(ug.singola) || 0) + (added['alloggio-singola'] || 0) <= (Number(q.SINGOLA) || 0);
        return { ok, reason: ok ? '' : 'Esaurita' };
      }
      if (extraCode === 'alloggio-doppia-matrimoniale' || extraCode === 'alloggio-doppia-separati') {
        const addDm = added['alloggio-doppia-matrimoniale'] || 0;
        const addDs = added['alloggio-doppia-separati'] || 0;
        const reqDm = (Number(occ.DM) || 0) + (Number(ug.dm_rooms) || 0) + Math.ceil(addDm / 2);
        const dsPairs = (Number(ug.ds_pairs) || 0) + Math.floor(addDs / 2);
        const dsSingles = (Number(ug.ds_singles) || 0) + (addDs % 2);
        const extraDs = dsPairs + Math.ceil(Math.max(0, dsSingles - (Number(partial.ds_1) || 0)) / 2);
        const reqDs = (Number(occ.DS) || 0) + extraDs;
        const ok = (reqDm + reqDs) <= (Number(q.DOPPIA) || 0);
        return { ok, reason: ok ? '' : 'Esaurita' };
      }
      if (extraCode === 'alloggio-tripla') {
        const addT = added['alloggio-tripla'] || 0;
        const tTrios = (Number(ug.t_trios) || 0) + Math.floor(addT / 3);
        const remT = addT % 3;
        const tPairs = (Number(ug.t_pairs) || 0) + (remT === 2 ? 1 : 0);
        const tSingles = (Number(ug.t_singles) || 0) + (remT === 1 ? 1 : 0);
        const usedF2 = Math.min(tPairs, Number(partial.t_free_2) || 0);
        const remPairs = tPairs - usedF2;
        const remF2 = (Number(partial.t_free_2) || 0) - usedF2;
        const availSingle = (Number(partial.t_free_1) || 0) + (remF2 * 2) + remPairs;
        const remSingles = Math.max(0, tSingles - availSingle);
        const reqT = (Number(occ.TRIPLA) || 0) + tTrios + remPairs + Math.ceil(remSingles / 3);
        const ok = reqT <= (Number(q.TRIPLA) || 0);
        return { ok, reason: ok ? '' : 'Esaurita' };
      }
      if (extraCode === 'alloggio-multipla') {
        const ok = (Number(comm['alloggio-multipla']) || 0) + (added['alloggio-multipla'] || 0) <= (Number(q.MULTIPLA_BEDS) || 0);
        return { ok, reason: ok ? '' : 'Esaurita' };
      }
      return { ok: true, reason: '' };
    }

    function updateAccommodationAvailabilityUI() {
      const ra = config.event.room_availability;
      const rows = [...participantsRoot.querySelectorAll('.mi-registration__participant')];
      let selectedMatrimonial = 0;
      rows.forEach((row) => {
        const checked = row.querySelector('[data-mi-choice-group="alloggio"]:checked');
        if (checked?.dataset.miParticipantOption === 'alloggio-doppia-matrimoniale') selectedMatrimonial++;
      });
      rows.forEach((row) => {
        let anyAvailable = false;
        row.querySelectorAll('[data-mi-choice-group="alloggio"]').forEach((input) => {
          const code = input.dataset.miParticipantOption;
          if (ra?.matrimonial_requires_pair && input.checked && code === 'alloggio-doppia-matrimoniale' && rows.length < 2) {
            // Rimuove la selezione non valida ma NON spunta "Non mi serve alloggio".
            input.checked = false;
          }
          const check = canFitAccommodation(code, row);
          if (!check.ok && ra?.options?.[code]?.available === false) check.reason = 'Esaurita';
          if (!check.ok) input.checked = false;
          input.disabled = !check.ok;
          const label = input.closest('label');
          label?.classList.toggle('is-sold-out', !check.ok);
          let badge = label?.querySelector('.mi-registration__sold-out-badge');
          if (!check.ok && label) {
            if (!badge) {
              badge = document.createElement('small');
              badge.className = 'mi-registration__sold-out-badge';
              label.querySelector('.mi-registration__option-content')?.append(badge);
            }
            badge.textContent = check.reason;
          } else if (check.ok && badge) {
            badge.remove();
          }
          if (check.ok) anyAvailable = true;
        });
        const group = row.querySelector('[data-mi-service-group="alloggio"]');
        let pairNotice = group?.querySelector('[data-mi-matrimonial-pair-notice]');
        if (ra?.matrimonial_requires_pair && selectedMatrimonial % 2 !== 0 && group) {
          if (!pairNotice) {
            pairNotice = document.createElement('p');
            pairNotice.dataset.miMatrimonialPairNotice = '1';
            pairNotice.className = 'mi-registration__field-help';
            pairNotice.textContent = 'La camera matrimoniale richiede di selezionarla per 2 persone nella stessa iscrizione.';
            group.append(pairNotice);
          }
        } else if (pairNotice) {
          pairNotice.remove();
        }
        let soldOutNotice = group?.querySelector('[data-mi-rooms-sold-out]');
        if (ra?.enforced && !anyAvailable && group) {
          const noAccInput = group.querySelector('[data-mi-no-accommodation]');
          const allowNoAcc = Boolean(noAccInput && !noAccInput.disabled && !noAccInput.hidden);
          const baseMsg = ra.all_sold_out
            ? 'I posti disponibili per il pernottamento sono esauriti.'
            : 'Non sono disponibili sistemazioni compatibili con le scelte effettuate.';
          const fullMsg = allowNoAcc ? baseMsg + ' Puoi comunque proseguire selezionando «Non mi serve alloggio».' : baseMsg;
          if (!soldOutNotice) {
            soldOutNotice = document.createElement('p');
            soldOutNotice.dataset.miRoomsSoldOut = '1';
            soldOutNotice.className = 'mi-registration__field-help';
            group.prepend(soldOutNotice);
          }
          soldOutNotice.textContent = fullMsg;
        } else if (soldOutNotice) {
          soldOutNotice.remove();
        }
      });
    }

    function configuredParticipantOption(option, value, index) {
      const label = document.createElement('label');
      const isAccommodation = String(option.code || '').startsWith('alloggio-');
      const visualGroup = participantOptionGroup(option);
      const choiceGroup = option.choice_group || (isAccommodation ? 'alloggio' : '');
      const isSingleChoice = Number(option.max_quantity || 1) === 1;
      label.className = isAccommodation || isSingleChoice ? 'mi-registration__option-choice' : '';
      const input = document.createElement('input');
      input.type = choiceGroup ? 'radio' : (isSingleChoice ? 'checkbox' : 'number');
      if (choiceGroup) {
        input.name = `participant-${index}-choice-${choiceGroup}`;
        input.value = '1';
        input.checked = String(value) === '1';
      } else if (isSingleChoice) {
        input.name = `participant-${index}-option-${option.code}`;
        input.value = '1';
        input.checked = String(value) === '1';
      } else {
        input.min = '0';
        input.max = String(option.max_quantity || 1);
        input.value = value;
        input.name = `participant-${index}-option-${option.code}`;
      }
      input.dataset.miParticipantOption = option.code;
      input.dataset.miChoiceGroup = choiceGroup;
      label.dataset.serviceCategory = option.category || (isAccommodation ? 'alloggio' : (String(option.code).startsWith('pullman') ? 'pullman' : (option.code === 'pranzo' ? 'pranzo' : (option.code === 'colazione' || String(option.code).startsWith('assicurazione-') ? 'supplemento' : 'altro'))));
      input.addEventListener(isAccommodation || isSingleChoice ? 'change' : 'input', () => {
        if(choiceGroup==='alloggio'&&input.checked){const none=input.closest('.mi-registration__service-group')?.querySelector('[data-mi-no-accommodation]');if(none)none.checked=false;}
        renderPaymentInstructions();updateStickySummary();
      });
      const content = document.createElement('span');
      content.className = 'mi-registration__option-content';
      const name = document.createElement('span');
      name.className = 'mi-registration__option-name';
      const originalName = String(option.name || '');
      name.textContent = visualGroup === 'alloggio' ? originalName.replace(/^Alloggio\s*:\s*/i, '') : (visualGroup === 'trasferimento' ? originalName.replace(/^Pullman\s*[-–—:]?\s*/i, '') : originalName);
      if (!name.textContent) name.textContent = originalName;
      content.append(name);
      if (visualGroup === 'trasferimento' && name.textContent !== originalName && /^Pullman\b/i.test(originalName)) {
        label.classList.add('mi-registration__option-choice--with-caption');
        const descriptor = document.createElement('small');
        descriptor.className = 'mi-registration__option-descriptor';
        descriptor.textContent = 'Pullman';
        content.append(descriptor);
      }
      label.append(input, content);
      if (Number(option.price_cents) > 0) {
        const price = document.createElement('span');
        price.className = 'mi-registration__option-price';
        price.textContent = formatCurrency(option.price_cents);
        label.append(price);
      }
      return label;
    }

    function participantPayload() {
	  captureParticipants();
	  return participantValues.map((participant) => {
		const [ticketTypeCode, ticketIndex] = participant.key.split(':');
		return {
		ticket_type_code: ticketTypeCode,
		ticket_index: Number(ticketIndex),
		first_name: participant.firstName.trim(),
		last_name: participant.lastName.trim(),
		fields: participant.fields || {},
		travel: participant.travel,
		no_accommodation: Boolean(participant.noAccommodation),
        options: participant.options || {}
		};
	  });
    }

    function showError(message) {
      errorBox.textContent = message;
      errorBox.hidden = false;
      errorBox.focus?.();
    }

    function createBarcode(code) {
      const patterns = {
        0: 'nnnwwnwnn', 1: 'wnnwnnnnw', 2: 'nnwwnnnnw', 3: 'wnwwnnnnn', 4: 'nnnwwnnnw', 5: 'wnnwwnnnn', 6: 'nnwwwnnnn', 7: 'nnnwnnwnw', 8: 'wnnwnnwnn', 9: 'nnwwnnwnn',
        A: 'wnnnnwnnw', B: 'nnwnnwnnw', C: 'wnwnnwnnn', D: 'nnnnwwnnw', E: 'wnnnwwnnn', F: 'nnwnwwnnn', G: 'nnnnnwwnw', H: 'wnnnnwwnn', I: 'nnwnnwwnn', J: 'nnnnwwwnn',
        K: 'wnnnnnnww', L: 'nnwnnnnww', M: 'wnwnnnnwn', N: 'nnnnwnnww', O: 'wnnnwnnwn', P: 'nnwnwnnwn', Q: 'nnnnnnwww', R: 'wnnnnnwwn', S: 'nnwnnnwwn', T: 'nnnnwnwwn',
        U: 'wwnnnnnnw', V: 'nwwnnnnnw', W: 'wwwnnnnnn', X: 'nwnnwnnnw', Y: 'wwnnwnnnn', Z: 'nwwnwnnnn', '-': 'nwnnnnwnw', '.': 'wwnnnnwnn', ' ': 'nwwnnnwnn', '*': 'nwnnwnwnn'
      };
      const text = String(code).toUpperCase().replace(/[^0-9A-Z. -]/g, '');
      const bars = [];
      let x = 10;
      `*${text}*`.split('').forEach((character) => {
        patterns[character].split('').forEach((width, index) => {
          const units = width === 'w' ? 3 : 1;
          if (index % 2 === 0) bars.push({ x, width: units });
          x += units;
        });
        x += 1;
      });
      const namespace = 'http://www.w3.org/2000/svg';
      const svg = document.createElementNS(namespace, 'svg');
      svg.setAttribute('viewBox', `0 0 ${x + 10} 82`);
      svg.setAttribute('role', 'img');
      svg.setAttribute('aria-label', `Codice a barre ${text}`);
      const background = document.createElementNS(namespace, 'rect');
      background.setAttribute('width', '100%'); background.setAttribute('height', '100%'); background.setAttribute('fill', 'white');
      svg.append(background);
      bars.forEach((bar) => {
        const rect = document.createElementNS(namespace, 'rect');
        rect.setAttribute('x', String(bar.x)); rect.setAttribute('y', '5'); rect.setAttribute('width', String(bar.width)); rect.setAttribute('height', '60');
        svg.append(rect);
      });
      const label = document.createElementNS(namespace, 'text');
      label.setAttribute('x', '50%'); label.setAttribute('y', '78'); label.setAttribute('text-anchor', 'middle'); label.setAttribute('font-family', 'monospace'); label.setAttribute('font-size', '10');
      label.textContent = text;
      svg.append(label);
      return svg;
    }

    function updateQuantityControl(input) {
      const controls = input.closest('.mi-registration__quantity');
      if (!controls) return;
      const value = Number(input.value);
      controls.querySelector('[data-mi-quantity-value]').textContent = String(value);
      controls.querySelector('[data-mi-quantity-delta="-1"]').disabled = value <= 0;
      controls.querySelector('[data-mi-quantity-delta="1"]').disabled = value >= Number(input.dataset.miTicketMax);
    }

    root.querySelectorAll('[data-mi-ticket]').forEach((input) => {
      const controls = input.closest('.mi-registration__quantity');
      if (!controls) return;
      controls.querySelectorAll('[data-mi-quantity-delta]').forEach(button => {
        button.addEventListener('click', () => {
          const value = Number(input.value) + Number(button.dataset.miQuantityDelta);
          if (value < 0 || value > Number(input.dataset.miTicketMax)) return;
          const keepFocus = button === document.activeElement;
          input.value = String(value);
          input.dispatchEvent(new Event('change', { bubbles: true }));
          if (keepFocus && button.disabled) controls.querySelector('button:not(:disabled)')?.focus();
        });
      });
      input.addEventListener('change', () => {
        updateQuantityControl(input);
        renderParticipants();
      });
    });

    if (!config.preview && config.eventEndpoint) {
      let refreshing = false;
      const refreshAvailability = async () => {
        if (refreshing || document.hidden || form.hidden) return;
        refreshing = true;
        try {
          const response = await fetch(config.eventEndpoint, { cache: 'no-store' });
          if (!response.ok) return;
          const event = await response.json();
          if (!event.availability) return;
          config.event.availability = event.availability;
          if(event.room_availability){
            config.event.room_availability=event.room_availability;
            updateAccommodationAvailabilityUI();
          }
          updateCapacityChoice();
          updateStickySummary();
          renderPaymentInstructions();
        } catch { /* Il salvataggio verifica comunque i posti disponibili. */ }
        finally { refreshing = false; }
      };
      window.addEventListener('focus', refreshAvailability);
      root.addEventListener('change', (event) => {
        if (event.target.matches('[data-mi-ticket]')) void refreshAvailability();
      });
    }
    root.querySelectorAll('[data-mi-order-option]').forEach((input) => {
      input.addEventListener('input', () => { renderPaymentInstructions(); updateStickySummary(); });
    });

    let accommodationNotice = null;
    function confirmMissingAccommodation() {
      accommodationNotice?.remove();
      accommodationNotice = null;
      const missing = Array.from(participantsRoot.querySelectorAll('.mi-registration__participant')).filter((row) => {
        const choices = Array.from(row.querySelectorAll('[data-mi-participant-option]')).filter((input) => input.dataset.miChoiceGroup==='alloggio');
        const declined = row.querySelector('[data-mi-no-accommodation]')?.checked;
        return choices.length && !declined && !choices.some((input) => participantOptionQuantity(input) > 0);
      });
      if (config.event.room_availability?.matrimonial_requires_pair) {
        if (participantsRoot.querySelectorAll('[data-mi-participant-option="alloggio-doppia-matrimoniale"]:checked').length%2) {
          showError('La matrimoniale richiede due persone per camera nella stessa iscrizione.');
          return true;
        }
        if(missing.length){
          showError('Completa la scelta dell’alloggio per ogni partecipante.');
          missing[0].scrollIntoView({block:'center'});
          return true;
        }
      }
      if (!missing.length) return false;
      const notice = document.createElement('section');
      notice.className = 'mi-registration__accommodation-notice';
      notice.tabIndex = -1;
      const title = document.createElement('h3');
      title.textContent = 'Manca la scelta dell’alloggio';
      title.id = root.id + '-accommodation-title';
      notice.setAttribute('role', 'group');
      notice.setAttribute('aria-labelledby', title.id);
      const description = document.createElement('p');
      description.id = root.id + '-accommodation-description';
      notice.setAttribute('aria-describedby', description.id);
      const names = missing.map((row) => [row.querySelector('[data-mi-first-name]')?.value, row.querySelector('[data-mi-last-name]')?.value].map((value) => String(value || '').trim()).filter(Boolean).join(' ') || row.querySelector('legend')?.textContent || 'Iscritto');
      const namesLabel = names.length > 1 ? `${names.slice(0, -1).join(', ')} e ${names[names.length - 1]}` : names[0];
      description.textContent = `${namesLabel} ${names.length === 1 ? 'non ha scelto' : 'non hanno scelto'} alloggio.`;
      const choose = document.createElement('button');
      choose.type = 'button';
      choose.textContent = 'Scegli l’alloggio';
      choose.addEventListener('click', () => {
        notice.remove();
        missing[0].querySelector('[data-mi-choice-group="alloggio"]')?.focus();
      });
      const proceed = document.createElement('button');
      proceed.type = 'button';
      proceed.textContent = 'Continua senza alloggio';
      proceed.addEventListener('click', () => {
        if (!currentStepIsValid()) return;
        notice.remove();
        showStep(3);
      });
      notice.append(title, description, choose, proceed);
      steps[1].append(notice);
      accommodationNotice = notice;
      notice.focus();
      notice.scrollIntoView({ block: 'center' });
      return true;
    }
    participantsRoot.addEventListener('input', () => {
      accommodationNotice?.remove();
    });
    participantsRoot.addEventListener('change', () => {
      updateAccommodationAvailabilityUI();
      renderPaymentInstructions();
      updateContactEmailRequirement();
    });
	nextButton.addEventListener('click', () => {
	  if (!currentStepIsValid()) return;
	  if (currentStep === 2 && confirmMissingAccommodation()) return;
	  if (currentStep === 1) renderParticipants();
	  showStep(currentStep + 1);
	});
	backButton.addEventListener('click', () => showStep(currentStep - 1));

    form.addEventListener('submit', async (event) => {
      event.preventDefault();
      errorBox.hidden = true;
	  if (config.preview) {
		showError('Questa è un’anteprima riservata: nessuna iscrizione è stata inviata.');
		return;
	  }
      if (totalQuantity() < 1) {
        showError('Seleziona almeno una iscrizione.');
        return;
      }
      updateCapacityChoice();
      const capacity = selectionCapacity();
      if (capacity && !capacity.fits && (!capacity.canWait || !waitlistChoice.checked)) {
        showStep(1,false);capacityNotice.focus();showError('Scegli come procedere con i posti disponibili prima di inviare la richiesta.');return;
      }
      validatePhoneField(buyerPhone, true, true);
      const fields = Array.from(form.querySelectorAll('input, select, textarea'));
      fields.filter((field) => field.type === 'tel').forEach((field) => validatePhoneField(field, true, true));
      fields.forEach(updateFieldError);
      const invalidField = fields.find((field) => field.willValidate && !field.validity.valid);
      if (invalidField) { revealInvalidField(invalidField); return; }
      if (!core.isValidPhone(String(buyerPhone?.value || ''))) {
		showError('Inserisci un numero di cellulare completo.');
        return;
      }

      draftStarted = true;
      saveDraft();
      const paymentChoice = event.submitter?.dataset.miPayChoice === 'PAY_NOW' ? 'PAY_NOW' : 'PAY_LATER';
      let paymentWindow = null;
	  if (paymentChoice === 'PAY_NOW' && paymentAmountCents() > 0 && config.payNowCardUrl) {
		try {
		  paymentWindow = window.open('about:blank', '_blank');
		  if (paymentWindow) showPaymentWaitingPage(paymentWindow);
		} catch (popupError) {
		  if (paymentWindow && !paymentWindow.closed) paymentWindow.close();
		  paymentWindow = null;
		}
	  }
      submissionButtons.forEach((button) => { button.disabled = true; button.setAttribute('aria-busy', 'true'); });
      const savingStatus = document.createElement('p');
      savingStatus.setAttribute('role', 'status');
      savingStatus.textContent = 'Stiamo salvando l’iscrizione…';
      form.append(savingStatus);
      const formData = new FormData(form);
      const payload = {
        website: formData.get('website') || '',
        privacy_accepted: formData.get('privacyAccepted') === 'on',
		waitlist_accepted: waitlistChoice.checked && !waitlistChoice.disabled,
		marketing_accepted: formData.get('marketingAccepted') === 'on',
		economic_terms: config.event.economic_terms,
        tickets: ticketSelection(),
		order_options: orderOptionSelection(),
        participants: participantPayload(),
        travel_booking: config.event.travel?.enabled ? globalThis.MITravel.capture(participantsRoot) : undefined,
		buyer: {
          first_name: String(formData.get('buyerFirstName') || '').trim(),
          last_name: String(formData.get('buyerLastName') || '').trim(),
          email: String(formData.get('buyerEmail') || '').trim(),
		  phone: String(formData.get('buyerPhone') || '').trim()
		},
		special_requests: String(formData.get('specialRequests') || '').trim()
      };

      try {
        const sendRegistrationRequest = async () => {
          const controller = new AbortController();
          const timeout = setTimeout(() => controller.abort(), 30000);
          try {
            const response = await fetch(config.endpoint, {
              signal: controller.signal,
              method: 'POST',
              credentials: 'same-origin',
              headers: {
                'Content-Type': 'application/json',
                'X-Idempotency-Key': requestKey
              },
              body: JSON.stringify(payload)
            });
            let result;
            try { result = await response.json(); }
            catch (_) { throw new Error('La risposta del server non è leggibile. La richiesta potrebbe essere stata registrata: premi di nuovo «Invia» per verificarla in sicurezza.'); }
            if (!result || typeof result !== 'object') throw new Error('La risposta del server non è leggibile. La richiesta potrebbe essere stata registrata: premi di nuovo «Invia» per verificarla in sicurezza.');
            return { response, result };
          } catch (error) {
            if (controller.signal.aborted || error instanceof TypeError) throw new Error('La connessione si è interrotta o il server tarda a rispondere. Puoi inviare di nuovo da questa pagina: se l’iscrizione è già arrivata, ritroverai la stessa conferma.');
            throw error;
          } finally { clearTimeout(timeout); }
        };
        let requestResult = await sendRegistrationRequest();
        let response = requestResult.response;
        let result = requestResult.result;
        if (!response.ok && result.code === 'mi_duplicate_participant' && !payload.confirm_duplicate) {
          if (await window.MIDialog.confirm(result.message + '\n\nSe è una persona diversa con lo stesso nome, puoi continuare.')) {
            payload.confirm_duplicate = true;
            requestResult = await sendRegistrationRequest();
            response = requestResult.response;
            result = requestResult.result;
          } else {
            throw new Error('Invio annullato. Puoi modificare i dati delle persone e riprovare.');
          }
        }
        if (!response.ok) {
          if (result.data?.room_availability) {
            config.event.room_availability = result.data.room_availability;
            showStep(2,false);
            updateAccommodationAvailabilityUI();
          }
          if (result.code === 'mi_economic_terms_changed') {
            if (paymentWindow && !paymentWindow.closed) paymentWindow.close();
            saveDraft();
            showError(result.message);
            const review = document.createElement('a');
            const url = new URL(window.location.href);
            url.searchParams.set('mi_review', String(Date.now()));
            review.href = url.href;
            review.textContent = 'Rivedi le condizioni aggiornate';
            errorBox.append(document.createElement('br'), review);
            review.focus();
            return;
          }
          if (['mi_registration_conflict', 'mi_travel_driver'].includes(result.code) && config.event.travel?.enabled) {
            showStep(2, false);
            participantsRoot.querySelector('[data-mi-travel]')?.dispatchEvent(new Event('mi-refresh-rides'));
          }
          if (['mi_waitlist_confirmation_required','mi_waitlist_full','mi_sold_out'].includes(result.code) && result.data?.availability) {
            config.event.availability = result.data.availability;
            config.event.waitlist_enabled = Boolean(result.data.waitlist_enabled);
            waitlistChoice.checked = false;updateCapacityChoice();showStep(1,false);capacityNotice.focus();
          }
          const error = new Error(result.message || 'Invio non riuscito.');
          if (Number.isInteger(result.data?.participant_index)) {
            showStep(2, false);
            const row = participantsRoot.querySelectorAll('.mi-registration__participant')[result.data.participant_index];
            const key = result.data.field;
            error.field = key === 'first_name' ? row?.querySelector('[data-mi-first-name]') : key === 'last_name' ? row?.querySelector('[data-mi-last-name]') : Array.from(row?.querySelectorAll('[data-mi-participant-field]') || []).find(input => input.dataset.miParticipantField === key);
            if (result.data.option) error.field = Array.from(row?.querySelectorAll("[data-mi-participant-option]") || []).find(input => input.dataset.miParticipantOption === result.data.option);
            if (!error.field && result.data.participant_index === 0) error.field = contactFields.find(contact => contact.key === key)?.source;
          }
          throw error;
        }
		const shouldOpenCardPayment = result.status === 'PENDING_PAYMENT' && paymentChoice === 'PAY_NOW' && Boolean(config.payNowCardUrl);
		if (shouldOpenCardPayment && paymentWindow && !paymentWindow.closed) {
		  try {
			paymentWindow.opener = null;
			paymentWindow.location.replace(config.payNowCardUrl);
		  } catch (popupError) {
			if (!paymentWindow.closed) paymentWindow.close();
		  }
		} else if (paymentWindow && !paymentWindow.closed) {
		  paymentWindow.close();
		}
		paymentWindow = null;
        draftFinished = true;
        clearDraft();
        form.hidden = true;
        root.querySelector('[data-mi-waitlist-closing]')?.remove();
        successBox.hidden = false;
		submissionButtons.forEach((button) => { button.disabled = false; button.removeAttribute('aria-busy'); });
		const confirmationEmail = String(formData.get('buyerEmail') || '').trim();
		const confirmationName = [formData.get('buyerFirstName'), formData.get('buyerLastName')]
		  .map((value) => String(value || '').trim())
		  .filter(Boolean)
		  .join(' ');
		let successText = result.status === 'TRAVEL_PENDING'
          ? 'Richiesta registrata: la partecipazione è subordinata al passaggio. Il posto all’evento è riservato fino al termine dei passaggi e non è richiesto alcun pagamento durante l’attesa. Riceverà per email il collegamento per gestire gli spostamenti.'
          : result.status === 'WAITLISTED'
		  ? `Richiesta inserita in lista d’attesa. Riceverai gli aggiornamenti alla casella: ${confirmationEmail}`
		  : result.status === 'PENDING_PAYMENT'
			? pendingPaymentConfirmation(confirmationName, result.economic_summary, paymentChoice)
			: '';
        if (result.status === 'WAITLISTED' || result.status === 'PENDING_PAYMENT' || result.status === 'TRAVEL_PENDING') {
          const heading = document.createElement('h2');
          heading.className = 'mi-registration__success-heading';
          heading.textContent = result.status === 'PENDING_PAYMENT' ? 'Iscrizione ricevuta' : 'Richiesta ricevuta';
          const message = document.createElement('p');
          message.textContent = successText;
          successBox.replaceChildren(heading, message);
        } else {
          const successHeading = document.createElement('h2');
          successHeading.className = 'mi-registration__success-heading';
          successHeading.textContent = 'Iscrizione confermata';
          const successMessage = document.createElement('p');
          successMessage.className = 'mi-registration__success-message';
          if (confirmationEmail) {
            successMessage.append('Riceverai l’email di conferma a ');
            const emailAddress = document.createElement('strong');
            emailAddress.textContent = confirmationEmail;
            successMessage.append(emailAddress, '.');
          } else {
            successMessage.textContent = `L’iscrizione di ${confirmationName} è stata registrata.`;
          }
          successBox.replaceChildren(successHeading, successMessage);
        }
        const registrationDetails = document.createElement('p');
        const quantity = totalQuantity();
        registrationDetails.textContent = [config.event.title, quantity === 1 ? '1 partecipante' : quantity + ' partecipanti', result.order_code ? 'Riferimento: ' + result.order_code : ''].filter(Boolean).join(' · ');
        successBox.append(registrationDetails);
		let paymentLink = null;
		if (shouldOpenCardPayment) {
		  paymentLink = document.createElement('a');
		  paymentLink.className = 'mi-registration__pay-now-link';
		  paymentLink.href = config.payNowCardUrl;
		  paymentLink.target = '_blank';
		  paymentLink.rel = 'noopener noreferrer';
		  paymentLink.textContent = 'Apri la pagina di pagamento';
		}
        let identifierDisplayed = false;
        if (config.event.identifier_display === 'QR') {
		  try {
			await ensureQrGenerator();
			const qr = window.qrcode(0, 'M');
			qr.addData(`modulo-iscrizioni|evento:${config.event.id}|ordine:${result.order_code}`);
			qr.make();
			const qrBox = document.createElement('div');
			qrBox.className = 'mi-registration__qr';
			qrBox.setAttribute('aria-label', 'Codice QR dell’iscrizione');
			qrBox.innerHTML = qr.createSvgTag({ cellSize: 4, margin: 4 });
			successBox.appendChild(qrBox);
			identifierDisplayed = true;
		  } catch (qrError) {
			// L'iscrizione è già salvata: un problema grafico non deve mai
			// trasformare il successo del server in un falso errore di invio.
		  }
		} else if (config.event.identifier_display === 'BARCODE') {
		  const barcodeBox = document.createElement('div');
		  barcodeBox.className = 'mi-registration__barcode';
		  barcodeBox.appendChild(createBarcode(result.order_code));
		  successBox.appendChild(barcodeBox);
		  identifierDisplayed = true;
        }
        successBox.focus();
        let completionUrl = config.homeUrl || '/';
        try {
          const destination = new URL(config.event.completion_url || completionUrl, window.location.href);
          if (['http:', 'https:'].includes(destination.protocol)) completionUrl = destination.href;
        } catch (invalidDestination) { /* La homepage rimane la destinazione di riserva. */ }
        const completion = document.createElement('div');
        completion.className = 'mi-registration__completion';
        const completionActions = document.createElement('div');
        completionActions.className = 'mi-registration__completion-actions';
        const finish = document.createElement('a');
        finish.className = 'mi-registration__finish';
        finish.href = completionUrl;
        finish.textContent = 'Termina';
        if (identifierDisplayed) {
          const note = document.createElement('p');
          note.className = 'mi-registration__countdown';
          note.textContent = 'Il codice resta disponibile in questa pagina. Usa «Termina» quando hai finito.';
          completion.append(note);
        }
        if (paymentLink) completionActions.append(paymentLink);
        completionActions.append(finish);
        completion.append(completionActions);
        successBox.append(completion);
      } catch (error) {
		if (typeof paymentWindow !== 'undefined' && paymentWindow && !paymentWindow.closed) paymentWindow.close();
        showError(error.message || 'Invio non riuscito. Riprova.');
        error.field?.focus();
		submissionButtons.forEach((button) => { button.disabled = false; button.removeAttribute('aria-busy'); });
		updatePaymentChoiceButtons();
      } finally {
        savingStatus.remove();
      }
    });

    function clearDraft() {
      try { sessionStorage.removeItem(draftKey); } catch { /* Il browser può bloccare la memoria della scheda. */ }
    }

    function saveDraft() {
      if (!draftStarted || draftFinished || form.hidden) return;
      captureParticipants();
      const contact = Object.fromEntries(contactFields.map(({ key, source }) => [key, source?.value || '']));
      try {
        sessionStorage.setItem(draftKey, JSON.stringify({
          savedAt: Date.now(),
          step: currentStep,
          requestKey,
          specialRequests: form.elements.specialRequests?.value || '',
          contact,
          tickets: ticketSelection(),
          orderOptions: orderOptionSelection(),
          participants: participantValues,
          travel: bookingTravel,
        }));
      } catch { /* L’iscrizione resta utilizzabile anche senza memoria della scheda. */ }
    }

    function restoreDraft() {
      let draft;
      try { draft = JSON.parse(sessionStorage.getItem(draftKey) || 'null'); } catch { return null; }
      if (!draft) return null;
      if (!Number.isFinite(draft.savedAt) || draft.savedAt > Date.now() ||
          Date.now() - draft.savedAt > draftLifetime || !Array.isArray(draft.participants)) {
        clearDraft();
        return null;
      }
      for (const { key, source } of contactFields) {
        if (source && typeof draft.contact?.[key] === 'string') source.value = draft.contact[key];
      }
      root.querySelectorAll('[data-mi-ticket][data-mi-ticket-max]').forEach((input) => {
        const value = draft.tickets?.[input.dataset.miTicket];
        if (Number.isInteger(value) && value >= 0 && value <= Number(input.dataset.miTicketMax)) {
          input.value = String(value);
          updateQuantityControl(input);
        }
      });
      root.querySelectorAll('[data-mi-order-option]').forEach(input => {
        const amount = Number(draft.orderOptions?.[input.dataset.miOrderOption] || 0);
        if (Number.isInteger(amount) && amount >= 0 && amount <= Number(input.max)) input.value = String(amount);
      });
      if (form.elements.specialRequests && typeof draft.specialRequests === 'string') form.elements.specialRequests.value = draft.specialRequests;
      participantValues = draft.participants;
      if (draft.manualContact && participantValues[0]) {
        const first = participantValues[0];
        if (buyerFirstName && first.firstName) buyerFirstName.value = first.firstName;
        if (buyerLastName && first.lastName) buyerLastName.value = first.lastName;
      }
      if (draft.travel && typeof draft.travel === 'object') bookingTravel = draft.travel;
      if (typeof draft.requestKey === 'string' && /^[a-z0-9-]{16,64}$/i.test(draft.requestKey)) requestKey = draft.requestKey;

      return draft;
    }

    const restoredDraft = restoreDraft();
    renderParticipants(Boolean(restoredDraft));
    if (restoredDraft) {
      updateCapacityChoice();
    }
    const restoredStep = restoredDraft && totalQuantity() > 0 && (selectionCapacity()?.fits ?? true)
      ? Math.min(3, Math.max(1, Number(restoredDraft.step) || 1)) : 1;
    showStep(restoredStep, false);
    draftStarted = Boolean(restoredDraft);
    if (restoredDraft) {
      const notice = document.createElement('p');
      notice.className = 'mi-registration__draft-notice';
      notice.textContent = new URL(window.location.href).searchParams.has('mi_review')
        ? 'Le condizioni economiche sono state aggiornate. Controlla le scelte, gli importi e le scadenze prima di confermare. '
        : 'Abbiamo recuperato i dati inseriti. Controllali prima di inviare l’iscrizione. ';
      const discard = document.createElement('button');
      discard.type = 'button';
      discard.className = 'mi-registration__back';
      discard.textContent = 'Ricomincia';
      discard.addEventListener('click', async () => {
        if (!await window.MIDialog.confirm('Vuoi cancellare i dati recuperati e ricominciare?')) return;
        draftFinished = true;
        clearDraft();
        window.location.reload();
      });
      notice.append(discard);
      form.prepend(notice);
    }
    for (const type of ['input', 'change']) {
      form.addEventListener(type, (event) => {
        if (!event.target.matches('input, select, textarea')) return;
        draftStarted = true;
        saveDraft();
      });
    }
    window.addEventListener('pagehide', saveDraft);
  });
}());
