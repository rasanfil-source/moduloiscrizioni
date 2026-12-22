function renderLoadedSummary() {
  const loaded = persone.filter(p => p.loaded);
  summaryBox.innerHTML = loaded.map(p =>
    `<div class="summary-line">👤 ${escapeHtml(p.cognome)} ${escapeHtml(p.nome)}</div>`
  ).join('');
}


// ─── BREAKDOWN LIVE ──────────────────────────────────────────────────────────
/**
 * Aggiorna il riepilogo costi in tempo reale ogni volta che:
 * - viene caricata una prenotazione
 * - viene spuntato/tolto un transfer
 */
function updateLiveBreakdown() {
  cancelLivePreview();
  const loaded=persone.filter(p=>p.loaded);renderLoadedSummary();
  if(!loaded.length){breakdownBox.style.display='none';totalBox.style.display='none';emailSection.style.display='none';return;}
  let total=0,paid=0,deposit=0,depositPaid=0,depositDue=0,saldoDue=0,balance=0,balancePending=false;const lines=new Map();
  loaded.forEach(p=>{const d=p.model;const choices=getTransfer(p.cardEl);let subtotal=d.fixed;
    d.locked.forEach(o=>lines.set(o.name,(lines.get(o.name)||0)+o.price));
    const base=d.fixed-d.locked.reduce((sum,o)=>sum+o.price,0);if(base)lines.set('Quota base e rettifiche',(lines.get('Quota base e rettifiche')||0)+base);
    d.services.forEach(s=>{if(choices[s.code]){subtotal+=s.price;lines.set(s.name,(lines.get(s.name)||0)+s.price);}});
    const cap=Math.min(Math.max(0,subtotal),d.deposit||0);
    total+=subtotal;paid+=d.paid;deposit+=cap;depositPaid+=Math.min(cap,d.paid);depositDue+=Math.max(0,cap-d.paid);
    if (d.balancePending) balancePending=true;
    else { saldoDue+=Math.max(0,subtotal-Math.max(cap,d.paid));balance+=Math.max(0,subtotal-d.paid); }
  });
  showAmounts({total,paid,deposit,depositPaid,depositDue,saldoDue,balance,balancePending},lines);
  scheduleLivePreview(loaded);
  emailSection.style.display='block';setBookingStatus('editing');
}

// Alias per retrocompatibilità con loadPartnerCard() e altri punti
function updatePartialTotal() { updateLiveBreakdown(); }


// ─── BANNER RICALCOLO ────────────────────────────────────────────────────────
function showRecalcBanner() {
  clearCalcButtonsHideTimer();
  recalcNeeded = true;
  recalcBanner.classList.add('active');
  setCalcButtons({ display: 'block', text: LABELS.recalc, disabled: false });
  btnPay.disabled  = true;
  totalBox.classList.add('stale');
  updateStepper();
}

function hideRecalcBanner() {
  recalcNeeded = false;
  recalcBanner.classList.remove('active');
  totalBox.classList.remove('stale');
  updateStepper();
}

function onOptionsChanged() {
  if(_calcInProgress||_pendingBalanceSave)return;
  const confirmed=!!lastCalcResult;lastCalcResult=null;_pendingBalanceSave=null;updateLiveBreakdown();actionSection.style.display='none';btnPay.disabled=true;
  setCalcButtons({text:confirmed?LABELS.recalc:LABELS.calc,display:'block',disabled:false});
  if(confirmed)showRecalcBanner();setGlobalStatus('','');
}
