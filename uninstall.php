<?php
/**
 * Désinstallation : efface réglages, états et identifiants, sur chaque site d'un multisite (REQ-7.7).
 * La désactivation, elle, n'efface rien.
 *
 * @package Peerdby
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Efface les données du plugin sur le site courant.
 */
function peerdby_uninstall_site(): void {
	$keys = array( '_peerdby_certificate_id', '_peerdby_badge', '_peerdby_state', '_peerdby_read_at', '_peerdby_alert' );
	foreach ( $keys as $key ) {
		delete_post_meta_by_key( $key );
	}
	delete_option( 'peerdby_settings' );
	delete_transient( 'peerdby_backoff_until' );
	wp_clear_scheduled_hook( 'peerdby_refresh' );
}

if ( is_multisite() ) {
	$peerdby_sites = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $peerdby_sites as $peerdby_site_id ) {
		switch_to_blog( (int) $peerdby_site_id );
		peerdby_uninstall_site();
		restore_current_blog();
	}
} else {
	peerdby_uninstall_site();
}
