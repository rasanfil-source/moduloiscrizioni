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
