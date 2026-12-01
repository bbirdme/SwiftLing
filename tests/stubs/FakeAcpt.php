<?php
/**
 * ACPT without the plugin, for the tests of its class.
 *
 * @package SwiftLing
 */

namespace SwiftLing\Tests;

use SwiftLing\Builders\Acpt;

/**
 * ACPT, without the plugin: active, with the field groups its public function returns, shaped as
 * ACPT Lite 2.1.4 returns them, and everything else of the real class.
 */
class FakeAcpt extends Acpt {
	/**
	 * Field groups, as get_acpt_meta_group_objects() returns them.
	 *
	 * @var array<int, object>
	 */
	public $groups = array();

	/**
	 * Whether the plugin counts as active.
	 */
	public function isActive(): bool {
		return true;
	}

	/**
	 * Returns the groups, filtered by the post type or taxonomy they belong to, as ACPT filters them.
	 *
	 * @param array $args Filter of the groups, as belongsTo and find.
	 * @return array<int, object>
	 */
	protected function groups( array $args = array() ): array {
		if ( ! $args ) {
			return $this->groups;
		}
		return array_values(
			array_filter(
				$this->groups,
				static function ( $group ) use ( $args ) {
					foreach ( $group->belongs as $belong ) {
						$belong = (array) $belong; // ACPT names the property belongsTo.
						if ( $belong['belongsTo'] === $args['belongsTo'] && $belong['find'] === $args['find'] ) {
							return true;
						}
					}
					return false;
				}
			)
		);
	}

	/**
	 * A field group as ACPT returns it: one box with fields of the given types.
	 *
	 * @param string $post_type  Post type the group belongs to.
	 * @param string $box        Name of the box.
	 * @param string $box_label  Label of the box.
	 * @param array  $fields     Fields: name => array( type, label ).
	 * @return object
	 */
	public static function group( $post_type, $box, $box_label, array $fields ) {
		$objects = array();
		foreach ( $fields as $name => list( $type, $label ) ) {
			$objects[] = (object) array(
				'boxName' => $box,
				'db_name' => $box . '_' . $name,
				'name'    => $name,
				'label'   => $label,
				'type'    => $type,
			);
		}
		return (object) array(
			'name'    => $box . '_group',
			'belongs' => array(
				(object) array(
					'belongsTo' => 'customPostType',
					'operator'  => '=',
					'find'      => $post_type,
				),
			),
			'boxes'   => array(
				(object) array(
					'name'   => $box,
					'label'  => $box_label,
					'fields' => $objects,
				),
			),
		);
	}
}
