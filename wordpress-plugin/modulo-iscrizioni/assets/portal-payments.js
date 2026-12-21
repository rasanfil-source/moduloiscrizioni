(() => {
function init(root) {
  if(root.dataset.ready)return;root.dataset.ready='1';
  const el = selector => root.querySelector(selector);
  const search = el('#mi-payment-search'), results = el('[data-results]'), eventFilter = el('[data-payment-event]'), reportLink = el('[data-payment-report]');
  const status = el('[data-status]'), searchStatus = el('#mi-payment-search-status');
  const pendingSection=el('[data-pending-section]'), pendingList=el('[data-pending-list]'), pendingStatus=el('[data-pending-status]'), pendingMore=el('[data-pending-more]');
  const form = el('[data-payment-form]'), fields = el('[data-payment-fields]');
  const save = el('[data-save]'), next = el('[data-new]'), error = el('#mi-payment-error');
  const searchFields = el('[data-search-fields]'), retryDetail = el('[data-retry-detail]');
  const embedded=!!root.closest('[data-mi-management]');
  if(embedded){
    root.querySelectorAll(':scope > h2,:scope > p:not([data-status])').forEach(node=>node.remove());
    const heading=document.createElement('h3');heading.textContent='Inserisci un pagamento';fields.before(heading);
    const amount=form.elements.namedItem('importo');
    const highlight=()=>{amount.classList.remove('mi-amount-highlight');void amount.offsetWidth;amount.classList.add('mi-amount-highlight');};
    root.closest('details')?.addEventListener('toggle',e=>{if(e.target.open)highlight();});
    amount.classList.add('mi-amount-highlight');
  }
  const ids=new Map();root.querySelectorAll('[id]').forEach(element=>{const previous=element.id;const next=previous+'-'+crypto.randomUUID();ids.set(previous,next);element.id=next;});
  root.querySelectorAll('[for],[aria-describedby],[aria-labelledby]').forEach(element=>{for(const attribute of ['for','aria-describedby','aria-labelledby'])if(element.hasAttribute(attribute))element.setAttribute(attribute,element.getAttribute(attribute).split(/\s+/).map(id=>ids.get(id)||id).join(' '));});
  let generation = 0, timer, hintTimer, controller, pendingController, queueGeneration=0, pendingItems=[], pendingCursor='', pendingLoading=false, pendingError=false, selected = null, pending = null, busy = false, foundCount=0;
  const publishDraft=()=>{root.dataset.paymentDraft='1';searchFields.disabled=true;root.closest('[data-mi-management]')?.querySelectorAll('form').forEach(other=>{if(other!==form)other.querySelectorAll('input,select,textarea,button').forEach(control=>{if(!control.disabled){control.dataset.paymentLocked='1';control.disabled=true;}});});};
  form.addEventListener('input',publishDraft);form.addEventListener('change',publishDraft);
  window.addEventListener('beforeunload',e=>{if(root.isConnected&&(pending||busy||root.dataset.paymentDraft==='1')){e.preventDefault();e.returnValue='';}});
  const field = name => form.elements.namedItem(name);
  const reversal = field('reverses_payment_id');
  function showReversalSources(movements) {
    if(!reversal)return;
    reversal.replaceChildren(new Option('Nessun collegamento',''));
    for(const m of movements){
      const id=/^mysql_([1-9][0-9]*)$/.exec(m.id||'')?.[1];
      if(!id||m.importo<=0)continue;
      const returned=movements.filter(row=>String(row.reverses_payment_id)===id&&row.importo<0).reduce((sum,row)=>sum-row.importo,0);
      const remaining=m.importo-returned;
      const option=new Option('#'+id+' · '+(m.data_locale||'')+' · '+money(m.importo)+' · '+m.metodo+' · Restituibile '+money(Math.max(0,remaining)),id);
      option.disabled=remaining<=0;reversal.add(option);
    }
    reversal.closest('label').hidden=field('tipo').value==='INCASSO';
  }
  const unlock=()=>{delete root.dataset.paymentDraft;searchFields.disabled=false;root.closest('[data-mi-management]')?.querySelectorAll('[data-payment-locked]').forEach(control=>{control.disabled=false;delete control.dataset.paymentLocked;});};
  const discard=document.createElement('button');discard.type='button';discard.textContent='Svuota la bozza del pagamento';form.querySelector('.mi-payment-actions').append(discard);
  discard.onclick=()=>{if(busy||pending){say('Verifica l’esito della registrazione prima di svuotare il modulo.',true);return;}form.reset();unlock();if(selected)choose(selected);};
  const money = cents => (Number(cents) / 100).toLocaleString('it-IT', {style:'currency', currency:'EUR'});
  const amountCents = value => {
    let text=String(value||'0').trim();
    if (/^\d{1,3}(?:\.\d{3})+(?:,\d{1,2})?$/.test(text)) text=text.replace(/\./g,'').replace(',','.');
    else if (!/^\d{1,3},\d{3}$/.test(text) && /^\d{1,3}(?:,\d{3})+(?:\.\d{1,2})?$/.test(text)) text=text.replace(/,/g,'');
    else text=text.replace(',','.');
    return Math.round(Number(text)*100);
  };
  let individual = null, matchedPeople = [];
  const peopleBox=document.createElement('fieldset');peopleBox.className='mi-payment-people';peopleBox.dataset.paymentPeople='1';fields.prepend(peopleBox);
  peopleBox.before(field('rata').closest('label'));
  function updatePeopleAmount(reset=false,keepAmount=false) {
    if(!individual)return;
    const incoming=field('tipo').value==='INCASSO',requiresRefundPerson=!incoming&&individual.requires_refund_allocation;peopleBox.hidden=!incoming&&!requiresRefundPerson;
    field('rata').closest('label').hidden=!incoming||!individual.deposit_plan;
    field('importo').readOnly=incoming;
    if(!incoming){
      if(reset)field('importo').value='';
      const selected=[...peopleBox.querySelectorAll('input:checked')],person=individual.people.find(item=>item.id===Number(selected[0]?.value));
      const amount=amountCents(field('importo').value);
      const validSelection=!requiresRefundPerson||selected.length===1;
      const positiveAmount=Number.isFinite(amount)&&amount>=1;
      const validAmount=positiveAmount&&(!person||amount<=person.paid);
      field('importo').setCustomValidity(!validSelection?'Seleziona una sola persona.':!positiveAmount?'Inserisci un importo positivo.':!validAmount?'Il rimborso supera quanto versato dalla persona selezionata.':'');
      if(person)field('importo').max=(person.paid/100).toFixed(2);else field('importo').removeAttribute('max');
      save.disabled=!validSelection||!validAmount;
      peopleBox.querySelector('[data-selection-total]').textContent=person?'Rimborso attribuito a '+person.name+' · massimo '+money(person.paid):'Seleziona la persona a cui attribuire il rimborso o storno.';
      return;
    }
    field('importo').removeAttribute('max');
    const ids=[...peopleBox.querySelectorAll('input:checked')].map(input=>Number(input.value));
    const people=individual.people.filter(person=>ids.includes(person.id));
    const needsDeposit=people.some(person=>person.deposit_missing>0);
    const allNeedDeposit=people.length>0&&people.every(person=>person.deposit_missing>0);
    field('rata').querySelector('[value=DEPOSIT]').disabled=!individual.deposit_plan||!allNeedDeposit;
    field('rata').querySelector('[value=BALANCE]').disabled=!individual.deposit_plan||needsDeposit||!people.length;
    if(!individual.deposit_plan)field('rata').value='FULL';
    else if(reset||field('rata').selectedOptions[0]?.disabled)field('rata').value=allNeedDeposit?'DEPOSIT':needsDeposit?'FULL':'BALANCE';
    const total=people.reduce((sum,person)=>sum+(field('rata').value==='DEPOSIT'?person.deposit_missing:person.balance),0);
    field('importo').readOnly=people.length!==1;
    if(!keepAmount)field('importo').value=(total/100).toFixed(2).replace('.',',');
    const amount=amountCents(field('importo').value);
    const overpaymentAllowed=people.length===1&&field('rata').value!=='DEPOSIT';
    const valid=individual.ready&&amount>0&&(amount<=total||overpaymentAllowed)&&(people.length===1||amount===total);
    field('importo').setCustomValidity(valid?'':individual.message||'Indica un importo positivo; per più persone serve il totale esatto delle quote selezionate.');
    save.disabled=!valid;
    const guidance=people.length!==1?'':field('rata').value==='DEPOSIT'?' · Puoi registrare anche un versamento parziale.':amount>total?' · Eccedenza attribuita come credito personale.':' · Puoi registrare un parziale o un’eccedenza come credito personale.';
    peopleBox.querySelector('[data-selection-total]').textContent=people.length+' '+(people.length===1?'persona':'persone')+' · '+money(total)+guidance;
  }
  function showPeople(position, matched=[]) {
    individual=position;matchedPeople=matched;peopleBox.replaceChildren();if(!position){peopleBox.hidden=true;return;}
    const incoming=field('tipo').value==='INCASSO';
    const legend=document.createElement('legend');legend.textContent=incoming?'Persone incluse nel versamento':'Persona a cui attribuire il rimborso o storno';peopleBox.append(legend);
    const people=[...position.people].sort((a,b)=>Number(matched.includes(b.id))-Number(matched.includes(a.id)));
    for(const person of people){const label=document.createElement('label'),check=document.createElement('input'),copy=document.createElement('span');
      label.className='mi-payment-person';check.type='checkbox';check.value=person.id;
      if(incoming){check.checked=person.active&&person.balance>0&&position.ready;check.disabled=!check.checked;}
      else{check.checked=false;check.disabled=!position.payments_known||person.paid<1;}
      const name=document.createElement('strong');name.textContent=person.name+' — '+money(person.total);copy.append(name);
      if(position.deposit_plan){const detail=document.createElement('small');detail.textContent='('+money(person.deposit)+' caparra + '+money(person.saldo)+' saldo)';copy.append(detail);}
      if(person.paid>0){const paid=document.createElement('small');paid.textContent=person.credit>0?'Credito da restituire '+money(person.credit):person.balance===0?'Saldato':'Versato '+money(person.paid);copy.append(paid);}
      label.append(check,copy);peopleBox.append(label);check.addEventListener('change',()=>{if(!incoming&&check.checked)peopleBox.querySelectorAll('input:checked').forEach(other=>{if(other!==check)other.checked=false;});updatePeopleAmount();});}
    const total=document.createElement('p');total.dataset.selectionTotal='1';total.setAttribute('aria-live','polite');peopleBox.append(total);
    if((incoming&&!position.ready)||(!incoming&&!position.payments_known)){const note=document.createElement('p');note.textContent=position.message;note.className='mi-portal-error';peopleBox.append(note);}
    updatePeopleAmount(true);
  }
  field('rata').addEventListener('change',()=>updatePeopleAmount());
  document.addEventListener('click',e=>{if(root.isConnected&&!root.closest('[data-mi-management]')&&(pending||busy||root.dataset.paymentDraft==='1')&&e.target.closest('a')){e.preventDefault();e.stopImmediatePropagation();say('Completa la registrazione oppure svuota la bozza prima di cambiare pagina.',true);}},true);
  const say = (text, failed = false) => {
    status.textContent = text;
    status.className = 'mi-payment-status' + (failed ? ' mi-portal-error' : '');
  };
  async function request(operation, data, signal) {
    const own = new AbortController();
    const abort = () => own.abort();
    if (signal) signal.addEventListener('abort', abort, {once:true});
    if (signal?.aborted) own.abort();
    const timeout = setTimeout(abort, 60000);
    try {
      const body = new URLSearchParams({action:'mi_portal_payment', nonce:root.dataset.nonce, operation, ...data});
      const response = await fetch(root.dataset.endpoint, {method:'POST', credentials:'same-origin', cache:'no-store', body, signal:own.signal});
      const result = await response.json().catch(() => null);
      const sessionExpired=globalThis.miPortalSession?.(response,result);
      if (!response.ok || !result?.success) {
        const failure = new Error(result?.data?.message || 'Risposta non disponibile. Verifica la connessione e riprova.');
        failure.rejected = (sessionExpired || [400, 403].includes(response.status)) && result?.success === false && !result.data?.uncertain;
        failure.sessionExpired=Boolean(sessionExpired);
        throw failure;
      }
      if (operation === 'save' && typeof result.data?.saved !== 'boolean') throw new Error('Esito non disponibile.');
      return result.data;
    } catch (error) {
      if (error.name === 'TypeError') throw new Error('Connessione interrotta. Verifica la connessione.');
      throw error;
    } finally {
      clearTimeout(timeout);
      if (signal) signal.removeEventListener('abort', abort);
    }
  }
  function showDeposit(r) {
      const {net_movements, inactive_paid} = r.individual || {};
      let settlement = el('[data-settlement]');
      if (!settlement) {
        settlement = document.createElement('p');
        settlement.dataset.settlement = '1';
        el('[data-balance]').closest('.mi-payment-summary').append(settlement);
      }
      settlement.hidden = !Number.isInteger(net_movements) || inactive_paid === 0;
      if (!settlement.hidden) {
        const allocation = inactive_paid === null
          ? 'Attribuzione dei versamenti da verificare con la segreteria.'
          : 'Versato per le persone attive ' + money(r.versato) + ' · Da restituire per partecipazioni annullate ' + money(inactive_paid);
        settlement.textContent = 'Netto dei movimenti ' + money(net_movements) + ' · ' + allocation;
      }
      let deposit=el('[data-deposit-summary]');if(!deposit){deposit=document.createElement('p');deposit.dataset.depositSummary='1';el('[data-balance]').closest('.mi-payment-summary').append(deposit);}
      deposit.hidden=!r.deposit_plan;deposit.textContent=r.deposit_plan?(r.deposit_due===null?'Caparre individuali da verificare':'Caparra prevista '+money(r.deposit_due)+' · Ancora da coprire '+money(r.deposit_missing)+(r.deposit_covered&&r.residuo>0?' · Caparra coperta, saldo da completare':r.deposit_due===0?' · Nessuna caparra richiesta':'')):'';
  }
  function showHistory(movements) {
    const host=el('[data-payment-history]');host.replaceChildren();
    if(embedded){host.hidden=true;return;}
    const title=document.createElement('h3');title.textContent='Pagamenti e rimborsi registrati';host.append(title);
    if(!movements.length){const p=document.createElement('p');p.textContent='Nessun pagamento o rimborso registrato.';host.append(p);return;}
    const scroll=document.createElement('div');scroll.className='mi-payment-history-scroll';scroll.tabIndex=0;scroll.setAttribute('role','region');scroll.setAttribute('aria-label','Pagamenti e rimborsi registrati');
    const table=document.createElement('table');table.className='mi-payment-history-table';const head=table.createTHead().insertRow();
    for(const label of ['Data','Tipo','Importo','Metodo','Riferimento','Operatore','Nota','Persone']){const th=document.createElement('th');th.scope='col';th.textContent=label;head.append(th);}
    const body=table.createTBody();
    for(const m of movements){const row=body.insertRow();for(const value of [m.data_locale||'—',m.tipo,money(m.importo),m.metodo,m.riferimento,m.operatore,m.nota||'',m.persone||''])row.insertCell().textContent=value;}
    scroll.append(table);host.append(scroll);
  }
  function invalidate() {
    clearTimeout(timer); clearTimeout(hintTimer); controller?.abort(); generation++;
    selected = null; form.hidden = true; retryDetail.hidden = true; results.replaceChildren();
    if(root.dataset.initialOrder&&search.value.trim().length<2){
      root.dataset.initialOrder='';
      loadPending();
    }
    say(''); error.textContent = '';
  }
  function normalize(value){return String(value||'').toLocaleLowerCase('it-IT').normalize('NFD').replace(/[\u0300-\u036f]/g,'');}
  function appendChoice(p, host, queue=false) {
    const button=document.createElement('button');button.type='button';button.className='mi-payment-choice';
    const name=document.createElement('strong'),detail=document.createElement('small');name.textContent=p.nome;
    detail.textContent=p.evento+' · Codice '+p.codice+(p.partecipanti?.length>1?' · '+p.partecipanti.length+' persone nell’iscrizione':'');
    button.append(name,detail);
    if(queue){const due=document.createElement('span');due.className='mi-payment-choice__due';due.textContent=p.importo_da_verificare?'Importo da verificare':'Da incassare: '+money(p.importo_da_incassare)+' · Scadenza: '+(p.scadenza||'non indicata');button.append(due);}
    if(p.stato_iscrizione){const state=document.createElement('span');state.className='mi-payment-choice__status';state.textContent=p.stato_iscrizione+(p.annullati?.length?': '+p.annullati.join(', '):'');button.append(state);}
    if(!queue&&p.azioni?.length){const actions=document.createElement('span');actions.className='mi-payment-choice__actions';for(const action of p.azioni){const badge=document.createElement('span');badge.className='mi-payment-choice__action mi-payment-choice__action--'+action.codice;badge.textContent=action.etichetta+(action.importo_centesimi==null?'':': '+money(action.importo_centesimi));actions.append(badge);}button.append(actions);}
    button.addEventListener('click',()=>choose(p));host.append(button);
  }
  function renderPending(query='') {
    if(!pendingSection||root.dataset.registrationId||root.dataset.initialOrder||selected)return;
    const normalized=normalize(query);
    if(normalized.length>=2){pendingSection.hidden=true;return;}
    pendingSection.hidden=false;pendingList.replaceChildren();
    const shown=normalized?pendingItems.filter(p=>normalize([p.nome,p.evento,p.codice].join(' ')).includes(normalized)):pendingItems;
    shown.forEach(p=>appendChoice(p,pendingList,true));
    pendingMore.hidden=Boolean(normalized)||pendingLoading||pendingError==='session'||(!pendingCursor&&!pendingError);
    pendingMore.textContent=pendingError?'Riprova':'Mostra altre iscrizioni';
    pendingStatus.classList.toggle('mi-portal-error',pendingError);
    if(pendingLoading)pendingStatus.textContent='Caricamento…';
    else if(pendingError==='session')pendingStatus.textContent='Sessione scaduta. Riapri il portale per consultare gli incassi.';
    else if(pendingError)pendingStatus.textContent='Elenco non disponibile. Riprova o usa la ricerca.';
    else if(!pendingItems.length)pendingStatus.textContent='Nessun pagamento da incassare per l’attività selezionata.';
    else if(normalized)pendingStatus.textContent=shown.length?'Risultati tra le iscrizioni già caricate.':'Nessuna corrispondenza tra le iscrizioni mostrate.';
    else pendingStatus.textContent=pendingCursor?'Iscrizioni mostrate: '+shown.length+'. Altre iscrizioni disponibili.':'Iscrizioni da incassare: '+shown.length+'.';
  }
  async function loadPending(append=false) {
    if(!pendingSection||root.dataset.registrationId||root.dataset.initialOrder||selected)return;
    const ticket=++queueGeneration;
    pendingController?.abort();
    pendingController=new AbortController();
    if(!append){pendingItems=[];pendingCursor='';}
    const previousCount=pendingItems.length;
    pendingLoading=true;pendingError=false;
    renderPending(search.value.trim());
    try{
      const data=await request('pending',{event_id:root.dataset.event||0,cursor:pendingCursor},pendingController.signal);
      if(ticket!==queueGeneration)return;
      if(!Array.isArray(data.iscrizioni)||(data.has_more&&!data.next_cursor))throw new Error();
      pendingItems=pendingItems.concat(data.iscrizioni);
      pendingCursor=data.has_more?data.next_cursor:'';
    }catch(e){
      if(ticket!==queueGeneration)return;
      pendingError=e.sessionExpired?'session':true;
    }
    pendingLoading=false;
    renderPending(search.value.trim());
    if(append&&!search.value.trim()&&!pendingSection.hidden&&document.activeElement===document.body){
      const target=pendingError?pendingMore:pendingList.children[previousCount]||pendingList.lastElementChild;
      target?.focus();
    }
  }
  pendingMore?.addEventListener('click',()=>loadPending(true));
  function updateSearch() {
    const query=search.value.trim(),length=query.length;
    clearTimeout(hintTimer);results.replaceChildren();
    if(length>=2){pendingSection&&(pendingSection.hidden=true);searchStatus.textContent='Ricerca…';timer=setTimeout(find,300);return;}
    renderPending(query);searchStatus.textContent='';
    if(length===1)hintTimer=setTimeout(()=>{if(search.value.trim().length===1)searchStatus.textContent='Digita un altro carattere per cercare.';},650);
  }
  async function find(offset=0) {
    const query=search.value.trim();
    if(query.length<2){searchStatus.textContent='';return;}
    const ticket=generation;controller=new AbortController();searchStatus.textContent='Ricerca in corso…';
    try{
      const data=await request('search',{query,offset,event_id:root.dataset.event||0},controller.signal);
      if(ticket!==generation)return;
      const items=data.iscrizioni||[];
      if(offset===0){results.replaceChildren();foundCount=0;}else results.querySelector('[data-more-payments]')?.remove();
      items.forEach(p=>appendChoice(p,results));foundCount+=items.length;
      if(data.has_more){const more=document.createElement('button');more.type='button';more.dataset.morePayments='1';more.textContent='Mostra altre 30 iscrizioni';more.onclick=()=>{more.disabled=true;find(data.next_offset).finally(()=>{more.disabled=false;});};results.append(more);}
      searchStatus.textContent=foundCount?foundCount+(foundCount===1?' iscrizione trovata.':' iscrizioni trovate.'):'Nessun risultato: controlla il nome o prova con il telefono, l’email o il codice.';
    }catch(e){if(ticket!==generation)return;searchStatus.textContent='Ricerca non riuscita. Premi Invio nel campo per riprovare. '+(e.name==='AbortError'?'Tempo di attesa esaurito.':e.message);}
  }
  eventFilter.addEventListener('change',()=>{
    root.dataset.event=eventFilter.value||'0';
    if(reportLink){const url=new URL(reportLink.href,window.location.href);url.searchParams.set('payment_event_id',root.dataset.event);url.searchParams.set('mi_portal_event',root.dataset.event);reportLink.href=url.href;}
    invalidate();updateSearch();loadPending();
  });
  async function choose(p) {
    controller?.abort(); const ticket = ++generation;
    controller = new AbortController(); selected = p; form.hidden = true; retryDetail.hidden = true;
    results.replaceChildren(); if(pendingSection)pendingSection.hidden=true; say('Caricamento del saldo aggiornato…');
    try {
      const data = await request('detail', {registration_id:p.id}, controller.signal);
      if (ticket !== generation) return;
      const r = data.saldo;
      el('[data-person]').textContent = p.nome;
      el('[data-event]').textContent = r.evento;
      el('[data-order]').textContent = 'Iscrizione ' + p.codice;
      el('[data-total]').textContent = money(r.totale);
      el('[data-paid]').textContent = money(r.versato);
      el('[data-balance]').textContent = money(r.residuo);
      showDeposit(r);
      form.reset(); fields.disabled = false; field('data').value = data.data; field('rata').value = 'FULL';
      showHistory(r.movimenti || []);
      showReversalSources(r.movimenti || []);
      save.hidden = false; save.disabled = false; save.textContent = 'Registra pagamento'; next.hidden = true;
      showPeople(r.individual,p.matched_participant_ids||[]);
      pending = null; error.textContent = ''; form.hidden = false;
      say(embedded?'':'Saldo aggiornato. Compila i dati del pagamento o del rimborso e controllali prima di registrare.');
      if(!root.dataset.registrationId)field('importo').focus();
    } catch (e) {
      if (ticket !== generation) return;
      say('Saldo non disponibile. ' + (e.name === 'AbortError' ? 'Tempo di attesa esaurito.' : e.message), true);
      retryDetail.hidden = false;
    }
  }
  search.addEventListener('input',e=>{invalidate();el('[data-clear]').hidden=!search.value;if(!e.isComposing)updateSearch();});
  search.addEventListener('compositionend',()=>{invalidate();updateSearch();});
  search.addEventListener('keydown', e => {
    if (e.key === 'Enter' && !e.isComposing) { e.preventDefault(); invalidate(); if(search.value.trim().length>=2)find(); }
  });
  el('[data-clear]').addEventListener('click', () => {
    search.value = ''; invalidate(); el('[data-clear]').hidden = true;
    updateSearch(); search.focus();
  });
  retryDetail.addEventListener('click', () => { if (selected) choose(selected); });
  field('tipo').addEventListener('change', () => { if(reversal){reversal.closest('label').hidden=field('tipo').value==='INCASSO';reversal.value='';}field('importo').setCustomValidity('');save.disabled=false;showPeople(individual,matchedPeople); });
  field('importo').addEventListener('input',()=>updatePeopleAmount(false,true));
  form.addEventListener('submit', async e => {
    e.preventDefault();
    if (busy || !selected) return;
    if(!pending&&individual&&field('tipo').value==='INCASSO'&&(!individual.ready||!peopleBox.querySelector('input:checked'))){error.textContent=individual.message||'Seleziona almeno una persona.';return;}
    if(!pending&&individual&&field('tipo').value!=='INCASSO'&&individual.requires_refund_allocation&&peopleBox.querySelectorAll('input:checked').length!==1){error.textContent='Seleziona una sola persona a cui attribuire il rimborso o storno.';return;}
    const retrying = Boolean(pending);
    if (!pending) {
      for (const input of form.querySelectorAll('[aria-invalid]')) input.removeAttribute('aria-invalid');
      const invalid = [...form.elements].find(input => input.willValidate && !input.validity.valid);
      if (invalid) {
        invalid.setAttribute('aria-invalid', 'true');
        error.textContent = invalid.name === 'conferma' ? 'Conferma di aver verificato i dati.' : 'Controlla importo e data: usa un importo positivo con al massimo due decimali.';
        invalid.focus(); return;
      }
      pending = {registration_id:selected.id, request_id:crypto.randomUUID()};
      for (const name of ['importo','data','tipo','rata','metodo','riferimento','nota']) pending[name] = field(name).value;
      if(reversal&&field('tipo').value!=='INCASSO'&&reversal.value)pending.reverses_payment_id=reversal.value;
      if(individual&&(field('tipo').value==='INCASSO'||individual.requires_refund_allocation))pending.participant_ids=JSON.stringify([...peopleBox.querySelectorAll('input:checked')].map(input=>Number(input.value)));
    }
    busy = true; fields.disabled = true; searchFields.disabled = true; save.disabled = true;
    form.setAttribute('aria-busy','true'); error.textContent = ''; say('Salvataggio in corso…');
    try {
      const data = await request('save', pending);
      if (!data.saved) {
        save.textContent = 'Registra pagamento';
        pending = null; fields.disabled = false; searchFields.disabled = true;
        error.textContent = data.message; say('Operazione non registrata. Correggi i dati oppure seleziona di nuovo l’iscrizione per aggiornare il saldo.', true);
        field('importo').focus(); return;
      }
      document.dispatchEvent(new Event('mi:operational-saved'));
      const registrationId=Number(selected.id);
      document.dispatchEvent(new CustomEvent('mi:payment-committed',{detail:registrationId}));
      try {
        const channel=new BroadcastChannel('mi-payments');
        channel.postMessage(registrationId);
        channel.close();
      } catch { /* Il browser può impedire la comunicazione tra schede. */ }
      pending = null; unlock(); say(data.message); save.hidden = true;
      try { const updated=await request('detail',{registration_id:selected.id});const r=updated.saldo;el('[data-total]').textContent=money(r.totale);el('[data-paid]').textContent=money(r.versato);el('[data-balance]').textContent=money(r.residuo);showHistory(r.movimenti||[]);showReversalSources(r.movimenti||[]);showPeople(r.individual,matchedPeople);showDeposit(r);root.dispatchEvent(new CustomEvent('mi:payment-updated',{bubbles:true,detail:r})); } catch(e) { say(data.message+' Saldo e storico richiedono un aggiornamento.');root.dispatchEvent(new CustomEvent('mi:payment-updated',{bubbles:true,detail:null})); }
       next.hidden = false; next.focus();
    } catch (e) {
      if (e.rejected && !retrying) {
        pending = null;
        fields.disabled = false;
        say('Operazione non registrata. ' + e.message, true);
        return;
      }
      if (e.rejected) {
        say(e.message + ' Verifica lo storico prima di inserire un nuovo movimento. Il primo tentativo resta senza conferma.', true);
        return;
      }
      say('Non abbiamo ricevuto conferma. Lascia aperta la pagina e premi «Riprova registrazione»: verificheremo l’esito senza duplicare l’operazione.' + (e.name === 'AbortError' ? ' La risposta sta tardando.' : ''), true);
      save.textContent = 'Riprova registrazione';
    } finally { busy = false; save.disabled = false; form.removeAttribute('aria-busy'); }
  });
  if(root.dataset.registrationId){searchFields.hidden=true;choose({id:Number(root.dataset.registrationId),nome:root.dataset.buyer,codice:root.dataset.order});}else if(root.dataset.initialOrder){if(pendingSection)pendingSection.hidden=true;search.value=root.dataset.initialOrder;el('[data-clear]').hidden=false;find();}else{loadPending();search.focus({preventScroll:true});}
  next.addEventListener('click', () => {
    if(root.dataset.registrationId){choose({id:Number(root.dataset.registrationId),nome:root.dataset.buyer,codice:root.dataset.order});return;}
    searchFields.disabled = false; fields.disabled = false; search.value = ''; root.dataset.initialOrder='';
    el('[data-clear]').hidden = true; invalidate(); form.reset();updateSearch();loadPending();search.focus({preventScroll:true});
  });
}
const scan=()=>document.querySelectorAll('[data-mi-payments]').forEach(init);
document.addEventListener('DOMContentLoaded',()=>{scan();new MutationObserver(scan).observe(document.body,{childList:true,subtree:true});});
})();
