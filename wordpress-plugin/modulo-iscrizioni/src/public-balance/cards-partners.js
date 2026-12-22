function addPersonCard() {
  const clone = tmpl.content.cloneNode(true);
  const card  = clone.querySelector('.person-card');
  const index = personCounter++;

  card.dataset.personIndex = index;
  if (persone.length > 0) card.classList.add('removable');

  // ID univoci accessibilità
  const cogInp   = card.querySelector('.person-cognome');
  const nomInp   = card.querySelector('.person-nome');
  const cogLbl   = card.querySelector('.person-cognome-label');
  const nomLbl   = card.querySelector('.person-nome-label');
  const statDiv  = card.querySelector('.person-status');
  const lockHelp = card.querySelector('.locked-options-help');
  const colLock  = card.querySelector('.colazione');
  const assLock  = card.querySelector('.assicurazione');

  cogInp.id = `cognome-${index}`;
  nomInp.id = `nome-${index}`;
  statDiv.id= `status-${index}`;

  cogLbl?.setAttribute('for', cogInp.id);
  nomLbl?.setAttribute('for', nomInp.id);
  cogInp.setAttribute('aria-describedby', statDiv.id);
  nomInp.setAttribute('aria-describedby', statDiv.id);

  if (lockHelp) {
    lockHelp.id = `lockedhelp-${index}`;
    colLock?.setAttribute('aria-describedby', lockHelp.id);
    assLock?.setAttribute('aria-describedby', lockHelp.id);
  }

  ['rf','pt','sc','fr'].forEach(k => {
    const chk = card.querySelector(`.tr-${k}`);
    const lbl = card.querySelector(`.label-tr-${k}`);
    if (chk) { chk.id = `p${index}_tr_${k}`; lbl?.setAttribute('for', chk.id); }
  });

  // Transfer → opzioni changed
  card.querySelectorAll('.transfer-options input[type="checkbox"]').forEach(chk => {
    chk.addEventListener('change', onOptionsChanged);
  });

  card.querySelector('.btn-remove').addEventListener('click', () => removeCard(index));
  card.querySelector('.btn-change').addEventListener('click', () => unlockCard(card, index));

  bindLookupEvents(card, index);
  container.appendChild(card);



  persone.push({
    index, nome: '', cognome: '', row: null,
    alloggio: '', siglaAlloggio: '', colazione: false, assicurazione: false,
    loaded: false, cardEl: card,
  });

  updateCardTitles();
  resetCalcState();

  // Focus primo input della nuova card
  if (persone.length > 1) card.querySelector('.person-cognome').focus();
  return persone[persone.length - 1];
}

function syncRegisteredEmail() {
  const mask = persone.filter(person => person.loaded).at(-1)?.model?.email_masked || '';
  if (!emailInput.value.trim() || emailInput.value.trim() === emailInput.dataset.registeredMask) emailInput.value = mask;
  emailInput.dataset.registeredMask = mask;
}

function removeCard(index) {
  const i = persone.findIndex(p => p.index === index);
  if (i === -1) return;
  cancelLookup(index);

  const partnerIdx = persone[i].partnerIndex;
  persone[i].cardEl?.remove();
  persone.splice(i, 1);

  if (partnerIdx != null) {
    const pi = persone.findIndex(p => p.index === partnerIdx);
    if (pi !== -1) { persone[pi].cardEl?.remove(); persone.splice(pi, 1); }
  }

  persone.forEach(p => { if (p.partnerIndex === index) p.partnerIndex = null; });
  syncRegisteredEmail();

  updateCardTitles();
  resetCalcState();
}


function unlockCard(card,index) {
  const p=persone.find(p=>p.index===index);if(!p)return;
  cancelLookup(index);if(p.partnerIndex!=null){removeCard(p.partnerIndex);p.partnerIndex=null;}
  Object.assign(p,{loaded:false,model:null,row:null,nome:'',cognome:'',candidate:null});
  syncRegisteredEmail();
  card.querySelectorAll('.person-cognome,.person-nome').forEach(el=>{el.readOnly=false;el.value='';el.classList.remove('has-error');});
  card.querySelector('.loaded-data-section').style.display='none';card.classList.remove('locked');
  card.querySelector('.person-cognome').parentElement.querySelector('.field-hint').style.visibility='visible';
  setSearchBtnVisible(card,true);setCardStatus(card,'','');updateCardTitles();resetCalcState();card.querySelector('.person-cognome').focus();
}

function resetCard(card,index) {
  const p=persone.find(p=>p.index===index);if(!p)return;
  cancelLookup(index);Object.assign(p,{loaded:false,model:null,row:null,candidate:null});
  syncRegisteredEmail();
  card.querySelector('.loaded-data-section').style.display='none';card.classList.remove('locked');
  setCardStatus(card,'','');updateCardTitles();resetCalcState();
}

function updateCardTitles() {
  persone.forEach((p, i) => {
    if (!p.cardEl) return;
    const title = p.cardEl.querySelector('.card-title');
    if (!title) return;

    const loadedLabel   = p.isPartner
      ? '👥 Partner camera'
      : (i === 0 ? 'La tua prenotazione' : 'Partecipante aggiuntivo');
    const unloadedLabel = p.isPartner
      ? '👥 Partner camera'
      : 'Cerca la tua prenotazione';

    title.textContent = p.loaded ? loadedLabel : unloadedLabel;

    p.cardEl.classList.toggle('removable',
      i === 0 ? persone.length > 1 : true);
  });
}


// ─── CARICAMENTO PARTNER ──────────────────────────────────────────────────────
function loadPartnerCard(data, shouldScroll=true) {
  if(persone.some(p=>p.loaded&&p.row===data.row))return null;
  addPersonCard();const p=persone[persone.length-1];p.isPartner=true;
  applyResult(p.cardEl,p,data,data.persona.nome,data.persona.cognome);
  setCardStatus(p.cardEl,'ok','👫 Compagno/a di camera aggiunto automaticamente.');
  setGlobalStatus('ok','👫 Camera doppia: abbiamo caricato anche il/la tuo/a compagno/a di stanza.');
  setTimeout(()=>{p.cardEl.classList.add('partner-highlight');if(shouldScroll)p.cardEl.scrollIntoView({behavior:'smooth',block:'center'});},200);
  return p.index;
}
