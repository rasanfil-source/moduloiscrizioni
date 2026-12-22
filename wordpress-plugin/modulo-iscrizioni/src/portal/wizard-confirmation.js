    let index = Math.min(steps.length - 1, Math.max(0, Number.parseInt(form.dataset.miInitialStep || '0', 10) || 0));
	const renderConfirmationPreview = () => {
	  const subjectInput = form.querySelector('[name="confirmation_email_subject"]');
	  const textInput = form.querySelector('[name="confirmation_email_text"]');
	  const subjectPreview = form.querySelector('[data-mi-confirmation-subject]');
	  const textPreview = form.querySelector('[data-mi-confirmation-text]');
	  if (!subjectInput || !textInput || !subjectPreview || !textPreview) return;
	  const replacements = {
		'{{sottoscrittore.nome_completo}}': 'Nome di chi sottoscrive l’iscrizione',
		'{{sottoscrittore.nome}}': 'Solo nome di chi sottoscrive l’iscrizione',
		'{{evento.titolo}}': form.querySelector('[name="title"]')?.value || 'Titolo dell’evento',
		'{{evento.data}}': form.querySelector('[name="starts_at"]')?.value || 'Data da definire',
		'{{evento.luogo}}': form.querySelector('[name="location"]')?.value || 'Luogo da definire',
		'{{ordine.codice}}': 'Codice assegnato all’iscrizione',
		'{{ordine.riepilogo}}': 'Riepilogo dei partecipanti e delle scelte',
		'{{ordine.riepilogo_economico}}': 'Riepilogo delle quote',
		'{{pagamento.riepilogo}}': 'Totale, caparra ed eventuale saldo',
		'{{pagamento.scelta}}': 'Scelta di pagamento',
		'{{pagamento.istruzioni}}': 'IBAN, intestatario e modalità disponibili',
		'{{pagamento.scadenza}}': 'Scadenza del versamento',
		'{{pagamento.causale}}': 'Codice da indicare nella causale',
		'{{pagamento.link_carta}}': 'Collegamento per pagare con carta',
	  };
	  const fill = (value) => Object.entries(replacements).reduce((result, [placeholder, replacement]) => result.split(placeholder).join(replacement), value);
	  if (form.querySelector('[name="mi_confirmation_mode"]')?.value === 'standard') {
		subjectPreview.textContent = 'Conferma standard';
		textPreview.textContent = 'Il messaggio riporta i dati della prenotazione e le eventuali istruzioni di pagamento in base alla quota dovuta.';
		return;
	  }
	  subjectPreview.textContent = fill(subjectInput.value);
	  textPreview.textContent = fill(textInput.value);
	};
	const paymentEmailPlaceholders = ['{{ordine.riepilogo_economico}}', '{{pagamento.riepilogo}}', '{{pagamento.scelta}}', '{{pagamento.istruzioni}}', '{{pagamento.scadenza}}', '{{pagamento.causale}}', '{{pagamento.link_carta}}'];
	const removeFreePaymentEmailReferences = (text) => text
	  .split(/\r?\n/)
	  .filter((line) => !paymentEmailPlaceholders.some((placeholder) => line.includes(placeholder)))
	  .join('\n')
	  .replace(/\n{3,}/g, '\n\n')
	  .trim();
