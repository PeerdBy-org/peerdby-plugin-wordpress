<?php
/**
 * Texte proposé pour la politique de confidentialité du site.
 *
 * @package Peerdby
 */

namespace Peerdby\WordPress;

defined( 'ABSPATH' ) || exit;

/**
 * Décrit ce que le plugin fait sortir du site (REQ-7.4).
 */
final class Privacy {

	/**
	 * Propose le texte à WordPress (Réglages > Confidentialité).
	 */
	public static function register(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$paragraphs = array(
			__( 'This site uses the Peerdby plugin to show the certification of some of its pages by an expert.', 'peerdby' ),
			__( 'On a certified page, your browser loads the data of the Peerdby badge and the photo of the expert from the servers of Peerdby (peerdby.com). Peerdby then receives your IP address and the address of this site.', 'peerdby' ),
			__( 'The server of this site also asks Peerdby, about once an hour, for the state of the certificates of its pages. These requests carry no data about visitors.', 'peerdby' ),
			sprintf(
				/* translators: %s: address of the privacy policy of Peerdby. */
				__( 'Privacy policy of Peerdby: %s', 'peerdby' ),
				'https://www.peerdby.com/confidentialite'
			),
		);
		wp_add_privacy_policy_content( 'Peerdby', wp_kses_post( '<p>' . implode( '</p><p>', array_map( 'esc_html', $paragraphs ) ) . '</p>' ) );
	}
}
