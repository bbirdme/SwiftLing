<?php
/**
 * Smart Slider 3: the texts of its sliders in the language of the page.
 *
 * @package SwiftLing
 */

declare( strict_types=1 );

namespace SwiftLing\Builders;

defined( 'ABSPATH' ) || exit;

/**
 * Smart Slider 3. A slider is a row of the plugin's own table "nextend2_smartslider3_sliders", its slides
 * rows of "nextend2_smartslider3_slides": a slide's title and description, and its layers as JSON, each
 * layer's item with its texts, as a heading, a text or the label of a button. On a page the plugin prints
 * a copy of the slider it keeps for a while, made once, and hands it out whole to the filter
 * translate_text on every page, the filter plugins of languages answer: the texts are put in the
 * language there, see translateText(), known by their words, as the filter hands out no more. The same
 * text is so one text of all the plugin's sliders, "smart-slider:slider:all".
 *
 * The plugin changes some texts as it prints them: a line break of a heading becomes <br>, and a text
 * goes through its own wpautop, with classes on the <p>. Those are found by their words in the element
 * that holds them, and the translation is printed the same way, see translateLayers().
 *
 * The plugin keeps its copy per locale, each in the original language, as SwiftLing translates after:
 * a translation changed shows at once, and two languages that share a locale share no translation. The
 * plugin's other filter, nextend_translation, hands out a slide's title while it makes the copy, so it
 * is not answered.
 *
 * Checked against the code of Smart Slider 3.5 (the free plugin), in tests/GalleriesTest.php, and by hand
 * on a site with the plugin. Not covered: the layers of Smart Slider Pro, and dynamic slides, whose texts
 * the plugin takes from posts and other sources as it prints them.
 */
class SmartSlider extends GalleryPlugin {
	/**
	 * The texts of a layer's item a visitor reads, by their name in the plugin's data.
	 */
	const ITEM_TEXTS = array( 'heading', 'content', 'alt', 'title' );

	/**
	 * The texts of a Text layer for tablets and phones, by their name in the plugin's data, with the
	 * switch that has the plugin print them.
	 */
	const DEVICE_TEXTS = array(
		'contenttablet' => 'content-tablet-enabled',
		'contentmobile' => 'content-mobile-enabled',
	);

	/**
	 * The tags the plugin keeps in the text of a heading, see its Sanitize::filter_allowed_html(); a text
	 * keeps <p> too.
	 */
	const INLINE_TAGS = array( 'a', 'span', 'sub', 'sup', 'em', 'i', 'var', 'cite', 'b', 'strong', 'small', 'bdo', 'br', 'img', 'picture', 'source', 'u', 'del', 'bdi', 'ins' );

	/**
	 * How many slides the texts of the plugin are known from.
	 */
	const SLIDES_LIMIT = 1000;

	/**
	 * The texts of the plugin's slides, by their words, read once a request: by slider, 0 for those of
	 * every slider.
	 *
	 * @var array<int, array<string, true>>
	 */
	private $known = array();

	/**
	 * Returns the class's ID.
	 */
	public function id(): string {
		return 'smart-slider';
	}

	/**
	 * Returns the plugin's name, as the screens show it.
	 */
	public function name(): string {
		return 'Smart Slider 3';
	}

	/**
	 * Whether the plugin is on the site.
	 */
	public function isActive(): bool {
		return defined( 'NEXTEND_SMARTSLIDER_3' );
	}

	/**
	 * Returns what the plugin calls one of its objects.
	 */
	protected function objectNoun(): string {
		return __( 'Slider', 'swiftling' );
	}

	/**
	 * Returns the kind of the plugin's objects in their object keys.
	 */
	protected function objectKind(): string {
		return 'slider';
	}

	/**
	 * Returns the object key of the plugin's texts: one for all its sliders.
	 *
	 * @param string $id The slider's ID.
	 */
	protected function owner( string $id ): string { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- One object for every slider.
		return 'smart-slider:slider:all';
	}

	/**
	 * Hooks where the plugin hands out a slider to translate.
	 */
	public function register(): void {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- The plugin's own filter.
		add_filter( 'translate_text', array( $this, 'translateText' ), 10, 1 );
	}

