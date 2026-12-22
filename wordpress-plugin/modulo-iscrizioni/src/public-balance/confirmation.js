// ─── CONFERMA E INVIA (sostituisce calcolaTotale + salvaEInvia) ───────────────
async function confermaEInvia() {
  if(_calcInProgress||lastCalcResult)return;
  const loaded=persone.filter(p=>p.loaded);if(!loaded.length)return;
  const email=getValidatedEmail();if(email===null)return;
  cancelLivePreview();
  _calcInProgress=true;setCalcButtons({disabled:true});
  lockedBalanceControls??=[...document.querySelectorAll('#personsContainer :is(input,select,button,textarea):enabled,#btnAddPerson:enabled,#emailInput:enabled')];
  lockedBalanceControls.forEach(el=>el.disabled=true);
  const revision=_livePreviewRevision;
  try {
    const people=loaded.map(p=>({row:p.row,editGrant:MIBalance.editGrants?.[p.row] || '',token:p.model.token,version:p.model.version,services:getTransfer(p.cardEl)}));
    const hash=JSON.stringify({people,email});
    if(_pendingBalanceSave && _pendingBalanceSave.hash!==hash)throw new Error('Dati cambiati durante la verifica. Controlla la prenotazione prima di continuare.');
    if(!_pendingBalanceSave){
      setGlobalStatus('loading','<span class="spinner"></span>Controllo degli importi…');
      const preview=await gasPost({action:'preview',persone:people,email});if(!preview.success)throw new Error(preview.message||preview.error);
      if(revision!==_livePreviewRevision)throw new Error('Dati modificati. Ricalcola gli importi.');
      showAmounts(preview);
      let body='<p>Confermi la prenotazione di <strong>'+loaded.map(p=>escapeHtml(p.cognome+' '+p.nome)).join(', ')+'</strong>?</p>';
      body+='<ul>'+preview.people.flatMap(p=>p.lines.map(l=>'<li>'+escapeHtml(p.name+': '+l.name)+' — '+formatEuro(l.price/100)+'</li>')).join('')+'</ul>';
      if(preview.deposit && !preview.balancePending)body+='<p>Caparra ancora da versare: <strong>'+formatEuro(preview.depositDue/100)+'</strong><br>Saldo ancora da versare: <strong>'+formatEuro(preview.saldoDue/100)+'</strong></p>';
      body+=(preview.balancePending ? '<p>Saldo da determinare.</p>' : '')+(preview.balance > 0 || !preview.balancePending ? '<p>'+ (preview.balancePending ? 'Importo già determinato da versare: ' : 'Totale da versare: ')+'<strong>'+formatEuro(preview.balance/100)+'</strong></p>' : '')+'<p>Verrà inviata un’email di riepilogo a <strong>'+escapeHtml(preview.email_masked||email)+'</strong>.</p>';
      setGlobalStatus('','');if(!await showConfirmModal('Riepilogo e conferma',body))return;
      if(revision!==_livePreviewRevision)throw new Error('Dati modificati. Ricalcola gli importi.');
      _pendingBalanceSave={hash,action:'salvaTransfer',persone:people,email,fingerprint:preview.fingerprint,requestId:crypto.randomUUID()};
    }
    setGlobalStatus('loading','<span class="spinner"></span>Attendere prego…');
    const result=await gasPost(_pendingBalanceSave,undefined,FETCH_TIMEOUT_EMAIL_MS);if(!result.success){_pendingBalanceSave=null;throw new Error(result.message||result.error);}
    lastCalcResult=result;_pendingBalanceSave=null;
    applyConfirmedModels(loaded,result);
    renderLoadedSummary();const lines=new Map();result.people.forEach(p=>p.lines.forEach(l=>lines.set(l.name,(lines.get(l.name)||0)+l.price)));
    showAmounts(result,lines);document.getElementById('totalBoxLabel').textContent='Importo ancora da versare:';
    setBookingStatus('confirmed');setCalcButtons({text:LABELS.confirmed,disabled:true});clearCalcButtonsHideTimer();_calcButtonsHideTimer=setTimeout(()=>setCalcButtons({display:'none'}),1200);
    hideRecalcBanner();emailSection.style.display='none';
    btnPay.disabled=!CAN_PAY_CARD;actionSection.style.display=result.balance>0&&CAN_PAY_CARD?'block':'none';
    updatePaymentMethods(result);
    setGlobalStatus(result.emailQueued?'ok':'error',result.emailQueued?'✅ Scelte confermate — riepilogo in invio':'Scelte confermate. L’invio email è in modalità anteprima: il riepilogo è disponibile alla segreteria.');
    document.getElementById('ibanIntro').textContent=result.emailQueued?'Le tue scelte sono state registrate e i dati per il pagamento sono visibili qui. Riceverai anche una email di riepilogo.':'Le tue scelte sono state registrate. L’email non viene inviata perché la segreteria ha attivato la modalità anteprima.';
    document.getElementById('bankDetails').hidden=!(result.balance>0&&MIBalance.methods.includes('BANK_TRANSFER'));
  } catch(error){
    if(_pendingBalanceSave){
      setGlobalStatus('error','Esito incerto. Riprova la stessa richiesta per verificare la conferma senza duplicarla.');
      setCalcButtons({text:'Verifica la conferma',display:'block'});
    }else if(lastCalcResult){
      setGlobalStatus('error','Scelte salvate. Ricarica per verificare il riepilogo.');
    }else{
      setGlobalStatus('error','Impossibile confermare: '+escapeHtml(error.message));
      setCalcButtons({text:LABELS.calc});
    }
  } finally{
    _calcInProgress=false;
    if(!_pendingBalanceSave){
      lockedBalanceControls.forEach(el=>el.disabled=false);
      lockedBalanceControls=null;
    }
    if(!lastCalcResult)setCalcButtons({disabled:false});
  }
}
