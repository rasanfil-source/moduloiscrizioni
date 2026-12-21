  function participantTable(root, list, rooms, requestedRoomCode) {
    const table = panelFragment(root, 'participant-list').firstElementChild;
    const row = panelFragment(root, 'participant-row').firstElementChild;
    if (!rooms) {
      table.querySelector('.mi-participant-room-code').remove();
      row.querySelector('.mi-participant-room-code').remove();
    }
    const phone = panelFragment(root, 'contact-phone').firstElementChild.outerHTML;
    const email = panelFragment(root, 'contact-email').firstElementChild.outerHTML;
    const [before, after] = row.outerHTML.split('{{contacts}}');
    const rows = list.map((x, index) => {
      const fields = {
        code: x.code, number: x.number, ordinal: index + 1, name: x.name,
        room: rooms ? (x.room||requestedRoomCode(x)||'—') : '',
        missing: (x.missing || []).join(', ')
      };
      const call = x.phone ? fillPanel(phone, {label:x.phone, address:String(x.phone).replace(/[^+0-9]/g,'')}) : '';
      const mail = x.email ? fillPanel(email, {label:x.email, address:x.email}) : '';
      return fillPanel(before, fields) + call + mail + fillPanel(after, fields);
    }).join('');
    return table.outerHTML.replace('</tbody>', () => rows + '</tbody>');
  }
