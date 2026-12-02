<?php
/**
 * ElementsKit without the plugin, for the tests of its class.
 *
 * @package SwiftLing
 */

namespace SwiftLing\Tests;

use SwiftLing\Builders\ElementsKit;

require_once __DIR__ . '/elementor-widget.php';

/**
 * ElementsKit, without the plugin: active, and everything else of the real class.
 */
class FakeElementsKit extends ElementsKit {
	/**
	 * Whether the plugin counts as active.
	 */
	public function isActive(): bool {
		return true;
	}
}
