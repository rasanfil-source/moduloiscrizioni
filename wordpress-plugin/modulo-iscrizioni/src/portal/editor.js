	const descriptionField = document.querySelector('.mi-event-wizard textarea[name="description"]');
	if (descriptionField) {
	  const applyDescriptionBold = () => {
		const value = descriptionField.value;
		const start = descriptionField.selectionStart;
		const end = descriptionField.selectionEnd;
		const before = value.slice(0, start);
		const selected = value.slice(start, end);
		const after = value.slice(end);
		let nextValue; let selectionStart; let selectionEnd;
		if (start === end) {
		  nextValue = before + '****' + after;
		  selectionStart = selectionEnd = start + 2;
		} else if (before.endsWith('**') && after.startsWith('**')) {
		  nextValue = before.slice(0, -2) + selected + after.slice(2);
		  selectionStart = start - 2; selectionEnd = end - 2;
		} else if (selected.startsWith('**') && selected.endsWith('**')) {
		  nextValue = before + selected.slice(2, -2) + after;
		  selectionStart = start; selectionEnd = end - 4;
		} else {
		  nextValue = before + '**' + selected + '**' + after;
		  selectionStart = start + 2; selectionEnd = end + 2;
		}
		if (nextValue.length > descriptionField.maxLength) {
		  const caption = descriptionField.closest('.mi-wizard-step')?.querySelector('.mi-description-format small');
		  if (caption) { const original = caption.textContent; caption.textContent = 'Non c’è spazio sufficiente per aggiungere il grassetto.'; window.setTimeout(() => { caption.textContent = original; }, 1800); }
		  return;
		}
		descriptionField.value = nextValue;
		descriptionField.focus();
		descriptionField.setSelectionRange(selectionStart, selectionEnd);
		descriptionField.dispatchEvent(new Event('input', { bubbles: true }));
	  };
	  document.querySelectorAll('.mi-event-wizard [data-mi-description-bold]').forEach((button) => button.addEventListener('click', applyDescriptionBold));
	  descriptionField.addEventListener('keydown', (event) => {
		if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'b') { event.preventDefault(); applyDescriptionBold(); }
	  });
	}

	document.addEventListener('click', (event) => {
	  const opener = event.target.closest('[data-mi-cancel-dialog-open]');
	  if (opener) {
		const dialog = document.getElementById(opener.dataset.miCancelDialogOpen);
		if (dialog?.showModal) dialog.showModal();
		return;
	  }
	  const closer = event.target.closest('[data-mi-cancel-dialog-close]');
	  if (closer) closer.closest('dialog')?.close();
	});

  document.querySelectorAll('textarea[data-mi-max-lines]').forEach((field) => {
	const maximum = Math.max(1, Number(field.dataset.miMaxLines) || 6);
	field.addEventListener('input', () => {
	  const lines = field.value.split(/\r?\n/);
	  field.setCustomValidity(lines.length > maximum ? 'Puoi inserire al massimo ' + maximum + ' righe.' : '');
	});
  });
