    async function mutate(operation,data){
      if(busy)return;busy=true;
      root.querySelectorAll('button,input,select,textarea').forEach(el=>{el.dataset.wasDisabled=el.disabled?'1':'0';el.disabled=true;});
      pending=pending||{operation,data:JSON.stringify(data),version:booking.version,request_id:requestId()};say('Salvataggio…', 'busy');
      try{const result=await request(pending.operation,pending);if(result.saved===false){if(result.rejected){
        pending=null;
        if(operation==='change_accommodation'){
          busy=false;dirty=false;dirtyForm=null;
          await summary({data,message:result.message});
        }else if(result.conflict)await recoverConflict(operation,data,result.message);
        else say(result.message,'error');
        return;
      }throw new Error(result.message);}pending=null;dirty=false;dirtyForm=null;busy=false;if(order)await detail(order);else await summary();say(result.message||'Modifica salvata.', 'success');}
      catch(e){say('Salvataggio non confermato: '+e.message, 'error');const retry=document.createElement('button');retry.textContent='Riprova lo stesso salvataggio';retry.onclick=()=>mutate(operation,data);status.append(' ',retry);const reload=document.createElement('button');reload.textContent='Ricarica la scheda';reload.onclick=async()=>{if(!await ask('Ricaricare i dati? Le modifiche non salvate verranno perse.','Ricarica la scheda'))return;pending=null;dirty=false;if(order)detail(order);else summary();};status.append(' ',reload);}
      finally{busy=false;select.disabled=false;root.querySelectorAll('[data-was-disabled]').forEach(el=>{el.disabled=el.dataset.wasDisabled==='1';delete el.dataset.wasDisabled;});}
    }
