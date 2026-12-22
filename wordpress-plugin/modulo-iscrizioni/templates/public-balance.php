

<!-- ═════════════════════════════════ STRUTTURA DELLA PAGINA ════════════════════════════════ -->
<div class="page">
  <header class="balance-header"><span class="balance-eyebrow"><?php echo esc_html( $config['siteName'] ?? 'Segreteria' ); ?></span><h1>Servizi e saldo</h1><p><?php echo esc_html( $config['eventTitle'] ); ?></p></header>

  <!-- Indicatore dei tre passaggi -->
  <nav id="stepper" class="stepper" aria-label="Stato procedura">
    <div class="step is-active" data-step="1">
      <div class="step-dot" aria-hidden="true">1</div>
      <div class="step-label">
        <div class="step-title">Trova la tua prenotazione</div>
        <div class="step-desc">Inserisci cognome</div>
      </div>
    </div>
    <div class="step-sep" aria-hidden="true"></div>
    <div class="step" data-step="2">
      <div class="step-dot" aria-hidden="true">2</div>
      <div class="step-label">
        <div class="step-title">Controlla i servizi</div>
        <div class="step-desc">Trasferimenti e altre voci</div>
      </div>
    </div>
    <div class="step-sep" aria-hidden="true"></div>
    <div class="step" data-step="3">
      <div class="step-dot" aria-hidden="true">3</div>
      <div class="step-label">
        <div class="step-title">Conferma il riepilogo</div>
        <div class="step-desc">Importi e pagamento</div>
      </div>
    </div>
  </nav>

  <div class="layout">

    <!-- COLONNA SINISTRA -->
    <div>
      <div id="personsContainer"></div>

      <button id="btnAddPerson" type="button">+ Aggiungi un'altra persona</button>

      <div id="calcBtnContainer">
        <button class="primary" id="calcBtn" type="button" style="display:none;">Conferma le tue scelte</button>
        <div id="recalcBanner" class="recalc-banner" role="status" aria-live="polite" aria-atomic="true">
          <span class="recalc-icon" aria-hidden="true">⚠️</span>
          <span class="recalc-text">Aggiorna importo per ricalcolare il totale e salvare le modifiche.</span>
        </div>
      </div>
    </div>

    <!-- COLONNA DESTRA -->
    <aside>

      <!-- Scorciatoia di calcolo per schermi ampi -->
      <div id="desktopCalcShortcut">
        <button class="primary" id="calcBtnDesktop" type="button">Conferma le tue scelte</button>
        <div id="resetLink" style="display:none;">
          Vuoi ricominciare?
          <a href="#" id="btnResetAll"
             onclick="event.preventDefault(); resetAll();">Reimposta tutto</a>
        </div>
      </div>

      <!-- Stato prenotazione -->
      <div id="bookingStatus" role="status" aria-live="polite"></div>

      <h2 class="mi-summary-heading">Riepilogo</h2>

      <div id="summaryBox" aria-live="polite">Inserisci cognome per iniziare</div>

      <section id="financialSummary" class="financial-summary" aria-live="polite" hidden>
        <h3>Situazione dei pagamenti</h3>
        <div class="financial-row"><span>Totale iscrizione</span><strong id="totOpzioni">—</strong></div>
        <div class="financial-row"><span>Già versato</span><strong id="versatoEffettivo">—</strong></div>
        <div class="financial-row" id="rowCaparraDue"><span>Caparra ancora da versare</span><strong id="caparraDaVersare">—</strong></div>
        <div class="financial-row" id="rowSaldo"><span>Saldo da versare</span><strong id="quotaSaldo">—</strong></div>
        <div id="totalBox" class="financial-row financial-row--total">
          <span id="totalBoxLabel">Importo ancora da versare:</span>
          <span id="saldoDaVersare">€ —</span>
        </div>
        <p id="nextDeadlineRow" class="next-deadline" hidden><strong>Prossima scadenza:</strong> <span id="nextDeadlineText"></span></p>
      </section>

      <!-- Dettaglio dei costi, disponibile su richiesta e inizialmente chiuso. -->
      <details id="breakdownBox">
        <summary>Dettaglio dei costi</summary>
        <div class="breakdown-content">
          <div id="costLines"></div>
          <div class="breakdown-row caparra" id="rowCaparra"><span>Caparra versata</span><span id="caparraVersata">—</span></div>
        </div>
      </details>


      <section id="paymentMethodsSection" class="payment-methods" hidden>
        <h3>Come versare</h3>
        <p id="nextPaymentAmount" hidden></p>
        <div id="bankPaymentDetails" hidden>
          <p><strong>Bonifico bancario</strong></p>
          <p>Intestatario: <strong id="paymentHolder"></strong></p>
          <p class="payment-iban-line">IBAN: <strong id="paymentIban"></strong> <button type="button" class="secondary" id="copyPaymentIban">Copia IBAN</button></p>
          <p>Causale: <strong id="paymentReference"></strong> <button type="button" class="secondary" id="copyPaymentReference">Copia causale</button></p>
        </div>
        <div id="cardPaymentDetails" hidden><p><strong>Pagamento con carta</strong></p><p>Nella pagina di pagamento inserisci l’importo da versare.</p><a id="cardPaymentLink" class="secondary" target="_blank" rel="noopener noreferrer">Apri la pagina di pagamento</a></div>
        <p id="paymentContactDetails" hidden>Contanti presso <?php echo esc_html( $config['cashDetails'] ?? $config['cashPlace'] ?? 'la segreteria' ); ?>.</p>
      </section>

      <!-- Indirizzo email per il riepilogo, visibile dopo il caricamento della prenotazione -->
      <div id="emailSection" style="display:none;">
        <label for="emailInput">La tua email</label>
        <input type="email" id="emailInput" placeholder="email@example.invalid"
               autocomplete="email" inputmode="email">
        <div class="mi-balance-email-hint">
          Riceverai il riepilogo e le modalità di pagamento
        </div>
      </div>

      <!-- Stato generale -->
      <div id="globalStatus" class="status" role="status" aria-live="polite" aria-atomic="true"></div>

      <!-- Azioni dopo la conferma: pagamento con carta -->
      <div id="actionSection" style="display:none;">
        <button class="secondary" id="payBtn" type="button" disabled>
          Paga con carta
        </button>
      </div>

    </aside>
  </div>
