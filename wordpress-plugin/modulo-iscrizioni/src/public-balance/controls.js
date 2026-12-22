// ─── DOM REFS ────────────────────────────────────────────────────────────────
const container         = document.getElementById('personsContainer');
const tmpl              = document.getElementById('personCardTemplate');
const btnAdd            = document.getElementById('btnAddPerson');
const btnCalc           = document.getElementById('calcBtn');
const btnCalcDesktop    = document.getElementById('calcBtnDesktop');
const desktopShortcut   = document.getElementById('desktopCalcShortcut');
const calcButtons       = [btnCalc, btnCalcDesktop].filter(Boolean);
const btnPay            = document.getElementById('payBtn');
const summaryBox        = document.getElementById('summaryBox');
const breakdownBox      = document.getElementById('breakdownBox');
const financialSummary  = document.getElementById('financialSummary');
const paymentMethodsSection = document.getElementById('paymentMethodsSection');
const bankPaymentDetails = document.getElementById('bankPaymentDetails');
const cardPaymentDetails = document.getElementById('cardPaymentDetails');
const paymentContactDetails = document.getElementById('paymentContactDetails');
const calcBtnContainer  = document.getElementById('calcBtnContainer');
const recalcBanner      = document.getElementById('recalcBanner');
const totalBox          = document.getElementById('totalBox');
const globalStatus      = document.getElementById('globalStatus');
const emailInput        = document.getElementById('emailInput');
const actionSection     = document.getElementById('actionSection');
const emailSection      = document.getElementById('emailSection');
const payPopup          = document.getElementById('payPopup');


// ─── PULSANTE DI CALCOLO FISSO SU SCHERMI PICCOLI ────────────────────────────
const calcBtnAnchor = document.createComment('calc-btn-anchor');
if (calcBtnContainer?.parentNode)
  calcBtnContainer.parentNode.insertBefore(calcBtnAnchor, calcBtnContainer);

let calcVisible=false;
if(calcBtnContainer && window.ResizeObserver){
  new ResizeObserver(()=>{
    document.documentElement.style.setProperty('--mi-calc-height',calcBtnContainer.offsetHeight+'px');
  }).observe(calcBtnContainer);
}
function mountCalcBtn() {
  if (!calcBtnContainer) return;
  const isMobile = window.matchMedia('(max-width: 900px)').matches;
  calcBtnContainer.classList.toggle('active',isMobile && calcVisible);
  document.body.classList.toggle('has-mobile-cta',isMobile && calcVisible);
  if(desktopShortcut)desktopShortcut.style.display=calcVisible&&!isMobile?'block':'none';
  if (isMobile) {
    if (calcBtnContainer.parentNode !== document.body)
      document.body.appendChild(calcBtnContainer);
  } else {
    if (calcBtnAnchor.parentNode && calcBtnContainer.parentNode !== calcBtnAnchor.parentNode)
      calcBtnAnchor.parentNode.insertBefore(calcBtnContainer, calcBtnAnchor.nextSibling);
    document.body.classList.remove('has-mobile-cta');
  }
}

mountCalcBtn();
window.addEventListener('resize', mountCalcBtn);
