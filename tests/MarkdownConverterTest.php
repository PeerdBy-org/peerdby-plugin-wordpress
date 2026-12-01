<?php
/**
 * Conversion du contenu en Markdown (D-6).
 *
 * @package Peerdby
 */

use Peerdby\WordPress\Markdown_Converter;

/**
 * Balises du contenu courant, échappement, liens.
 */
final class MarkdownConverterTest extends Peerdby_Test_Case {

	private const BASE = 'https://example.org/blog/article/';

	/**
	 * Conversion avec la base de l'essai.
	 *
	 * @param string $html HTML.
	 */
	private function convert( string $html ): string {
		return Markdown_Converter::convert( $html, self::BASE );
	}

	public function test_headings_and_paragraphs(): void {
		$this->assertSame(
			"## Titre\n\nUn paragraphe.\n\nUn autre.",
			$this->convert( "<h2>Titre</h2><p>Un   paragraphe.</p>\n<p>Un autre.</p>" )
		);
	}

	public function test_emphasis_and_inline_code(): void {
		$this->assertSame(
			'Du **gras**, de l\'*italique* et du `code`.',
			$this->convert( '<p>Du <strong>gras</strong>, de l\'<em>italique</em> et du <code>code</code>.</p>' )
		);
	}

	public function test_lists_nested_and_ordered(): void {
		$this->assertSame(
			"- un\n- deux\n  1. a\n  2. b\n- trois",
			$this->convert( '<ul><li>un</li><li>deux<ol><li>a</li><li>b</li></ol></li><li>trois</li></ul>' )
		);
	}

	public function test_links_become_absolute_and_unsafe_ones_are_dropped(): void {
		$this->assertSame(
			'Voir [la source](https://example.org/source) et ceci.',
			$this->convert( '<p>Voir <a href="/source">la source</a> et <a href="javascript:alert(1)">ceci</a>.</p>' )
		);
	}

	public function test_images(): void {
		$this->assertSame(
			'![Un schéma](https://example.org/blog/article/schema.png)',
			$this->convert( '<figure><img src="schema.png" alt="Un schéma"></figure>' )
		);
	}

	public function test_blockquote_and_code_block(): void {
		$this->assertSame(
			"> Une citation.\n\n```\nligne 1\n  ligne 2\n```",
			$this->convert( "<blockquote><p>Une citation.</p></blockquote><pre><code>ligne 1\n  ligne 2</code></pre>" )
		);
	}

	public function test_a_code_block_cannot_be_closed_by_its_own_text(): void {
		$markdown = $this->convert(
			"<pre><code>avant\n```\n&lt;img src=x onerror=alert(1)&gt;\n`````\naprès</code></pre><p>Suite.</p>"
		);
		$this->assertSame(
			"``````\navant\n```\n<img src=x onerror=alert(1)>\n`````\naprès\n``````\n\nSuite.",
			$markdown
		);
	}

	public function test_a_code_block_without_backticks_keeps_three(): void {
		$this->assertSame( "```\nx = 1\n```", $this->convert( '<pre>x = 1</pre>' ) );
	}

	public function test_scripts_styles_and_noscript_produce_nothing(): void {
		$this->assertSame(
			'Texte.',
			$this->convert( '<script>alert(1)</script><style>p{}</style><noscript><p>Caché</p></noscript><p>Texte.</p>' )
		);
	}

	public function test_text_is_escaped(): void {
		$this->assertSame(
			'a \\* b \\_ c \\[d\\] &lt;i&gt; &amp;',
			$this->convert( '<p>a * b _ c [d] &lt;i&gt; &amp;</p>' )
		);
	}

	public function test_unknown_tags_keep_their_text(): void {
		$this->assertSame( 'Dans une section.', $this->convert( '<section><span>Dans</span> une <mark>section</mark>.</section>' ) );
	}
}
