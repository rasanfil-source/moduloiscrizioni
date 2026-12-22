// I 403 per permessi mancanti restano distinti dai controlli WordPress scaduti.
function miPortalSession(response, result) {
  const expired = ((response.status === 401 || response.status === 403) && result?.data?.code === 'mi_session_expired')
    || (response.status === 403 && result === -1);
  if (!expired) return false;
  if (document.querySelector('[data-mi-session-expired]')) return true;
  const notice = document.createElement('aside');
  notice.className = 'mi-session-expired';
  notice.dataset.miSessionExpired = '1';
  notice.setAttribute('aria-label', 'Sessione scaduta');
  const message = document.createElement('p');
  message.setAttribute('role', 'alert');
  const open = document.createElement('a');
  open.href = location.href;
  open.target = '_blank';
  open.rel = 'noopener noreferrer';
  open.textContent = 'Apri in una nuova scheda';
  const reload = document.createElement('button');
  reload.type = 'button';
  reload.textContent = 'Ricarica il portale';
  reload.addEventListener('click', async () => {
    if (await window.MIDialog.confirm('Ricaricando la pagina perderai le modifiche non salvate. Continuare?')) {
      const url = new URL(location.href);
      url.hash = '';
      location.assign(url.href);
    }
  });
  const close = document.createElement('button');
  close.type = 'button';
  close.textContent = 'Chiudi';
  close.addEventListener('click', () => notice.remove());
  notice.append(message, open, reload, close);
  document.body.append(notice);
  message.textContent = 'Sessione scaduta. Riapri il portale per continuare. Per conservare le modifiche in questa pagina usa una nuova scheda. Se un pagamento è senza conferma, controlla lo storico prima di riprovare.';
  return true;
}
