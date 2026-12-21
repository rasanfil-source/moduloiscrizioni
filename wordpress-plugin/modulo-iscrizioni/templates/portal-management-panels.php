<?php defined( 'ABSPATH' ) || exit; ?>
<template data-mi-panel="draft-confirm">
	<dialog class="mi-management-confirm" data-mi-portal-scope="reserved">
		<form method="dialog" novalidate><h2>Modifiche non salvate</h2><p>Vuoi salvare le modifiche prima di proseguire?</p><button value="stay" autofocus>Continua a modificare</button> <button value="discard">Annulla modifiche</button> <button value="save">Salva</button></form>
	</dialog>
</template>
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
<template data-mi-panel="common-shares"><fieldset data-common-shares>
<legend>Ripartizione dei servizi comuni</legend>
<p>Proposta in parti uguali. Modifica gli importi e conferma nuovamente.</p>
</fieldset></template>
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
<template data-mi-panel="sort-menu"><details class="mi-registration-sort" data-order-menu><summary>Ordina <span aria-hidden="true">▾</span></summary><div class="mi-registration-sort-options"></div></details></template>
<template data-mi-panel="sort-choice"><button type="button" data-order-choice="{{key}}" aria-pressed="false"><span>{{label}}</span><small>{{hint}}</small></button></template>
<template data-mi-panel="sort-column"><button type="button" data-sort-column="{{key}}">{{label}} <span aria-hidden="true">{{arrow}}</span></button></template>
<template data-mi-panel="archive-search"><div class="mi-management-grid"><label>Cerca persona<input type="search" data-all-query placeholder="Nome, cognome, email, cellulare o codice iscrizione"></label><label>Stato iscrizione<select data-all-status><option value="">Tutti gli stati</option><option value="CONFIRMED">Confermate</option><option value="PENDING_PAYMENT">Da pagare</option><option value="TRAVEL_PENDING">Prenotazioni in attesa di un passaggio</option><option value="WAITLISTED">Lista d’attesa</option><option value="WAITLIST_OFFERED">Posto proposto</option><option value="CANCELLED">Annullate</option><option value="EXPIRED">Scadute</option></select></label><label data-all-closed-label><input type="checkbox" data-all-closed> Includi annullate e scadute</label></div><div data-all-results></div><button type="button" data-all-more hidden>Mostra altre 30</button></template>
<template data-mi-panel="archive-person"><article class="mi-all-person mi-all-person--openable" data-open="{{code}}" data-open-event="{{event}}" data-person-focus="{{number}}" tabindex="0" aria-label="Apri la scheda di {{name}} per {{title}}"><div><strong class="mi-participant-open-label">{{name}} <span class="mi-participant-chevron" aria-hidden="true">›</span></strong><p>{{title}}</p><small>Iscrizione del {{date}}{{status}}</small></div></article></template>
<template data-mi-panel="participant-list"><table class="mi-participant-table"><thead><tr><th class="mi-progressive-number">N.</th><th class="mi-participant-room-code">Stanza</th><th class="mi-participant-name">Partecipante</th><th class="mi-participant-contacts-cell">Contatti</th><th class="mi-participant-missing">Dati mancanti</th></tr></thead><tbody></tbody></table></template>
<template data-mi-panel="participant-row"><tr class="mi-participant-row" data-open="{{code}}" data-person-focus="{{number}}" tabindex="0" aria-label="Apri la scheda di {{name}}"><td class="mi-progressive-number">{{ordinal}}</td><td class="mi-participant-room-code">{{room}}</td><td class="mi-participant-name"><span class="mi-participant-open-label">{{name}} <span class="mi-participant-chevron" aria-hidden="true">›</span></span></td><td class="mi-participant-contacts-cell"><div class="mi-participant-contacts">{{contacts}}</div></td><td class="mi-participant-missing">{{missing}}</td></tr></template>
<template data-mi-panel="contact-email"><a class="mi-contact-icon" href="mailto:{{address}}" title="Scrivi a {{label}}" aria-label="Scrivi a {{label}}"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3.5 5.5h17v13h-17zM4 6l8 6 8-6"/></svg></a></template>
<template data-mi-panel="contact-phone"><a class="mi-contact-icon" href="tel:{{address}}" title="Chiama {{label}}" aria-label="Chiama {{label}}"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 3.5 4.7 5.8c-.7.7-.9 1.8-.5 2.7 2.1 5 5.9 8.8 10.9 10.9.9.4 2 .2 2.7-.5l2.3-2.3-3.5-3.5-2.2 1.5c-1.5-.8-2.8-2.1-3.6-3.6l1.5-2.2z"/></svg></a></template>
<template data-mi-panel="list-more"><button data-more>Mostra altre 30</button></template>
<template data-mi-panel="list-empty"><p class="mi-list-empty">Nessun risultato. Modifica la ricerca o i filtri.</p></template>
<template data-mi-panel="print-list"><h2>{{title}}</h2><p>{{count}} {{unit}} · {{filters}}</p><table><thead><tr></tr></thead><tbody></tbody></table></template>
<template data-mi-panel="print-compact"><style>@media print{@page{size:A4 landscape;margin:10mm}}</style><table><thead><tr><th colspan="{{columns}}" style="height:{{height}}pt">{{title}}</th></tr></thead><tbody></tbody></table></template>
<template data-mi-panel="event-summary">
	<section class="mi-management-summary" aria-label="Riepilogo evento"><h3>Riepilogo</h3><div class="mi-management-summary-cards"></div></section><p data-new-registration><a class="mi-primary mi-new-registration" href="#" target="_blank" rel="noopener">Inserisci nuova iscrizione</a></p><label>Cerca nome o codice <input type="search" data-query></label><button data-clear-query>Cancella ricerca</button><div data-list></div>
