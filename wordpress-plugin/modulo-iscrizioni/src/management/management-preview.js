  function renderAccommodationPreview(root, host, plan) {
    const preview = panelFragment(root, 'change-preview');
    const person = panelFragment(root, 'change-person').firstElementChild.outerHTML;
    const order = panelFragment(root, 'change-order').firstElementChild.outerHTML;
    const optionalAmount = value => value === null ? 'Da verificare' : money(value);
    preview.querySelector('ul').innerHTML = plan.people.map(p => fillPanel(person, {
      name: p.name, code: p.code, from: p.before_type, to: p.after_type,
      before: p.before_room || 'senza codice', after: p.after_room
    })).join('');
    preview.querySelector('tbody').innerHTML = plan.orders.map(o => fillPanel(order, {
      code: o.code, before: money(o.before_total), after: money(o.after_total),
      delta: money(o.delta), paid: money(o.paid),
      due: optionalAmount(o.due), refund: optionalAmount(o.refund)
    })).join('');
    host.replaceChildren(preview);
  }
