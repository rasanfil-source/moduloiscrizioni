// ─── MODALI ACCESSIBILI (payPopup, confirmModal, ibanPopup) ──────────────────
let _focusBeforeModal = null;
let _activeModal      = null;
let previousOverflow='';
const modalBackground=[];

function getFocusables(el) {
  return Array.from(el.querySelectorAll(
    'button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])'
  )).filter(e => !e.disabled && e.offsetParent !== null);
}

function openModal(modalId) {
  const modal = document.getElementById(modalId);
  if (!modal) return;
  if(_activeModal===modal)return;
  if(_activeModal)closeModal();
  previousOverflow=document.body.style.overflow;
  _focusBeforeModal = document.activeElement;
  for(let child=modal;child && child!==document.body;child=child.parentElement){
    for(const node of child.parentElement.children){
      if(node===child||node.inert||!(node instanceof HTMLElement))continue;
      node.inert=true;modalBackground.push(node);
    }
  }
  modal.tabIndex=-1;
  modal.setAttribute('role','dialog');
  modal.setAttribute('aria-modal','true');
  _activeModal      = modal;
  modal.classList.add('active');
  modal.setAttribute('aria-hidden', 'false');
  document.body.style.overflow = 'hidden';
  (getFocusables(modal)[0] || modal).focus();
  document.addEventListener('keydown', onModalKey, true);
}

function closeModal() {
  if (!_activeModal) return;
  _activeModal.classList.remove('active');
  _activeModal.setAttribute('aria-hidden', 'true');
  document.body.style.overflow = previousOverflow;
  for(const node of modalBackground.splice(0))node.inert=false;
  document.removeEventListener('keydown', onModalKey, true);
  _focusBeforeModal?.focus();
  _activeModal = null;
}

function onModalKey(e) {
  if (!_activeModal) return;
  if (e.key === 'Escape') { e.preventDefault(); if (_activeModal.id === 'confirmModal') document.getElementById('confirmCancelBtn').click(); else closeModal(); return; }
  if (e.key === 'Enter' && _activeModal.id === 'ibanPopup') {
    e.preventDefault();
    document.getElementById('ibanCloseBtn')?.click();
    return;
  }
  if (e.key !== 'Tab') return;
  const f = getFocusables(_activeModal);
  if (!f.length) return;
  if (e.shiftKey && document.activeElement === f[0]) {
    e.preventDefault(); f[f.length - 1].focus();
  } else if (!e.shiftKey && document.activeElement === f[f.length - 1]) {
    e.preventDefault(); f[0].focus();
  }
}

document.getElementById('popupCloseBtn')?.addEventListener('click', closeModal);
document.getElementById('ibanCloseBtn')?.addEventListener('click', closeModal);

[payPopup, document.getElementById('confirmModal'), document.getElementById('ibanPopup')].forEach(m => {
  m?.addEventListener('mousedown', e => { if (e.target === m) { if(m.id==='confirmModal')document.getElementById('confirmCancelBtn').click();else closeModal(); } });
});


function showConfirmModal(title, bodyHtml) {
  return new Promise(resolve => {
    const titleEl   = document.getElementById('confirmTitle');
    const bodyEl    = document.getElementById('confirmBody');
    const okBtn     = document.getElementById('confirmOkBtn');
    const cancelBtn = document.getElementById('confirmCancelBtn');

    titleEl.textContent = title;
    bodyEl.innerHTML    = bodyHtml;

    okBtn.onclick     = () => done(true);
    cancelBtn.onclick = () => done(false);

    openModal('confirmModal');

    const done = val => {
      closeModal();
      okBtn.onclick     = null;
      cancelBtn.onclick = null;
      resolve(val);
    };
  });
}
