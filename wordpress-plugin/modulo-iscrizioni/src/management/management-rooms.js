  function roomTable(table, rows, totals) {
    for (const values of rows) {
      const row = table.tBodies[0].insertRow();
      for (const value of values) row.insertCell().textContent = value;
    }
    const footer = table.createTFoot().insertRow();
    for (const value of ['Totale', ...totals]) {
      const cell = document.createElement('th');
      cell.textContent = value;
      footer.append(cell);
    }
  }

  function roomAvailability(root, rs) {
    const enforced = rs.config.enforced;
    const view = enforced ? panelFragment(root, 'room-stock') : panelFragment(root, 'room-preferences');
    const [stock, doubles] = view.querySelectorAll('table');
    const rows = [], totals = enforced ? [0,0,0,0,0] : [0,0];
    for (const label of ['Singola', 'Doppia', 'Tripla', 'Multipla']) {
      const group = rs.groups[label.toUpperCase()];
      const multiple = label === 'Multipla';
      const values = enforced
        ? [multiple ? '—' : group.rooms, group.beds, group.committed, group.free_beds, group.unassigned]
        : [group.committed, group.unassigned];
      values.forEach((value, i) => { totals[i] += Number(value) || 0; });
      if (!multiple || group.committed || (enforced && group.beds)) rows.push([label, ...values]);
    }
    roomTable(stock, rows, totals);
    const d = rs.doubles;
    const configurations = [
      ['Matrimoniale (DM)', d.matrimonial_people, d.matrimonial_rooms],
      ['Letti separati (DS)', d.twin_people, d.twin_rooms]
    ];
    const counts = [d.matrimonial_people + d.twin_people, enforced ? d.total_booked : d.matrimonial_rooms + d.twin_rooms];
    if (enforced) {
      configurations.push(['Ancora da configurare (D)', '—', d.unconfigured_rooms]);
      const physical = ['DM', 'DS', 'D'].map(key => rs.physical_doubles?.[key] || 0);
      configurations.forEach((row, i) => row.push(physical[i]));
      counts.push(physical.reduce((sum, n) => sum + n, 0));
    }
    roomTable(doubles, configurations, counts);
    return view;
  }

  function roomList(list, items) {
    for (const text of items) {
      const item = document.createElement('li');
      item.textContent = text;
      list.append(item);
    }
  }

  function roomWarnings(root, rs) {
    const deficits = Object.values(rs.deficits || {});
    const partial = rs.partial_matrimonials || [];
    if (!deficits.length && !partial.length) return '';
    const view = panelFragment(root, 'room-warnings');
    const list = view.querySelector('ul');
    if (!deficits.length) list.remove();
    roomList(list, deficits.map(d => d.label + ': disponibili ' + d.booked + ' ' + d.unit +
      ', necessarie ' + d.needed + ' (mancano ' + d.missing + ' ' + d.unit + ', persone da sistemare: ' + d.people + ').'));
    const [excess, single] = view.querySelectorAll('p');
    function describe(people, showGroup) {
      return people.map(p => p.name + ' (' + p.order_code + (showGroup ? ', ' + p.group : '') +
        ' · ' + (p.room_code || 'da assegnare') + ')').join('; ');
    }
    if (rs.excess_people?.length) excess.append(' ' + describe(rs.excess_people, true));
    else excess.remove();
    if (partial.length) single.append(' ' + describe(partial, false) + '. Valuta un cambio sistemazione con la persona interessata.');
    else single.remove();
    return view;
  }

  function roomPlanner(root, data) {
    const planner = panelFragment(root, 'room-planner').firstElementChild;
    const select = planner.querySelector('[data-room-type]');
    for (const [code, type] of Object.entries(data.room_types)) {
      select.add(new Option(type.name + ' (' + type.prefix + ')', code));
    }
    const rs = data.room_summary;
    const overview = planner.querySelector('.mi-room-overview');
    if (!rs?.config?.overnight) {
      overview.remove();
      return planner;
    }
    if (rs.config.deferred || rs.config.enforced) {
      const editor = panelFragment(root, 'room-editor');
      const save = editor.querySelector('button');
      const labels = {SINGOLA:'Singole', DOPPIA:'Doppie', TRIPLA:'Triple', MULTIPLA_BEDS:'Posti in multipla'};
      const field = panelFragment(root, 'room-quantity').firstElementChild;
      for (const key of rs.keys) {
        const label = field.cloneNode(true);
        label.prepend(labels[key]);
        const input = label.querySelector('input');
        input.dataset.stock = key;
        input.defaultValue = rs.config.quantities[key] ?? '';
        save.before(label);
      }
      overview.append(editor);
    }
    overview.append(roomAvailability(root, rs));
    if (rs.bookable?.length) {
      const view = panelFragment(root, 'room-bookable');
      roomList(view.querySelector('ul'), rs.bookable.map(item => item.label + ': ' + item.places));
      overview.append(view);
    }
    overview.append(roomWarnings(root, rs));
    const empty = (data.rooms || []).filter(r => r.occupied === 0 && r.capacity === 2 && /^(?:D|DM|DS)[1-9][0-9]*$/.test(r.code));
    if (empty.length) {
      const view = panelFragment(root, 'room-reconfigure');
      view.querySelector('summary').append(' (' + empty.length + ')');
      const list = view.querySelector('ul');
      const row = panelFragment(root, 'room-double').firstElementChild;
      for (const room of empty) {
        const item = row.cloneNode(true);
        item.querySelector('span').textContent = room.name && room.name !== room.code ? room.code + ' — ' + room.name : room.code;
        const target = item.querySelector('select');
        target.dataset.reconfigureTarget = room.code;
        for (const option of target.options) option.defaultSelected = option.value === (room.config || '');
        item.querySelector('button').dataset.reconfigureRoom = room.code;
        list.append(item);
      }
      overview.append(view);
    }
    return planner;
  }

  function bindRooms(form, booking, person) {
    const type=form.elements.namedItem('accommodation_type'), room=form.elements.namedItem('room');
    if(!type || !room)return;
    type.required=!!booking.room_required;
    type.options[0].disabled=type.required;
    const sync=previous=>{
      room.replaceChildren(new Option(type.value?'Da assegnare':'Nessun alloggio',''));
      room.options[0].defaultSelected=!person.room;
      room.disabled=!type.value;
      if(room.disabled)return;
      room.add(new Option('Crea una nuova camera adatta','__AUTO__'));
      for(const row of booking.accommodations||[]){
        if(!row.compatible_types?.includes(type.value))continue;
        const own=row.code===person.room;
        const label=own?'attuale':row.available>0?row.available+' posti liberi':'completa';
        const option=new Option((row.name||row.code)+' ('+label+')',row.code);
        option.disabled=!own && !(row.available>0);
        option.defaultSelected=own;room.add(option);
      }
      if([...room.options].some(o=>!o.disabled && o.value===previous))room.value=previous;
    };
    type.addEventListener('change',()=>sync(room.value));
    sync(person.room);
  }
