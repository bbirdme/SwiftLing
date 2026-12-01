<?php
/**
 * Simply Schedule Appointments: its booking form and emails in the language of the visitor.
 *
 * @package SwiftLing
 */

declare( strict_types=1 );

namespace SwiftLing\Builders;

defined( 'ABSPATH' ) || exit;

/**
 * Simply Schedule Appointments. The plugin shows its booking form in a frame of its own, loaded from
 * its REST API, and passes the frame the locale of the page: its own words are in the language of the
 * page already. What SwiftLing does not find by itself:
 *
 * - The names, descriptions and instructions of the appointment types are rows of the plugin's own
 *   table. They are texts of the type, "ssa:<ID>" with paths such as "ssa/title", translated where the
 *   plugin prepares a type for the form or an email, see translateType(), and offered on the subject
 *   of the plugin's settings, see readMoreTexts().
 * - The frame and the booking are requests of the REST API, answered in the language of the page,
 *   see sendingRoutes(); the requests of the frame name the frame, whose address names the page, see
 *   sentFrom().
 * - The emails and text messages are templates in the plugin's settings, sent later, by a scheduled
 *   task. The plugin keeps the locale the visitor booked in: one to the customer is written in its
 *   language, one to the site's staff in the original, see startNotification(). The plugin reads its
 *   settings once a request, so the template of one to the customer is written again from its
 *   translation, see translateEmail() and translateTextMessage(). Only the templates of those to the
 *   customer are offered for translation; their placeholders, such as {{ customer_name }}, stay as
 *   they are in machine translation, see keepPlaceholders().
 *
 * The paid editions add texts a visitor reads, also translated where the plugin prepares a type: the
 * help text and the options of each field of the booking form, the consents to text messages and to
 * the newsletter, the refund policy and the names of resources, see translateType(); and the names and
 * descriptions of the ways to pay, in the plugin's settings, see fieldHoldsText(). Two of them need
 * more, because the plugin uses them as values too:
 *
 * - The plugin keeps each answer under the name of its field, and shows the name from a list of its
 *   own, by that name. The name stays as it is, and the frame gets the translated names in that list,
 *   see printFieldNames(); an email to the customer names each field in its language, see
 *   translateTemplateVars(). A name is offered once for every type, on "ssa:fields", as the plugin's
 *   list holds it once; the names it translates itself, such as Name, not at all, see ownNames().
 * - The plugin keeps the option a visitor chose as its text. A booking made in a language keeps the
 *   original option, so the staff and the plugin's integrations see one value, see keepOriginals();
 *   the visitor reads it in the language where the frame shows the booking and in an email, see
 *   translateResponse() and translateTemplateVars().
 *
 * Checked against the code of Simply Schedule Appointments 1.6 (the free plugin) and 4.6 (the Business
 * edition), in tests/SimplyScheduleAppointmentsTest.php, and by hand on a site with each.
 */
class SimplyScheduleAppointments extends SettingsTexts {
	/**
	 * Name of the option the plugin keeps its settings in, as JSON.
	 */
	const OPTION = 'ssa_settings_json';

	/**
	 * Where the texts of an appointment type are in the map of the type, and their source for rule keys.
	 */
	const BASE   = 'ssa';
	const SOURCE = 'ssa:type';

	/**
	 * The texts of an appointment type a visitor reads.
	 */
	const TYPE_TEXTS = array( 'title', 'description', 'instructions' );

	/**
	 * The actions with which the plugin sends the notifications of an appointment, and the one with
	 * which it sends one notification.
	 */
	const NOTIFICATION_ACTIONS = array( 'ssa_fire_appointment_booked_notifications', 'ssa_fire_appointment_rescheduled_notifications', 'ssa_fire_appointment_start_date_notifications', 'ssa_fire_appointment_customer_information_edited_notifications', 'ssa_fire_appointment_canceled_notifications' );
	const SEND_ACTION          = 'ssa/async/send_notifications';

	/**
	 * A placeholder of the plugin's templates, as {{ customer_name }} or {% if ... %}.
	 */
	const PLACEHOLDER = '/\{\{.*?\}\}|\{%.*?%\}/s';

	/**
	 * The object the names of the fields of the booking form are texts of: one for every type.
	 */
	const FIELDS_OWNER = 'ssa:fields';

	/**
	 * The lists of fields of the booking form in a type: the plugin's paid editions read the first, its
	 * free one the second; both hold the same fields.
	 */
	const FIELD_LISTS = array( 'custom_customer_information', 'customer_information' );

	/**
	 * The kinds of fields a visitor chooses an option of.
	 */
	const CHOICE_FIELDS = array( 'radios', 'checkboxes' );

	/**
	 * Other texts of a type a visitor reads, by where they are in the type, and what the editor calls
	 * each.
	 */
	const NESTED_TEXTS = array( 'payments/refund_policy', 'notifications/notifications_opt_in/label', 'notifications/notifications_opt_in/description', 'mailchimp/optin_text' );

	/**
	 * The ways to pay a visitor chooses from, by their key in the plugin's settings: each has a name
	 * and a description a visitor reads.
	 */
	const PAYMENT_METHODS = array( 'offline_payments', 'stripe', 'paypal' );

