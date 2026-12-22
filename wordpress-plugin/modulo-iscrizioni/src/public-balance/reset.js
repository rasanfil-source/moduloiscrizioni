// ─── REIMPOSTA TUTTO ─────────────────────────────────────────────────────────
function resetAll() {
  if(_calcInProgress||_pendingBalanceSave)return;
  // Rimuove tutte le card tranne la prima, poi resetta quella
  while (persone.length > 1) removeCard(persone[persone.length - 1].index);
  if (persone.length === 1) unlockCard(persone[0].cardEl, persone[0].index);
  if (emailInput) {emailInput.value = '';delete emailInput.dataset.registeredMask;emailInput.readOnly=false;emailInput.type='email';}
  document.getElementById('resetLink').style.display = 'none';
  const lbl = document.getElementById('totalBoxLabel');
  if (lbl) lbl.textContent = 'Saldo stimato da versare:';
  setBookingStatus(null);
}

function resetCalcState() {
  if(_pendingBalanceSave)return;
  cancelLivePreview();
  clearCalcButtonsHideTimer();lastCalcResult=null;_pendingBalanceSave=null;btnPay.disabled=true;actionSection.style.display='none';
  paymentMethodsSection.hidden=true;
  const loaded=persone.filter(p=>p.loaded);summaryBox.textContent=loaded.length?'':LABELS.lookupHint;
  if(loaded.length){setCalcButtons({text:LABELS.calc,display:'block',disabled:false});updateLiveBreakdown();setBookingStatus('editing');}
  else{setCalcButtons({display:'none',disabled:false});setBookingStatus(null);breakdownBox.style.display='none';totalBox.style.display='none';financialSummary.hidden=true;emailSection.style.display='none';}
  hideRecalcBanner();setGlobalStatus('','');
}


// ─── SALVA TRANSFER ──────────────────────────────────────────────────────────


// salvaEInvia() rimossa — il flusso è ora gestito da confermaEInvia()
// che calcola, salva e invia email in un unico passaggio.
