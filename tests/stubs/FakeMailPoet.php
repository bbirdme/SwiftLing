<?php
/**
 * MailPoet without the plugin, for the tests of its class.
 *
 * @package SwiftLing
 */

namespace SwiftLing\Tests;

use SwiftLing\Forms\MailPoet;

require_once __DIR__ . '/mailpoet.php';

/**
 * MailPoet, without the plugin: active, with its table of forms, and everything else of the real class.
 */
class FakeMailPoet extends MailPoet {
	/**
	 * Whether the plugin counts as active.
	 */
	public function isActive(): bool {
		return true;
	}

	/**
	 * Creates the plugin's tables of forms, lists and custom fields with the columns SwiftLing reads, anew
	 * for each test, with a form, lists of every kind and fields with and without choices.
	 *
	 * @param array $body     The blocks of the form.
	 * @param array $settings Its settings.
	 */
	public static function install( array $body, array $settings ): void {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The tests' copy of the plugin's table.
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}mailpoet_forms" );
		$wpdb->query( "CREATE TABLE {$wpdb->prefix}mailpoet_forms ( id int(11) NOT NULL AUTO_INCREMENT, name varchar(90), body longtext, settings longtext, deleted_at datetime NULL, PRIMARY KEY (id) )" );
		$wpdb->insert(
			$wpdb->prefix . 'mailpoet_forms',
			array(
				'name'     => 'Vrt',
				'body'     => serialize( $body ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- As the plugin stores it.
				'settings' => serialize( $settings ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- As above.
			)
		);
		$wpdb->insert(
			$wpdb->prefix . 'mailpoet_forms',
			array(
				'name'       => 'U smeću',
				'body'       => serialize( $body ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- As above.
				'settings'   => serialize( $settings ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- As above.
				'deleted_at' => '2026-10-01 10:00:00',
			)
		);
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}mailpoet_segments" );
		$wpdb->query( "CREATE TABLE {$wpdb->prefix}mailpoet_segments ( id int(11) NOT NULL AUTO_INCREMENT, name varchar(90), type varchar(90), description varchar(250), public_description varchar(250), deleted_at datetime NULL, PRIMARY KEY (id) )" );
		foreach ( array(
			array( 'Korisnici WordPressa', 'wp_users', 'Svi korisnici.', '', null ),
			array( 'Vrtni savjeti', 'default', 'Za urednike: lista iz 2024.', 'Jednom mjesečno.', null ),
			array( 'Sajam biljaka', 'default', '', '', null ),
			array( 'Stara lista', 'default', '', 'Više se ne šalje.', '2026-10-01 10:00:00' ),
		) as $row ) {
			$wpdb->insert(
				$wpdb->prefix . 'mailpoet_segments',
				array_combine( array( 'name', 'type', 'description', 'public_description', 'deleted_at' ), $row )
			);
		}
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}mailpoet_settings" );
		$wpdb->query( "CREATE TABLE {$wpdb->prefix}mailpoet_settings ( id int(11) NOT NULL AUTO_INCREMENT, name varchar(50), value longtext, PRIMARY KEY (id) )" );
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}mailpoet_newsletters" );
		$wpdb->query( "CREATE TABLE {$wpdb->prefix}mailpoet_newsletters ( id int(11) NOT NULL AUTO_INCREMENT, type varchar(150), subject varchar(250), body longtext, deleted_at datetime NULL, PRIMARY KEY (id) )" );
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}mailpoet_custom_fields" );
		$wpdb->query( "CREATE TABLE {$wpdb->prefix}mailpoet_custom_fields ( id int(11) NOT NULL AUTO_INCREMENT, name varchar(90), type varchar(90), params longtext, PRIMARY KEY (id) )" );
		foreach ( array(
			array(
				'Interes',
				'select',
				array(
					'label'  => 'Što uzgajate?',
					'values' => array( array( 'value' => 'Ruže' ), array( 'value' => 'Povrće & začini' ) ),
				),
			),
			array(
				'Vrt',
				'radio',
				array(
					'label'  => 'Veličina vrta',
					'values' => array( array( 'value' => 'Mali' ), array( 'value' => 'Veliki' ) ),
				),
			),
			array(
				'Ponude',
				'checkbox',
				array(
					'label'  => 'Ponude',
					'values' => array( array( 'value' => 'Šaljite mi ponude sjemena' ) ),
				),
			),
			array( 'Grad', 'text', array( 'required' => '' ) ),
		) as $row ) {
			$wpdb->insert(
				$wpdb->prefix . 'mailpoet_custom_fields',
				array(
					'name'   => $row[0],
					'type'   => $row[1],
					'params' => serialize( $row[2] ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- As the plugin stores it.
				)
			);
		}
		// phpcs:enable
	}
}
