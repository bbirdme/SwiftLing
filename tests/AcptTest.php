<?php
/**
 * Tests of the ACPT class.
 *
 * @package SwiftLing
 */

namespace SwiftLing\Tests;

use SwiftLing\Builders\Acpt;
use SwiftLing\Builders\Registry;

require_once __DIR__ . '/stubs/FakeAcpt.php';

/**
 * What SwiftLing does for the fields of ACPT (Advanced Custom Post Types): a page check leaves the
 * keys ACPT keeps beside a value and the values of choices as they are, text fields are text, and
 * the editor of a post lists them with their box and label, also when the page does not show them.
 */
class AcptTest extends TestCase {

	/**
	 * The class, with the field groups of a site.
	 *
	 * @var FakeAcpt
	 */
	private $acpt;

	/**
	 * Puts the fake in the registry, with a group of members as in ACPT Lite 2.1.4.
	 */
	public function set_up() {
		parent::set_up();
		register_post_type( 'sf_member', array( 'public' => true ) );
		$this->acpt         = new FakeAcpt();
		$this->acpt->groups = array(
			FakeAcpt::group(
				'sf_member',
				'sf_member_details',
				'Member details',
				array(
					'sf_member_role'  => array( 'Text', 'Role' ),
					'sf_member_quote' => array( 'Textarea', 'Quote' ),
					'sf_member_voice' => array( 'Select', 'Voice' ),
					'sf_member_since' => array( 'Number', 'Member since' ),
				)
			),
		);
		$builders           = array();
		foreach ( Registry::all() as $id => $builder ) {
			$builders[ $id ] = $builder instanceof Acpt ? $this->acpt : $builder;
		}
		self::set_static( Registry::class, 'builders', $builders );
		self::reset_static( Registry::class, 'active' );
	}

	/**
	 * Gives the registry back its own builders, which the fake replaced.
	 */
	public function tear_down() {
		self::reset_static( Registry::class, 'builders' );
		self::reset_static( Registry::class, 'active' );
		unregister_post_type( 'sf_member' );
		parent::tear_down();
	}

	/**
	 * A member with values, and the keys ACPT stores beside each, as save_acpt_meta_field_value()
	 * stores them.
	 *
	 * @return int Post ID.
	 */
	private function member() {
		$id = self::factory()->post->create( array( 'post_type' => 'sf_member' ) );
		foreach ( array(
			'sf_member_role'  => array( 'Solistă vocală', 'Text' ),
			'sf_member_quote' => array( 'Glasul munților nu tace niciodată.', 'Textarea' ),
			'sf_member_voice' => array( 'Soprano', 'Select' ),
			'sf_member_since' => array( '2016', 'Number' ),
		) as $name => list( $value, $type ) ) {
			update_post_meta( $id, 'sf_member_details_' . $name, $value );
			update_post_meta( $id, 'sf_member_details_' . $name . '_type', $type );
			update_post_meta( $id, 'sf_member_details_' . $name . '_id', '5046946d-6265-4a3d-885d-b4cce06a34a2' );
		}
		return $id;
	}

	/**
	 * ACPT shows a value with the class of its field type, which it finds by the type it keeps beside
	 * the value. A page check marked the type "Text" as a text, so ACPT found no class for it and its
	 * shortcode stopped with a fatal error: measured with ACPT Lite 2.1.4, the checked page answered 500
	 * and the editor could not check the page. The type, the ID and the value of a choice are read
	 * as stored now; text fields are still found.
	 */
	public function test_page_check_reads_field_types_as_stored() {
		$id     = $this->member();
		$read   = array();
		$leaves = $this->probe(
			static function () use ( $id, &$read ) {
				foreach ( array( 'role', 'role_type', 'role_id', 'quote', 'quote_type', 'voice', 'voice_type', 'since' ) as $name ) {
					$read[ $name ] = get_post_meta( $id, 'sf_member_details_sf_member_' . $name, true );
				}
			}
		);

		$this->assertSame( 'Text', $read['role_type'], 'ACPT finds the class of the field by its type' );
		$this->assertSame( 'Textarea', $read['quote_type'] );
		$this->assertSame( 'Select', $read['voice_type'] );
		$this->assertSame( '5046946d-6265-4a3d-885d-b4cce06a34a2', $read['role_id'] );
		$this->assertSame( 'Soprano', $read['voice'], 'A theme compares a choice with a fixed string' );
		$this->assertSame( '2016', $read['since'] );

		$marked = array();
		foreach ( $leaves as $leaf ) {
			if ( 'post:' . $id === $leaf['o'] ) {
				$marked[ $leaf['p'] ] = $leaf['v'];
			}
		}
		ksort( $marked );
		$this->assertSame(
			array(
				'meta/sf_member_details_sf_member_quote' => 'Glasul munților nu tace niciodată.',
				'meta/sf_member_details_sf_member_role'  => 'Solistă vocală',
			),
			$marked,
			'Only the text fields are candidates'
		);
	}

