<?php
/**
 * A stand-in for the parts of MailPoet that SwiftLing calls: its container of services and its renderer
 * of the blocks of a form, which, as the plugin's, makes up a random name for the errors of each field and
 * counts the IDs of checkboxes through the request each time it renders a block.
 *
 * @package SwiftLing
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedNamespaceFound, Generic.Files.OneObjectStructurePerFile, Universal.Namespaces.OneDeclarationPerFile, Universal.Namespaces.DisallowCurlyBraceSyntax, WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- The plugin's own names, in one file for the tests.

namespace MailPoet\DI {

	/**
	 * The plugin's container of services.
	 */
	class ContainerWrapper {
		/**
		 * Returns the container.
		 */
		public static function getInstance() {
			return new self();
		}

		/**
		 * Returns a service.
		 *
		 * @param string $id The service's class.
		 */
		public function get( $id ) {
			return new $id();
		}
	}
}

namespace MailPoet\Form {

	/**
	 * The plugin's renderer of forms.
	 */
	class Renderer {
		/**
		 * Renders blocks, also those in columns.
		 *
		 * @param array    $blocks   Blocks.
		 * @param array    $settings The form's settings.
		 * @param int|null $form_id  Form ID.
		 */
		public function renderBlocks( array $blocks = array(), array $settings = array(), $form_id = null ) {
			$html = '';
			foreach ( $blocks as $block ) {
				if ( isset( $block['body'] ) ) {
					$html .= '<div class="mailpoet_form_column">' . $this->renderBlocks( $block['body'], $settings, $form_id ) . '</div>';
					continue;
				}
				$params = $block['params'] ?? array();
				if ( isset( $params['content'] ) ) {
					$html .= '<p class="mailpoet_form_paragraph">' . $params['content'] . '</p>';
					continue;
				}
				$type = (string) ( $block['type'] ?? '' );
				if ( in_array( $type, array( 'segment', 'select', 'radio', 'checkbox' ), true ) ) {
					$html .= $this->renderChoices( $type, (string) ( $block['id'] ?? '' ), $params );
					continue;
				}
				$label = (string) ( $params['label'] ?? '' );
				$html .= '<label>' . esc_html( $label ) . '</label><input id="' . wp_unique_id( 'mailpoet_checkbox_' ) . '" placeholder="' . esc_attr( $label ) . '" value="' . esc_attr( (string) ( $params['value'] ?? '' ) ) . '" data-parsley-errors-container=".mailpoet_error_' . wp_generate_password( 5, false ) . '"/>';
			}
			return $html;
		}

		/**
		 * Renders a block with choices as the plugin's does: the lists a visitor chooses from, with their
		 * names from the plugin's table, or the choices of a custom field, whose value is also the text
		 * shown; a checkbox shows its one text with the value 1.
		 *
		 * @param string $type   The block's type.
		 * @param string $id     The block's ID: the custom field's for a field.
		 * @param array  $params The block's parameters.
		 */
		private function renderChoices( string $type, string $id, array $params ): string {
			global $wpdb;
			$name = 'segment' === $type ? 'data[form_field_' . base64_encode( 'a1b2c3d4e5f6_segments' ) . '][]' : 'data[cf_' . $id . ']'; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- As the plugin names its fields.
			$html = '<fieldset><legend>' . esc_html( (string) ( $params['label'] ?? '' ) ) . '</legend>';
			if ( 'select' === $type ) {
				$html = '<select class="mailpoet_select" id="form_1_' . $id . '" name="' . $name . '" style=""><option value="" disabled selected hidden>' . esc_html( (string) ( $params['label'] ?? '' ) ) . '</option>';
			}
			foreach ( (array) ( $params['values'] ?? array() ) as $option ) {
				if ( 'segment' === $type ) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The tests' copy of the plugin's table.
					$list  = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT name FROM %i WHERE id = %d', $wpdb->prefix . 'mailpoet_segments', $option['id'] ) );
					$html .= '<label class="mailpoet_checkbox_label" for="mailpoet_segment_1" ><input type="checkbox" class="mailpoet_checkbox" id="' . wp_unique_id( 'mailpoet_segment_' ) . '" name="' . $name . '" value="' . (int) $option['id'] . '" checked="checked" data-parsley-required="true" /> ' . esc_attr( $list ) . '</label>';
				} elseif ( 'select' === $type ) {
					$html .= '<option value="' . esc_attr( $option['value'] ) . '">' . esc_attr( $option['value'] ) . '</option>';
				} elseif ( 'radio' === $type ) {
					$html .= '<label class="mailpoet_radio_label" for="x" ><input type="radio" class="mailpoet_radio" id="' . wp_unique_id( 'mailpoet_radio_' ) . '" name="' . $name . '" value="' . esc_attr( $option['value'] ) . '" data-parsley-group="custom_field_' . $id . '" /> ' . esc_attr( $option['value'] ) . '</label>';
				} else {
					$html .= '<input type="hidden" value="0"  name="' . $name . '" /><label class="mailpoet_checkbox_label" for="x" ><input type="checkbox" class="mailpoet_checkbox" id="' . wp_unique_id( 'mailpoet_checkbox_' ) . '" name="' . $name . '" value="1" data-parsley-group="custom_field_' . $id . '" /> ' . wp_kses_post( $option['value'] ) . '</label>';
				}
			}
			return $html . ( 'select' === $type ? '</select>' : '</fieldset>' );
		}
	}
}

