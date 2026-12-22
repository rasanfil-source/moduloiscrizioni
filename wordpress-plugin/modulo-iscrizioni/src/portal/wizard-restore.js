    const wizardRestoreStorageKey = 'mi-event-wizard-restore';
    const wizardRestoreRequested = new URLSearchParams(window.location.search).get('mi_wizard_restore') === '1';
    const captureWizardState = () => {
      const fields = {};
      let fileSelected = false;
      [...form.elements].forEach((field) => {
        if (!field.name || ['mi_portal_action', 'mi_portal_nonce', 'event_id', 'event_edit_version', 'economic_change_detected', 'economic_change_confirmed'].includes(field.name)) return;
        if (field.type === 'file') { fileSelected = fileSelected || Boolean(field.files?.length); return; }
        if (!fields[field.name]) fields[field.name] = [];
        const state = { value: field.value };
        if (field.type === 'checkbox' || field.type === 'radio') state.checked = field.checked;
        if (field.tagName === 'SELECT' && field.multiple) state.selected = [...field.selectedOptions].map((option) => option.value);
        fields[field.name].push(state);
      });
      return { fields, fileSelected, step: index };
    };
    const restoreWizardState = () => {
      if (!wizardRestoreRequested) { try { sessionStorage.removeItem(wizardRestoreStorageKey); } catch (_) {} return; }
      let state = null;
      try { state = JSON.parse(sessionStorage.getItem(wizardRestoreStorageKey) || 'null'); } catch (_) {}
      try { sessionStorage.removeItem(wizardRestoreStorageKey); } catch (_) {}
      if (state?.fields) {
        [
          { field: 'extra_service_label[]', list: '[data-mi-extra-list]', template: '[data-mi-extra-template]', row: '.mi-extra-service' },
          { field: 'bus_route_code[]', list: '[data-mi-bus-routes-list]', template: '[data-mi-bus-route-template]', row: '.mi-bus-route' },
        ].forEach(({ field, list: listSelector, template: templateSelector, row }) => {
          const list = form.querySelector(listSelector);
          const template = form.querySelector(templateSelector);
          const wanted = state.fields[field]?.length;
          if (!list || !template || !Number.isInteger(wanted)) return;
          while (list.querySelectorAll(row).length < wanted) list.append(template.content.firstElementChild.cloneNode(true));
          while (list.querySelectorAll(row).length > wanted) list.querySelector(row + ':last-of-type')?.remove();
        });
        Object.entries(state.fields).forEach(([name, values]) => {
          const controls = [...form.elements].filter((field) => field.name === name);
          values.forEach((saved, index) => {
            const field = controls[index];
            if (!field) return;
            if (field.type === 'checkbox' || field.type === 'radio') field.checked = Boolean(saved.checked);
            else if (field.tagName === 'SELECT' && field.multiple) [...field.options].forEach((option) => { option.selected = (saved.selected || []).includes(option.value); });
            else if (typeof saved.value === 'string') field.value = saved.value;
          });
        });
      }
      const restoreUrl = new URL(window.location.href);
      restoreUrl.searchParams.delete('mi_wizard_restore');
      window.history.replaceState(null, '', restoreUrl.href);
      if (state?.fileSelected) {
        const status = form.querySelector('[data-mi-image-status]');
        if (status) status.textContent = 'Per sicurezza, seleziona di nuovo il file immagine: il browser non può ripristinarlo.';
      }
      if (Number.isInteger(state?.step)) {
        index = Math.min(steps.length - 1, Math.max(0, state.step));
      }
    };
