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