namespace MailPoet\Entities {

	/**
	 * A subscriber of the plugin.
	 */
	class SubscriberEntity {
		/**
		 * The subscriber's ID.
		 *
		 * @var int
		 */
		private $id;

		/**
		 * Makes a subscriber.
		 *
		 * @param int $id The subscriber's ID.
		 */
		public function __construct( int $id ) {
			$this->id = $id;
		}

		/**
		 * Returns the subscriber's ID.
		 */
		public function getId() {
			return $this->id;
		}

		/**
		 * Returns the subscriber's tags, each in an entity of its own, as the plugin's database layer does.
		 */
		public function getSubscriberTags(): array {
			return array_map(
				static function ( $name ) {
					return new SubscriberTagEntity( $name );
				},
				\MailPoet\API\API::$tags[ $this->id ] ?? array()
			);
		}
	}

	/**
	 * A tag of a subscriber, and the tag itself: one class for both.
	 */
	class SubscriberTagEntity {
		/**
		 * The tag's name.
		 *
		 * @var string
		 */
		private $name;

		/**
		 * Makes a tag.
		 *
		 * @param string $name The tag's name.
		 */
		public function __construct( string $name ) {
			$this->name = $name;
		}

		/**
		 * Returns the tag.
		 */
		public function getTag() {
			return $this;
		}

		/**
		 * Returns the tag's name.
		 */
		public function getName() {
			return $this->name;
		}
	}

	/**
	 * A newsletter of the plugin.
	 */
	class NewsletterEntity {
		/**
		 * The subject.
		 *
		 * @var string
		 */
		private $subject;

		/**
		 * The body.
		 *
		 * @var array
		 */
		private $body;

		/**
		 * Makes a newsletter.
		 *
		 * @param string $subject The subject.
		 * @param array  $body    The body.
		 */
		public function __construct( string $subject, array $body ) {
			$this->subject = $subject;
			$this->body    = $body;
		}

		/**
		 * Returns the subject.
		 */
		public function getSubject() {
			return $this->subject;
		}

		/**
		 * Sets the subject.
		 *
		 * @param string $subject The subject.
		 */
		public function setSubject( $subject ) {
			$this->subject = $subject;
		}

		/**
		 * Returns the body.
		 */
		public function getBody() {
			return $this->body;
		}

		/**
		 * Sets the body.
		 *
		 * @param array $body The body.
		 */
		public function setBody( $body ) {
			$this->body = $body;
		}
	}
}

namespace MailPoet\Newsletter {

	/**
	 * The plugin's newsletters.
	 */
	class NewslettersRepository {
		/**
		 * Returns a newsletter.
		 *
		 * @param int $id Newsletter ID.
		 */
		public function findOneById( $id ) {
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The tests' copy of the plugin's table.
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT subject, body FROM %i WHERE id = %d', $wpdb->prefix . 'mailpoet_newsletters', $id ), ARRAY_A );
			return new \MailPoet\Entities\NewsletterEntity( $row['subject'], json_decode( $row['body'], true ) );
		}
	}
}

namespace MailPoet\Subscribers {

