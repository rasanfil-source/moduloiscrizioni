    async function syncSheet(){
      if(!await canLeave())return;if(!event){await allPeople();return;}
      const ticket=++generation;busy=true;select.disabled=true;parkPanels();content.replaceChildren();say('Lettura delle modifiche nel foglio Google…', 'busy');
      try{
        const result=await request('sheet_changes');if(ticket!==generation)return;
        if(result.errors?.length){say(result.errors.join(' '), 'error');return;}
        const changes=result.changes||[];
        if(!changes.length){say('Il foglio non contiene modifiche da sincronizzare.');return;}
        const preview = panelFragment(root, 'sheet-preview');
        preview.querySelectorAll('[data-sheet-count]').forEach(node => node.textContent = changes.length);
        const row = panelFragment(root, 'sheet-row').firstElementChild.outerHTML;
        preview.querySelector('tbody').innerHTML = changes.map(change =>
          row.replace(/{{(order_code|number|key|before|after)}}/g, (_, key) => esc(change[key]))
        ).join('');
        content.replaceChildren(preview);
        const button=content.querySelector('[data-apply-sheet]');
        button.onclick=async()=>{
          if(busy)return;busy=true;button.disabled=true;select.disabled=true;
          pending=pending||{operation:'sheet_save',data:JSON.stringify(changes),request_id:requestId()};say('Sincronizzazione…', 'busy');
          try{
            const saved=await request('sheet_save',pending);
            if(saved.ack_pending)throw new Error(saved.message);
            if(saved.saved===false){if(saved.rejected){pending=null;say(saved.message, 'error');button.textContent='Rileggi le modifiche';button.onclick=syncSheet;return;}throw new Error(saved.message);}
            pending=null;busy=false;await summary();say(saved.message+' Il foglio si aggiornerà dopo la replica.', 'success');
          }catch(error){say(error.message, 'error');button.textContent='Riprova la stessa sincronizzazione';offerSummaryReload();}
          finally{busy=false;button.disabled=false;select.disabled=false;}
        };
        say('Controlla le modifiche e premi Sincronizza.');
      }catch(error){say('Foglio non disponibile. '+error.message, 'error');}
      finally{busy=false;select.disabled=false;}
    }
