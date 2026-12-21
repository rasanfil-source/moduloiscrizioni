    content.addEventListener('submit',async e=>{if(e.target.closest('[data-mi-payments]'))return;e.preventDefault();if(busy||pending)return;const f=e.target;const invalid=[...f.elements].find(x=>x.willValidate&&!x.validity.valid);if(invalid){const closed=invalid.closest('details');if(closed)closed.open=true;invalid.setAttribute('aria-invalid','true');say('Controlla il formato del campo evidenziato.', 'error');invalid.focus();return;}const values=Object.fromEntries(new FormData(f));if(f.hasAttribute('data-change-options')){const options={};f.querySelectorAll('input[type=checkbox][name^="option:"]').forEach(el=>options[el.name.slice(7)]=el.checked?1:0);for(const [key,value]of Object.entries(values))if(key.startsWith('option:'))options[key.slice(7)]=Number(value);const change={participant_id:Number(f.dataset.changeOptions),options,reason:''};for(const key of ['accommodation_type','room','bus'])if(Object.hasOwn(values,key))change[key]=values[key];if(f.dataset.sharesReady){
  if(!checkShares(f)){say('Controlla la ripartizione prima di confermare.','error');return;}
  change.allocations={};
  for(const el of f.querySelectorAll('[data-share]')){
    const cents=readAmount(el);
    if(cents===null)return;
    change.allocations[el.dataset.share]=cents;
  }
}const button=f.querySelector('button[type=submit]');button.disabled=true;f.inert=true;busy=true;try{const preview=await request('options_preview',{data:JSON.stringify(change),version:booking.version});if(change.participant_id===0&&preview.allocations){
const editor=panelFragment(root,'common-shares').firstElementChild;
for(const person of booking.participants){
  const label=document.createElement('label');
  const input=document.createElement('input');
  input.dataset.share=person.id;
  input.inputMode='decimal';input.required=true;
  input.value=(Number(preview.allocations[person.id]||0)/100).toFixed(2);
  label.append(person.first_name+' '+person.last_name,input);
  editor.append(label);
}
f.querySelector('[data-common-shares]')?.remove();
button.before(editor);
editor.dataset.total=Object.values(preview.allocations).reduce((sum,n)=>sum+Number(n),0);
editor.append(document.createElement('output'));
checkShares(f);
if(!f.dataset.sharesReady){
  f.dataset.sharesReady='1';
  button.textContent='Conferma ripartizione';
  f.inert=false;
  editor.scrollIntoView({block:'center'});
  editor.querySelector('[data-share]')?.focus({preventScroll:true});
  return;
}
change.allocations=preview.allocations;
}
const assignmentText=preview.assignment&&Object.keys(preview.assignment).length?'Camera: '+(preview.assignment.room||'da assegnare')+'. Pullman: '+(preview.assignment.bus||'non assegnato')+'. ':'';
const message=assignmentText+(preview.before_total!==null?'Quota personale: '+money(preview.before_total)+' → '+money(preview.after_total)+'. ':'Variazione: '+money(preview.delta)+'. ')+(preview.credit>0?'Credito da restituire: '+money(preview.credit)+'. ':'')+(change.participant_id===0?'Ripartizione: '+booking.participants.map(p=>p.first_name+' '+p.last_name+': '+money(preview.allocations[p.id]||0)).join('; ')+'. ':'')+'La modifica riguarda soltanto questa iscrizione. Salvare?';if(await ask(message,'Salva servizi')){button.disabled=false;busy=false;await mutate('change_options',change);}}catch(error){if(error.conflict)await recoverConflict('change_options',change,error.message);else say('Verifica non disponibile. '+error.message, 'error');}finally{button.disabled=false;f.inert=false;busy=false;}}else if(f.hasAttribute('data-identity')){try{const target=await request('identity_preview',{target_order:values.target_order,target_number:values.target_number});if(await ask('Confermi che '+target.first_name+' '+target.last_name+' è la stessa persona di questa iscrizione?','Conferma collegamento'))mutate('identity_link',{participant_id:Number(f.dataset.identity),target_id:Number(target.id),target_order:values.target_order,target_number:Number(values.target_number)});}catch(error){say(error.message, 'error');}}else if(f.hasAttribute('data-adjust-due')){const cents=readAmount(f.elements.namedItem('total'));if(cents===null)return;ask('Confermi il nuovo totale di '+money(cents)+'? Incassi e rimborsi restano invariati.','Salva rettifica').then(ok=>{if(ok)mutate('adjust_due',{total_cents:cents,reason:values.reason,participant_id:Number(values.participant_id)});});}else if(f.hasAttribute('data-attendance')){mutate('attendance',{participant_id:Number(f.dataset.attendance),attendance:values.attendance});}else if(f.hasAttribute('data-request-review')){mutate('request_review',{reviewed:f.elements.namedItem('reviewed').checked});}else if(f.hasAttribute('data-person')){const fields={};for(const [k,v]of Object.entries(values))if(k.startsWith('field:'))fields[k.slice(6)]=v;mutate('participant',{number:Number(f.dataset.person),first_name:values.first_name,last_name:values.last_name,fields});}else if(f.hasAttribute('data-room'))mutate(order?'room_save':'event_room_save',{...values,capacity:Number(values.capacity)});});
