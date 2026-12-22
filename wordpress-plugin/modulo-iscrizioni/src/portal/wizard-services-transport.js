	const serviceUpdaters = [];
	form.querySelectorAll('[data-mi-service-fee]').forEach((service) => {
	  const price = service.closest('.mi-service-fee')?.querySelector('input[name^="service_price"]');
	  const updateService = () => {
		if (!price) return;
        price.closest('label').hidden = !service.checked;
		const active = pricing?.value === 'CALCULATED' && service.checked && Boolean(form.querySelector('[data-mi-accessory-enabled]')?.checked);
		price.disabled = !active;
		price.required = active;
		if (!service.checked) price.value = '';
	  };
	  serviceUpdaters.push(updateService);
	  service.addEventListener('change', updateService);
	  updateService();
	});
	const busRoutes = form.querySelector('[data-mi-bus-routes]');
	const busRoutesList = form.querySelector('[data-mi-bus-routes-list]');
	const busRouteTemplate = form.querySelector('[data-mi-bus-route-template]');
	const busEnabled = form.querySelector('[data-mi-bus-enabled]');
	const travelEnabled = form.querySelector('[name="travel_enabled"]');
	const transportNone = form.querySelector('[data-mi-transport-none]');
	const savedBusIds = [...form.querySelectorAll('[name="bus_route_id[]"]')].map(field => field.value).filter(Boolean);
	const updateBusRoutes = () => {
	  const active = pricing?.value === 'CALCULATED';
      // La modalità temporanea non modifica la scelta salvata.
	  const extra = form.querySelector('[data-mi-extra-services]');
	  if(extra){extra.hidden=!active;extra.querySelectorAll('input,select').forEach(input=>{input.disabled=!active;});}
	  const panel = form.querySelector('[data-mi-bus-services]');
	  if (panel) panel.hidden = !active;
	  if (busEnabled) busEnabled.disabled = !active;
	  const enabled = active && Boolean(busEnabled?.checked);
	  if (busRoutes) busRoutes.hidden = !enabled;
	  busRoutes?.querySelectorAll('input,select').forEach((input) => {
	    const isPrice = input.name === 'bus_route_price[]';
	    input.disabled = !enabled;
	    if (isPrice) input.required = enabled && active;
	  });
	  form.querySelectorAll('[data-mi-bus-price-help]').forEach(note => {
	    note.hidden = !enabled;
	    note.textContent = 'La quota di ogni tratta si aggiunge ai servizi scelti.';
	  });
	};
	const addBusRoute = () => {
	  if (!busRouteTemplate || !busRoutesList || busRoutesList.children.length >= 12) return null;
	  const row = busRouteTemplate.content.firstElementChild.cloneNode(true);
	  row.querySelector('input[name="bus_route_price[]"]').value = '0,00';
	  busRoutesList.append(row);
	  updateBusRoutes();
	  return row;
	};
	const updateTransport = () => {
	  const enabled = Boolean(travelEnabled?.checked);
	  const details = form.querySelector('[data-mi-travel-settings-details]');
	  const priceMode = form.querySelector('[name="travel_price_mode"]');
	  if (details) {
	    details.hidden = !enabled;
	    details.querySelectorAll('input, select, textarea').forEach(input => { input.disabled = !enabled || (input.name === 'travel_price' && priceMode?.value !== 'FIXED'); });
	    const price = details.querySelector('[name="travel_price"]');
	    if (price) { price.closest('label').hidden = priceMode?.value !== 'FIXED'; price.required = enabled && priceMode?.value === 'FIXED'; }
	    const deadline = details.querySelector('[name="travel_deadline"]');
	    if (deadline) deadline.required = enabled;
	  }
	  form.querySelectorAll('[data-mi-travel-waitlist-notice]').forEach(note => { note.hidden = !enabled; });
	  const requiresTransportChoice = !enabled && !(pricing?.value === 'CALCULATED' && busEnabled?.checked);
	  if (transportNone) { transportNone.checked=requiresTransportChoice; transportNone.required=requiresTransportChoice; }
	  if (pricing?.value === 'CALCULATED' && busEnabled?.checked && !busRoutesList?.children.length) addBusRoute();
	  updateBusRoutes();
	};
	transportNone?.addEventListener('change', () => {
	  if (transportNone.checked) { if (travelEnabled) travelEnabled.checked = false; if (busEnabled) busEnabled.checked = false; }
	  updateTransport();
	});
	busEnabled?.addEventListener('change', updateTransport);
	travelEnabled?.addEventListener('change', updateTransport);
	form.querySelector('[name="travel_price_mode"]')?.addEventListener('change', updateTransport);
	updateTransport();
	form.querySelector('[data-mi-add-extra]')?.addEventListener('click',()=>{
	  const list=form.querySelector('[data-mi-extra-list]'),template=form.querySelector('[data-mi-extra-template]');
	  if(!list||!template||list.children.length>=20)return;
	  const row=template.content.firstElementChild.cloneNode(true);list.append(row);row.querySelector('input[name="extra_service_label[]"]').focus();
	});
	form.querySelector('[data-mi-extra-list]')?.addEventListener('click',event=>{event.target.closest('[data-mi-remove-extra]')?.closest('.mi-extra-service')?.remove();});
	form.querySelector('[data-mi-add-bus-route]')?.addEventListener('click', () => {
	  addBusRoute()?.querySelector('input[name="bus_route_code[]"]')?.focus();
	});
	busRoutesList?.addEventListener('click', (event) => {
	  const remove = event.target.closest('[data-mi-remove-bus-route]');
	  if (remove) { remove.closest('.mi-bus-route')?.remove(); updateTransport(); }
	});
    form.querySelectorAll('[data-mi-required]').forEach((required) => required.addEventListener('change', () => {
      const enabled = form.querySelector(`[data-mi-field="${required.dataset.miRequired}"]`);
      if (required.checked && enabled) enabled.checked = true;
    }));
    form.querySelectorAll('[data-mi-field]').forEach((enabled) => enabled.addEventListener('change', () => {
      const required = form.querySelector(`[data-mi-required="${enabled.dataset.miField}"]`);
      if (!enabled.checked && required) required.checked = false;
    }));
