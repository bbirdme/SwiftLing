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
 * The layers of Smart Slider Pro keep their texts under names of their own, see ITEM_TEXTS; an Animated
 * Heading and a List print theirs line by line, see LINE_TEXTS, and a counter prints its texts with its
 * number, in the slider and in the script the plugin puts in the page's head, see translateScripts().
 * The HTML layer keeps HTML of the site's own: its texts are translated one by one, its code stays, see
 * translateHtmlLayers(). The labels of a Countdown come from the plugin's own translations, and a
 * translation of them is printed instead, see translateLabels().
 *
 * A dynamic slide shows a post, or a record of another source, in each of its texts' placeholders, as
 * "Read: {title}": the values come in the language of the page from where they are kept, the words
 * around them are translated here, see translateFilled(), and machine translation keeps the
 * placeholders, see keepPlaceholders().
 *
 * Checked against the code of Smart Slider 3.5 and Smart Slider 3 Pro 3.5, in tests/GalleriesTest.php,
 * and by hand on a site with each.
 */
class SmartSlider extends GalleryPlugin {
	/**
	 * The texts of a layer's item a visitor reads, by their name in the plugin's data: of the free
	 * plugin's items, and of the Pro ones, as the text before and after an Animated or Highlighted
	 * Heading, the label and the texts around the number of a Counter, Circle Counter or Progress Bar,
	 * the placeholder and button of an Input, the labels of a Before After, a link's label for screen
	 * readers.
	 */
	const ITEM_TEXTS = array( 'heading', 'content', 'alt', 'title', 'description', 'before-text', 'animated-text', 'highlighted-text', 'after-text', 'label', 'pre', 'post', 'placeholder', 'buttonlabel', 'textbefore', 'textafter', 'captiontext', 'href-aria-label' );

	/**
	 * The texts the plugin prints line by line, each line on its own, by the type of their item: the
	 * words an Animated Heading shows one after another, and the items of a List.
	 */
	const LINE_TEXTS = array(
		'animatedHeading' => 'animated-text',
		'list'            => 'content',
	);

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
	 * What the plugin's HTML layer of Pro prints the HTML in: its element, the element of its alignment,
	 * then the HTML, its elements whole, and the ends of both. Another layer prints in an element of the
	 * same class, but not with the one of the alignment.
	 */
	const HTML_LAYER = '#(<div class="n2-ss-item-content n2-ow">\s*<div style="text-align:[^"]*">)((?:[^<]++|<(?!/?div\b)|(?<div><div\b[^>]*>(?:[^<]++|<(?!/?div\b)|(?&div))*+</div>))*+)(</div>\s*</div>)#i';

	/**
	 * The parts of HTML that are no text a visitor reads: its scripts, styles and comments.
	 */
	const CODE = '#<script\b.*?</script\s*>|<style\b.*?</style\s*>|<!--.*?-->#is';

	/**
	 * How many slides the texts of the plugin are known from.
	 */
	const SLIDES_LIMIT = 1000;

	/**
	 * A placeholder of a dynamic slide, which the plugin fills in for each post or other record it shows:
	 * a value by its name, as {title} or {title/2} for the second record's, or a function of values, as
	 * {cleanhtml(description)}; see the plugin's Slide::fill().
	 */
	const PLACEHOLDER = '/\{(?:[a-z]+\([^}]+\)|[a-zA-Z0-9][a-zA-Z0-9_\/]*)\}/';

	/**
	 * The labels of a Countdown of Pro, as the plugin has them before its own translations, see
	 * pluginText().
	 */
	const COUNTDOWN_LABELS = array( 'Days', 'Hours', 'Minutes', 'Seconds' );

	/**
	 * The kinds of the texts of a slide, see slideTexts().
	 */
	const KINDS = array( 'layers', 'html', 'labels' );

