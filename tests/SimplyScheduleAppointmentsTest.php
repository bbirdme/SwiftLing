<?php
/**
 * Tests of the class of Simply Schedule Appointments.
 *
 * @package SwiftLing
 */

namespace SwiftLing\Tests;

use SwiftLing\Builders\Registry;
use SwiftLing\Builders\SimplyScheduleAppointments;

require_once __DIR__ . '/stubs/FakeSimplyScheduleAppointments.php';

/**
 * What SwiftLing translates of Simply Schedule Appointments: its appointment types where the plugin
 * prepares them, the requests of its frame in the language of the page, and its emails in the
 * language the customer booked in, those to the staff in the original.
 */
class SimplyScheduleAppointmentsTest extends TestCase {

	/**
	 * The class, with the locales of the appointments.
	 *
	 * @var FakeSimplyScheduleAppointments
	 */
	private $ssa;

	/**
	 * The appointment type of the tests, as the plugin prepares it.
	 *
	 * @var array
	 */
	private $type = array(
		'id'           => 1,
		'title'        => 'Obilazak vrta',
		'description'  => 'Šetnja među biljem.',
		'instructions' => 'Ponesite cipele za travu.',
		'slug'         => 'obilazak-vrta',
		'duration'     => 60,
	);

	/**
	 * Puts the fake in the registry and hooks it, with the plugin's notifications: one to the staff,
	 * one to the customer.
	 */
	public function set_up() {
		parent::set_up();
		$this->ssa = new FakeSimplyScheduleAppointments();
		$builders  = array();
		foreach ( Registry::all() as $id => $builder ) {
			$builders[ $id ] = $builder instanceof SimplyScheduleAppointments ? $this->ssa : $builder;
		}
		self::set_static( Registry::class, 'builders', $builders );
		self::reset_static( Registry::class, 'active' );
		$this->ssa->register();
		swiftling_test_ssa()->appointment_type_model->types = array( $this->type );
		update_option(
			SimplyScheduleAppointments::OPTION,
			wp_json_encode(
				array(
					'global'        => array( 'admin_email' => 'vrt@example.org' ),
					'notifications' => array(
						'notifications' => array(
							array(
								'id'      => 101,
								'title'   => 'Booked (staff)',
								'sent_to' => array( '{{admin_email}}' ),
								'subject' => '{{ customer_name }} je rezervirao',
								'message' => 'Nova rezervacija.',
							),
							array(
								'id'      => 102,
								'title'   => 'Booked (customer)',
								'sent_to' => array( '{{customer_email}}' ),
								'subject' => 'Vaš termin, {{ customer_name }}',
								'message' => '<p>Hvala na rezervaciji.</p>',
							),
						),
					),
				)
			)
		);
	}

	/**
	 * Gives the registry back its own builders, which the fake replaced.
	 */
	public function tear_down() {
		self::reset_static( Registry::class, 'builders' );
		self::reset_static( Registry::class, 'active' );
		parent::tear_down();
	}

	/**
	 * Returns the units the subject of the plugin's settings stores, by original.
	 *
	 * @return array<string, array>
	 */
	private function units() {
		$units = array();
		foreach ( swiftling_save_field_list( swiftling_subject( 'simply-schedule-appointments-settings' ) )['units'] as $unit ) {
			$units[ $unit['v'] ] = $unit;
		}
		return $units;
	}

