import fs from 'node:fs';

const root = new URL('../wordpress-plugin/modulo-iscrizioni/assets/', import.meta.url);
const files = ['portal.css', 'portal-management.css', 'public.css', 'public-balance.css'];

function parse(source) {
  const nodes = [];
  let start = 0;
  let depth = 0;
  let quote = '';
  let comment = false;
  for (let i = 0; i < source.length; i++) {
    const c = source[i], next = source[i + 1];
    if (comment) { if (c === '*' && next === '/') { comment = false; i++; } continue; }
    if (quote) { if (c === '\\') i++; else if (c === quote) quote = ''; continue; }
    if (c === '/' && next === '*') { comment = true; i++; continue; }
    if (c === '"' || c === "'") { quote = c; continue; }
    if (c === '{') depth++;
    else if (c === '}') {
      depth--;
      if (depth === 0) { nodes.push(source.slice(start, i + 1)); start = i + 1; }
    }
  }
  if (start < source.length) nodes.push(source.slice(start));
  return nodes;
}

function mergeAdjacent(source) {
  const nodes = parse(source);
  const out = [];
  let merged = 0;
  for (const node of nodes) {
    const current = node.trim();
    const previous = out.at(-1);
    const media = current.match(/^(@media\s*[^\{]+)\{([\s\S]*)\}$/);
    const priorMedia = previous?.trim().match(/^(@media\s*[^\{]+)\{([\s\S]*)\}$/);
    if (media && priorMedia && media[1].trim() === priorMedia[1].trim()) {
      out[out.length - 1] = `${priorMedia[1]}{${priorMedia[2]}${media[2]}}`;
      merged++;
      continue;
    }
    const match = current.match(/^([^{}]+)\{([^{}]*)\}$/s);
    const prior = previous?.trim().match(/^([^{}]+)\{([^{}]*)\}$/s);
    if (match && prior && match[1].trim() === prior[1].trim()) {
      const decls = new Map();
      for (const declaration of `${prior[2]};${match[2]}`.split(';')) {
        const pos = declaration.indexOf(':');
        if (pos > 0) decls.set(declaration.slice(0, pos).trim(), declaration.slice(pos + 1).trim());
      }
      out[out.length - 1] = `${prior[1].trim()} { ${[...decls].map(([key, value]) => `${key}: ${value};`).join(' ')} }`;
      merged++;
    } else out.push(node);
  }
  return { css: out.join(''), merged };
}

for (const name of files) {
  const path = new URL(name, root);
  const source = fs.readFileSync(path, 'utf8');
  const result = mergeAdjacent(source);
  if (result.merged) fs.writeFileSync(path, result.css.replace(/\r\n/g, '\n'));
  console.log(`${name}: ${result.merged} blocchi consecutivi consolidati`);
}
