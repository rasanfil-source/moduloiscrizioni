  const parseDetail = (html) => new DOMParser().parseFromString(html, 'text/html').getElementById('mi-portal-booking-detail');

  const updateNavigation = () => {
    previousButton.disabled = activeBookingIndex <= 0;
    nextButton.disabled = activeBookingIndex < 0 || activeBookingIndex >= bookingLinks.length - 1;
  };
  const showBooking = (detail, url = '', historyMode = '') => {
    content.replaceChildren(detail);
    modal.hidden = false;
    content.scrollTop = 0;
    document.body.classList.add('mi-portal-modal-open');
    closeButton.focus();
    updateNavigation();
    if ('push' === historyMode && url) window.history.pushState({}, '', url);
    if ('replace' === historyMode && url) window.history.replaceState({}, '', url);
  };
  const canNavigateBooking = () => [...content.querySelectorAll('[data-mi-management]')].every(root => root.dispatchEvent(new CustomEvent('mi:before-booking-navigation', {cancelable:true})));
  const closeBooking = (replaceHistory = true) => {
    if (modal.hidden) return;
    if (!canNavigateBooking()) {
      if (!replaceHistory && bookingLinks[activeBookingIndex]) window.history.pushState({}, '', bookingLinks[activeBookingIndex].href);
      return;
    }
    bookingNavigationId++;
    modal.hidden = true;
    content.replaceChildren();
    document.body.classList.remove('mi-portal-modal-open');
    if (replaceHistory) window.history.replaceState({}, '', listUrl);
    previousFocus?.focus();
  };
  const openBooking = async (link, historyMode = 'push') => {
	if (!canNavigateBooking()) return;
	const navigationId = ++bookingNavigationId;
	previousFocus = link;
	activeBookingIndex = bookingLinks.indexOf(link);
	updateNavigation();
	const cachedDetail = detailCache.peek(link.href);
	if (cachedDetail) {
	  showBooking(cachedDetail.cloneNode(true), link.href, historyMode);
	  return;
	}
	modal.hidden = false;
    document.body.classList.add('mi-portal-modal-open');
    const placeholder = modalPart('p', 'loading');
    placeholder.textContent = 'Apertura dell’iscrizione…';
    content.replaceChildren(placeholder);
    closeButton.focus();
    try {
      const detail = await detailCache.get(link.href);
      if (navigationId !== bookingNavigationId) return;
	  showBooking(detail.cloneNode(true), link.href, historyMode);
    } catch (error) {
      if (navigationId !== bookingNavigationId) return;
      window.location.assign(link.href);
    }
  };

  bookingLinks.forEach((link) => {
    bindPanelIntent(link, () => detailCache.get(link.href, true));
    link.addEventListener('click', (event) => {
    if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    openBooking(link);
    });
  });
  const moveBooking = (offset) => {
    const targetIndex = activeBookingIndex + offset;
    if (targetIndex < 0 || targetIndex >= bookingLinks.length) return;
    openBooking(bookingLinks[targetIndex], 'replace');
  };
  previousButton.addEventListener('click', () => moveBooking(-1));
  nextButton.addEventListener('click', () => moveBooking(1));
  modal.addEventListener('click', (event) => {
    if (event.target.closest('[data-mi-portal-booking-close]')) closeBooking();
  });
  document.addEventListener('keydown', (event) => {
    if (event.defaultPrevented || document.querySelector('dialog[open]')) return;
    if ('Escape' === event.key && !modal.hidden) closeBooking();
    const editing = event.target.closest('input, textarea, select, [contenteditable="true"]');
    if (!modal.hidden && !editing && 'ArrowLeft' === event.key) { event.preventDefault(); moveBooking(-1); }
    if (!modal.hidden && !editing && 'ArrowRight' === event.key) { event.preventDefault(); moveBooking(1); }
    if ('Tab' !== event.key || modal.hidden) return;
    const focusable = [...modal.querySelectorAll('a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])')]
      .filter((element) => !element.hidden && null !== element.offsetParent);
    if (!focusable.length) {
      event.preventDefault();
      closeButton.focus();
      return;
    }
    const first = focusable[0];
    const last = focusable[focusable.length - 1];
    if (event.shiftKey && document.activeElement === first) {
      event.preventDefault();
      last.focus();
    } else if (!event.shiftKey && document.activeElement === last) {
      event.preventDefault();
      first.focus();
    }
  });
  window.addEventListener('popstate', () => closeBooking(false));

  if (inlineDetail) {
    inlineDetail.remove();
    activeBookingIndex = bookingLinks.findIndex((link) => new URL(link.href).searchParams.get('mi_portal_booking') === new URL(window.location.href).searchParams.get('mi_portal_booking'));
    showBooking(inlineDetail);
  }
