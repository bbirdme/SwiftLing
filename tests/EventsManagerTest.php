<?php
/**
 * Tests of the class of Events Manager.
 *
 * @package SwiftLing
 */

namespace SwiftLing\Tests;

use SwiftLing\Builders\EventsManager;
use SwiftLing\Builders\Registry;

require_once __DIR__ . '/stubs/FakeEventsManager.php';
require_once __DIR__ . '/stubs/FakeEmBooking.php';

/**
 * What SwiftLing translates of Events Manager beyond its posts: the texts the plugin prints from its
 * own objects, its tickets, also those of a recurrence, and the texts of its settings, with their
 * placeholders kept.
 */
class EventsManagerTest extends TestCase {

	/**
	 * The class, with the plugin's types of post and tables.
	 *
	 * @var FakeEventsManager
	 */
	private $em;

	/**
	 * Puts the fake in the registry and hooks it, as on a site with the plugin.
	 */
	public function set_up() {
		parent::set_up();
		FakeEventsManager::install();
		$this->em = new FakeEventsManager();
		$builders = array();
		foreach ( Registry::all() as $id => $builder ) {
			$builders[ $id ] = $builder instanceof EventsManager ? $this->em : $builder;
		}
		self::set_static( Registry::class, 'builders', $builders );
		self::reset_static( Registry::class, 'active' );
		$this->em->register();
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
	 * Returns a text the editor offers.
	 *
	 * @param array  $result What check() or the list of a subject returned.
	 * @param string $needle Words in the value.
	 * @return array The text.
	 */
	private function offered( $result, $needle ) {
		foreach ( array_merge( $result['sections']['page'], isset( $result['sections']['fields'] ) ? $result['sections']['fields'] : array() ) as $unit ) {
			if ( false !== strpos( $unit['v'], $needle ) ) {
				return $unit;
			}
		}
		$this->fail( 'The editor offers no text with "' . $needle . '".' );
		return array();
	}

	/**
	 * Whether the editor offers a text with some words.
	 *
	 * @param array  $result What check() or the list of a subject returned.
	 * @param string $needle Words in the value.
	 */
	private static function offers( $result, $needle ) {
		foreach ( array_merge( $result['sections']['page'], isset( $result['sections']['fields'] ) ? $result['sections']['fields'] : array() ) as $unit ) {
			if ( false !== strpos( $unit['v'], $needle ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Runs an action of the plugin, as it does.
	 *
	 * @param string $hook    The action.
	 * @param mixed  ...$args Its arguments.
	 */
	private static function em( $hook, ...$args ) {
		do_action( $hook, ...$args ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- The plugin's own actions, as it runs them.
	}

	/**
	 * Returns an event as the plugin loads it: an object with copies of the post's texts.
	 *
	 * @param int $post_id Post ID.
	 * @return object
	 */
	private static function event_object( $post_id ) {
		$post = get_post( $post_id );
		return (object) array(
			'post_id'      => $post_id,
			'event_name'   => $post->post_title,
			'post_content' => $post->post_content,
			'post_excerpt' => '',
		);
	}

	/**
	 * Returns a location as the plugin loads it, with its address from the plugin's table.
	 *
	 * @param int $post_id Post ID.
	 * @return object
	 */
	private static function location_object( $post_id ) {
		return (object) array(
			'post_id'          => $post_id,
			'location_name'    => get_post( $post_id )->post_title,
			'post_content'     => '',
			'location_address' => 'Mlinska ulica 12',
			'location_town'    => 'Varaždin',
			'location_state'   => '',
			'location_region'  => '',
		);
	}

	/**
	 * The plugin prints an event's name and notes and a location's name and address from its own
	 * objects: a page check finds them under the post's paths and the location's own, a page in a
	 * language shows them translated, and a form of the plugin that saves an object it loaded saves
	 * what was stored.
	 */
	public function test_event_and_location_from_the_plugins_objects() {
		$event    = self::factory()->post->create(
			array(
				'post_type'    => EventsManager::EVENT,
				'post_title'   => 'Dan otvorenog vrta',
				'post_content' => 'Dođite na dan među biljem.',
			)
		);
		$location = self::factory()->post->create(
			array(
				'post_type'  => EventsManager::LOCATION,
				'post_title' => 'Zelena dvorana',
			)
		);
		$render   = static function () use ( $event, $location ) {
			$shown = array( self::event_object( $event ), self::location_object( $location ) );
			self::em( 'em_event', $shown[0], $event, 'post_id' );
			self::em( 'em_location', $shown[1], $location, 'post_id' );
			return $shown;
		};
		$result   = $this->check( 'post:' . $location, $render );
		$street   = $this->offered( $result, 'Mlinska ulica' );
		$this->assertSame( EventsManager::BASE . '/location_address', $street['p'] );
		$this->assertSame( 'Address', Registry::fieldLabel( $street['o'], $street['p'] ) );
		$name   = $this->offered( $result, 'Zelena dvorana' );
		$result = $this->check( 'post:' . $event, $render );
		$title  = $this->offered( $result, 'Dan otvorenog vrta' );
		$this->assertSame( 'field/post_title', $title['p'] );

		$this->translate( $title['o'], $title['p'], 'Dan otvorenog vrta', 'de', 'Tag des offenen Gartens' );
		$this->translate( $name['o'], $name['p'], 'Zelena dvorana', 'de', 'Grüne Halle' );
		$this->translate( $street['o'], $street['p'], 'Mlinska ulica 12', 'de', 'Mühlenstraße 12' );

		$this->show_in( 'de' );
		list( $shown_event, $shown_location ) = $render();
		$this->assertSame( 'Tag des offenen Gartens', $shown_event->event_name );
		$this->assertSame( 'Grüne Halle', $shown_location->location_name );
		$this->assertSame( 'Mühlenstraße 12', $shown_location->location_address );
		$this->assertSame( 'Varaždin', $shown_location->location_town, 'A text without a translation stays' );

		self::em( 'em_event_save_pre', $shown_event );
		self::em( 'em_location_save_pre', $shown_location );
		$this->assertSame( 'Dan otvorenog vrta', $shown_event->event_name, 'Saved as stored' );
		$this->assertSame( 'Mlinska ulica 12', $shown_location->location_address );

		$this->reset_state();
		list( $original ) = $render();
		$this->assertSame( 'Dan otvorenog vrta', $original->event_name );
	}

	/**
	 * A ticket is a row of the plugin's table: the editor of its event offers its name and description.
	 * A recurrence has no post, and its ticket is a copy of its recurring event's ticket: it shows that
	 * ticket's translation.
	 */
	public function test_tickets_of_an_event_and_its_recurrences() {
		global $wpdb;
		$post = self::factory()->post->create(
			array(
				'post_type'  => EventsManager::EVENT,
				'post_title' => 'Tjedni klub sjemenja',
			)
		);
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery -- The plugin's tables, filled for a test.
		$wpdb->insert(
			$wpdb->prefix . 'em_events',
			array(
				'post_id'    => $post,
				'event_name' => 'Tjedni klub sjemenja',
				'event_type' => 'recurring',
			)
		);
		$recurring = (int) $wpdb->insert_id;
		$wpdb->insert(
			$wpdb->prefix . 'em_events',
			array(
				'event_name' => 'Tjedni klub sjemenja',
				'event_type' => 'recurrence',
			)
		);
		$recurrence = (int) $wpdb->insert_id;
		$wpdb->insert(
			$wpdb->prefix . 'em_tickets',
			array(
				'event_id'           => $recurring,
				'ticket_name'        => 'Mjesto za stolom',
				'ticket_description' => 'Mjesto za stolom kluba.',
			)
		);
		$ticket = (int) $wpdb->insert_id;
		$wpdb->insert(
			$wpdb->prefix . 'em_tickets',
			array(
				'event_id'      => $recurrence,
				'ticket_name'   => 'Mjesto za stolom',
				'ticket_parent' => $ticket,
			)
		);
		$copy = (int) $wpdb->insert_id;
		// phpcs:enable

		$result = $this->check( 'post:' . $post, '__return_null' );
		$name   = $this->offered( $result, 'Mjesto za stolom' );
		$this->assertSame( EventsManager::ticketPath( $ticket, 'name' ), $name['p'] );
		$this->assertSame( 'Ticket ' . $ticket . ' › Name', $name['place'] );
		$this->offered( $result, 'Mjesto za stolom kluba' );

		$this->translate( $name['o'], $name['p'], 'Mjesto za stolom', 'de', 'Platz am Tisch' );
		$tickets = static function () use ( $recurring, $recurrence, $ticket, $copy ) {
			$own  = (object) array(
				'ticket_id'          => $ticket,
				'event_id'           => $recurring,
				'ticket_parent'      => null,
				'ticket_name'        => 'Mjesto za stolom',
				'ticket_description' => '',
			);
			$date = (object) array(
				'ticket_id'          => $copy,
				'event_id'           => $recurrence,
				'ticket_parent'      => $ticket,
				'ticket_name'        => 'Mjesto za stolom',
				'ticket_description' => '',
			);
			self::em( 'em_ticket', $own, array(), $ticket );
			self::em( 'em_ticket', $date, array(), $copy );
			return array( $own, $date );
		};

		$this->show_in( 'de' );
		list( $own, $date ) = $tickets();
		$this->assertSame( 'Platz am Tisch', $own->ticket_name );
		$this->assertSame( 'Platz am Tisch', $date->ticket_name, 'The ticket of a recurrence shows its parent\'s translation' );

		$this->reset_state();
		list( $own ) = $tickets();
		$this->assertSame( 'Mjesto za stolom', $own->ticket_name );
	}

	/**
	 * The plugin's settings that hold text are a subject of their own, also the message after a
	 * booking, which no page check sees, and a page in a language shows them translated. A format of
	 * dates is never offered nor marked.
	 */
	public function test_settings_offered_and_translated() {
		update_option( 'dbem_search_form_submit', 'Traži' );
		update_option( 'dbem_booking_feedback_pending', 'Rezervacija je primljena.' );
		update_option( 'dbem_date_format', 'j. F Y.' );

		$result = swiftling_save_field_list( swiftling_subject( EventsManager::SETTINGS_SUBJECT ) );
		$search = $this->offered( $result, 'Traži' );
		$booked = $this->offered( $result, 'Rezervacija je primljena' );
		$this->assertSame( 'Search form submit', $search['place'] );
		$this->assertFalse( self::offers( $result, 'j. F Y.' ), 'A format of dates is no text' );

		$this->translate( 'options', $search['p'], 'Traži', 'de', 'Suchen' );
		$this->translate( 'options', $booked['p'], 'Rezervacija je primljena.', 'de', 'Buchung erhalten.' );

		$this->show_in( 'de' );
		$this->assertSame( 'Suchen', get_option( 'dbem_search_form_submit' ) );
		$this->assertSame( 'Buchung erhalten.', get_option( 'dbem_booking_feedback_pending' ) );
		$this->assertSame( 'j. F Y.', get_option( 'dbem_date_format' ) );

		$leaves = $this->probe(
			function () {
				$this->assertNotSame( 'Traži', get_option( 'dbem_search_form_submit' ) );
				$this->assertSame( 'j. F Y.', get_option( 'dbem_date_format' ), 'A format of dates is never marked' );
			}
		);
		$this->assertSame( array( 'Traži' ), array_values( wp_list_pluck( $leaves, 'v' ) ) );
	}

	/**
	 * A format places the event's fields with placeholders: a translation that leaves one out shows
	 * the original, and machine translation keeps them as they are.
	 */
	public function test_formats_keep_their_placeholders() {
		update_option( 'dbem_single_event_format', '<h3>Kada</h3><p>#_EVENTDATES #_{j. M}</p>' );
		$result = swiftling_save_field_list( swiftling_subject( EventsManager::SETTINGS_SUBJECT ) );
		$when   = $this->offered( $result, 'Kada' );

		$this->translate( 'options', $when['p'], $when['v'], 'de', str_replace( 'Kada', 'Wann', $when['v'] ) );
		$this->show_in( 'de' );
		$this->assertSame( '<h3>Wann</h3><p>#_EVENTDATES #_{j. M}</p>', get_option( 'dbem_single_event_format' ) );

		$this->reset_state();
		$this->translate( 'options', $when['p'], $when['v'], 'de', str_replace( array( 'Kada', ' #_{j. M}' ), array( 'Wann', '' ), $when['v'] ) );
		$this->show_in( 'de' );
		$this->assertSame( '<h3>Kada</h3><p>#_EVENTDATES #_{j. M}</p>', get_option( 'dbem_single_event_format' ), 'A placeholder is missing' );

		$items = apply_filters( 'swiftling_machine_items', array( 'a' => array( 'text' => '<p>Kada: #_EVENTDATES #_{j. M}</p>' ) ) );
		$this->assertSame( array( '#_EVENTDATES', '#_{j. M}' ), $items['a']['keep'] );
	}

	/**
	 * A booking and the search are sent from the page, in its language. An event and a location get no
	 * separate copy.
	 */
	public function test_bookings_in_the_language_and_no_copies() {
		foreach ( array( 'booking_add', 'booking_form_summary', 'search_events' ) as $action ) {
			$this->assertTrue( Registry::sendsForm( $action ), $action );
		}
		$this->assertFalse( Registry::sendsForm( 'booking_save' ) );
		foreach ( array( EventsManager::EVENT, EventsManager::LOCATION ) as $type ) {
			$this->assertFalse( swiftling_can_have_copies( get_post( self::factory()->post->create( array( 'post_type' => $type ) ) ) ), $type );
		}
	}

	/**
	 * Sends the emails of a booking as EM_Booking::email() does: the person who booked first, from its
	 * template with the event's name put in, then the site's owner, after the plugin asks for the
	 * owner's addresses. Returns what each email said, the names of the tickets booked in it, and the
	 * locale it was written in.
	 *
	 * @param FakeEmBooking $booking The booking.
	 * @return array{user: string, user_tickets: string, user_locale: string, admin: string, admin_tickets: string, admin_locale: string, admin_link: string}
	 */
	private static function send_emails( $booking ) {
		self::em( 'em_booking_email_before_send', $booking );
		$name    = static function ( $template ) use ( $booking ) {
			return str_replace( '#_EVENTNAME', $booking->get_event()->event_name, (string) $template );
		};
		$tickets = static function () use ( $booking ) {
			$names = array();
			foreach ( $booking->get_tickets_bookings() as $ticket_booking ) {
				$names[] = $ticket_booking->get_ticket()->ticket_name;
			}
			return implode( ', ', $names );
		};
		$sent    = array(
			'user'         => $name( get_option( 'dbem_bookings_email_pending_subject' ) ),
			'user_tickets' => $tickets(),
			'user_locale'  => determine_locale(),
		);
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- The plugin's own filter, as it runs it.
		apply_filters( 'em_booking_admin_emails', array( 'owner@example.com' ), $booking );
		$sent['admin']         = $name( get_option( 'dbem_bookings_contact_email_pending_subject' ) );
		$sent['admin_tickets'] = $tickets();
		$sent['admin_locale']  = determine_locale();
		$sent['admin_link']    = home_url( '/' );
		self::em( 'em_booking_email_after_send', $booking );
		return $sent;
	}

	/**
	 * Sets the templates of a pending booking's emails and the event booked, with its name and its
	 * ticket's name translated.
	 *
	 * @return array{0: int, 1: array, 2: int} The event's post, the texts the editor offers of the
	 *         settings, and the ticket.
	 */
	private function booking_setup() {
		global $wpdb;
		update_option( 'dbem_bookings_email_pending_subject', 'Rezervacija čeka: #_EVENTNAME' );
		update_option( 'dbem_bookings_email_pending_body', 'Poštovani #_BOOKINGNAME, rezervirali ste #_EVENTNAME.' );
		update_option( 'dbem_bookings_email_registration_subject', 'Vaš novi račun' );
		update_option( 'dbem_bookings_contact_email_pending_subject', 'Nova rezervacija: #_EVENTNAME' );
		$event = self::factory()->post->create(
			array(
				'post_type'  => EventsManager::EVENT,
				'post_title' => 'Dan otvorenog vrta',
			)
		);
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery -- The plugin's tables, filled for a test.
		$wpdb->insert(
			$wpdb->prefix . 'em_events',
			array(
				'post_id'    => $event,
				'event_name' => 'Dan otvorenog vrta',
			)
		);
		$wpdb->insert(
			$wpdb->prefix . 'em_tickets',
			array(
				'event_id'    => (int) $wpdb->insert_id,
				'ticket_name' => 'Šetnja vrtom',
			)
		);
		$ticket = (int) $wpdb->insert_id;
		// phpcs:enable
		$result = $this->check(
			'post:' . $event,
			static function () use ( $event ) {
				self::em( 'em_event', self::event_object( $event ), $event, 'post_id' );
			}
		);
		$title  = $this->offered( $result, 'Dan otvorenog vrta' );
		$this->translate( $title['o'], $title['p'], 'Dan otvorenog vrta', 'de', 'Tag des offenen Gartens' );
		$walk = $this->offered( $result, 'Šetnja vrtom' );
		$this->translate( $walk['o'], $walk['p'], 'Šetnja vrtom', 'de', 'Gartenspaziergang' );
		return array( $event, swiftling_save_field_list( swiftling_subject( EventsManager::SETTINGS_SUBJECT ) ), $ticket );
	}

	/**
	 * The templates of the emails to the person who booked are offered with the plugin's settings, the
	 * templates of the emails to the site's owner are not. A booking from a page in a language keeps
	 * that language; its email to the person who booked is written in it, and the email to the site's
	 * owner in the original: the event's name, the locale its dates are written in and the addresses.
	 * The page goes on in its language afterwards.
	 */
	public function test_booking_emails_from_a_page_in_a_language() {
		list( $event, $settings ) = $this->booking_setup();
		$subject                  = $this->offered( $settings, 'Rezervacija čeka' );
		$this->offered( $settings, 'rezervirali ste' );
		$this->offered( $settings, 'Vaš novi račun' );
		$this->assertFalse( self::offers( $settings, 'Nova rezervacija' ), 'The email to the site\'s owner is not offered' );
		$this->translate( 'options', $subject['p'], $subject['v'], 'de', 'Buchung wartet: #_EVENTNAME' );

		$this->show_in( 'de' );
		$page_locale = determine_locale();
		$shown       = self::event_object( $event );
		self::em( 'em_event', $shown, $event, 'post_id' );
		$booking = new FakeEmBooking( $shown );
		self::em( 'em_booking_get_post_pre', $booking );
		$this->assertSame( 'de_DE', $booking->language, 'The booking keeps the language of the page' );

		$sent = self::send_emails( $booking );
		$this->assertSame( 'Buchung wartet: Tag des offenen Gartens', $sent['user'] );
		$this->assertSame( $page_locale, $sent['user_locale'], 'Written in the page\'s own locale, nothing switched' );
		$this->assertSame( 'Nova rezervacija: Dan otvorenog vrta', $sent['admin'], 'The site\'s owner reads the original' );
		$this->assertSame( swiftling_site_locale(), $sent['admin_locale'] );
		$this->assertStringNotContainsString( 'lang=de', $sent['admin_link'] );

		$this->assertSame( 'Tag des offenen Gartens', $shown->event_name, 'The page goes on in its language' );
		$this->assertSame( 'translate', swiftling_mode() );
		$this->assertSame( $page_locale, determine_locale() );
	}

	/**
	 * An email the plugin sends later from its admin, as when the booking is approved, is written in
	 * the language the person booked in, also the tickets the admin loaded before, and the email to the
	 * site's owner in the original. The admin goes on in the original. A booking without a language
	 * gets the original.
	 */
	public function test_booking_email_sent_later_in_the_language_of_the_booking() {
		list( $event, $settings, $ticket_id ) = $this->booking_setup();
		$subject                              = $this->offered( $settings, 'Rezervacija čeka' );
		$this->translate( 'options', $subject['p'], $subject['v'], 'de', 'Buchung wartet: #_EVENTNAME' );

		$this->reset_state();
		$admin = self::event_object( $event );
		self::em( 'em_event', $admin, $event, 'post_id' );
		$ticket = (object) array(
			'ticket_id'          => $ticket_id,
			'ticket_parent'      => null,
			'ticket_name'        => 'Šetnja vrtom',
			'ticket_description' => '',
		);
		self::em( 'em_ticket', $ticket, array(), $ticket_id );
		$booking           = new FakeEmBooking( $admin, array( $ticket ) );
		$booking->language = 'de_DE';

		$sent = self::send_emails( $booking );
		$this->assertSame( 'Buchung wartet: Tag des offenen Gartens', $sent['user'] );
		$this->assertSame( 'Gartenspaziergang', $sent['user_tickets'], 'A ticket loaded before shows its translation' );
		$this->assertSame( 'de_DE', $sent['user_locale'] );
		$this->assertSame( 'Nova rezervacija: Dan otvorenog vrta', $sent['admin'] );
		$this->assertSame( 'Šetnja vrtom', $sent['admin_tickets'] );
		$this->assertSame( swiftling_site_locale(), $sent['admin_locale'] );

		$this->assertSame( 'Dan otvorenog vrta', $admin->event_name, 'The admin goes on in the original' );
		$this->assertSame( 'Šetnja vrtom', $ticket->ticket_name );
		$this->assertNotSame( 'translate', swiftling_mode() );
		$this->assertSame( swiftling_site_locale(), determine_locale() );

		$sent = self::send_emails( new FakeEmBooking( $admin ) );
		$this->assertSame( 'Rezervacija čeka: Dan otvorenog vrta', $sent['user'], 'A booking without a language' );
	}

	/**
	 * The plugin's search looks in its tables, which hold the originals. On a page in a language it also
	 * finds the events whose translation matches: by the event's own texts, the dates of a recurring
	 * event, and the events at a location found by its translation. The original words still find them,
	 * and a page in the original searches as before.
	 */
	public function test_search_finds_translations() {
		global $wpdb;
		update_option( 'dbem_locations_enabled', 1 );
		$garden = self::factory()->post->create(
			array(
				'post_type'  => EventsManager::EVENT,
				'post_title' => 'Dan otvorenog vrta',
			)
		);
		$club   = self::factory()->post->create(
			array(
				'post_type'  => EventsManager::EVENT,
				'post_title' => 'Tjedni klub sjemenja',
			)
		);
		$hall   = self::factory()->post->create(
			array(
				'post_type'  => EventsManager::LOCATION,
				'post_title' => 'Zelena dvorana',
			)
		);
		foreach ( array( $garden, $club, $hall ) as $post ) {
			$this->check(
				'post:' . $post,
				static function () use ( $post ) {
					get_the_title( $post );
				}
			);
		}
		$this->translate( 'post:' . $garden, 'field/post_title', 'Dan otvorenog vrta', 'de', 'Tag des offenen Gartens' );
		$this->translate( 'post:' . $club, 'field/post_title', 'Tjedni klub sjemenja', 'de', 'Wöchentlicher Saatgutclub' );
		$this->translate( 'post:' . $hall, 'field/post_title', 'Zelena dvorana', 'de', 'Grüne Halle' );
		swiftling_refresh_index( array( $garden, $club, $hall ) );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery -- The plugin's tables, filled for a test.
		$wpdb->insert(
			$wpdb->prefix . 'em_locations',
			array(
				'post_id'       => $hall,
				'location_name' => 'Zelena dvorana',
			)
		);
		$location = (int) $wpdb->insert_id;
		$wpdb->insert(
			$wpdb->prefix . 'em_events',
			array(
				'post_id'    => $garden,
				'event_name' => 'Dan otvorenog vrta',
			)
		);
		$open_day = (int) $wpdb->insert_id;
		$wpdb->insert(
			$wpdb->prefix . 'em_events',
			array(
				'post_id'    => $club,
				'event_name' => 'Tjedni klub sjemenja',
				'event_type' => 'recurring',
			)
		);
		$recurring = (int) $wpdb->insert_id;
		$wpdb->insert( $wpdb->prefix . 'em_event_recurrences', array( 'event_id' => $recurring ) );
		$set = (int) $wpdb->insert_id;
		$wpdb->insert(
			$wpdb->prefix . 'em_events',
			array(
				'event_name'        => 'Tjedni klub sjemenja',
				'event_type'        => 'recurrence',
				'recurrence_set_id' => $set,
			)
		);
		$date = (int) $wpdb->insert_id;
		$wpdb->insert(
			$wpdb->prefix . 'em_events',
			array(
				'event_name'  => 'Sajam',
				'location_id' => $location,
			)
		);
		$fair = (int) $wpdb->insert_id;
		// phpcs:enable

		$found  = static function ( $words ) use ( $wpdb ) {
			$like = '%' . $wpdb->esc_like( $words ) . '%';
			// As the plugin writes its search, then hands it on.
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- The plugin's own filter, as it runs it.
			$conditions = apply_filters( 'em_events_build_sql_conditions', array( 'search' => $wpdb->prepare( '(event_name LIKE %s)', $like ) ), array( 'search' => $words ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- The plugin's table, searched as the plugin does, in a test.
			$ids = array_map( 'intval', $wpdb->get_col( "SELECT event_id FROM {$wpdb->prefix}em_events WHERE " . $conditions['search'] ) );
			sort( $ids );
			return $ids;
		};
		$places = static function ( $words ) use ( $wpdb ) {
			$like = '%' . $wpdb->esc_like( $words ) . '%';
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- The plugin's own filter, as it runs it.
			$conditions = apply_filters( 'em_locations_build_sql_conditions', array( 'search' => $wpdb->prepare( '(location_name LIKE %s)', $like ) ), array( 'search' => $words ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- As above.
			return array_map( 'intval', $wpdb->get_col( "SELECT location_id FROM {$wpdb->prefix}em_locations WHERE " . $conditions['search'] ) );
		};

		$this->assertSame( array(), $found( 'offenen Garten' ), 'The original page searches the originals only' );

		$this->show_in( 'de' );
		$this->assertSame( array( $open_day ), $found( 'offenen Garten' ) );
		$this->assertSame( array( $open_day ), $found( 'otvorenog' ), 'The original words still find it' );
		$this->assertSame( array( $recurring, $date ), $found( 'Saatgutclub' ), 'A recurring event and its dates' );
		$this->assertSame( array( $fair ), $found( 'Grüne Halle' ), 'An event at a location found by its translation' );
		$this->assertSame( array(), $found( 'nichts dergleichen' ) );
		$this->assertSame( array( $location ), $places( 'Grüne Halle' ) );

		update_option( 'dbem_locations_enabled', 0 );
		$this->assertSame( array(), $found( 'Grüne Halle' ), 'The plugin searches no locations' );
	}
}
