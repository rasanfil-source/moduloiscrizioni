  const outputStatus = (control) => {
	let status = control?.nextElementSibling;
	if (!status || !status.classList.contains('mi-output-copy-status')) {
	  status = document.createElement('p');
	  status.className = 'mi-output-copy-status';
	  status.setAttribute('role', 'status');
	  status.setAttribute('aria-live', 'polite');
	  control?.after(status);
	}
	return status;
  };

	const bindCopyButtons = (root = document) => root.querySelectorAll('[data-mi-copy]').forEach((copyButton) => {
	if (copyButton.dataset.miCopyBound === '1') return;
	copyButton.dataset.miCopyBound = '1';
	copyButton.addEventListener('click', async () => {
	  if (copyButton.getAttribute('aria-busy') === 'true') return;
	  const copyControl = copyButton.closest('.mi-output-copy') || copyButton.closest('.mi-output-copy-action');
	  const copyInput = copyControl?.querySelector('input');
	  const value = copyButton.dataset.miCopy || copyInput?.value || '';
	  const status = outputStatus(copyControl);
	  copyButton.setAttribute('aria-busy', 'true');
	  copyButton.disabled = true;
	  try {
		if (!navigator.clipboard?.writeText) throw new Error('clipboard-unavailable');
		await navigator.clipboard.writeText(value);
		status.classList.remove('is-error');
		if (copyButton.dataset.miCopySuccessLabel) {
		  copyButton.textContent = copyButton.dataset.miCopySuccessLabel;
		  status.textContent = '';
		} else {
		  status.textContent = 'Copiato negli appunti.';
		}
	  } catch (error) {
		if (copyInput) { copyInput.focus(); copyInput.select(); }
		status.classList.add('is-error');
		status.textContent = 'Copia automatica non disponibile. Il testo è selezionato: usa Ctrl+C oppure il comando Copia del dispositivo.';
	  } finally {
		copyButton.removeAttribute('aria-busy');
		copyButton.disabled = false;
	  }
	});
	});
	bindCopyButtons();

	const bindShareButtons = (root = document) => root.querySelectorAll('[data-mi-share]').forEach((shareButton) => {
	if (shareButton.dataset.miShareBound === '1') return;
	shareButton.dataset.miShareBound = '1';
	shareButton.addEventListener('click', async () => {
	  if (shareButton.getAttribute('aria-busy') === 'true') return;
	  const shareControl = shareButton.closest('.mi-output-copy');
	  const shareInput = shareControl?.querySelector('input');
	  const url = shareButton.dataset.miShare || shareInput?.value || '';
	  const title = shareButton.dataset.miShareTitle || 'Iscrizione all’evento';
	  const status = outputStatus(shareControl);
	  shareButton.setAttribute('aria-busy', 'true');
	  shareButton.disabled = true;
	  try {
		if (navigator.share) {
		  await navigator.share({ title, text: `Iscriviti a ${title}`, url });
		  status.classList.remove('is-error');
		  status.textContent = 'Condivisione completata.';
		} else {
		  if (!navigator.clipboard?.writeText) throw new Error('condivisione-non-disponibile');
		  await navigator.clipboard.writeText(url);
		  status.classList.remove('is-error');
		  status.textContent = 'Le modalità di condivisione non sono disponibili su questo dispositivo. Il link è stato copiato.';
		}
	  } catch (error) {
		if (error?.name === 'AbortError') {
		  status.classList.remove('is-error');
		  status.textContent = 'Condivisione annullata.';
		} else {
		  if (shareInput) { shareInput.focus(); shareInput.select(); }
		  status.classList.add('is-error');
		  status.textContent = 'Condivisione non disponibile. Il link è selezionato e può essere copiato manualmente.';
		}
	  } finally {
		shareButton.removeAttribute('aria-busy');
		shareButton.disabled = false;
	  }
	});
	});
	bindShareButtons();
