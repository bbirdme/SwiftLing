<?php
/**
 * MailPoet: the names of its lists and the labels and choices of its custom fields in the language of
 * the page, and the language a visitor subscribed in.
 *
 * @package SwiftLing
 */

declare( strict_types=1 );

namespace SwiftLing\Builders;

defined( 'ABSPATH' ) || exit;

/**
 * MailPoet, apart from its forms, which are in SwiftLing\Forms\MailPoet. The plugin keeps its lists
 * and custom fields in tables of its own and shows them in two places: in its forms, and on the page
 * where a subscriber manages a subscription. It shows a list by its name, and on that page with the
 * description it has for visitors; a custom field by its label, and a field with choices by the values
 * of its choices, which are also what it keeps with the subscriber. Those texts are "mailpoet:strings",
 * offered once on a subject of their own, see readMoreTexts(), at paths such as "mailpoet/list_4/name"
 * or "mailpoet/field_1/choice/Roses": a choice by its value, so its translation follows it wherever the
 * plugin shows it.
 *
 * - The page to manage a subscription: the plugin hands its fields to the filter
 *   mailpoet_manage_subscription_page_form_fields before it renders them, so the labels and the lists
 *   are translated there, see translateManageFields().
 * - A list in a form: the plugin reads the name from its table as it renders the form, past any filter.
 * - A choice, in a form or on the page: the plugin prints the value of the choice as its text, and
 *   finds the choice a subscriber made by that value.
 *
 * So a list in a form and every choice are translated in the HTML the plugin rendered, see
 * translateNames(): only the text a visitor reads, never the value sent with the form, so the choice
 * of a subscriber who chose in German is kept as the site's owner wrote it, as every other's. The
 * plugin renders those the same way every time, with its own classes, and names a field by its ID: as
 * "data[cf_1]" in a form, and on the page with a code that holds it, see fieldId().
 *
 * A visitor who subscribes through a form gets the name of the language of the page as a tag, see
 * tagLanguage(): the plugin keeps no language of a subscriber. A tag of another of the site's languages
 * is taken off, so a subscriber has the language of the latest form they used. The free plugin sends no
 * newsletter to a tag: a segment by a tag finds no one without MailPoet Premium (its
 * Filters/SubscriberTag.php). With the free plugin, the site's owner filters the subscribers by the tag
 * and adds them to a list of the language, which a newsletter is sent to.
 *
 * The email asking to confirm a subscription is in the language of the visitor too, with a version of the
 * plugin after 5.48, see MailPoetConfirmation. Before the plugin's settings are saved, it writes its own
 * texts, in the language of the page the form was sent from; saving them stores the text of that email
 * in the language of the screen, as the site's owner's own, which is then translated here. The pages the
 * plugin shows after a link of an email are pages of the site, in the language of their address: its
 * texts that its language pack lacks are found by a recording, as on any page.
 *
 * Checked against the code of MailPoet 5.48 (the free plugin), in tests/MailPoetTest.php, and by hand on
 * a site with the plugin.
 */
class MailPoet extends SettingsTexts {
	/**
	 * The object key of the plugin's texts, where they are in its map, and their source for rule keys.
	 */
	const OWNER = 'mailpoet:strings';
	const BASE  = 'mailpoet';
	const RULE  = 'mailpoet:string';

	/**
	 * The types of the plugin's custom fields that have choices.
	 */
	const CHOICES = array( 'select', 'radio', 'checkbox' );

	/**
	 * The name the plugin gives a custom field: "cf_1" in a form, or "form_field_" and a code that ends
	 * in "_cf_1" on the page to manage a subscription.
	 */
	const FIELD_NAME = 'name="data\[(cf_\d+|form_field_[A-Za-z0-9+\/=]+)\]"';

	/**
	 * The plugin's lists and custom fields, read once a request.
	 *
	 * @var array{lists: array<int, array{name: string, description: string}>, fields: array<int, array{name: string, type: string, label: string, choices: string[]}>}|null
	 */
	private static $rows = null;

	/**
	 * Returns the class's ID.
	 */
	public function id(): string {
		return 'mailpoet-lists';
	}

