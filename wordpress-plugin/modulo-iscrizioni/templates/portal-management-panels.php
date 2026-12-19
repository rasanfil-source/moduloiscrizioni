<?php defined( 'ABSPATH' ) || exit; ?>
<template data-mi-panel="crews">
	<summary><span aria-hidden="true">🚗</span> Equipaggi e passaggi auto</summary><p role="status"></p>
</template>
<template data-mi-panel="heading">
	<span class="mi-participant-heading-label">Elenco partecipanti</span><span class="mi-participant-count" data-participant-count></span>
</template>
<template data-mi-panel="filters">
	<header class="mi-filter-heading"><h3>Filtra</h3></header><div class="mi-participant-filters"></div>
</template>
<template data-mi-panel="advanced">
	<summary><svg class="mi-filter-icon" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 5h16l-6 7v5l-4 2v-7z"/></svg><span>Filtri</span><span data-filter-count></span></summary>
</template>
<template data-mi-panel="attendance">
	<details data-attendance-panel><summary>Registra presenze</summary></details>
</template>
<template data-mi-panel="attendance-form">
	<p>Seleziona le persone da aggiornare, imposta lo stato e salva tutte le modifiche insieme.</p><div class="mi-attendance-actions"><button type="button" data-attendance-select-all>Seleziona tutti</button><button type="button" data-attendance-clear-all>Deseleziona tutti</button></div><form data-attendance-bulk><div class="mi-attendance-table" role="region" aria-label="Registrazione presenze"><table><thead><tr><th scope="col">Seleziona</th><th scope="col">Partecipante</th><th scope="col">Presenza</th></tr></thead><tbody></tbody></table></div><button type="submit" class="mi-primary">Salva presenze selezionate</button></form>
</template>
<template data-mi-panel="attendance-row">
	<tr><td><input type="checkbox" data-attendance-person="{{id}}" aria-label="Seleziona {{name}}"></td><td>{{name}}</td><td><select data-attendance-state aria-label="Presenza di {{name}}"><option value="UNRECORDED">Non rilevata</option><option value="PRESENT">Presente</option><option value="ABSENT">Assente</option></select></td></tr>
