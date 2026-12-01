  globalThis.MIMountCrews=function(panel,load,save,esc,isCurrent,act){
    
    panel.innerHTML='<summary><span aria-hidden="true">🚗</span> Equipaggi e passaggi auto</summary><div data-crews-body hidden><p role="status" data-crews-status></p><div data-crews-results></div><button type="button" data-crews-refresh>Aggiorna equipaggi</button></div>';
    const body=panel.querySelector('[data-crews-body]'),status=panel.querySelector('[data-crews-status]'),results=panel.querySelector('[data-crews-results]'),refresh=panel.querySelector('[data-crews-refresh]');
    let sequence=0,baseData,draft=new Map(),seatIncreases=new Map(),key='',pending=false,last=[];
    const stage=(id,to)=>{const card=results.querySelector('[data-car="'+to+'"]');
      if(pending||!card)return;
      const current=baseData.crews.find(c=>c.driver_id===to),moving=baseData.crews.find(c=>c.members?.some(person=>person.participant_id===id)),available=Number(card.dataset.free),sourceCount=moving?Number(moving.assigned||0)+Number(moving.reserved||0):0,targetCount=Number(current?.assigned||0)+Number(current?.reserved||0),increase=seatIncreases.get(to),seats=Number(current?.seats||0),temporarySwap=!!(moving&&targetCount>=seats&&sourceCount>=Number(moving.seats||0)&&!increase);
      if(available<=0&&!temporarySwap){status.textContent='Nessun posto disponibile in questa auto. Aggiungi un posto o scegli un’altra auto.';return;}
      const original=baseData.crews.find(c=>c.members?.some(person=>person.participant_id===id));
      if(original?.driver_id===to)draft.delete(id);else draft.set(id,to);
      key='';draw();};
    let draw=()=>{};

    const update=async()=>{
      if(!panel.open||!isCurrent())return;
      const ticket=++sequence;refresh.disabled=true;body.setAttribute('aria-busy','true');results.replaceChildren();status.textContent='Caricamento equipaggi…';
      try{
        const data=await load();
        if(ticket!==sequence||!panel.open||!panel.isConnected||!isCurrent())return;
        if(!Array.isArray(data.crews))throw new Error('Risposta non valida. Riprova.');
        baseData=data; draw=()=>{
        const cars=JSON.parse(JSON.stringify(baseData.crews)),moves=[];
        for(const [id,seats] of seatIncreases){const car=cars.find(c=>c.driver_id===id);if(car){const before=Number(baseData.crews.find(x=>x.driver_id===id)?.seats)||0;car.seats=seats;car.available+=seats-before;car.capacity=seats;}}
        for(const [id,to] of draft){
          const original=baseData.crews.find(c=>c.members?.some(m=>m.participant_id===id)),target=cars.find(c=>c.driver_id===to);
          if(!target)continue;
          if(!original){
            const group=cars.find(c=>c.independent)?.independent.find(g=>g.people?.some(p=>p.participant_id===id));
            if(!group)continue;
            const member=group.people.splice(group.people.findIndex(p=>p.participant_id===id),1)[0];
            target.members.push({...member,status:'In attesa di risposta',state:'OFFERED'});
            target.reserved++;target.available--;
            moves.push({participant_id:id,from_driver:0,to_driver:to});
            continue;
          }
          if(original.driver_id===to)continue;
          const source=cars.find(c=>c.driver_id===original.driver_id),idx=source.members.findIndex(m=>m.participant_id===id),member=source.members.splice(idx,1)[0];
          target.members.push(member);const count=member.state==='OFFERED'?'reserved':'assigned';source[count]--;target[count]++;source.available++;target.available--;
          moves.push({participant_id:id,from_driver:source.driver_id,to_driver:to});
        }
        const renderCrew=c=>{
          if(Array.isArray(c.waiting)){
            return '<article class="mi-travel-crew"><ul>'+c.waiting.map(name=>'<li>'+esc(name)+'</li>').join('')+'</ul></article>';
          }
          if(Array.isArray(c.needs_attention)){
            return '<article class="mi-travel-crew"><ul>'+c.needs_attention.map(person=>'<li tabindex="0" data-person="'+Number(person.participant_id)+'" data-registration="'+Number(person.registration_id)+'" data-economic-mode="'+esc(person.economic_mode||'')+'" data-mode="'+esc(person.mode)+'" data-state="'+esc(person.state)+'" data-own-reconcile="'+(person.companion_of?'1':'')+'" data-expected-companion="'+Number(person.companion_of||0)+'" data-name="'+esc(person.name)+'"><strong>'+esc(person.status)+'</strong><br>'+esc(person.name)+'</li>').join('')+'</ul></article>';
          }
          if(Array.isArray(c.independent)){
            const bookings=c.independent.filter(g=>!g.people||g.people.length).map(booking=>{
              const heading=booking.multiple||booking.names.length>1?'<strong>Prenotazione</strong>':'';
              return '<div class="mi-crew-people"><div class="mi-crew-group">'+heading+'<ul>'+(booking.people?booking.people.map(p=>'<li tabindex="0" class="mi-crew-chip mi-crew-chip--own" data-mode="OWN" data-economic-mode="'+esc(p.economic_mode||'')+'" data-person="'+Number(p.participant_id)+'" data-registration="'+Number(p.registration_id)+'" data-name="'+esc(p.name)+'" draggable="'+!!p.movable+'">'+esc(p.name)+'</li>'):booking.names.map(name=>'<li>'+esc(name)+'</li>')).join('')+'</ul></div></div>';
            });
            return '<article class="mi-travel-crew">'+bookings.join('')+'</article>';
          }
          const members=Array.isArray(c.members)?c.members:[];
          const withStatus=state=>members.filter(person=>person.status===state);
          const companions=withStatus('Accompagnatore già a bordo'),confirmed=withStatus('Passaggio confermato'),waiting=withStatus('In attesa di risposta');
          const count=(n,one,many)=>n+' '+(n===1?one:many);
          const initials=name=>String(name??'').trim().split(/\s+/).filter(Boolean).map(word=>word[0]).slice(0,2).join('').toUpperCase();
          const seats=Math.max(0,Number(c.seats)||0),available=Math.max(0,Number(c.available)||0);
          const assigned=Math.max(0,Number(c.assigned)||0),reserved=Math.max(0,Number(c.reserved)||0);
          const offersSeats=seats>0;
          const badge=!offersSeats?'<span class="mi-crew-seats">Non offre posti</span>'
            :available>0?'<span class="mi-crew-seats has-space">'+count(available,'posto libero','posti liberi')+'</span>'
            :'<span class="mi-crew-seats is-full">Nessun posto libero</span>';
          const together=companions.length?'<p class="mi-crew-together">Insieme con <strong>'+companions.map(person=>esc(person.name)).join(', ')+'</strong></p>':'';
          const occupancy=offersSeats?'<div class="mi-crew-occupancy"><small>'+count(assigned,'confermato','confermati')+' · '+reserved+' in attesa di risposta</small></div>':'';
          const price=offersSeats&&Number(c.price_cents)>0?'<div class="mi-crew-detail"><dt>Contributo A/R a persona</dt><dd class="mi-crew-price">'+esc(new Intl.NumberFormat('it-IT',{style:'currency',currency:'EUR'}).format(Number(c.price_cents)/100))+'</dd></div>':'';
          const departure=[c.origin,c.departure].map(value=>String(value??'').trim())
            .filter(value=>value&&value.toLowerCase()!=='da definire');
          const departureText=[...new Set(departure)].map((value,index)=>index?'<small>'+esc(value)+'</small>':esc(value)).join('');
          const details=offersSeats&&(departureText||price)?'<dl class="mi-crew-details">'+(departureText?'<div class="mi-crew-detail"><dt>Partenza</dt><dd>'+departureText+'</dd></div>':'')+price+'</dl>':'';
          const person=(item,kind)=>{
            const id=Number(item.participant_id);
            return '<li data-person="'+id+'" data-registration="'+Number(item.registration_id)+'" data-driver-id="'+Number(item.driver_id||0)+'" data-economic-mode="'+esc(item.economic_mode||'')+'" data-mode="'+esc(item.mode)+'" data-state="'+esc(item.state)+'" data-offer-expires="'+esc(item.offer_expires_at||'')+'" data-name="'+esc(item.name)+'" draggable="'+!!item.movable+'" '+(item.movable?'tabindex="0" aria-keyshortcuts="ArrowRight ArrowLeft Enter Escape" ':'')+'class="mi-crew-chip mi-crew-chip--'+kind+'"><i aria-hidden="true">'+esc(initials(item.name))+'</i><span class="mi-person-name">'+esc(item.name)+'</span>'+(kind==='ok'?'<span class="mi-crew-sr-only">Passaggio confermato</span>':'<small>in attesa</small>')+'</li>';
          };
          const passengerItems=confirmed.map(item=>person(item,'ok')).concat(waiting.map(item=>person(item,'wait'))).join('');
          const passengers=offersSeats?'<div class="mi-crew-passengers"><h5>Passeggeri</h5>'+(passengerItems?'<ul>'+passengerItems+'</ul>':'<p>Nessun passeggero assegnato.</p>')+'</div>':'';
          const icon=path=>'<svg aria-hidden="true" viewBox="0 0 24 24">'+path+'</svg>';
          const phoneIcon=icon('<path d="M5 3h4l2 5-3 2a13 13 0 0 0 6 6l2-3 5 2v4a2 2 0 0 1-2 2A18 18 0 0 1 3 5a2 2 0 0 1 2-2Z"/>');
          const mailIcon=icon('<rect x="2" y="4" width="20" height="16" rx="2"/><path d="m3 6 9 7 9-7"/>');
          const whatsappIcon=icon('<path d="M21 11.5a9 9 0 0 1-13.4 7.9L3 21l1.6-4.4A9 9 0 1 1 21 11.5Z"/><path d="M8 8c0 4 4 8 8 8l1-2-3-1-1 1a7 7 0 0 1-3-3l1-1-1-3Z"/>');
          const number=String(c.phone??'').trim().replace(/[\s().-]/g,'').replace(/^00/,'+');
          const canCall=/^\+?\d{7,15}$/.test(number);
          const canWrite=/^\+[1-9]\d{6,14}$/.test(number);
          const phone=c.phone?(canCall?'<a class="mi-crew-contact" href="tel:'+number+'" title="Chiama">'+phoneIcon+'<span>'+esc(c.phone)+'</span></a>':'<span class="mi-crew-contact">'+phoneIcon+'<span>'+esc(c.phone)+'</span></span>'):'';
          const whatsapp=canWrite?'<a class="mi-crew-contact mi-crew-contact--whatsapp" href="https://wa.me/'+number.slice(1)+'" target="_blank" rel="noopener noreferrer" aria-label="Scrivi su WhatsApp a '+esc(c.driver)+'" title="Scrivi su WhatsApp">' +whatsappIcon+'<span>WhatsApp</span></a>':'';
          const email=c.email?'<a class="mi-crew-contact" href="mailto:'+esc(c.email)+'" title="Scrivi un’email">'+mailIcon+'<span>'+esc(c.email)+'</span></a>':'';
          const contacts=phone||email?'<div class="mi-travel-crew-contacts">'+(phone?'<span class="mi-crew-call">'+phone+whatsapp+'</span>':'')+email+'</div>':'';
          const plus=offersSeats&&c.editable&&!seatIncreases.has(Number(c.driver_id))?'<button type="button" class="mi-crew-add-seat" data-add-seat="'+Number(c.driver_id)+'">+ posto</button>':'';
          return '<article data-free="'+available+'" data-car="'+Number(c.driver_id)+'" class="mi-travel-crew'+(offersSeats?' mi-travel-crew--driver':'')+'"><header class="mi-crew-heading"><span class="mi-crew-avatar" aria-hidden="true">'+esc(initials(c.driver))+'</span><div class="mi-crew-who"><h4>'+esc(c.driver)+'</h4>'+together+'</div>'+badge+plus+'</header>'+(offersSeats?'<div class="mi-crew-body">'+occupancy+details+passengers+'</div>':'')+contacts+'</article>';
        };
        const vehicles=cars.filter(crew=>!Array.isArray(crew.independent)&&!Array.isArray(crew.waiting)&&!Array.isArray(crew.needs_attention));
        const waiting=cars.filter(crew=>Array.isArray(crew.waiting));
        const needsAttention=cars.filter(crew=>Array.isArray(crew.needs_attention));
        const groups=[
          ['Auto che offrono posti',vehicles.filter(crew=>Number(crew.seats)>0)],
          ['In attesa di un passaggio necessario per partecipare',waiting.filter(group=>group.required)],
          ['In attesa di un passaggio facoltativo',waiting.filter(group=>!group.required)],
          ['Da ricollocare o da gestire',needsAttention],
          ['Auto senza posti offerti',vehicles.filter(crew=>!(Number(crew.seats)>0))],
          ['Si organizzano diversamente',cars.filter(crew=>Array.isArray(crew.independent))]
        ];
        results.innerHTML=groups.filter(([,crews])=>crews.length).map(([title,crews])=>
          '<section class="mi-crew-section"><h3>'+title+'</h3><div class="mi-crew-grid">'+crews.map(renderCrew).join('')+'</div></section>'
        ).join('');
        for(const [driverId,newSeats] of seatIncreases){const car=cars.find(c=>c.driver_id===driverId);if(car){const badge=results.querySelector('[data-car="'+driverId+'"] .mi-crew-seats');if(badge){const free=Number(car.available)||0;badge.textContent=free>0?free+' '+(free===1?'posto libero':'posti liberi'):'Nessun posto libero';badge.classList.toggle('has-space',free>0);badge.classList.toggle('is-full',free<=0);}}}
        const controls=document.createElement('div');results.append(controls);
        const bar=document.createElement('div');
        bar.className='mi-crew-toolbar';bar.hidden=!(moves.length||seatIncreases.size);controls.append(bar);
        function button(label,fn,disabled=false,parent=controls){const b=document.createElement('button');b.type='button';b.textContent=label;b.disabled=disabled;b.onclick=fn;parent.append(b);}
        if(moves.length||seatIncreases.size){
          const lines=moves.map(m=>{const a=cars.find(c=>c.driver_id===m.from_driver),b=cars.find(c=>c.driver_id===m.to_driver),person=b.members.find(p=>p.participant_id===m.participant_id);return person.name+' · '+(a?.driver||'Viaggio autonomo')+' → '+b.driver+' · '+b.origin+' '+b.departure+' · '+new Intl.NumberFormat('it-IT',{style:'currency',currency:'EUR'}).format(Number(b.price_cents)/100)+' A/R';}).concat(Array.from(seatIncreases,([id,seats])=>{const c=cars.find(x=>x.driver_id===id);return c.driver+': posti offerti '+(Number(baseData.crews.find(x=>x.driver_id===id).seats)||0)+' → '+seats;}));
          const summary=document.createElement('p');summary.textContent=lines.join(' | ')+' · Avviso ai referenti del passeggero e dei conducenti interessati.';controls.prepend(summary);
          const full=cars.some(c=>c.available<0);
          status.textContent=full?'Bozza in sovraccapienza: completa lo scambio prima di salvare.':'Modifiche non salvate';
          button('Conferma modifica equipaggi',async()=>{if(pending||!window.confirm('Inviare le nuove proposte? Ogni passeggero dovrà accettare il cambio di auto.\n\n'+lines.join('\n')))return;pending=true;key=key||crypto.randomUUID();draw();status.textContent='Salvataggio in corso…';try{const r=await save({data:JSON.stringify(moves),seat_increases:JSON.stringify(Array.from(seatIncreases,([driver_id,seats])=>({driver_id,seats}))),version:data.version,request_id:key});last=moves.every(m=>m.from_driver)&&!seatIncreases.size?moves:[];draft.clear();seatIncreases.clear();key='';pending=false;await update();status.textContent=r.message;}catch(e){pending=false;draw();status.textContent=e.message+' Verifica o riprova.';}},pending||full,bar);
        }else button('Conferma modifica equipaggi',()=>{},true,bar);
        button('Annulla',()=>{stopTouch();draft.clear();seatIncreases.clear();key='';draw();},pending,bar);
        if(!moves.length&&last.length)button('Ripristina spostamento',()=>{for(const m of last){if(!baseData.crews.find(c=>c.driver_id===m.to_driver)?.members.some(p=>p.participant_id===m.participant_id&&p.movable)){status.textContent='Equipaggio cambiato. Ripristino non disponibile.';return;}}draft=new Map(last.map(m=>[m.participant_id,m.from_driver]));last=[];draw();});
        if(!moves.length&&!seatIncreases.size)status.textContent=data.crews.length?'':'Nessun trasferimento disponibile al momento.';
      };draw();
      }catch(error){if(ticket===sequence&&panel.open&&isCurrent())status.textContent='Equipaggi non disponibili. '+error.message;}
      finally{if(ticket===sequence){refresh.disabled=false;body.removeAttribute('aria-busy');}}
    };
    results.addEventListener('click',e=>{const button=e.target.closest('[data-add-seat]');if(!button||pending)return;const id=Number(button.dataset.addSeat),car=baseData.crews.find(c=>c.driver_id===id);if(!car||Number(car.seats)>=8){status.textContent='Capienza massima raggiunta.';return;}seatIncreases.set(id,Number(car.seats)+1);draw();status.textContent='Un posto aggiuntivo è in bozza. Trascina una tessera autonoma in questa auto, poi conferma.';});
    panel.addEventListener('toggle',()=>{
      body.hidden=!panel.open;
      if(panel.open){if(draft.size||seatIncreases.size)draw();else update();}
      else{++sequence;results.replaceChildren();status.textContent='';refresh.disabled=false;body.removeAttribute('aria-busy');}
    });
    function showToolbar(){const bar=results.querySelector('.mi-crew-toolbar');if(bar)bar.hidden=false;}
    let dragged=0;
    results.ondragstart=e=>{
      const tile=e.target.closest('[draggable=true]');
      if(!tile||pending||touch){e.preventDefault();return;}
      dragged=Number(tile.dataset.person);showToolbar();
      scrollAtEdge(e.clientY);
      e.dataTransfer.effectAllowed='move';
      e.dataTransfer.setData('text/plain',String(dragged));
      tile.classList.add('mi-drag-source');
    };
    let touch=null,marked=null;
    let contextMenu=null;
    function closeMenu(){contextMenu?.remove();contextMenu=null;}
    async function openMenu(tile,x,y){
      if(!tile||!act||pending)return;
      if(draft.size||seatIncreases.size){status.textContent='Conferma o annulla prima le modifiche agli equipaggi.';return;}
      stopTouch();
      closeMenu();
      const id=Number(tile.dataset.person),name=tile.dataset.name,menu=document.createElement('div');
      menu.className='mi-crew-context';menu.setAttribute('role','menu');
      const menuItems=[['Annulla prenotazione','cancel']];
      if(tile.dataset.mode==='NEED'||tile.dataset.ownReconcile==='1')menuItems.push(['Si organizza in altro modo','own']);
      for(const [label,action] of menuItems){
        const option=document.createElement('button');option.type='button';option.role='menuitem';option.textContent=label;
        option.onclick=async()=>{
          if(action==='cancel'&&!window.confirm('Annullare la partecipazione di '+name+'? Si applicano le regole di annullamento e le relative comunicazioni.'+(['FULL_PAYMENT','DEPOSIT_BALANCE'].includes(tile.dataset.economicMode)?'\n\nL’annullamento non riduce automaticamente gli importi. Verifica il dovuto; eventuali rimborsi si registrano separatamente.':'')))return;
          if(action==='own'&&!window.confirm(tile.dataset.ownReconcile==='1'?'Rimuovere il collegamento alla precedente auto per '+name+' e avvisare le persone interessate?':'Liberare il posto in auto di '+name+' e avvisare le persone interessate?'))return;
          if(pending)return;
          pending=true;menu.querySelectorAll('button').forEach(b=>b.disabled=true);status.textContent='Aggiornamento in corso…';
          try{const result=await act({participant_id:id,registration_id:Number(tile.dataset.registration),action,driver_id:Number(tile.dataset.driverId||0),expected_state:tile.dataset.state||'NONE',offer_expires_at:tile.dataset.offerExpires||'',confirm_release:action==='own'?'1':'',expected_companion_id:Number(tile.dataset.expectedCompanion||0)});closeMenu();await update();status.textContent=result.message;}
          catch(error){status.textContent=error.message;menu.querySelectorAll('button').forEach(b=>b.disabled=false);}
          finally{pending=false;}
        };menu.append(option);
      }
      document.body.append(menu);menu.style.left=Math.min(x,innerWidth-menu.offsetWidth-8)+'px';menu.style.top=Math.min(y,innerHeight-menu.offsetHeight-8)+'px';contextMenu=menu;menu.querySelector('button').focus();
    }
    results.addEventListener('contextmenu',e=>{const tile=e.target.closest('[data-person]');if(!tile)return;e.preventDefault();openMenu(tile,e.clientX,e.clientY);});
    let holdTimer,holdTile,holdX=0,holdY=0,touchCandidate=null;
    results.addEventListener('pointerdown',e=>{if(e.pointerType!=='touch'||pending)return;holdTile=e.target.closest('[data-person]');holdX=e.clientX;holdY=e.clientY;if(holdTile)holdTimer=setTimeout(()=>{if(touchCandidate?.id===e.pointerId)touchCandidate=null;openMenu(holdTile,e.clientX,e.clientY);},600);});
    results.addEventListener('pointermove',e=>{if(e.pointerType==='touch'&&holdTimer&&Math.hypot(e.clientX-holdX,e.clientY-holdY)>8){clearTimeout(holdTimer);holdTimer=null;}});
    for(const eventName of ['pointerup','pointercancel'])results.addEventListener(eventName,e=>{clearTimeout(holdTimer);holdTimer=null;if(touchCandidate?.id===e.pointerId)touchCandidate=null;});
    results.addEventListener('keydown',e=>{if((e.key==='ContextMenu'||(e.shiftKey&&e.key==='F10'))&&e.target.closest('[data-person]')){e.preventDefault();const r=e.target.getBoundingClientRect();openMenu(e.target.closest('[data-person]'),r.left,r.bottom);}});
    document.addEventListener('pointerdown',e=>{if(contextMenu&&!contextMenu.contains(e.target))closeMenu();});
    document.addEventListener('keydown',e=>{if(contextMenu&&e.key==='Escape'){closeMenu();holdTile?.focus();}});
    function clearMark(){if(marked)marked.classList.remove('mi-drop','mi-drop-invalid');marked=null;}
    let edgeScrollFrame=0,edgeScrollY=null;
    function scrollAtEdge(y){edgeScrollY=y;if(!edgeScrollFrame)edgeScrollFrame=requestAnimationFrame(edgeScrollTick);}
    function edgeScrollTick(){
      edgeScrollFrame=0;if(edgeScrollY===null||!dragged)return;
      const edge=Math.min(104,Math.max(64,innerHeight*.14)),y=edgeScrollY;
      const delta=y<edge?-Math.ceil((edge-y)*.24):y>innerHeight-edge?Math.ceil((y-(innerHeight-edge))*.24):0;
      if(delta){
        let scrolled=false;
        for(let node=results;node&&node!==document.body;node=node.parentElement){
          const style=getComputedStyle(node);
          if((/auto|scroll/.test(style.overflowY)||node===document.documentElement)&&node.scrollHeight>node.clientHeight){
            const before=node.scrollTop;node.scrollTop+=delta;if(node.scrollTop!==before){scrolled=true;break;}
          }
        }
        if(!scrolled)window.scrollBy(0,delta);
      }
      edgeScrollFrame=requestAnimationFrame(edgeScrollTick);
    }
    function stopEdgeScroll(){edgeScrollY=null;if(edgeScrollFrame){cancelAnimationFrame(edgeScrollFrame);edgeScrollFrame=0;}}
    function mark(card){
      clearMark();if(!card||!dragged)return false;
      const source=results.querySelector('[data-person="'+dragged+'"]')?.closest('[data-car]');
      const carId=Number(card.dataset.car),free=Number(card.dataset.free);
      const current=baseData.crews.find(c=>c.driver_id===carId),sourceCrew=baseData.crews.find(c=>c.members?.some(person=>person.participant_id===dragged)),sourceCount=sourceCrew?Number(sourceCrew.assigned||0)+Number(sourceCrew.reserved||0):0,targetCount=Number(current?.assigned||0)+Number(current?.reserved||0),temporarySwap=!!(sourceCrew&&targetCount>=Number(current?.seats||0)&&sourceCount>=Number(sourceCrew.seats||0)&&!seatIncreases.has(carId));
      const valid=(free>0||temporarySwap)&&source!==card&&baseData.crews.some(c=>c.driver_id===carId&&c.editable);
      marked=card;card.classList.add(valid?'mi-drop':'mi-drop-invalid');return valid;
    }
    function stopTouch(){
      stopEdgeScroll();results.querySelector('.mi-drag-source')?.classList.remove('mi-drag-source');clearMark();if(touch)touch.preview.remove();touch=null;touchCandidate=null;dragged=0;
      const bar=results.querySelector('.mi-crew-toolbar');if(bar&&bar.querySelector('button').disabled&&!pending)bar.hidden=true;
    }
    results.addEventListener('pointerdown',e=>{
      const person=e.target.closest('[draggable=true]');
      if(e.pointerType==='mouse'||!person||pending||touch||e.button!==0)return;
      e.preventDefault();touchCandidate={id:e.pointerId,person,x:e.clientX,y:e.clientY};
    });
    results.addEventListener('pointermove',e=>{
      if(touchCandidate?.id===e.pointerId&&!touch&&Math.hypot(e.clientX-touchCandidate.x,e.clientY-touchCandidate.y)>8){
        clearTimeout(holdTimer);holdTimer=null;const person=touchCandidate.person;touchCandidate=null;dragged=Number(person.dataset.person);showToolbar();
        const preview=person.cloneNode(true);preview.removeAttribute('data-person');preview.classList.add('mi-crew-preview');preview.style.width=person.getBoundingClientRect().width+'px';document.body.append(preview);preview.style.left=e.clientX+'px';preview.style.top=e.clientY+'px';person.classList.add('mi-drag-source');touch={id:e.pointerId,preview};person.setPointerCapture(e.pointerId);
      }
      if(touch?.id!==e.pointerId)return;
      touch.preview.style.left=e.clientX+'px';touch.preview.style.top=e.clientY+'px';
      scrollAtEdge(e.clientY);
      mark(document.elementFromPoint(e.clientX,e.clientY)?.closest('[data-car]'));
    });
    results.addEventListener('pointerup',e=>{
      if(touch?.id!==e.pointerId)return;
      const card=document.elementFromPoint(e.clientX,e.clientY)?.closest('[data-car]'),id=dragged,valid=mark(card);
      stopTouch();if(valid)stage(id,Number(card.dataset.car));
    });
    results.addEventListener('lostpointercapture',e=>{if(touch?.id===e.pointerId)stopTouch();});
    results.addEventListener('keydown',e=>{
      const tile=e.target.closest('[draggable=true]');
      if(e.key==='Escape'){stopTouch();return;}
      if(!tile||pending||touch)return;
      const id=Number(tile.dataset.person);
      if(e.key==='Enter'&&dragged===id&&marked?.classList.contains('mi-drop')){
        e.preventDefault();const to=Number(marked.dataset.car);stopTouch();stage(id,to);
        results.querySelector('[data-person="'+id+'"]')?.focus();return;
      }
      if(!['ArrowRight','ArrowLeft'].includes(e.key))return;
      e.preventDefault();
      const cars=Array.from(results.querySelectorAll('[data-car]')).filter(card=>card!==tile.closest('[data-car]')&&baseData.crews.some(c=>c.editable&&c.driver_id===Number(card.dataset.car)));
      if(!cars.length)return;
      const current=cars.indexOf(marked),step=e.key==='ArrowRight'?1:-1;
      const card=cars[current<0?(step>0?0:cars.length-1):(current+step+cars.length)%cars.length];
      dragged=id;showToolbar();const valid=mark(card);status.textContent=card.querySelector('h4').textContent+(valid?' · Invio per rilasciare, Esc per annullare.':' · Nessun posto disponibile.');
    });
    results.addEventListener('focusout',()=>{if(!touch&&marked){stopTouch();draw();}});
    const target=e=>{const card=e.target.closest('[data-car]');return card&&baseData.crews.some(c=>c.driver_id===Number(card.dataset.car)&&c.editable)?card:null;};
    results.ondragover=e=>{if(dragged)scrollAtEdge(e.clientY);if(mark(e.target.closest('[data-car]')))e.preventDefault();};
    results.ondrag=e=>{if(dragged)scrollAtEdge(e.clientY);};
    results.ondragleave=e=>{if(marked&&!marked.contains(e.relatedTarget))clearMark();};
    results.ondrop=e=>{const card=target(e);if(card&&mark(card)){e.preventDefault();stage(dragged,Number(card.dataset.car));}dragged=0;};
    results.ondragend=()=>{stopEdgeScroll();stopTouch();dragged=0;results.querySelectorAll('.mi-drop').forEach(c=>c.classList.remove('mi-drop'));};
    refresh.addEventListener('click',()=>{if(pending)return;if((draft.size||seatIncreases.size)&&!window.confirm('Scartare le modifiche non salvate e rileggere gli equipaggi?'))return;draft.clear();seatIncreases.clear();key='';update();});body.hidden=false;update();
    return panel;
  }