	/**
	 * Returns a slider the plugin printed, or a text of one, in the mode of the moment.
	 *
	 * @param mixed $text The slider, as HTML, or one of its texts.
	 * @return mixed
	 */
	public function translateText( $text ) {
		if ( ! is_string( $text ) || '' === trim( $text ) || ! in_array( swiftling_mode(), array( 'probe', 'translate' ), true ) ) {
			return $text;
		}
		// A slider the plugin printed names itself; a text alone is looked up in every slider.
		$known = array();
		if ( preg_match_all( '/\bdata-ssid="(\d+)"/', $text, $sliders ) ) {
			foreach ( array_unique( array_map( 'intval', $sliders[1] ) ) as $slider ) {
				$known += $this->known( $slider );
			}
		} else {
			$known = $this->known( 0 );
		}
		if ( isset( $known[ $text ] ) ) {
			return $this->ownText( 'all', $text );
		}
		if ( false === strpos( $text, '<' ) || ! $known ) {
			return $text;
		}
		return $this->replaceTexts( $this->translateLayers( $text, array_keys( $known ) ), 'all', array_keys( $known ) );
	}

	/**
	 * Returns a slider the plugin printed with the texts of its headings and text layers in the mode of
	 * the moment. Each is found by its words in the element that holds it, as the plugin changed it, and
	 * its translation is printed as the plugin prints a text: a heading with <br> for a line break, a
	 * text through wpautop with the plugin's own <p>, each with the tags the plugin keeps. A text that
	 * stays as it was keeps the plugin's markup.
	 *
	 * @param string   $html  The slider, as the plugin printed it.
	 * @param string[] $texts The texts of its slides.
	 */
	private function translateLayers( string $html, array $texts ): string {
		$by_words = array();
		foreach ( $texts as $text ) {
			$words = self::words( $text );
			if ( '' !== $words && ! isset( $by_words[ $words ] ) ) {
				$by_words[ $words ] = $text;
			}
		}
		$translate = function ( string $printed ) use ( $by_words ): ?string {
			$text = $by_words[ self::words( $printed ) ] ?? null;
			if ( null === $text ) {
				return null;
			}
			$translated = $this->ownText( 'all', $text );
			return is_string( $translated ) && $translated !== $text ? str_replace( array( "\r\n", "\r" ), "\n", $translated ) : null;
		};

		// A heading: its element, with the plugin's link around the text when the heading has one. Where a
		// pattern gives up, on a slider too long for it, the slider stays as it was.
		$headings = preg_replace_callback(
			'#(<(h[1-6]|div|blockquote)\b[^>]*\bclass="[^"]*\bn2-ss-item-content n2-ss-text n2-ow"[^>]*>)(<a\b[^>]*>)?((?:(?!</?(?:div|h[1-6]|blockquote|p)\b).)*?)((?(3)</a>))(</\2>)#su',
			static function ( $found ) use ( $translate ) {
				$translated = $translate( $found[4] );
				if ( null === $translated ) {
					return $found[0];
				}
				return $found[1] . $found[3] . str_replace( "\n", '<br>', self::keepTags( $translated, false ) ) . $found[5] . $found[6];
			},
			$html
		);
		$html     = is_string( $headings ) ? $headings : $html;

		// A text: one element for each of desktop, tablet and phone, its paragraphs inside.
		$texts = preg_replace_callback(
			'#(<div class="n2-ss-item-content n2-ss-text n2-ow-all">)((?:\s*<div\b[^>]*>(?:(?!</?div\b).)*</div>)+)(\s*</div>)#su',
			static function ( $item ) use ( $translate ) {
				$devices = preg_replace_callback(
					'#(<div\b[^>]*>)((?:(?!</?div\b).)*)(</div>)#su',
					static function ( $found ) use ( $translate ) {
						$translated = $translate( $found[2] );
						if ( null === $translated ) {
							return $found[0];
						}
						$open  = preg_match( '#<(p|ss-p)\b[^>]*>#', $found[2], $tag ) ? $tag[0] : '<p>';
						$close = isset( $tag[1] ) ? '</' . $tag[1] . '>' : '</p>';
						return $found[1] . str_replace( array( '<p>', '</p>' ), array( $open, $close ), wpautop( self::keepTags( $translated, true ) ) ) . $found[3];
					},
					$item[2]
				);
				return is_string( $devices ) ? $item[1] . $devices . $item[3] : $item[0];
			},
			$html
		);
		return is_string( $texts ) ? $texts : $html;
	}

