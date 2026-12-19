import postcss from 'postcss';

export function consolidate(source) {
  const root = postcss.parse(source);
  let merged = 0;
  function visit(parent) {
    let previous;
    for (const node of [...parent.nodes]) {
      const media = node.type === 'atrule' && node.name === 'media' && node.nodes;
      const simple = node.type === 'rule' && node.nodes.every(child =>
        child.type === 'decl' || child.type === 'comment');
      const same = previous && previous.type === node.type && (
        (media && previous.name === 'media' && previous.params === node.params) ||
        (simple && previous.selector === node.selector)
      );
      if (same) {
        previous.append(...node.nodes);
        node.remove();
        merged++;
      } else {
        previous = media || simple ? node : undefined;
      }
    }
    for (const child of parent.nodes) {
      if (child.type === 'atrule' && child.name === 'media' && child.nodes) visit(child);
    }
  }
  visit(root);
  return { css: merged ? root.toString() : source, merged };
}
