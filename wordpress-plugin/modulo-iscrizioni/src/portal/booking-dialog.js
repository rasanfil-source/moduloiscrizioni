  const bookingLinks = [...document.querySelectorAll('[data-mi-portal-booking-open]')]
    .filter((link, index, links) => links.findIndex((candidate) => candidate.href === link.href) === index);
  const inlineDetail = document.getElementById('mi-portal-booking-detail');
  if (!bookingLinks.length && !inlineDetail) return;

  const listUrl = new URL(window.location.href);
  listUrl.searchParams.delete('mi_portal_booking');
  const modal = document.createElement('div');
  modal.className = 'mi-portal-modal';
  modal.dataset.miPortalScope = 'reserved';
  modal.hidden = true;
  function modalPart(tag, name, attributes = {}) {
    const node = document.createElement(tag);
    node.className = 'mi-portal-modal__' + name;
    for (const [key, value] of Object.entries(attributes)) node.setAttribute(key, value);
    return node;
  }
  function modalButton(name, action, label, symbol) {
    const button = modalPart('button', name, { type: 'button', [action]: '', 'aria-label': label });
    button.textContent = symbol;
    return button;
  }
  const backdrop = modalPart('div', 'backdrop', { 'data-mi-portal-booking-close': '' });
  const dialog = modalPart('section', 'dialog', {
    role: 'dialog', 'aria-modal': 'true', 'aria-label': 'Scheda iscrizione'
  });
  const toolbar = modalPart('div', 'toolbar');
  const previousButton = modalButton('nav mi-portal-modal__nav--previous', 'data-mi-portal-booking-previous', 'Scheda precedente', '◀');
  const nextButton = modalButton('nav mi-portal-modal__nav--next', 'data-mi-portal-booking-next', 'Scheda successiva', '▶');
  for (const button of [previousButton, nextButton]) button.title = button.getAttribute('aria-label');
  const closeButton = modalButton('close', 'data-mi-portal-booking-close', 'Chiudi la scheda', '×');
  const content = modalPart('div', 'content', { 'aria-live': 'polite' });
  toolbar.append(previousButton, nextButton, closeButton);
  dialog.append(toolbar, content);
  modal.append(backdrop, dialog);
  document.body.append(modal);
  let previousFocus = null;
  let bookingNavigationId = 0;
  let activeBookingIndex = -1;
  const detailCache = miPanelCache(async (href, signal) => {
    const response = await fetch(href, { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' }, signal });
    if (!response.ok) throw new Error('detail_unavailable');
    const detail = parseDetail(await response.text());
    if (!detail) throw new Error('detail_missing');
    return detail;
  });

  bindPanelInvalidation(detailCache);
