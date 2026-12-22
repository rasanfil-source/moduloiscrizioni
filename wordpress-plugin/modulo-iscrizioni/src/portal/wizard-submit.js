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
