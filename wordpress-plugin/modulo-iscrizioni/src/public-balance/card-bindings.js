// ─── GESTIONE CARD ────────────────────────────────────────────────────────────
function setSearchBtnVisible(card, visible) {
  const btn = card.querySelector('.btn-search-person');
  if (!btn) return;
  const col = btn.closest('.field-col');
  btn.style.display = visible ? '' : 'none';
  if (col) col.style.display = visible ? '' : 'none';
}

function bindLookupEvents(card, index) {
  if (card.dataset.lookupBound === 'true') return;

  const cognomeInp = card.querySelector('.person-cognome');
  const nomeInp    = card.querySelector('.person-nome');
  const searchBtn  = card.querySelector('.btn-search-person');

  const trigger = () => debouncedLookup(card, index, 0);
  const onEnter = e => { if (e.key === 'Enter') { e.preventDefault(); trigger(); } };

  searchBtn?.addEventListener('click', trigger);
  cognomeInp.addEventListener('keydown', onEnter);
  nomeInp.addEventListener('keydown', onEnter);

  cognomeInp.addEventListener('blur', () => {
    cognomeInp.value = capitalize(cognomeInp.value);
  });
  nomeInp.addEventListener('blur', () => {
    if (!nomeInp.hasAttribute('readonly'))
      nomeInp.value = capitalize(nomeInp.value);
  });

  // Modifica cognome → reset se non locked
  cognomeInp.addEventListener('input', () => {
    const p = persone.find(p => p.index === index);
    if (p?.loaded) return;
    cancelLookup(index);
    resetCard(card, index);
  });

  // Modifica nome → solo pulizia errore, non reset completo
  nomeInp.addEventListener('input', () => {
    const p = persone.find(p => p.index === index);
    if (p?.loaded) return;
    cancelLookup(index);
    // Il nome digitato sostituisce una selezione precedente, anche dopo un timeout.
    if (p) p.candidate = null;
    setCardStatus(card, '', '');
    nomeInp.classList.remove('has-error');
  });

  card.dataset.lookupBound = 'true';
}