	/**
	 * The texts of the plugin's slides, read once a request: by slider, 0 for those of every slider, then
	 * by kind, see slideTexts().
	 *
	 * @var array<int, array<string, array<string, true>>>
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
		add_filter( 'swiftling_machine_items', array( $this, 'keepPlaceholders' ) );
		// The plugin's own filter of the page it puts its script into, at 10; after that.
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- The plugin's own filter.
		add_filter( 'wordpress_prepare_output', array( $this, 'translateScripts' ), 20, 1 );
	}

	/**
	 * Returns a page with the texts the plugin's script prints around the number of a Counter, Circle
	 * Counter or Progress Bar of Smart Slider Pro in the language of the page. The plugin puts the
	 * script in the page's head, not in the slider it hands to translate_text, and the script writes
	 * those texts with the number as it counts. Only the texts of the counters of the plugin's sliders
	 * are touched.
	 *
	 * @param mixed $buffer The page.
	 * @return mixed
	 */
	public function translateScripts( $buffer ) {
		if ( ! is_string( $buffer ) || false === strpos( $buffer, '_N2.FrontendItemCounter' ) || 'translate' !== swiftling_mode() ) {
			return $buffer;
		}
		$page = preg_replace_callback(
			'#(new _N2\.FrontendItemCounter\(this,"n2-ss-(\d+)item\d+",\{)([^{}]*)(\})#',
			function ( $counter ) {
				$known = $this->known( (int) $counter[2] )['layers'];
				$data  = preg_replace_callback(
					'#("(?:pre|post)":)"((?:[^"\\\\]|\\\\.)*)"#',
					function ( $value ) use ( $known ) {
						$printed    = json_decode( '"' . $value[2] . '"' );
						$translated = is_string( $printed ) ? $this->countedText( $printed, $known ) : null;
						return null === $translated ? $value[0] : $value[1] . wp_json_encode( $translated );
					},
					$counter[3]
				);
				return is_string( $data ) ? $counter[1] . $data . $counter[4] : $counter[0];
			},
			$buffer
		);
		return is_string( $page ) ? $page : $buffer;
	}

