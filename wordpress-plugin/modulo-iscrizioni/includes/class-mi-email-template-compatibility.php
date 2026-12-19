<?php
defined( 'ABSPATH' ) || exit;

/** Conversioni in lettura, senza accesso ai metadati o scritture sui modelli. */
final class MI_Email_Template_Compatibility {
	public static function remove_standard_reference( $text, $html = false ) {
		$is_standard = static function ( $line ) {
			$line = trim( preg_replace( '/\s+/u', ' ', html_entity_decode( strip_tags( $line ), ENT_QUOTES, 'UTF-8' ) ) );
			return in_array( $line, array(
				'Riferimenti dell’iscrizione: questa email contiene i riferimenti utili per l’iscrizione.',
				'Riferimenti dell’iscrizione: contiene i riferimenti utili per l’iscrizione.',
				'Conserva questa email: contiene i riferimenti utili per la tua iscrizione.',
				'Conserva questa email: contiene i riferimenti utili per l’iscrizione.',
			), true );
		};
		if ( $html ) return preg_replace_callback( '#<p\b[^>]*>.*?</p>#is', static function ( $match ) use ( $is_standard ) { return $is_standard( $match[0] ) ? '' : $match[0]; }, $text );
		return trim( implode( "\n", array_filter( explode( "\n", $text ), static function ( $line ) use ( $is_standard ) { return ! $is_standard( $line ); } ) ) );
	}

