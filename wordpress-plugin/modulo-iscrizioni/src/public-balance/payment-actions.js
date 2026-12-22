// ─── PAGA CON CARTA ──────────────────────────────────────────────────────────
async function openPayPopup() {
  if(!lastCalcResult)return;
  document.getElementById('popupImporto').textContent=formatEuro((lastCalcResult.nextDue||lastCalcResult.balance)/100);
  displayTransferReference('popupCausale',lastCalcResult.causale);
  openModal('payPopup');
}

async function copyPopupField(fieldId, btn) {
  const val = document.getElementById(fieldId).textContent;
  try {
    await navigator.clipboard.writeText(val);
    btn.textContent = '✅';
    btn.classList.add('copied');
    setTimeout(() => { btn.textContent = '📋'; btn.classList.remove('copied'); }, 2000);
  } catch {
    await window.MIDialog.copy('Copia manualmente:', val);
  }
}

document.getElementById('copyPaymentIban')?.addEventListener('click', async (event) => {
  const button=event.currentTarget;const value=document.getElementById('paymentIban')?.textContent||'';
  try{await navigator.clipboard.writeText(value);button.textContent='Copiato';setTimeout(()=>button.textContent='Copia IBAN',1800)}
  catch{await window.MIDialog.copy('Copia manualmente l’IBAN:',value)}
});
function displayTransferReference(id,reference){
  const field=document.getElementById(id);
  if(!field)return;
  field.textContent=reference||'';
  if(id==='popupCausale' && field.parentElement)field.parentElement.hidden=!reference||reference.includes('\n');
  field.style.whiteSpace='pre-line';
  const copy=id==='paymentReference'?document.getElementById('copyPaymentReference'):field.parentElement?.querySelector('button');
  if(copy)copy.hidden=!reference||reference.includes('\n');
}

document.getElementById('copyPaymentReference')?.addEventListener('click', async (event) => {
  const button=event.currentTarget;const value=document.getElementById('paymentReference')?.textContent||'';
  try{await navigator.clipboard.writeText(value);button.textContent='Copiata';setTimeout(()=>button.textContent='Copia causale',1800)}
  catch{await window.MIDialog.copy('Copia manualmente la causale:',value)}
});

function openCardPayment() {
  if (CAN_PAY_CARD) window.open(CARD_PAYMENT_URL, '_blank', 'noopener,noreferrer');
}