	/**
	 * Returns the translation of a text the plugin prints around the number of a counter, as it prints
	 * it, or null where there is none.
	 *
	 * @param string              $printed The text, as the plugin printed it.
	 * @param array<string, true> $known   The texts of the slider.
	 */
	private function countedText( string $printed, array $known ): ?string {
		$text = isset( $known[ $printed ] ) ? $printed : html_entity_decode( $printed, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		if ( '' === trim( $text ) || ! isset( $known[ $text ] ) ) {
			return null;
		}
		$translated = $this->ownText( 'all', $text );
		return is_string( $translated ) && $translated !== $text ? self::keepTags( $translated, false ) : null;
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
		$known = array_fill_keys( self::KINDS, array() );
		$ids   = preg_match_all( '/\bdata-ssid="(\d+)"/', $text, $sliders ) ? array_unique( array_map( 'intval', $sliders[1] ) ) : array( 0 );
		foreach ( $ids as $slider ) {
			foreach ( $this->known( $slider ) as $kind => $texts ) {
				$known[ $kind ] += $texts;
			}
		}
		if ( isset( $known['layers'][ $text ] ) ) {
			return $this->ownText( 'all', $text );
		}
		if ( false === strpos( $text, '<' ) ) {
			return $text;
		}
		$html = $known['html'] ? $this->translateHtmlLayers( $text, array_keys( $known['html'] ) ) : $text;
		$html = $known['labels'] ? $this->translateLabels( $html, array_keys( $known['labels'] ) ) : $html;
		if ( ! $known['layers'] ) {
			return $html;
		}
		$texts = array_map( 'strval', array_keys( $known['layers'] ) );
		return $this->translateFilled( $this->replaceTexts( $this->translateLayers( $html, $texts ), 'all', $texts ), $texts );
	}

	/**
	 * Returns a slider the plugin printed with the texts of its dynamic slides in the mode of the moment:
	 * a text with placeholders, as "Read: {title}", which the plugin printed filled in for each post,
	 * whole between tags or as the value of an attribute. A text is found as the plugin escapes it
	 * there, and its translation printed the same way, with the values the plugin printed for its
	 * placeholders, see Templates::refill(). Where texts could have written the same, as "Read: {title}"
	 * and "Read: {title} by {author}", the one with more words of its own counts. A text on more than one
	 * line, or with tags, is not found.
	 *
	 * @param string   $html  The slider, as the plugin printed it.
	 * @param string[] $texts The texts of its slides.
	 */
	private function translateFilled( string $html, array $texts ): string {
		$filled = array();
		foreach ( array_values( preg_grep( self::PLACEHOLDER, $texts ) ) as $index => $text ) {
			$filled[] = array( strlen( (string) preg_replace( self::PLACEHOLDER, '', $text ) ), -$index, $text );
		}
		if ( ! $filled ) {
			return $html;
		}
		rsort( $filled );
		$fill = function ( string $printed, callable $escape ) use ( $filled ): ?string {
			foreach ( $filled as list( , , $text ) ) {
				$form = $escape( $text );
				// The words around the placeholders first, a quick test; then the whole.
				foreach ( (array) preg_split( self::PLACEHOLDER, $form, -1, PREG_SPLIT_NO_EMPTY ) as $words ) {
					if ( false === strpos( $printed, (string) $words ) ) {
						continue 2;
					}
				}
				if ( null === Templates::refill( $form, $form, $printed, self::PLACEHOLDER ) ) {
					continue;
				}
				$translated = $this->ownText( 'all', $text );
				return is_string( $translated ) ? Templates::refill( $form, $escape( $translated ), $printed, self::PLACEHOLDER ) : null;
			}
			return null;
		};
		// Between tags, as the plugin prints a heading or a text, through its Sanitize::filter_allowed_html().
		$between = preg_replace_callback(
			'/>(\s*)([^<>]*?\S)(\s*)</u',
			static function ( $found ) use ( $fill ) {
				$translated = $fill(
					$found[2],
					static function ( string $text ): string {
						return htmlspecialchars( $text, ENT_NOQUOTES, 'UTF-8', false );
					}
				);
				return null === $translated ? $found[0] : '>' . $found[1] . $translated . $found[3] . '<';
			},
			$html
		);
		$html    = is_string( $between ) ? $between : $html;
		// The value of an attribute, as the alt text of an image, through the plugin's
		// Html::encodeAttribute().
		$values = preg_replace_callback(
			'/(\s[a-z-]+=)"([^"<>]*)"/u',
			static function ( $found ) use ( $fill ) {
				$translated = $fill(
					$found[2],
					static function ( string $text ): string {
						return htmlspecialchars( $text, ENT_COMPAT | ENT_HTML5, 'UTF-8' );
					}
				);
				return null === $translated ? $found[0] : $found[1] . '"' . $translated . '"';
			},
			$html
		);
		return is_string( $values ) ? $values : $html;
	}

	/**
	 * Keeps the placeholders of dynamic slides, as {title}, as they are when a text goes to machine
	 * translation.
	 *
	 * @param mixed $items Texts sent, by key.
	 * @return mixed
	 */
	public function keepPlaceholders( $items ) {
		return Templates::keepPlaceholders( $items, self::PLACEHOLDER );
	}

	/**
	 * Returns a slider the plugin printed with the texts of its HTML layers in the mode of the moment:
	 * each text between the tags of the HTML, and the texts of its attributes a visitor reads, see
	 * HtmlTexts. Its scripts, styles and comments stay as they are, as does the value of a field other
	 * than a button, which is what the field sends. Where PHP has tidy, the plugin prints the HTML
	 * repaired, with its scripts after it; a text is found by its words, its spaces one space each.
	 *
	 * @param string   $html  The slider, as the plugin printed it.
	 * @param string[] $texts The texts of its HTML layers.
	 */
	private function translateHtmlLayers( string $html, array $texts ): string {
		$by_words = array();
		foreach ( $texts as $text ) {
			$by_words[ self::spaces( $text ) ] = $text;
		}
		$translate = function ( string $printed ) use ( $by_words ): string {
			$text = $by_words[ self::spaces( $printed ) ] ?? null;
			if ( null === $text ) {
				return $printed;
			}
			$translated = $this->ownText( 'all', $text );
			return is_string( $translated ) && $translated !== $text ? self::keepTags( $translated, false ) : $printed;
		};
		$code      = array();
		$masked    = self::maskCode( $html, $code );
		$layers    = preg_replace_callback(
			self::HTML_LAYER,
			static function ( $found ) use ( $translate ) {
				return $found[1] . HtmlTexts::translate( $found[2], $translate, true ) . $found[4];
			},
			$masked
		);
		return is_string( $layers ) ? self::unmaskCode( $layers, $code ) : $html;
	}

	/**
	 * Returns a slider the plugin printed with the labels of its Countdowns translated. The plugin prints
	 * them from its own translations, not WordPress's, see pluginText(), in English where it has none
	 * for the language: a label is found as the plugin printed it, and printed translated where it is;
	 * otherwise the plugin's own stays.
	 *
	 * @param string   $html   The slider, as the plugin printed it.
	 * @param string[] $labels The labels its Countdowns show, in English.
	 */
	private function translateLabels( string $html, array $labels ): string {
		$printed = array();
		foreach ( $labels as $label ) {
			$printed[ $this->pluginText( $label ) ] = $label;
		}
		$translated = preg_replace_callback(
			'#(<div class="n2-ss-item-countdown_label\b[^"]*">)([^<]*)(</div>)#',
			function ( $found ) use ( $printed ) {
				$label = $printed[ $found[2] ] ?? null;
				if ( null === $label ) {
					return $found[0];
				}
				$translated = $this->ownText( 'all', $label );
				return is_string( $translated ) && $translated !== $label ? $found[1] . esc_html( $translated ) . $found[3] : $found[0];
			},
			$html
		);
		return is_string( $translated ) ? $translated : $html;
	}

	/**
	 * Returns a text of the plugin's own as it prints it in the language of the page: from its own
	 * translations, which it loads by the locale, and escaped.
	 *
	 * @param string $text The text, in English.
	 */
	protected function pluginText( string $text ): string {
		return function_exists( 'n2_' ) ? (string) n2_( $text ) : esc_html( $text );
	}

	/**
	 * Returns HTML with its scripts, styles and comments each a tag of its own, which holds no text; see
	 * unmaskCode().
	 *
	 * @param string   $html The HTML.
	 * @param string[] $code The parts taken out, in order.
	 */
	private static function maskCode( string $html, array &$code ): string {
		return (string) preg_replace_callback(
			self::CODE,
			static function ( $found ) use ( &$code ) {
				$code[] = $found[0];
				return '<swiftling-code-' . ( count( $code ) - 1 ) . '>';
			},
			$html
		);
	}

	/**
	 * Returns HTML with the parts maskCode() took out back in their places.
	 *
	 * @param string   $html The HTML, masked.
	 * @param string[] $code The parts taken out.
	 */
	private static function unmaskCode( string $html, array $code ): string {
		return (string) preg_replace_callback(
			'#<swiftling-code-(\d+)>#',
			static function ( $found ) use ( $code ) {
				return $code[ (int) $found[1] ] ?? '';
			},
			$html
		);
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
		$paragraphs = preg_replace_callback(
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
		$html       = is_string( $paragraphs ) ? $paragraphs : $html;

		// The number of a Counter, Circle Counter or Progress Bar of Smart Slider Pro, printed with the
		// texts before and after it.
		$known   = array_fill_keys( $texts, true );
		$counted = preg_replace_callback(
			'#(<div class="n2-ss-item-(?:progressbar-counting|counter-counting-div|circlecounter-counting-div)\b[^"]*">)([^<]*?)(-?\d+)([^<\d]*)(</div>)#u',
			function ( $found ) use ( $known ) {
				$pre  = '' === $found[2] ? null : $this->countedText( $found[2], $known );
				$post = '' === $found[4] ? null : $this->countedText( $found[4], $known );
				return null === $pre && null === $post ? $found[0] : $found[1] . ( $pre ?? $found[2] ) . $found[3] . ( $post ?? $found[4] ) . $found[5];
			},
			$html
		);
		return is_string( $counted ) ? $counted : $html;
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
	 * Returns a text with its spaces and line breaks one space each, and none at its ends.
	 *
	 * @param string $text The text.
	 */
	private static function spaces( string $text ): string {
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
	 * Returns the texts of the plugin's slides, by kind, see slideTexts(): of one slider, or of the
	 * published slides of all.
	 *
	 * @param int $slider The slider, or 0 for all.
	 * @return array<string, array<string, true>>
	 */
	private function known( int $slider ): array {
		if ( ! isset( $this->known[ $slider ] ) ) {
			$this->known[ $slider ] = array_fill_keys( self::KINDS, array() );
			foreach ( $this->slides( $slider ) as $slide ) {
				foreach ( self::slideTexts( $slide ) as $text => $kinds ) {
					foreach ( array_keys( $kinds ) as $kind ) {
						$this->known[ $slider ][ $kind ][ $text ] = true;
					}
				}
			}
		}
		return $this->known[ $slider ];
	}

	/**
	 * Returns the texts of a slide, in its order, each with the kinds of place it has in the slide: in
	 * "layers" its title, its description and the texts the plugin prints whole, as a heading's; in
	 * "html" the texts of an HTML layer of Pro, which are found only in the HTML, see
	 * translateHtmlLayers(); in "labels" the labels of a Countdown of Pro, see translateLabels().
	 *
	 * @param object $slide The slide, as a row of the plugin's table.
	 * @return array<string, array<string, true>> The kinds of each text, by the text.
	 */
	private static function slideTexts( $slide ): array {
		$found = array( array( 'layers', (string) $slide->title ), array( 'layers', (string) $slide->description ) );
		self::layerTexts( json_decode( (string) $slide->slide, true ), $found );
		$texts = array();
		foreach ( $found as list( $kind, $text ) ) {
			if ( self::isText( $text ) ) {
				$texts[ $text ][ $kind ] = true;
			}
		}
		return $texts;
	}

	/**
	 * Adds the texts of the items of layers, at any depth, each with its kind, see slideTexts(): a
	 * text's tablet and phone versions where the plugin prints them, the texts of an HTML layer without
	 * its code, the labels of a Countdown where it shows them.
	 *
	 * @param mixed                             $node  A layer, or a list of them.
	 * @param array<int, array{string, string}> $texts Kinds and texts so far.
	 */
	private static function layerTexts( $node, array &$texts ): void {
		if ( ! is_array( $node ) ) {
			return;
		}
		if ( isset( $node['item']['values'] ) && is_array( $node['item']['values'] ) ) {
			$values = $node['item']['values'];
			$type   = $node['item']['type'] ?? '';
			$lines  = self::LINE_TEXTS[ $type ] ?? '';
			foreach ( self::ITEM_TEXTS as $name ) {
				if ( ! isset( $values[ $name ] ) || ! is_string( $values[ $name ] ) ) {
					continue;
				}
				if ( $name === $lines ) {
					foreach ( (array) preg_split( '/\r\n|\r|\n/', $values[ $name ] ) as $line ) {
						$texts[] = array( 'layers', trim( (string) $line ) );
					}
				} else {
					$texts[] = array( 'layers', $values[ $name ] );
				}
			}
			foreach ( self::DEVICE_TEXTS as $name => $switch ) {
				if ( ! empty( $values[ $switch ] ) && isset( $values[ $name ] ) && is_string( $values[ $name ] ) ) {
					$texts[] = array( 'layers', $values[ $name ] );
				}
			}
			if ( 'html' === $type && isset( $values['html'] ) && is_string( $values['html'] ) ) {
				$code = array();
				foreach ( HtmlTexts::texts( self::maskCode( $values['html'], $code ), true ) as $text ) {
					$texts[] = array( 'html', $text );
				}
			}
			if ( 'countdown' === $type && ! empty( $values['label'] ?? 1 ) ) {
				foreach ( self::COUNTDOWN_LABELS as $label ) {
					$texts[] = array( 'labels', $label );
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
	 * Whether a value is a text: it has letters besides the placeholders of a dynamic slide, see
	 * PLACEHOLDER, and is no address.
	 *
	 * @param mixed $value The value.
	 */
	private static function isText( $value ): bool {
		return is_string( $value ) && preg_match( '/\p{L}/u', wp_strip_all_tags( (string) preg_replace( self::PLACEHOLDER, '', $value ) ) ) && ! preg_match( '#^(https?:|//|\$)#', trim( $value ) );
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
			foreach ( array_keys( self::slideTexts( $slide ) ) as $text ) {
				$this->ownText( 'all', (string) $text );
			}
		}
	}
}
