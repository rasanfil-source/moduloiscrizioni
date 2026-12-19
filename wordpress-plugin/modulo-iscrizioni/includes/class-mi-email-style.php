<?php
defined( 'ABSPATH' ) || exit;

/** Precedenze tra stili già sanitizzati. Nessuna lettura da WordPress. */
final class MI_Email_Style {
	public static function resolve( array $organization, array $group, array $event, array $media, $contact, $group_id ) {
		// Il gestore dell'evento non può cambiare gli indirizzi del gruppo.
		unset( $event['contact_email'], $event['sender_email'] );
		$style = array_merge( $organization, $group, $event );
		$style['contact_email'] = $contact;

		// Un logo del gruppo è visibile automaticamente solo in assenza di scelte esplicite.
		if ( $media['has_group_logo'] ) {
			if ( empty( $event['logo_url'] ) && empty( $group['logo_url'] ) ) {
				$style['logo_url'] = $media['group_logo'];
			}
			if ( ! array_key_exists( 'logo_enabled', $event ) && ! array_key_exists( 'logo_enabled', $group ) ) {
				$style['logo_enabled'] = true;
			}
		}
		if ( empty( $style['logo_enabled'] ) ) $style['logo_url'] = '';

		if ( empty( $event['banner_url'] ) ) {
			if ( $media['event_image'] ) {
				$style['banner_url'] = $media['event_image'];
			} elseif ( empty( $group['banner_url'] ) && $media['group_banner'] ) {
				$style['banner_url'] = $media['group_banner'];
			}
		}
		$has_group = $group || $media['has_group_logo'] || $media['group_banner'];
		$style['source'] = ( $event || $media['event_image'] ) ? 'event' : ( $has_group ? 'group' : 'default' );
		$style['group_id'] = $group_id;
		return $style;
	}
}
