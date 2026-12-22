// ─── RICERCA PERSONA ─────────────────────────────────────────────────────────
function cancelLookup(index) {
  clearTimeout(lookupTimers[index]);
  delete lookupTimers[index];
  lookupControllers[index]?.abort();
  delete lookupControllers[index];
  delete latestLookupToken[index];
}

function debouncedLookup(card, index, delay = 120) {
  clearTimeout(lookupTimers[index]);
  lookupTimers[index] = setTimeout(() => {
    lookupPersona(card, index);
    delete lookupTimers[index];
  }, delay);
}

async function lookupPersona(card, index) {
  const p = persone.find(p => p.index === index);
  if (!p || p.loaded) return;
  const cognomeRaw = card.querySelector('.person-cognome').value.trim();
  const nomeRaw = card.querySelector('.person-nome').value.trim();
  const cognome = normClient(cognomeRaw), nome = normClient(nomeRaw);
  if (!cognome) return;
  cancelLookup(index);
  const ctrl = new AbortController(), token = Symbol();
  lookupControllers[index] = ctrl; latestLookupToken[index] = token;
  setCardStatus(card, 'loading', '<span class="spinner"></span>Caricamento…');
  try {
    let data = await gasPost({action:'lookupByCognome', cognome}, ctrl.signal);
    if (latestLookupToken[index] !== token) return;
    if (data.error === 'duplicate') {
      const matches = data.candidates.filter(c => normClient(c.nome) === nome);
      if (matches.length === 1 || p.candidate) {
        data = await gasPost({action:'lookupPersona', cognome, nome, candidate:p.candidate || matches[0].row}, ctrl.signal);
        if (latestLookupToken[index] !== token) return;
      }
    }
    if (data.error === 'phone_required') {
      data = await window.MIBalancePhone(data,cognome,nome,ctrl.signal);
      if (latestLookupToken[index] !== token) return;
      if (!data) { setCardStatus(card,'',''); return; }
    }
    p.candidate = null;
    if (!data.success) {
      if (data.error === 'duplicate') {
        setCardStatus(card, 'error', '<div style="margin-top:8px;">Ci sono più persone con questo cognome. Quale sei?</div><div class="candidate-buttons"></div>');
        const target = card.querySelector('.candidate-buttons');
        data.candidates.forEach(c => {
          const button = document.createElement('button'); button.type = 'button'; button.className = 'secondary';
          const sameName = data.candidates.filter(x => normClient(x.nome) === normClient(c.nome)).length > 1;
          button.textContent = 'Sono ' + c.nome + (sameName && (c.phone_masked || c.room) ? ' — ' + (c.phone_masked || c.room) : '');
          if (sameName && !c.phone_masked && (!c.room || data.candidates.some(x=>x.row!==c.row&&normClient(x.nome)===normClient(c.nome)&&x.room===c.room))) { button.textContent += ' — contatta la segreteria'; button.disabled = true; }
          button.addEventListener('click', () => { p.candidate = c.row; card.querySelector('.person-nome').value = c.nome; lookupPersona(card,index); });
          target.appendChild(button);
        });
        card.querySelector('.person-nome').classList.add('has-error');
      } else if (data.error === 'not_found') {
        setCardStatus(card,'error', `Prenotazione non trovata per "<strong>${escapeHtml(cognomeRaw)}</strong>". Controlla l'ortografia o <a href="mailto:${escapeHtml(MIBalance.contact)}">contattaci</a>.`);
      } else setCardStatus(card,'error',escapeHtml(data.message || data.error));
      return;
    }
    applyResult(card,p,data,nomeRaw,cognomeRaw);
  } catch (error) {
    if (latestLookupToken[index] !== token) return;
    if (error.name === 'AbortError') return;
    setCardStatus(card,'error', error.name === 'TimeoutError' ? 'Il server sta impiegando troppo tempo. Premi Trova per riprovare.' : 'Errore di connessione. Premi Trova per riprovare.');
  } finally { if (lookupControllers[index] === ctrl) delete lookupControllers[index]; }
}