	/**
	 * The plugin's sender of emails to confirm a subscription: it puts the names of the lists and the link
	 * into the text, in HTML and in plain text.
	 */
	class ConfirmationEmailMailer {
		/**
		 * Writes the email from the text of the settings.
		 *
		 * @param array    $texts      The subject and the body.
		 * @param object   $subscriber The subscriber.
		 * @param string[] $lists      The names of the lists.
		 * @param int|null $page       The page of the link.
		 */
		public function getMailBody( array $texts, $subscriber, array $lists, $page = null ): array {
			return $this->write( $texts['subject'], $texts['body'], $subscriber, $lists, $page );
		}

		/**
		 * Writes the email from one of the newsletter editor.
		 *
		 * @param object      $subscriber The subscriber.
		 * @param string[]    $lists      The names of the lists.
		 * @param object|null $newsletter The newsletter.
		 * @param int|null    $page       The page of the link.
		 */
		public function getMailBodyWithCustomizer( $subscriber, array $lists, $newsletter = null, $page = null ): array {
			$html = '';
			foreach ( $newsletter->getBody()['content']['blocks'] as $block ) {
				$html .= '<td>' . ( isset( $block['url'] ) ? '<a href="' . $block['url'] . '">' . $block['text'] . '</a>' : ( $block['text'] ?? '' ) ) . '</td>';
			}
			return $this->write( $newsletter->getSubject(), $html, $subscriber, $lists, $page );
		}

		/**
		 * Puts the names of the lists and the link into an email.
		 *
		 * @param string   $subject    The subject.
		 * @param string   $body       The body.
		 * @param object   $subscriber The subscriber.
		 * @param string[] $lists      The names of the lists.
		 * @param int|null $page       The page of the link.
		 */
		private function write( string $subject, string $body, $subscriber, array $lists, $page ): array {
			$link = home_url( '/' ) . '?' . ( $page ? 'page_id=' . $page . '&' : '' ) . 'mailpoet_router&endpoint=subscription&action=confirm&data=abc' . $subscriber->getId();
			$body = str_replace( array( '[lists_to_confirm]', '[activation_link]' ), array( implode( ', ', $lists ), $link ), $body );
			return array(
				'subject' => $subject,
				'body'    => array(
					'html' => $body,
					'text' => wp_strip_all_tags( $body ) . ( false !== strpos( $body, $link ) ? ' ' . $link : '' ),
				),
			);
		}
	}
}

namespace MailPoet\API {

	/**
	 * The plugin's API for other plugins, which keeps the tags of its subscribers in memory.
	 */
	class API {
		/**
		 * The names of the tags of each subscriber, by subscriber ID.
		 *
		 * @var array<int, string[]>
		 */
		public static $tags = array();

		/**
		 * Returns the API of a version.
		 *
		 * @param string $version The version.
		 */
		public static function MP( $version ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- As the plugin names it.
			return new self();
		}

		/**
		 * Adds a tag to a subscriber, made when no tag has its name, and returns the subscriber.
		 *
		 * @param int|string $subscriber Subscriber ID.
		 * @param int|string $tag        Tag name.
		 */
		public function tagSubscriber( $subscriber, $tag ): array {
			$tags = self::$tags[ (int) $subscriber ] ?? array();
			if ( ! in_array( $tag, $tags, true ) ) {
				$tags[] = (string) $tag;
			}
			self::$tags[ (int) $subscriber ] = $tags;
			return array(
				'id'   => (string) $subscriber,
				'tags' => array_map(
					static function ( $name ) {
						return array(
							'tag_id' => '1',
							'name'   => $name,
						);
					},
					$tags
				),
			);
		}

		/**
		 * Takes a tag off a subscriber; a tag that does not exist is an error, as the plugin's.
		 *
		 * @param int|string $subscriber Subscriber ID.
		 * @param int|string $tag        Tag name.
		 * @throws \Exception A tag that does not exist.
		 */
		public function untagSubscriber( $subscriber, $tag ): array {
			$tags = self::$tags[ (int) $subscriber ] ?? array();
			if ( ! in_array( $tag, $tags, true ) ) {
				throw new \Exception( 'The tag does not exist.' );
			}
			self::$tags[ (int) $subscriber ] = array_values( array_diff( $tags, array( $tag ) ) );
			return array( 'id' => (string) $subscriber );
		}
	}
}
