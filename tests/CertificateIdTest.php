<?php
/**
 * Identifiant d'un certificat (REQ-1.3).
 *
 * @package Peerdby
 */

use Peerdby\WordPress\Certificate_Id;

/**
 * Extraction et forme de l'identifiant.
 */
final class CertificateIdTest extends Peerdby_Test_Case {

	/**
	 * Saisies admises et identifiant extrait.
	 *
	 * @return array<string, array{0: string, 1: string|null}>
	 */
	public function inputs(): array {
		return array(
			'identifiant seul'        => array( 'CERT-2026-abcdef123456', 'CERT-2026-abcdef123456' ),
			'blancs autour'           => array( "  CERT-2026-abcdef123456\n", 'CERT-2026-abcdef123456' ),
			'lien de vérification'    => array( 'https://www.peerdby.com/app/verify/CERT-2026-abcdef123456', 'CERT-2026-abcdef123456' ),
			'majuscules ramenées'     => array( 'cert-2026-ABCDEF123456', 'CERT-2026-abcdef123456' ),
			'trop court'              => array( 'CERT-2026-abc', null ),
			'trop long'               => array( 'CERT-2026-abcdef1234567', null ),
			'année sur trois'         => array( 'CERT-202-abcdef123456', null ),
			'deux identifiants'       => array( 'CERT-2026-abcdef123456 CERT-2026-111111222222', null ),
			'même identifiant répété' => array( 'CERT-2026-abcdef123456 / CERT-2026-abcdef123456', 'CERT-2026-abcdef123456' ),
			'vide'                    => array( '', null ),
			'autre chose'             => array( 'https://example.org/article', null ),
		);
	}

	/**
	 * @dataProvider inputs
	 *
	 * @param string      $input    Saisie.
	 * @param string|null $expected Identifiant attendu.
	 */
	public function test_parse( string $input, ?string $expected ): void {
		$this->assertSame( $expected, Certificate_Id::parse( $input ) );
	}

	public function test_only_the_canonical_form_is_valid(): void {
		$this->assertTrue( Certificate_Id::is_valid( 'CERT-2026-abcdef123456' ) );
		$this->assertFalse( Certificate_Id::is_valid( 'CERT-2026-ABCDEF123456' ) );
		$this->assertFalse( Certificate_Id::is_valid( ' CERT-2026-abcdef123456' ) );
	}
}
