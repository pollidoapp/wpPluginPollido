<?php
/**
 * Removes Pollido plugin data on uninstall.
 *
 * @package Pollido
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/includes/class-pollido-storage.php';

/**
 * Removes options and cookies for the current site.
 *
 * @return void
 */
function pollido_uninstall_current_site() {
	delete_option( 'pollido_settings' );
	delete_option( 'pollido_site_token' );
	delete_option( 'pollido_last_test' );
	Pollido_Storage::drop_table();

	if ( ! headers_sent() ) {
		$cookie_path = defined( 'COOKIEPATH' ) && COOKIEPATH ? COOKIEPATH : '/';
		setcookie(
			'pollido_anonymous_id',
			'',
			time() - 3600,
			$cookie_path,
			defined( 'COOKIE_DOMAIN' ) ? (string) COOKIE_DOMAIN : '',
			is_ssl(),
			true
		);
	}
}

if ( is_multisite() && is_network_admin() ) {
	$pollido_sites = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);

	foreach ( $pollido_sites as $pollido_site_id ) {
		switch_to_blog( (int) $pollido_site_id );
		pollido_uninstall_current_site();
		restore_current_blog();
	}
} else {
	pollido_uninstall_current_site();
}