	/**
	 * The routes of the plugin's REST API that answer with an appointment: one, or those of a customer.
	 */
	const APPOINTMENT_ROUTE = '#^/ssa/v1/appointments(/\d+)?/?$#';

	/**
	 * The translations of the options of each type's fields in the request, by language and type.
	 *
	 * @var array<string, array<string, array<string, string>>>
	 */
	private $options = array();

	/**
	 * Whether the class reads a type as the plugin keeps it: its texts are not translated meanwhile.
	 *
	 * @var bool
	 */
	private $reading = false;

	/**
	 * Returns the class's ID.
	 */
	public function id(): string {
		return 'simply-schedule-appointments';
	}

	/**
	 * Returns the plugin's name, as the screens show it.
	 */
	public function name(): string {
		return 'Simply Schedule Appointments';
	}

	/**
	 * Whether the plugin is on the site.
	 */
	public function isActive(): bool {
		return function_exists( 'ssa' ) && class_exists( 'Simply_Schedule_Appointments', false );
	}

	/**
	 * Whether a post is built with the plugin: none is.
	 *
	 * @param int $post_id Post ID.
	 */
	public function isUsed( int $post_id ): bool { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- The plugin builds no posts.
		return false;
	}

	/**
	 * Hooks where the plugin prepares an appointment type and sends its notifications.
	 */
	public function register(): void {
		add_filter( 'ssa/appointment_type/prepare_item_for_response', array( $this, 'translateType' ), 1000, 2 );
		foreach ( self::NOTIFICATION_ACTIONS as $action ) {
			add_action( $action, array( $this, 'startNotification' ), 9, 1 );
			add_action( $action, array( $this, 'endNotification' ), 11, 0 );
		}
		add_action( self::SEND_ACTION, array( $this, 'startSending' ), 9, 2 );
		add_action( self::SEND_ACTION, array( $this, 'endNotification' ), 11, 0 );
		add_filter( 'ssa/notifications/email/args', array( $this, 'translateEmail' ), 10, 5 );
		add_filter( 'ssa/notifications/sms/args', array( $this, 'translateTextMessage' ), 10, 1 );
		add_filter( 'swiftling_machine_items', array( $this, 'keepPlaceholders' ) );
		// The paid editions: names of fields, chosen options.
		add_action( 'ssa_booking_head', array( $this, 'printFieldNames' ) );
		// After the plugin merged the answers of a change with those it kept, at 10.
		add_filter( 'ssa/appointment/before_insert', array( $this, 'keepOriginals' ), 100, 1 );
		add_filter( 'ssa/appointment/before_update', array( $this, 'keepOriginals' ), 100, 2 );
		add_filter( 'rest_post_dispatch', array( $this, 'translateResponse' ), 10, 3 );
		// After the plugin put the appointment in the values of a template, at 5.
		add_filter( 'ssa/templates/get_template_vars', array( $this, 'translateTemplateVars' ), 100, 1 );
	}

	/**
	 * Returns the routes of the plugin's REST API the booking form is loaded from, sends a booking to,
	 * and reads and changes a booking with: answered in the language of the page.
	 *
	 * @return string[]
	 */
	public function sendingRoutes(): array {
		return array( '#^/ssa/v1/(embed-inner|appointment_types(/\d+(/availability)?)?|appointments(/\d+)?)/?$#' );
	}

	/**
	 * Returns the page a request of the plugin's frame was sent from: the frame's address names it.
	 *
	 * @param string $referer The address the request names as its Referer.
	 */
	public function sentFrom( string $referer ): string {
		if ( false === strpos( $referer, '/ssa/v1/embed-inner' ) ) {
			return $referer;
		}
		wp_parse_str( (string) wp_parse_url( $referer, PHP_URL_QUERY ), $query );
		return isset( $query['booking_url'] ) && is_string( $query['booking_url'] ) && '' !== $query['booking_url'] ? $query['booking_url'] : $referer;
	}

	/**
	 * Returns an appointment type as the plugin prepares it, with its texts in the mode of the moment.
	 *
	 * @param mixed $item The type, by field.
	 * @param mixed $id   The type's ID.
	 * @return mixed
	 */
	public function translateType( $item, $id = 0 ) {
		if ( ! is_array( $item ) || ! $id || $this->reading || ! self::inMode() ) {
			return $item;
		}
		$owner = self::BASE . ':' . (int) $id;
		foreach ( self::TYPE_TEXTS as $field ) {
			if ( isset( $item[ $field ] ) && is_string( $item[ $field ] ) && '' !== trim( $item[ $field ] ) ) {
				$item[ $field ] = swiftling_transform_text( $owner, self::BASE . '/' . $field, self::SOURCE, $item[ $field ] );
			}
		}
		foreach ( self::NESTED_TEXTS as $path ) {
			$item = self::translateAt( $item, explode( '/', $path ), $owner, self::BASE . '/' . $path );
		}
		foreach ( self::FIELD_LISTS as $list ) {
			if ( isset( $item[ $list ] ) && is_array( $item[ $list ] ) ) {
				foreach ( $item[ $list ] as $key => $field ) {
					if ( is_array( $field ) ) {
						$item[ $list ][ $key ] = $this->translateField( $field, (int) $id );
					}
				}
			}
		}
		if ( isset( $item['resources_objects'] ) && is_array( $item['resources_objects'] ) ) {
			foreach ( $item['resources_objects'] as $key => $group ) {
				if ( ! is_array( $group ) ) {
					continue;
				}
				$group = self::translateTitle( $group, 'group' );
				if ( isset( $group['resources'] ) && is_array( $group['resources'] ) ) {
					foreach ( $group['resources'] as $index => $resource ) {
						$group['resources'][ $index ] = is_array( $resource ) ? self::translateTitle( $resource, 'resource' ) : $resource;
					}
				}
				$item['resources_objects'][ $key ] = $group;
			}
		}
		return $item;
	}

