<?php
/**
 * Conversion du contenu HTML d'une page en Markdown.
 *
 * @package Peerdby
 */

namespace Peerdby\WordPress;

defined( 'ABSPATH' ) || exit;

/**
 * Convertisseur borné aux balises du contenu courant, par l'API HTML de WordPress (D-6) : titres,
 * paragraphes, listes, liens, emphase, citations, images, code. Une balise inconnue rend son texte ;
 * le code, les scripts et les formulaires ne rendent rien. Le texte est échappé, et seuls les liens
 * `http`, `https` et `mailto` sont gardés.
 */
final class Markdown_Converter {

	/**
	 * Balises traitées en un seul jeton par l'API HTML : rien n'en sort.
	 */
	private const ATOMIC = array( 'SCRIPT', 'STYLE', 'TEXTAREA', 'TITLE', 'IFRAME', 'NOEMBED', 'NOFRAMES', 'XMP' );

	/**
	 * Balises dont tout le contenu est écarté.
	 */
	private const SKIPPED = array( 'NOSCRIPT', 'TEMPLATE', 'SVG', 'MATH', 'OBJECT', 'CANVAS', 'SELECT', 'BUTTON' );

	/**
	 * Balises de bloc : elles ferment le paragraphe en cours.
	 */
	private const BLOCKS = array(
		'P',
		'DIV',
		'SECTION',
		'ARTICLE',
		'HEADER',
		'FOOTER',
		'ASIDE',
		'MAIN',
		'FIGURE',
		'FIGCAPTION',
		'DL',
		'DT',
		'DD',
		'ADDRESS',
		'DETAILS',
		'SUMMARY',
		'TABLE',
		'THEAD',
		'TBODY',
		'TFOOT',
		'TR',
	);

	/**
	 * Adresse de la page, base des liens relatifs.
	 *
	 * @var string
	 */
	private $base;

	/**
	 * Blocs terminés.
	 *
	 * @var array<int, array{text: string, item: bool}>
	 */
	private $blocks = array();

	/**
	 * Texte du bloc en cours.
	 *
	 * @var string
	 */
	private $line = '';

	/**
	 * Niveau du titre en cours (0 : aucun).
	 *
	 * @var int
	 */
	private $heading = 0;

	/**
	 * Listes ouvertes.
	 *
	 * @var array<int, array{ordered: bool, count: int}>
	 */
	private $lists = array();

	/**
	 * Préfixe de l'élément de liste en cours.
	 *
	 * @var string|null
	 */
	private $item = null;

	/**
	 * Profondeur de citation.
	 *
	 * @var int
	 */
	private $quote = 0;

	/**
	 * Dans un bloc de code ?
	 *
	 * @var bool
	 */
	private $pre = false;

	/**
	 * Cibles des liens ouverts (chaîne vide : lien écarté).
	 *
	 * @var string[]
	 */
	private $links = array();

	/**
	 * Balises écartées ouvertes.
	 *
	 * @var string[]
	 */
	private $skipped = array();

	/**
	 * Constructeur.
	 *
	 * @param string $base Adresse de la page.
	 */
	private function __construct( string $base ) {
		$this->base = $base;
	}

	/**
	 * Convertit du HTML en Markdown.
	 *
	 * @param string $html Contenu rendu de la page.
	 * @param string $base Adresse de la page, base des liens relatifs.
	 */
	public static function convert( string $html, string $base ): string {
		$converter = new self( $base );
		return $converter->run( $html );
	}

	/**
	 * Échappe un texte pour Markdown : ni balise HTML, ni emphase, ni lien qu'il n'aurait pas voulu.
	 *
	 * @param string $text Texte.
	 */
	public static function escape( string $text ): string {
		return strtr(
			$text,
			array(
				'\\' => '\\\\',
				'*'  => '\\*',
				'_'  => '\\_',
				'`'  => '\\`',
				'['  => '\\[',
				']'  => '\\]',
				'&'  => '&amp;',
				'<'  => '&lt;',
				'>'  => '&gt;',
			)
		);
	}

