<?php
/**
 * Atomic storage helpers for Pollido guards.
 *
 * @package Pollido
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stores rate-limit counters, one-time claims and short-lived evaluation
 * results in a custom database table.
 */
class Pollido_Storage {

	const VERSION        = '1.1.0';
	const VERSION_OPTION = 'pollido_storage_version';

	/**
	 * Returns the custom table name.
	 *
	 * @return string
	 */
	public static function table_name(): string {
		global $wpdb;

		$prefix = preg_replace( '/[^a-zA-Z0-9_]/', '', (string) $wpdb->prefix );

		return $prefix . 'pollido_guards';
	}

	/**
	 * Installs or upgrades the custom table.
	 *
	 * @return void
	 */
	public static function install(): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table           = self::table_name();
		$charset_collate = $wpdb->get_charset_collate();
		$sql             = "CREATE TABLE {$table} (
			guard_key varchar(191) NOT NULL,
			guard_type varchar(20) NOT NULL DEFAULT 'rate',
			counter bigint(20) unsigned NOT NULL DEFAULT 0,
			payload longtext NULL,
			expires_at datetime NOT NULL,
			PRIMARY KEY  (guard_key),
			KEY expires_at (expires_at)
		) {$charset_collate};";

		dbDelta( $sql );

		$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
		if ( $exists === $table ) {
			update_option( self::VERSION_OPTION, self::VERSION, false );
		}
	}

	/**
	 * Installs the table when the stored schema version is missing or old.
	 *
	 * @return void
	 */
	public static function maybe_install(): void {
		if ( self::VERSION === get_option( self::VERSION_OPTION, '' ) ) {
			return;
		}

		self::install();
	}

	/**
	 * Removes the custom table.
	 *
	 * @return void
	 */
	public static function drop_table(): void {
		global $wpdb;

		$table = self::table_name();
		$wpdb->query( "DROP TABLE IF EXISTS {$table}" );
		delete_option( self::VERSION_OPTION );
	}

	/**
	 * Atomically increments and checks a fixed-window rate-limit counter.
	 *
	 * @param string $key    Logical bucket key.
	 * @param int    $limit  Maximum allowed requests.
	 * @param int    $window Window length in seconds.
	 * @return bool
	 */
	public static function rate_limit( string $key, int $limit, int $window ): bool {
		global $wpdb;

		$limit  = max( 1, (int) $limit );
		$window = max( 1, (int) $window );
		$hash   = hash( 'sha256', (string) $key );
		$table  = self::table_name();
		$now    = gmdate( 'Y-m-d H:i:s' );
		$expiry = gmdate( 'Y-m-d H:i:s', time() + $window );

		$inserted = $wpdb->query(
			$wpdb->prepare(
				"INSERT IGNORE INTO {$table} (guard_key, guard_type, counter, expires_at) VALUES (%s, 'rate', 0, %s)",
				$hash,
				$expiry
			)
		);

		if ( false === $inserted ) {
			return false;
		}

		$updated = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table}
				SET counter = CASE WHEN expires_at <= %s THEN 1 ELSE counter + 1 END,
					expires_at = CASE WHEN expires_at <= %s THEN %s ELSE expires_at END
				WHERE guard_key = %s AND (expires_at <= %s OR counter < %d)",
				$now,
				$now,
				$expiry,
				$hash,
				$now,
				$limit
			)
		);

		if ( false === $updated ) {
			return false;
		}

		self::maybe_cleanup();

		return 1 === (int) $updated;
	}

	/**
	 * Atomically claims a one-time key.
	 *
	 * @param string $key        Logical claim key.
	 * @param int    $ttl        Lifetime in seconds.
	 * @param string $guard_type Guard type for diagnostics.
	 * @return bool
	 */
	public static function claim( string $key, int $ttl, string $guard_type = 'claim' ): bool {
		global $wpdb;

		$hash   = hash( 'sha256', (string) $key );
		$table  = self::table_name();
		$now    = gmdate( 'Y-m-d H:i:s' );
		$expiry = gmdate( 'Y-m-d H:i:s', time() + max( 1, (int) $ttl ) );

		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$table} WHERE guard_key = %s AND expires_at <= %s",
				$hash,
				$now
			)
		);

		$inserted = $wpdb->query(
			$wpdb->prepare(
				"INSERT IGNORE INTO {$table} (guard_key, guard_type, counter, expires_at) VALUES (%s, %s, 1, %s)",
				$hash,
				$guard_type,
				$expiry
			)
		);

		if ( false === $inserted ) {
			return false;
		}

		self::maybe_cleanup();

		return 1 === (int) $inserted;
	}

	/**
	 * Returns one unexpired storage record.
	 *
	 * @param string $key Logical record key.
	 * @return array<string, mixed>|null
	 */
	public static function get_record( string $key ) {
		global $wpdb;

		$hash  = hash( 'sha256', (string) $key );
		$table = self::table_name();
		$now   = gmdate( 'Y-m-d H:i:s' );

		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT guard_key, guard_type, counter, payload, expires_at FROM {$table} WHERE guard_key = %s AND expires_at > %s",
				$hash,
				$now
			),
			ARRAY_A
		);

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Stores a payload on an existing claim.
	 *
	 * @param string $key     Logical record key.
	 * @param string $payload JSON payload.
	 * @param int    $ttl     Lifetime in seconds.
	 * @return bool
	 */
	public static function save_payload( string $key, $payload, int $ttl ): bool {
		global $wpdb;

		$hash   = hash( 'sha256', (string) $key );
		$table  = self::table_name();
		$expiry = gmdate( 'Y-m-d H:i:s', time() + max( 1, (int) $ttl ) );

		$updated = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table} SET payload = %s, expires_at = %s WHERE guard_key = %s",
				(string) $payload,
				$expiry,
				$hash
			)
		);

		return false !== $updated && 1 === (int) $updated;
	}

	/**
	 * Releases a claimed key.
	 *
	 * @param string $key Logical record key.
	 * @return void
	 */
	public static function release( string $key ): void {
		global $wpdb;

		$hash  = hash( 'sha256', (string) $key );
		$table = self::table_name();

		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$table} WHERE guard_key = %s",
				$hash
			)
		);
	}

	/**
	 * Deletes expired guard rows occasionally.
	 *
	 * @return void
	 */
	private static function maybe_cleanup(): void {
		global $wpdb;

		if ( 1 !== wp_rand( 1, 100 ) ) {
			return;
		}

		$table = self::table_name();
		$now   = gmdate( 'Y-m-d H:i:s' );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE expires_at <= %s", $now ) );
	}
}
