// ─── STEPPER ─────────────────────────────────────────────────────────────────
function updateStepper() {
  const steps      = document.querySelectorAll('#stepper .step');
  const loadedN    = persone.filter(p => p.loaded).length;
  const step1Done  = loadedN > 0;
  const step3Done  = !!lastCalcResult && !recalcNeeded;
  const active     = step3Done ? 3 : step1Done ? 2 : 1;

  steps.forEach(el => {
    const n = +el.dataset.step;
    el.classList.remove('is-active', 'is-done', 'is-stale');
    if ((n === 1 && step1Done) || (n === 2 && step1Done) || (n === 3 && step3Done))
      el.classList.add('is-done');
    if (n === active)        el.classList.add('is-active');
    if (n === 3 && recalcNeeded) el.classList.add('is-stale');
  });

  const dot3 = document.querySelector('#stepper .step[data-step="3"] .step-dot');
  if (dot3) dot3.textContent = recalcNeeded ? '!' : (step3Done ? '✓' : '3');
}

updateStepper();


// ─── STATUS HELPERS ──────────────────────────────────────────────────────────
function setGlobalStatus(type, msg) {
  globalStatus.innerHTML  = msg;
  globalStatus.className  = 'status' + (type ? ` ${type}` : '');
}

function setCardStatus(card, type, msg) {
  const el       = card.querySelector('.person-status');
  el.innerHTML   = msg;
  el.className   = 'status person-status' + (type ? ` ${type}` : '');
}


// ─── CALC BUTTONS ────────────────────────────────────────────────────────────
function setCalcButtons({ text, display, disabled }) {
  const isMobile = window.matchMedia('(max-width: 900px)').matches;

  calcButtons.forEach(btn => {
    if (text    != null) btn.textContent = text;
    if (display != null) btn.style.display = display;
    if (disabled!= null) btn.disabled = disabled;
  });

  if (display != null) {
    const show = calcVisible = display === 'block';
    if (isMobile && calcBtnContainer) {
      calcBtnContainer.classList.toggle('active', show);
      document.body.classList.toggle('has-mobile-cta', show);
    }
    if (desktopShortcut) desktopShortcut.style.display = (show && !isMobile) ? 'block' : 'none';
  }
}

function clearCalcButtonsHideTimer() {
  if (_calcButtonsHideTimer != null) {
    clearTimeout(_calcButtonsHideTimer);
    _calcButtonsHideTimer = null;
  }
}
