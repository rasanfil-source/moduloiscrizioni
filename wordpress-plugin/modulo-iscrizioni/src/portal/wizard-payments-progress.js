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
