<?php
/**
 * Réglages du site (REQ-1.1).
 *
 * @package Peerdby
 */

use Peerdby\WordPress\Admin\Settings_Page;
use Peerdby\WordPress\Settings;

/**
 * Une liste vide de types de contenu est refusée à l'enregistrement, et seulement là.
 */
final class SettingsTest extends Peerdby_Test_Case {

	public function set_up(): void {
		parent::set_up();
		// Les messages de l'API Settings ne vivent que dans l'administration.
		require_once ABSPATH . 'wp-admin/includes/template.php';
		$GLOBALS['wp_settings_errors'] = array();
	}

	public function tear_down(): void {
		unregister_setting( 'peerdby', Settings::OPTION );
		parent::tear_down();
	}

	/**
	 * Enregistre l'option comme le formulaire, à travers `register_setting`.
	 *
	 * @param array<string, mixed> $value Valeur envoyée.
	 */
	private function submit( array $value ): void {
		Settings_Page::register_setting();
		update_option( Settings::OPTION, $value );
	}

	public function test_an_empty_list_of_content_types_is_refused_with_a_message(): void {
		update_option( Settings::OPTION, array( 'post_types' => array( 'page' ) ) );
		$this->submit( array( 'post_types' => array( '' ) ) );

		$this->assertSame( array( 'page' ), Settings::post_types(), 'le choix précédent reste' );
		$this->assertSame( array( 'peerdby_post_types' ), wp_list_pluck( get_settings_errors( Settings::OPTION ), 'code' ) );
	}

	public function test_the_rest_of_a_refused_submission_is_saved(): void {
		update_option( Settings::OPTION, array( 'post_types' => array( 'post' ) ) );
		$this->submit(
			array(
				'post_types'        => array( '' ),
				'default_positions' => '0',
				'markdown'          => '1',
			)
		);

		$this->assertSame( array( 'post' ), Settings::post_types() );
		$this->assertFalse( Settings::default_positions() );
		$this->assertTrue( Settings::markdown() );
	}

	public function test_a_single_content_type_is_saved_without_a_message(): void {
		// Le champ caché du formulaire envoie toujours une valeur vide en plus des cases cochées.
		$this->submit( array( 'post_types' => array( '', 'page' ) ) );

		$this->assertSame( array( 'page' ), Settings::post_types() );
		$this->assertSame( array(), get_settings_errors( Settings::OPTION ) );
	}

	public function test_a_stored_empty_list_is_read_as_stored(): void {
		// Une liste vide enregistrée avant la 0.1.4, sans passer par le refus.
		update_option( Settings::OPTION, array( 'post_types' => array() ) );

		$this->assertSame( array(), Settings::post_types(), 'la lecture ne change pas le réglage d\'un site' );
	}
}