	/**
	 * Returns the words of a text, as printed or as saved: without its tags, its entities read, its
	 * spaces and line breaks one space each.
	 *
	 * @param string $html The text.
	 */
	private static function words( string $html ): string {
		$text = html_entity_decode( (string) preg_replace( '/<[^>]*>/', ' ', $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
	}

	/**
	 * Returns a translation with only the tags the plugin keeps in a heading, or in a text, and its
	 * ampersands written as entities, as the plugin prints its own texts.
	 *
	 * @param string $text      The translation.
	 * @param bool   $paragraphs Whether it is a text, which keeps <p> too.
	 */
	private static function keepTags( string $text, bool $paragraphs ): string {
		$tags = array_merge( self::INLINE_TAGS, $paragraphs ? array( 'p' ) : array() );
		return wp_kses( $text, array_intersect_key( wp_kses_allowed_html( 'post' ), array_flip( $tags ) ) + array_fill_keys( $tags, array() ) );
	}

	/**
	 * Returns the texts of the plugin's slides, by their words: of one slider, or of the published slides
	 * of all.
	 *
	 * @param int $slider The slider, or 0 for all.
	 * @return array<string, true>
	 */
	private function known( int $slider ): array {
		if ( ! isset( $this->known[ $slider ] ) ) {
			$this->known[ $slider ] = array();
			foreach ( $this->slides( $slider ) as $slide ) {
				foreach ( self::slideTexts( $slide ) as $text ) {
					$this->known[ $slider ][ $text ] = true;
				}
			}
		}
		return $this->known[ $slider ];
	}

	/**
	 * Returns the texts of a slide: its title, its description and the texts of its layers.
	 *
	 * @param object $slide The slide, as a row of the plugin's table.
	 * @return string[]
	 */
	private static function slideTexts( $slide ): array {
		$texts = array( (string) $slide->title, (string) $slide->description );
		self::layerTexts( json_decode( (string) $slide->slide, true ), $texts );
		return array_values( array_unique( array_filter( $texts, array( self::class, 'isText' ) ) ) );
	}

	/**
	 * Adds the texts of the items of layers, at any depth: a text's tablet and phone versions where the
	 * plugin prints them.
	 *
	 * @param mixed    $node  A layer, or a list of them.
	 * @param string[] $texts Texts so far.
	 */
	private static function layerTexts( $node, array &$texts ): void {
		if ( ! is_array( $node ) ) {
			return;
		}
		if ( isset( $node['item']['values'] ) && is_array( $node['item']['values'] ) ) {
			$values = $node['item']['values'];
			foreach ( self::ITEM_TEXTS as $name ) {
				if ( isset( $values[ $name ] ) && is_string( $values[ $name ] ) ) {
					$texts[] = $values[ $name ];
				}
			}
			foreach ( self::DEVICE_TEXTS as $name => $switch ) {
				if ( ! empty( $values[ $switch ] ) && isset( $values[ $name ] ) && is_string( $values[ $name ] ) ) {
					$texts[] = $values[ $name ];
				}
			}
		}
		foreach ( $node as $key => $child ) {
			if ( 'item' !== $key && is_array( $child ) ) {
				self::layerTexts( $child, $texts );
			}
		}
	}

	/**
	 * Whether a value is a text: it has letters, and is no address.
	 *
	 * @param mixed $value The value.
	 */
	private static function isText( $value ): bool {
		return is_string( $value ) && preg_match( '/\p{L}/u', wp_strip_all_tags( $value ) ) && ! preg_match( '#^(https?:|//|\$|\{)#', trim( $value ) );
	}

	/**
	 * Returns the plugin's slides, of one slider or of all.
	 *
	 * @param int $slider The slider, or 0 for all.
	 * @return object[]
	 */
	private function slides( int $slider ): array {
		global $wpdb;
		$table = $wpdb->prefix . 'nextend2_smartslider3_slides';
		if ( ! $this->hasTable( $table ) ) {
			return array();
		}
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table: the texts it hands out, read once a request.
		return (array) ( $slider
			? $wpdb->get_results( $wpdb->prepare( 'SELECT id, title, description, slide FROM %i WHERE slider = %d ORDER BY ordering, id LIMIT %d', $table, $slider, self::SLIDES_LIMIT ) )
			: $wpdb->get_results( $wpdb->prepare( 'SELECT id, title, description, slide FROM %i WHERE published = 1 ORDER BY id LIMIT %d', $table, self::SLIDES_LIMIT ) ) );
		// phpcs:enable
	}

	/**
	 * Returns the plugin's sliders: their titles, by ID.
	 *
	 * @return array<string, string>
	 */
	protected function objects(): array {
		global $wpdb;
		$table = $wpdb->prefix . 'nextend2_smartslider3_sliders';
		if ( ! $this->hasTable( $table ) ) {
			return array();
		}
		$sliders = array();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table, read for the Templates screen.
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, title FROM %i WHERE type <> 'group' AND slider_status <> 'trash' ORDER BY id LIMIT %d", $table, self::LIMIT ) ) as $row ) {
			$sliders[ (string) $row->id ] = (string) $row->title;
		}
		return $sliders;
	}

	/**
	 * Reads the texts of a slider's slides.
	 *
	 * @param string $id The slider's ID.
	 */
	protected function readObject( string $id ): void {
		foreach ( $this->slides( (int) $id ) as $slide ) {
			foreach ( self::slideTexts( $slide ) as $text ) {
				$this->ownText( 'all', $text );
			}
		}
	}
}