</template>
<template data-mi-panel="room-operations"><div class="mi-room-mode-controls"><button type="button" data-room-mode="assign" aria-expanded="true">Assegna stanze</button><button type="button" data-room-mode="change" aria-expanded="false">Cambia tipo di abitazione</button></div>
<section data-room-mode-panel="assign" class="mi-room-operation-panel"><h4>Assegna stanze</h4></section>
<details data-accommodation-change data-room-mode-panel="change" class="mi-room-operation-panel" open hidden><summary>Cambia tipo di abitazione</summary><p>Seleziona le persone a cui cambiare tipo di alloggio e assegna contestualmente la stanza di destinazione.</p><form data-accommodation-form novalidate>
<label class="mi-accommodation-search">Cerca persona o sistemazione<input type="search" data-accommodation-search placeholder="Nome, cognome o sistemazione"></label><fieldset><legend>Elenco persone</legend></fieldset>
<label>Nuova sistemazione<select name="type"></select></label>
<label>Camera di destinazione<select name="number"></select></label><p>Scegli una camera consultando occupanti e posti disponibili, oppure crea una nuova camera con numero automatico.</p><details data-accommodation-notes><summary>Annotazioni (facoltative)</summary>
<label>Annotazioni<textarea name="reason" maxlength="500"></textarea></label></details><div data-accommodation-preview aria-live="polite"></div><div class="mi-room-sticky-actions"><span data-accommodation-action-status>Nessuna persona selezionata</span>
<button type="button" data-discard-accommodation>Annulla</button>
<button type="submit" class="mi-primary" data-preview-accommodation>Verifica il cambio</button>
<button type="button" class="mi-primary" data-confirm-accommodation hidden>Conferma cambio e importi</button></div></form></details></template>
<template data-mi-panel="room-person"><label class="mi-accommodation-person"><input type="checkbox" name="person"><span class="mi-accommodation-person-code"></span><span></span></label></template>
<template data-mi-panel="sheet-preview"><h3>Modifiche dal foglio Google</h3><p><span data-sheet-count></span> celle da sincronizzare. In caso di conflitto nessuna modifica verrà applicata.</p>
<table><thead><tr><th>Iscrizione</th><th>Partecipante</th><th>Campo</th><th>Prima</th><th>Dopo</th></tr></thead><tbody></tbody></table>
<button type="button" data-apply-sheet>Sincronizza <span data-sheet-count></span> celle</button></template>
<template data-mi-panel="sheet-row"><tr><td>{{order_code}}</td><td>{{number}}</td><td>{{key}}</td><td>{{before}}</td><td>{{after}}</td></tr></template>
<template data-mi-panel="booking-back"><p class="mi-detail-back"><button type="button" data-back>Vai a Elenco partecipanti</button></p></template>
<template data-mi-panel="booking-detail"><div data-booking-print></div><h3>Scheda iscritto</h3><p data-person-contact></p><div data-person-intro-end></div></template>
<template data-mi-panel="expiry-warning"><p class="mi-portal-warning" role="status"><strong>Scadenza da verificare:</strong> non è stato possibile attribuire i pagamenti ai singoli partecipanti. Nessuno è decaduto automaticamente; verifica le quote e i versamenti prima di decidere come procedere.</p></template>
<template data-mi-panel="deadline-warning"><p class="mi-portal-warning" role="status"><strong>Scadenza da verificare:</strong> non è stato possibile confermare l’origine del termine di pagamento. Nessuno è decaduto automaticamente; verifica la scadenza prima di procedere.</p></template>
<template data-mi-panel="travel-recovery"><details><summary>Recupero del link alla scheda di viaggio</summary><p>Se il referente ha perso il link, puoi inviargliene uno nuovo via email. Il precedente smetterà di funzionare.</p><button type="button">Invia un nuovo link al referente</button></details></template>
<template data-mi-panel="room-empty"><p>Nessuna persona corrisponde ai filtri scelti.</p></template>
<template data-mi-panel="room-plan"><p>Se si vuole cambiare tipo di alloggio (per es. da doppia a tripla), andare sotto, alla sezione <strong>Cambia tipo di abitazione</strong>.</p><p>Assegna lo stesso numero alle persone che condividono una camera. Per scambiare due camere, cambia entrambi i numeri prima di salvare.</p><p class="mi-room-assignment-key"><span class="mi-room-key--unassigned">Senza camera</span><span class="mi-room-key--partial">Camera da completare</span></p><form data-room-assign-form novalidate><div class="mi-room-assignment-table" tabindex="0" role="region" aria-label="Assegnazioni camere"><table><thead><tr><th>Sistemazione</th><th>Numero</th><th>Persona</th></tr></thead><tbody></tbody></table></div><p>Lascia il numero vuoto per togliere l’assegnazione. La sistemazione richiesta è il criterio dell’assegnazione.</p><div class="mi-room-assignment-actions mi-room-sticky-actions"><span data-room-assignment-status>Nessuna modifica</span><button type="button" data-discard-room-assignments>Annulla</button><button type="submit" class="mi-primary">Salva assegnazioni</button></div></form></template>
<template data-mi-panel="room-heading"><tr class="mi-room-type-heading"><th colspan="3">{{title}}</th></tr></template>
<template data-mi-panel="room-vacancy"><tr class="mi-room-vacancy"><td colspan="3">{{vacancy}}</td></tr></template>
<template data-mi-panel="room-member"><tr class="mi-room-member mi-room-band-{{band}}" data-room-key="{{room}}"><td data-room-preview>{{preview}}</td><td><select data-room-person="{{id}}" data-room-type="{{type}}" data-initial="{{number}}" aria-label="Numero {{title}} per {{name}}"><option value="">—</option></select></td><td>{{name}}</td></tr></template>
<template data-mi-panel="room-number"><option value="{{number}}">{{number}}</option></template>
<template data-mi-panel="personal-summary"><section class="mi-person-economic" aria-label="Importi personali"></section></template>
<template data-mi-panel="personal-unavailable"><p>Importi individuali non disponibili.</p></template>
<template data-mi-panel="personal-amounts"><dl><div><dt>Quota</dt><dd>{{total}}</dd></div><div><dt>Versato</dt><dd>{{paid}}</dd></div><div><dt>{{label}}</dt><dd>{{amount}}</dd></div></dl></template>
<template data-mi-panel="change-preview"><h4>Anteprima del cambio</h4><ul></ul><div class="mi-room-assignment-table" tabindex="0" role="region" aria-label="Variazione importi"><table><thead><tr><th>Iscrizione</th><th>Dovuto prima</th><th>Dovuto dopo</th><th>Differenza</th><th>Versato</th><th>Residuo totale</th><th>Da restituire</th></tr></thead><tbody></tbody></table></div><p>Il residuo totale comprende anche il saldo successivo: non indica la sola caparra da versare ora. La conferma aggiorna sistemazione, camera e dovuto insieme. Non registra pagamenti né rimborsi. Se la caparra è percentuale viene ricalcolata sulle quote individuali; se è fissa resta invariata, entro la nuova quota.</p></template>
<template data-mi-panel="change-person"><li>{{name}} · {{code}}: {{from}} → {{to}}; {{before}} → <strong>{{after}}</strong></li></template>
<template data-mi-panel="change-order"><tr><th scope="row">{{code}}</th><td>{{before}}</td><td>{{after}}</td><td>{{delta}}</td><td>{{paid}}</td><td>{{due}}</td><td>{{refund}}</td></tr></template>
