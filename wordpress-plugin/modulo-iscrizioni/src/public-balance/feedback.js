// ─── FLASH VALORE ─────────────────────────────────────────────────────────────
function flashValue(el) {
  if (!el) return;
  el.classList.remove('value-flash');
  // reflow per re-triggerare l'animazione
  void el.offsetWidth;
  el.classList.add('value-flash');
}

function setTextFlash(id, text) {
  const el = document.getElementById(id);
  if (!el) return;
  const changed = el.textContent !== text;
  el.textContent = text;
  if (changed) flashValue(el);
}

// ─── STATO PRENOTAZIONE ───────────────────────────────────────────────────────
function setBookingStatus(state) {
  const el = document.getElementById('bookingStatus');
  if (!el) return;
  if (!state) { el.style.display = 'none'; el.textContent = ''; return; }
  el.style.display = 'block';
  el.className = '';
  if (state === 'editing') {
    el.classList.add('editing');
    el.innerHTML = '● Modifica delle opzioni';
  } else if (state === 'confirmed') {
    el.classList.add('confirmed');
    el.innerHTML = '✔ Scelte registrate<br><span style="font-weight:400;font-size:.78rem;">In attesa di pagamento</span>';
  }
}
