let _pendingBalanceSave = null;
function showAmounts(result,lines) {
  const box=document.getElementById('costLines');if(lines)box.replaceChildren();
  if(lines)for(const [name,price]of lines){const line=document.createElement('div');line.className='breakdown-row';const label=document.createElement('span'),amount=document.createElement('span');label.textContent=name;amount.textContent=formatEuro(price/100);line.append(label,amount);box.appendChild(line);}
  setTextFlash('totOpzioni',formatEuro(result.total/100));setTextFlash('caparraVersata',formatEuro((result.depositPaid||0)/100));
  setTextFlash('caparraDaVersare',formatEuro((result.depositDue||0)/100));setTextFlash('quotaSaldo',formatEuro((result.saldoDue||0)/100));
  setTextFlash('versatoEffettivo',formatEuro(result.paid/100));
  setTextFlash('saldoDaVersare', result.balancePending ? (result.balance > 0 ? formatEuro(result.balance/100) + ' + saldo da determinare' : 'Da determinare') : formatEuro(result.balance/100));
  const hasBothInstalments = Boolean(result.deposit && result.depositDue > 0 && result.saldoDue > 0);
  document.getElementById('rowCaparra').style.display = result.deposit && result.depositPaid > 0 ? '' : 'none';
  document.getElementById('rowCaparraDue').style.display = hasBothInstalments ? '' : 'none';
  document.getElementById('rowSaldo').style.display = hasBothInstalments ? '' : 'none';
  financialSummary.hidden=false;
  const deadlineRow=document.getElementById('nextDeadlineRow');const deadlineText=document.getElementById('nextDeadlineText');
  const deadlines = [...new Set((result.people || []).map(person => person.deadline).filter(Boolean))];
  deadlineRow.hidden = result.balance <= 0 || !Array.isArray(result.people);
  if (!deadlineRow.hidden) {
    deadlineText.textContent = deadlines.length
      ? 'Prossime scadenze di pagamento: ' + deadlines.join(' · ')
      : 'Per la scadenza, contatti la segreteria.';
  }
  updatePaymentMethods(result);
  breakdownBox.style.display='block';totalBox.style.display='flex';
}

function updatePaymentMethods(result){
  const pending=Number(result.balance)>0;
  const methods=Array.isArray(MIBalance.methods)?MIBalance.methods:[];
  const hasBank=pending&&methods.includes('BANK_TRANSFER')&&Boolean(MIBalance.iban&&MIBalance.holder);
  const hasCard=pending&&methods.includes('CARD')&&Boolean(MIBalance.cardUrl);
  const hasCash=pending&&methods.includes('CASH');
  paymentMethodsSection.hidden=!(hasBank||hasCard||hasCash);
  const nextPayment=document.getElementById('nextPaymentAmount');
  if(nextPayment){
    nextPayment.hidden=!(result.nextDue>0 && result.nextDue<result.balance);
    nextPayment.textContent=nextPayment.hidden?'':'Prossimo versamento: '+formatEuro(result.nextDue/100);
  }
  bankPaymentDetails.hidden=!hasBank;cardPaymentDetails.hidden=!hasCard;paymentContactDetails.hidden=!hasCash;
  if(hasBank){document.getElementById('paymentHolder').textContent=MIBalance.holder;document.getElementById('paymentIban').textContent=MIBalance.iban;displayTransferReference('paymentReference',result.causale);}
  if(hasCard){const link=document.getElementById('cardPaymentLink');link.href=MIBalance.cardUrl;}
}
