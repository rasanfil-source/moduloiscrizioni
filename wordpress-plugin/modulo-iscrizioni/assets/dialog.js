(() => {
  if(window.MIDialog)return;
  let sequence=0;
  const presentDialog=(dialog,previous,done)=>{
    document.body.append(dialog);
    const finish=value=>{dialog.remove();previous?.focus();done(value);};
    if(dialog.showModal){dialog.addEventListener('close',()=>finish(dialog.returnValue||'cancel'),{once:true});dialog.showModal();return;}
    const backdrop=document.createElement('div');backdrop.className='mi-management-confirm-backdrop';backdrop.dataset.miPortalScope='reserved';document.body.insertBefore(backdrop,dialog);
    const hidden=[...document.body.children].filter(element=>element!==dialog&&element!==backdrop).map(element=>({element,aria:element.getAttribute('aria-hidden'),inert:element.inert}));
    hidden.forEach(({element})=>{element.setAttribute('aria-hidden','true');element.inert=true;});
    const restore=value=>{hidden.forEach(({element,aria,inert})=>{if(aria===null)element.removeAttribute('aria-hidden');else element.setAttribute('aria-hidden',aria);element.inert=inert;});backdrop.remove();finish(value);};
    const focusable=()=>[...dialog.querySelectorAll('button:not([disabled]),[href],input:not([disabled]),select:not([disabled]),textarea:not([disabled])')];
    dialog.dataset.miFallbackDialog='';dialog.setAttribute('open','');dialog.setAttribute('role','dialog');dialog.setAttribute('aria-modal','true');
    dialog.addEventListener('click',event=>{const button=event.target.closest('button');if(!button)return;event.preventDefault();restore(button.value||'cancel');});
    dialog.addEventListener('submit',event=>{event.preventDefault();restore(event.submitter?.value||'cancel');});
    dialog.addEventListener('keydown',event=>{if(event.key==='Escape'){event.preventDefault();restore('cancel');return;}if(event.key!=='Tab')return;const items=focusable();if(!items.length)return;const first=items[0],last=items.at(-1);if(event.shiftKey&&document.activeElement===first){event.preventDefault();last.focus();}else if(!event.shiftKey&&document.activeElement===last){event.preventDefault();first.focus();}});
    (dialog.querySelector('[autofocus]')||focusable()[0]||dialog).focus();
  };
    async function ask(message,action='Continua',copyValue=null) {
      const previous=document.activeElement,dialog=document.createElement('dialog');dialog.className='mi-management-confirm'+(/^(Annulla|Elimina|Rimuovi)/i.test(action)?' mi-management-confirm--danger':'');
    dialog.dataset.miPortalScope='reserved';
    dialog.classList.add('mi-shared-dialog');
    dialog.innerHTML='<form method="dialog" novalidate><h2>Conferma operazione</h2><p></p><button value="cancel" autofocus>Torna indietro</button> <button value="accept"></button></form>';
    dialog.querySelector('p').textContent=message;dialog.querySelector('[value=accept]').textContent=action;
    const title='mi-confirm-'+(++sequence);dialog.querySelector('h2').id=title;dialog.setAttribute('aria-labelledby',title);
    dialog.querySelector('p').id=title+'-description';
    dialog.setAttribute('aria-describedby',title+'-description');
    if(copyValue!==null){
      dialog.querySelector('h2').textContent='Copia manuale';
      dialog.querySelector('[value=cancel]').remove();
      const field=document.createElement('textarea');
      field.readOnly=true;
      field.setAttribute('aria-label',message);
      field.value=copyValue;
      dialog.querySelector('p').after(field);
      field.autofocus=true;
      queueMicrotask(()=>{field.focus();field.select();});
    }
    return new Promise(resolve=>presentDialog(dialog,previous,value=>resolve(value==='accept')));
  }
  window.MIDialog={confirm:ask,present:presentDialog,copy:(message,value)=>ask(message,'Chiudi',value)};
})();