	/**
	 * The subject of the plugin's settings offers the texts of the appointment types and the templates
	 * of the emails to the customer, not those to the staff, nor any other setting. Translated, a type
	 * the plugin prepares in a language has its texts in it; the original keeps them.
	 */
	public function test_types_and_emails_to_the_customer_offered_and_translated() {
		$units = $this->units();
		foreach ( array( 'Obilazak vrta', 'Šetnja među biljem.', 'Ponesite cipele za travu.', 'Vaš termin, {{ customer_name }}', '<p>Hvala na rezervaciji.</p>' ) as $text ) {
			$this->assertArrayHasKey( $text, $units, $text );
		}
		$this->assertArrayNotHasKey( 'Nova rezervacija.', $units, 'An email to the staff' );
		$this->assertArrayNotHasKey( 'vrt@example.org', $units );
		$this->assertSame( 'Appointment type 1 › Name', Registry::fieldLabel( $units['Obilazak vrta']['o'], $units['Obilazak vrta']['p'] ) );
		$this->assertSame( 'Booked (customer) › Subject', Registry::fieldLabel( 'options', $units['Vaš termin, {{ customer_name }}']['p'] ) );
		$this->assertFalse( Registry::fieldHoldsText( 'options', 'option/' . SimplyScheduleAppointments::OPTION . '/@json/notifications/notifications/#101/subject' ) );

		$this->translate( $units['Obilazak vrta']['o'], $units['Obilazak vrta']['p'], 'Obilazak vrta', 'de', 'Gartenrundgang' );
		$this->show_in( 'de' );
		$type = apply_filters( 'ssa/appointment_type/prepare_item_for_response', $this->type, 1, 0 ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WordPress.NamingConventions.ValidHookName.UseUnderscores -- The plugin's own filter, as it runs it.
		$this->assertSame( 'Gartenrundgang', $type['title'] );
		$this->assertSame( 'obilazak-vrta', $type['slug'] );

		$this->reset_state();
		$type = apply_filters( 'ssa/appointment_type/prepare_item_for_response', $this->type, 1, 0 ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WordPress.NamingConventions.ValidHookName.UseUnderscores -- As above.
		$this->assertSame( 'Obilazak vrta', $type['title'], 'The original' );
	}

	/**
	 * The plugin's frame and its booking are answered in the language of the page: the frame's
	 * requests name the frame, whose address names the page. Other routes of the plugin are not.
	 */
	public function test_requests_of_the_frame_in_the_language_of_the_page() {
		$frame = 'http://example.org/wp-json/ssa/v1/embed-inner?ssa_locale=de_DE&booking_url=' . rawurlencode( 'http://example.org/termin/?lang=de' );
		$this->assertSame( 'http://example.org/termin/?lang=de', Registry::sentFrom( $frame ) );
		$this->assertSame( 'http://example.org/termin/', Registry::sentFrom( 'http://example.org/termin/' ) );

		$_SERVER['HTTP_REFERER'] = $frame;
		foreach ( array(
			'/wp-json/ssa/v1/appointment_types/1/availability' => 'de',
			'/wp-json/ssa/v1/appointments'    => 'de',
			'/wp-json/ssa/v1/appointments/14' => 'de',
			'/wp-json/ssa/v1/settings'        => '',
		) as $uri => $expected ) {
			$_SERVER['REQUEST_URI'] = $uri;
			$decided                = &swiftling_decided_language();
			$decided                = null;
			$this->assertSame( $expected, swiftling_decide_translation_language(), $uri );
		}
	}

	/**
	 * While the plugin sends a notification of an appointment, the request is in the language the
	 * customer booked in when it goes to the customer, and in the original when it goes to the staff,
	 * also in a request in a language; afterwards it is as it was. The email to the customer is written
	 * again from the translation of its template; the one to the staff stays.
	 */
	public function test_emails_in_the_language_of_the_booking() {
		$units = $this->units();
		$this->translate( 'options', $units['Vaš termin, {{ customer_name }}']['p'], 'Vaš termin, {{ customer_name }}', 'de', 'Ihr Termin, {{ customer_name }}' );
		$this->ssa->locales = array( 7 => 'de_DE' );

		$seen = array();
		$send = function ( $payload ) use ( &$seen ) {
			$state  = &swiftling_state();
			$seen[] = $state['mode'] . ':' . $state['language'];
			if ( 102 === $payload['notification']['id'] ) {
				$seen[] = apply_filters( 'ssa/notifications/email/args', array( 'subject' => 'Vaš termin, Ana' ), $this->notification( 102 ), array( 'customer_name' => 'Ana' ), new \stdClass(), 'customer' )['subject']; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WordPress.NamingConventions.ValidHookName.UseUnderscores -- The plugin's own filter, as it runs it.
			} else {
				$seen[] = apply_filters( 'ssa/notifications/email/args', array( 'subject' => 'Ana je rezervirao' ), $this->notification( 101 ), array( 'customer_name' => 'Ana' ), new \stdClass(), 'staff' )['subject']; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WordPress.NamingConventions.ValidHookName.UseUnderscores -- As above.
			}
		};
		add_action( 'ssa_fire_appointment_booked_notifications', $send, 10, 1 );

		$this->show_in( 'fr' );
		foreach ( array( 102, 101 ) as $notification ) {
			do_action( // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- The plugin's own action, as it runs it.
				'ssa_fire_appointment_booked_notifications', // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- The plugin's own hook, as it runs it.
				array(
					'notification' => array( 'id' => $notification ),
					'appointment'  => array( 'id' => 7 ),
				),
				array()
			);
		}
		$this->assertSame( array( 'translate:de', 'Ihr Termin, Ana', ':', 'Ana je rezervirao' ), $seen );
		$this->assertSame( 'translate', swiftling_mode() );
		$this->assertSame( 'fr', swiftling_state()['language'], 'The request as it was' );
		remove_action( 'ssa_fire_appointment_booked_notifications', $send, 10 );
	}

	/**
	 * Returns a notification of the tests' settings, as the plugin read them first in the request,
	 * untranslated.
	 *
	 * @param int $id The notification's ID.
	 * @return array
	 */
	private function notification( $id ) {
		foreach ( json_decode( swiftling_raw_option( SimplyScheduleAppointments::OPTION ), true )['notifications']['notifications'] as $notification ) {
			if ( $id === $notification['id'] ) {
				return $notification;
			}
		}
		return array();
	}

	/**
	 * An appointment type of the plugin's paid editions, as the plugin prepares it for its form: fields
	 * of the booking form, consent to text messages and to the newsletter, a refund policy, a team
	 * member and a group of resources.
	 *
	 * @var array
	 */
	private $paid = array(
		'id'                          => 2,
		'title'                       => 'Radionica',
		'description'                 => '',
		'instructions'                => '',
		'custom_customer_information' => array(
			array(
				'field'        => 'Name',
				'type'         => 'single-text',
				'values'       => '',
				'instructions' => '',
			),
			array(
				'field'        => 'Veličina vrta',
				'type'         => 'single-text',
				'values'       => '',
				'instructions' => 'Koliko je velik vaš vrt?',
			),
			array(
				'field'        => 'Grupa',
				'type'         => 'radios',
				'values'       => array( 'Odrasli', 'Djeca' ),
				'instructions' => '',
			),
			array(
				'field'        => 'Zanima me',
				'type'         => 'checkboxes',
				'values'       => array( 'Ruže', 'Metvica', 'Ruže & lavanda' ),
				'instructions' => '',
			),
		),
		'notifications'               => array(
			'fields'               => array(),
			'notifications_opt_in' => array(
				'enabled'     => true,
				'label'       => 'Pošaljite mi SMS podsjetnik',
				'description' => 'Jedna poruka dan prije.',
			),
		),
		'payments'                    => array(
			'price'         => '10',
			'currency'      => 'EUR',
			'refund_policy' => 'Puni povrat do dan prije.',
		),
		'mailchimp'                   => array(
			'enabled'    => true,
			'optin_text' => 'Prijavite me na novosti',
		),
		'staff_objects'               => array(
			array(
				'id'           => 1,
				'name'         => 'Ana',
				'display_name' => 'Ana Vrtlarica',
			),
		),
		'resources_objects'           => array(
			array(
				'id'            => 3,
				'title'         => 'Dio vrta',
				'resource_type' => 'identifiable',
				'resources'     => array(
					array(
						'id'    => 9,
						'title' => 'Ružičnjak',
					),
				),
			),
		),
	);

	/**
	 * Adds the type of the paid editions to the plugin's types and returns the units of the subject of
	 * the plugin's settings.
	 *
	 * @return array<string, array>
	 */
	private function paid_units() {
		swiftling_test_ssa()->appointment_type_model->types[] = $this->paid;
		return $this->units();
	}

	/**
	 * Saves the translation of a unit into German.
	 *
	 * @param array  $units    The units, by original.
	 * @param string $original The unit's original.
	 * @param string $text     Its translation.
	 */
	private function translate_unit( $units, $original, $text ) {
		$this->assertArrayHasKey( $original, $units, $original );
		$this->translate( $units[ $original ]['o'], $units[ $original ]['p'], $original, 'de', $text );
	}

	/**
	 * The subject of the plugin's settings offers the texts of the paid editions a visitor reads: the
	 * name of each field of the booking form once, as the plugin keeps their names for every type, the
	 * help text and the options of a field, the consents, the refund policy and the names of resources.
	 * Not the names of the fields the plugin translates itself, such as Name, nor of team members.
	 * Translated, a type prepared in a language has them in it; the fields keep their names, under
	 * which the plugin keeps the answers.
	 */
	public function test_texts_of_paid_editions_offered_and_translated() {
		$units  = $this->paid_units();
		$labels = array(
			'Veličina vrta'               => 'Booking form › Veličina vrta',
			'Koliko je velik vaš vrt?'    => 'Appointment type 2 › Veličina vrta › Help text',
			'Djeca'                       => 'Appointment type 2 › Grupa › Option',
			'Metvica'                     => 'Appointment type 2 › Zanima me › Option',
			'Pošaljite mi SMS podsjetnik' => 'Appointment type 2 › Consent to text messages',
			'Jedna poruka dan prije.'     => 'Appointment type 2 › Consent to text messages › Description',
			'Puni povrat do dan prije.'   => 'Appointment type 2 › Refund policy',
			'Prijavite me na novosti'     => 'Appointment type 2 › Consent to the newsletter',
			'Dio vrta'                    => 'Resource group 3 › Name',
			'Ružičnjak'                   => 'Resource 9 › Name',
		);
		foreach ( $labels as $text => $label ) {
			$this->assertArrayHasKey( $text, $units, $text );
			$this->assertSame( $label, Registry::fieldLabel( $units[ $text ]['o'], $units[ $text ]['p'] ), $text );
		}
		foreach ( array( 'Name', 'Ana Vrtlarica', 'Ana', 'EUR' ) as $text ) {
			$this->assertArrayNotHasKey( $text, $units, $text );
		}

		$this->translate_unit( $units, 'Koliko je velik vaš vrt?', 'Wie groß ist Ihr Garten?' );
		$this->translate_unit( $units, 'Djeca', 'Kinder' );
		$this->translate_unit( $units, 'Pošaljite mi SMS podsjetnik', 'SMS-Erinnerung senden' );
		$this->translate_unit( $units, 'Puni povrat do dan prije.', 'Volle Erstattung bis einen Tag vorher.' );
		$this->translate_unit( $units, 'Prijavite me na novosti', 'Newsletter abonnieren' );
		$this->translate_unit( $units, 'Dio vrta', 'Gartenbereich' );
		$this->translate_unit( $units, 'Ružičnjak', 'Rosengarten' );
		$this->show_in( 'de' );
		$type = apply_filters( 'ssa/appointment_type/prepare_item_for_response', $this->paid, 2, 0 ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WordPress.NamingConventions.ValidHookName.UseUnderscores -- The plugin's own filter, as it runs it.
		$this->assertSame( 'Veličina vrta', $type['custom_customer_information'][1]['field'], 'The name the answer is kept under' );
		$this->assertSame( 'Wie groß ist Ihr Garten?', $type['custom_customer_information'][1]['instructions'] );
		$this->assertSame( array( 'Odrasli', 'Kinder' ), $type['custom_customer_information'][2]['values'] );
		$this->assertSame( 'SMS-Erinnerung senden', $type['notifications']['notifications_opt_in']['label'] );
		$this->assertSame( 'Volle Erstattung bis einen Tag vorher.', $type['payments']['refund_policy'] );
		$this->assertSame( 'Newsletter abonnieren', $type['mailchimp']['optin_text'] );
		$this->assertSame( 'Gartenbereich', $type['resources_objects'][0]['title'] );
		$this->assertSame( 'Rosengarten', $type['resources_objects'][0]['resources'][0]['title'] );
		$this->assertSame( 'Ana Vrtlarica', $type['staff_objects'][0]['display_name'] );

		$this->reset_state();
		$type = apply_filters( 'ssa/appointment_type/prepare_item_for_response', $this->paid, 2, 0 ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WordPress.NamingConventions.ValidHookName.UseUnderscores -- As above.
		$this->assertSame( array( 'Odrasli', 'Djeca' ), $type['custom_customer_information'][2]['values'], 'The original' );
	}

	/**
	 * The plugin's frame shows the name of a field of the booking form from its own list of names, by
	 * the name the field has: on a page in a language, the frame gets the translated names before the
	 * plugin sets its list, so they are in the list the plugin's app reads. Not on the original.
	 */
	public function test_names_of_fields_in_the_frame() {
		$units = $this->paid_units();
		$this->translate_unit( $units, 'Veličina vrta', 'Gartengröße' );

		$this->show_in( 'de' );
		ob_start();
		do_action( 'ssa_booking_head' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- The plugin's own action, as it runs it.
		$head = (string) ob_get_clean();
		$this->assertStringContainsString( 'ssa_translations', $head );
		$this->assertStringContainsString( trim( wp_json_encode( array( 'Veličina vrta' => 'Gartengröße' ) ), '{}' ), $head );
		$this->assertStringNotContainsString( '"Name"', $head );

		$this->reset_state();
		ob_start();
		do_action( 'ssa_booking_head' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- As above.
		$this->assertSame( '', (string) ob_get_clean(), 'The original' );
	}

	/**
	 * The plugin keeps the option a visitor chose as its text: a booking or a change of it made on a
	 * page in a language keeps the original option, as one made on the original does, so the site's
	 * staff and the plugin's integrations see one value. A text the visitor typed stays as typed.
	 */
	public function test_chosen_options_kept_in_the_original() {
		$units = $this->paid_units();
		$this->translate_unit( $units, 'Djeca', 'Kinder' );
		$this->translate_unit( $units, 'Ruže', 'Rosen' );
		$answers = array(
			'Name'          => 'Ana',
			'Veličina vrta' => 'Kinder',
			'Grupa'         => 'Kinder',
			'Zanima me'     => array( 'Rosen', 'Metvica' ),
		);
		$kept    = array(
			'Name'          => 'Ana',
			'Veličina vrta' => 'Kinder',
			'Grupa'         => 'Djeca',
			'Zanima me'     => array( 'Ruže', 'Metvica' ),
		);

		$this->show_in( 'de' );
		$data = apply_filters(
			'ssa/appointment/before_insert', // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WordPress.NamingConventions.ValidHookName.UseUnderscores -- The plugin's own hook, as it runs it.
			array(
				'appointment_type_id'  => '2',
				'customer_information' => $answers,
			),
			''
		);
		$this->assertSame( $kept, $data['customer_information'] );
		$data = apply_filters( 'ssa/appointment/before_update', array( 'customer_information' => $answers ), array( 'appointment_type_id' => '2' ), 5, array() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WordPress.NamingConventions.ValidHookName.UseUnderscores -- As above.
		$this->assertSame( $kept, $data['customer_information'], 'A change' );

		$this->reset_state();
		$data = apply_filters( 'ssa/appointment/before_update', array( 'customer_information' => $answers ), array( 'appointment_type_id' => '2' ), 5, array() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WordPress.NamingConventions.ValidHookName.UseUnderscores -- As above.
		$this->assertSame( $answers, $data['customer_information'], 'On the original' );
	}

	/**
	 * A visitor on a page in a language reads the options they chose in it: in the answer of the
	 * plugin's REST API about an appointment, which its frame shows after a booking and when it is
	 * changed, and in an email to the customer, which also names each field in it; the plugin escapes
	 * the values of an email for HTML. Other routes and the original stay as they are.
	 */
	public function test_chosen_options_shown_in_the_language() {
		$units = $this->paid_units();
		$this->translate_unit( $units, 'Djeca', 'Kinder' );
		$this->translate_unit( $units, 'Ruže', 'Rosen' );
		$this->translate_unit( $units, 'Ruže & lavanda', 'Rosen & Lavendel' );
		$this->translate_unit( $units, 'Veličina vrta', 'Gartengröße' );
		$appointment = array(
			'id'                   => 5,
			'appointment_type_id'  => '2',
			'customer_information' => array(
				'Grupa'     => 'Djeca',
				'Zanima me' => array( 'Ruže', 'Metvica' ),
			),
		);

		$this->show_in( 'de' );
		foreach ( array(
			'/ssa/v1/appointments/5' => 'Kinder',
			'/ssa/v1/appointments'   => 'Kinder',
			'/ssa/v1/settings'       => 'Djeca',
		) as $route => $expected ) {
			$request  = new \WP_REST_Request( 'GET', $route );
			$response = apply_filters(
				'rest_post_dispatch', // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own filter, as it runs it.
				new \WP_REST_Response(
					array(
						'response_code' => 200,
						'error'         => '',
						'data'          => $appointment,
					)
				),
				rest_get_server(),
				$request
			);
			$this->assertSame( $expected, $response->get_data()['data']['customer_information']['Grupa'], $route );
		}

		$vars = apply_filters(
			'ssa/templates/get_template_vars', // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WordPress.NamingConventions.ValidHookName.UseUnderscores -- The plugin's own hook, as it runs it.
			array(
				'Appointment' => array(
					'appointment_type_id'          => '2',
					'customer_information'         => array(
						'Name'          => 'Ana',
						'Veličina vrta' => '50 m²',
						'Grupa'         => 'Djeca',
						'Zanima me'     => array( 'Ruže', 'Ruže &amp; lavanda' ),
					),
					'customer_information_strings' => array(
						'Name'          => 'Ana',
						'Veličina vrta' => '50 m²',
						'Grupa'         => 'Djeca',
						'Zanima me'     => 'Ruže, Ruže &amp; lavanda',
					),
				),
			),
			'notification'
		);
		$this->assertSame( 'Kinder', $vars['Appointment']['customer_information']['Grupa'] );
		$this->assertSame( array( 'Rosen', 'Rosen &amp; Lavendel' ), $vars['Appointment']['customer_information']['Zanima me'] );
		$this->assertSame(
			array(
				'Name'        => 'Ana',
				'Gartengröße' => '50 m²',
				'Grupa'       => 'Kinder',
				'Zanima me'   => 'Rosen, Rosen &amp; Lavendel',
			),
			$vars['Appointment']['customer_information_strings']
		);

		$this->reset_state();
		$response = apply_filters( 'rest_post_dispatch', new \WP_REST_Response( array( 'data' => $appointment ) ), rest_get_server(), new \WP_REST_Request( 'GET', '/ssa/v1/appointments/5' ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own filter, as it runs it.
		$this->assertSame( 'Djeca', $response->get_data()['data']['customer_information']['Grupa'], 'The original' );
	}

	/**
	 * A text message to the customer, which the plugin sends to the customer's phone, is offered and
	 * written from its translation in the language the customer booked in; one to the staff's phone is
	 * neither.
	 */
	public function test_text_messages_to_the_customer() {
		$settings                                     = json_decode( swiftling_raw_option( SimplyScheduleAppointments::OPTION ), true );
		$settings['notifications']['notifications'][] = array(
			'id'      => 103,
			'title'   => 'SMS (customer)',
			'type'    => 'sms',
			'sent_to' => array(),
			'sms_to'  => array( '{{ customer_phone }}' ),
			'message' => 'Vidimo se, {{ customer_name }}',
		);
		$settings['notifications']['notifications'][] = array(
			'id'      => 104,
			'title'   => 'SMS (staff)',
			'type'    => 'sms',
			'sent_to' => array(),
			'sms_to'  => array( '{{ admin_phone }}' ),
			'message' => 'Nova rezervacija, {{ customer_name }}',
		);
		update_option( SimplyScheduleAppointments::OPTION, wp_json_encode( $settings ) );
		$units = $this->units();
		$this->assertArrayHasKey( 'Vidimo se, {{ customer_name }}', $units );
		$this->assertSame( 'SMS (customer) › Message', Registry::fieldLabel( 'options', $units['Vidimo se, {{ customer_name }}']['p'] ) );
		$this->assertArrayNotHasKey( 'Nova rezervacija, {{ customer_name }}', $units );
		$this->translate( 'options', $units['Vidimo se, {{ customer_name }}']['p'], 'Vidimo se, {{ customer_name }}', 'de', 'Bis bald, {{ customer_name }}' );
		$this->ssa->locales = array( 7 => 'de_DE' );

		$seen = array();
		$send = function ( $notification ) use ( &$seen ) {
			$state  = &swiftling_state();
			$seen[] = $state['mode'] . ':' . $state['language'];
			$seen[] = apply_filters(
				'ssa/notifications/sms/args', // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WordPress.NamingConventions.ValidHookName.UseUnderscores -- The plugin's own hook, as it runs it.
				array(
					'to_number'          => '+385911234567',
					'notification'       => $notification,
					'notification_vars'  => array( 'customer_name' => 'Ana' ),
					'appointment_object' => new \stdClass(),
					'message'            => str_replace( '{{ customer_name }}', 'Ana', $notification['message'] ),
				)
			)['message'];
		};
		add_action( SimplyScheduleAppointments::SEND_ACTION, $send, 10, 1 );
		foreach ( array( 103, 104 ) as $id ) {
			do_action( SimplyScheduleAppointments::SEND_ACTION, $this->notification( $id ), array( 'appointment' => array( 'id' => 7 ) ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- The plugin's own action, as it runs it.
		}
		remove_action( SimplyScheduleAppointments::SEND_ACTION, $send, 10 );
		$this->assertSame( array( 'translate:de', 'Bis bald, Ana', ':', 'Nova rezervacija, Ana' ), $seen );
	}

	/**
	 * The names and descriptions of the ways to pay a visitor chooses from are offered and read in the
	 * language of the page; the keys of the payment services are not offered.
	 */
	public function test_ways_to_pay_offered_and_translated() {
		$settings                     = json_decode( swiftling_raw_option( SimplyScheduleAppointments::OPTION ), true );
		$settings['offline_payments'] = array(
			'enabled'     => true,
			'title'       => 'Platite na ulazu',
			'description' => 'Gotovinom ili karticom.',
		);
		$settings['stripe']           = array(
			'enabled'    => true,
			'title'      => 'Kartica',
			'secret_key' => 'sk_test_tajna',
		);
		update_option( SimplyScheduleAppointments::OPTION, wp_json_encode( $settings ) );
		$units = $this->units();
		foreach ( array(
			'Platite na ulazu'        => 'Offline payments › Name',
			'Gotovinom ili karticom.' => 'Offline payments › Description',
			'Kartica'                 => 'Stripe › Name',
		) as $text => $label ) {
			$this->assertArrayHasKey( $text, $units, $text );
			$this->assertSame( $label, Registry::fieldLabel( 'options', $units[ $text ]['p'] ), $text );
		}
		$this->assertArrayNotHasKey( 'sk_test_tajna', $units );
		$this->assertFalse( Registry::fieldHoldsText( 'options', 'option/' . SimplyScheduleAppointments::OPTION . '/@json/stripe/secret_key' ) );

		$this->translate_unit( $units, 'Platite na ulazu', 'Am Tor bezahlen' );
		$this->show_in( 'de' );
		$this->assertSame( 'Am Tor bezahlen', json_decode( get_option( SimplyScheduleAppointments::OPTION ), true )['offline_payments']['title'] );
	}

	/**
	 * Machine translation keeps the placeholders of the plugin's templates as they are.
	 */
	public function test_placeholders_kept() {
		$items = apply_filters( 'swiftling_machine_items', array( 'a' => array( 'text' => 'Bok {{ customer_name }}, {% if x %}da{% endif %}' ) ) );
		$this->assertSame( array( '{{ customer_name }}', '{% if x %}', '{% endif %}' ), $items['a']['keep'] );
	}
}