	/**
	 * Returns a value of a type with the text at a place inside it in the mode of the moment.
	 *
	 * @param array    $item  The value.
	 * @param string[] $keys  Where the text is inside it.
	 * @param string   $owner Object key of the type.
	 * @param string   $path  Path of the text in the type.
	 * @return array
	 */
	private static function translateAt( array $item, array $keys, string $owner, string $path ): array {
		$key = (string) array_shift( $keys );
		if ( ! isset( $item[ $key ] ) ) {
			return $item;
		}
		if ( $keys ) {
			if ( is_array( $item[ $key ] ) ) {
				$item[ $key ] = self::translateAt( $item[ $key ], $keys, $owner, $path );
			}
			return $item;
		}
		if ( is_string( $item[ $key ] ) && '' !== trim( $item[ $key ] ) ) {
			$item[ $key ] = swiftling_transform_text( $owner, $path, self::SOURCE, $item[ $key ] );
		}
		return $item;
	}

	/**
	 * Returns a field of the booking form of a type with its help text and its options in the mode of
	 * the moment. Its name stays: the plugin keeps the answer under it.
	 *
	 * @param array $field The field, as the plugin keeps it.
	 * @param int   $type  The type's ID.
	 * @return array
	 */
	private function translateField( array $field, int $type ): array {
		if ( ! isset( $field['field'] ) || ! is_string( $field['field'] ) || '' === $field['field'] ) {
			return $field;
		}
		$path = self::fieldPath( $field['field'] );
		if ( isset( $field['instructions'] ) && is_string( $field['instructions'] ) && '' !== trim( $field['instructions'] ) ) {
			$field['instructions'] = swiftling_transform_text( self::BASE . ':' . $type, $path . '/instructions', self::SOURCE, $field['instructions'] );
		}
		if ( self::isChoice( $field ) ) {
			foreach ( $field['values'] as $index => $option ) {
				if ( is_string( $option ) && '' !== trim( $option ) ) {
					$field['values'][ $index ] = self::choiceText( $type, $field['field'], $option );
				}
			}
		}
		return $field;
	}

	/**
	 * Returns the path of the texts of a field of the booking form in a type.
	 *
	 * @param string $name The field's name.
	 */
	private static function fieldPath( string $name ): string {
		return self::BASE . '/fields/' . swiftling_escape_segment( $name );
	}

	/**
	 * Whether a field of the booking form is one a visitor chooses options of.
	 *
	 * @param array $field The field, as the plugin keeps it.
	 */
	private static function isChoice( array $field ): bool {
		return isset( $field['type'], $field['values'] ) && in_array( $field['type'], self::CHOICE_FIELDS, true ) && is_array( $field['values'] );
	}

	/**
	 * Returns an option of a field of a type in the mode of the moment.
	 *
	 * @param int    $type   The type's ID.
	 * @param string $name   The field's name.
	 * @param string $option The option, as the plugin keeps it.
	 * @return mixed
	 */
	private static function choiceText( int $type, string $name, string $option ) {
		return swiftling_transform_text( self::BASE . ':' . $type, self::fieldPath( $name ) . '/values/' . swiftling_escape_segment( $option ), self::SOURCE, $option );
	}

	/**
	 * Returns a resource group or a resource with its name in the mode of the moment.
	 *
	 * @param array  $item What the plugin hands the form of it.
	 * @param string $kind "group" or "resource".
	 * @return array
	 */
	private static function translateTitle( array $item, string $kind ): array {
		if ( empty( $item['id'] ) || ! isset( $item['title'] ) || ! is_string( $item['title'] ) || '' === trim( $item['title'] ) ) {
			return $item;
		}
		$item['title'] = swiftling_transform_text( self::BASE . ':' . $kind . ':' . (int) $item['id'], self::BASE . '/title', self::BASE . ':' . $kind, $item['title'] );
		return $item;
	}

	/**
	 * Returns the name of a field of the booking form in the mode of the moment.
	 *
	 * @param string $name The field's name, as the plugin keeps it.
	 * @return mixed
	 */
	private static function fieldName( string $name ) {
		return swiftling_transform_text( self::FIELDS_OWNER, self::BASE . '/' . swiftling_escape_segment( $name ), self::BASE . ':field', $name );
	}

