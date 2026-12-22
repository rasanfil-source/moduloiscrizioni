// Conserva la scelta esplicita di eliminazione e impedisce invii ripetuti.
// Mantiene una sola richiesta attiva; un nuovo tentativo richiede una scelta dell'operatore.
function miSetupDeletion(form) {
  if (!form || !form.dataset.miDeleteAjax) return;
  const button=form.querySelector('button[type="submit"]');
  if (!button) return;
  const status=document.createElement('p');status.setAttribute('role','status');status.setAttribute('aria-live','polite');form.after(status);
  let busy=false,timer=null;
  const run=async()=>{
    if(busy)return;
    clearTimeout(timer);busy=true;
    const body=new FormData(form);
    form.setAttribute('aria-busy','true');button.disabled=true;button.textContent='Eliminazione in corso…';
    status.textContent='Pulizia in corso. Attendo la risposta del server…';
    try {
      const response=await fetch(form.dataset.miDeleteAjax,{method:'POST',body,credentials:'same-origin'});
      const result=await response.json().catch(()=>null);
      if(globalThis.miPortalSession?.(response,result)){status.textContent='Sessione scaduta. Riapri il portale per verificare lo stato dell’eliminazione.';return;}
      if(!response.ok||!result)throw new Error('Risposta del server non disponibile.');
      if(!result.success)throw new Error(result.data?.message||'Eliminazione non completata.');
      if(result.data.complete){status.textContent='Eliminazione completata.';location.assign(result.data.url);return;}
      status.textContent=result.data.message;
      timer=setTimeout(run,2000);
    } catch(error) {
      status.textContent=error.message+' Premi Riprendi per verificare e continuare: il lavoro già eseguito sarà conservato.';
    } finally {
      busy=false;form.removeAttribute('aria-busy');button.disabled=false;button.textContent='Riprendi eliminazione';
    }
  };
  form.addEventListener('submit',event=>{event.preventDefault();run();});
  if(form.hasAttribute('data-mi-delete-continue'))timer=setTimeout(run,2000);
}
miSetupDeletion(document.querySelector('[data-mi-delete-form]'));
