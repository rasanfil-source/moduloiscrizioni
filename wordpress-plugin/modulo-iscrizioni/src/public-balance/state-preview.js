// ─── STATO APPLICAZIONE ──────────────────────────────────────────────────────
let persone        = [];
let personCounter  = 0;
let lastCalcResult = null;
let recalcNeeded   = false;
let _calcInProgress= false;
let _calcButtonsHideTimer = null;
let _livePreviewTimer = null;
let liveController=null;
let lockedBalanceControls=null;
let _livePreviewRevision = 0;

function cancelLivePreview() {
  liveController?.abort();
  liveController=null;
  clearTimeout(_livePreviewTimer);
  _livePreviewTimer = null;
  ++_livePreviewRevision;
}

// Il server calcola gli arrotondamenti e la ripartizione della caparra per l'intera prenotazione.
function scheduleLivePreview(loaded) {
  const revision = _livePreviewRevision;
  const people = loaded.map(p=>({row:p.row,editGrant:MIBalance.editGrants?.[p.row] || '',token:p.model.token,version:p.model.version,services:getTransfer(p.cardEl)}));
  for (const id of ['caparraVersata','caparraDaVersare','quotaSaldo']) setTextFlash(id,'Calcolo…');
  _livePreviewTimer = setTimeout(async()=>{
    _livePreviewTimer = null;
    try {
      liveController = typeof AbortController === 'function' ? new AbortController() : null;
      const preview = await gasPost({action:'preview',persone:people,email:''},liveController?.signal);
      if (revision !== _livePreviewRevision) return;
      if (!preview.success) throw new Error(preview.message||preview.error);
      showAmounts(preview);
    } catch (error) {
      if (revision !== _livePreviewRevision) return;
      for (const id of ['caparraVersata','caparraDaVersare','quotaSaldo']) setTextFlash(id,'Da verificare alla conferma');
    }
  },600);
}

function applyConfirmedModels(loaded,result) {
  loaded.forEach(p=>{
    const receiptPerson = result.people.find(person=>Number(person.row)===Number(p.row));
    p.model.version=result.versions[p.row];
    if (receiptPerson) { p.model.deposit=receiptPerson.deposit; p.model.paid=receiptPerson.paid; p.model.balancePending=receiptPerson.balancePending; }
    p.model.services.forEach(s=>s.selected=!!getTransfer(p.cardEl)[s.code]);
  });
}


const lookupTimers      = {};
const lookupControllers = {};
const latestLookupToken = {};