	/**
	 * Returns the plugin's name, as the screens show it.
	 */
	public function name(): string {
		return 'MailPoet';
	}

	/**
	 * Whether the plugin is on the site.
	 */
	public function isActive(): bool {
		return defined( 'MAILPOET_VERSION' ) && class_exists( '\\MailPoet\\DI\\ContainerWrapper' );
	}

	/**
	 * Whether a post is built with the plugin: none is.
	 *
	 * @param int $post_id Post ID.
	 */
	public function isUsed( int $post_id ): bool { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Required by the base class.
		return false;
	}

	/**
	 * Hooks where the plugin shows its lists and fields, and where a visitor has subscribed.
	 */
	public function register(): void {
		self::$rows = null;
		MailPoetConfirmation::forget();
		add_filter( 'mailpoet_confirmation_email', array( MailPoetConfirmation::class, 'translate' ), 10, 3 );
		add_action( 'shutdown', array( MailPoetConfirmation::class, 'tagSubscribers' ) );
		add_filter( 'swiftling_machine_items', array( $this, 'keepPlaceholders' ) );
		add_filter( 'mailpoet_manage_subscription_page_form_fields', array( $this, 'translateManageFields' ) );
		// After the plugin puts the page to manage a subscription in the content (10).
		add_filter( 'the_content', array( $this, 'translatePage' ), 11 );
		add_action( 'mailpoet_subscription_after_subscribe', array( $this, 'tagLanguage' ), 10, 1 );
	}

	/**
	 * The plugin keeps no texts in WordPress options.
	 *
	 * @return array<string, string[]>
	 */
	protected function textOptions(): array {
		return array();
	}

	/**
	 * Returns the key of the subject of the plugin's lists and custom fields.
	 */
	protected function settingsSubject(): string {
		return 'mailpoet-lists';
	}

	/**
	 * Returns the sentence the editor shows above the texts.
	 */
	protected function settingsNote(): string {
		return __( 'The names of the MailPoet lists and the labels and choices of its custom fields, as its forms and the page to manage a subscription show them, and the email asking to confirm a subscription. A choice a subscriber makes is kept as you wrote it, in every language. Keep every shortcode of the email, such as [activation_link].', 'swiftling' );
	}

	/**
	 * Returns the subject of the lists and custom fields, for the Templates screen.
	 *
	 * @return array
	 */
	public function subjects(): array {
		return array(
			array(
				'title'       => $this->name(),
				'description' => __( 'Lists, custom fields and the confirmation email of MailPoet.', 'swiftling' ),
				'subjects'    => array(
					array(
						'key'         => $this->settingsSubject(),
						'title'       => __( 'Lists, custom fields and confirmation email', 'swiftling' ),
						'description' => __( 'Texts visitors read', 'swiftling' ),
					),
				),
			),
		);
	}

	/**
	 * Reads the names of the lists and the labels and choices of the custom fields, for their subject.
	 */
	protected function readMoreTexts(): void {
		foreach ( self::strings() as $path => $value ) {
			self::text( $path, $value );
		}
	}

