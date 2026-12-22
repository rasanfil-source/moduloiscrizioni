  // Una lettura per apertura esplicita, senza conservare elenchi tra due verifiche.
  function roomDiagnostics(load, current) {
    const make = (tag, text, cls) => {
      const node = document.createElement(tag);
      if (text) node.textContent = text;
      if (cls) node.className = cls;
      return node;
    };
    const button = text => {
      const node = make('button', text);
      node.type = 'button';
      return node;
    };
    const box = make('details', '', 'mi-room-check');
    const heading = make('summary', 'Verifica disponibilità e anomalie');
    const bar = make('div', '', 'mi-rc-bar');
    const status = make('span');
    status.setAttribute('role','status');
    const refresh = button('Verifica di nuovo');
    const body = make('div');
    bar.append(status, refresh);
    box.append(heading, bar, body);
    let seq = 0;
    const valid = id => id === seq && current() && box.isConnected && box.open;
    function render(data) {
      const {people, alerts} = data;
      if (!Array.isArray(people) || !Array.isArray(alerts)) throw new Error('Dati incompleti.');
      const critical = alerts.filter(alert => alert.level === 'critical').length;
      const over = people.filter(p => p.issues.capacity).length;
      const missing = people.filter(p => p.issues.unassigned).length;
      const totals = [];
      if (critical) totals.push(critical + ' criticità');
      if (over) totals.push(over + (over === 1 ? ' persona in camera oltre capienza' : ' persone in camere oltre capienza'));
      if (missing) totals.push(missing + (missing === 1 ? ' persona da assegnare' : ' persone da assegnare'));
      if (totals.length) body.append(make('p',totals.join(' · '),'mi-rc-summary'));
      for (const alert of alerts) {
        const label = alert.level === 'critical' ? 'Criticità' : 'Da verificare';
        body.append(make('p', label + ' · ' + alert.text, 'mi-rc-' + alert.level));
      }
      if (!data.enforced) body.append(make('p','Inventario non vincolante. Il confronto con le quantità prenotate è escluso.'));
      body.append(make('p', data.payments ?
        'Le verifiche manuali sono indicate subito. Per le altre prenotazioni il termine deve essere superato da almeno ' + data.minutes + ' minuti.' :
        'Il controllo delle scadenze richiede il permesso di gestione dei pagamenti.', 'mi-rc-note'));
      if (!people.length) {
        body.append(make('p',alerts.length ? 'Nessuna scheda individuale da mostrare.' : 'Nessuna anomalia o assegnazione in sospeso nei controlli eseguiti.'));
        return;
      }
      const rank = {critical:0, check:1, info:2};
      const items = [...people].sort((a,b) => rank[a.level]-rank[b.level] || Number(!a.issues.unassigned)-Number(!b.issues.unassigned));
      const filters = [
        ['Segnalazioni', p => Object.keys(p.issues).length > 0],
        ['Oltre capienza', p => !!p.issues.capacity],
        ['Da assegnare', p => !!p.issues.unassigned],
        ['Pagamenti da verificare', p => !!p.issues.pending],
        ['Assegnazioni da controllare', p => !!(p.issues.unknown || p.issues.mismatch)],
        ['Persone nelle tipologie in eccedenza', p => p.context]
      ].map(([label, fn]) => ({label, rows:items.filter(fn)})).filter(x => x.rows.length);
      const select = make('select');
      select.setAttribute('aria-label','Filtra persone per segnalazione');
      for (const f of filters) select.append(make('option',f.label+' ('+f.rows.length+')'));
      const note = make('p','','mi-rc-note');
      const list = make('ul');
      const more = button('Mostra altre persone');
      const count = make('span');
      count.setAttribute('role','status');
      const footer = make('div','','mi-rc-bar');
      footer.append(count, more);
      body.append(select, note, list, footer);
      const states = {PENDING_PAYMENT:'In attesa di pagamento', CONFIRMED:'Iscrizione confermata', TRAVEL_PENDING:'In attesa di passaggio', WAITLIST_OFFERED:'Posto offerto', WAITLISTED:'Lista d’attesa'};
      let offset = 0;
      function paint(reset) {
        const f = filters[select.selectedIndex];
        if (reset) {
          list.replaceChildren();
          offset = 0;
          note.textContent = f.label.startsWith('Persone nelle') ?
            'Queste persone appartengono alle tipologie in eccedenza. La scelta degli ordini da riesaminare spetta alla segreteria.' :
            'Una sistemazione senza numero può essere regolare. Ogni riga corrisponde a una persona.';
        }
        for (const p of f.rows.slice(offset,offset+20)) {
          const li = make('li','','mi-rc-'+p.level);
          const desc = make('div');
          const flags = Object.values(p.issues);
          desc.append(make('strong',p.name || 'Partecipante '+p.number),
            make('span',p.type+' · '+(p.room || 'Senza numero')),
            make('span', (states[p.booking] || p.booking) + (p.deadline ? ' · Termine '+p.deadline : '') + (p.released ? ' · Posto rilasciato' : '')),
            make('b',flags.join(' · ') || 'Tipologia in eccedenza'));
          const open = button('Apri '+p.order);
          open.dataset.open = p.order;
          open.dataset.personFocus = String(p.number);
          open.setAttribute('aria-label','Apri iscrizione '+p.order+' · '+p.name);
          li.append(desc, open);
          list.append(li);
          offset++;
        }
        more.hidden = offset >= f.rows.length;
        count.textContent = offset+' di '+f.rows.length+' persone';
      }
      select.onchange = () => paint(true);
      more.onclick = () => paint(false);
      paint(true);
    }
    async function check() {
      const id = ++seq;
      body.replaceChildren();
      refresh.disabled = true;
      status.textContent = 'Verifica in corso…';
      try {
        const result = await load();
        if (!valid(id)) return;
        render(result);
        status.textContent = 'Verifica del '+result.checked;
      } catch (error) {
        if (!valid(id)) return;
        body.replaceChildren();
        status.textContent = error.message || 'Verifica non disponibile. Riprova.';
      } finally {
        if (id === seq) refresh.disabled = false;
      }
    }
    refresh.onclick = check;
    box.addEventListener('toggle', () => {
      if (box.open && current()) check();
      else { ++seq; body.replaceChildren(); status.textContent=''; refresh.disabled=false; }
    });
    return box;
  }
