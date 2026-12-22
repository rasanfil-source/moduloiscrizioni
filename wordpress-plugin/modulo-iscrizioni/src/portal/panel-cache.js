// Cache volatile: nessun dato delle schede viene salvato nello storage del browser.
function miPanelCache(load, { ttl = 30000, limit = 12 } = {}) {
  const values = new Map();
  const requests = new Map();
  let generation = 0;
  const peek = (key) => {
    const entry = values.get(key);
    if (!entry) return null;
    if (Date.now() - entry.time >= ttl) { values.delete(key); return null; }
    values.delete(key);
    values.set(key, entry);
    return entry.value;
  };
  const get = (key, prefetch = false) => {
    const cached = peek(key);
    if (cached) return Promise.resolve(cached);
    if (requests.has(key)) return requests.get(key).promise;
    // Il passaggio del mouse non deve riempire la coda PHP del server.
    if (prefetch && requests.size) return Promise.resolve(null);
    if (!prefetch) {
      for (const [otherKey, other] of requests) {
        if (otherKey !== key) { other.controller.abort(); requests.delete(otherKey); }
      }
    }
    const controller = new AbortController();
    const requestGeneration = generation;
    const timeout = setTimeout(() => controller.abort(), 15000);
    const entry = { controller, promise: null };
    entry.promise = Promise.resolve().then(() => load(key, controller.signal)).then((value) => {
      if (controller.signal.aborted) throw new DOMException('Richiesta annullata', 'AbortError');
      if (requestGeneration === generation) values.set(key, { value, time: Date.now() });
      while (values.size > limit) values.delete(values.keys().next().value);
      return value;
    }).finally(() => {
      clearTimeout(timeout);
      if (requests.get(key) === entry) requests.delete(key);
    });
    requests.set(key, entry);
    return entry.promise;
  };
  return { get, peek, clear: () => {
    generation++; values.clear();
    for (const entry of requests.values()) entry.controller.abort();
    requests.clear();
  } };
}

function bindPanelInvalidation(cache) {
  document.addEventListener('visibilitychange', () => { if (document.hidden) cache.clear(); });
  document.addEventListener('mi:operational-saved', cache.clear);
  window.addEventListener('pageshow', event => { if (event.persisted) cache.clear(); });
}
