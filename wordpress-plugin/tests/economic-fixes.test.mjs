import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const read = path => readFileSync(new URL(path, import.meta.url), 'utf8');
const people = read('../modulo-iscrizioni/includes/class-mi-payment-people.php');
const ledger = read('../modulo-iscrizioni/includes/class-mi-payment-ledger.php');
const management = read('../modulo-iscrizioni/includes/class-mi-management-service.php');
const paymentsUi = read('../modulo-iscrizioni/assets/portal-payments.js');
const managementUi = read('../modulo-iscrizioni/assets/portal-management.js');
const admin = read('../modulo-iscrizioni/includes/class-mi-admin.php');
const registration = read('../modulo-iscrizioni/includes/class-mi-registration-service.php')
  + '\n' + read('../modulo-iscrizioni/includes/trait-mi-registration-creation.php');
const publicBalance = read('../modulo-iscrizioni/includes/class-mi-public-balance.php');
const publicUi = read('../modulo-iscrizioni/assets/public.js');
const rateWindow = read('../modulo-iscrizioni/includes/class-mi-rate-window.php');

test('rimborsi e storni mantengono la primazia della persona', () => {
  assert.match(people, /function refund_plan/);
  assert.match(people, /1 !== count\( \$ids \)/);
  assert.match(people, /\$amount > max\( 0, \(int\) \$person\['paid'\] \)/);
  assert.match(ledger, /MI_Payment_People::refund_plan/);
  assert.match(paymentsUi, /requires_refund_allocation/);
  assert.match(paymentsUi, /Seleziona una sola persona/);
});

test('la UI consente l’eccedenza solo per una persona e la segnala come credito', () => {
  assert.match(paymentsUi, /overpaymentAllowed=people\.length===1&&field\('rata'\)\.value!=='DEPOSIT'/);
  assert.match(paymentsUi, /amount<=total\|\|overpaymentAllowed/);
  assert.match(paymentsUi, /Eccedenza attribuita come credito personale/);
  assert.match(people, /'DEPOSIT' !== \$installment/);
});

test('la conferma richiede la copertura personale e non il solo totale aggregato', () => {
	assert.match(ledger, /\$updated_individual = MI_Payment_People::read/);
	assert.match(ledger, /MI_Payment_People::covered\( \$updated_individual, \$r\['economic_mode'\] \)/);
	assert.match(people, /if \( empty\( \$person\['active'\] \) \) continue/);
});

test('la caparra percentuale viene ricalcolata senza cambiare la caparra fissa', () => {
	assert.match(management, /function percentage_deposits/);
	assert.match(management, /MI_Payment_People::projected_deposits/);
	assert.match(people, /'PERCENTAGE' !== strtoupper/);
	assert.match(people, /round\( \$sum \* \$percentage \/ 100 \)/);
  assert.match(management, /'deposits' => null !== \$deposits/);
	const panels = read('../modulo-iscrizioni/templates/portal-management-panels.php');
	assert.match(panels, /data-mi-panel="change-preview"[\s\S]*caparra è percentuale viene ricalcolata sulle quote individuali/);
});

test('la variazione dei servizi richiede il permesso pagamenti nel backend e nella UI', () => {
  assert.match(management, /'change_options' === \$operation && ! MI_Portal_Payments::allowed\(\)/);
  assert.match(management, /function options_preview[\s\S]*?mi_options_permission/);
  assert.match(management, /can_change_options/);
  assert.match(managementUi, /b\.can_change_options&&/);
});

test('il riepilogo per metodo sottrae rimborsi e storni dal relativo incasso', () => {
  for (const source of ['BANK_TRANSFER', 'CARD', 'CASH']) {
    assert.match(read('../modulo-iscrizioni/includes/class-mi-admin-repository.php'), new RegExp(`payment_source='${source}' THEN CASE WHEN p\\.transaction_kind='REFUND' THEN -p\\.amount_cents ELSE p\\.amount_cents END`));
  }
  assert.match(admin, /formatta_importo_firmato\( \$summary\['BANK_TRANSFER'\] \)/);
});

test('le opzioni a pagamento valgono anche con prezzo NONE, mentre ZERO resta gratuito', () => {
  assert.match(registration, /'ZERO' === \( \$event\['pricing_mode'\] \?\? '' \) \? 0 : self::options_total/);
  assert.doesNotMatch(registration, /in_array\( \$event\['pricing_mode'\], array\( 'FIXED', 'CALCULATED' \)/);
  assert.match(publicUi, /config\.event\.pricing_mode === 'ZERO'\s*\? \{\}/);
});

test('una posizione riaperta non riusa una scadenza già trascorsa', () => {
  assert.match(registration, /function reopened_payment_deadline/);
  assert.match(registration, /\$minimum_deadline = \$now \+ \$hours \* 3600/);
  assert.match(registration, /max\( \$deadline_timestamp, \$minimum_deadline \)/);
  assert.match(ledger, /MI_Registration_Service::reopened_payment_deadline\( \$r \)/);
  assert.match(management, /MI_Payment_People::payment_deadline_changes\( \$row, \$covered,/);
  assert.match(management, /MI_Payment_People::payment_deadline_changes/);
  assert.match(publicBalance, /MI_Payment_People::payment_deadline_changes/);
  assert.match(people, /MI_Registration_Service::reopened_payment_deadline\( \$registration \)/);
});

test('il rimborso che scende sotto la caparra riapre la posizione con una nuova scadenza', () => {
  assert.match(ledger, /\$covered = \$paid >= \(int\) \$r\['initial_due_cents'\]/);
  assert.match(ledger, /elseif \( 'PENDING_PAYMENT' !== \$r\['status'\] \)[\s\S]*?reopened_payment_deadline/);
  assert.match(people, /payment_deadline_changes/);
});

test('il rate limit mantiene la soglia ma usa una finestra mobile atomica', () => {
  assert.match(rateWindow, /function consume\( \$base, \$seconds, \$limit, \$now_ms = null \)/);
  assert.match(rateWindow, /GET_LOCK\(%s, %d\)/);
  assert.match(rateWindow, /const LOCK_WAIT_SECONDS = 5/);
  assert.match(rateWindow, /\$cutoff = \$now_ms - \$seconds \* 1000/);
  assert.match(rateWindow, /\$history\[\] = \$now_ms/);
  assert.match(rateWindow, /function key\( \$base, \$seconds, \$timestamp = null \)/);
});

test('gli obblighi ONE restano originari e i servizi condivisi sono gestibili dal primo attivo', () => {
  assert.match(management, /\$first_person_id = \(int\) \( \$all_participants\[0\]\['id'\]/);
  assert.doesNotMatch(management, /\$first_person_id = \(int\) \( \$participants\[0\]/);
  assert.match(publicBalance, /\(int\) \( \$active\[0\]\['id'\] \?\? 0 \) === \$id/);
  assert.match(publicBalance, /\$b\['people'\]\[0\]\['id'\]/);
});

test('NONE azzera la quota base residua nel client ma conserva i servizi', () => {
  assert.match(publicUi, /pricing_mode === 'CALCULATED' \? Number\(ticket\.price_cents\) \|\| 0 : 0/);
  assert.match(publicUi, /pricing_mode === 'CALCULATED' \? Number\(ticket\?\.price_cents\) \|\| 0 : 0/);
  assert.match(publicUi, /pricing_mode === 'ZERO'\s*\? \{\}\s*: Object\.fromEntries/);
});
