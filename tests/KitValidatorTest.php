<?php
/**
 * Contrôle des réponses de la route publique du kit (D-1).
 *
 * @package Peerdby
 */

use Peerdby\WordPress\Kit_Validator;

/**
 * Une réponse qui ne tient pas est refusée en entier.
 */
final class KitValidatorTest extends Peerdby_Test_Case {

	public function test_a_valid_kit_passes(): void {
		$kit = Kit_Validator::validate( Kit_Fixture::kit(), Kit_Fixture::CERT );
		$this->assertIsArray( $kit );
		$this->assertSame( 'active', $kit['status'] );
		$this->assertSame( 'Dr Marie Dupont', $kit['byline']['expert_name'] );
		$this->assertSame( 'found', $kit['check']['outcome'] );
	}

	public function test_unknown_fields_are_dropped(): void {
		$data          = Kit_Fixture::kit();
		$data['score'] = 87;
		$kit           = Kit_Validator::validate( $data, Kit_Fixture::CERT );
		$this->assertIsArray( $kit );
		$this->assertArrayNotHasKey( 'score', $kit );
	}

	/**
	 * Réponses refusées.
	 *
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public function invalid(): array {
		$verify = 'https://www.peerdby.com/app/verify/' . Kit_Fixture::CERT;
		return array(
			'autre identifiant'             => array( array( 'cert_id' => 'CERT-2026-111111222222' ) ),
			'statut inconnu'                => array( array( 'status' => 'grey_zone' ) ),
			'vérification hors origine'     => array( array( 'verify_url' => 'https://evil.example/app/verify/x' ) ),
			'vérification en clair'         => array( array( 'verify_url' => 'http://www.peerdby.com/app/verify/x' ) ),
			'issue inconnue'                => array( array( 'check' => array( 'outcome' => 'grey_zone' ) ) ),
			'date invalide'                 => array( array( 'check' => array( 'checked_at' => 'hier' ) ) ),
			'raison inconnue'               => array( array( 'reason' => 'expert_anonymized' ) ),
			'adresse inconnue'              => array( array( 'address' => 'maybe' ) ),
			'adresse rattachée non web'     => array( array( 'attached_url' => 'javascript:alert(1)' ) ),
			'mention d\'une autre vérif'    => array( array( 'byline' => array( 'verify_url' => $verify . 'x' ) ) ),
			'nom vide'                      => array( array( 'byline' => array( 'expert_name' => ' ' ) ) ),
			'nom trop long'                 => array( array( 'byline' => array( 'expert_name' => str_repeat( 'a', 501 ) ) ) ),
			'caractère de contrôle'         => array( array( 'byline' => array( 'institution' => "A\x07B" ) ) ),
			'JSON-LD sans graphe'           => array( array( 'jsonld' => array( '@context' => 'https://schema.org' ) ) ),
			'JSON-LD trop lourd'            => array(
				array(
					'jsonld' => array(
						'@context' => 'https://schema.org',
						'@graph'   => array( array( 'text' => str_repeat( 'x', 70000 ) ) ),
					),
				),
			),
		);
	}

	/**
	 * @dataProvider invalid
	 *
	 * @param array<string, mixed> $over Champs remplacés.
	 */
	public function test_invalid_responses_are_refused( array $over ): void {
		$this->assertNull( Kit_Validator::validate( Kit_Fixture::kit( $over ), Kit_Fixture::CERT ) );
	}

	public function test_a_non_array_is_refused(): void {
		$this->assertNull( Kit_Validator::validate( 'texte', Kit_Fixture::CERT ) );
		$this->assertNull( Kit_Validator::validate( null, Kit_Fixture::CERT ) );
	}

	public function test_pieces_may_be_absent(): void {
		$kit = Kit_Validator::validate(
			Kit_Fixture::kit(
				array(
					'status' => 'suspended',
					'byline' => null,
					'jsonld' => null,
					'reason' => 'suspended',
				)
			),
			Kit_Fixture::CERT
		);
		$this->assertIsArray( $kit );
		$this->assertNull( $kit['byline'] );
		$this->assertNull( $kit['jsonld'] );
	}
}
