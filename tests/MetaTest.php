<?php
/**
 * Droits d'écriture des métadonnées (D-2, REQ-7.3).
 *
 * @package Peerdby
 */

use Peerdby\WordPress\Meta;

/**
 * L'état et le drapeau ne s'écrivent que par le plugin ; l'identifiant, par qui peut modifier la page.
 */
final class MetaTest extends Peerdby_Test_Case {

	public function test_state_and_flag_are_never_editable(): void {
		$post_id = Kit_Fixture::linked_post();
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		foreach ( array( Meta::STATE, Meta::READ_AT, Meta::ALERT ) as $key ) {
			$this->assertFalse( current_user_can( 'edit_post_meta', $post_id, $key ), $key );
			$this->assertFalse( current_user_can( 'add_post_meta', $post_id, $key ), $key );
		}
	}

	public function test_identifier_follows_the_right_to_edit_the_page(): void {
		$author  = (int) self::factory()->user->create( array( 'role' => 'contributor' ) );
		$other   = (int) self::factory()->user->create( array( 'role' => 'contributor' ) );
		$post_id = (int) self::factory()->post->create(
			array(
				'post_author' => $author,
				'post_status' => 'draft',
			)
		);
		wp_set_current_user( $author );
		$this->assertTrue( current_user_can( 'edit_post_meta', $post_id, Meta::CERTIFICATE_ID ) );
		wp_set_current_user( $other );
		$this->assertFalse( current_user_can( 'edit_post_meta', $post_id, Meta::CERTIFICATE_ID ) );
	}

	public function test_identifier_is_sanitized_on_write(): void {
		$post_id = (int) self::factory()->post->create();
		update_post_meta( $post_id, Meta::CERTIFICATE_ID, 'https://www.peerdby.com/app/verify/CERT-2026-abcdef123456' );
		$this->assertSame( 'CERT-2026-abcdef123456', get_post_meta( $post_id, Meta::CERTIFICATE_ID, true ) );
		update_post_meta( $post_id, Meta::CERTIFICATE_ID, '<script>' );
		$this->assertSame( '', get_post_meta( $post_id, Meta::CERTIFICATE_ID, true ) );
	}

	public function test_badge_form_is_a_closed_list(): void {
		$post_id = (int) self::factory()->post->create();
		update_post_meta( $post_id, Meta::BADGE, 'compact' );
		$this->assertSame( 'compact', Meta::badge( $post_id ) );
		update_post_meta( $post_id, Meta::BADGE, 'autre' );
		$this->assertSame( 'card', Meta::badge( $post_id ) );
	}

	public function test_delete_removes_the_meta_and_ignores_an_id_that_names_no_page(): void {
		$post_id = (int) self::factory()->post->create();
		update_post_meta( $post_id, Meta::BADGE, 'compact' );
		Meta::delete( $post_id, Meta::BADGE );
		$this->assertSame( '', get_post_meta( $post_id, Meta::BADGE, true ) );
		Meta::delete( 0, Meta::BADGE );
		Meta::delete( -1, Meta::BADGE );
		$this->assertSame( 'card', Meta::badge( $post_id ) );
	}
}
