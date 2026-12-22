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
