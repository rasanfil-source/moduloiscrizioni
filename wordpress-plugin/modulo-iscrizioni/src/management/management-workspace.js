    const sheetButton=root.querySelector('[data-open-sheet]');
    const sheetSyncButton=root.querySelector('[data-sheet-sync]');
    const sheetMenu=root.querySelector('[data-sheet-menu]');
    if(sheetMenu){
      document.addEventListener('click',e=>{if(!sheetMenu.contains(e.target))sheetMenu.open=false;});
      sheetMenu.addEventListener('keydown',e=>{if(e.key==='Escape'){e.preventDefault();sheetMenu.open=false;sheetMenu.querySelector('summary').focus();}});
      sheetMenu.querySelector('.mi-sheet-menu__panel').addEventListener('click',e=>{if(e.target.closest('a,button')){sheetMenu.open=false;sheetMenu.querySelector('summary').focus();}});
    }
    if(sheetSyncButton)sheetSyncButton.addEventListener('click',syncSheet);
    function updateSheetSyncVisibility(ticket,eventId){
      if(ticket!==generation||String(event)!==String(eventId))return;
      if(sheetSyncButton)sheetSyncButton.hidden=!sheetButton||sheetButton.hidden;
      if(sheetMenu){sheetMenu.hidden=!sheetButton||sheetButton.hidden;if(sheetMenu.hidden)sheetMenu.open=false;}
    }
    if(sheetButton)sheetButton.addEventListener('click',async e=>{
      e.preventDefault();
      const sheetWindow=window.open('', '_blank');
      if(!sheetWindow){say('Apertura non completata. Consenti le finestre popup per aprire il foglio.', 'error');return;}
      if(!await canLeave()||busy){try{sheetWindow.close();}catch(closeError){}return;}
      const openingEvent=event;busy=true;sheetButton.setAttribute('aria-disabled','true');
      say('Aggiornamento del foglio in corso…', 'busy');
      try {
        let token='';
        for(;;){
          const result=await request('open_sheet',{event_id:openingEvent,token});
          if(result.ready){
            const url=new URL(result.url);
            if(url.origin!=='https://docs.google.com'||!url.pathname.startsWith('/spreadsheets/d/'))throw new Error('Collegamento al foglio non valido.');
            busy=false;sheetWindow.location.href=url.href;return;
          }
          if(!result.token)throw new Error('Aggiornamento incompleto. Riprova.');
          token=result.token;
          if(result.retry_after){say(result.message||'Aggiornamento Google in corso…', 'busy');await new Promise(resolve=>setTimeout(resolve,Math.min(5,Math.max(1,Number(result.retry_after)))*1000));}
        }
      }catch(error){try{sheetWindow.close();}catch(closeError){}say('Apertura non completata. '+(error.name==='AbortError'?'Aggiornamento non completato in tempo. Riprova con Apri.':error.message), 'error');}
      finally{busy=false;sheetButton.removeAttribute('aria-disabled');}
    });
