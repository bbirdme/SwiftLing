<?php
/**
 * MailPoet's lists and custom fields without the plugin, for the tests of their class.
 *
 * @package SwiftLing
 */

namespace SwiftLing\Tests;

use SwiftLing\Builders\MailPoet;

require_once __DIR__ . '/mailpoet.php';

/**
 * MailPoet's lists and custom fields, without the plugin: active, with the tables FakeMailPoet makes.
 */
class FakeMailPoetLists extends MailPoet {
	/**
	 * Whether the plugin counts as active.
	 */
	public function isActive(): bool {
		return true;
	}
}
