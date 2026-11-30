<?php
/**
 * A booking of Events Manager without the plugin, for the tests of its class.
 *
 * @package SwiftLing
 */

namespace SwiftLing\Tests;

/**
 * A booking of Events Manager, without the plugin: its event, and the language the plugin keeps
 * with it in its meta, as EM_Booking's "language" does.
 */
class FakeEmBooking {
	/**
	 * The booking's meta, as the plugin keeps it.
	 *
	 * @var array
	 */
	public $booking_meta = array();

	/**
	 * The booking's ID: none while it is being made.
	 *
	 * @var int
	 */
	public $booking_id = 0;

	/**
	 * The event booked.
	 *
	 * @var object
	 */
	private $event;

	/**
	 * The tickets booked, as the plugin keeps them once loaded.
	 *
	 * @var object[]
	 */
	private $tickets;

	/**
	 * Makes a booking of an event.
	 *
	 * @param object   $event   The plugin's event.
	 * @param object[] $tickets The plugin's tickets booked.
	 */
	public function __construct( $event, $tickets = array() ) {
		$this->event   = $event;
		$this->tickets = $tickets;
	}

	/**
	 * Returns the event booked.
	 *
	 * @return object
	 */
	public function get_event() {
		return $this->event;
	}

	/**
	 * Returns the bookings of tickets, each with the ticket it keeps, as the plugin's email of the
	 * tickets reads them.
	 *
	 * @return object[]
	 */
	public function get_tickets_bookings() {
		$bookings = array();
		foreach ( $this->tickets as $ticket ) {
			$bookings[] = new class( $ticket ) {
				/**
				 * The ticket.
				 *
				 * @var object
				 */
				private $ticket;

				/**
				 * Keeps the ticket.
				 *
				 * @param object $ticket The plugin's ticket.
				 */
				public function __construct( $ticket ) {
					$this->ticket = $ticket;
				}

				/**
				 * Returns the ticket.
				 *
				 * @return object
				 */
				public function get_ticket() {
					return $this->ticket;
				}
			};
		}
		return $bookings;
	}

	/**
	 * Returns the booking's language, as the plugin does.
	 *
	 * @param string $prop Property.
	 * @return mixed
	 */
	public function __get( $prop ) {
		return 'language' === $prop && ! empty( $this->booking_meta['lang'] ) ? $this->booking_meta['lang'] : null;
	}

	/**
	 * Sets the booking's language, as the plugin does.
	 *
	 * @param string $prop  Property.
	 * @param mixed  $value Value.
	 */
	public function __set( $prop, $value ) {
		if ( 'language' === $prop ) {
			$this->booking_meta['lang'] = $value;
		}
	}

	/**
	 * Whether the booking has a language, as the plugin answers.
	 *
	 * @param string $prop Property.
	 */
	public function __isset( $prop ) {
		return 'language' === $prop && ! empty( $this->booking_meta['lang'] );
	}
}
