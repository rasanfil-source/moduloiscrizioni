<?php
defined( 'ABSPATH' ) || exit;

/** Installation defaults. Event, group and saved email settings take precedence. */
final class MI_Organization {
	const NAME = 'Parrocchia Sant’Eugenio';
	const ADDRESS = 'Viale delle Belle Arti 10, Roma';
	const EMAIL = 'info@parrocchiasanteugenio.it';
	const SECRETARIAT = 'Segreteria parrocchiale S. Eugenio';
	const EVENT_SIGNATURE = 'Segreteria parrocchiale Sant’Eugenio';
	const CASH_PLACE = 'la segreteria parrocchiale (Viale delle Belle Arti, 10, Roma)';

	public static function cash_place() {
		$place = trim( (string) get_option( 'mi_organization_cash_place', '' ) );
		return '' !== $place ? $place : self::CASH_PLACE;
	}
}
