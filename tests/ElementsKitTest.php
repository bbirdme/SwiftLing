<?php
/**
 * Tests of the ElementsKit class.
 *
 * @package SwiftLing
 */

namespace SwiftLing\Tests;

use SwiftLing\Builders\ElementsKit;
use SwiftLing\Builders\Registry;

require_once __DIR__ . '/stubs/FakeElementsKit.php';

/**
 * What SwiftLing does for ElementsKit, beside what it does for every Elementor widget: a mega menu
 * panel loaded on demand comes in the language of the page, a page check sees the login and
 * register forms a signed-in visitor would not, and a coupon code is never a text.
 */
class ElementsKitTest extends TestCase {

	/**
	 * Puts the fake in the registry.
	 */
	public function set_up() {
		parent::set_up();
		$builders = array();
		foreach ( Registry::all() as $id => $builder ) {
			$builders[ $id ] = $builder instanceof ElementsKit ? new FakeElementsKit() : $builder;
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
		parent::tear_down();
	}

	/**
	 * ElementsKit fetches a mega menu panel set to load on demand from its REST API, named by the
	 * page that shows the menu: the request is answered in the language of that page. Its other
	 * routes are not.
	 */
	public function test_mega_menu_panel_in_the_language_of_the_page() {
		$this->set_languages();
		$_SERVER['HTTP_REFERER'] = 'http://example.org/?lang=de';
		foreach ( array(
			'/wp-json/elementskit/v1/megamenu/megamenu_content?id=23' => 'de',
			'/wp-json/elementskit/v1/megamenu/save_menuitem_settings' => '',
		) as $uri => $expected ) {
			$_SERVER['REQUEST_URI'] = $uri;
			$decided                = &swiftling_decided_language();
			$decided                = null;
			$this->assertSame( $expected, swiftling_decide_translation_language(), $uri );
		}
	}

	/**
	 * A login or register widget set to hide its form from signed-in visitors shows it in a page
	 * check, which renders the page for the signed-in translator, so the texts of the form are
	 * offered. Visitors get the widget as it is set.
	 */
	public function test_page_check_sees_forms_hidden_from_signed_in_visitors() {
		$login    = new \Elementor\Widget_Base( 'elementskit-login-form', array( 'ekit_login_hide_for_logged_in' => 'yes' ) );
		$register = new \Elementor\Widget_Base( 'elementskit-register-form', array( 'ekit_register_hide_for_logged_in' => 'yes' ) );
		$other    = new \Elementor\Widget_Base( 'heading', array( 'ekit_login_hide_for_logged_in' => 'yes' ) );

		$state          = &swiftling_state();
		$state['probe'] = 1;
		swiftling_start( 'probe' );
		foreach ( array( $login, $register, $other ) as $widget ) {
			do_action( 'elementor/frontend/before_render', $widget ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WordPress.NamingConventions.ValidHookName.UseUnderscores -- Elementor's own action, as it runs it.
		}
		$this->assertSame( '', $login->get_settings( 'ekit_login_hide_for_logged_in' ) );
		$this->assertSame( '', $register->get_settings( 'ekit_register_hide_for_logged_in' ) );
		$this->assertSame( 'yes', $other->get_settings( 'ekit_login_hide_for_logged_in' ), 'Another widget' );

		$this->reset_state();
		$visitor = new \Elementor\Widget_Base( 'elementskit-login-form', array( 'ekit_login_hide_for_logged_in' => 'yes' ) );
		$this->set_languages();
		$this->show_in( 'de' );
		do_action( 'elementor/frontend/before_render', $visitor ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WordPress.NamingConventions.ValidHookName.UseUnderscores -- As above.
		$this->assertSame( 'yes', $visitor->get_settings( 'ekit_login_hide_for_logged_in' ), 'A page in a language' );
	}

	/**
	 * The code a Coupon Code widget lets a visitor copy is never a text, stored with the page or the
	 * widget's default: a translated code would not work at the checkout. Its other fields are left
	 * to Elementor.
	 */
	public function test_coupon_code_is_no_text() {
		$this->assertFalse( Registry::fieldHoldsText( 'post:5', 'meta/_elementor_data/@json/#a1b2c3d/settings/ekit_coupon_code' ) );
		$this->assertFalse( Registry::fieldHoldsText( 'elementor:elementskit-coupon-code', 'default/ekit_coupon_code' ) );
		$this->assertNull( Registry::fieldHoldsText( 'post:5', 'meta/_elementor_data/@json/#a1b2c3d/settings/ekit_coupon_text' ) );
		$this->assertNull( Registry::fieldHoldsText( 'post:5', 'meta/ekit_coupon_code' ) );
	}
}
