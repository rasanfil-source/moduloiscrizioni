  function printTable(root, compact, fields, headings, rows) {
    const template = root.querySelector(compact ? 'template[data-mi-panel="print-compact"]' : 'template[data-mi-panel="print-list"]');
    const shell = fillPanel(template.innerHTML, fields);
    return shell.replace('</tr>', () => headings + '</tr>').replace('</tbody>', () => rows + '</tbody>');
  }