</div>

<!-- ═══════════════════ SCHEDA DELLA PERSONA ═══════════════════ -->
<template id="personCardTemplate">
  <div class="person-card" data-person-index="">

    <div class="card-header">
      <span class="card-title">Trova la tua prenotazione</span>
      <div class="card-header-actions">
        <button type="button" class="btn-change" title="Modifica dati persona">✎ Cambia</button>
        <button type="button" class="btn-remove" title="Rimuovi persona" aria-label="Rimuovi questa persona">✕</button>
      </div>
    </div>

    <!-- Ricerca: Cognome + Nome (sempre visibili) + Carica -->
    <form onsubmit="return false;" autocomplete="off">
      <div class="input-row">

        <div class="field-col">
          <label class="person-cognome-label">Cognome</label>
          <input type="text" class="person-cognome"
                 placeholder="Es. Rossi, D'Angelo"
                 autocomplete="family-name"
                 autocorrect="off"
                 autocapitalize="words"
                 spellcheck="false"
                 inputmode="text">
          <div class="field-hint">Inserisci per trovare la tua prenotazione</div>
        </div>

        <div class="field-col">
          <label class="person-nome-label">
            Nome
          </label>
          <input type="text" class="person-nome"
                 placeholder="Es. Marco"
                 autocomplete="given-name"
                 autocorrect="off"
                 autocapitalize="words"
                 spellcheck="false"
                 inputmode="text"
                 aria-label="Nome partecipante"
                 enterkeyhint="search">
          <div class="field-hint" aria-hidden="true"> </div>
        </div>

        <div class="field-col">
          <label class="mi-search-spacer" aria-hidden="true">Azioni</label>
          <button type="button" class="primary btn-search-person btn-cerca">🔍 Trova</button>
          <div class="field-hint" aria-hidden="true"> </div>
        </div>

      </div>
    </form>

    <!-- Stato della singola scheda -->
    <div class="status person-status" role="status" aria-live="polite" aria-atomic="true"></div>

    <!-- Sezione dei dati caricati -->
    <div class="loaded-data-section">

      <div class="section-label">Dati prenotazione</div>

      <!-- Riquadro delle opzioni non modificabili -->
      <div class="promemoria-bozza"></div>
      <div class="transfer-heading"><div class="section-label">🚌 Vuoi aggiungere un trasferimento?</div>
      <div class="mi-transfer-note">Seleziona solo i transfer che vuoi aggiungere. Il costo sarà incluso nel saldo.</div></div>
      <div class="transfer-grid"></div>
    </div>
  </div>
