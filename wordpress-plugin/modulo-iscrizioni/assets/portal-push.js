(() => {
  const root = document.querySelector('[data-mi-web-push]');
  if (!root) return;

  const button = root.querySelector('[data-mi-web-push-toggle]');
  const label = root.querySelector('[data-mi-web-push-label]');
  const status = root.querySelector('[data-mi-web-push-status]');
  let statusTimeout = null;
  const preferenceKey = 'mi-push-enabled:' + (root.dataset.workerScope || '/');
  const remember = (enabled) => { try { localStorage.setItem(preferenceKey, enabled ? '1' : '0'); } catch (_) {} };
  const wasEnabled = () => { try { return localStorage.getItem(preferenceKey) === '1'; } catch (_) { return false; } };
  const supported = window.isSecureContext
    && 'serviceWorker' in navigator
    && 'PushManager' in window
    && 'Notification' in window;
  const showStatus = (message, duration = 0) => {
    if (statusTimeout) window.clearTimeout(statusTimeout);
    if (status) status.textContent = message;
    statusTimeout = duration ? window.setTimeout(() => {
      if (status) status.textContent = '';
      statusTimeout = null;
    }, duration) : null;
  };

  const setActive = (active) => {
    if (button) button.setAttribute('aria-pressed', active ? 'true' : 'false');
    if (button) button.setAttribute('aria-label', active ? 'Disattiva gli avvisi per le nuove iscrizioni' : 'Attiva gli avvisi per le nuove iscrizioni degli eventi che puoi gestire');
    if (button) button.title = active ? 'Disattiva notifiche' : 'Attiva notifiche';
    if (label) label.textContent = active ? 'Disattiva notifiche' : 'Attiva notifiche';
  };
  setActive(false);

  const base64UrlToBytes = (value) => {
    const padded = `${value}${'='.repeat((4 - value.length % 4) % 4)}`;
    const binary = atob(padded.replace(/-/g, '+').replace(/_/g, '/'));
    return Uint8Array.from(binary, (character) => character.charCodeAt(0));
  };

  const postSubscription = async (operation, subscription) => {
    const body = new URLSearchParams({
      action: 'mi_web_push_subscription',
      nonce: root.dataset.nonce || '',
      operation,
      subscription: JSON.stringify(subscription),
    });
    const controller = typeof AbortController === 'function' ? new AbortController() : null;
    const timer = controller && window.setTimeout ? window.setTimeout(() => controller.abort(), 20000) : null;
    try {
      const response = await fetch(root.dataset.ajaxUrl, {
        ...(controller ? { signal: controller.signal } : {}),
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' },
        body,
      });
      let result;
      try { result = await response.json(); } catch (error) { if (controller?.signal.aborted) throw error; throw new Error('Risposta del server non valida.'); }
      if (!response.ok || !result.success) throw new Error(result.data?.message || 'Impostazione non salvata.');
      return result.data || {};
    } catch (error) {
      if (controller?.signal.aborted) throw new Error('Risposta in ritardo. Ricarica per verificare lo stato delle notifiche.');
      throw error;
    } finally { if (timer != null && window.clearTimeout) window.clearTimeout(timer); }
  };

  const waitForActiveWorker = (registration) => {
    const worker = registration.installing || registration.waiting || registration.active;
    if (!worker) return Promise.reject(new Error('Il servizio notifiche non è pronto. Ricarica il portale e riprova.'));
    if (worker === registration.active && worker.state === 'activated' && !registration.installing && !registration.waiting) {
      return Promise.resolve(registration);
    }

    return new Promise((resolve, reject) => {
      const timeout = window.setTimeout(() => {
        worker.removeEventListener('statechange', onStateChange);
        reject(new Error('Il servizio notifiche non è diventato attivo. Ricarica il portale e riprova.'));
      }, 15000);
      const onStateChange = () => {
        if (registration.active === worker && worker.state === 'activated') {
          window.clearTimeout(timeout);
          worker.removeEventListener('statechange', onStateChange);
          resolve(registration);
        } else if (worker.state === 'redundant') {
          window.clearTimeout(timeout);
          worker.removeEventListener('statechange', onStateChange);
          reject(new Error('Il servizio notifiche non è stato installato. Ricarica il portale e riprova.'));
        }
      };
      worker.addEventListener('statechange', onStateChange);
      onStateChange();
    });
  };

  const getRegistration = async () => {
    const registration = await navigator.serviceWorker.register(root.dataset.workerUrl, {
      scope: root.dataset.workerScope,
      updateViaCache: 'none',
    });
    return waitForActiveWorker(registration);
  };

  const explainUnsupported = () => {
    if (button) button.disabled = true;
    showStatus('Questo browser non supporta le notifiche push. Su iPhone, aggiungi il portale alla schermata Home e aprilo da lì.');
  };

  if (!supported) {
    explainUnsupported();
    return;
  }

  if (Notification.permission === 'denied') {
    if (button) button.disabled = true;
    if (button) button.setAttribute('aria-label', 'Notifiche bloccate nelle impostazioni del browser');
    if (button) button.title = 'Notifiche bloccate';
    if (label) label.textContent = 'Notifiche bloccate';
    showStatus('Per attivarle, modifica il permesso nelle impostazioni del browser.');
    return;
  }

  // Un solo ultimo proprietario per scope, anche con più operatori sul dispositivo.
  const key = preferenceKey + ':verified';
  const owner = root.dataset.user;
  const clearSync = () => { try { localStorage.removeItem(key); } catch (_) {} };
  const lastSync = () => {
    try { return JSON.parse(localStorage.getItem(key)) || {}; } catch (_) { return {}; }
  };
  const recent = entry => owner && entry.owner === owner && entry.revision === root.dataset.revision &&
    entry.publicKey === root.dataset.publicKey && Date.now() >= entry.time && Date.now() - entry.time < 43200000;
  const sync = async (subscription, manual = false) => {
    const data = subscription.toJSON();
    let fingerprint;
    try {
      const digest = await crypto.subtle.digest('SHA-256', new TextEncoder().encode(JSON.stringify(data)));
      fingerprint = Array.from(new Uint8Array(digest)).join('.');
    } catch (_) {}
    const entry = lastSync();
    if (!manual && fingerprint && recent(entry) && entry.fingerprint === fingerprint) return;
    clearSync();
    await postSubscription('subscribe', data);
    if (owner && fingerprint) {
      try {
        localStorage.setItem(key, JSON.stringify({ owner, revision: root.dataset.revision,
          publicKey: root.dataset.publicKey, fingerprint, time: Date.now() }));
      } catch (_) {}
    }
  };
  const start = () => {
    if (!recent(lastSync())) return getRegistration();
    return new Promise(resolve => {
      const idle = () => window.requestIdleCallback
        ? window.requestIdleCallback(resolve, { timeout: 2000 }) : window.setTimeout(resolve, 500);
      if (document.readyState === 'complete') idle();
      else window.addEventListener('load', idle, { once: true });
    }).then(getRegistration);
  };
  const currentSubscription = async registration => {
    const current = await registration.pushManager.getSubscription();
    const previous = current?.options?.applicationServerKey;
    if (!previous) return current;
    const expected = base64UrlToBytes(root.dataset.publicKey || '');
    if (previous.byteLength === expected.length && new Uint8Array(previous).every((v,i) => v === expected[i])) return current;
    clearSync();
    await current.unsubscribe();
    return registration.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: expected });
  };

  let syncing = Notification.permission === 'granted';
  if (syncing) {
    if (button) button.disabled = true;
    start().then(async (registration) => {
      const current = await currentSubscription(registration);
      return current || (wasEnabled() ? registration.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: base64UrlToBytes(root.dataset.publicKey || '') }) : null);
    }).then(async (subscription) => {
      if (!subscription) { clearSync(); return; }
      await sync(subscription);
      remember(true);
      setActive(true);
    }).catch(() => {
      setActive(false);
      showStatus('Ricarica il portale per verificare le notifiche.');
    }).finally(() => {
      syncing = false;
      if (button) button.disabled = Notification.permission === 'denied';
    });
  }

  button?.addEventListener('click', async () => {
    if (syncing || button.disabled) return;
    syncing = true;
    const disabling = button.getAttribute('aria-pressed') === 'true';
    let permissionRequest = null;
    if (!disabling && Notification.permission !== 'granted') {
      try { permissionRequest = Notification.requestPermission(); } catch (error) { permissionRequest = Promise.reject(error); }
    }
    button.disabled = true;
    showStatus('');
    try {
      if (disabling) {
        clearSync();
        remember(false);
        const registration = await getRegistration();
        const subscription = await registration.pushManager.getSubscription();
        if (subscription) {
          await subscription.unsubscribe();
          await postSubscription('unsubscribe', { endpoint: subscription.endpoint });
        }
        setActive(false);
        showStatus('Notifiche disattivate su questo dispositivo.', 4000);
        return;
      }

      const permission = permissionRequest ? await permissionRequest : Notification.permission;
      if (permission !== 'granted') {
        if (permission === 'denied') {
          if (label) label.textContent = 'Notifiche bloccate';
          showStatus('Per attivarle, modifica il permesso nelle impostazioni del browser.');
        } else {
          showStatus('Consenti le notifiche dal messaggio del browser per completare l’attivazione.');
        }
        return;
      }

      const registration = await getRegistration();
      let subscription = await currentSubscription(registration);
      if (!subscription) {
        subscription = await registration.pushManager.subscribe({
          userVisibleOnly: true,
          applicationServerKey: base64UrlToBytes(root.dataset.publicKey || ''),
        });
      }
      await sync(subscription, true);
      remember(true);
      setActive(true);
    } catch (error) {
      setActive(false);
      showStatus(error?.message || 'Non è stato possibile attivare le notifiche. Riprova.');
    } finally {
      syncing = false;
      button.disabled = Notification.permission === 'denied';
    }
  });
})();