	/**
	 * Returns the names of the fields of the booking form the plugin shows from its own language pack,
	 * as Name or Phone: not offered for translation.
	 *
	 * @return string[]
	 */
	protected function ownNames(): array {
		static $names = null;
		if ( null !== $names ) {
			return $names;
		}
		$names     = array( 'Name', 'Email', 'Phone' );
		$shortcode = function_exists( 'ssa' ) && isset( ssa()->shortcodes ) ? ssa()->shortcodes : null;
		if ( is_object( $shortcode ) && method_exists( $shortcode, 'get_translations' ) ) {
			$list = $shortcode->get_translations();
			if ( isset( $list['appointmentTypes']['customer_information'] ) && is_array( $list['appointmentTypes']['customer_information'] ) ) {
				$names = array_map( 'strval', array_keys( $list['appointmentTypes']['customer_information'] ) );
			}
		}
		return $names;
	}

	/**
	 * Returns the types of the plugin, as it keeps them, untranslated.
	 *
	 * @return array<int, array>
	 */
	private function originalTypes(): array {
		$model = function_exists( 'ssa' ) ? ssa()->appointment_type_model : null;
		if ( ! is_object( $model ) || ! method_exists( $model, 'query' ) ) {
			return array();
		}
		$this->reading = true;
		$types         = (array) $model->query( array( 'number' => -1 ) );
		$this->reading = false;
		return array_values( array_filter( $types, 'is_array' ) );
	}

	/**
	 * Returns the fields of the booking form of a type.
	 *
	 * @param array $type The type, as the plugin keeps it.
	 * @return array<int, array>
	 */
	private static function fieldsOf( array $type ): array {
		foreach ( self::FIELD_LISTS as $list ) {
			if ( ! empty( $type[ $list ] ) && is_array( $type[ $list ] ) ) {
				return array_values( array_filter( $type[ $list ], 'is_array' ) );
			}
		}
		return array();
	}

	/**
	 * Returns the translated names of the fields of the booking form of every type, by name: those that
	 * differ, and not those the plugin translates itself.
	 *
	 * @return array<string, string>
	 */
	private function translatedNames(): array {
		$names = array();
		foreach ( $this->originalTypes() as $type ) {
			foreach ( self::fieldsOf( $type ) as $field ) {
				if ( ! isset( $field['field'] ) || ! is_string( $field['field'] ) || '' === $field['field'] || in_array( $field['field'], $this->ownNames(), true ) ) {
					continue;
				}
				$translated = self::fieldName( $field['field'] );
				if ( is_string( $translated ) && $translated !== $field['field'] ) {
					$names[ $field['field'] ] = $translated;
				}
			}
		}
		return $names;
	}