	/**
	 * A text field is text also as one word in lowercase; a choice and a number never are; a value
	 * of another plugin and of the options is left to the probe. Fields of terms are typed as fields
	 * of posts are.
	 */
	public function test_fields_acpt_declares() {
		$this->assertTrue( Registry::fieldHoldsText( 'post:7', 'meta/sf_member_details_sf_member_role' ) );
		$this->assertTrue( Registry::fieldHoldsText( 'post:7', 'meta/sf_member_details_sf_member_quote/@1' ), 'A second value of the same key' );
		$this->assertTrue( Registry::fieldHoldsText( 'term:3', 'meta/sf_member_details_sf_member_role' ) );
		$this->assertFalse( Registry::fieldHoldsText( 'post:7', 'meta/sf_member_details_sf_member_voice' ) );
		$this->assertFalse( Registry::fieldHoldsText( 'post:7', 'meta/sf_member_details_sf_member_since' ) );
		$this->assertFalse( Registry::fieldHoldsText( 'post:7', 'meta/sf_member_details_sf_member_role_type' ) );
		$this->assertFalse( Registry::fieldHoldsText( 'post:7', 'meta/sf_member_details_sf_member_quote_id' ) );
		$this->assertNull( Registry::fieldHoldsText( 'post:7', 'meta/subtitle' ), 'A field of another plugin' );
		$this->assertNull( Registry::fieldHoldsText( 'post:7', 'meta/other_type' ), 'A key that only ends as ACPT\'s do' );
		$this->assertNull( Registry::fieldHoldsText( 'options', 'option/sf_member_details_sf_member_role' ) );
		$this->assertSame( 'ACPT', Registry::fieldSource( 'post:7', 'meta/sf_member_details_sf_member_role' ) );
		$this->assertSame( 'Member details › Quote', $this->acpt->fieldLabel( 'post:7', 'meta/sf_member_details_sf_member_quote' ) );
		$this->assertSame( '', $this->acpt->fieldLabel( 'post:7', 'meta/sf_member_details_sf_member_quote_type' ) );
	}

	/**
	 * The editor of a member lists its text fields also when its page does not show them, each with
	 * its box and label; a choice, a number, an empty field and ACPT's own keys are left out, and a
	 * post of another type has none.
	 */
	public function test_editor_lists_text_fields() {
		$id = $this->member();
		update_post_meta( $id, 'sf_member_details_sf_member_role', '' );
		$listed = Registry::listTexts( swiftling_subject( 'post:' . $id ) );

		$this->assertSame(
			array(
				array(
					'o'     => 'post:' . $id,
					'p'     => 'meta/sf_member_details_sf_member_quote',
					'v'     => 'Glasul munților nu tace niciodată.',
					'r'     => swiftling_rule_key( 'meta:sf_member_details_sf_member_quote', '', '' ),
					'kind'  => 'paragraph',
					'place' => 'Member details › Quote',
				),
			),
			$listed
		);

		update_post_meta( $id, 'sf_member_details_sf_member_role', 'Solistă vocală' );
		$kinds = array_column( Registry::listTexts( swiftling_subject( 'post:' . $id ) ), 'kind', 'place' );
		$this->assertSame(
			array(
				'Member details › Role'  => 'text',
				'Member details › Quote' => 'paragraph',
			),
			$kinds
		);

		$this->assertSame( array(), Registry::listTexts( swiftling_subject( 'post:' . self::factory()->post->create() ) ), 'A post of another type' );
	}
}
