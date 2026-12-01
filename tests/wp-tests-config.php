<?php
/**
 * Configuration de la suite de tests de WordPress, dans le conteneur `wordpress` (cœur dans
 * /usr/src/wordpress) et sa base MariaDB jetable (voir le Makefile).
 *
 * @package Peerdby
 */

define( 'ABSPATH', '/usr/src/wordpress/' );

define( 'WP_DEFAULT_THEME', 'twentytwentyfive' );
define( 'WP_DEBUG', true );

define( 'DB_NAME', 'wptests' );
define( 'DB_USER', 'root' );
define( 'DB_PASSWORD', (string) getenv( 'WP_TESTS_DB_PASSWORD' ) );
define( 'DB_HOST', (string) getenv( 'WP_TESTS_DB_HOST' ) );
define( 'DB_CHARSET', 'utf8mb4' );
define( 'DB_COLLATE', '' );

$table_prefix = 'wptests_'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

define( 'WP_TESTS_DOMAIN', 'example.org' );
define( 'WP_TESTS_EMAIL', 'admin@example.org' );
define( 'WP_TESTS_TITLE', 'Essai Peerdby' );
define( 'WP_PHP_BINARY', 'php' );
define( 'WPLANG', '' );