</template>

<!-- ═══════════════════ FINESTRA DI PAGAMENTO CON CARTA ═══════════════════ -->
<div class="popup-overlay" id="payPopup"
     role="dialog" aria-modal="true" aria-labelledby="popupTitle" tabindex="-1">
  <div class="popup-box" role="document">
    <h3 id="popupTitle">Completa il pagamento con carta</h3>
    <p class="popup-subtitle">
      Il pagamento prosegue sul sito esterno indicato dall’organizzatore.
    </p>

    <div class="popup-field">
      <span class="popup-field-label">Importo</span>
      <span class="popup-field-value importo" id="popupImporto"></span>
      <button type="button" class="popup-btn-copy" onclick="copyPopupField('popupImporto',this)">📋</button>
    </div>
    <div class="popup-field">
      <span class="popup-field-label">Causale</span>
      <span class="popup-field-value" id="popupCausale"></span>
      <button type="button" class="popup-btn-copy" onclick="copyPopupField('popupCausale',this)">📋</button>
    </div>

    <div class="popup-actions">
      <button type="button" class="popup-btn-confirm" id="popupOpenBtn">Apri pagina pagamento →</button>
      <button type="button" class="popup-btn-dismiss" id="popupCloseBtn">Chiudi</button>
    </div>
    <p class="popup-hint">Il popup resta aperto — passa all'altro tab per incollare i dati.</p>
  </div>
</div>

<!-- ═══════════════════ FINESTRA DI CONFERMA PERSONALIZZATA ═══════════════════ -->
<div class="popup-overlay" id="confirmModal"
     role="dialog" aria-modal="true" aria-labelledby="confirmTitle" tabindex="-1">
  <div class="popup-box" role="document">
    <h3 id="confirmTitle">Conferma prenotazione</h3>
    <div id="confirmBody"></div>
    <div class="popup-actions">
      <button type="button" class="popup-btn-confirm" id="confirmOkBtn">
        Conferma e procedi
      </button>
      <button type="button" class="popup-btn-dismiss" id="confirmCancelBtn">Annulla</button>
    </div>
  </div>
</div>

<!-- ═══════════════════ FINESTRA DI CONFERMA VIA EMAIL O IBAN ═══════════════════ -->
<div class="popup-overlay" id="ibanPopup"
     role="dialog" aria-modal="true" aria-labelledby="ibanTitle" tabindex="-1">
  <div class="popup-box" role="document">
    <h3 id="ibanTitle">✅ Prenotazione aggiornata</h3>
    <p id="ibanIntro">
      Le tue scelte sono state registrate.<br>
      Tra pochi secondi riceverai una email con il riepilogo della prenotazione
      e le istruzioni per il pagamento.
    </p>

    <div id="bankDetails">
      <div class="mi-bank-caption">Coordinate per il bonifico</div>
      <div class="popup-field">
        <span class="popup-field-label">IBAN</span>
        <span class="popup-field-value popup-iban" id="ibanValue">
          <?php echo esc_html( $config['iban'] ); ?>
        </span>
        <button type="button" class="popup-btn-copy" onclick="copyPopupField('ibanValue',this)">📋</button>
      </div>
      <div class="popup-field">
        <span class="popup-field-label">Intestatario</span>
        <span class="popup-field-value"><?php echo esc_html( $config['holder'] ); ?></span>
      </div>
    </div>

    <div class="popup-actions">
      <button type="button" class="popup-btn-dismiss" id="ibanCloseBtn">
        Chiudi
      </button>
    </div>
  </div>
</div>

<!-- ═════════════════════════════════════════ JAVASCRIPT ═══════════════════════════════════════ -->
