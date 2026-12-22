    const overnight = form.querySelector('[data-mi-overnight]');
    const rooms = form.querySelector('[data-mi-accommodations]');
    const management = rooms?.querySelector('[data-mi-accommodation-management]');
    const inventoryBox = rooms?.querySelector('[data-mi-accommodation-inventory]');
    const rowTemplate = rooms?.querySelector('[data-mi-inventory-row]');
    if (management && inventoryBox && rowTemplate) {
      const mode = form.dataset.miAccommodationManagementMode === 'PREBOOKED' ? 'PREBOOKED' : 'ON_DEMAND';
      management.querySelector('input[value="'+mode+'"]').checked = true;
      const requiredInput = inventoryBox.querySelector('[name="room_required"]');
      requiredInput.checked = form.dataset.miRoomRequired === '1';

      const savedInvMode = form.dataset.miAccommodationInventoryMode || '';
      if (['KNOWN', 'DEFERRED'].includes(savedInvMode)) {
        inventoryBox.querySelector('input[name="accommodation_inventory_mode"][value="' + savedInvMode + '"]').checked = true;
      }
      let savedQty = {}, requiredQty = {};
      try { savedQty = JSON.parse(form.dataset.miAccommodationQuantities || '{}') || {}; } catch (_) { savedQty = {}; }
      try { requiredQty = JSON.parse(form.dataset.miAccommodationRequired || '{}') || {}; } catch (_) { requiredQty = {}; }

      const renderInventoryTable = () => {
        const tbody = inventoryBox.querySelector('[data-mi-inventory-rows]');
        const selected = new Set([...rooms.querySelectorAll('[data-mi-accommodation]:checked')].map(el => el.value));
        const rows = [];
        if (selected.has('SINGOLA')) rows.push({ key: 'SINGOLA', label: 'Singola', factor: 1 });
        if (selected.has('DOPPIA_SEPARATI') || selected.has('DOPPIA_MATRIMONIALE')) rows.push({ key: 'DOPPIA', label: 'Doppia (matrimoniale e letti separati)', factor: 2 });
        if (selected.has('TRIPLA')) rows.push({ key: 'TRIPLA', label: 'Tripla', factor: 3 });
        if (selected.has('MULTIPLA')) rows.push({ key: 'MULTIPLA_BEDS', label: 'Multipla (posti letto complessivi)', factor: 1, bedsOnly: true });
        tbody.querySelectorAll('input[name^="accommodation_qty["]').forEach(inp => {
          const m = inp.name.match(/\[([A-Z_]+)\]$/);
          if (m && inp.value !== '') savedQty[m[1]] = inp.value;
        });
        tbody.replaceChildren(...rows.map(r => {
          const tr = rowTemplate.content.firstElementChild.cloneNode(true);
          tr.cells[0].textContent = r.label;
          const input = tr.querySelector('input');
          input.name = 'accommodation_qty[' + r.key + ']';
          input.dataset.miQtyKey = r.key;
          input.dataset.miQtyLabel = r.label;
          input.dataset.miQtyFactor = String(r.factor);
          input.dataset.miQtyBedsOnly = r.bedsOnly ? '1' : '0';
          input.defaultValue = savedQty[r.key] ?? '';
          return tr;
        }));
        updateInventoryTotals();
      };

      const updateInventoryTotals = () => {
        let totalRooms = 0, totalBeds = 0;
        const warnings = [];
        inventoryBox.querySelectorAll('[data-mi-inventory-rows] tr').forEach(tr => {
          const inp = tr.querySelector('input');
          const n = Math.max(0, Number.parseInt(inp.value, 10) || 0);
          const factor = Number(inp.dataset.miQtyFactor) || 1;
          const beds = n * factor;
          tr.querySelector('[data-mi-qty-beds]').textContent = String(beds);
          if (inp.dataset.miQtyBedsOnly !== '1') totalRooms += n;
          totalBeds += beds;
          const req = Number(requiredQty[inp.dataset.miQtyKey] || 0);
          if (req > 0 && n < req) {
            const diff = req - n;
            const unit = inp.dataset.miQtyBedsOnly === '1' ? 'posti' : 'camere';
            warnings.push(inp.dataset.miQtyLabel + ': impegnate ' + req + ', indicate ' + n + ' (mancano ' + diff + ' ' + unit + ').');
          }
        });
        inventoryBox.querySelector('[data-mi-inventory-total-rooms]').textContent = String(totalRooms);
        inventoryBox.querySelector('[data-mi-inventory-total-beds]').textContent = String(totalBeds);
        const preview = inventoryBox.querySelector('[data-mi-inventory-preview]');
        if (warnings.length) {
          const prefix = savedInvMode === 'KNOWN'
            ? 'Riduzione non consentita sotto gli impegni già assunti: '
            : 'Confronto con le preferenze già raccolte (eccedenze da gestire in Gestione camere dopo il salvataggio): ';
          preview.textContent = prefix + warnings.join(' ');
          preview.hidden = false;
        } else {
          preview.hidden = true;
          preview.textContent = '';
        }
      };

      const updateInventoryVisibility = () => {
        const active = pricing?.value === 'CALCULATED' && overnight?.checked && management.querySelector('input[name="accommodation_management"]:checked')?.value === 'PREBOOKED';
        inventoryBox.hidden = !active;
        const modeRadios = [...inventoryBox.querySelectorAll('input[name="accommodation_inventory_mode"]')];
        modeRadios.forEach(r => { r.disabled = !active; r.required = active && !(mode === 'PREBOOKED' && !savedInvMode && Number(form.elements.event_id.value)); });
        const invMode = active ? (inventoryBox.querySelector('input[name="accommodation_inventory_mode"]:checked')?.value || '') : '';
        inventoryBox.querySelector('[data-mi-inventory-deferred-note]').hidden = invMode !== 'DEFERRED';
        const tableWrap = inventoryBox.querySelector('[data-mi-inventory-table]');
        tableWrap.hidden = invMode !== 'KNOWN';
        tableWrap.querySelectorAll('input').forEach(inp => { inp.disabled = invMode !== 'KNOWN'; inp.required = invMode === 'KNOWN'; });
        requiredInput.closest('label').hidden = !invMode;
        requiredInput.disabled = !invMode;
        if (invMode === 'KNOWN') {
          renderInventoryTable();
          tableWrap.querySelectorAll('input').forEach(input => { input.required = true; });
        }
      };

      management.addEventListener('change', updateInventoryVisibility);
      inventoryBox.addEventListener('change', e => { if(e.target.name==='accommodation_inventory_mode') updateInventoryVisibility(); });
      inventoryBox.addEventListener('input', e => { if (e.target.matches('input[name^="accommodation_qty["]')) updateInventoryTotals(); });
      rooms.querySelectorAll('[data-mi-accommodation]').forEach(el => el.addEventListener('change', () => { if (!inventoryBox.querySelector('[data-mi-inventory-table]').hidden) renderInventoryTable(); }));
      overnight?.addEventListener('change', updateInventoryVisibility);
      pricing?.addEventListener('change', updateInventoryVisibility);
      updateInventoryVisibility();
    }
    const updateOvernight = () => {
      const servicePricing = pricing?.value === 'CALCULATED';
      rooms.hidden = !servicePricing || !overnight.checked;
      if (!overnight.checked) rooms.querySelectorAll('[data-mi-accommodation]').forEach((input) => { input.checked = false; });
	  rooms.querySelectorAll('[data-mi-accommodation]').forEach((accommodation) => {
		const price = accommodation.closest('.mi-accommodation-fee')?.querySelector('input[name^="accommodation_price"]');
		if (!price) return;
		const active = servicePricing && overnight.checked && accommodation.checked;
		price.disabled = !active;
		price.required = active;
		if (!accommodation.checked) price.value = '';
	  });
    };
    if (overnight) {
      overnight.addEventListener('change', updateOvernight);
      updateOvernight();
    }
	form.querySelectorAll('[data-mi-accommodation]').forEach((accommodation) => accommodation.addEventListener('change', updateOvernight));
