<?php
/**
 * Tutor LMS without the plugin, for the tests of its class.
 *
 * @package SwiftLing
 */

namespace SwiftLing\Tests;

use SwiftLing\Builders\TutorLms;

/**
 * Tutor LMS, without the plugin: active, with the post types and the tables of questions and
 * answers the plugin makes, and everything else of the real class.
 */
class FakeTutorLms extends TutorLms {
	/**
	 * Whether the plugin counts as active.
	 */
	public function isActive(): bool {
		return true;
	}

	/**
	 * Whether a table is in the database: the tests' tables are temporary, which MySQL does not list.
	 *
	 * @param string $table The table's name.
	 */
	protected function hasTable( string $table ): bool {
		global $wpdb;
		return in_array( $table, array( $wpdb->prefix . 'tutor_subscription_plans', $wpdb->prefix . 'tutor_subscription_plan_items' ), true );
	}

	/**
	 * Whether the current user manages a course's content as Tutor LMS decides it, see
	 * Utils::can_user_manage() in Tutor LMS 4.2.3: a user with the administrator role, or an
	 * instructor of the course (here its author).
	 *
	 * @param string $content   What the content is: course, assignment.
	 * @param int    $object_id Its ID.
	 */
	protected function userCanManage( string $content, int $object_id ): bool {
		if ( current_user_can( 'administrator' ) ) { // phpcs:ignore WordPress.WP.Capabilities.RoleFound -- The plugin checks the role.
			return true;
		}
		$course = 'course' === $content ? $object_id : (int) wp_get_post_parent_id( (int) wp_get_post_parent_id( $object_id ) );
		return $course && (int) get_post_field( 'post_author', $course ) === get_current_user_id();
	}

	/**
	 * Registers the plugin's post types as Tutor LMS 4.2 does: visitors open a course, a lesson and a
	 * quiz, never a topic or an announcement; and those of Tutor LMS Pro, an assignment and a Zoom or
	 * Google Meet lesson. Makes the plugin's tables of questions and answers, of carts and orders, and
	 * Pro's of subscription plans, with the columns it reads; the test suite makes them temporary.
	 */
	public static function install(): void {
		register_post_type(
			'courses',
			array(
				'public'   => true,
				'supports' => array( 'title', 'editor', 'excerpt', 'thumbnail' ),
				'rewrite'  => array( 'slug' => 'courses' ),
			)
		);
		register_post_type( 'lesson', array( 'public' => true ) );
		register_post_type(
			'tutor_quiz',
			array(
				'public'  => true,
				'show_ui' => false,
			)
		);
		register_post_type( 'topics', array( 'public' => false ) );
		register_post_type( 'tutor_announcements', array( 'public' => false ) );
		// Tutor LMS Pro 4.2.3: an assignment has rights of its own that no role is given, and the
		// plugin does not map them to WordPress's.
		register_post_type(
			'tutor_assignments',
			array(
				'public'       => true,
				'map_meta_cap' => false,
				'capabilities' => array(
					'edit_post'          => 'edit_tutor_assignment',
					'read_post'          => 'read_tutor_assignment',
					'delete_post'        => 'delete_tutor_assignment',
					'delete_posts'       => 'delete_tutor_assignments',
					'edit_posts'         => 'edit_tutor_assignments',
					'edit_others_posts'  => 'edit_others_tutor_assignments',
					'publish_posts'      => 'publish_tutor_assignments',
					'read_private_posts' => 'read',
					'create_posts'       => 'edit_tutor_assignments',
				),
			)
		);
		register_post_type( 'tutor_zoom_meeting', array( 'public' => true ) );
		register_post_type( 'tutor-google-meet', array( 'public' => true ) );

		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- The plugin's tables, made for a test.
		$wpdb->query( "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}tutor_quiz_questions ( question_id bigint(20) unsigned NOT NULL AUTO_INCREMENT, quiz_id bigint(20) unsigned DEFAULT NULL, question_title text, question_description longtext, answer_explanation longtext, question_type varchar(50) DEFAULT NULL, question_mark decimal(9,2) DEFAULT NULL, question_settings longtext, question_order int(11) DEFAULT NULL, PRIMARY KEY (question_id) )" );
		$wpdb->query( "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}tutor_quiz_question_answers ( answer_id bigint(20) unsigned NOT NULL AUTO_INCREMENT, belongs_question_id bigint(20) unsigned DEFAULT NULL, belongs_question_type varchar(250) DEFAULT NULL, answer_title text, is_correct tinyint(4) DEFAULT NULL, image_id bigint(20) DEFAULT NULL, answer_two_gap_match text, answer_view_format varchar(250) DEFAULT NULL, answer_settings text, answer_order int(11) DEFAULT 0, PRIMARY KEY (answer_id) )" );
		$wpdb->query( "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}tutor_carts ( id bigint(20) unsigned NOT NULL AUTO_INCREMENT, user_id bigint(20) unsigned NOT NULL, coupon_code varchar(50) DEFAULT NULL, PRIMARY KEY (id) )" );
		$wpdb->query( "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}tutor_cart_items ( id bigint(20) unsigned NOT NULL AUTO_INCREMENT, cart_id bigint(20) unsigned NOT NULL, course_id bigint(20) unsigned NOT NULL, PRIMARY KEY (id) )" );
		$wpdb->query( "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}tutor_order_items ( id bigint(20) unsigned NOT NULL AUTO_INCREMENT, order_id bigint(20) unsigned NOT NULL, item_id bigint(20) unsigned NOT NULL, PRIMARY KEY (id) )" );
		$wpdb->query( "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}tutor_subscription_plans ( id bigint(20) unsigned NOT NULL AUTO_INCREMENT, payment_type varchar(50) NOT NULL DEFAULT 'recurring', plan_type varchar(50) NOT NULL, plan_name varchar(255) NOT NULL, short_description varchar(255) NULL, description text, is_featured tinyint(1) DEFAULT 0, featured_text varchar(255) NULL, is_enabled tinyint(1) DEFAULT 1, plan_order bigint(20) unsigned DEFAULT 0, PRIMARY KEY (id) )" );
		$wpdb->query( "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}tutor_subscription_plan_items ( id bigint(20) unsigned NOT NULL AUTO_INCREMENT, plan_id bigint(20) unsigned NOT NULL, object_name varchar(50) NOT NULL, object_id bigint(20) unsigned NOT NULL, PRIMARY KEY (id) )" );
		// phpcs:enable
	}
}
