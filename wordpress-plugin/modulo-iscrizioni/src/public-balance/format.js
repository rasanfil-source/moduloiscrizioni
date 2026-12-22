// ─── NORMALIZZAZIONE CLIENT-SIDE ─────────────────────────────────────────────
/**
 * Stessa logica del GAS norm(): accenti, apostrofi, trattini, spazi.
 * Usata per inviare al server la forma normalizzata (evita mismatch).
 */
function normClient(s) {
  return String(s || '')
    .toLowerCase()
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .replace(/[''`ʼ\u2018\u2019\u02bc]/g, '')
    .replace(/[-–—]/g, ' ')
    .replace(/\u00a0/g, ' ')
    .replace(/\s+/g, ' ')
    .trim();
}

function capitalize(str) {
  if (!str) return '';
  return str.toLowerCase()
    .replace(/(?:^|[\s\-])([a-zàèéìòùäöü])/g, (m, c) => m.replace(c, c.toUpperCase()))
    .replace(/([''`])([a-zàèéìòùäöü])/g, (_, apos, c) => apos + c.toUpperCase());
}

function escapeHtml(str) {
  return String(str || '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;');
}


// ─── ALLOGGIO HELPERS ─────────────────────────────────────────────────────────





// ─── FORMATTAZIONE VALUTA ─────────────────────────────────────────────────────
const euroFmt = new Intl.NumberFormat('it-IT', { style: 'currency', currency: 'EUR' });
function formatEuro(v) {
  const n = Number(v);
  return Number.isFinite(n) ? euroFmt.format(n) : '€ —';
}
