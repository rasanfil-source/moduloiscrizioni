    let paymentSequence=0;
    root.addEventListener('mi:refresh-economics',async e=>{
      if(!order || !booking || Number(booking.registration_id)!==e.detail)return;
      const ticket=generation,seq=++paymentSequence,original=booking;
      const current=()=>ticket===generation && seq===paymentSequence && booking===original && root.isConnected;
      const notice=document.createElement('p');
      notice.dataset.balanceNotice='';notice.role='status';
      notice.textContent='Aggiornamento importi in corso…';
      content.querySelector('[data-balance-notice]')?.remove();
      content.prepend(notice);
      try{
        const fresh=await request('detail');
        if(!current() || Number(fresh.registration_id)!==e.detail)return;
        const person=fresh.participants.find(p=>p.number===currentPerson);
        const open=content.querySelector('[data-booking-overview]')?.open;
        renderEconomics(fresh,person);
        content.querySelector('[data-booking-overview]').open=!!open;
        // La versione del modulo resta quella letta prima delle eventuali modifiche concorrenti.
        notice.textContent='Importi e movimenti aggiornati.';
      }catch(error){
        if(current())notice.textContent='Importi non aggiornati. Ricarica la scheda. '+error.message;
      }
    });
