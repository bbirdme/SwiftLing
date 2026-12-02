<?php
/**
 * ElementsKit.
 *
 * @package SwiftLing
 */

declare( strict_types=1 );

namespace SwiftLing\Builders;

defined( 'ABSPATH' ) || exit;

/**
 * ElementsKit, Lite and Pro. Its widgets are Elementor widgets, its headers, footers and mega menu
 * panels Elementor posts, translated as Elementor's, see Elementor. This class adds what ElementsKit
 * does in its own way:
 *
 * - A mega menu panel set to load on demand ("Ajax load") is fetched from ElementsKit's REST API
 *   when a visitor opens it, named by the page that shows the menu: the request is answered in the
 *   language of that page, see sendingRoutes(). It came in the original.
 * - The login and register widgets can hide their form from signed-in visitors. A page check renders
 *   the page for the signed-in translator, so it saw only the message for signed-in visitors and
 *   never offered the texts of the form. In a page check the form shows, see showForms(); the
 *   message for signed-in visitors is then not offered.
 * - The code a Coupon Code widget lets a visitor copy is never a text, see fieldHoldsText(): a
 *   translated code would not work at the checkout.
 *
 * Checked in ElementsKit Lite 4.3.0 and Pro 4.10.11 with Elementor 4.3.5, in
 * tests/ElementsKitTest.php, and by hand on a site with both.
 */
class ElementsKit extends Builder {
	/**
	 * The route of the REST API a mega menu panel set to load on demand comes from: its namespace is
	 * registered in ElementsKit_Lite\Core\Handler_Api, the route in modules/megamenu/api.php.
	 */
	const PANEL_ROUTE = '#^/elementskit/v1/megamenu/megamenu_content/?$#';

	/**
	 * The widgets that can hide their form from signed-in visitors, and the setting that does it.
	 */
	const HIDDEN_FORMS = array(
		'elementskit-login-form'    => 'ekit_login_hide_for_logged_in',
		'elementskit-register-form' => 'ekit_register_hide_for_logged_in',
	);

	/**
	 * Fields of widgets that hold a code a visitor copies, never a text.
	 */
	const CODES = array( 'ekit_coupon_code' );

	/**
	 * Returns the class's ID.
	 */
	public function id(): string {
		return 'elementskit';
	}

	/**
	 * Returns the plugin's name, as the screens show it.
	 */
	public function name(): string {
		return 'ElementsKit';
	}

	/**
	 * Whether the plugin is on the site: Pro needs Lite.
	 */
	public function isActive(): bool {
		return class_exists( 'ElementsKit_Lite', false );
	}

	/**
	 * Whether a post is built with the plugin: none is, its widgets are Elementor's.
	 *
	 * @param int $post_id Post ID.
	 */
	public function isUsed( int $post_id ): bool { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Elementor builds the posts.
		return false;
	}

	/**
	 * Returns the route a mega menu panel set to load on demand comes from: answered in the language
	 * of the page that asks for it.
	 *
	 * @return string[]
	 */
	public function sendingRoutes(): array {
		return array( self::PANEL_ROUTE );
	}

	/**
	 * In a page check, shows the forms of the login and register widgets also to the signed-in
	 * translator the page renders for.
	 *
	 * @param string $mode  probe, control or translate.
	 * @param bool   $probe Whether the request is a page check.
	 */
	public function start( string $mode, bool $probe ): void {
		if ( $probe ) {
			add_action( 'elementor/frontend/before_render', array( $this, 'showForms' ), PHP_INT_MIN );
		}
	}

	/**
	 * Turns off the setting that hides a login or register form from signed-in visitors, just before
	 * the widget renders in a page check.
	 *
	 * @param mixed $widget Element about to render.
	 */
	public function showForms( $widget ): void {
		if ( ! swiftling_is_probe() || ! $widget instanceof \Elementor\Widget_Base || ! isset( self::HIDDEN_FORMS[ $widget->get_name() ] ) ) {
			return;
		}
		$setting = self::HIDDEN_FORMS[ $widget->get_name() ];
		if ( 'yes' === $widget->get_settings( $setting ) ) {
			$widget->set_settings( $setting, '' );
		}
	}

	/**
	 * Declares the code of a Coupon Code widget as no text: stored with a page, or the widget's
	 * default, see Elementor::readDefaults().
	 *
	 * @param string $owner Object key of the value.
	 * @param string $path  Path of the value inside its object.
	 * @return bool|null Null for any other value.
	 */
	public function fieldHoldsText( string $owner, string $path ): ?bool {
		$codes = implode( '|', self::CODES );
		if ( 0 === strpos( $owner, 'post:' ) && 1 === preg_match( '~^meta/_elementor_data/@json/.*/settings/(?:' . $codes . ')$~', $path ) ) {
			return false;
		}
		if ( 0 === strpos( $owner, 'elementor:elementskit-' ) && 1 === preg_match( '~^default/(?:' . $codes . ')$~', $path ) ) {
			return false;
		}
		return null;
	}
}