</template>
<template data-mi-panel="summary-card">
	<article class="mi-summary-card"><span></span><strong></strong><small></small></article>
</template>
<template data-mi-panel="room-stock"><h4>Disponibilità complessive</h4><table><thead><tr><th>Tipologia</th><th>Camere prenotate</th><th>Posti totali</th><th>Impegnati</th><th>Letti liberi</th><th>Da assegnare</th></tr></thead><tbody></tbody></table><h4>Configurazione delle camere doppie</h4><table><thead><tr><th>Configurazione</th><th>Persone richiedenti</th><th>Camere necessarie</th><th>Camere in inventario</th></tr></thead><tbody></tbody></table></template>
<template data-mi-panel="room-preferences"><div class="mi-portal-notice" role="status"><strong>Disponibilità da dichiarare</strong><p>Le camere prenotate non sono ancora state indicate. Il riepilogo mostra le sole preferenze raccolte finora.</p></div><h4>Preferenze raccolte</h4><table><thead><tr><th>Tipologia</th><th>Preferenze raccolte</th><th>Da assegnare</th></tr></thead><tbody></tbody></table><h4>Preferenze camere doppie</h4><table><thead><tr><th>Configurazione</th><th>Persone richiedenti</th><th>Camere stimate</th></tr></thead><tbody></tbody></table></template>
<template data-mi-panel="room-planner"><section class="mi-room-planner" data-room-planner><section class="mi-room-overview"></section><h3>Assegnazione camere</h3><div class="mi-room-filters"><label><select data-room-type aria-label="Tipo di sistemazione"><option value="">Tutte le sistemazioni</option></select></label><label><select data-room-assignment-filter aria-label="Stato assegnazione camere"><option value="all">Tutti gli stati</option><option value="assigned">Assegnate</option><option value="unassigned">Da assegnare</option><option value="partial">Da riempire</option><option value="partial_unassigned">Da riempire e da assegnare</option></select></label></div><div data-room-assignments></div></section></template>
<template data-mi-panel="room-editor"><details class="mi-inventory-edit"><summary>Modifica camere prenotate</summary><button type="button" data-stock-save>Verifica disponibilità</button></details></template>
<template data-mi-panel="room-quantity"><label><input type="number" min="0" max="10000" required inputmode="numeric"></label></template>
<template data-mi-panel="room-bookable"><h4>Posti prenotabili per tipologia</h4><ul></ul><p>Le due configurazioni delle doppie sono alternative. Per i gruppi servono posti nella stessa camera.</p></template>
<template data-mi-panel="room-warnings"><div class="mi-portal-notice mi-portal-error" role="alert"><strong>Situazioni da risolvere</strong><ul></ul><p><strong>Persone eccedenti da verificare:</strong></p><p><strong>Camere matrimoniali con un solo occupante (camera ancora impegnata):</strong></p></div></template>
<template data-mi-panel="room-reconfigure"><details class="mi-room-reconfigure"><summary>Configurazione camere doppie vuote</summary><ul></ul></details></template>
<template data-mi-panel="room-double"><li><span></span> <select><option value="">Da definire</option><option value="DM">Matrimoniale</option><option value="DS">Letti separati</option></select> <button type="button" class="mi-secondary">Salva</button></li></template>
