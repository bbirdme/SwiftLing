<?php
/**
 * ACPT (Advanced Custom Post Types).
 *
 * @package SwiftLing
 */

declare( strict_types=1 );

namespace SwiftLing\Builders;

defined( 'ABSPATH' ) || exit;

/**
 * ACPT, Lite and Pro: the fields of posts and terms.
 *
 * Checked in ACPT Lite 2.1.4 (built from ACPT 2.1.12). ACPT keeps the value of a field in the meta
 * of its post or term, under the name of its box and field ("member_details_quote"), and reads it
 * with get_post_meta() and get_term_meta() (Meta::fetch() in src/Utils/Data/Meta.php), so the probe
 * finds a value where a page shows it, through ACPT's shortcode, a builder's custom field tag or a
 * theme. Beside every value ACPT stores two keys of its own, "<name>_type" with the type of the field
 * ("Text") and "<name>_id" with its ID, and looks the field up by them when it shows the value.
 *
 * This class adds what ACPT declares, read with its public functions, which Lite and Pro share
 * (get_acpt_meta_group_objects(), see docs.acpt.io):
 *
 * - "<name>_type" and "<name>_id" are never text. A page check marked the type "Text" as a text, so
 *   ACPT found no field for it and its shortcode stopped the page with a fatal error;
 * - a text, textarea or editor field is text, also one word in lowercase, and the editor of a post
 *   lists it also when the page does not show it;
 * - the value of a choice, a number or a date is never text: a theme compares a choice with a fixed
 *   string, so a translated value would break the page.
 *
 * Fields of other types, the rows of a repeater or of flexible content, and the option pages of
 * ACPT Pro are left to the probe, as any other value: they were not checked.
 */
class Acpt extends Builder {
	/**
	 * Field types whose value is text as a whole.
	 */
	private const TEXT_TYPES = array( 'Text', 'Textarea', 'Editor' );

	/**
	 * Field types whose value never is text: choices, numbers, dates and times, colours, the IDs of
	 * posts, terms and files.
	 */
	private const NO_TEXT_TYPES = array(
		'Select',
		'SelectMulti',
		'Checkbox',
		'Radio',
		'Toggle',
		'Number',
		'Range',
		'Rating',
		'Date',
		'DateTime',
		'DateRange',
		'Time',
		'Color',
		'ID',
		'Image',
		'Gallery',
		'File',
		'Video',
		'Audio',
		'PostObject',
		'PostObjectMulti',
		'TermObject',
		'TermObjectMulti',
		'User',
		'UserMulti',
	);

	/**
	 * The keys ACPT stores beside every value, with the type and the ID of its field.
	 */
	private const FIELD_KEYS = array( '_type', '_id' );

	/**
	 * Every field by its meta key: type, label and the label of its box. Null until read.
	 *
	 * @var array<string, array{type: string, label: string, box: string}>|null
	 */
	private $fields = null;

	/**
	 * Whether the fields are being read, so a value ACPT reads meanwhile is left to the probe.
	 *
	 * @var bool
	 */
	private $reading = false;

	/**
	 * Returns the builder's ID.
	 */
	public function id(): string {
		return 'acpt';
	}

	/**
	 * Returns the builder's name.
	 */
	public function name(): string {
		return 'ACPT';
	}

	/**
	 * Whether ACPT, Lite or Pro, is active.
	 */
	public function isActive(): bool {
		return function_exists( 'get_acpt_meta_group_objects' );
	}

	/**
	 * Fields do not build a page: the editor names only the builders that lay a page out.
	 *
	 * @param int $post_id Post ID.
	 */
	public function isUsed( int $post_id ): bool { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Same answer for every post.
		return false;
	}

	/**
	 * Whether ACPT declares a stored value of a post or a term as text, from the type of its field.
	 * See Builder::fieldHoldsText().
	 *
	 * @param string $owner Object key of the value.
	 * @param string $path  Path of the value inside its object.
	 */
	public function fieldHoldsText( string $owner, string $path ): ?bool {
		$found = $this->storedField( $owner, $path );
		if ( null === $found ) {
			return null;
		}
		list( $field, $rest ) = $found;
		if ( null === $field ) {
			return false;
		}
		if ( in_array( $field['type'], self::TEXT_TYPES, true ) ) {
			return '' === $rest ? true : null;
		}
		return in_array( $field['type'], self::NO_TEXT_TYPES, true ) ? false : null;
	}

	/**
	 * Returns the label of the field a stored value belongs to, with its box: "Member details › Quote".
	 *
	 * @param string $owner Object key of the value.
	 * @param string $path  Path of the value inside its object.
	 */
	public function fieldLabel( string $owner, string $path ): string {
		$found = $this->storedField( $owner, $path );
		if ( null === $found || null === $found[0] ) {
			return '';
		}
		$field = $found[0];
		return '' !== $field['box'] ? $field['box'] . ' › ' . $field['label'] : $field['label'];
	}

