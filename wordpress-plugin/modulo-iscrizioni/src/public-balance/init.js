// ─── INIT ─────────────────────────────────────────────────────────────────────
addPersonCard();

async function loadPrefilledBooking() {
  const configured = Array.isArray(MIBalance.prefill?.people) && MIBalance.prefill.people.length
    ? MIBalance.prefill.people
    : (MIBalance.prefill?.cognome ? [MIBalance.prefill] : []);
  for (const source of configured) {
    if (persone.some(person => person.loaded && person.row === Number(source.row))) continue;
    const person = persone.find(candidate => !candidate.loaded && !candidate.cardEl.querySelector('.person-cognome').value) || addPersonCard();
    const card = person?.cardEl;
    if (!card) continue;
    card.querySelector('.person-cognome').value = source.cognome || '';
    card.querySelector('.person-nome').value = source.nome || '';
    person.candidate = Number(source.row) || null;
    await lookupPersona(card, person.index);
  }
}

loadPrefilledBooking();

btnAdd.addEventListener('click', addPersonCard);
btnCalc.addEventListener('click', confermaEInvia);
btnCalcDesktop?.addEventListener('click', confermaEInvia);
btnPay.addEventListener('click', openPayPopup);
document.getElementById('popupOpenBtn')?.addEventListener('click', openCardPayment);
document.getElementById('ibanCloseBtn')?.addEventListener('click', closeModal);
document.addEventListener('keydown', onGlobalEnterShortcut);

// Warm-up dopo che la prima card è stata creata e i bottoni esistono nel DOM
if (desktopShortcut) desktopShortcut.style.display = '';
