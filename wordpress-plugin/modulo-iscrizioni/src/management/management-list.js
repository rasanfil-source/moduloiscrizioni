    async function allPeople(){
      const ticket=generation;currentPerson=null;returnEvent='';
      if(printButton)printButton.hidden=true;
      const archive = panelFragment(root, 'archive-search');
      archive.querySelector('[data-all-query]').value = allQuery;
      archive.querySelector('[data-all-status]').value = allStatus;
      archive.querySelector('[data-all-closed-label]').hidden = !!allStatus;
      archive.querySelector('[data-all-closed]').checked = allClosed;
      content.replaceChildren(archive);
      const resultCard = panelFragment(root, 'archive-person').firstElementChild.outerHTML;
      const host=content.querySelector('[data-all-results]'),more=content.querySelector('[data-all-more]');let offset=0,sequence=0,timer;
      const load=async(reset=true)=>{const seq=++sequence;if(reset){offset=0;host.replaceChildren();}more.hidden=true;say('Caricamento iscrizioni…', 'busy');
        try{const data=await request('all_people',{query:allQuery,period,offset,status:allStatus,sort:allSort,include_closed:allClosed?'1':'0'});if(ticket!==generation||seq!==sequence)return;
          const labels={CONFIRMED:'Confermata',PENDING_PAYMENT:'Da pagare',TRAVEL_PENDING: 'Prenotazione in attesa di un passaggio', WAITLISTED:'Lista d’attesa',WAITLIST_OFFERED:'Posto proposto',CANCELLED:'Annullata',EXPIRED:'Scaduta per mancato pagamento'};
          host.insertAdjacentHTML('beforeend', data.items.map(p => {
            const state = ['CANCELLED','EXPIRED'].includes(p.status) ? p.status : p.booking_status;
            return fillPanel(resultCard, {
              code:p.order_code, event:Number(p.event_id), number:Number(p.number),
              name:[p.last_name,p.first_name].join(' '), title:p.event_title,
              date:String(p.created_at).slice(0,10).split('-').reverse().join('/'),
              status:labels[state] ? ' · ' + labels[state] : ''
            });
          }).join(''));
          offset+=data.items.length;more.hidden=!data.more;say(offset?'Iscrizioni visualizzate: '+offset+'.':'Nessuna iscrizione trovata.');
        }catch(error){if(ticket===generation&&seq===sequence)say('Ricerca non disponibile. '+error.message, 'error');}
      };
      const allFilters=content.querySelector('.mi-management-grid'),searchBar=document.createElement('div');searchBar.className='mi-management-search mi-search-order-row';
      const searchButton=document.createElement('button');searchButton.type='button';searchButton.textContent='Cerca';searchButton.dataset.allSearch='';searchButton.onclick=()=>{clearTimeout(timer);load();};
      const filterButton=document.createElement('button');filterButton.type='button';filterButton.textContent='Filtri';filterButton.dataset.allFiltersToggle='';
      const syncAllFilterCount=()=>{const count=Number(!!allStatus)+Number(!allStatus&&allClosed);filterButton.textContent='Filtri'+(count?' ('+count+')':'');};syncAllFilterCount();
      allFilters.hidden=true;filterButton.setAttribute('aria-expanded','false');filterButton.onclick=()=>{allFilters.hidden=!allFilters.hidden;filterButton.setAttribute('aria-expanded',String(!allFilters.hidden));};
      allFilters.before(searchBar);searchBar.append(content.querySelector('[data-all-query]').closest('label'),searchButton,filterButton,registrationSortMenu(root,allSort,key=>{allSort=key;saveRegistrationSort(key);clearTimeout(timer);load();}));
      content.querySelector('[data-all-query]').onkeydown=e=>{if(e.key==='Enter'){e.preventDefault();clearTimeout(timer);load();}};
      content.querySelector('[data-all-query]').oninput=e=>{allQuery=e.target.value;clearTimeout(timer);sequence++;timer=setTimeout(()=>{if(ticket===generation)load();},250);};
      content.querySelector('[data-all-status]').onchange=e=>{allStatus=e.target.value;content.querySelector('[data-all-closed-label]').hidden=!!allStatus;syncAllFilterCount();clearTimeout(timer);load();};
      content.querySelector('[data-all-closed]').onchange=e=>{allClosed=e.target.checked;syncAllFilterCount();load();};more.onclick=()=>load(false);await load();
    }
    async function summary(recovery=null){
      updateEventContext();
      if(!await canLeave())return;const ticket=++generation;order='';booking=null;printList=null;parkPanels();content.replaceChildren();const sheetLink=root.querySelector('[data-open-sheet]'),sheetSync=root.querySelector('[data-sheet-sync]');if(sheetLink){sheetLink.hidden=true;sheetLink.removeAttribute('href');}if(sheetSync)sheetSync.hidden=true;if(sheetMenu){sheetMenu.open=false;sheetMenu.hidden=true;}if(!event){await allPeople();return;}say('Caricamento riepilogo…', 'busy');
      if(printButton){printButton.hidden=false;printButton.textContent='Stampa riepilogo iscritti';}returnEvent=event;currentPerson=null;
      try{const firstSort=listEvent!==event ? readRegistrationSort() :
          (listContext.shown===30 && initialContext(listContext)?.sort);
        const data=await request('summary',firstSort ? {first_sort:firstSort} : {});if(ticket!==generation)return;
        data.items=data.items||[];data.people=data.people||[];
        const metrics=data.metrics;
        const loadPanel=async(panel)=>{
          if(!data.lazy_panels)return panel==='offers'?{offers:data.items.filter(x=>x.status==='WAITLIST_OFFERED')}:panel==='attendance'?{people:data.people.filter(p=>['CONFIRMED','PENDING_PAYMENT'].includes(p.status))}:data;
          const result=await request('summary_panel',{panel});
          if(ticket!==generation)throw new Error('La selezione è cambiata.');
          return result;
        };
        const lazyPanel=(element,load)=>{
          let loaded=false,loading=false;
          const message=document.createElement('p');message.setAttribute('role','status');element.append(message);
          const run=async()=>{
            if(!element.open||loaded||loading||ticket!==generation)return;
            loading=true;message.textContent='Caricamento…';
            try{await load();if(ticket!==generation)return;loaded=true;message.remove();}
            catch(error){if(ticket!==generation)return;message.textContent='Caricamento non disponibile. '+error.message+' ';const retry=document.createElement('button');retry.type='button';retry.textContent='Riprova';retry.onclick=run;message.append(retry);}
            finally{loading=false;}
          };
          element.addEventListener('toggle',run);
          if(element.open)run();
        };
        const attendanceWindow=data.attendance_availability;
        if(attendanceWindow?.enabled&&!attendanceWindow.available&&attendanceWindow.starts_at>attendanceWindow.server_now){
          const activate=()=>{if(ticket!==generation)return;if(busy||dirty){setTimeout(activate,1000);return;}summary();};
          setTimeout(activate,Math.min(2147483647,Math.max(1000,(attendanceWindow.starts_at-attendanceWindow.server_now)*1000)));
        }
        const active=data.items.filter(x=>x.active),sum=k=>metrics?Number(metrics[k]||0):active.reduce((n,x)=>n+Number(x[k]||0),0);
        const people=state=>metrics?Number(metrics.states[state]||0):data.items.filter(x=>x.status===state).reduce((n,x)=>n+x.participants,0);
        const receivable=metrics?metrics.receivable:data.items.filter(x=>x.collectible??['CONFIRMED','PENDING_PAYMENT'].includes(x.status)).reduce((n,x)=>n+x.balance,0);
        const netPaid=metrics?metrics.paid:data.items.reduce((n,x)=>n+x.paid,0);
        const features=data.features||{rooms:true,payments:true,deposit:true};

        const summary = panelFragment(root, 'event-summary');
        const prototype = panelFragment(root, 'summary-card').firstElementChild;
        function summaryCard(label, value, detail, attention, key) {
          const card = prototype.cloneNode(true);
          if (attention) card.classList.add('mi-summary-card--attention');
          if (key) card.classList.add('mi-summary-card--' + key);
          card.querySelector('span').textContent = label;
          card.querySelector('strong').textContent = value;
          appendLines(card.querySelector('small'), [].concat(detail));
          return card;
        }
        const travelRows = people('TRAVEL_PENDING') > 0;
        const waitlistRows = people('WAITLISTED') > 0 || people('WAITLIST_OFFERED') > 0;
        const registeredPeople=people('CONFIRMED')+people('PENDING_PAYMENT')+people('TRAVEL_PENDING');
        const paymentCounts=data.payment_counts||{};
        const depositCovered=Number(paymentCounts.deposit_covered||0),refundDue=Number(paymentCounts.refund_due||0),refundPeople=Number(paymentCounts.refund_people||0),refundUnknown=Number(paymentCounts.refund_unknown||0);
        const hasTravelOverview=Object.hasOwn(data,'travel_overview');
        const travelOverview=data.travel_overview;
        const missingCount=sum('missing');
        const missingCard=missingCount>0?summaryCard('Dati mancanti',missingCount,'Richiede attenzione',true,'missing'):'';
        let travelCard;
        if (hasTravelOverview && travelOverview) {
          const waiting = Number(travelOverview.waiting || 0);
          const details = [
            'Posti disponibili: ' + Number(travelOverview.available || 0),
            'Posti assegnati: ' + Number(travelOverview.assigned || 0)
          ];
          if (Number(travelOverview.reserved) > 0) details.push('Riservati in attesa di risposta: ' + Number(travelOverview.reserved));
          travelCard = summaryCard('Passaggi auto', waiting + ' in attesa', details, waiting > 0, 'travel');
        } else if (hasTravelOverview) {
          travelCard = summaryCard('Passaggi auto', '—', 'Riepilogo non disponibile. Aggiorna per riprovare.', false, 'travel');
        } else if (travelRows) {
          travelCard = summaryCard('Passaggi da trovare', people('TRAVEL_PENDING'), 'Partecipazione subordinata al viaggio');
        }
        const refundCard=(refundDue>0||refundUnknown>0)?summaryCard('Rimborsi da registrare',money(refundDue),[refundPeople?refundPeople+' persone da rimborsare':'',refundUnknown?refundUnknown+' da verificare':''].filter(Boolean).join(' · ')||'Da verificare',true,'refund'):'';
        const summaryCards=[summaryCard('Iscritti',registeredPeople,features.deposit?'Caparra versata: '+depositCovered:'Confermati: '+people('CONFIRMED')),features.payments?summaryCard('Da incassare',money(receivable),'Versato netto: '+money(netPaid),receivable>0):'',refundCard,features.rooms?summaryCard('Senza camera',sum('unassigned'),sum('unassigned')?'Da assegnare':'Nessuna persona',sum('unassigned')>0):'',missingCard,travelCard,waitlistRows?summaryCard('Lista d’attesa',people('WAITLISTED')+people('WAITLIST_OFFERED'),'In attesa: '+people('WAITLISTED')+' · Proposte: '+people('WAITLIST_OFFERED')):''].filter(Boolean);
        summary.querySelector('.mi-management-summary-cards').append(...summaryCards);
        summary.querySelector('.mi-new-registration').setAttribute('href', data.registration_url || '#');
        content.replaceChildren(summary);
        if(hasTravelOverview){
          const selectedEvent=event;
          const panel=createTravelCrewsPanel(root,()=>request('travel_crews',{event_id:selectedEvent}),esc,()=>ticket===generation&&event===selectedEvent,data=>request('travel_move',{...data,event_id:selectedEvent}),({action,...data})=>request('travel_crew_action',{...data,event_id:selectedEvent,crew_action:action}));
          content.querySelector('.mi-management-summary').after(panel);
        }
        const newRegistration=content.querySelector('[data-new-registration]');
        if(eventActions){eventActions.hidden=false;const actionBar=document.createElement('div');actionBar.className='mi-management-actionbar';newRegistration.before(actionBar);actionBar.append(eventActions,newRegistration);}
        // I conteggi restano visibili a ogni larghezza senza un riquadro da espandere.
        arrangeManagement();
        if(!features.payments)content.querySelector('[data-net-paid]')?.setAttribute('hidden','');

        if(listEvent!==event){listContext={query:'',filter:'all',state:'',requests:'',deadline:'',room:'',service:'',sort:readRegistrationSort(),view:'people',shown:30};listEvent=event;}
        listContext.view='people';listContext.orderService='';
        applyAttendanceSort(listContext,data.attendance_availability?.available);
        const states={CONFIRMED:'Partecipante',PENDING_PAYMENT:'Pagamento atteso',TRAVEL_PENDING: 'Prenotazione in attesa di un passaggio', WAITLISTED:'Lista d’attesa',WAITLIST_OFFERED:'Posto proposto',CANCELLED:'Annullata',EXPIRED:'Scaduta per mancato pagamento'};
        const hasAssignedRide=row=>row.status==='TRAVEL_PENDING'&&row.travel_state==='ASSIGNED';
        const stateLabel=row=>{
          if(hasAssignedRide(row))return 'Passaggio confermato · prenotazione in attesa';
          if(row.status==='EXPIRED'&&!features.payments)return 'Scaduta';
          if(!features.payments||!['CONFIRMED','PENDING_PAYMENT'].includes(row.status))return states[row.status]||row.status;
          if(row.deposit_plan&&row.deposit_due===null)return 'Caparre da verificare';
          if(row.balance<=0)return 'Saldato';
          if(row.deposit_plan??features.deposit)return row.deposit_missing>0?'Caparra attesa':'Saldo atteso';
          return 'Pagamento atteso';
        };
        const stateClass=row=>hasAssignedRide(row)?'waitlist':({CONFIRMED:'confirmed',PENDING_PAYMENT:'pending',TRAVEL_PENDING:'waitlist', WAITLISTED:'waitlist',WAITLIST_OFFERED:'offered',CANCELLED:'cancelled',EXPIRED:'expired'}[row.status]||'neutral');
        const search=content.querySelector('[data-query]');search.value=listContext.query;
        if(listContext.filter==='balance')listContext.filter='all';
        const criticalOptions=[['all','Tutte le iscrizioni'],['missing','Dati mancanti'],...(features.rooms?[['unassigned','Senza camera']]:[])];
        content.querySelector('[data-list]').insertAdjacentHTML('beforebegin','<label>Manca qualcosa?<select data-critical-filter>'+criticalOptions.map(([value,label])=>'<option value="'+value+'">'+label+'</option>').join('')+'</select></label>');
        const criticalFilter=content.querySelector('[data-critical-filter]');
        if(listContext.deposit===undefined)listContext.deposit='';
        const paymentOptions=[['','Tutti gli iscritti'],...(features.deposit?[['none','Nessun versamento'],['partial','Caparra da completare'],['covered','Caparra versata']]:[['unpaid','Da saldare']]),['settled','Saldato']];
        content.querySelector('[data-list]').insertAdjacentHTML('beforebegin','<label>Stato<select data-deposit-filter>'+paymentOptions.map(([value,label])=>'<option value="'+value+'">'+label+'</option>').join('')+'</select></label>');
        const depositFilter=content.querySelector('[data-deposit-filter]');depositFilter.value=listContext.deposit||'';depositFilter.onchange=()=>{listContext.deposit=depositFilter.value;listContext.shown=30;draw();};
        listContext.state='';
        const utc=value=>{if(!value)return null;const date=new Date(value.includes('T')?value:value.replace(' ','T')+'Z');return Number.isNaN(date.getTime())?null:date;};
        const deadlineLabel=value=>utc(value)?.toLocaleString('it-IT')||'Non indicata';
        content.querySelector('[data-list]').insertAdjacentHTML('beforebegin','<div class="mi-management-grid"><label>Richieste particolari<select data-request-filter><option value="">Tutte le iscrizioni</option><option value="yes">Richieste particolari</option></select></label><label>Scadenza del posto proposto<select data-deadline-filter><option value="">Tutte le scadenze</option><option value="soon">Entro 24 ore</option><option value="expired">Termine trascorso</option></select></label><label>Servizio individuale<select data-service-filter><option value="">Tutti i servizi</option></select></label></div>');
        const requestFilter=content.querySelector('[data-request-filter]'),deadlineFilter=content.querySelector('[data-deadline-filter]'),serviceFilter=content.querySelector('[data-service-filter]');
        content.querySelector('[data-deposit-filter]').closest('label').hidden=!features.payments;
        listContext.room='';
        requestFilter.closest('label').hidden=!(metrics?metrics.has_requests:data.items.some(x=>String(x.requests||'').trim()));
        deadlineFilter.closest('label').hidden=!(metrics?metrics.offers:data.items.some(x=>x.status==='WAITLIST_OFFERED'));
        if(!features.rooms){listContext.room='';if(listContext.filter==='unassigned')listContext.filter='all';}
        if(!features.payments&&listContext.filter==='balance')listContext.filter='all';
        if(!features.payments)listContext.deposit='';
        requestFilter.value=listContext.requests;deadlineFilter.value=listContext.deadline;
        const requestMatch=x=>!listContext.requests||(String(x.requests||'').trim()&&(listContext.requests==='yes'||(listContext.requests==='reviewed'?x.requests_reviewed:!x.requests_reviewed)));
        const deadlineMatch=x=>{if(!listContext.deadline)return true;if(x.status!=='WAITLIST_OFFERED')return false;const deadline=utc(x.offer_expires_at);if(!deadline)return false;const remaining=deadline.getTime()-Date.now();return listContext.deadline==='expired'?remaining<=0:remaining>0&&remaining<=86400000;};
        const personLogistics=p=>(!listContext.room||(listContext.room==='unassigned'?!p.room:p.room===(listContext.room.startsWith('room:')?listContext.room.slice(5):listContext.room)))&&(!listContext.service||(p.options||[]).some(o=>(o.code||o.name)===listContext.service&&Number(o.quantity)>0));
        let roomPeople=data.people,admitted=roomPeople.filter(p=>['CONFIRMED','PENDING_PAYMENT','TRAVEL_PENDING'].includes(p.status));
        let rooms=data.rooms||[];
        booking={version:data.rooms_version||''};
        // @include management-assignments.js
        const optionDefinitions=new Map((data.option_definitions||[]).map(option=>[option.code,option]));
        const services=new Map();for(const option of data.service_totals||admitted.flatMap(p=>p.options||[])){const key=option.code||option.name;if(String(key).startsWith('alloggio-'))continue;const definition=optionDefinitions.get(key)||{};const category=participantOptionCategory(option,definition);const grouped=category+'|'+key,item=services.get(grouped)||{name:option.name||key,quantity:0,people:0,category};item.quantity+=Number(option.quantity||0);item.people+=option.people??(Number(option.quantity)>0?1:0);services.set(grouped,item);}
        if(services.size){const labels=Object.fromEntries(participantOptionGroups);const grouped=[...services.values()].reduce((all,service)=>{(all[service.category]??=[]).push(service);return all;},{});content.querySelector('[data-list]').insertAdjacentHTML('beforebegin','<div data-person-services>'+participantOptionGroups.filter(([category])=>grouped[category]?.length).map(([category])=>'<h4>'+esc(labels[category])+'</h4><ul>'+grouped[category].map(service=>'<li>'+esc(service.name)+': '+service.people+' '+(service.people===1?'persona':'persone')+'</li>').join('')+'</ul>').join('')+'</div>');}
        const orderServices=new Map();for(const option of data.order_service_totals||data.items.filter(x=>['CONFIRMED','PENDING_PAYMENT'].includes(x.status)).flatMap(order=>order.order_options||[])){const key=option.code||option.name;const item=orderServices.get(key)||{name:option.name||key,quantity:0,orders:0};item.quantity+=Number(option.quantity||0);item.orders+=option.orders??(Number(option.quantity)>0?1:0);orderServices.set(key,item);}
        if(orderServices.size)content.querySelector('[data-list]').insertAdjacentHTML('beforebegin','<details data-order-services><summary>Servizi acquistati per iscrizione</summary><ul>'+[...orderServices].map(([key,service])=>'<li>'+esc(service.name)+': '+service.quantity+' unità</li>').join('')+'</ul><p>Le quantità sono conteggiate una volta per iscrizione e non attribuite ai singoli partecipanti.</p></details>');
        const allServices=new Map();for(const option of data.service_filters||data.people.flatMap(person=>person.options||[]))allServices.set(option.code||option.name,{name:option.name||option.code});
        serviceFilter.closest('label').hidden=allServices.size===0;
        for(const [key,service] of [...allServices].sort((a,b)=>String(a[1].name).localeCompare(String(b[1].name),'it',{sensitivity:'base'}))){const option=document.createElement('option');option.value=key;option.textContent=service.name;serviceFilter.append(option);}serviceFilter.value=listContext.service;
        const offersCount=metrics?metrics.offers:data.items.filter(x=>x.status==='WAITLIST_OFFERED').length;
        if(offersCount){
          const offerPanel=document.createElement('details');offerPanel.dataset.offerPanel='';offerPanel.innerHTML='<summary>Posti proposti e scadenze ('+offersCount+' iscrizioni)</summary><p>La scadenza del termine non comporta l’annullamento immediato: lo stato viene aggiornato dal processo automatico.</p>';content.querySelector('[data-list]').before(offerPanel);
          lazyPanel(offerPanel,async()=>{const result=await loadPanel('offers');if(ticket!==generation)return;offerPanel.insertAdjacentHTML('beforeend','<ul>'+result.offers.map(x=>'<li>'+esc(x.name)+' · '+esc(deadlineLabel(x.offer_expires_at))+' <button data-open="'+esc(x.code)+'">Apri iscrizione</button></li>').join('')+'</ul>');});
        }
        const columns=[['name','Partecipante']];
        if(features.payments)columns.push(['status','Stato']);
        columns.push(['email','Email'],['phone','Telefono'],['future_events','eventi futuri']);
        if(features.rooms)columns.push(['room','Camera']);
        if(metrics?metrics.has_missing:data.items.some(row=>Number(row.missing)>0))columns.push(['missing','Dati mancanti']);
        if(metrics?metrics.has_requests:data.items.some(row=>String(row.requests||'').trim()))columns.push(['requests','Richieste particolari']);
        if(offersCount)columns.push(['offer_expires_at','Scadenza posto proposto (ora locale)']);
        if(metrics?metrics.has_attendance:(data.people||[]).some(row=>['PRESENT','ABSENT'].includes(row.attendance?.state||row.attendance)))columns.push(['attendance','Presenza effettiva']);
        const extraKeys=new Set(data.field_keys||(data.people||[]).flatMap(p=>Object.keys(p.fields||{})));for(const key of extraKeys){const label=data.field_labels?.[key]||'',contactField=/\b(e-?mail|posta elettronica|telefono|cellulare|cell\.)\b/i.test(label)||/^(participant_)?(e?mail|phone|mobile|telefono|cellulare)/i.test(key);if(/^[a-z][a-z0-9_-]*$/.test(key)&&label&&(!contactField||key.startsWith('custom_')))columns.push(['field:'+key,label]);}
        const questionLabels=new Map(columns.filter(([key])=>key.startsWith('field:custom_')).map(([key],index)=>[key,'D'+(index+1)]));
        const reportLabel=(key,label)=>key==='future_events'?'futuri':questionLabels.get(key)||label;
        let savedReportColumns=[],hasSavedReportColumns=false;try{const saved=localStorage.getItem('mi-report-columns:'+event);hasSavedReportColumns=saved!==null;savedReportColumns=JSON.parse(saved||'[]');if(!Array.isArray(savedReportColumns)){savedReportColumns=[];hasSavedReportColumns=false;}}catch(error){savedReportColumns=[];hasSavedReportColumns=false;}
        const compactSaved=hasSavedReportColumns&&savedReportColumns.includes('compact');
        if(compactSaved)savedReportColumns=['compact'];
        const defaultReportColumns=new Set(columns.map(([key])=>key).filter(key=>key!=='status'&&key!=='future_events'));
        content.querySelector('[data-list]').insertAdjacentHTML('afterend','<section data-participant-reports><header class="mi-report-heading"><h3>Rapporti partecipanti</h3></header><details data-export-settings><summary>Scegli i dati del rapporto</summary><div class="mi-report-columns">'+columns.map(([key,label])=>'<label><input type="checkbox" data-export-column="'+esc(key)+'" '+((hasSavedReportColumns?savedReportColumns.includes(key):defaultReportColumns.has(key))?'checked':'')+'> '+esc(questionLabels.has(key)?questionLabels.get(key)+' — '+label:label)+'</label>').join('')+'</div></details><div class="mi-booking-detail__actions" data-report-actions><button data-export><span class="mi-action-icon mi-action-icon--excel" aria-hidden="true">▦</span><span>Esporta Excel</span></button></div></section>');
        content.querySelector('.mi-report-columns').insertAdjacentHTML('afterbegin','<label><input type="checkbox" data-export-column="compact" '+(compactSaved?'checked':'')+'> Elenco compatto</label>');
        content.querySelectorAll('[data-export-column]').forEach(input=>input.addEventListener('change',()=>{
          if(input.checked){if(input.dataset.exportColumn==='compact')content.querySelectorAll('[data-export-column]:not([data-export-column="compact"])').forEach(other=>other.checked=false);else content.querySelector('[data-export-column="compact"]').checked=false;}
          try{localStorage.setItem('mi-report-columns:'+event,JSON.stringify([...content.querySelectorAll('[data-export-column]:checked')].map(item=>item.dataset.exportColumn)));}catch(error){/* La scelta resta valida per la sessione corrente. */}
        }));
        const compactSelected=()=>listContext.view==='people'&&content.querySelector('[data-export-column="compact"]').checked;
        if(printButton){printButton.innerHTML='<svg class="mi-action-icon mi-action-icon--print" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M6 9V3h12v6M6 17H4a2 2 0 0 1-2-2v-4a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v4a2 2 0 0 1-2 2h-2"/><path d="M6 14h12v7H6z"/></svg><span>Stampa</span>';content.querySelector('[data-report-actions]').prepend(printButton);}
        if(!features.rooms&&listContext.sort==='room')listContext.sort='name';
        const searchBar=document.createElement('div');searchBar.className='mi-management-search mi-search-order-row';searchBar.append(search.closest('label'),content.querySelector('[data-clear-query]'));content.querySelector('[data-list]').before(searchBar);
        const participantHeading=document.createElement('h3');participantHeading.dataset.participantHeading='';
        participantHeading.append(panelFragment(root, 'heading'));
        const listHost=content.querySelector('[data-list]');
        listHost.before(participantHeading);
        const filterSection=document.createElement('section');filterSection.dataset.participantFilters='';
        filterSection.append(panelFragment(root, 'filters'));participantHeading.before(filterSection);
        const filterControls=filterSection.querySelector('div');filterControls.append(searchBar,depositFilter.closest('label'),criticalFilter.closest('label'),serviceFilter.closest('label'),requestFilter.closest('label'),deadlineFilter.closest('label'));
        const closedLabel=document.createElement('label');closedLabel.className='mi-include-closed';
        const closedToggle=document.createElement('input');closedToggle.type='checkbox';closedToggle.checked=!!listContext.includeClosed;closedToggle.dataset.includeClosed='';closedLabel.append(closedToggle,' Mostra anche le iscrizioni chiuse');filterSection.append(closedLabel);
        const advancedFilters=document.createElement('details');advancedFilters.className='mi-advanced-filters';

        advancedFilters.append(panelFragment(root, 'advanced'));
        filterControls.before(searchBar,advancedFilters);advancedFilters.append(filterControls,closedLabel);
        const activeFilterCount=()=>[listContext.filter&&listContext.filter!=='all',listContext.deposit,listContext.service,listContext.requests,listContext.deadline,listContext.includeClosed].filter(Boolean).length;
        advancedFilters.open=false;
        closedToggle.onchange=()=>{listContext.includeClosed=closedToggle.checked;listContext.shown=30;draw();};
        if(data.attendance_availability?.available){
          if(metrics?metrics.admitted:data.people.some(person=>['CONFIRMED','PENDING_PAYMENT'].includes(person.status))){
            const attendancePanel = panelFragment(root, 'attendance').firstElementChild;
            listHost.after(attendancePanel);
            lazyPanel(attendancePanel, async () => {
              const result = await loadPanel('attendance');
              if (ticket !== generation) return;
              attendancePanel.append(attendanceForm(root, result.people, esc));
              const selectAll = checked => {
                attendancePanel.querySelectorAll('[data-attendance-person]').forEach(input => input.checked = checked);
              };
              attendancePanel.querySelector('[data-attendance-select-all]').onclick = () => selectAll(true);
              attendancePanel.querySelector('[data-attendance-clear-all]').onclick = () => selectAll(false);
              const disableControls = disabled => {
                attendancePanel.querySelectorAll('button,input,select').forEach(control => control.disabled = disabled);
              };
              attendancePanel.querySelector('form').onsubmit = async e => {
                e.preventDefault();
                const changes = [...attendancePanel.querySelectorAll('[data-attendance-person]:checked')].map(input => ({
                  id: Number(input.dataset.attendancePerson),
                  attendance: input.closest('tr').querySelector('[data-attendance-state]').value
                }));
                if (!changes.length) {
                  say('Seleziona almeno una persona.', 'error');
                  return;
                }
                busy = true;
                disableControls(true);
                say('Salvataggio presenze…', 'busy');
                try {
                  const result = await request('attendance_bulk', {data: JSON.stringify(changes)});
                  busy = false;
                  dirty = false;
                  dirtyForm = null;
                  await summary();
                  say(result.message, 'success');
                } catch (error) {
                  say('Presenze non salvate. ' + error.message, 'error');
                } finally {
                  busy = false;
                  disableControls(false);
                }
              };
            });
          }
        }
        search.closest('label').firstChild.textContent='Cerca nome ';serviceFilter.closest('label').firstChild.textContent='Servizio scelto';
        const searchButton=document.createElement('button');searchButton.type='button';searchButton.dataset.runQuery='';searchButton.textContent='Cerca';searchBar.append(searchButton);
        const filterButton=document.createElement('button');filterButton.type='button';filterButton.dataset.toggleFilters='';
        filterButton.append(...advancedFilters.querySelector('summary').cloneNode(true).childNodes);
        advancedFilters.querySelector('summary').hidden=true;
        advancedFilters.id='mi-participant-filters-'+requestId();filterButton.setAttribute('aria-controls',advancedFilters.id);
        const syncFilterButton=()=>filterButton.setAttribute('aria-expanded',String(advancedFilters.open));
        filterButton.onclick=()=>{advancedFilters.open=!advancedFilters.open;syncFilterButton();};
        advancedFilters.addEventListener('toggle',syncFilterButton);syncFilterButton();searchBar.append(filterButton);
        const clearSearch=content.querySelector('[data-clear-query]');clearSearch.type='button';clearSearch.textContent='×';clearSearch.setAttribute('aria-label','Cancella ricerca');clearSearch.title='Cancella ricerca';
        const searchInputWrap=document.createElement('span');searchInputWrap.className='mi-search-input';search.before(searchInputWrap);searchInputWrap.append(search,clearSearch);
        const searchStatus=document.createElement('span');searchStatus.setAttribute('role','status');searchStatus.setAttribute('aria-live','polite');filterSection.querySelector('header').append(searchStatus);
        if(features.rooms){
          const roomSection=document.createElement('details');roomSection.dataset.roomSection='';roomSection.innerHTML='<summary><span class="mi-room-section-icon" aria-hidden="true">🛏️</span><span class="mi-room-section-copy"><strong>Gestione camere</strong><small>Assegna o modifica le camere</small></span><span class="mi-room-section-chevron" aria-hidden="true">⌄</span></summary>';const attendancePanel=content.querySelector('[data-attendance-panel]');(attendancePanel||listHost).after(roomSection);
          if(recovery)roomSection.open=true;
          lazyPanel(roomSection,async()=>{
            const result=await loadPanel('rooms');if(ticket!==generation)return;
            roomPeople=result.people;admitted=roomPeople.filter(p=>['CONFIRMED','PENDING_PAYMENT','TRAVEL_PENDING'].includes(p.status));rooms=result.rooms||[];data.room_summary=result.room_summary;data.rooms=rooms;data.rooms_version=result.rooms_version;data.room_types=result.room_types||{};booking={version:result.rooms_version||''};
            renderRoomPanels();
            const checkEvent = event;
            const diagnostics = roomDiagnostics(
              () => request('room_diagnostics', {event_id:checkEvent}),
              () => generation === ticket && event === checkEvent && roomSection.open
            );
            roomSection.addEventListener('toggle', () => { if (!roomSection.open) diagnostics.open = false; });
            roomSection.append(diagnostics);
          const planner=content.querySelector('[data-room-planner]');if(planner){planner.querySelector('h3')?.remove();roomSection.append(planner);}
          for(const selector of ['[data-room-inventory]','[data-room-occupants]']){const panel=content.querySelector(selector);if(panel&&!panel.hidden)roomSection.append(panel);}
          });
        }
        const servicePanels=[...content.querySelectorAll('[data-person-services],[data-order-services]')];
        if(servicePanels.length){const serviceSection=document.createElement('details');serviceSection.dataset.serviceSummary='';serviceSection.innerHTML='<summary>Riepilogo servizi richiesti</summary><p>Per modificare i servizi (colazione, assicurazione, pullman…), vai su <strong>Gestisci → Cambia servizi e sistemazione</strong>; per l’alloggio, su <strong>Gestione camere → Cambia tipo di abitazione</strong>.</p>';content.querySelector('[data-participant-reports]').append(serviceSection);servicePanels.forEach(panel=>serviceSection.append(panel));}
        let exportRows=[],pageRows=[],pageTotal=0,pageFingerprint='',listGeneration=0;
        const readAll=async()=>{
          if(!data.server_paging)return exportRows;
          const context=JSON.stringify(listContext),result=[];let fingerprint='';
          do{const page=await request('list_page',{context,offset:result.length,limit:200});
            if(ticket!==generation||context!==JSON.stringify(listContext))throw new Error('La selezione è cambiata. Ripeti l’operazione.');
            if(fingerprint&&fingerprint!==page.fingerprint)throw new Error('I dati sono cambiati durante la lettura. Aggiorna e ripeti l’operazione.');
            fingerprint=page.fingerprint;result.push(...page.rows);
            if(result.length>=page.total)return result;
            if(!page.rows.length)throw new Error('Lettura incompleta. Riprova.');
          }while(true);
        };
        content.querySelector('[data-export]').onclick=async()=>{
          try { exportRows=await readAll();
          if(compactSelected()){
            exportRows=compactReportPeople(exportRows);
            if(!exportRows.length){say('Nessuna persona da esportare con i filtri attuali.');return;}
            const title=select.selectedOptions[0]?.textContent||'Evento',layout=createCompactReport(exportRows,title);
            const rows=[[title,...Array(layout.columns-1).fill('')],...layout.rows];
            const url=URL.createObjectURL(reportWorkbook(rows,{compact:true,layout})),link=document.createElement('a');link.href=url;link.download='evento-'+event+'-elenco-compatto.xlsx';link.click();setTimeout(()=>URL.revokeObjectURL(url),1000);say('Esportate '+exportRows.length+' persone in elenco compatto.', 'success');return;
          }
          const individual=listContext.view==='people',selected=reportColumnsWithTimestamps(individual?columns.filter(([key])=>content.querySelector('[data-export-column="'+key+'"]').checked):[['code','Iscrizione'],['name','Persone'],['status','Stato'],['paid','Versato netto (EUR)'],['balance','Residuo (EUR)']],features.registration_timestamps);
          if(!selected.length){say('Seleziona almeno una colonna.', 'error');return;}
          const rows=[selected.map(([key,label])=>reportLabel(key,label)),...exportRows.map(row=>selected.map(([key])=>key==='name'?row.name:key==='future_events'?(row.future_events||'Non rilevato'):key.startsWith('field:')?(row.fields?.[key.slice(6)]??''):key==='attendance'?({PRESENT:'Presente',ABSENT:'Assente',UNRECORDED:'Non rilevata'}[row.attendance?.state||row.attendance]||'Non rilevata'):key==='status'?stateLabel(row):key==='offer_expires_at'?deadlineLabel(row[key]):['paid','balance'].includes(key)?Number(row[key])/100:Array.isArray(row[key])?row[key].join(', '):row[key]))];
          const url=URL.createObjectURL(reportWorkbook(rows));const link=document.createElement('a');link.href=url;link.download='evento-'+event+'-'+(individual?'partecipanti':'iscrizioni')+'.xlsx';link.click();setTimeout(()=>URL.revokeObjectURL(url),1000);say('Esportati '+exportRows.length+' risultati filtrati.', 'success');
          }catch(error){say('Esportazione non completata. '+error.message, 'error');}
        };
        const sortMenu=registrationSortMenu(root,listContext.sort,key=>{listContext.sort=key;saveRegistrationSort(key);listContext.direction=key==='created_at'?'desc':'asc';listContext.shown=30;draw();});searchBar.append(sortMenu);
        const draw=async(append=false,provided=null)=>{
          sortMenu.sync(listContext.sort);
          const revision=++listGeneration;
          const activeCount=activeFilterCount();filterButton.querySelector('[data-filter-count]').textContent=activeCount?'('+activeCount+')':'';
          if(data.server_paging){
            try{
              if(provided){pageRows=provided.rows;pageTotal=provided.total;pageFingerprint=provided.fingerprint;}
              else{
                const wanted=append?pageRows.length:listContext.shown-30;
                // Anche gli elenchi ripristinati vengono caricati in pagine limitate.
                let rows=append?pageRows:[],fingerprint=append?pageFingerprint:'';
                do{const response=await request('list_page',{context:JSON.stringify(initialContext(listContext)||listContext),offset:rows.length,limit:30});
                  if(revision!==listGeneration||ticket!==generation)return;
                  if(fingerprint&&fingerprint!==response.fingerprint)throw new Error('I dati sono cambiati. Aggiorna il riepilogo per continuare.');
                  fingerprint=response.fingerprint;rows=rows.concat(response.rows);pageTotal=response.total;
                  if(!response.rows.length||rows.length>=pageTotal)break;
                }while(rows.length<=wanted);
                pageRows=rows;pageFingerprint=fingerprint;
              }
            }catch(error){if(revision===listGeneration&&ticket===generation)say('Lista non disponibile. '+error.message, 'error');return;}
          }
          const query=listContext.query.trim().toLocaleLowerCase('it'),filter=listContext.filter;
          const matches=p=>(p.name+' '+p.buyer+' '+p.code+' '+p.email+' '+p.phone).toLocaleLowerCase('it').includes(query);
          const open=p=>!['CANCELLED','EXPIRED'].includes(p.status);
          const depositMatch=x=>!listContext.deposit||((x.totals_known??x.economics_known??true)!==false&&['CONFIRMED','PENDING_PAYMENT'].includes(x.status)&&(listContext.deposit==='none'?x.paid<=0&&x.balance>0:listContext.deposit==='partial'?x.paid>0&&x.deposit_missing>0&&x.balance>0:listContext.deposit==='covered'?x.deposit_covered&&x.balance>0:listContext.deposit==='settled'?x.balance<=0:x.balance>0));
          const individual = listContext.view === 'people';
          let all = pageRows;
          if (!data.server_paging) {
            all = individual
              ? (data.people||[]).filter(p=>(listContext.includeClosed||['CANCELLED','EXPIRED'].includes(listContext.state)||open(p))&&depositMatch(p)&&personLogistics(p)&&deadlineMatch(p)&&requestMatch(p)&&(!listContext.state||p.status===listContext.state)&&matches(p)&&(filter==='all'||(open(p)&&(filter==='balance'?p.collectible:filter==='missing'?(p.missing||[]).length>0:p.unassigned))))
              : data.items.filter(x=>(listContext.includeClosed||['CANCELLED','EXPIRED'].includes(listContext.state)||open(x))&&depositMatch(x)&&(!listContext.orderService||(x.order_options||[]).some(o=>(o.code||o.name)===listContext.orderService&&Number(o.quantity)>0))&&deadlineMatch(x)&&requestMatch(x)&&(!(listContext.room||listContext.service)||(data.people||[]).some(p=>p.code===x.code&&personLogistics(p)))&&(!listContext.state||x.status===listContext.state)&&(filter==='all'||(x.active&&x[filter]>0&&(filter!=='balance'||(x.collectible??['CONFIRMED','PENDING_PAYMENT'].includes(x.status)))))&&((x.name+' '+x.code).toLocaleLowerCase('it').includes(query)||(data.people||[]).some(p=>p.code===x.code&&matches(p))));
            if (listContext.sort === 'created_at') {
              const direction = listContext.direction === 'asc' ? 1 : -1;
              all.sort((a,b) => direction * (
                String(a.created_at || '').localeCompare(String(b.created_at || '')) ||
                Number(a.registration_id || 0) - Number(b.registration_id || 0)
              ) || Number(a.id || 0) - Number(b.id || 0));
            } else {
              const collator = new Intl.Collator('it', {numeric:true, sensitivity:'base'});
              const direction = listContext.direction === 'desc' ? -1 : 1;
              const key = listContext.sort;
              all.sort((a,b) => Number(!open(a)) - Number(!open(b)) ||
                direction * collator.compare(String(a[key] || ''), String(b[key] || '')));
            }
          }
          const list = data.server_paging ? all : all.slice(0, listContext.shown);
          const total = data.server_paging ? pageTotal : all.length;
          exportRows=all;
          const titleParts=[];
          if(filter==='unassigned')titleParts.push('senza camera assegnata');
          if(filter==='missing')titleParts.push('con dati mancanti');
          const paymentTitle={none:'senza versamenti',partial:'con caparra da completare',covered:'con caparra versata e saldo atteso',settled:'con saldo versato',unpaid:'con pagamento da completare'}[listContext.deposit];
          if(paymentTitle)titleParts.push(paymentTitle);
          if(listContext.requests)titleParts.push(listContext.requests==='pending'?'con richieste particolari da verificare':listContext.requests==='reviewed'?'con richieste particolari verificate':'con richieste particolari');
          if(listContext.deadline)titleParts.push(listContext.deadline==='expired'?'con proposta di posto scaduta':'con proposta di posto in scadenza');
          if(listContext.service)titleParts.push('che hanno scelto '+(serviceFilter.selectedOptions[0]?.textContent||listContext.service));
          if(listContext.query.trim())titleParts.push('per la ricerca «'+listContext.query.trim()+'»');
          participantHeading.querySelector('.mi-participant-heading-label').textContent='Elenco partecipanti'+(titleParts.length?' '+titleParts.join(', '):'');
          participantHeading.querySelector('[data-participant-count]').textContent=String(total)+' '+(individual?(total===1?'persona':'persone'):(total===1?'iscrizione':'iscrizioni'));
          searchStatus.textContent='';
          const requestedRoomCode=person=>{
            const selected=(person.options||[]).find(option=>Number(option.quantity||0)>0&&data.room_types?.[option.code]);
            return selected?data.room_types[selected.code].prefix+'-':'';
          };
          const listHost = content.querySelector('[data-list]');
          if (individual) {
            listHost.innerHTML = participantTable(root, list, features.rooms, requestedRoomCode);
          } else {
            const peopleByOrder = new Map();
            for (const person of data.people || []) {
              if (!peopleByOrder.has(person.code)) peopleByOrder.set(person.code, []);
              peopleByOrder.get(person.code).push(person);
            }
            listHost.innerHTML = '<table><thead><tr><th>Iscrizione</th><th>Persone nell’iscrizione</th><th>Stato</th><th>Versato</th><th>Residuo</th><th class="mi-participant-actions"></th></tr></thead><tbody>' +
              list.map(x => '<tr><td>'+esc(x.code)+'</td><td>'+esc(x.name)+(peopleByOrder.get(x.code)||[]).map(p=>'<div>'+esc(p.name)+(p.status==='CANCELLED'?' (annullato)':p.status==='EXPIRED'?' (scaduto per mancato pagamento)':'')+'</div>').join('')+'</td><td><span class="mi-status-pill mi-status-pill--'+stateClass(x)+'">'+esc(stateLabel(x))+'</span></td><td>'+money(x.paid)+'</td><td>'+money(x.balance)+(x.deposit_plan?'<small>'+esc(depositText(x))+'</small>':'')+'</td><td class="mi-participant-actions"><button data-open="'+esc(x.code)+'">Gestisci</button></td></tr>').join('') + '</tbody></table>';
          }
          if (total > list.length) listHost.append(panelFragment(root, 'list-more'));
          if (!all.length) listHost.append(panelFragment(root, 'list-empty'));
          const participantStatusIndex = features.rooms ? 3 : 2;
          const participantMissingIndex = participantStatusIndex + 1;
          const showMissing=individual&&list.some(p=>(p.missing||[]).length);
          if(individual){
            const missingIndex=participantMissingIndex;content.querySelector('[data-list] th:nth-child('+(missingIndex+1)+')').hidden=!showMissing;
            content.querySelectorAll('[data-list] tbody tr').forEach((row,index)=>{
              const person=list[index],missing=[...(person.missing||[])];
              row.classList.toggle('mi-closed-registration', !open(person));
              const label=stateLabel(person);
              if(label!=='Partecipante'){
                const badge=document.createElement('span');
                badge.className='mi-status-pill mi-status-pill--'+stateClass(person);
                badge.textContent=label;
                row.querySelector('.mi-participant-name').append(badge);
              }
              if(missing.length){const attention=document.createElement('small');attention.className='mi-row-attention';attention.textContent=missing.join(' · ');row.querySelector('.mi-participant-name').append(attention);}
              row.cells[missingIndex].hidden=!showMissing;
            });
          }
          if(individual && data.attendance_availability?.available){
            const table=content.querySelector('[data-list] table');
            const statusIndex=participantStatusIndex,headerRow=table.tHead.rows[0],statusAnchor=headerRow.cells[statusIndex];
            const heading=document.createElement('th');heading.scope='col';heading.className='mi-attendance-cell';heading.textContent='Presente';headerRow.insertBefore(heading,statusAnchor);
            [...table.tBodies[0].rows].forEach((row,index)=>{
              const person=list[index],cell=row.insertCell(statusIndex);cell.className='mi-attendance-cell';
              if(!['CONFIRMED','PENDING_PAYMENT'].includes(person.status))return;
              const input=document.createElement('input');input.type='checkbox';input.dataset.attendanceToggle=person.id;input.setAttribute('aria-label','Presente: '+person.name);
              input.checked=(person.attendance?.state||person.attendance)==='PRESENT';cell.append(input);
              input.onchange=async()=>{const previous=!input.checked,state=input.checked?'PRESENT':'ABSENT';input.disabled=true;
                try{await request('attendance_bulk',{data:JSON.stringify([{id:person.id,attendance:state}])});person.attendance=state;const compact=(data.people||[]).find(p=>p.id===person.id);if(compact)compact.attendance=state;const bulk=content.querySelector('[data-attendance-person="'+person.id+'"]');if(bulk&&!bulk.checked)bulk.closest('tr').querySelector('[data-attendance-state]').value=state;pageFingerprint='';say('Presenza salvata. Il foglio verrà aggiornato.', 'success');}
                catch(error){input.checked=previous;say('Presenza non salvata. '+error.message, 'error');}finally{input.disabled=false;}
              };
            });
          }
          if(!features.payments&&!individual){content.querySelectorAll('[data-list] tr').forEach(row=>{row.children[3].hidden=true;row.children[4].hidden=true;});}
          const more=content.querySelector('[data-more]');if(more)more.onclick=()=>{listContext.shown+=30;draw(true);};
          criticalFilter.value=filter;
          for(const [index,key,label] of [[features.rooms?2:1,'name','Partecipante'],...(features.rooms?[[1,'room','Stanza']]:[])]){
            const header=content.querySelectorAll('[data-list] thead th')[index];
            const selected=listContext.sort===key,descending=selected&&listContext.direction==='desc';
            header.classList.add('mi-sortable-heading');
            header.setAttribute('aria-sort',selected?(descending?'descending':'ascending'):'none');
            const buttonTemplate = panelFragment(root, 'sort-column').firstElementChild.outerHTML;
            header.innerHTML = fillPanel(buttonTemplate, {key,label,arrow:selected?(descending?'↓':'↑'):'↕'});
            header.querySelector('button').onclick=async()=>{listContext.direction=selected&&!descending?'desc':'asc';listContext.sort=key;listContext.shown=30;await draw();content.querySelector('[data-sort-column="'+key+'"]')?.focus();};
          }

          listResize?.disconnect();
          if(list.length>10){
            const table=content.querySelector('[data-list] table'),shell=document.createElement('div'),viewport=document.createElement('div'),bottomHint=document.createElement('span'),sideHint=document.createElement('span');
            shell.className='mi-participant-scroll-shell';bottomHint.className='mi-scroll-hint mi-scroll-hint--bottom';sideHint.className='mi-scroll-hint mi-scroll-hint--side';bottomHint.setAttribute('aria-hidden','true');sideHint.setAttribute('aria-hidden','true');
            viewport.className='mi-participant-scroll';viewport.tabIndex=0;viewport.setAttribute('role','region');viewport.setAttribute('aria-label','Elenco partecipanti, scorri per vedere le altre righe');
            table.before(shell);shell.append(viewport,bottomHint,sideHint);viewport.append(table);
            const updateHints=()=>{const tolerance=2;bottomHint.hidden=viewport.scrollHeight-viewport.scrollTop-viewport.clientHeight<=tolerance;sideHint.hidden=viewport.scrollWidth-viewport.scrollLeft-viewport.clientWidth<=tolerance;};
            const fitRows=()=>{if(!table.isConnected){listResize?.disconnect();return;}const tenth=table.tBodies[0].rows[9];viewport.style.maxHeight=Math.ceil(tenth.getBoundingClientRect().bottom-table.getBoundingClientRect().top+2)+'px';updateHints();};
            viewport.addEventListener('scroll',updateHints,{passive:true});fitRows();listResize=new ResizeObserver(fitRows);listResize.observe(table);listResize.observe(viewport);
          }
        };
        criticalFilter.onchange=()=>{listContext.filter=criticalFilter.value;listContext.shown=30;draw();};
        let searchTimer;
        const runSearch=()=>{clearTimeout(searchTimer);listContext.query=search.value;listContext.shown=30;searchStatus.textContent='Ricerca in corso…';return draw();};
        content.querySelector('[data-clear-query]').onclick=()=>{search.value='';listContext.orderService='';runSearch();search.focus();};
        search.oninput=()=>{clearTimeout(searchTimer);++listGeneration;searchStatus.textContent='Ricerca in corso…';searchTimer=setTimeout(()=>{if(ticket===generation)runSearch();},200);};
        search.onkeydown=e=>{if(e.key==='Enter'){e.preventDefault();runSearch();}};
        searchButton.onclick=runSearch;

        requestFilter.onchange=()=>{listContext.requests=requestFilter.value;listContext.shown=30;draw();};deadlineFilter.onchange=()=>{listContext.deadline=deadlineFilter.value;listContext.shown=30;draw();};serviceFilter.onchange=()=>{listContext.service=serviceFilter.value;listContext.shown=30;draw();};
        await draw(false,initialPage(data.first_page,listContext));printList=async()=>{let printHost;const compactAncestors=[];const cleanup=()=>{printHost?.remove();compactAncestors.forEach(element=>element.classList.remove('mi-compact-print-path'));root.classList.remove('mi-printing-list','mi-printing-compact');document.body.classList.remove('mi-management-printing');};try{
          if(compactSelected()){
            const rows=compactReportPeople(await readAll());if(!rows.length){say('Nessuna persona da stampare con i filtri attuali.');return;}
            printHost=document.createElement('section');printHost.dataset.printList='1';printHost.className='mi-compact-report';
            const title=select.selectedOptions[0]?.textContent||'Evento',layout=createCompactReport(rows,title);
            printHost.style.setProperty('--mi-compact-font',layout.fontSize+'pt');printHost.style.setProperty('--mi-compact-padding',layout.padding+'pt');
            const body = layout.rows.map((row,index) => '<tr style="height:'+layout.rowHeights[index]+'pt">'+
              row.map(label => '<td>'+esc(label)+'</td>').join('')+'</tr>').join('');
            printHost.innerHTML = printTable(root, true, {columns:layout.columns,height:layout.titleHeight,title}, '', body);
            root.append(printHost);root.classList.add('mi-printing-list');document.body.classList.add('mi-management-printing');root.classList.add('mi-printing-compact');
            for(let ancestor=root;ancestor;ancestor=ancestor.parentElement){ancestor.classList.add('mi-compact-print-path');compactAncestors.push(ancestor);}
            window.addEventListener('afterprint',cleanup,{once:true});window.print();return;
          }
          const individual=listContext.view==='people',chosen=individual?columns.filter(([key])=>content.querySelector('[data-export-column="'+key+'"]').checked):[],selected=individual?[['ordinal','N.'],...(features.rooms?[['room','Stanza']]:[]),...chosen.filter(([key])=>key!=='room')]:[['code','Iscrizione'],['name','Persone'],['status','Stato'],['paid','Versato netto (EUR)'],['balance','Residuo (EUR)']];
          if(individual && !chosen.length){say('Seleziona almeno una colonna.', 'error');return;}
          const rows=await readAll();printHost=document.createElement('section');printHost.dataset.printList='1';
          const value=(row,key,index)=>key==='ordinal'?index+1:key==='name'?row.name:key==='future_events'?(row.future_events||'Non rilevato'):key.startsWith('field:')?(row.fields?.[key.slice(6)]??''):key==='attendance'?({PRESENT:'Presente',ABSENT:'Assente',UNRECORDED:'Non rilevata'}[row.attendance?.state||row.attendance]||'Non rilevata'):key==='status'?stateLabel(row):key==='offer_expires_at'?deadlineLabel(row[key]):['paid','balance'].includes(key)?money(row[key]):Array.isArray(row[key])?row[key].join(', '):row[key];
          const filters=[listContext.query?'Ricerca: '+listContext.query:'',...['[data-deposit-filter]','[data-request-filter]','[data-deadline-filter]','[data-service-filter]'].map(selector=>{const input=content.querySelector(selector);return input.value?input.selectedOptions[0].textContent:'';}),listContext.filter!=='all'?criticalFilter.selectedOptions[0].textContent:'',listContext.orderService?orderServices.get(listContext.orderService)?.name:''].filter(Boolean);
          const headings = selected.map(([key,label]) => '<th>'+esc(reportLabel(key,label))+'</th>').join('');
          const body = rows.map((row,index) => '<tr>'+selected.map(([key]) =>
            '<td>'+esc(value(row,key,index))+'</td>').join('')+'</tr>').join('');
          printHost.innerHTML = printTable(root, false, {
            title:select.selectedOptions[0]?.textContent || 'Evento', count:rows.length,
            unit:individual?'persone':'iscrizioni', filters:filters.join(' · ') || 'Tutti i risultati'
          }, headings, body);
          root.append(printHost);root.classList.add('mi-printing-list');document.body.classList.add('mi-management-printing');window.addEventListener('afterprint',cleanup,{once:true});window.print();
        }catch(error){cleanup();say('Stampa non completata. '+error.message, 'error');}};say('Aggiornato: '+new Date(data.updated_at).toLocaleString('it-IT'), 'updated');updateSheetSyncVisibility(ticket,event);
      }catch(e){if(ticket===generation)say('Riepilogo non disponibile. '+e.message, 'error');}
    }
