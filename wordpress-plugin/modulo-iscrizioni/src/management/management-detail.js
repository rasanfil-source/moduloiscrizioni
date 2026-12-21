    const participantOptionGroups=[['alloggio','Alloggio'],['supplemento','Supplementi'],['trasferimento','Trasferimenti'],['pranzo','Pasti'],['altro','Altro']];
    function participantOptionCategory(option,definition={}){
      const code=String(option.code||definition.code||''),name=String(option.name||definition.name||''),category=String(definition.category||'');
      if(code.startsWith('alloggio-')||category==='alloggio')return 'alloggio';
      if(code==='colazione'||code.startsWith('assicurazione-')||/assicurazione/i.test(name)||category==='supplemento')return 'supplemento';
      if(code.startsWith('pullman')||['pullman','trasferimento'].includes(category))return 'trasferimento';
      if(code==='pranzo'||category==='pranzo')return 'pranzo';
      return 'altro';
    }
    function participantOptionsGroups(options,definitions=[]){
      const definitionByCode=new Map(definitions.map(definition=>[definition.code,definition]));
      const grouped=(Array.isArray(options)?options:[]).filter(option=>Number(option.quantity??1)>0).reduce((all,option)=>{const category=participantOptionCategory(option,definitionByCode.get(option.code));(all[category]??=[]).push(option);return all;},{});
      return participantOptionGroups.filter(([category])=>grouped[category]?.length).map(([category,label])=>'<section class="mi-person-option-group" data-person-option-group="'+category+'"><h4>'+label+'</h4><p>'+grouped[category].map(option=>esc(String(option.name||option.code||'Opzione').replace(/\s*[—–]\s*/g,' - '))).join(' · ')+'</p></section>').join('');
    }
    function optionChangeText(change){
      const before=new Map((change?.before_options||[]).map(option=>[option.code||option.name,option]));
      const after=new Map((change?.after_options||[]).map(option=>[option.code||option.name,option]));
      return [...new Set([...before.keys(),...after.keys()])].map(code=>{const oldOption=before.get(code)||{},newOption=after.get(code)||{},oldQuantity=Number(oldOption.quantity||0),newQuantity=Number(newOption.quantity||0),name=newOption.name||oldOption.name||code;if(oldQuantity===newQuantity)return '';if(!oldQuantity)return 'Aggiunto: '+esc(name)+(newQuantity>1?' ('+newQuantity+')':'');if(!newQuantity)return 'Rimosso: '+esc(name);return esc(name)+': '+oldQuantity+' → '+newQuantity;}).filter(Boolean).join(' · ');
    }
    function input(key,label,value,type='text'){return `<label>${esc(label)}<input name="${esc(key)}" value="${esc(value)}" type="${['email','date','number','tel'].includes(type)?type:'text'}" maxlength="1000"></label>`;}
    function fieldInput(f,value){
      const name='field:'+f.key,label=f.label;
      if(['select','yesno'].includes(f.type)){const options=f.options||[];const choices=options.includes(value)||!value?options:[value,...options];return '<label>'+esc(label)+'<select name="'+esc(name)+'"><option value="">Non indicato</option>'+choices.map(v=>'<option value="'+esc(v)+'" '+(String(v)===String(value)?'selected':'')+'>'+esc(v)+'</option>').join('')+'</select></label>';}
      if(f.type==='textarea')return '<label>'+esc(label)+'<textarea name="'+esc(name)+'" maxlength="1000">'+esc(value)+'</textarea></label>';
      return input(name,label,value,f.type);
    }
    // @include management-economics.js
    async function detail(code,personNumber){
      updateEventContext();
      if(!await canLeave())return;const ticket=++generation;if(order!==code)currentPerson=null;order=code;personNumber=personNumber??currentPerson;say('Caricamento scheda…', 'busy');
      try{const b=await request('detail');if(ticket!==generation)return;booking=b;printList=null;parkPanels();dirty=false;select.disabled=false;const selectedPerson=b.participants.find(p=>p.number===Number(personNumber))||b.participants[0];currentPerson=selectedPerson?.number??null;document.title=(selectedPerson?personName(selectedPerson):'Iscritto')+' — Scheda iscritto';
        if(printButton){printButton.hidden=false;printButton.textContent='Stampa riepilogo iscrizione';}
        const detail = panelFragment(root, 'booking-detail');
        if (selectedPerson) detail.querySelector('h3').textContent = personName(selectedPerson);
        content.replaceChildren(panelFragment(root, 'booking-back'), detail);
        if (b.payment_expiry_review_required) content.prepend(panelFragment(root, 'expiry-warning'));
        else if (b.payment_deadline_review_required) content.prepend(panelFragment(root, 'deadline-warning'));
        renderEconomics(b,selectedPerson);
        if(selectedPerson&&(b.travel_participant_ids||[]).includes(selectedPerson.id)){
          const tools = panelFragment(root, 'travel-recovery').firstElementChild;
          content.querySelector('[data-person-intro-end]').before(tools);
          tools.querySelector('button').addEventListener('click',async e=>{
            const button=e.currentTarget;
            if(busy||pending||dirty)return say('Salva le modifiche prima di sostituire il collegamento.');
            if(!await ask('Il collegamento precedente smetterà di funzionare. Inviare quello nuovo al referente?','Sostituisci e invia'))return;
            button.disabled=true;
            try{const result=await request('travel_link_replace',{event_id:b.event_id,order_code:b.order_code,participant_id:selectedPerson.id});say(result.message, 'success');}
            catch(error){say(error.message, 'error');}finally{button.disabled=false;}
          });
        }
        if(selectedPerson && b.travel_details?.[selectedPerson.id]){
          content.querySelector('[data-person-intro-end]').insertAdjacentHTML('beforebegin','<section aria-label="Spostamenti" class="mi-person-travel"><h4>Spostamenti</h4>'+b.travel_details[selectedPerson.id].map(line=>'<p>'+esc(line)+'</p>').join('')+'</section>');
          const section=content.querySelector('.mi-person-travel');
          section.insertAdjacentHTML('beforeend',b.travel_forms?.[selectedPerson.id]||'');
          section.querySelectorAll('[data-travel-departure]').forEach(input=>input.addEventListener('input',()=>{
            const caret=input.selectionStart??input.value.length;
            const before=input.value.slice(0,caret).replace(/\D/g,'').length;
            const digits=input.value.replace(/\D/g,'').slice(0,12);
            input.value=digits.slice(0,2)+(digits.length>2?'/'+digits.slice(2,4):'')+(digits.length>4?'/'+digits.slice(4,8):'')+(digits.length>8?' '+digits.slice(8,10):'')+(digits.length>10?':'+digits.slice(10,12):'');
            let position=0,count=0;
            while(position<input.value.length&&count<before){if(/\d/.test(input.value[position]))count++;position++;}
            input.setSelectionRange(position,position);
          }));
          section.querySelectorAll('[data-travel-mode]').forEach(travelForm=>travelForm.addEventListener('submit',async e=>{
            e.preventDefault();
            e.stopPropagation();
            const form=e.currentTarget;
            if(busy||pending||(dirty&&dirtyForm!==form))return say('Salva prima le altre modifiche.');
            busy=true;
            form.inert=true;
            try{
              const result=await request('travel_mode',{...Object.fromEntries(new FormData(form)),participant_id:selectedPerson.id,event_id:b.event_id,order_code:b.order_code});
              dirty=false;dirtyForm=null;busy=false;
              await detail(b.order_code,selectedPerson.number);
              say(result.message, 'success');
            }catch(error){say(error.message, 'error');}
            finally{busy=false;form.inert=false;}
          }));
        }
        if(selectedPerson){
          const contact=content.querySelector('[data-person-contact]');
          const personal=b.fields.filter(f=>['participant_email','email','participant_phone','phone','mobile'].includes(f.key));
          const contacts=personal.map(f=>selectedPerson.fields?.[f.key]).filter(Boolean);contact.textContent='Contatti dell’iscritto: '+(contacts.join(' · ')||(selectedPerson.number===1?[b.buyer.email,b.buyer.phone].filter(Boolean).join(' · '):'Non indicati'));
          const companions=b.participants.filter(p=>p.id!==selectedPerson.id&&p.status==='ACTIVE').map(personName);if(companions.length)contact.insertAdjacentHTML('afterend','<p>Iscritto insieme con <strong>'+esc(new Intl.ListFormat('it',{style:'long',type:'conjunction'}).format(companions))+'</strong>.</p>');
        }
        if(b.can_adjust_due&&['CONFIRMED','PENDING_PAYMENT','CANCELLED','EXPIRED'].includes(b.status)){
          const adjustmentForm=b.can_adjust_due?'<details><summary>Rettifica il dovuto dell’iscrizione</summary><form data-adjust-due><label>Persona<select name="participant_id" required>'+b.participants.filter(p=>p.status==='ACTIVE'||['CANCELLED','EXPIRED'].includes(b.status)).map(p=>'<option value="'+p.id+'">'+esc(p.first_name+' '+p.last_name)+'</option>').join('')+'</select></label><label>Nuovo totale dell’iscrizione<input name="total" inputmode="decimal" required></label><label>Motivo<textarea name="reason" required maxlength="500"></textarea></label><button>Verifica e salva rettifica</button></form></details>':'';
          content.insertAdjacentHTML('beforeend',adjustmentForm);
        }
        if(b.can_change_options&&['CONFIRMED','PENDING_PAYMENT'].includes(b.status)&&(b.option_definitions||[]).length){
          const optionForm=(id,title,scope,selected)=>{const definitions=b.option_definitions.filter(o=>o.scope===scope&&!Object.prototype.hasOwnProperty.call(b.room_types||{},o.code));const person=scope==='TICKET'?b.participants.find(p=>p.id===id):null;
          const types=person?b.option_definitions.filter(o=>o.scope==='TICKET'&&b.room_types?.[o.code]):[];
          const currentType=(person?.options||[]).find(o=>Number(o.quantity)>0&&b.room_types?.[o.code])?.code||'';
          const assignment=person&&types.length?'<label>Tipo di alloggio<select name="accommodation_type"><option value="">Nessun alloggio</option>'+types.map(o=>'<option value="'+esc(o.code)+'" '+(o.code===currentType?'selected':'')+'>'+esc(o.name)+'</option>').join('')+'</select></label><label>Camera<select name="room"></select></label>':'';
          if(!definitions.length&&!assignment)return '';const grouped=definitions.reduce((all,definition)=>{const category=participantOptionCategory(definition,definition);(all[category]??=[]).push(definition);return all;},{});const fields=participantOptionGroups.filter(([category])=>grouped[category]?.length).map(([category,label])=>'<fieldset class="mi-person-option-group" data-person-option-group="'+category+'"><legend>'+label+'</legend>'+grouped[category].map(o=>'<label>'+esc(o.name)+(scope==='TICKET'&&Number(o.max_quantity??1)<=1?'<input type="checkbox" name="option:'+esc(o.code)+'" value="1" '+(Number((selected||[]).find(item=>item.code===o.code)?.quantity||0)>0?'checked':'')+'>':'<input type="number" min="0" max="'+Number(o.max_quantity??1)+'" step="1" name="option:'+esc(o.code)+'" value="'+Number((selected||[]).find(item=>item.code===o.code)?.quantity||0)+'">')+'</label>').join('')+'</fieldset>').join('');return '<form data-change-options="'+id+'"><h4>'+esc(title)+'</h4>'+fields+assignment+'<button type="submit">Verifica e salva servizi</button></form>';};
          content.insertAdjacentHTML('beforeend',optionForm(0,'Servizi comuni dell’iscrizione','ORDER',b.order_options));
          const serviceForms=selectedPerson&&selectedPerson.status==='ACTIVE'?optionForm(selectedPerson.id,'Servizi di '+personName(selectedPerson),'TICKET',selectedPerson.options):'';
          if(serviceForms)content.insertAdjacentHTML('beforeend','<details data-person-services-editor><summary>Cambia servizi e sistemazione</summary><p>Modifica servizi, tipo di alloggio e assegnazioni insieme. Prima di salvare vedrai la nuova quota. Incassi e rimborsi si registrano separatamente.</p>'+serviceForms+'</details>');
        }
        for(const form of content.querySelectorAll('form[data-change-options]')){
          bindRooms(form,b,selectedPerson);
        }
        const optionHistory=(b.option_changes||[]).filter(entry=>Number(entry.change?.participant_id)===Number(selectedPerson?.id)).map(entry=>({entry,changes:optionChangeText(entry.change)})).filter(item=>item.changes);
        if(optionHistory.length)content.insertAdjacentHTML('beforeend','<details><summary>Storico variazioni servizi</summary><ul>'+optionHistory.map(({entry,changes})=>'<li>'+changes+(entry.change.reason?' · '+esc(entry.change.reason):'')+' · '+esc(entry.actor_label)+' · '+esc(entry.created_at)+' UTC</li>').join('')+'</ul></details>');
        for(const p of selectedPerson?[selectedPerson]:[]){const definitions=new Map(b.fields.filter(f=>f.key!=='pullman').map(f=>[f.key,f]));Object.keys(p.fields).forEach(k=>{if(k==='pullman')return;if(!definitions.has(k))definitions.set(k,{key:k,label:k});});
          const selectedOptionGroups=participantOptionsGroups(p.options,b.option_definitions);
          const selectedOptions=selectedOptionGroups?`<div class="mi-person-options" aria-label="Servizi e sistemazioni scelti">${selectedOptionGroups}</div>`:'';
          const roomStatus=b.features?.rooms?'<p>Stanza: <strong>'+esc(p.room||'—')+'</strong></p>':'';
          content.insertAdjacentHTML('beforeend',`<form data-person="${p.number}" novalidate><fieldset ${p.status!=='ACTIVE'?'disabled':''}><legend>Dati dell’iscritto</legend>${roomStatus}${selectedOptions}<div class="mi-management-grid">${input('first_name','Nome',p.first_name)}${input('last_name','Cognome',p.last_name)}${[...definitions.values()].map(f=>fieldInput(f,p.fields[f.key]??'')).join('')}</div><p>Per rimuovere un dato facoltativo, svuota il campo e salva.</p><button type="submit">Salva iscritto</button> <button class="mi-danger" type="button" data-cancel="${p.id}">Annulla partecipazione</button></fieldset></form>`);
        }
        const personForm=content.querySelector('form[data-person]'),introEnd=content.querySelector('[data-person-intro-end]'),serviceEditor=content.querySelector('[data-person-services-editor]');if(personForm&&introEnd){introEnd.after(personForm);if(serviceEditor)personForm.after(serviceEditor);}
        const printFallback=content.querySelector('[data-booking-print]');
        if(personForm){
          const fieldset=personForm.querySelector('fieldset'),save=fieldset.querySelector('button[type="submit"]'),cancel=fieldset.querySelector('[data-cancel]');
          const actions=document.createElement('div');actions.className='mi-person-actions';
          save.disabled=fieldset.disabled;cancel.disabled=fieldset.disabled;
          actions.append(save);if(printButton)actions.append(printButton);actions.append(cancel);personForm.append(actions);printFallback.remove();
          personalBaselines.set(personForm,personalValues(personForm));save.hidden=true;
        }else if(printButton)printFallback.append(printButton);
        content.append(panelFragment(root, 'booking-back'));
        for(const back of content.querySelectorAll('[data-back]')){
          if(!root.classList.contains('mi-management--compact')){
            back.textContent=returnEvent?'Torna all’elenco partecipanti':'Torna ai risultati';
          }else if(root.closest('.mi-portal-modal')){
            back.removeAttribute('data-back');
            back.textContent='Chiudi la scheda';
            back.onclick=()=>root.closest('.mi-portal-modal').querySelector('button[data-mi-portal-booking-close]').click();
          }else if(root.dataset.managementUrl){
            const link=document.createElement('a');link.href=root.dataset.managementUrl;
            link.textContent='Apri la gestione dell’evento';back.replaceWith(link);
          }else back.remove();
        }
        if(personNumber){const person=content.querySelector('[data-person="'+Number(personNumber)+'"]');person?.scrollIntoView({block:'center'});person?.querySelector('input')?.focus();}
        say('');if(b.pending){pending=b.pending;say('Un salvataggio interrotto può essere completato.', 'error');const resume=document.createElement('button');resume.textContent='Completa il salvataggio interrotto';resume.onclick=()=>mutate(pending.operation,JSON.parse(pending.data));status.append(' ',resume);}
      }catch(e){if(ticket===generation)say('Scheda non disponibile. '+e.message, 'error');}
    }
    async function recoverConflict(operation,data,message){
      if(!order || !['participant','change_options'].includes(operation)){
        say(message+' Ricarica la scheda e controlla i dati prima di riprovare.', 'error');
        return;
      }
      const attr=operation==='participant'?'data-person':'data-change-options';
      const selector='form['+attr+'="'+Number(data.number??data.participant_id)+'"]';
      const old=content.querySelector(selector);
      if(!old || [...content.querySelectorAll('form[data-unsaved-edit]')].some(form=>form!==old)){
        say(message+' Conserva le altre modifiche prima di ricaricare la scheda.', 'error');
        return;
      }
      const edits=[...old.elements].filter(el=>el.name && (
        el.type==='checkbox'?el.checked!==el.defaultChecked:
        el.tagName==='SELECT'?[...el.options].some(o=>o.selected!==o.defaultSelected):el.value!==el.defaultValue
      ));
      if(edits.some(el=>el.name==='accommodation_type') && !edits.some(el=>el.name==='room'))edits.push(old.elements.namedItem('room'));
      const previousGeneration=generation;
      busy=false;dirty=false;dirtyForm=null;
      content.inert=true;
      try{await detail(order);}finally{content.inert=false;}
      if(generation!==previousGeneration+1)return;
      const form=content.querySelector(selector);
      if(!root.isConnected || form===old){dirty=true;dirtyForm=old;return;}
      if(!form || form.querySelector('fieldset:disabled'))return say(message+' Modifica non più disponibile.', 'error');
      for(const el of edits){
        const fresh=form.elements.namedItem(el.name);
        if(!fresh || fresh.disabled)continue;
        if(fresh.type==='checkbox')fresh.checked=el.checked;
        else if(fresh.tagName!=='SELECT'||[...fresh.options].some(o=>o.value===el.value&&!o.disabled))fresh.value=el.value;
        fresh.dispatchEvent(new Event('change',{bubbles:true}));
      }
      const panel=form.closest('details');if(panel)panel.open=true;
      form.scrollIntoView({block:'center'});
      say(message+' Scheda aggiornata. Ricontrolla le scelte e verifica di nuovo gli importi.', 'error');
    }
