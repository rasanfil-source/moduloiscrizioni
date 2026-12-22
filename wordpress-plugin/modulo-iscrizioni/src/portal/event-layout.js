  const portalSwitcher = document.querySelector('.mi-portal-switcher');
  if (portalSwitcher) {
    const links = [...portalSwitcher.querySelectorAll('a')];
    let switcherTouchStart = null;
    portalSwitcher.addEventListener('touchstart', (event) => {
      if (event.touches.length !== 1) return;
      switcherTouchStart = { x: event.touches[0].clientX, y: event.touches[0].clientY };
    }, { passive: true });
    portalSwitcher.addEventListener('touchend', (event) => {
      if (!switcherTouchStart || event.changedTouches.length !== 1) return;
      const deltaX = event.changedTouches[0].clientX - switcherTouchStart.x;
      const deltaY = event.changedTouches[0].clientY - switcherTouchStart.y;
      switcherTouchStart = null;
      if (Math.abs(deltaX) < 70 || Math.abs(deltaX) < Math.abs(deltaY) * 1.5) return;
      const activeIndex = links.findIndex((link) => link.classList.contains('is-active'));
      const destination = links[activeIndex + (deltaX < 0 ? 1 : -1)];
      if (destination) window.location.assign(destination.href);
    }, { passive: true });
  }

  const selectedEvent = document.querySelector('[data-mi-selected-event]');
  const eventOutputs = document.querySelector('[data-mi-event-outputs]');
	const placeEventPanel = (panel, selectedCard) => {
	  const grid = selectedCard?.closest('.mi-event-grid');
	  if (!grid || !panel) return;
	  document.querySelector('[data-mi-event-inline-panel]')?.remove();
	  panel.remove();
	  const selectedTop = selectedCard.offsetTop;
	  let lastCard = selectedCard;
	  while (lastCard.nextElementSibling?.classList.contains('mi-event-card-shell') && Math.abs(lastCard.nextElementSibling.offsetTop - selectedTop) < 2) {
		lastCard = lastCard.nextElementSibling;
	  }
	  lastCard.after(panel);
	};
	const inlineEventPanel = document.querySelector('[data-mi-event-inline-panel]');
	if (inlineEventPanel) {
	  const grid = inlineEventPanel.closest('.mi-event-grid');
	  const eventId = inlineEventPanel.dataset.miEventId;
	  const selectedCard = grid?.querySelector(`.mi-event-card[data-mi-event-id="${eventId}"]`)?.closest('.mi-event-card-shell');
	  if (grid && selectedCard) {
		placeEventPanel(inlineEventPanel, selectedCard);
	  }
	}
