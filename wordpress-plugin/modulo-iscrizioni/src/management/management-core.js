(() => {
  function panelFragment(root, key) {
    const template = root.querySelector('template[data-mi-panel="' + key + '"]');
    return document.importNode(template.content, true);
  }

  // Values are always text, including when a placeholder occurs in an attribute.
  function fillPanel(markup, values) {
    return markup.replace(/{{([a-z]+)}}/g, (_, key) => esc(values[key]));
  }

  // @include management-preview.js

  function attendanceForm(root, people, esc) {
    const form = panelFragment(root, 'attendance-form');
    const row = panelFragment(root, 'attendance-row').firstElementChild;
    // Serialize once per state so the browser can parse all rows in a single pass.
    const rows = new Map();
    for (const option of row.querySelector('select').options) {
      option.defaultSelected = true;
      rows.set(option.value, row.outerHTML);
      option.defaultSelected = false;
    }
    form.querySelector('tbody').innerHTML = people.map(person => {
      const state = person.attendance?.state || person.attendance;
      const markup = rows.get(state) || rows.get('UNRECORDED');
      const name = esc(person.name);
      return markup.replace(/{{(id|name)}}/g, (_, key) => key === 'id' ? String(Number(person.id)) : name);
    }).join('');
    return form;
  }

  const crewScript=document.currentScript?.src;
  function crewAsset(extension, version) {
    const url = new URL('crew-board.' + extension, crewScript);
    const parent = new URL(crewScript);
    if (/^mi_asset=[a-f0-9]{16}$/.test(version) || /^ver=[0-9.]+$/.test(version)) {
      const prefix = version.startsWith('mi_asset=') ? 'min/' : '';
      url.pathname = url.pathname.replace(/\/assets\/(?:min\/)?crew-board\./, '/assets/' + prefix + 'crew-board.');
      url.search = version;
    } else if (parent.searchParams.has('ver')) {
      // Markup precedente: usa la versione del plugin, mai l'hash del gestore.
      url.searchParams.set('ver', parent.searchParams.get('ver'));
    }
    return url.href;
  }
  function createTravelCrewsPanel(root,load,esc,isCurrent,save,act){
    const panel=document.createElement('details');
    panel.className='mi-travel-crews';

    panel.append(panelFragment(root, 'crews'));
    let loading=false;
    const open=async()=>{if(!panel.open||loading)return;loading=true;
      try {
        const style = crewAsset('css', root.dataset.crewCss);
        let css = document.querySelector('link[data-mi-crews]');
        if (!css) {
          css = document.createElement('link');
          css.rel = 'stylesheet';
          css.dataset.miCrews = '';
          css.href = style;
          document.head.append(css);
        } else if (css.href !== style) css.href = style;
        await import(crewAsset('js', root.dataset.crewJs));
        if(!panel.open||!isCurrent())return;panel.removeEventListener('toggle',open);globalThis.MIMountCrews(panel,load,save,esc,isCurrent,act);
      }catch(e){panel.querySelector('p').textContent='Equipaggi non disponibili. Chiudi e riapri per riprovare.';}finally{loading=false;}
    };panel.addEventListener('toggle',open);return panel;
  }
  // @include management-sorting.js
  // @include management-export.js
  const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  // @include management-request-id.js
  const personName = person => [person?.last_name,person?.first_name].filter(Boolean).join(' ');
  const downloadExcel=(filename,rows)=>{const url=URL.createObjectURL(reportWorkbook(rows));const link=document.createElement('a');link.href=url;link.download=filename;link.click();setTimeout(()=>URL.revokeObjectURL(url),1000);};
  const depositText=b=>b.deposit_plan?(b.deposit_due===null?'Caparre individuali da verificare':'Caparra prevista '+money(b.deposit_due)+' · Ancora da coprire '+money(b.deposit_missing)+(b.deposit_covered&&(b.balance??b.balance_cents)>0?' · Caparra coperta, saldo da completare':b.deposit_due===0?' · Nessuna caparra richiesta':'')):'';
  function managementCents(value) {
    let text=value.trim();
    if (/^\d{1,3}(?:\.\d{3})+(?:,\d{1,2})?$/.test(text)) text=text.replace(/\./g,'');
    if (!/^\d+(?:[.,]\d{1,2})?$/.test(text)) return null;
    const [whole,fraction='']=text.split(/[.,]/);
    const cents=Number(whole)*100+Number(fraction.padEnd(2,'0'));
    return Number.isSafeInteger(cents)&&cents<=100000000?cents:null;
  }
  let euroFormatter;
  const money = n => {
    if (!euroFormatter) euroFormatter = new Intl.NumberFormat('it-IT', {style:'currency', currency:'EUR'});
    return euroFormatter.format(Number(n || 0) / 100);
  };
  // @include management-table.js

  // @include management-print.js
  const ask=(...args)=>window.MIDialog.confirm(...args);
  const presentDialog=(...args)=>window.MIDialog.present(...args);
  // @include management-transport.js
  function appendLines(cell, lines) {
    lines.forEach((text, index) => {
      if (index) cell.append(document.createElement('br'));
      cell.append(String(text ?? ''));
    });
  }

  function initGroupAttendance(root) {
    if(root.dataset.ready)return;root.dataset.ready='1';
    async function request(operation,data){
      const json=await managementResponse(root.dataset.endpoint,{method:'POST',credentials:'same-origin',cache:'no-store',body:new URLSearchParams({action:'mi_portal_management',nonce:root.dataset.nonce,operation,...data})});
      return json.data;
    }
    const annualButton=root.querySelector('[data-load-annual]');
    if(annualButton)annualButton.onclick=async()=>{
      const annualStatus=root.querySelector('[data-annual-status]'),host=root.querySelector('[data-annual-results]');
      const group=root.dataset.group,minimum=root.querySelector('[data-annual-minimum]');
      if(!group||!minimum.checkValidity()){annualStatus.textContent='Indica un numero minimo valido.';return;}
      annualButton.disabled=true;annualStatus.textContent='Caricamento delle presenze registrate…';
      try {
        const result = await request('annual_report', {group_id: group, minimum: minimum.value});
        const report = panelFragment(root, 'annual-report');
        const body = report.querySelector('tbody');
        const rowTemplate = document.createElement('tr');
        for (let column = 0; column < 4; column++) rowTemplate.append(document.createElement('td'));
        for (const person of result.items) {
          const row = rowTemplate.cloneNode(true);
          const [name, count, events, records] = row.children;
          name.textContent = person.names.join(' / ');
          count.textContent = person.count;
          appendLines(events, person.events);
          appendLines(records, person.records.map(record =>
            record.code + ' · ' + record.name + ' (#' + record.id + ')'
          ));
          body.append(row);
        }
        const exportButton = report.querySelector('button');
        exportButton.onclick=()=>downloadExcel('presenze-'+result.from_month+'-'+result.to_month+'-gruppo-'+group+'.xlsx',[['Persona','Eventi frequentati','Eventi','Riferimenti'],...result.items.map(person=>[person.names.join(' / '),person.count,person.events.join(' · '),person.records.map(record=>record.code+' #'+record.id).join(' · ')])]);
        host.replaceChildren(report);
        annualStatus.textContent=result.items.length+' persone con almeno '+result.minimum+' eventi dal mese '+result.from_month+' al mese '+result.to_month+'. '+result.unrecorded+' iscrizioni individuali senza presenza rilevata. Le presenze sono riunite tramite i collegamenti di identità confermati.';
      } catch (error) {
        host.replaceChildren();
        annualStatus.textContent = 'Rapporto non disponibile. ' + error.message;
      } finally {
        annualButton.disabled = false;
      }
    };
  }
  // @include management-rooms.js
  // @include management-room-diagnostics.js

  function notifyPayment(id){
    if(!Number.isSafeInteger(id)||id<1)return;
    document.querySelectorAll('[data-mi-management]').forEach(root=>
      root.dispatchEvent(new CustomEvent('mi:refresh-economics',{detail:id})));
  }
  document.addEventListener('mi:payment-committed',e=>notifyPayment(e.detail));
  try{
    const channel=new BroadcastChannel('mi-payments');
    channel.onmessage=e=>{
      document.dispatchEvent(new Event('mi:operational-saved'));
      notifyPayment(e.data);
    };
  }catch{ /* Resta attivo l'aggiornamento nello stesso documento. */ }

  function init(root) {
    if(root.dataset.ready)return;root.dataset.ready='1';
    const content=root.querySelector('[data-management-content]'),status=root.querySelector('[data-management-status]'),select=root.querySelector('[data-event-select]');
    let event=Number(root.dataset.event)>0?root.dataset.event:'',order=root.dataset.order,booking=null,busy=false,generation=0,pending=null,dirty=false,dirtyForm=null;
    const periodSelect=root.querySelector('[data-period-select]'),eventOptions=[...select.options].map(option=>option.cloneNode(true));
    let period=periodSelect?.value||'current';
    let printList=null,listResize=null,currentPerson=null,returnEvent=event,allQuery='',allClosed=false,allStatus='',allSort=readRegistrationSort();
    const eventActions=root.querySelector('[data-event-actions]');
    const mobileLayout=window.matchMedia('(max-width:760px)');
    const eventSelectors=root.querySelector('.mi-management-event-selectors');
    let eventContext=null;
    if(eventSelectors&&!eventSelectors.hidden){
      eventContext=document.createElement('div');eventContext.className='mi-management-event-context';
      eventSelectors.before(eventContext);eventContext.append(eventSelectors);
      const eventLabel=select.closest('label');
      if(eventLabel){
        eventLabel.classList.add('mi-management-event-label');
        for(const node of [...eventLabel.childNodes])if(node.nodeType===Node.TEXT_NODE&&node.textContent.trim()){
          const caption=document.createElement('span');caption.className='mi-management-event-caption';node.replaceWith(caption);caption.append(node);
        }
      }
      select.setAttribute('aria-label','Evento');
    }
    const updateEventContext=()=>{if(eventContext)select.title=select.selectedOptions[0]?.textContent||'Tutti gli eventi';};
    const arrangeManagement=()=>{
      const focused=document.activeElement;
      if(eventContext){
        const eventLabel=select.closest('label'),periodLabel=periodSelect?.closest('label');
        if(eventLabel&&periodLabel){if(mobileLayout.matches)eventSelectors.prepend(eventLabel);else eventSelectors.prepend(periodLabel);}
        updateEventContext();
        if(eventSelectors.contains(focused))focused.focus();
      }
      const summaryPanel=content.querySelector('.mi-management-summary');
      const primary=content.querySelector('[data-new-registration]'),bar=content.querySelector('.mi-management-actionbar');
      if(primary&&summaryPanel&&bar){const restoreFocus=primary.contains(focused);if(mobileLayout.matches)summaryPanel.before(primary);else bar.append(primary);if(restoreFocus)focused.focus();}
    };
    if(mobileLayout.addEventListener)mobileLayout.addEventListener('change',arrangeManagement);else mobileLayout.addListener(arrangeManagement);
    const printButton=root.querySelector('[data-print]');
    const parkPanels=()=>{if(eventActions){if(printButton)eventActions.append(printButton);eventActions.hidden=false;root.insertBefore(eventActions,content);}};
    let listContext={query:'',filter:'all',state:'',orderService:'',requests:'',deadline:'',room:'',service:'',sort:readRegistrationSort(),view:'people',shown:30},listEvent=event;
    const filterEvents=()=>{if(!periodSelect)return;select.replaceChildren(...eventOptions.filter(option=>!option.value||option.dataset.period===period).map(option=>option.cloneNode(true)));select.value=event;};
    filterEvents();
    arrangeManagement();
    const updateLocation=()=>{const url=new URL(location.href);url.searchParams.set('mi_portal_period',period);url.searchParams.set('mi_portal_event',event);url.searchParams.delete('mi_order');url.searchParams.delete('mi_sheet_sync');history.replaceState(null,'',url);};
    if(event&&!order&&!new URL(location.href).searchParams.has('mi_portal_event')){const url=new URL(location.href);url.searchParams.set('mi_portal_event',event);url.searchParams.set('mi_portal_period',period);history.replaceState(null,'',url);}
    if(periodSelect)periodSelect.onchange=async()=>{const next=periodSelect.value;if(!await canLeave()){periodSelect.value=period;return;}period=next;event='';filterEvents();updateLocation();await summary();if(select.options.length===1)say(period==='past'?'Non ci sono eventi passati.':'Non ci sono eventi attivi.');};
    const say=(text,kind='info')=>{
      status.textContent=text;
      status.classList.toggle('mi-management-updated',kind==='updated');
      for(const state of ['error','busy','success']) {
        status.classList.toggle('mi-management-status--'+state,kind===state);
      }
    };
    // @include management-api.js
    // @include management-workspace.js
    const paymentDraft=()=>!!content.querySelector('[data-payment-draft="1"]');
    root.addEventListener('mi:before-booking-navigation',e=>{if(dirty||pending||busy||paymentDraft()){e.preventDefault();say('Salva le modifiche oppure scarta la bozza prima di uscire dalla scheda.');}});
    const resolveDraft = () => new Promise(resolve => {
      const previous = document.activeElement;
      const dialog = panelFragment(root, 'draft-confirm').firstElementChild;
      const title = 'mi-draft-' + requestId();
      dialog.querySelector('h2').id = title;
      dialog.setAttribute('aria-labelledby', title);
      presentDialog(dialog, previous, value => {
        resolve(['discard', 'save'].includes(value) ? value : 'stay');
      });
    });
    const personalBaselines=new WeakMap();
    const personalValues=form=>JSON.stringify([...new FormData(form).entries()]);
    const panelBaselines=new WeakMap();
    const panelValues=form=>JSON.stringify([...form.querySelectorAll('input:not([type="search"]),select,textarea')].map(control=>
      control.type==='checkbox'||control.type==='radio'?control.checked:control.value));
    const rememberPanel=event=>{
      const form=event.target.closest('form[data-attendance-bulk],form[data-room-assign-form],form[data-accommodation-form]');
      if(form&&!panelBaselines.has(form))panelBaselines.set(form,panelValues(form));
    };
    content.addEventListener('focusin',rememberPanel,true);
    content.addEventListener('pointerdown',rememberPanel,true);
    const trackEdit=e=>{
      if(e.target.matches('[data-accommodation-search]'))return;
      if(e.target.closest('[data-mi-payments]'))return;
      e.target.removeAttribute('aria-invalid');const edited=e.target.closest('form');if(!edited)return;
      const changed=panelBaselines.has(edited)?panelValues(edited)!==panelBaselines.get(edited):!personalBaselines.has(edited)||personalValues(edited)!==personalBaselines.get(edited);
      edited.toggleAttribute('data-unsaved-edit',changed);
      if(personalBaselines.has(edited))edited.querySelector('button[type="submit"]').hidden=!changed;
      dirtyForm=changed?edited:content.querySelector('form[data-unsaved-edit]');dirty=!!dirtyForm;
      if(!dirty){say('Nessuna modifica da salvare.');return;}
      say('Modifiche non salvate. Salva il modulo quando hai concluso.');
    };
    // @include management-payments.js
    content.addEventListener('input',trackEdit);content.addEventListener('change',trackEdit);
    window.addEventListener('beforeunload',e=>{if(root.isConnected&&(dirty||pending||busy)){e.preventDefault();e.returnValue='';}});
    document.addEventListener('click',async e=>{
      if(!root.isConnected||(!dirty&&!pending&&!busy&&!paymentDraft()))return;
      const target=e.target.closest('a,[data-mi-portal-booking-close],[data-mi-portal-booking-next],[data-mi-portal-booking-previous],[data-open],[data-edit-inventory]');
      if(!target)return;e.preventDefault();e.stopImmediatePropagation();
      if(busy||pending||paymentDraft()){say('Completa o verifica il salvataggio prima di uscire.');return;}
      const choice=await resolveDraft();if(choice==='save'){window.MIFormSubmit(dirtyForm);return;}if(choice==='discard'){dirty=false;dirtyForm=null;target.click();}
    },true);
    document.addEventListener('keydown',e=>{if(root.isConnected&&(dirty||pending||busy||paymentDraft())&&(e.key==='Escape'||(['ArrowLeft','ArrowRight'].includes(e.key)&&!e.target.matches('input,textarea,select')))&&!document.querySelector('dialog[open]')){e.preventDefault();e.stopImmediatePropagation();say('Salva le modifiche oppure usa il comando di chiusura.');}},true);
    async function canLeave(){if(paymentDraft()){say('Completa il movimento in corso prima di uscire dalla scheda.');return false;}if(pending||busy){say('Completa o verifica il salvataggio prima di cambiare pagina.');return false;}if(dirty){const choice=await resolveDraft();if(choice==='save'){window.MIFormSubmit(dirtyForm);return false;}if(choice!=='discard')return false;}dirty=false;dirtyForm=null;return true;}
    // @include management-list.js
    function offerSummaryReload(){
      const reload=document.createElement('button');
      reload.type='button';
      reload.textContent='Verifica il riepilogo aggiornato';
      reload.onclick=async()=>{
        if(busy||!await ask('Rileggere i dati registrati? Un salvataggio già ricevuto dal server resta valido.','Verifica riepilogo'))return;
        pending=null;
        await summary();
      };
      status.append(' ',reload);
    }
    // @include management-sync.js
    // @include management-detail.js
    // @include management-mutations.js
    // @include management-shares.js
    // @include management-submit.js
    content.addEventListener('click',async e=>{const b=e.target.closest('button,.mi-participant-row[data-open],.mi-all-person[data-open]');if(!b||busy||pending)return;if(b.matches('.mi-participant-row,.mi-all-person')&&e.target.closest('a,button,input,select,textarea,label'))return;if(dirty&&(b.dataset.cancel||b.dataset.deleteRoom)){say('Salva le modifiche oppure scartale con Aggiorna riepilogo prima di annullare o eliminare.');return;}if(b.closest('[data-mi-payments]'))return;if(b.dataset.unlink){if(dirty){say('Salva o scarta la bozza prima di rimuovere il collegamento.');return;}if(await ask('Rimuovere questo collegamento personale dal rapporto annuale?','Rimuovi collegamento'))mutate('identity_link',{participant_id:Number(b.dataset.unlink),target_id:0});}if(b.dataset.open){if(b.dataset.openEvent){if(!await canLeave())return;returnEvent=event;event=b.dataset.openEvent;select.value=event;}detail(b.dataset.open,b.dataset.personFocus);}if(b.hasAttribute('data-back')){if(!await canLeave())return;event=returnEvent;select.value=event;summary();}if(b.dataset.deleteRoom&&await ask('Eliminare la camera '+b.dataset.deleteRoom+'? La camera è vuota.','Elimina camera'))mutate(order?'room_delete':'event_room_delete',{code:b.dataset.deleteRoom});if(b.dataset.cancel&&await ask('Annullare la partecipazione? Se la persona ha già pagato, registra l’eventuale rimborso in Pagamenti dopo averlo effettuato.','Annulla partecipazione')){busy=true;b.disabled=true;try{const result=await request('cancel',{participant_id:b.dataset.cancel});dirty=false;busy=false;await detail(order);say(result.message, 'success');}catch(err){say(err.message, 'error');}finally{busy=false;b.disabled=false;}}});
    content.addEventListener('keydown',e=>{const row=e.target.closest('.mi-participant-row[data-open],.mi-all-person[data-open]');if(!row||e.target!==row||!['Enter',' '].includes(e.key))return;e.preventDefault();row.click();});
    select.onchange=async()=>{const next=select.value;if(!await canLeave()){select.value=event;return;}event=next;updateLocation();summary();};root.querySelector('[data-refresh]').onclick=()=>order?detail(order):summary();root.querySelector('[data-print]').onclick=()=>{if(printList){printList();return;}root.querySelectorAll('.mi-print-value').forEach(el=>el.remove());root.querySelectorAll('form input,form select,form textarea').forEach(el=>{const span=document.createElement('span');span.className='mi-print-value';span.textContent=el.tagName==='SELECT'?(el.selectedOptions[0]?.textContent||''):el.value;el.after(span);});document.body.classList.add('mi-management-printing');window.addEventListener('afterprint',()=>document.body.classList.remove('mi-management-printing'),{once:true});window.print();};
    // Aggiorna il contesto visibile dopo la conclusione del controllo su bozze e annullamenti.
    for(const control of [select,periodSelect])if(control?.onchange){const change=control.onchange;control.onchange=async function(...args){try{return await change.apply(this,args);}finally{updateEventContext();}};}
    if(eventActions?.dataset.sheetAuto==='1'&&event)syncSheet();else if(order&&event)detail(order);else summary();
  }
  const scan=()=>{document.querySelectorAll('[data-mi-management]').forEach(init);document.querySelectorAll('[data-group-attendance]').forEach(initGroupAttendance);};
  document.addEventListener('DOMContentLoaded',()=>{scan();new MutationObserver(records => {
      for (const record of records) for (const node of record.addedNodes) {
        if (node.nodeType !== 1 || !node.isConnected) continue;
        const selector = '[data-mi-management],[data-group-attendance]';
        const start = element => {
          if (element.matches('[data-mi-management]')) init(element);
          if (element.matches('[data-group-attendance]')) initGroupAttendance(element);
        };
        if (node.matches(selector)) start(node);
        if (node.childElementCount) node.querySelectorAll(selector).forEach(start);
      }
    }).observe(document.body,{childList:true,subtree:true});});
})();
