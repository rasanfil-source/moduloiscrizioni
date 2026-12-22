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
