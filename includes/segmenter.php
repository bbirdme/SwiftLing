<?php
/**
 * The segmenter: finds the pieces of text in any stored value, whatever wrote it.
 *
 * A value is walked down to its string leaves. JSON stored inside a string and shortcodes are
 * decoded on the way, so the text inside them becomes a leaf as well. Every leaf gets a path inside
 * the value and a rule key: where the value comes from, the nearest element type above the leaf
 * and the field, e.g. "meta:_elementor_data|heading|settings/title".
 *
 * Nothing here knows any builder. Which leaves really are text is not decided here either: leaves
 * that look like human text are only candidates, and the probe decides by looking at where they
 * end up on the rendered page.
 *
 * @package SwiftLing
 */

defined( 'ABSPATH' ) || exit;

/**
 * Returns the hash of an original text, as the strings table stores it.
 *
 * @param string $text Original text, exactly as stored.
 * @return string 32 lowercase hex characters.
 */
function swiftling_hash( $text ) {
	return md5( $text );
}

/**
 * Returns the text a visitor would read in a value: tags, scripts and styles removed, entities
 * decoded and whitespace collapsed.
 *
 * @param string $value Plain text or HTML.
 * @return string
 */
function swiftling_visible_text( $value ) {
	$text = html_entity_decode( wp_strip_all_tags( $value ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
}

/**
 * Whether a leaf looks like text a person wrote, as opposed to a setting.
 *
 * Settings are never marked, because a marker on a setting can change what the page shows: a
 * builder compares a value such as "custom" or "yes" with a fixed string, and a marked value no
 * longer matches. The cost is that a one-word text in lowercase, such as "prijava", is not a
 * candidate; the editor lists such text as visible on the page but not found as text.
 *
 * @param mixed $value Leaf.
 * @return bool
 */
function swiftling_is_text_like( $value ) {
	if ( ! is_string( $value ) || '' === $value || swiftling_has_marker( $value ) ) {
		return false;
	}

	$text = swiftling_visible_text( $value );

	// No letters at all: numbers, sizes, dates, symbols.
	if ( '' === $text || ! preg_match( '/\p{L}/u', $text ) ) {
		return false;
	}

	// A link, a path or an anchor.
	if ( preg_match( '~^(?:(?:https?|ftp|mailto|tel|sms|data|javascript|whatsapp|viber|skype|callto):|//|/|#|\?|www\.)\S*$~i', $text ) || is_email( $text ) ) {
		return false;
	}

	// One word with an underscore or a backslash is an identifier, such as the class of a widget a
	// builder looks up by name: "SiteOrigin_Widget_Headline_Widget". With a marker it is not found,
	// and the widget does not show at all.
	if ( false === strpos( $text, ' ' ) && strpbrk( $text, '_\\' ) ) {
		return false;
	}

	// A date and time in the form machines exchange, e.g. the end of a countdown: "2027-06-01T00:00:00Z".
	if ( preg_match( '/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(?::\d{2}(?:\.\d+)?)?(?:Z|[+-]\d{2}:?\d{2})?$/', $text ) ) {
		return false;
	}

	// A time zone: a plugin builds a DateTimeZone from it, which fails on a marked one, as Tutor LMS
	// Pro does for a Zoom or Google Meet lesson.
	if ( swiftling_is_time_zone( $text ) ) {
		return false;
	}

	// CSS: colours, functions and rules.
	if ( preg_match( '/^(?:rgba?|hsla?|var|calc|url)\(/i', $text ) || ( false !== strpos( $text, '{' ) && false !== strpos( $text, '}' ) && false !== strpos( $text, ':' ) ) ) {
		return false;
	}

	// Capitals or letters outside ASCII mark text a person wrote.
	if ( preg_match( '/\p{Lu}|[^\x00-\x7F]/u', $text ) ) {
		return true;
	}

	// Lowercase ASCII is text only when it has a real word in it. A single token ("yes", "center",
	// "h2") or a list of identifiers ("fas fa-check", "is-style-outline has-text-color") is a setting.
	foreach ( explode( ' ', $text ) as $token ) {
		if ( preg_match( '/^[a-z]{4,}[.,!?:;]?$/', $token ) ) {
			return false !== strpos( $text, ' ' );
		}
	}
	return false;
}

/**
 * Whether a value is the name of a time zone as PHP knows it: "UTC", "GMT" or a region and a
 * city, such as "Europe/Berlin". Older names of one word that PHP still accepts, such as "Japan"
 * or "Poland", are words a page shows, so they stay text.
 *
 * @param string $value Value.
 * @return bool
 */
function swiftling_is_time_zone( $value ) {
	static $zones = null;
	if ( null === $zones ) {
		$zones = array(
			'UTC' => true,
			'GMT' => true,
		);
		foreach ( timezone_identifiers_list( DateTimeZone::ALL_WITH_BC ) as $zone ) {
			if ( false !== strpos( $zone, '/' ) ) {
				$zones[ $zone ] = true;
			}
		}
	}
	return is_string( $value ) && isset( $zones[ $value ] );
}

/**
 * Whether a leaf is a link address: an absolute address, a path on the site, or a mail, phone or
 * text-message link. Such a leaf is not text, but where it ends up in a link it is offered for
 * translation, so a page in another language can link somewhere else.
 *
 * @param mixed $value Leaf.
 * @return bool
 */
function swiftling_is_url_like( $value ) {
	return is_string( $value ) && strlen( $value ) < 2048 && ! swiftling_has_marker( $value )
		&& 1 === preg_match( '~^(?:(?:https?:)?//[^\s/]+|/(?!/)|(?:mailto|tel|sms):)\S*$~i', $value );
}

/**
 * Returns the marker the probe appends to a leaf: letters and digits only, so it survives
 * escaping, JSON, slugs and capitals.
 *
 * @param int $id Leaf number in the probe.
 * @return string
 */
function swiftling_marker( $id ) {
	return 'zqk' . $id . 'kqz';
}

/**
 * Whether a value already carries a probe marker.
 *
 * @param string $value Value.
 * @return bool
 */
function swiftling_has_marker( $value ) {
	return 1 === preg_match( '/zqk\d+kqz/i', $value );
}

/**
 * Adds a marker to a leaf. In HTML the marker goes after the last visible character, inside
 * the closing tags, so it lands in the element that holds the text.
 *
 * @param string $value Leaf.
 * @param int    $id    Leaf number in the probe.
 * @return string
 */
function swiftling_add_marker( $value, $id ) {
	$marker = swiftling_marker( $id );

	if ( false !== strpos( $value, '<' ) && preg_match( '~(?:\s*</[a-zA-Z][^>]*>|\s*<br\s*/?>|\s+)+$~', $value, $match, PREG_OFFSET_CAPTURE ) && $match[0][1] > 0 ) {
		return substr( $value, 0, $match[0][1] ) . $marker . substr( $value, $match[0][1] );
	}

	return $value . $marker;
}

/**
 * Walks a stored value down to its string leaves and returns it rebuilt from what the callback
 * returns. Arrays and objects keep their shape. A string that holds JSON or shortcodes comes back
 * untouched when nothing inside it changed.
 *
 * @param mixed    $value    Stored value: string, array or object.
 * @param callable $callback Receives ( string $leaf, string $path, string $rule ) and returns the new leaf.
 * @param string   $path     Path of the value inside its object, e.g. "meta/_elementor_data".
 * @param string   $source   Where the value comes from, for rule keys, e.g. "meta:_elementor_data".
 * @return mixed
 */
function swiftling_walk( $value, $callback, $path, $source ) {
	return swiftling_walk_node( $value, $callback, $path, $source, '', '', true );
}

/**
 * Walks one node of a stored value.
 *
 * @param mixed    $value    Node.
 * @param callable $callback Leaf callback.
 * @param string   $path     Path of the node.
 * @param string   $source   Where the value comes from.
 * @param string   $type     Nearest element type above the node.
 * @param string   $rel      Path from that element to the node, with list positions as "*".
 * @param bool     $is_root  Whether the node is the value itself.
 * @return mixed
 */
function swiftling_walk_node( $value, $callback, $path, $source, $type, $rel, $is_root ) {
	if ( is_string( $value ) ) {
		return swiftling_walk_string( $value, $callback, $path, $source, $type, $rel );
	}

	if ( ! is_array( $value ) && ! $value instanceof stdClass ) {
		return $value;
	}

	$is_object = is_object( $value );
	$items     = $is_object ? get_object_vars( $value ) : $value;

	if ( ! $is_root ) {
		$own_type = swiftling_element_type( $items );
		if ( '' !== $own_type ) {
			$type = $own_type;
			$rel  = '';
		}
	}

	$changed = false;
	foreach ( $items as $key => $item ) {
		if ( ! is_string( $item ) && ! is_array( $item ) && ! $item instanceof stdClass ) {
			continue;
		}
		$segment = is_int( $key ) ? swiftling_list_segment( $key, $item ) : swiftling_escape_segment( (string) $key );
		$new     = swiftling_walk_node(
			$item,
			$callback,
			$path . '/' . $segment,
			$source,
			$type,
			ltrim( $rel . '/' . ( is_int( $key ) ? '*' : swiftling_escape_segment( (string) $key ) ), '/' ),
			false
		);
		if ( $new !== $item ) {
			$items[ $key ] = $new;
			$changed       = true;
		}
	}

	if ( ! $changed ) {
		return $value;
	}

	return $is_object ? (object) $items : $items;
}

/**
 * Walks a string: JSON and shortcodes inside it are decoded, anything else is a leaf.
 *
 * @param string   $value    String.
 * @param callable $callback Leaf callback.
 * @param string   $path     Path of the string.
 * @param string   $source   Where the value comes from.
 * @param string   $type     Nearest element type above the string.
 * @param string   $rel      Path from that element to the string.
 * @return string
 */
function swiftling_walk_string( $value, $callback, $path, $source, $type, $rel ) {
	// A value the user chose as one text on the Themes & plugins screen, such as a tracking script
	// in a plugin's settings, or one a builder declares whole, as a template of an email with the
	// plugin's shortcodes for placeholders, is one leaf: what it holds is never split into JSON,
	// shortcodes or attributes, so its translation replaces it as a whole. So is a text from code,
	// which is translated whole, see swiftling_filter_gettext(): a plugin's note that names one of
	// its shortcodes, as "[ekit_site_title]", was cut into the texts around it, which never showed.
	if ( 'gettext' === $source || \SwiftLing\Packages\Settings::isWhole( $path ) || \SwiftLing\Builders\Registry::isWhole( $path ) ) {
		return call_user_func( $callback, $value, $path, swiftling_rule_key( $source, $type, $rel ) );
	}

	$trimmed = ltrim( $value );

	if ( '' !== $trimmed && ( '[' === $trimmed[0] || '{' === $trimmed[0] ) ) {
		$decoded = json_decode( $value );
		if ( is_array( $decoded ) || is_object( $decoded ) ) {
			$new = swiftling_walk_node( $decoded, $callback, $path . '/@json', $source, $type, $rel, false );
			return $new === $decoded ? $value : wp_json_encode( $new );
		}
	}

	$encoded = swiftling_decode_base64_json( $trimmed );
	if ( null !== $encoded ) {
		$new = swiftling_walk_node( $encoded, $callback, $path . '/@b64', $source, $type, $rel, false );
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Writes back what the builder stored as base64 JSON.
		return $new === $encoded ? $value : base64_encode( wp_json_encode( $new ) );
	}

	$with_brizy = swiftling_walk_brizy_texts( $value, $callback, $path, $source, $type, $rel );
	if ( null !== $with_brizy ) {
		return $with_brizy;
	}

	$with_shortcodes = swiftling_walk_shortcodes( $value, $callback, $path, $source );
	if ( null !== $with_shortcodes ) {
		return $with_shortcodes;
	}

	$with_attributes = swiftling_walk_html_attributes( $value, $callback, $path, $source, $type, $rel );
	if ( null !== $with_attributes ) {
		return $with_attributes;
	}

	return call_user_func( $callback, $value, $path, swiftling_rule_key( $source, $type, $rel ) );
}

/**
 * Returns the JSON a string holds as base64, which is how Brizy keeps what it prints and what
 * its editor saves, in the post meta "brizy-compiled-sections" and in "editor_data".
 *
 * Only a string that is base64 all through and decodes to a JSON array or object counts, so a
 * word or a code that happens to be valid base64 is no JSON and stays a leaf.
 *
 * @param string $value String, without leading space.
 * @return array|stdClass|null The decoded JSON, or null when the string holds none.
 */
function swiftling_decode_base64_json( $value ) {
	if ( strlen( $value ) < 16 || 1 !== preg_match( '~^[A-Za-z0-9+/]+={0,2}$~', $value ) ) {
		return null;
	}
	// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Reads what the builder stored as base64 JSON.
	$json = base64_decode( $value, true );
	if ( false === $json || '' === $json || ( '{' !== $json[0] && '[' !== $json[0] ) ) {
		return null;
	}
	$decoded = json_decode( $json );

	return is_array( $decoded ) || is_object( $decoded ) ? $decoded : null;
}

/**
 * Walks the HTML Brizy prints for a page, text by text:
 *
 * - every element it marks with data-brz-translate-text is a leaf, the HTML inside it;
 * - the title of a tab on a small screen, which Brizy prints a second time without the mark, is
 *   the leaf of the same title on a large screen, so the two are one text;
 * - every attribute it names data-brz-translatable-*, such as the message of a countdown, is a leaf.
 *
 * The rest of the section, its classes, its layout and its scripts, stays as it is, so a
 * translation cannot break what Brizy built.
 *
 * @param string   $value    String.
 * @param callable $callback Leaf callback.
 * @param string   $path     Path of the string.
 * @param string   $source   Where the value comes from.
 * @param string   $type     Nearest element type above the string.
 * @param string   $rel      Path from that element to the string.
 * @return string|null The rebuilt string, or null when it holds no text Brizy marked.
 */
function swiftling_walk_brizy_texts( $value, $callback, $path, $source, $type, $rel ) {
	if ( false === strpos( $value, 'data-brz-translat' ) ) {
		return null;
	}

	$paths   = array();
	$marked  = swiftling_walk_brizy_marked( $value, $callback, $path, $source, $type, $rel, $paths );
	$current = null === $marked ? $value : $marked;

	$tabs    = swiftling_walk_brizy_mobile_tabs( $current, $callback, $path, $source, $type, $rel, $paths );
	$current = null === $tabs ? $current : $tabs;

	$attributes = swiftling_walk_brizy_attributes( $current, $callback, $path, $source, $type, $rel );
	$current    = null === $attributes ? $current : $attributes;

	return null === $marked && null === $tabs && null === $attributes ? null : $current;
}

/**
 * Walks the elements Brizy marks with data-brz-translate-text, see swiftling_walk_brizy_texts().
 *
 * @param string   $value    String.
 * @param callable $callback Leaf callback.
 * @param string   $path     Path of the string.
 * @param string   $source   Where the value comes from.
 * @param string   $type     Nearest element type above the string.
 * @param string   $rel      Path from that element to the string.
 * @param string[] $paths    Receives the path of each text, by its HTML.
 * @return string|null The rebuilt string, or null when it holds no such element.
 */
function swiftling_walk_brizy_marked( $value, $callback, $path, $source, $type, $rel, array &$paths ) {
	if ( ! preg_match_all( '~<(div|span)\b[^>]*\sdata-brz-translate-text="1"[^>]*>~i', $value, $opens, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
		return null;
	}

	$result  = '';
	$offset  = 0;
	$changed = false;
	$index   = 0;

	foreach ( $opens as $open ) {
		$start = $open[0][1] + strlen( $open[0][0] );
		if ( $open[0][1] < $offset ) {
			continue;
		}

		// The closing tag that matches the opening one: the same tag opens and closes inside it too.
		$tag   = strtolower( $open[1][0] );
		$depth = 1;
		$end   = null;
		$from  = $start;
		while ( preg_match( '~<(/?)' . $tag . '\b[^>]*>~i', $value, $tag_match, PREG_OFFSET_CAPTURE, $from ) ) {
			$from = $tag_match[0][1] + strlen( $tag_match[0][0] );
			if ( '' !== $tag_match[1][0] ) {
				--$depth;
			} elseif ( '/>' !== substr( $tag_match[0][0], -2 ) ) {
				++$depth;
			}
			if ( 0 === $depth ) {
				$end = $tag_match[0][1];
				break;
			}
		}
		if ( null === $end ) {
			continue;
		}

		$inner = substr( $value, $start, $end - $start );
		if ( '' === swiftling_visible_text( $inner ) ) {
			continue;
		}

		$text_path = $path . '/@bz' . $index;
		if ( ! isset( $paths[ $inner ] ) ) {
			$paths[ $inner ] = $text_path;
		}
		$new = call_user_func( $callback, $inner, $text_path, swiftling_rule_key( $source, $type, ltrim( $rel . '/@brizy', '/' ) ) );
		++$index;
		if ( $new === $inner ) {
			continue;
		}
		$result .= substr( $value, $offset, $start - $offset ) . $new;
		$offset  = $end;
		$changed = true;
	}

	return $changed ? $result . substr( $value, $offset ) : ( $index > 0 ? $value : null );
}

/**
 * Walks the titles of tabs Brizy prints for small screens, see swiftling_walk_brizy_texts(). A title
 * is the leaf of the title with the same HTML on large screens, when there is one, so its
 * translation is the same text; a title that has no twin is a leaf of its own.
 *
 * @param string   $value    String.
 * @param callable $callback Leaf callback.
 * @param string   $path     Path of the string.
 * @param string   $source   Where the value comes from.
 * @param string   $type     Nearest element type above the string.
 * @param string   $rel      Path from that element to the string.
 * @param string[] $paths    Path of each marked text, by its HTML.
 * @return string|null The rebuilt string, or null when it holds no such title.
 */
function swiftling_walk_brizy_mobile_tabs( $value, $callback, $path, $source, $type, $rel, array $paths ) {
	if ( false === strpos( $value, 'brz-tabs__nav--mobile' ) || ! preg_match_all( '~(<div class="brz-tabs__nav--mobile[^"]*"><div class="brz-tabs__nav--button"><span>)([^<]+)(</span>)~', $value, $titles, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
		return null;
	}

	$result  = '';
	$offset  = 0;
	$changed = false;
	$index   = 0;

	foreach ( $titles as $title ) {
		$inner = $title[2][0];
		if ( '' === swiftling_visible_text( $inner ) ) {
			continue;
		}
		$start = $title[2][1];
		$new   = call_user_func( $callback, $inner, $paths[ $inner ] ?? $path . '/@bztab' . $index, swiftling_rule_key( $source, $type, ltrim( $rel . '/@brizy', '/' ) ) );
		++$index;
		if ( $new === $inner ) {
			continue;
		}
		$result .= substr( $value, $offset, $start - $offset ) . $new;
		$offset  = $start + strlen( $inner );
		$changed = true;
	}

	return $changed ? $result . substr( $value, $offset ) : ( $index > 0 ? $value : null );
}

/**
 * Walks the attributes Brizy names data-brz-translatable-*, see swiftling_walk_brizy_texts().
 *
 * @param string   $value    String.
 * @param callable $callback Leaf callback.
 * @param string   $path     Path of the string.
 * @param string   $source   Where the value comes from.
 * @param string   $type     Nearest element type above the string.
 * @param string   $rel      Path from that element to the string.
 * @return string|null The rebuilt string, or null when it holds no such attribute.
 */
function swiftling_walk_brizy_attributes( $value, $callback, $path, $source, $type, $rel ) {
	if ( ! preg_match_all( '~\sdata-brz-translatable-([a-z0-9-]+)="([^"]*)"~i', $value, $attributes, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
		return null;
	}

	$result  = '';
	$offset  = 0;
	$changed = false;
	$index   = 0;

	foreach ( $attributes as $attribute ) {
		$text = html_entity_decode( $attribute[2][0], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		if ( '' === trim( $text ) ) {
			continue;
		}
		$new = call_user_func( $callback, $text, $path . '/@bza' . $index, swiftling_rule_key( $source, $type, ltrim( $rel . '/@brizy-attribute', '/' ) ) );
		++$index;
		if ( $new === $text ) {
			continue;
		}
		$start   = $attribute[2][1];
		$result .= substr( $value, $offset, $start - $offset ) . esc_attr( $new );
		$offset  = $start + strlen( $attribute[2][0] );
		$changed = true;
	}

	return $changed ? $result . substr( $value, $offset ) : ( $index > 0 ? $value : null );
}

/**
 * Walks HTML without visible text whose text is in attributes: the alt text of an image, a title
 * or a label, as in the HTML a cover or image block saves around its image. Such HTML is no text
 * as a whole, so each of these attributes is a leaf of its own; the rest of the HTML stays as it is.
 * So is the address of an image, a video or audio, and of a link around them (src and href), so a
 * language can show another image or link elsewhere.
 *
 * So are the placeholder of a field and the text on a button, the value of a submit, button or reset
 * input; the value of any other field is what the form sends.
 *
 * Text attributes and addresses are numbered apart in their paths, as alt0, src0: the paths of
 * text attributes stay as they were before addresses became leaves, and so do their translations.
 * For the same reason placeholders, texts on buttons and texts with a quote inside, such as
 * "Anna's garden", which became leaves later, each have numbers of their own: placeholder0, value0,
 * altq0.
 *
 * HTML with visible text is a leaf as a whole, and its attributes are translated with it.
 *
 * @param string   $value    String.
 * @param callable $callback Leaf callback.
 * @param string   $path     Path of the string.
 * @param string   $source   Where the value comes from.
 * @param string   $type     Nearest element type above the string.
 * @param string   $rel      Path from that element to the string.
 * @return string|null The rebuilt string, or null when it is not HTML with text only in such attributes.
 */
function swiftling_walk_html_attributes( $value, $callback, $path, $source, $type, $rel ) {
	if ( false === strpos( $value, '<' ) || '' !== swiftling_visible_text( $value ) ) {
		return null;
	}
	if ( ! preg_match_all( '~(\s(alt|title|aria-label|placeholder|value|src|href)=)(["\'])([^"\']*|(?:(?!\3)[^<>])*)\3~i', $value, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
		return null;
	}

	$result  = '';
	$offset  = 0;
	$changed = false;
	$found   = false;
	$counts  = array(
		'text'        => 0,
		'address'     => 0,
		'placeholder' => 0,
		'value'       => 0,
		'quoted'      => 0,
	);
	foreach ( $matches as $match ) {
		$text  = html_entity_decode( $match[4][0], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$name  = strtolower( $match[2][0] );
		$group = in_array( $name, array( 'src', 'href' ), true ) ? 'address' : 'text';
		$later = swiftling_later_attribute_group( $value, $match[0][1], $name, $match[4][0] );
		if ( '' === $later ) {
			continue;
		}
		$found = true;
		$group = null === $later ? $group : $later;
		// Only addresses visitors see or follow; a marker in the address of a script or a style
		// would keep it from loading while the page is checked.
		if ( 'address' === $group && ! in_array( swiftling_html_tag_at( $value, $match[0][1] ), array( 'img', 'video', 'audio', 'source', 'a', 'iframe' ), true ) ) {
			continue;
		}
		$index = $counts[ $group ]++;
		$new   = '' === trim( $text ) ? $text : call_user_func( $callback, $text, $path . '/@' . $name . ( 'quoted' === $group ? 'q' : '' ) . $index, swiftling_rule_key( $source, $type, ltrim( $rel . '/@' . $name, '/' ) ) );
		if ( $new === $text ) {
			continue;
		}
		$start   = $match[4][1];
		$result .= substr( $value, $offset, $start - $offset ) . esc_attr( $new );
		$offset  = $start + strlen( $match[4][0] );
		$changed = true;
	}

	if ( ! $found ) {
		return null;
	}
	return $changed ? $result . substr( $value, $offset ) : $value;
}

/**
 * Returns the group an attribute of HTML is numbered in when it is one of those that became leaves
 * later, see swiftling_walk_html_attributes().
 *
 * These are read only in a tag of the page itself. A script or a comment can write HTML too, and
 * between the quotes of one of its attributes can be code, as in ' alt="' + name + '"'.
 *
 * @param string $html     HTML.
 * @param int    $position Byte offset of the attribute.
 * @param string $name     Name of the attribute, in lower case.
 * @param string $text     Its value, as written in the HTML.
 * @return string|null The group, an empty string when the attribute is no leaf, or null when it is none of these.
 */
function swiftling_later_attribute_group( $html, $position, $name, $text ) {
	$quoted = false !== strpbrk( $text, '"\'' );
	if ( ! $quoted && ! in_array( $name, array( 'placeholder', 'value' ), true ) ) {
		return null;
	}
	// An address with a quote inside is left as it is: it is as likely code, "javascript:open('x')".
	if ( in_array( $name, array( 'src', 'href' ), true ) ) {
		return '';
	}

	$tag = swiftling_html_tag_at( $html, $position );
	if ( '' === $tag || swiftling_is_in_script_or_comment( $html, $position ) ) {
		return '';
	}
	if ( 'value' === $name ) {
		$start = (int) strrpos( substr( $html, 0, $position ), '<' );
		$is    = 'input' === $tag && preg_match( '~\G<input\b(?:[^"\'<>]|"[^"]*"|\'[^\']*\')*?\stype\s*=\s*["\']?(?:submit|button|reset)\b~i', $html, $found, 0, $start );
		return $is ? 'value' : '';
	}
	return 'placeholder' === $name ? 'placeholder' : 'quoted';
}

/**
 * Whether a position in HTML is inside a script, a style or a comment.
 *
 * @param string $html     HTML.
 * @param int    $position Byte offset.
 * @return bool
 */
function swiftling_is_in_script_or_comment( $html, $position ) {
	$offset = 0;
	while ( preg_match( '~<(?:(script|style)\b|!--)~i', $html, $open, PREG_OFFSET_CAPTURE, $offset ) && $open[0][1] < $position ) {
		$end = stripos( $html, isset( $open[1] ) ? '</' . $open[1][0] : '-->', $open[0][1] );
		if ( false === $end || $end > $position ) {
			return true;
		}
		$offset = $end;
	}
	return false;
}

/**
 * Returns the name of the tag a position in HTML is inside, such as "img" for an attribute of an image.
 *
 * @param string $html     HTML.
 * @param int    $position Byte offset.
 * @return string Tag name in lower case, or an empty string outside a tag.
 */
function swiftling_html_tag_at( $html, $position ) {
	return 1 === preg_match( '~<([a-z][a-z0-9-]*)\b[^<>]*$~i', substr( $html, 0, $position ), $found ) ? strtolower( $found[1] ) : '';
}

/**
 * Walks a string that contains registered shortcodes. The text between shortcodes, every
 * attribute and every enclosed content become leaves; a shortcode is written again only when
 * something inside it changed.
 *
 * @param string   $value    String.
 * @param callable $callback Leaf callback.
 * @param string   $path     Path of the string.
 * @param string   $source   Where the value comes from.
 * @return string|null The rebuilt string, or null when the string holds no registered shortcode.
 */
function swiftling_walk_shortcodes( $value, $callback, $path, $source ) {
	global $shortcode_tags;

	if ( empty( $shortcode_tags ) || false === strpos( $value, '[' ) ) {
		return null;
	}

	$pattern = get_shortcode_regex();
	if ( ! preg_match_all( "/$pattern/", $value, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
		return null;
	}

	$result  = '';
	$offset  = 0;
	$changed = false;

	foreach ( $matches as $index => $match ) {
		$whole = $match[0][0];
		$start = $match[0][1];

		// Text before this shortcode.
		$before  = substr( $value, $offset, $start - $offset );
		$result .= swiftling_walk_text_segment( $before, $callback, $path . '/@t' . $index, $source, $changed );
		$offset  = $start + strlen( $whole );

		// [[tag]] is an escaped shortcode, shown literally.
		if ( '[' === $match[1][0] && ']' === $match[6][0] ) {
			$result .= $whole;
			continue;
		}

		$tag   = $match[2][0];
		$attrs = shortcode_parse_atts( $match[3][0] );
		$attrs = is_array( $attrs ) ? $attrs : array();
		$base  = $path . '/@sc' . $index;

		$new_attrs = array();
		foreach ( $attrs as $name => $attr ) {
			// An attribute that names what the shortcode has to find is no leaf: a marker in it would
			// keep the shortcode from finding it, and the page would show nothing of it.
			if ( ! is_string( $attr ) || ( is_string( $name ) && swiftling_skip_shortcode_attribute( $name ) ) ) {
				$new_attrs[ $name ] = $attr;
				continue;
			}
			$new_attrs[ $name ] = swiftling_walk_string( $attr, $callback, $base . '/' . swiftling_escape_segment( (string) $name ), $source, $tag, 'attr/' . ( is_int( $name ) ? '*' : $name ) );
		}

		$content     = $match[5][0];
		$has_closing = false !== strpos( $whole, '[/' . $tag . ']' );
		$new_content = '' === $content ? '' : swiftling_walk_string( $content, $callback, $base . '/content', $source, $tag, 'content' );

		if ( $new_attrs === $attrs && $new_content === $content ) {
			$result .= $whole;
			continue;
		}

		$changed = true;
		$result .= '[' . $tag;
		foreach ( $new_attrs as $name => $attr ) {
			$attr    = str_replace( '"', '&quot;', (string) $attr );
			$result .= is_int( $name ) ? ' "' . $attr . '"' : ' ' . $name . '="' . $attr . '"';
		}
		$result .= ( $has_closing ? ']' . $new_content . '[/' . $tag . ']' : ( '/' === $match[4][0] ? ' /]' : ']' ) );
	}

	$result .= swiftling_walk_text_segment( substr( $value, $offset ), $callback, $path . '/@t' . count( $matches ), $source, $changed );

	return $changed ? $result : $value;
}

/**
 * Whether an attribute of a shortcode names what the shortcode has to find, instead of holding
 * text a visitor reads: the id of a form or a post, a list of ids, a key, a slug or a hash, and
 * the class or the style the theme matches. Such a value is left as it is, as the address of a
 * script or a style is in swiftling_walk_html_attributes(): a marker in it keeps the shortcode
 * from finding what it names, so the page a check looks at shows nothing of it, and the check
 * finds none of its texts.
 *
 * Attributes that hold text, such as a title or a label, stay leaves. A value that only looks
 * like a setting is left alone by swiftling_is_text_like() anyway, also inside a block, where what
 * the block saved between its tags counts as text but the attributes of a shortcode only by look,
 * see swiftling_is_declared_text(). This rule is about the names: an identifier can look like a
 * word, as a form named "contact".
 *
 * @param string $name Attribute name, as shortcode_parse_atts() returns it, in lower case.
 * @return bool
 */
function swiftling_skip_shortcode_attribute( $name ) {
	return 1 === preg_match( '/(?:^|[_-])(?:ids?|keys?|slugs?|hash|uid|uuid|guid|class|style)$/i', $name );
}

/**
 * Walks the text between shortcodes.
 *
 * @param string   $text     Text segment.
 * @param callable $callback Leaf callback.
 * @param string   $path     Path of the segment.
 * @param string   $source   Where the value comes from.
 * @param bool     $changed  Set to true when the segment changed.
 * @return string
 */
function swiftling_walk_text_segment( $text, $callback, $path, $source, &$changed ) {
	if ( '' === trim( $text ) ) {
		return $text;
	}
	$new = call_user_func( $callback, $text, $path, swiftling_rule_key( $source, 'shortcode-text', '' ) );
	if ( $new !== $text ) {
		$changed = true;
	}
	return $new;
}

/**
 * Returns the type of an element in a builder's data, when the node carries one.
 *
 * Builders name the kind of each element in a field next to its settings: "widgetType" in
 * Elementor, "blockName" in blocks, "type" in Beaver Builder settings, "name" in Bricks. The type
 * only groups what the probe learns; the probe works without it.
 *
 * @param array $node Array or object properties.
 * @return string
 */
function swiftling_element_type( $node ) {
	foreach ( array( 'widgetType', 'blockName', 'elType', 'type', 'name' ) as $key ) {
		if ( isset( $node[ $key ] ) && is_string( $node[ $key ] ) && preg_match( '~^[a-z][a-z0-9_\-/]{0,60}$~i', $node[ $key ] ) ) {
			return $node[ $key ];
		}
	}
	return '';
}

/**
 * Returns the path segment of a list item: its id when it has one, so the path survives
 * reordering, otherwise its position.
 *
 * @param int   $key  Position.
 * @param mixed $item List item.
 * @return string
 */
function swiftling_list_segment( $key, $item ) {
	$props = is_object( $item ) ? get_object_vars( $item ) : $item;
	if ( is_array( $props ) ) {
		foreach ( array( 'id', '_id' ) as $id_key ) {
			if ( isset( $props[ $id_key ] ) && ( is_string( $props[ $id_key ] ) || is_int( $props[ $id_key ] ) ) && '' !== (string) $props[ $id_key ] ) {
				return '#' . swiftling_escape_segment( (string) $props[ $id_key ] );
			}
		}
	}
	return (string) $key;
}

/**
 * Escapes a key for use in a path.
 *
 * @param string $key Key.
 * @return string
 */
function swiftling_escape_segment( $key ) {
	return str_replace( array( '%', '/' ), array( '%25', '%2F' ), $key );
}

/**
 * Builds a rule key, shortened with a hash when it would not fit the rules table.
 *
 * @param string $source Where the value comes from.
 * @param string $type   Element type.
 * @param string $rel    Path from the element to the leaf.
 * @return string
 */
function swiftling_rule_key( $source, $type, $rel ) {
	$key = $source . '|' . $type . '|' . $rel;
	return strlen( $key ) > 191 ? substr( $key, 0, 150 ) . '|' . md5( $key ) : $key;
}
