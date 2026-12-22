// La selezione dell'evento aggiorna la navigazione e resta coerente con l'URL corrente.
document.addEventListener('click', event => {
  const link=event.target.closest('.mi-portal-switcher a');if(!link)return;
  const destination=new URL(link.href),current=new URL(location.href);
  if(!['management','registrations','payments'].includes(destination.searchParams.get('mi_portal_view')))return;
  const selected=current.searchParams.get('mi_portal_event')??document.querySelector('.mi-event-card-shell.is-selected [data-mi-event-id]')?.dataset.miEventId;
  if(selected!==undefined&&selected!==null)destination.searchParams.set('mi_portal_event',selected);
  else destination.searchParams.delete('mi_portal_event');
  destination.searchParams.set('mi_portal_period',current.searchParams.get('mi_portal_period')||(current.searchParams.get('mi_portal_history')==='1'?'past':'current'));
  link.href=destination.href;
},true);

// Configurazione strutturata: il wizard salva soltanto gli override scelti.
if(window.miEmailAppearance){const form=document.querySelector('.mi-event-wizard'),before=form&&form.querySelector('.mi-confirmation-email');if(before){const data=window.miEmailAppearance,style=data.style||{},resolved=data.resolved||{},hasIdentity=['identity_name','identity_detail','contact_email','signature'].some(key=>style[key]),hasColors=['primary_color','secondary_color'].some(key=>style[key]);const esc=value=>String(value||'').replace(/[&<>"']/g,char=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[char]));const panel=document.createElement('details');panel.className='mi-email-appearance';panel.innerHTML='<summary>Aspetto email</summary><input type="hidden" name="event_email_style_present" value="1"><p><strong>Usa lo stile ereditato</strong> · '+esc(data.groupName?'Gruppo: '+data.groupName:'Default parrocchia')+'</p><p class="mi-portal-muted">'+(data.eventImage?'Banner email: immagine dell’evento.':'Banner email: gruppo/default.')+' Attiva solo le proprietà da sovrascrivere.</p><label class="mi-check"><input type="checkbox" name="event_email_identity_enabled" value="1" '+(hasIdentity?'checked':'')+'> Personalizza identità e firma</label><div class="mi-wizard-grid"><label>Nome visualizzato<input name="event_email_identity_name" maxlength="120" value="'+esc(style.identity_name)+'"></label><label>Dettaglio<input name="event_email_identity_detail" maxlength="180" value="'+esc(style.identity_detail)+'"></label><label>Email di contatto<input type="email" name="event_email_contact" value="'+esc(style.contact_email)+'"></label><label>Firma<input name="event_email_signature" maxlength="240" value="'+esc(style.signature)+'"></label></div><label class="mi-check"><input type="checkbox" name="event_email_colors_enabled" value="1" '+(hasColors?'checked':'')+'> Personalizza colori</label><div class="mi-wizard-grid"><label>Colore principale<input type="color" name="event_email_primary_color" value="'+esc(style.primary_color||resolved.primary_color||'#151b38')+'"></label><label>Colore CTA<input type="color" name="event_email_secondary_color" value="'+esc(style.secondary_color||resolved.secondary_color||'#337ab7')+'"></label></div><label class="mi-check"><input type="checkbox" name="event_email_banner_enabled" value="1" '+(style.banner_url?'checked':'')+'> Sostituisci solo il banner</label><label>URL HTTPS del banner<input type="url" name="event_email_banner_url" value="'+esc(style.banner_url)+'" placeholder="https://…"></label>';before.before(panel);}}

(function () {
  function setupCommunicationFormatting() {
    document.querySelectorAll('.mi-portal-communications textarea[name="message"]').forEach(function (field) {
      if (field.dataset.formattingReady) return;
      field.dataset.formattingReady = '1';
      var toolbar = document.createElement('div');
      toolbar.setAttribute('role', 'group');
      toolbar.setAttribute('aria-label', 'Formattazione messaggio');
      [['Grassetto', '**'], ['Corsivo', '*'], ['Elenco', '- ']].forEach(function (format) {
        var button = document.createElement('button');
        button.type = 'button'; button.className = 'mi-secondary'; button.textContent = format[0];
        button.addEventListener('click', function () {
          var start = field.selectionStart, end = field.selectionEnd;
          var selected = field.value.slice(start, end) || 'testo';
          var replacement = format[1] === '- ' ? selected.split('\n').map(function (line) { return '- ' + line; }).join('\n') : format[1] + selected + format[1];
          if (field.value.length - (end - start) + replacement.length > field.maxLength) return;
          field.setRangeText(replacement, start, end, 'select'); field.focus();
          field.dispatchEvent(new Event('input', { bubbles: true }));
        });
        toolbar.appendChild(button);
      });
      field.parentNode.insertBefore(toolbar, field);
    });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', setupCommunicationFormatting);
  else setupCommunicationFormatting();
}());
