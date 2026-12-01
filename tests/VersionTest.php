<?php
/**
 * Une seule version du plugin (D-3).
 *
 * @package Peerdby
 */

/**
 * La version annoncée à Peerdby est celle de l'archive installée.
 */
final class VersionTest extends Peerdby_Test_Case {

	public function test_header_constant_and_stable_tag_agree(): void {
		$root   = dirname( __DIR__ );
		$plugin = get_file_data( $root . '/peerdby.php', array( 'version' => 'Version' ) );
		$readme = get_file_data( $root . '/readme.txt', array( 'stable' => 'Stable tag' ) );

		$this->assertSame( PEERDBY_PLUGIN_VERSION, $plugin['version'], 'en-tête de peerdby.php' );
		$this->assertSame( PEERDBY_PLUGIN_VERSION, $readme['stable'], 'Stable tag du readme.txt' );
	}
}
