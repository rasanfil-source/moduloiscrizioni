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