	/**
	 * Returns the plugin's lists and custom fields: the lists a visitor can choose, not those the plugin
	 * fills itself, such as its list of WordPress users, nor those in its bin.
	 *
	 * @return array{lists: array<int, array{name: string, description: string}>, fields: array<int, array{name: string, type: string, label: string, choices: string[]}>}
	 */
	private static function rows(): array {
		if ( null !== self::$rows ) {
			return self::$rows;
		}
		global $wpdb;
		$rows = array(
			'lists'  => array(),
			'fields' => array(),
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table of lists, once a request.
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE type = 'default' AND deleted_at IS NULL ORDER BY id", $wpdb->prefix . 'mailpoet_segments' ), ARRAY_A ) as $row ) {
			$rows['lists'][ (int) $row['id'] ] = array(
				'name'        => (string) $row['name'],
				// The plugin's table has the description for visitors since its migration of May 2026; older ones have none.
				'description' => (string) ( $row['public_description'] ?? '' ),
			);
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table of custom fields, once a request.
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, name, type, params FROM %i ORDER BY id', $wpdb->prefix . 'mailpoet_custom_fields' ), ARRAY_A ) as $row ) {
			$params  = maybe_unserialize( (string) $row['params'] );
			$params  = is_array( $params ) ? $params : array();
			$choices = array();
			if ( in_array( (string) $row['type'], self::CHOICES, true ) && isset( $params['values'] ) && is_array( $params['values'] ) ) {
				foreach ( $params['values'] as $choice ) {
					if ( is_array( $choice ) && isset( $choice['value'] ) && is_string( $choice['value'] ) && '' !== trim( $choice['value'] ) ) {
						$choices[] = $choice['value'];
					}
				}
			}
			$rows['fields'][ (int) $row['id'] ] = array(
				'name'    => (string) $row['name'],
				'type'    => (string) $row['type'],
				// The plugin shows a field without a label by its name.
				'label'   => isset( $params['label'] ) && is_string( $params['label'] ) && '' !== trim( $params['label'] ) ? $params['label'] : (string) $row['name'],
				'choices' => $choices,
			);
		}
		self::$rows = $rows;
		return $rows;
	}

	/**
	 * Returns the name of a custom field, as the plugin's screens show it, or an empty string for none.
	 *
	 * @param int $field_id Custom field ID.
	 */
	public static function fieldName( int $field_id ): string {
		return self::rows()['fields'][ $field_id ]['name'] ?? '';
	}

	/**
	 * Returns the texts of the lists and custom fields by their paths below the plugin's base.
	 *
	 * @return array<string, string>
	 */
	private static function strings(): array {
		$rows    = self::rows();
		$strings = array();
		foreach ( $rows['lists'] as $id => $list ) {
			$strings[ 'list_' . $id . '/name' ]        = $list['name'];
			$strings[ 'list_' . $id . '/description' ] = $list['description'];
		}
		foreach ( $rows['fields'] as $id => $field ) {
			$strings[ 'field_' . $id . '/label' ] = $field['label'];
			foreach ( $field['choices'] as $choice ) {
				$strings[ self::choicePath( $id, $choice ) ] = $choice;
			}
		}
		return array_filter(
			array_merge( $strings, MailPoetConfirmation::texts() ),
			static function ( $value ) {
				return '' !== trim( $value );
			}
		);
	}

	/**
	 * Returns the path of a choice of a custom field below the plugin's base: by its value.
	 *
	 * @param int    $field_id Custom field ID.
	 * @param string $value    The choice's value.
	 */
	private static function choicePath( int $field_id, string $value ): string {
		return 'field_' . $field_id . '/choice/' . swiftling_escape_segment( $value );
	}

	/**
	 * Returns a text of the plugin in the mode of the moment: in a language its translation, in a page
	 * check with a marker, and noted where texts are being read.
	 *
	 * @param string $path  Path below the plugin's base.
	 * @param string $value The text, as the plugin keeps it.
	 */
	public static function text( string $path, string $value ): string {
		$text = swiftling_transform_text( self::OWNER, self::BASE . '/' . $path, self::RULE, $value );
		return is_string( $text ) ? $text : $value;
	}

	/**
	 * Returns the name of a list in the mode of the moment, or a name of no list as it is.
	 *
	 * @param string $name The list's name, as the plugin keeps it.
	 */
	public static function listName( string $name ): string {
		foreach ( self::rows()['lists'] as $id => $list ) {
			if ( $list['name'] === $name ) {
				return self::text( 'list_' . $id . '/name', $name );
			}
		}
		return $name;
	}

	/**
	 * Keeps the shortcodes of the plugin's emails as they are when a text goes to machine translation.
	 *
	 * @param mixed $items Texts sent, by key.
	 * @return mixed
	 */
	public function keepPlaceholders( $items ) {
		return Templates::keepPlaceholders( $items, MailPoetConfirmation::PLACEHOLDER );
	}

	/**
	 * Whether texts are being shown in a language or checked: the modes in which the plugin's texts change.
	 */
	private static function changes(): bool {
		return in_array( swiftling_mode(), array( 'translate', 'probe' ), true );
	}