	/**
	 * In the head of the plugin's frame on a page in a language: the translated names of the fields of
	 * the booking form.
	 *
	 * - The plugin names a field from its list of names, by the field's name, and its app reads the list
	 *   once. The list is set a moment later, so the names are added to it as the plugin sets it.
	 * - A field a visitor chooses options of is named with its name itself, not from the list: the name
	 *   is put in its heading once the app shows it. Only the text of the heading changes; the field and
	 *   the answer keep the name.
	 */
	public function printFieldNames(): void {
		if ( 'translate' !== swiftling_mode() ) {
			return;
		}
		$names = $this->translatedNames();
		if ( ! $names ) {
			return;
		}
		$json = (string) wp_json_encode( $names, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
		wp_print_inline_script_tag(
			'(function(names){'
			. 'var own=function(name){return Object.prototype.hasOwnProperty.call(names,name);},list;'
			. 'Object.defineProperty(window,"ssa_translations",{configurable:true,get:function(){return list;},set:function(value){'
			. 'list=value;var fields=value&&value.appointmentTypes&&value.appointmentTypes.customer_information;'
			. 'if(fields&&"object"===typeof fields){for(var name in names){if(own(name)){fields[name]=names[name];}}}}});'
			. 'var headings=function(){document.querySelectorAll(".foxy-fieldset-legend").forEach(function(heading){'
			. 'heading.childNodes.forEach(function(node){var text=3===node.nodeType?node.nodeValue.trim():"";'
			. 'if(text&&own(text)){node.nodeValue=node.nodeValue.replace(text,names[text]);}});});};'
			. 'document.addEventListener("DOMContentLoaded",function(){headings();new MutationObserver(headings).observe(document.body,{childList:true,subtree:true});});'
			. '})(' . $json . ');'
		);
	}

	/**
	 * Returns the translations of the options of a type's fields in the language of the request, by
	 * field and option: those that differ.
	 *
	 * @param int $type The type's ID.
	 * @return array<string, array<string, string>>
	 */
	private function optionTranslations( int $type ): array {
		$key = swiftling_state()['language'] . '|' . $type;
		if ( isset( $this->options[ $key ] ) ) {
			return $this->options[ $key ];
		}
		$found = array();
		foreach ( $this->originalTypes() as $item ) {
			if ( ! isset( $item['id'] ) || (int) $item['id'] !== $type ) {
				continue;
			}
			foreach ( self::fieldsOf( $item ) as $field ) {
				if ( ! isset( $field['field'] ) || ! is_string( $field['field'] ) || ! self::isChoice( $field ) ) {
					continue;
				}
				foreach ( $field['values'] as $option ) {
					$translated = is_string( $option ) ? self::choiceText( $type, $field['field'], $option ) : $option;
					if ( is_string( $translated ) && $translated !== $option ) {
						$found[ $field['field'] ][ $option ] = $translated;
					}
				}
			}
		}
		$this->options[ $key ] = $found;
		return $found;
	}

	/**
	 * Returns the answers of an appointment with each chosen option looked up: original to translated,
	 * or back. Other answers stay as they are.
	 *
	 * @param array                                $answers The answers, by field.
	 * @param array<string, array<string, string>> $options The translations of the options, by field.
	 * @param bool                                 $back    Whether translated options become originals.
	 * @param bool                                 $escaped Whether the answers are escaped for HTML, as in the values of a template.
	 * @return array
	 */
	private static function lookUpOptions( array $answers, array $options, bool $back, bool $escaped = false ): array {
		foreach ( $options as $name => $pairs ) {
			if ( ! isset( $answers[ $name ] ) ) {
				continue;
			}
			$lookup = array();
			foreach ( $pairs as $original => $translated ) {
				$from = $back ? $translated : (string) $original;
				$to   = $back ? (string) $original : $translated;
				$lookup[ $escaped ? htmlspecialchars( $from ) : $from ] = $escaped ? htmlspecialchars( $to ) : $to;
			}
			if ( is_string( $answers[ $name ] ) ) {
				$answers[ $name ] = $lookup[ $answers[ $name ] ] ?? $answers[ $name ];
			} elseif ( is_array( $answers[ $name ] ) ) {
				foreach ( $answers[ $name ] as $index => $answer ) {
					if ( is_string( $answer ) && isset( $lookup[ $answer ] ) ) {
						$answers[ $name ][ $index ] = $lookup[ $answer ];
					}
				}
			}
		}
		return $answers;
	}

	/**
	 * Before the plugin keeps a booking, or a change of one, made on a page in a language: each chosen
	 * option in the original, as the plugin keeps the option a visitor chose as its text.
	 *
	 * @param mixed $data   The appointment as the plugin will keep it.
	 * @param mixed $before The appointment as it was, for a change.
	 * @return mixed
	 */
	public function keepOriginals( $data, $before = null ) {
		if ( 'translate' !== swiftling_mode() || ! is_array( $data ) || empty( $data['customer_information'] ) || ! is_array( $data['customer_information'] ) ) {
			return $data;
		}
		$type = (int) ( $data['appointment_type_id'] ?? ( is_array( $before ) ? ( $before['appointment_type_id'] ?? 0 ) : 0 ) );
		if ( $type ) {
			$data['customer_information'] = self::lookUpOptions( $data['customer_information'], $this->optionTranslations( $type ), true );
		}
		return $data;
	}

	/**
	 * Returns an appointment with each chosen option in the language of the request.
	 *
	 * @param array $appointment The appointment, as the plugin hands it out.
	 * @return array
	 */
	private function appointmentInLanguage( array $appointment ): array {
		$type = (int) ( $appointment['appointment_type_id'] ?? 0 );
		if ( $type && isset( $appointment['customer_information'] ) && is_array( $appointment['customer_information'] ) ) {
			$appointment['customer_information'] = self::lookUpOptions( $appointment['customer_information'], $this->optionTranslations( $type ), false );
		}
		return $appointment;
	}

	/**
	 * Returns the plugin's REST API's answer about an appointment, or a customer's appointments, with
	 * each chosen option in the language of the page: its frame shows it after a booking and when the
	 * visitor changes it.
	 *
	 * @param mixed $response The answer.
	 * @param mixed $server   The REST server.
	 * @param mixed $request  The request.
	 * @return mixed
	 */
	public function translateResponse( $response, $server = null, $request = null ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- The filter's arguments.
		if ( 'translate' !== swiftling_mode() || ! $response instanceof \WP_REST_Response || ! $request instanceof \WP_REST_Request || ! preg_match( self::APPOINTMENT_ROUTE, $request->get_route() ) ) {
			return $response;
		}
		$data = $response->get_data();
		if ( ! is_array( $data ) || ! isset( $data['data'] ) || ! is_array( $data['data'] ) ) {
			return $response;
		}
		if ( isset( $data['data']['customer_information'] ) ) {
			$data['data'] = $this->appointmentInLanguage( $data['data'] );
		} else {
			foreach ( $data['data'] as $key => $appointment ) {
				if ( is_array( $appointment ) && isset( $appointment['customer_information'] ) ) {
					$data['data'][ $key ] = $this->appointmentInLanguage( $appointment );
				}
			}
		}
		$response->set_data( $data );
		return $response;
	}

	/**
	 * Returns the values of a template of the plugin, for an email or text message to the customer in
	 * the customer's language: each chosen option in it, and each field named in it in the list of the
	 * customer's details. Not for one to the staff, written in the original.
	 *
	 * @param mixed $vars The values, by name.
	 * @return mixed
	 */
	public function translateTemplateVars( $vars ) {
		if ( 'translate' !== swiftling_mode() || ! is_array( $vars ) || ! isset( $vars['Appointment'] ) || ! is_array( $vars['Appointment'] ) ) {
			return $vars;
		}
		$appointment = $vars['Appointment'];
		$type        = (int) ( $appointment['appointment_type_id'] ?? 0 );
		if ( ! $type || ! isset( $appointment['customer_information'] ) || ! is_array( $appointment['customer_information'] ) ) {
			return $vars;
		}
		$options                             = $this->optionTranslations( $type );
		$appointment['customer_information'] = self::lookUpOptions( $appointment['customer_information'], $options, false, true );
		if ( isset( $appointment['customer_information_strings'] ) && is_array( $appointment['customer_information_strings'] ) ) {
			$strings = array();
			foreach ( $appointment['customer_information_strings'] as $name => $value ) {
				if ( isset( $options[ $name ] ) && isset( $appointment['customer_information'][ $name ] ) ) {
					$answer = $appointment['customer_information'][ $name ];
					$value  = is_array( $answer ) ? implode( ', ', array_filter( $answer, 'is_string' ) ) : $answer;
				}
				$translated        = is_string( $name ) && ! in_array( $name, $this->ownNames(), true ) ? self::fieldName( $name ) : $name;
				$label             = is_string( $translated ) && '' !== $translated ? $translated : $name;
				$strings[ $label ] = $value;
			}
			$appointment['customer_information_strings'] = $strings;
		}
		$vars['Appointment'] = $appointment;
		return $vars;
	}

	/**
	 * Before the plugin sends a notification of an appointment: in the language the customer booked in
	 * when it goes to the customer, otherwise in the original.
	 *
	 * @param mixed $payload What the plugin sends the notification for: the appointment and the notification.
	 */
	public function startNotification( $payload ): void {
		$notification = is_array( $payload ) && isset( $payload['notification']['id'] ) ? $this->notification( (string) $payload['notification']['id'] ) : null;
		$this->switchFor( $notification, is_array( $payload ) && isset( $payload['appointment']['id'] ) ? (int) $payload['appointment']['id'] : 0 );
	}

	/**
	 * Before the plugin sends one notification, as startNotification().
	 *
	 * @param mixed $notification The notification, as the plugin's settings keep it.
	 * @param mixed $payload      What the plugin sends it for.
	 */
	public function startSending( $notification, $payload = null ): void {
		$this->switchFor( is_array( $notification ) ? $notification : null, is_array( $payload ) && isset( $payload['appointment']['id'] ) ? (int) $payload['appointment']['id'] : 0 );
	}

	/**
	 * Returns an email to the customer written from the translation of its template: the plugin wrote
	 * it from its settings as it read them first in the request, untranslated.
	 *
	 * @param mixed $args         The email: subject, message and recipients.
	 * @param mixed $notification The notification, as the plugin's settings keep it.
	 * @param mixed $vars         The values the template's placeholders name.
	 * @param mixed $appointment  The appointment, as the plugin's object.
	 * @param mixed $recipient    "customer" or "staff".
	 * @return mixed
	 */
	public function translateEmail( $args, $notification = null, $vars = array(), $appointment = null, $recipient = '' ) {
		if ( 'customer' !== $recipient || 'translate' !== swiftling_mode() || ! is_array( $args ) || ! is_array( $notification ) || ! isset( $notification['id'] ) || ! is_object( $appointment ) ) {
			return $args;
		}
		foreach ( array( 'subject', 'message' ) as $field ) {
			$written = $this->writeAgain( $notification, $field, $appointment, $vars );
			if ( null !== $written ) {
				// As the plugin writes a subject: plain text, its entities decoded.
				$args[ $field ] = 'subject' === $field ? html_entity_decode( wp_strip_all_tags( $written, true ) ) : $written;
			}
		}
		return $args;
	}

	/**
	 * Returns a text message to the customer written from the translation of its template, as the
	 * plugin writes one: plain text, its entities decoded. One to the staff stays as the plugin wrote it.
	 *
	 * @param mixed $args The message: its number, notification, values and text.
	 * @return mixed
	 */
	public function translateTextMessage( $args ) {
		if ( 'translate' !== swiftling_mode() || ! is_array( $args ) || ! isset( $args['notification'], $args['appointment_object'] ) || ! is_array( $args['notification'] ) || ! isset( $args['notification']['id'] ) || ! self::toCustomer( $args['notification'] ) || ! is_object( $args['appointment_object'] ) ) {
			return $args;
		}
		$written = $this->writeAgain( $args['notification'], 'message', $args['appointment_object'], $args['notification_vars'] ?? array() );
		if ( null !== $written ) {
			$args['message'] = html_entity_decode( wp_strip_all_tags( $written ) );
		}
		return $args;
	}

	/**
	 * Returns a part of a notification written again for an appointment from the translation of its
	 * template, or null when it has none or the plugin cannot write it.
	 *
	 * @param array  $notification The notification, as the plugin's settings keep it.
	 * @param string $field        "subject" or "message".
	 * @param object $appointment  The appointment, as the plugin's object.
	 * @param mixed  $vars         The values the template's placeholders name.
	 */
	private function writeAgain( array $notification, string $field, $appointment, $vars ): ?string {
		$template = isset( $notification[ $field ] ) && is_string( $notification[ $field ] ) ? $notification[ $field ] : '';
		$renderer = function_exists( 'ssa' ) ? ssa()->notifications : null;
		if ( '' === trim( $template ) || ! is_object( $renderer ) || ! method_exists( $renderer, 'get_rendered_template_string_for_appointment' ) ) {
			return null;
		}
		$path       = 'option/' . self::OPTION . '/@json/notifications/notifications/#' . swiftling_escape_segment( (string) $notification['id'] ) . '/' . $field;
		$translated = swiftling_transform_text( 'options', $path, 'option:' . self::OPTION, $template );
		if ( ! is_string( $translated ) || $translated === $template ) {
			return null;
		}
		return (string) $renderer->get_rendered_template_string_for_appointment( $appointment, $translated, is_array( $vars ) ? $vars : array() );
	}

	/**
	 * After the plugin sent a notification: the request as it was.
	 */
	public function endNotification(): void {
		swiftling_resume_translation();
	}

	/**
	 * Translates the request into the language of an appointment's customer for a notification to the
	 * customer, or puts it in the original for any other.
	 *
	 * @param array|null $notification The notification, as the plugin's settings keep it.
	 * @param int        $appointment  The appointment's ID.
	 */
	private function switchFor( ?array $notification, int $appointment ): void {
		if ( null === $notification || ! self::toCustomer( $notification ) || ! $appointment ) {
			swiftling_pause_translation();
			return;
		}
		swiftling_switch_translation( swiftling_locale_slug( $this->customerLocale( $appointment ) ) );
	}

	/**
	 * Returns the locale an appointment was booked in, as the plugin keeps it.
	 *
	 * @param int $appointment The appointment's ID.
	 */
	protected function customerLocale( int $appointment ): string {
		$model = function_exists( 'ssa' ) ? ssa()->appointment_model : null;
		return is_object( $model ) && method_exists( $model, 'db_get_field' ) ? (string) $model->db_get_field( 'customer_locale', $appointment ) : '';
	}

	/**
	 * Returns the plugin's notifications, as its settings keep them, untranslated.
	 *
	 * @return array<int, array>
	 */
	protected function notifications(): array {
		$settings = json_decode( (string) swiftling_raw_option( self::OPTION, '' ), true );
		return isset( $settings['notifications']['notifications'] ) && is_array( $settings['notifications']['notifications'] ) ? array_values( array_filter( $settings['notifications']['notifications'], 'is_array' ) ) : array();
	}

	/**
	 * Returns a notification of the plugin by its ID.
	 *
	 * @param string $id The notification's ID.
	 */
	private function notification( string $id ): ?array {
		foreach ( $this->notifications() as $notification ) {
			if ( isset( $notification['id'] ) && (string) $notification['id'] === $id ) {
				return $notification;
			}
		}
		return null;
	}

	/**
	 * Whether a notification goes to the customer: the plugin's own test, whether its recipients name
	 * the customer's email or phone. An email names them in "sent_to", a text message in "sms_to".
	 *
	 * @param array $notification The notification.
	 */
	private static function toCustomer( array $notification ): bool {
		$recipients = '';
		foreach ( array( 'sent_to', 'sms_to' ) as $list ) {
			if ( isset( $notification[ $list ] ) && is_array( $notification[ $list ] ) ) {
				$recipients .= ',' . implode( ',', array_filter( $notification[ $list ], 'is_string' ) );
			}
		}
		return false !== strpos( $recipients, 'customer_email' ) || false !== strpos( $recipients, 'customer_phone' );
	}

	/**
	 * Returns the plugin's option, whose texts are those of the notifications to the customer.
	 *
	 * @return array<string, string[]>
	 */
	protected function textOptions(): array {
		return array( self::OPTION => array() );
	}

	/**
	 * Returns the sentence the editor shows above the plugin's texts.
	 */
	protected function settingsNote(): string {
		return __( 'The appointment types and their booking forms, the ways to pay, and the emails and text messages to customers, which go out in the language the customer booked in. Keep every placeholder, such as {{ customer_name }}.', 'swiftling' );
	}

	/**
	 * Reads the texts of every appointment type for the subject of the settings, as the plugin prepares
	 * a type for the booking form: with its resources, and the names of the fields of its form.
	 */
	protected function readMoreTexts(): void {
		$model = function_exists( 'ssa' ) ? ssa()->appointment_type_model : null;
		foreach ( $this->originalTypes() as $type ) {
			if ( ! isset( $type['id'] ) ) {
				continue;
			}
			if ( is_object( $model ) && method_exists( $model, 'set_default_attributes' ) ) {
				$this->reading = true;
				$type          = $model->set_default_attributes( $type );
				$this->reading = false;
			}
			$this->translateType( $type, $type['id'] );
			foreach ( self::fieldsOf( $type ) as $field ) {
				if ( isset( $field['field'] ) && is_string( $field['field'] ) && '' !== $field['field'] && ! in_array( $field['field'], $this->ownNames(), true ) ) {
					self::fieldName( $field['field'] );
				}
			}
		}
	}

	/**
	 * Declares the texts of an appointment type and of the notifications to the customer as text, and
	 * every other value of the plugin's settings, such as an email address or a template to the staff,
	 * as none.
	 *
	 * @param string $owner Object key of the value.
	 * @param string $path  Path of the value inside its object.
	 * @return bool|null Null for values of nothing of the plugin.
	 */
	public function fieldHoldsText( string $owner, string $path ): ?bool {
		if ( 0 === strpos( $owner, self::BASE . ':' ) ) {
			return 0 === strpos( $path, self::BASE . '/' ) ? true : null;
		}
		$prefix = 'option/' . self::OPTION;
		if ( 'options' !== $owner || ( $prefix !== $path && 0 !== strpos( $path, $prefix . '/' ) ) ) {
			return null;
		}
		if ( preg_match( '#^' . preg_quote( $prefix, '#' ) . '/@json/(' . implode( '|', self::PAYMENT_METHODS ) . ')/(title|description)$#', $path ) ) {
			return true;
		}
		if ( ! preg_match( '#^' . preg_quote( $prefix, '#' ) . '/@json/notifications/notifications/\#([^/]+)/(subject|message)$#', $path, $found ) ) {
			return false;
		}
		$notification = $this->notification( self::unescape( $found[1] ) );
		return null !== $notification && self::toCustomer( $notification );
	}

	/**
	 * Returns what the editor calls a text of an appointment type or of a notification.
	 *
	 * @param string $owner Object key of the value.
	 * @param string $path  Path of the value inside its object.
	 * @return string Empty when the value is no text of the plugin.
	 */
	public function fieldLabel( string $owner, string $path ): string {
		if ( 0 === strpos( $owner, self::BASE . ':' ) ) {
			return $this->typeLabel( (string) substr( $owner, strlen( self::BASE ) + 1 ), (string) substr( $path, strlen( self::BASE ) + 1 ) );
		}
		if ( 'options' !== $owner ) {
			return '';
		}
		if ( preg_match( '#/notifications/notifications/\#([^/]+)/(subject|message)$#', $path, $found ) ) {
			$notification = $this->notification( self::unescape( $found[1] ) );
			$title        = null !== $notification && isset( $notification['title'] ) && is_string( $notification['title'] ) ? $notification['title'] : $found[1];
			return $title . ' › ' . ( 'subject' === $found[2] ? __( 'Subject', 'swiftling' ) : __( 'Message', 'swiftling' ) );
		}
		if ( preg_match( '#/@json/(' . implode( '|', self::PAYMENT_METHODS ) . ')/(title|description)$#', $path, $found ) ) {
			$methods = array(
				'offline_payments' => __( 'Offline payments', 'swiftling' ),
				'stripe'           => 'Stripe',
				'paypal'           => 'PayPal',
			);
			return $methods[ $found[1] ] . ' › ' . ( 'title' === $found[2] ? __( 'Name', 'swiftling' ) : __( 'Description', 'swiftling' ) );
		}
		return '';
	}

	/**
	 * Returns what the editor calls a text of an appointment type, of a resource, or the name of a
	 * field of the booking form.
	 *
	 * @param string $holder What the text is of: a type's ID, "fields", "group:<ID>" or "resource:<ID>".
	 * @param string $path   Path of the text inside its object, without "ssa/".
	 */
	private function typeLabel( string $holder, string $path ): string {
		if ( 'fields' === $holder ) {
			/* translators: %s: name of a field of a booking form, e.g. Garden size. */
			return sprintf( __( 'Booking form › %s', 'swiftling' ), self::unescape( $path ) );
		}
		if ( preg_match( '#^(group|resource):(\d+)$#', $holder, $found ) ) {
			/* translators: %d: number of a resource group. */
			$what = 'group' === $found[1] ? __( 'Resource group %d', 'swiftling' ) : __( 'Resource %d', 'swiftling' ); // phpcs:ignore WordPress.WP.I18n.MissingTranslatorsComment -- Above.
			return sprintf( $what, (int) $found[2] ) . ' › ' . __( 'Name', 'swiftling' );
		}
		$labels = array(
			'title'                                    => __( 'Name', 'swiftling' ),
			'description'                              => __( 'Description', 'swiftling' ),
			'instructions'                             => __( 'Instructions', 'swiftling' ),
			'payments/refund_policy'                   => __( 'Refund policy', 'swiftling' ),
			'notifications/notifications_opt_in/label' => __( 'Consent to text messages', 'swiftling' ),
			'notifications/notifications_opt_in/description' => __( 'Consent to text messages', 'swiftling' ) . ' › ' . __( 'Description', 'swiftling' ),
			'mailchimp/optin_text'                     => __( 'Consent to the newsletter', 'swiftling' ),
		);
		if ( isset( $labels[ $path ] ) ) {
			$label = $labels[ $path ];
		} elseif ( preg_match( '#^fields/([^/]+)/(instructions|values/[^/]+)$#', $path, $found ) ) {
			$label = self::unescape( $found[1] ) . ' › ' . ( 'instructions' === $found[2] ? __( 'Help text', 'swiftling' ) : __( 'Option', 'swiftling' ) );
		} else {
			$label = $path;
		}
		/* translators: %d: number of an appointment type. */
		return sprintf( __( 'Appointment type %d', 'swiftling' ), (int) $holder ) . ' › ' . $label;
	}

	/**
	 * Returns a segment of a path as it was before it was escaped.
	 *
	 * @param string $segment The escaped segment.
	 */
	private static function unescape( string $segment ): string {
		return str_replace( array( '%2F', '%25' ), array( '/', '%' ), $segment );
	}

	/**
	 * Keeps the placeholders of the plugin's templates as they are when a text goes to machine
	 * translation.
	 *
	 * @param mixed $items Texts sent, by key.
	 * @return mixed
	 */
	public function keepPlaceholders( $items ) {
		return Templates::keepPlaceholders( $items, self::PLACEHOLDER );
	}
}
