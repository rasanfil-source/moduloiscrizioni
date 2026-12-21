    function renderEconomics(b,selectedPerson){
        content.querySelector('.mi-person-economic')?.remove();
        content.querySelector('[data-booking-overview]')?.remove();
        const position=b.individual,personEconomics=position?.people?.find(p=>p.id===selectedPerson?.id);
        const amounts = !b.is_free_event && panelFragment(root, 'personal-amounts').firstElementChild.outerHTML;
        const economics = (p, cancelled = false) => {
          if (!p) return panelFragment(root, 'personal-unavailable').firstElementChild.outerHTML;
          const refund=cancelled?Math.max(0,Number(p.paid)||0):Math.max(0,Number(p.credit)||0);
          const refundLabel=cancelled?(position?.payments_known?'Rimborso da registrare':'Rimborso da verificare'):'Credito da restituire';
          const showRefund=refund>0;
          const amount=!position.quotes_known||!position.payments_known?'Da verificare':money(showRefund?refund:(p.balance||0));
          return fillPanel(amounts, {
            total: position.quotes_known ? money(p.total) : 'Da verificare',
            paid: position.payments_known ? money(p.paid) : 'Da attribuire',
            label: showRefund ? refundLabel : 'Residuo',
            amount
          });
        };
        if (!b.is_free_event) {
          const personal = panelFragment(root, 'personal-summary').firstElementChild;
          const cancelled = [selectedPerson?.status, b.status].some(status => ['CANCELLED', 'EXPIRED'].includes(status));
          personal.innerHTML = economics(personEconomics, cancelled);
          if (position?.message) {
            const message = document.createElement('p');
            message.textContent = position.message;
            personal.append(message);
          }
          content.querySelector('[data-person-intro-end]').before(personal);
        }
        const personalBalances=position?.people?.reduce((sum,p)=>sum+p.balance,0)||0,cancellationStatuses=['CANCELLED','EXPIRED'],personalRefunds=position?.people?.reduce((sum,p)=>{const record=b.participants.find(person=>person.id===p.id);const cancelled=cancellationStatuses.includes(b.status)||cancellationStatuses.includes(record?.status);return sum+(cancelled?Math.max(0,p.paid||0):Math.max(0,p.credit||0));},0)||0;
        const bookingOverview='<details class="mi-booking-overview" data-booking-overview><summary>Vedi tutta l’iscrizione</summary><h4>'+esc(b.event_title)+'</h4>'+b.participants.map(p=>'<section><h4><button type="button" data-open="'+esc(b.order_code)+'" data-person-focus="'+p.number+'">'+esc(personName(p))+'</button>'+(p.status==='CANCELLED'?' · Annullata':p.status==='EXPIRED'?' · Scaduta per mancato pagamento':'')+'</h4>'+participantOptionsGroups(p.options,b.option_definitions)+(b.features?.rooms?'<p>Camera assegnata: '+esc(p.room||'Da assegnare')+'</p>':'')+(!b.is_free_event?economics(position?.people?.find(row=>row.id===p.id),cancellationStatuses.includes(b.status)||cancellationStatuses.includes(p.status)):'')+'</section>').join('')+((b.order_options||[]).length?'<h4>Servizi dell’iscrizione</h4>'+participantOptionsGroups(b.order_options,b.option_definitions):'')+(!b.is_free_event?'<section class="mi-booking-totals"><h4>Totali dell’iscrizione</h4><p>Quota '+money(b.total_cents)+' · Versato '+money(b.paid_cents)+' · '+(position?.quotes_known&&position?.payments_known?'Residui individuali '+money(personalBalances)+(personalRefunds?' · Rimborsi da registrare '+money(personalRefunds):''):'Residuo netto '+money(b.balance_cents))+'</p></section>':'')+'</details>';
        content.querySelector('[data-person-intro-end]').insertAdjacentHTML('beforebegin',bookingOverview);
        if(b.is_free_event)return;
        const totals=content.querySelector('.mi-booking-totals');
        if(b.deposit_plan){
          const deposit=document.createElement('p');deposit.textContent=depositText(b);totals.append(deposit);
        }
        const history=document.createElement('ul');
        for(const m of b.movements||[]){
          const item=document.createElement('li');
          item.textContent=[m.data_locale,m.tipo,money(m.importo),m.metodo,m.persone].filter(Boolean).join(' · ');
          history.append(item);
        }
        const title=document.createElement('h4');title.textContent=history.childElementCount?'Movimenti':'Nessun movimento registrato';
        totals.append(title,history);
    }