	/**
	 * Returns the fields of the page to manage a subscription with the labels of the custom fields and
	 * the names of the lists, with what a visitor reads of each, in the language of the page. The values
	 * of choices, and the choices the subscriber made, stay: the choices are translated in the HTML the
	 * plugin renders, see translatePage().
	 *
	 * @param mixed $fields The fields, as the plugin hands them.
	 * @return mixed
	 */
	public function translateManageFields( $fields ) {
		if ( ! is_array( $fields ) || ! self::changes() ) {
			return $fields;
		}
		$rows = self::rows();
		foreach ( $fields as $index => $field ) {
			if ( ! is_array( $field ) || ! isset( $field['params'] ) || ! is_array( $field['params'] ) ) {
				continue;
			}
			$id = isset( $field['id'] ) && is_string( $field['id'] ) && preg_match( '/^cf_(\d+)$/', $field['id'], $found ) ? (int) $found[1] : 0;
			if ( isset( $rows['fields'][ $id ], $field['params']['label'] ) && $field['params']['label'] === $rows['fields'][ $id ]['label'] ) {
				$fields[ $index ]['params']['label'] = self::text( 'field_' . $id . '/label', $field['params']['label'] );
			}
			if ( 'segment' !== ( $field['type'] ?? '' ) || ! isset( $field['params']['values'] ) || ! is_array( $field['params']['values'] ) ) {
				continue;
			}
			foreach ( $field['params']['values'] as $at => $list ) {
				$list_id = is_array( $list ) && isset( $list['id'] ) ? (int) $list['id'] : 0;
				if ( ! isset( $rows['lists'][ $list_id ] ) ) {
					continue;
				}
				foreach ( array(
					'name'               => 'name',
					'public_description' => 'description',
				) as $key => $part ) {
					if ( isset( $list[ $key ] ) && is_string( $list[ $key ] ) && '' !== trim( $list[ $key ] ) && $list[ $key ] === $rows['lists'][ $list_id ][ $part ] ) {
						$fields[ $index ]['params']['values'][ $at ][ $key ] = self::text( 'list_' . $list_id . '/' . $part, $list[ $key ] );
					}
				}
			}
		}
		return $fields;
	}

	/**
	 * Returns the page to manage a subscription with the choices of its custom fields in the language of
	 * the page. Other HTML stays as it is.
	 *
	 * @param mixed $html The content of a page.
	 * @return mixed
	 */
	public function translatePage( $html ) {
		if ( ! is_string( $html ) || false === strpos( $html, 'value="mailpoet_subscription_update"' ) ) {
			return $html;
		}
		return self::translateNames( $html );
	}

	/**
	 * Returns HTML the plugin rendered with the names of the lists a form offers and the choices of its
	 * custom fields in the mode of the moment: only the text a visitor reads, in the markup the plugin
	 * renders them in, and only where the text is still the original, so the same HTML can pass twice.
	 * The value of a choice stays, and so does the choice a subscriber made.
	 *
	 * @param string $html HTML with forms or the page of the plugin.
	 */
	public static function translateNames( string $html ): string {
		if ( ! self::changes() || false === strpos( $html, 'mailpoet_' ) ) {
			return $html;
		}
		$rows = self::rows();

		// A list a form offers: a checkbox with the list's ID as its value.
		$html = (string) preg_replace_callback(
			'#(<input type="checkbox" class="mailpoet_checkbox" id="mailpoet_segment_\d+"[^>]*?\svalue="(\d+)"[^>]*/> )([^<]*)(</label>)#',
			static function ( $found ) use ( $rows ) {
				$list = $rows['lists'][ (int) $found[2] ] ?? null;
				if ( null === $list || ! self::isText( $found[3], $list['name'] ) ) {
					return $found[0];
				}
				return $found[1] . esc_html( self::text( 'list_' . (int) $found[2] . '/name', $list['name'] ) ) . $found[4];
			},
			$html
		);

		// The choices of a dropdown.
		$html = (string) preg_replace_callback(
			'#(<select\b[^>]*\s' . self::FIELD_NAME . '[^>]*>)(.*?)(</select>)#s',
			static function ( $found ) use ( $rows ) {
				$id = self::fieldId( $found[2] );
				if ( ! isset( $rows['fields'][ $id ] ) ) {
					return $found[0];
				}
				$options = (string) preg_replace_callback(
					'#(<option value="([^"]+)"[^>]*>)([^<]*)(</option>)#',
					static function ( $option ) use ( $id ) {
						return $option[1] . self::choice( $id, $option[2], $option[3], false ) . $option[4];
					},
					$found[3]
				);
				return $found[1] . $options . $found[4];
			},
			$html
		);

		// The choices of radio buttons, and the one text of a checkbox, which is sent as 1.
		return (string) preg_replace_callback(
			'#(<input type="(radio|checkbox)" class="mailpoet_(?:radio|checkbox)"[^>]*?\s' . self::FIELD_NAME . '[^>]*?\svalue="([^"]*)"[^>]*/> )(.*?)(</label>)#s',
			static function ( $found ) use ( $rows ) {
				$id = self::fieldId( $found[3] );
				if ( ! isset( $rows['fields'][ $id ] ) ) {
					return $found[0];
				}
				if ( 'radio' === $found[2] ) {
					return $found[1] . self::choice( $id, $found[4], $found[5], false ) . $found[6];
				}
				$text = $rows['fields'][ $id ]['choices'][0] ?? '';
				return $found[1] . ( '' !== $text ? self::choice( $id, esc_attr( $text ), $found[5], true ) : $found[5] ) . $found[6];
			},
			$html
		);
	}