	public static function normalize_wording( $text, $html = false ) {
		$replace = static function ( $part ) {
			$part = strtr( $part, array(
				'Ti ricordiamo che per la tua iscrizione' => 'Per l’iscrizione',
				'Se i tuoi programmi sono cambiati, puoi aggiornare la tua partecipazione.' => 'In caso di variazioni è possibile aggiornare la partecipazione.',
				'Conserva questa email:' => 'Riferimenti dell’iscrizione:',
				'i posti disponibili per l’iniziativa stanno per esaurirsi.' => 'I posti disponibili per l’iniziativa stanno per esaurirsi.',
				'chiediamo cortesemente di **annullare la relativa iscrizione**' => 'si chiede cortesemente di **annullare la relativa iscrizione**',
				'Potremo così offrire il posto a chi è in lista d’attesa.' => 'Sarà così possibile offrire il posto a chi è in lista d’attesa.',
			) );
			$part = strtr( $part, array(
				'La tua iscrizione' => 'L’iscrizione',
				'la tua iscrizione' => 'l’iscrizione',
				'la tua richiesta' => 'la richiesta',
				'la tua prenotazione' => 'la prenotazione',
				'alla tua prenotazione' => 'alla prenotazione',
				'la tua partecipazione' => 'la partecipazione',
				'per la tua partecipazione' => 'per la partecipazione',
				'con la tua richiesta' => 'con la richiesta',
				'Qui trovi il riepilogo' => 'Di seguito il riepilogo',
				'per la tua iscrizione' => 'per l’iscrizione',
				'Conserva questa email: contiene' => 'Riferimenti dell’iscrizione: questa email contiene',
				'Per ora non devi pagare né fare altro.' => 'Al momento non sono richiesti pagamenti né altre azioni.',
				'Per ora non devi fare altro.' => 'Al momento non sono richieste altre azioni.',
				'Per ora non devi fare nulla.' => 'Al momento non sono richieste azioni.',
				'riceverai un’altra email' => 'sarà inviata un’altra email',
				'Li abbiamo riservati per te fino a ' => 'Li abbiamo riservati fino alla seguente data: ',
				'Apri il collegamento e scegli' => 'Basta aprire il collegamento e scegliere',
				'Se non rispondi entro il termine' => 'Se non si risponde entro il termine',
				'Non effettuare pagamenti prima di aver accettato.' => 'Il pagamento potrà essere effettuato soltanto dopo l’accettazione.',
				'Accetta o rinuncia entro ' => 'Accettazione o rinuncia entro ',
				'Rispondere alla proposta' => 'Rispondere alla proposta',
				'Scegli chi partecipa oppure attendi due posti insieme entro ' => 'Scelta del partecipante o attesa di due posti insieme entro ',
				'si è liberato 1 dei 2 posti che hai richiesto.' => 'si è liberato 1 dei 2 posti richiesti.',
				'Se vuoi accettare il posto, scegli chi parteciperà.' => 'Per accettare il posto è necessario scegliere chi parteciperà.',
				'Se preferite partecipare insieme, scegli di attendere due posti. Entrambi resterete in lista' => 'Se preferisce partecipare insieme, può attendere due posti. Entrambe le persone resteranno in lista',
				'Accetta 1 posto e scegli chi partecipa' => 'Scegliere chi partecipa (1 posto)',
				'Attendi 2 posti insieme' => 'Attendere due posti insieme',
				'Ti ricordiamo che l’evento si avvicina. Leggi con attenzione le indicazioni aggiornate qui sotto e contatta l’organizzazione se hai domande.' => 'L’evento si avvicina. Si raccomanda di leggere con attenzione le indicazioni aggiornate riportate di seguito. Per chiarimenti è possibile contattare l’organizzazione.',
				'Ti ricordiamo che per l’iscrizione' => 'Per l’iscrizione',
				'Ti chiediamo di effettuare il pagamento' => 'Il pagamento deve essere effettuato',
				'usa il collegamento personale qui sotto' => 'è possibile utilizzare il collegamento personale riportato di seguito',
				'Se i tuoi programmi sono cambiati, puoi aggiornare la partecipazione.' => 'In caso di variazioni è possibile aggiornare la partecipazione.',
				'ti informiamo che ' => 'Le comunichiamo che ',
				'Ti informiamo che ' => 'Le comunichiamo che ',
				'Ti confermiamo che ' => 'Si conferma che ',
				'La segreteria ti contatterà separatamente se sono necessari rimborsi o altri adempimenti.' => 'Se saranno necessari rimborsi o altri adempimenti, seguirà una comunicazione separata della segreteria.',
				'Per maggiori ragguagli, scrivi a' => 'Per maggiori informazioni, scrivere a',
				'Se desideri chiarimenti, puoi contattare la segreteria scrivendo a' => 'Per chiarimenti è possibile contattare la segreteria scrivendo a',
				'Controlla l’importo e la scadenza.' => 'Importo e scadenza del pagamento.',
				'Congratulazioni! Il tuo evento è stato pubblicato.' => 'L’evento è stato pubblicato.',
				'Apri prenotazione' => 'Dettagli della prenotazione',
				'Apri elenco iscritti' => 'Elenco iscritti',
				'Apri l’evento' => 'Pagina dell’evento',
				'Gestisci iscrizioni' => 'Gestione iscrizioni',
				'Contatta l’organizzazione' => 'Da verificare con l’organizzazione',
				'Per domande o variazioni, rispondi direttamente a questa email.' => 'È possibile rispondere direttamente a questa email.',
				'Annulla la tua iscrizione' => 'Annullamento dell’iscrizione',
				'Annulla l’iscrizione di ' => 'Annullare la partecipazione di ',
				'puoi provare la conferma di cancellazione.' => 'è possibile provare la conferma di cancellazione.',
				'Controlla stato e saldo' => 'Stato e saldo',
				'Se il pulsante non funziona, apri:' => 'Se il pulsante non funziona, è possibile utilizzare questo collegamento:',
				'Ciao {{sottoscrittore.nome_completo}},' => 'Buongiorno {{sottoscrittore.nome_completo}}.',
				'Gentile {{sottoscrittore.nome_completo}},' => 'Buongiorno {{sottoscrittore.nome_completo}}.',
				'Ciao {{sottoscrittore.nome}},' => 'Buongiorno {{sottoscrittore.nome_completo}}.',
				'Gentile {{sottoscrittore.nome}},' => 'Buongiorno {{sottoscrittore.nome_completo}}.',
			) );
			return $part;
		};
		if ( ! $html ) return $replace( (string) $text );
		$parts = preg_split( '/(<[^>]*>)/s', (string) $text, -1, PREG_SPLIT_DELIM_CAPTURE );
		foreach ( $parts as $index => $part ) if ( 0 === $index % 2 ) $parts[$index] = $replace( $part );
		return implode( '', $parts );
	}

	public static function upgrade_placeholders( $settings ) {
		foreach ( $settings as $key => $value ) {
			if ( is_string( $value ) ) $settings[ $key ] = str_replace( array( '{{referente.nome_completo}}', '{{iscrivente.nome_completo}}' ), '{{sottoscrittore.nome_completo}}', $value );
		}
		return $settings;
	}
}
