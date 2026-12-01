<?php
/**
 * Amorçage des tests : la suite de tests de WordPress (wp-phpunit), le plugin chargé comme extension
 * obligatoire.
 *
 * @package Peerdby
 */

$peerdby_root = dirname( __DIR__ );

putenv( 'WP_PHPUNIT__TESTS_CONFIG=' . __DIR__ . '/wp-tests-config.php' );

require_once $peerdby_root . '/vendor/yoast/phpunit-polyfills/phpunitpolyfills-autoload.php';

$peerdby_tests_dir = getenv( 'WP_PHPUNIT__DIR' );
if ( false === $peerdby_tests_dir || '' === $peerdby_tests_dir ) {
	$peerdby_tests_dir = $peerdby_root . '/vendor/wp-phpunit/wp-phpunit';
}

require_once $peerdby_tests_dir . '/includes/functions.php';

tests_add_filter(
	'muplugins_loaded',
	static function () use ( $peerdby_root ): void {
		require $peerdby_root . '/peerdby.php';
	}
);

require $peerdby_tests_dir . '/includes/bootstrap.php';
require __DIR__ . '/class-kit-fixture.php';
require __DIR__ . '/class-peerdby-test-case.php';