	/**
	 * Returns the texts of a post's text fields, as ACPT reads them, so the editor lists also those
	 * its page does not show. See Builder::listTexts().
	 *
	 * @param array $subject Subject, see swiftling_subject().
	 */
	public function listTexts( array $subject ): array {
		if ( 'post' !== $subject['kind'] || ! $subject['post'] instanceof \WP_Post ) {
			return array();
		}
		$post = $subject['post'];
		$keys = array();
		foreach ( $this->groups(
			array(
				'belongsTo' => 'customPostType',
				'find'      => $post->post_type,
			)
		) as $group ) {
			foreach ( $this->groupFields( $group ) as $key => $field ) {
				if ( in_array( $field['type'], self::TEXT_TYPES, true ) ) {
					$keys[ $key ] = $field;
				}
			}
		}
		if ( ! $keys ) {
			return array();
		}

		$leaves = swiftling_collect(
			static function () use ( $post, $keys ) {
				foreach ( array_keys( $keys ) as $key ) {
					get_post_meta( $post->ID, (string) $key, true );
				}
			}
		);

		$texts = array();
		foreach ( $leaves as $leaf ) {
			$found = $this->storedField( $leaf['o'], $leaf['p'] );
			if ( null === $found || null === $found[0] || '' !== $found[1] || ! in_array( $found[0]['type'], self::TEXT_TYPES, true ) ) {
				continue;
			}
			$value = (string) $leaf['v'];
			if ( 1 !== preg_match( '/\p{L}/u', $value ) ) {
				continue;
			}
			$texts[] = array(
				'o'     => $leaf['o'],
				'p'     => $leaf['p'],
				'v'     => $value,
				'r'     => $leaf['r'],
				'kind'  => 'Text' === $found[0]['type'] ? 'text' : 'paragraph',
				'place' => $this->fieldLabel( $leaf['o'], $leaf['p'] ),
			);
		}
		return $texts;
	}

	/**
	 * Returns ACPT's field groups, as its public function returns them.
	 *
	 * @param array $args Filter of the groups, as belongsTo and find.
	 * @return array<int, object>
	 */
	protected function groups( array $args = array() ): array {
		$groups = $args ? get_acpt_meta_group_objects( $args ) : get_acpt_meta_group_objects();
		return is_array( $groups ) ? $groups : array();
	}

	/**
	 * Returns the field a stored value belongs to, and the path of the value inside the field's
	 * value. Only values of posts and terms.
	 *
	 * @param string $owner Object key of the value.
	 * @param string $path  Path of the value inside its object.
	 * @return array{0: array|null, 1: string}|null The field, or null for a key ACPT stores beside a
	 *         value (its type or ID); null when the value is no field of ACPT.
	 */
	private function storedField( string $owner, string $path ): ?array {
		if ( ( 0 !== strpos( $owner, 'post:' ) && 0 !== strpos( $owner, 'term:' ) ) || 1 !== preg_match( '~^meta/([^/]+)(?:/(.*))?$~', $path, $parts ) ) {
			return null;
		}
		$fields = $this->fields();
		// The meta key as swiftling_meta_path() wrote it, see swiftling_escape_segment().
		$key = str_replace( array( '%2F', '%25' ), array( '/', '%' ), $parts[1] );
		// A second value of the same key is "@1"; the path inside the value follows it.
		$rest = isset( $parts[2] ) ? (string) preg_replace( '~^@\d+(?:/|$)~', '', $parts[2] ) : '';
		if ( isset( $fields[ $key ] ) ) {
			return array( $fields[ $key ], $rest );
		}
		foreach ( self::FIELD_KEYS as $suffix ) {
			$length = strlen( $suffix );
			if ( strlen( $key ) > $length && substr( $key, -$length ) === $suffix && isset( $fields[ substr( $key, 0, -$length ) ] ) ) {
				return array( null, $rest );
			}
		}
		return null;
	}

	/**
	 * Returns every field of ACPT by its meta key, read once per request.
	 *
	 * @return array<string, array{type: string, label: string, box: string}>
	 */
	private function fields(): array {
		if ( null !== $this->fields ) {
			return $this->fields;
		}
		if ( $this->reading ) {
			return array();
		}
		$this->reading = true;
		try {
			$fields = array();
			foreach ( $this->groups() as $group ) {
				$fields += $this->groupFields( $group );
			}
			$this->fields = $fields;
		} finally {
			$this->reading = false;
		}
		return $this->fields;
	}

	/**
	 * Returns the fields of a group by meta key, from its boxes.
	 *
	 * @param object|array $group Group, as get_acpt_meta_group_objects() returns it.
	 * @return array<string, array{type: string, label: string, box: string}>
	 */
	private function groupFields( $group ): array {
		$group  = (array) $group;
		$fields = array();
		foreach ( isset( $group['boxes'] ) && is_array( $group['boxes'] ) ? $group['boxes'] : array() as $box ) {
			$box = (array) $box;
			foreach ( isset( $box['fields'] ) && is_array( $box['fields'] ) ? $box['fields'] : array() as $field ) {
				$field = (array) $field;
				$key   = isset( $field['db_name'] ) ? (string) $field['db_name'] : '';
				if ( '' === $key && isset( $box['name'], $field['name'] ) ) {
					$key = $box['name'] . '_' . $field['name'];
				}
				if ( '' === $key || empty( $field['type'] ) ) {
					continue;
				}
				$fields[ $key ] = array(
					'type'  => (string) $field['type'],
					'label' => isset( $field['label'] ) && '' !== (string) $field['label'] ? (string) $field['label'] : (string) ( $field['name'] ?? $key ),
					'box'   => isset( $box['label'] ) ? (string) $box['label'] : '',
				);
			}
		}
		return $fields;
	}
}
