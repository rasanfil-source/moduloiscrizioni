// ─── FETCH CON TIMEOUT ────────────────────────────────────────────────────────
async function fetchWithTimeout(url, options = {}, ms = FETCH_TIMEOUT_MS) {
  const ac = new AbortController();
  let isTimeout = false;
  const timer = setTimeout(() => {
    isTimeout = true;
    ac.abort(new Error('Timeout: il server ha impiegato troppo tempo — riprova tra qualche secondo'));
  }, ms);

  const caller = options.signal;
  const cancel = () => ac.abort();
  if (caller) {
    if (caller.aborted) { clearTimeout(timer); ac.abort(); }
    else caller.addEventListener('abort', cancel, { once: true });
  }

  try {
    const res = await fetch(url, { ...options, signal: ac.signal });
    return await res.text();
  } catch (err) {
    if (isTimeout) {
      const error = new Error('La richiesta ha impiegato troppo tempo. Riprova, i dati potrebbero essere stati comunque salvati.');
      error.name = 'TimeoutError';
      throw error;
    }
    if (caller?.aborted) throw err;
    throw new Error('Connessione interrotta. Verifica la connessione e controlla il riepilogo prima di ripetere una conferma.');
  } finally {
    clearTimeout(timer);
    caller?.removeEventListener('abort', cancel);
  }
}

async function gasPost(payload, signal, timeoutMs = FETCH_TIMEOUT_MS) {
  const text = await fetchWithTimeout(GAS_ENDPOINT, { method: 'POST', headers: {'Content-Type':'application/json'}, body: JSON.stringify({...payload, nonce: MIBalance.nonce}), signal }, timeoutMs);
  let data; try { data = JSON.parse(text); } catch { throw new Error('Risposta non valida dal server. Riprova.'); }
  if (typeof data?.success !== 'boolean') throw new Error('Risposta non valida dal server. Riprova.');
  return data;
}
