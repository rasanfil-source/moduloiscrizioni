	const eventLinks = [...document.querySelectorAll('[data-mi-event-open]')];
	if (eventLinks.length) {
	  const eventPanelCache = miPanelCache(async (href, signal) => {
		const response = await fetch(href, { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' }, signal });
		if (!response.ok) throw new Error('event_panel_unavailable');
		const panel = new DOMParser().parseFromString(await response.text(), 'text/html').querySelector('[data-mi-event-inline-panel]');
		if (!panel) throw new Error('event_panel_missing');
		return panel;
	  });

  bindPanelInvalidation(eventPanelCache);
  const listUrl = new URL(window.location.href);
	  listUrl.searchParams.set('mi_portal_event', '0');
	  listUrl.searchParams.delete('mi_portal_event_panel');
	  let eventNavigationId = 0;
	  const fetchEventPanel = (link, prefetch = false) => {
		const eventId = link.dataset.miEventId;
		const endpoint = new URL(link.href);
		endpoint.searchParams.set('mi_portal_event', eventId);
		endpoint.searchParams.set('mi_portal_event_panel', '1');
		return eventPanelCache.get(endpoint.href, prefetch);
	  };
	  const clearEventSelection = () => {
		document.querySelector('[data-mi-event-inline-panel]')?.remove();
		eventLinks.forEach((candidate) => {
		  candidate.closest('.mi-event-card-shell')?.classList.remove('is-selected');
		  candidate.setAttribute('aria-expanded', 'false');
		  candidate.removeAttribute('aria-controls');
		  candidate.removeAttribute('aria-busy');
		});
	  };
	  const showEventPanel = async (link, historyMode = 'push') => {
		const shell = link.closest('.mi-event-card-shell');
		const eventId = link.dataset.miEventId;
		const currentPanel = document.querySelector(`[data-mi-event-inline-panel][data-mi-event-id="${eventId}"]`);
		if (currentPanel && shell?.classList.contains('is-selected')) {
		  if ('none' === historyMode) return;
		  eventNavigationId++;
		  clearEventSelection();
		  if ('none' !== historyMode) window.history.pushState({}, '', listUrl);
		  link.focus();
		  return;
		}
		const navigationId = ++eventNavigationId;
		clearEventSelection();
		shell?.classList.add('is-selected');
		link.setAttribute('aria-expanded', 'true');
		link.setAttribute('aria-controls', `mi-event-inline-panel-${eventId}`);
		link.setAttribute('aria-busy', 'true');
		const loading = document.createElement('div');
		loading.className = 'mi-event-inline-panel mi-event-inline-panel--loading';
		loading.dataset.miEventInlinePanel = '';
		loading.dataset.miEventId = eventId;
		loading.setAttribute('role', 'status');
		const spinner = document.createElement('span');
		spinner.setAttribute('aria-hidden', 'true');
		const message = document.createElement('strong');
		message.textContent = 'Apro la scheda dell’evento…';
		loading.append(spinner, message);
		placeEventPanel(loading, shell);
		try {
		  const cachedPanel = await fetchEventPanel(link);
		  if (navigationId !== eventNavigationId) return;
		  const panel = cachedPanel.cloneNode(true);
		  bindQuickEventForms(panel);
		  placeEventPanel(panel, shell);
		  bindCopyButtons(panel);
		  bindShareButtons(panel);
		  bindProgressForms(panel);
		  link.removeAttribute('aria-busy');
		  const selectedUrl = new URL(link.href);
		  selectedUrl.searchParams.set('mi_portal_event', eventId);
		  if ('push' === historyMode) window.history.pushState({}, '', selectedUrl);
		  if ('replace' === historyMode) window.history.replaceState({}, '', selectedUrl);
		  panel.querySelector('[data-mi-selected-event]')?.focus({ preventScroll: true });
		  panel.scrollIntoView({ behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth', block: 'nearest' });
		} catch (error) {
		  if (navigationId !== eventNavigationId) return;
		  window.location.assign(link.href);
		}
	  };
	  eventLinks.forEach((link) => {
		bindPanelIntent(link, () => fetchEventPanel(link, true));
		link.addEventListener('click', (event) => {
		  if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
		  event.preventDefault();
		  showEventPanel(link);
		});
	  });
	  document.addEventListener('click', (event) => {
		const backLink = event.target.closest('.mi-event-management__back');
		if (!backLink || !backLink.closest('[data-mi-event-inline-panel]')) return;
		event.preventDefault();
		const selectedLink = document.querySelector('.mi-event-card-shell.is-selected [data-mi-event-open]');
		eventNavigationId++;
		clearEventSelection();
		window.history.pushState({}, '', listUrl);
		selectedLink?.focus();
	  });
	  window.addEventListener('popstate', () => {
		const eventId = new URL(window.location.href).searchParams.get('mi_portal_event');
		const target = eventLinks.find((link) => link.dataset.miEventId === eventId);
		if (target) showEventPanel(target, 'none');
		else { eventNavigationId++; clearEventSelection(); }
	  });
	}