function applyResult(card, person, data, nomeRaw, cognomeRaw) {
  if (persone.some(p => p.loaded && p.row === data.row && p !== person)) { setCardStatus(card,'error','Questa persona è già presente nel riepilogo.'); return; }
  const d = data.persona;
  Object.assign(person,{nome:d.nome,cognome:d.cognome,row:data.row,loaded:true,alloggio:d.alloggio,siglaAlloggio:d.siglaAlloggio,model:d});
  card.querySelector('.person-cognome').value = d.cognome; card.querySelector('.person-nome').value = d.nome;
  card.querySelectorAll('.person-cognome,.person-nome').forEach(el => {el.readOnly=true;el.classList.remove('has-error');});
  card.querySelector('.person-cognome').parentElement.querySelector('.field-hint').style.visibility='hidden';
  card.classList.add('locked'); setSearchBtnVisible(card,false);
  const locked = card.querySelector('.promemoria-bozza'); locked.replaceChildren();
  const accommodations=d.locked.filter(o=>o.accommodation),otherOptions=d.locked.filter(o=>!o.accommodation);
  if(accommodations.length){const label=document.createElement('label');label.className='label-alloggio';label.textContent='Alloggio';locked.appendChild(label);const line=document.createElement('div');line.className='readonly-box alloggio-box';line.textContent=accommodations.map(o=>o.name.replace(/^Alloggio:\s*/i,'')).join(', ')+(/^DM\d+$/.test(d.alloggio)?' ('+d.alloggio+')':'');locked.appendChild(line);}
  const options=document.createElement('div');options.className='options readonly';
  otherOptions.forEach(o=>{const label=document.createElement('label'),input=document.createElement('input');input.type='checkbox';input.checked=true;input.disabled=true;label.style.cursor='default';label.append(input,document.createTextNode(' 🔒 '+o.name+(d.managed?' ('+formatEuro(o.price/100)+')':'')));options.appendChild(label);});locked.appendChild(options);
  if(d.shared){const note=document.createElement('p');note.className='field-hint';note.textContent='Quote comuni e versamenti della prenotazione sono ripartiti fra le persone iscritte insieme.';locked.appendChild(note);}
  if(d.locked.length){const note=document.createElement('div');note.className='nota-locked';note.textContent='Opzioni non più modificabili';locked.appendChild(note);}
  const grid=card.querySelector('.transfer-grid');grid.replaceChildren();
  for(const group of ['All’andata','Al ritorno','Trasferimenti']) {
    const services=d.services.filter(s=>(s.direction || 'Trasferimenti')===group);if(!services.length)continue;
    const block=document.createElement('div');block.className='options transfer-options';
    const title=document.createElement('div');title.className='transfer-group-title';title.textContent=group==='All’andata'?'🛫 '+group:group==='Al ritorno'?'🛬 '+group:group;block.appendChild(title);
    services.forEach(s=>{const label=document.createElement('label'),input=document.createElement('input');input.type='checkbox';input.checked=s.selected;input.disabled=!MIBalance.phoneRequired && !MIBalance.editGrants?.[data.row];if(input.disabled)label.title='Per modificare usa il collegamento personale della prenotazione.';input.dataset.service=s.code;label.appendChild(input);label.append(document.createTextNode(' '+s.name+' ('+formatEuro(s.price/100)+')'));
      if(s.selected){const badge=document.createElement('span');badge.className='badge-preselected';badge.textContent='già incluso';label.appendChild(badge);}
      input.addEventListener('change',()=>{if(input.checked&&s.group)d.services.filter(other=>other.group===s.group&&other.code!==s.code).forEach(other=>{grid.querySelectorAll('input').forEach(el=>{if(el.dataset.service===other.code)el.checked=false;});});onOptionsChanged();});block.appendChild(label);});grid.appendChild(block);
  }
  card.querySelector('.transfer-heading').hidden=!d.services.length;grid.hidden=!d.services.length;
  card.querySelector('.loaded-data-section').style.display='block';
  syncRegisteredEmail();emailInput.readOnly=false;emailInput.type='text';emailInput.placeholder='Inserisci l’email completa';
  setCardStatus(card,'ok','Prenotazione caricata ✓');updateCardTitles();resetCalcState();
  if(data.partner?.persona && !persone.some(p=>p.loaded&&p.row===data.partner.row)) person.partnerIndex=loadPartnerCard(data.partner,false);
  setTimeout(()=>{if(!person.loaded)return;const first=grid.querySelector('input');if(first){grid.scrollIntoView({behavior:'smooth',block:'center'});first.focus({preventScroll:true});first.classList.add('tr-rf-focus-hint');setTimeout(()=>first.classList.remove('tr-rf-focus-hint'),1600);}},350);
}
