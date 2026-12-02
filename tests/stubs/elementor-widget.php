<?php
/**
 * A stand-in for an Elementor widget, for the tests of classes that change a widget's settings
 * before it renders. Elementor itself is not loaded, so its class does not count as active.
 *
 * @package SwiftLing
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedNamespaceFound, Generic.Files.OneObjectStructurePerFile -- Elementor's own namespace and class, as the plugin names them.

namespace Elementor;

if ( ! class_exists( '\Elementor\Widget_Base', false ) ) {
	/**
	 * An Elementor widget: its name and its settings.
	 */
	class Widget_Base {
		/**
		 * The widget's name, as "elementskit-login-form".
		 *
		 * @var string
		 */
		private $name;

		/**
		 * The widget's settings, by name.
		 *
		 * @var array<string, mixed>
		 */
		private $settings;

		/**
		 * Makes a widget.
		 *
		 * @param string $name     Name.
		 * @param array  $settings Settings.
		 */
		public function __construct( string $name, array $settings ) {
			$this->name     = $name;
			$this->settings = $settings;
		}

		/**
		 * Returns the widget's name.
		 */
		public function get_name(): string {
			return $this->name;
		}

		/**
		 * Returns a setting, or every setting.
		 *
		 * @param string $key Setting name, or empty for all.
		 * @return mixed
		 */
		public function get_settings( $key = '' ) {
			return '' === $key ? $this->settings : ( $this->settings[ $key ] ?? null );
		}

		/**
		 * Sets a setting.
		 *
		 * @param string $key   Setting name.
		 * @param mixed  $value Value.
		 */
		public function set_settings( $key, $value ): void {
			$this->settings[ $key ] = $value;
		}
	}
}
