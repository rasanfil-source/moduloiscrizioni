<?php
// Eseguire solo da CLI dopo il bootstrap di WordPress nel database di prova isolato.
if ( PHP_SAPI !== 'cli' || ! defined( 'ABSPATH' ) || wp_get_environment_type() !== 'local'
	|| 'mi_preview136' !== DB_NAME || '127.0.0.1:33536' !== DB_HOST || ! WP_HTTP_BLOCK_EXTERNAL || ! DISABLE_WP_CRON ) exit( 1 );

function mi_check_startup( $ok, $label ) {
	if ( ! $ok ) throw new RuntimeException( $label );
}

$all = wp_load_alloptions();
mi_check_startup( isset( $all['mi_db_version'], $all['mi_db_schema_revision'] ) && MI_VERSION === $all['mi_db_version'], 'autoload' );
$default = add_query_arg( 'mi_portal', '1', home_url( '/' ) );
$key = 'mi_portal_page_cache';
$searches = 0;
add_action( 'pre_get_posts', function ( $query ) use ( &$searches ) {
	if ( '[' . MI_Portal::SHORTCODE === $query->get( 's' ) ) ++$searches;
} );
delete_option( $key );
mi_check_startup( MI_Portal::url() === $default && MI_Portal::url() === $default && 1 === $searches, 'miss' );
foreach ( array( array( 'miss' => time() - DAY_IN_SECONDS ), array( 'id' => array() ), array( 'miss' => time() + DAY_IN_SECONDS ) ) as $bad ) {
	update_option( $key, $bad );
	$before = $searches;
	mi_check_startup( MI_Portal::url() === $default && $searches === $before + 1, 'scadenza o corruzione' );
}
$id = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Prova startup', 'post_content' => '[mi_portale_gestione]' ) );
mi_check_startup( $id > 0, 'creazione' );
try {
	$before = $searches;
	mi_check_startup( MI_Portal::url() === get_permalink( $id ) && MI_Portal::url() === get_permalink( $id ) && $searches === $before + 1, 'pagina' );
	wp_trash_post( $id );
	mi_check_startup( MI_Portal::url() === $default, 'cestino' );
	wp_untrash_post( $id );
	wp_publish_post( $id );
	mi_check_startup( MI_Portal::url() === get_permalink( $id ), 'ripristino' );
	wp_update_post( array( 'ID' => $id, 'post_content' => 'altro' ) );
	update_option( $key, array( 'id' => $id ) );
	mi_check_startup( MI_Portal::url() === $default, 'shortcode rimosso' );
} finally {
	wp_delete_post( $id, true );
}
mi_check_startup( false === get_option( $key ), 'eliminazione' );
$group_reads = 0;
add_action( 'pre_get_posts', function ( $query ) use ( &$group_reads ) {
	if ( MI_Event_Post_Type::GROUP_TYPE === $query->get( 'post_type' ) ) ++$group_reads;
} );
$groups = MI_Portal_PWA::allowed_groups();
mi_check_startup( $groups && $groups === MI_Portal_PWA::allowed_groups() && $group_reads <= 1, 'gruppi' );
$user = get_current_user_id();
wp_set_current_user( 0 );
mi_check_startup( ! MI_Portal_PWA::allowed_groups(), 'anonimo' );
wp_set_current_user( $user );
mi_check_startup( $groups === MI_Portal_PWA::allowed_groups(), 'ritorno operatore' );
$reads = 0;
add_filter( 'pre_option_mi_schema_upgrade_failed', function () use ( &$reads ) {
	++$reads;
	return true;
} );
MI_Activator::maybe_upgrade();
mi_check_startup( 0 === $reads, 'avviso differito' );
ob_start();
MI_Activator::schema_notice();
mi_check_startup( 1 === $reads && false !== strpos( ob_get_clean(), 'notice-error' ), 'avviso amministratore' );
echo "OK avvio portale\n";