	/**
	 * Cible d'un lien : absolue, `http`, `https` ou `mailto` ; chaîne vide sinon.
	 *
	 * @param string $url  Adresse.
	 * @param string $base Adresse de la page, pour une adresse relative.
	 */
	public static function link_target( string $url, string $base = '' ): string {
		$url = trim( $url );
		if ( '' === $url || 1 === preg_match( '/[\x00-\x1f\x7f]/', $url ) ) {
			return '';
		}
		if ( '' !== $base ) {
			$url = \WP_Http::make_absolute_url( $url, $base );
		}
		$scheme = strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) );
		if ( ! in_array( $scheme, array( 'http', 'https', 'mailto' ), true ) ) {
			return '';
		}
		return strtr(
			$url,
			array(
				' ' => '%20',
				'(' => '%28',
				')' => '%29',
				'<' => '%3C',
				'>' => '%3E',
			)
		);
	}

	/**
	 * Parcourt les jetons du HTML.
	 *
	 * @param string $html Contenu.
	 */
	private function run( string $html ): string {
		$processor = new \WP_HTML_Tag_Processor( $html );
		while ( $processor->next_token() ) {
			$type = $processor->get_token_type();
			if ( '#text' === $type ) {
				$this->text( $processor->get_modifiable_text() );
			} elseif ( '#tag' === $type ) {
				$this->tag( $processor );
			}
		}
		$this->flush();
		return $this->join();
	}

	/**
	 * Un nœud de texte.
	 *
	 * @param string $text Texte décodé.
	 */
	private function text( string $text ): void {
		if ( array() !== $this->skipped ) {
			return;
		}
		if ( $this->pre ) {
			$this->line .= $text;
			return;
		}
		$text = (string) preg_replace( '/\s+/u', ' ', $text );
		if ( '' === trim( $this->line ) ) {
			$text = ltrim( $text );
		}
		$this->line .= self::escape( $text );
	}

	/**
	 * Une balise ouvrante ou fermante.
	 *
	 * @param \WP_HTML_Tag_Processor $processor Analyseur, sur la balise.
	 */
	private function tag( \WP_HTML_Tag_Processor $processor ): void {
		$tag    = (string) $processor->get_tag();
		$closer = $processor->is_tag_closer();
		if ( in_array( $tag, self::ATOMIC, true ) ) {
			return;
		}
		if ( in_array( $tag, self::SKIPPED, true ) ) {
			if ( ! $closer ) {
				$this->skipped[] = $tag;
			} elseif ( end( $this->skipped ) === $tag ) {
				array_pop( $this->skipped );
			}
			return;
		}
		if ( array() !== $this->skipped ) {
			return;
		}
		if ( 1 === preg_match( '/^H([1-6])$/', $tag, $level ) ) {
			$this->flush();
			$this->heading = $closer ? 0 : (int) $level[1];
			return;
		}
		if ( in_array( $tag, self::BLOCKS, true ) ) {
			$this->flush();
			return;
		}
		$this->inline_or_structure( $tag, $closer, $processor );
	}

	/**
	 * Listes, citations, code, emphase, liens, images, sauts de ligne, cellules.
	 *
	 * @param string                 $tag       Balise.
	 * @param bool                   $closer    Balise fermante ?
	 * @param \WP_HTML_Tag_Processor $processor Analyseur, sur la balise.
	 */
	private function inline_or_structure( string $tag, bool $closer, \WP_HTML_Tag_Processor $processor ): void {
		switch ( $tag ) {
			case 'UL':
			case 'OL':
				$this->flush();
				if ( $closer ) {
					array_pop( $this->lists );
				} else {
					$this->lists[] = array(
						'ordered' => 'OL' === $tag,
						'count'   => 0,
					);
				}
				return;
			case 'LI':
				$this->flush();
				if ( ! $closer ) {
					$this->open_item();
				}
				return;
			case 'BLOCKQUOTE':
				$this->flush();
				$this->quote = max( 0, $this->quote + ( $closer ? -1 : 1 ) );
				return;
			case 'PRE':
				$this->flush();
				$this->pre = ! $closer;
				return;
			case 'HR':
				$this->flush();
				$this->blocks[] = array(
					'text' => '---',
					'item' => false,
				);
				return;
			case 'BR':
				$this->line .= $this->pre ? "\n" : "  \n";
				return;
			case 'TD':
			case 'TH':
				if ( ! $closer && '' !== trim( $this->line ) ) {
					$this->line .= ' | ';
				}
				return;
		}
		if ( $this->pre ) {
			return;
		}
		switch ( $tag ) {
			case 'STRONG':
			case 'B':
				$this->line .= '**';
				return;
			case 'EM':
			case 'I':
				$this->line .= '*';
				return;
			case 'CODE':
				$this->line .= '`';
				return;
			case 'A':
				$this->link( $closer, $processor );
				return;
			case 'IMG':
				$this->image( $processor );
				return;
		}
	}

	/**
	 * Ouvre un élément de liste.
	 */
	private function open_item(): void {
		$depth = count( $this->lists );
		if ( 0 === $depth ) {
			$this->item = '- ';
			return;
		}
		$list = $this->lists[ $depth - 1 ];
		++$list['count'];
		$this->lists[ $depth - 1 ] = $list;
		$this->item                = str_repeat( '  ', $depth - 1 ) . ( $list['ordered'] ? $list['count'] . '. ' : '- ' );
	}

	/**
	 * Un lien.
	 *
	 * @param bool                   $closer    Balise fermante ?
	 * @param \WP_HTML_Tag_Processor $processor Analyseur, sur la balise.
	 */
	private function link( bool $closer, \WP_HTML_Tag_Processor $processor ): void {
		if ( $closer ) {
			$target = array_pop( $this->links );
			if ( null !== $target && '' !== $target ) {
				$this->line .= '](' . $target . ')';
			}
			return;
		}
		$href          = $processor->get_attribute( 'href' );
		$target        = is_string( $href ) ? self::link_target( $href, $this->base ) : '';
		$this->links[] = $target;
		if ( '' !== $target ) {
			$this->line .= '[';
		}
	}

	/**
	 * Une image.
	 *
	 * @param \WP_HTML_Tag_Processor $processor Analyseur, sur la balise.
	 */
	private function image( \WP_HTML_Tag_Processor $processor ): void {
		$src    = $processor->get_attribute( 'src' );
		$target = is_string( $src ) ? self::link_target( $src, $this->base ) : '';
		if ( '' === $target || 0 === strpos( $target, 'mailto:' ) ) {
			return;
		}
		$alt         = $processor->get_attribute( 'alt' );
		$this->line .= '![' . self::escape( is_string( $alt ) ? trim( $alt ) : '' ) . '](' . $target . ')';
	}

	/**
	 * Clôture d'un bloc de code, plus longue que toute suite d'accents graves de son texte : une ligne du code ne peut donc
	 * pas la refermer avant la fin, et rendre la suite à la lecture Markdown, HTML brut compris (CommonMark, « fenced code
	 * blocks »). Le texte d'un bloc de code n'est pas échappé : Markdown l'affiche tel quel.
	 *
	 * @param string $code Texte du bloc.
	 */
	private static function fence( string $code ): string {
		$longest = 0;
		if ( preg_match_all( '/`+/', $code, $runs ) > 0 ) {
			foreach ( $runs[0] as $run ) {
				$longest = max( $longest, strlen( $run ) );
			}
		}
		return str_repeat( '`', max( 3, $longest + 1 ) );
	}

	/**
	 * Ferme le bloc en cours.
	 */
	private function flush(): void {
		if ( $this->pre ) {
			$code       = rtrim( $this->line );
			$this->line = '';
			if ( '' !== trim( $code ) ) {
				$fence = self::fence( $code );
				$this->push( $fence . "\n" . $code . "\n" . $fence, false );
			}
			return;
		}
		$text       = trim( (string) preg_replace( '/[ \t]+\n/', "  \n", $this->line ) );
		$this->line = '';
		if ( '' === $text ) {
			return;
		}
		if ( $this->heading > 0 ) {
			$text = str_repeat( '#', $this->heading ) . ' ' . $text;
		}
		$item = null !== $this->item;
		if ( $item ) {
			$text       = $this->item . $text;
			$this->item = null;
		}
		$this->push( $text, $item );
	}

	/**
	 * Ajoute un bloc, préfixé dans une citation.
	 *
	 * @param string $text Bloc.
	 * @param bool   $item Élément de liste ?
	 */
	private function push( string $text, bool $item ): void {
		if ( $this->quote > 0 ) {
			$prefix = str_repeat( '> ', $this->quote );
			$text   = $prefix . str_replace( "\n", "\n" . $prefix, $text );
		}
		$this->blocks[] = array(
			'text' => $text,
			'item' => $item,
		);
	}

	/**
	 * Assemble les blocs : une ligne entre deux éléments de liste, une ligne vide ailleurs.
	 */
	private function join(): string {
		$out      = '';
		$previous = null;
		foreach ( $this->blocks as $block ) {
			if ( null !== $previous ) {
				$out .= ( $previous['item'] && $block['item'] ) ? "\n" : "\n\n";
			}
			$out     .= $block['text'];
			$previous = $block;
		}
		return $out;
	}
}
