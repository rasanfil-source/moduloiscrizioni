    const linkChoices = form.querySelectorAll('[name="event_link_mode"]');
    const updateLinkChoice = () => {
      const permanent = form.querySelector('[name="event_link_mode"]:checked')?.value === 'PERMANENT';
      const select = form.querySelector('[data-mi-event-group-link]');
      const hasLinks = select && Array.from(select.options).some(o => o.value && !o.disabled);
      const panel = form.querySelector('[data-mi-event-group-link-panel]');
      if (panel) panel.hidden = !permanent;
      if (select) { select.disabled = !permanent || !hasLinks; select.required = permanent; select.setCustomValidity(permanent && !hasLinks ? 'Configura prima un link permanente nella sezione Gruppi.' : ''); if(permanent && !hasLinks) select.disabled=false; }
      const individual = form.querySelector('[data-mi-individual-link]');
      if (individual) { individual.hidden = permanent; individual.querySelector('input').disabled = permanent; }
    };
    linkChoices.forEach(choice => choice.addEventListener('change', () => { updateLinkChoice(); show(); }));
    form.querySelector('[data-mi-event-group-link]')?.addEventListener('change', show);
    form.querySelector('[name="activity_id"]')?.addEventListener('change', updateLinkChoice);
    updateLinkChoice();
    const pricing = form.querySelector('[data-mi-pricing]');
	const updateLogoGroupLabel = () => {
	  const group = form.querySelector('[name="activity_id"]');
	  const label = form.querySelector('[data-mi-email-logo-label]');
	  if (label) label.textContent = 'Logo nelle email (' + (group?.value ? 'Gruppo ' + group.selectedOptions[0].textContent.trim() : 'Parrocchia') + ')';
	};
	form.querySelector('[name="activity_id"]')?.addEventListener('change', updateLogoGroupLabel);
	updateLogoGroupLabel();
	// Non mostrare un recapito email che il backend non salva.
	form.querySelector('[name="event_email_contact"]')?.closest('label')?.remove();
	const bindEmailAppearanceToggle = (name) => {
	  const checkbox = form.querySelector(`[name="${name}"]`);
	  const panel = checkbox?.closest('label')?.nextElementSibling;
	  if (!checkbox || !panel) return;
	  const update = () => {
	    panel.hidden = !checkbox.checked;
	    panel.querySelectorAll('input,select,textarea').forEach((field) => { field.disabled = !checkbox.checked; });
	  };
	  checkbox.addEventListener('change', update);
	  update();
	};
	['event_email_identity_enabled', 'event_email_colors_enabled', 'event_email_banner_enabled'].forEach(bindEmailAppearanceToggle);
