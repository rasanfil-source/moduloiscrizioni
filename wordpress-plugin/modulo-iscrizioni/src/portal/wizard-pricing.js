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