	/**
	 * Returns the ID of a custom field from the name the plugin gave it, or 0 for another field.
	 *
	 * @param string $name What is inside "data[…]": "cf_1", or "form_field_" and a code that ends in "_cf_1".
	 */
	private static function fieldId( string $name ): int {
		if ( preg_match( '/^cf_(\d+)$/', $name, $found ) ) {
			return (int) $found[1];
		}
		$code = base64_decode( substr( $name, strlen( 'form_field_' ) ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- How the plugin names the fields of the page to manage a subscription.
		return is_string( $code ) && preg_match( '/_cf_(\d+)$/', $code, $found ) ? (int) $found[1] : 0;
	}

	/**
	 * Returns the text of a choice in the mode of the moment, where it is still the original.
	 *
	 * @param int    $field_id Custom field ID.
	 * @param string $value    The choice's value, as printed in the attribute.
	 * @param string $printed  The choice's text, as printed.
	 * @param bool   $markup   Whether the text may hold markup, as that of a checkbox.
	 */
	private static function choice( int $field_id, string $value, string $printed, bool $markup ): string {
		$value = html_entity_decode( $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		if ( '' === trim( $value ) || ! self::isText( $printed, $value ) || ! in_array( $value, self::rows()['fields'][ $field_id ]['choices'], true ) ) {
			return $printed;
		}
		$text = self::text( self::choicePath( $field_id, $value ), $value );
		return $markup ? wp_kses_post( $text ) : esc_html( $text );
	}

	/**
	 * Whether printed text is a text of the plugin as it keeps it, escaped as the plugin prints it.
	 *
	 * @param string $printed  Text, as printed.
	 * @param string $original The text, as the plugin keeps it.
	 */
	private static function isText( string $printed, string $original ): bool {
		return trim( html_entity_decode( $printed, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) === trim( html_entity_decode( $original, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	}

	/**
	 * Gives a visitor who subscribed through a form the name of the language of the page as a tag, see
	 * tag(). A site in one language tags no one.
	 *
	 * @param mixed $subscriber The subscriber, as the plugin hands it.
	 */
	public function tagLanguage( $subscriber ): void {
		$mode = swiftling_mode();
		if ( in_array( $mode, array( '', 'translate' ), true ) ) {
			self::tag( $subscriber, 'translate' === $mode ? (string) swiftling_state()['language'] : '' );
		}
	}

	/**
	 * Gives a subscriber the name of a language as a tag, and takes off a tag of another of the site's
	 * languages.
	 *
	 * @param mixed  $subscriber The subscriber, as the plugin hands it.
	 * @param string $slug       The language's address slug, or empty for the original.
	 */
	public static function tag( $subscriber, string $slug ): void {
		$languages = swiftling_languages();
		if ( ! $languages['targets'] || ! is_object( $subscriber ) || ! method_exists( $subscriber, 'getId' ) || ! class_exists( '\\MailPoet\\API\\API' ) ) {
			return;
		}
		$names = array( $languages['source']['name'] );
		foreach ( $languages['targets'] as $target ) {
			$names[ $target['slug'] ] = $target['name'];
		}
		$name = '' === $slug ? $languages['source']['name'] : (string) ( $names[ $slug ] ?? '' );
		if ( '' === trim( $name ) ) {
			return;
		}
		try {
			$api = \MailPoet\API\API::MP( 'v1' );
			// An older version of the plugin may not tag subscribers through its API.
			if ( ! is_object( $api ) || ! method_exists( $api, 'tagSubscriber' ) || ! method_exists( $api, 'untagSubscriber' ) ) {
				return;
			}
			$found = $api->tagSubscriber( $subscriber->getId(), $name );
			foreach ( isset( $found['tags'] ) && is_array( $found['tags'] ) ? $found['tags'] : array() as $tag ) {
				$other = is_array( $tag ) && isset( $tag['name'] ) ? (string) $tag['name'] : '';
				if ( $other !== $name && in_array( $other, $names, true ) ) {
					$api->untagSubscriber( $subscriber->getId(), $other );
				}
			}
		} catch ( \Throwable $e ) {
			swiftling_log(
				'warning',
				'mailpoet',
				__( 'MailPoet did not keep the language a visitor subscribed in as a tag.', 'swiftling' ),
				array(
					'detail' => $e->getMessage(),
					'object' => 'mailpoet-subscriber:' . (int) $subscriber->getId(),
				)
			);
		}
	}

	/**
	 * Declares the plugin's texts as text.
	 *
	 * @param string $owner Object key of the value.
	 * @param string $path  Path of the value inside its object.
	 * @return bool|null Null for values of nothing of the plugin.
	 */
	public function fieldHoldsText( string $owner, string $path ): ?bool {
		if ( self::OWNER === $owner ) {
			return 0 === strpos( $path, self::BASE . '/' ) ? true : null;
		}
		return null;
	}

	/**
	 * Returns what the editor calls a text of the plugin, such as "List Garden tips › Name".
	 *
	 * @param string $owner Object key of the value.
	 * @param string $path  Path of the value inside its object.
	 * @return string Empty when the value is no text of the plugin.
	 */
	public function fieldLabel( string $owner, string $path ): string {
		if ( self::OWNER === $owner && preg_match( '#^' . self::BASE . '/confirmation(?:_\d+)?/(subject|body|text)(?:_(\d+))?(?:/|$)#', $path, $found ) ) {
			$part = 'subject' === $found[1] ? __( 'Subject', 'swiftling' ) : __( 'Text', 'swiftling' );
			return __( 'Confirmation email', 'swiftling' ) . ' › ' . trim( $part . ' ' . ( $found[2] ?? '' ) );
		}
		if ( self::OWNER !== $owner || ! preg_match( '#^' . self::BASE . '/(list|field)_(\d+)/(name|description|label|choice)(?:/|$)#', $path, $found ) ) {
			return '';
		}
		$rows  = self::rows();
		$parts = array(
			'name'        => __( 'Name', 'swiftling' ),
			'description' => __( 'Description', 'swiftling' ),
			'label'       => __( 'Label', 'swiftling' ),
			'choice'      => __( 'Choice', 'swiftling' ),
		);
		if ( 'list' === $found[1] ) {
			/* translators: %s: name of a MailPoet list, e.g. Newsletter. */
			$what = sprintf( __( 'List %s', 'swiftling' ), $rows['lists'][ (int) $found[2] ]['name'] ?? $found[2] );
		} else {
			/* translators: %s: name of a MailPoet custom field, e.g. Interests. */
			$what = sprintf( __( 'Field %s', 'swiftling' ), $rows['fields'][ (int) $found[2] ]['name'] ?? $found[2] );
		}
		return $what . ' › ' . $parts[ $found[3] ];
	}
}
