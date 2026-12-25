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
