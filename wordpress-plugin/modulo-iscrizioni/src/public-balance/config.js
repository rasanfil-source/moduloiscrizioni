
'use strict';

// ─── CONFIG ──────────────────────────────────────────────────────────────────
const GAS_ENDPOINT = MIBalance.endpoint;

const FETCH_TIMEOUT_MS       = 15000; // scrittura foglio (operazione veloce)
const FETCH_TIMEOUT_EMAIL_MS = 35000; // invio email + adempimenti (più lenta)
const CARD_PAYMENT_URL = MIBalance.cardUrl;
const CAN_PAY_CARD = MIBalance.methods.includes('CARD') && (() => {
  try { return new URL(CARD_PAYMENT_URL).protocol === 'https:'; } catch { return false; }
})();


const LABELS = {
  calc:        'Conferma le tue scelte',
  recalc:      '↻ Aggiorna e re-invia email',
  confirmed:   '✔ Scelte confermate',
  lookupHint:  'Inserisci cognome per iniziare',
};
