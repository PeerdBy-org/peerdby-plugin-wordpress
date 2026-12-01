<?php
/**
 * Relecture horaire, origine, désinstallation (D-1, D-3, REQ-7.7).
 *
 * @package Peerdby
 */

use Peerdby\WordPress\Meta;
use Peerdby\WordPress\Origin;
use Peerdby\WordPress\Scheduler;
use Peerdby\WordPress\Settings;

/**
 * Tâche WP-Cron, origine de recette, désinstallation.
 */
final class SchedulerTest extends Peerdby_Test_Case {

	public function test_schedule_and_unschedule(): void {
		Scheduler::unschedule();
		Scheduler::ensure();
		$this->assertNotFalse( wp_next_scheduled( Scheduler::HOOK ) );
		Scheduler::unschedule();
		$this->assertFalse( wp_next_scheduled( Scheduler::HOOK ) );
	}

	public function test_activation_reschedules_only_a_site_with_linked_pages(): void {
		Scheduler::unschedule();
		self::factory()->post->create();
		Scheduler::activate();
		$this->assertFalse( wp_next_scheduled( Scheduler::HOOK ) );

		Kit_Fixture::linked_post();
		Scheduler::unschedule();
		Scheduler::activate();
		$this->assertNotFalse( wp_next_scheduled( Scheduler::HOOK ) );
	}

	public function test_run_reads_linked_pages_never_read(): void {
		$first  = Kit_Fixture::linked_post();
		$second = Kit_Fixture::linked_post();
		Kit_Fixture::respond( 200, Kit_Fixture::kit() );
		Scheduler::run();
		$this->assertCount( 2, Kit_Fixture::$requests );
		$this->assertNotSame( '', get_post_meta( $first, Meta::STATE, true ) );
		$this->assertNotSame( '', get_post_meta( $second, Meta::STATE, true ) );
	}

	/**
	 * Origines de recette.
	 *
	 * @return array<string, array{0: string, 1: string|null}>
	 */
	public function origins(): array {
		return array(
			'https'             => array( 'https://staging.example.org', 'https://staging.example.org' ),
			'barre finale'      => array( 'https://staging.example.org/', 'https://staging.example.org' ),
			'port'              => array( 'https://staging.example.org:8443', 'https://staging.example.org:8443' ),
			'hôte en majuscule' => array( 'https://Staging.Example.org', 'https://staging.example.org' ),
			'http refusé'       => array( 'http://staging.example.org', null ),
			'chemin refusé'     => array( 'https://staging.example.org/app', null ),
			'identifiants'      => array( 'https://user:pass@staging.example.org', null ),
			'requête'           => array( 'https://staging.example.org/?x=1', null ),
			'vide'              => array( '', null ),
		);
	}

	/**
	 * @dataProvider origins
	 *
	 * @param string      $value    Valeur de la constante.
	 * @param string|null $expected Origine retenue.
	 */
	public function test_origin_parsing( string $value, ?string $expected ): void {
		$this->assertSame( $expected, Origin::parse( $value ) );
	}

	public function test_production_by_default(): void {
		$this->assertTrue( Origin::is_production() );
		$this->assertNull( Origin::authorization() );
		$this->assertTrue( Origin::owns( 'https://www.peerdby.com/app/verify/x' ) );
		$this->assertFalse( Origin::owns( 'https://www.peerdby.com.evil.example/x' ) );
		$this->assertSame( 'https://www.peerdby.com/app/editor/' . Kit_Fixture::CERT, Origin::certificate_page( Kit_Fixture::CERT ) );
		$this->assertFalse( has_filter( 'http_request_host_is_external', array( Origin::class, 'filter_host_is_external' ) ) );
	}

	public function test_uninstall_erases_everything(): void {
		$post_id = Kit_Fixture::linked_post();
		Kit_Fixture::read( $post_id );
		update_post_meta( $post_id, Meta::BADGE, 'simple' );
		update_option( Settings::OPTION, array( 'markdown' => '1' ) );
		Scheduler::ensure();

		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', 'peerdby/peerdby.php' );
		}
		require dirname( __DIR__ ) . '/uninstall.php';

		foreach ( array( Meta::CERTIFICATE_ID, Meta::BADGE, Meta::STATE, Meta::READ_AT ) as $key ) {
			$this->assertSame( '', get_post_meta( $post_id, $key, true ), $key );
		}
		$this->assertFalse( get_option( Settings::OPTION ) );
		$this->assertFalse( wp_next_scheduled( Scheduler::HOOK ) );
	}
}
