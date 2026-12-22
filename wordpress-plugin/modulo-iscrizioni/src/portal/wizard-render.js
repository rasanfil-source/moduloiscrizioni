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
