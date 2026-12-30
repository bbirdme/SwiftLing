<?php
/**
 * Tests of the class of MailPoet.
 *
 * @package SwiftLing
 */

namespace SwiftLing\Tests;

use MailPoet\API\API;
use MailPoet\Entities\SubscriberEntity;
use MailPoet\Newsletter\NewslettersRepository;
use MailPoet\Subscribers\ConfirmationEmailMailer;
use SwiftLing\Builders\MailPoet as MailPoetLists;
use SwiftLing\Builders\MailPoetConfirmation;
use SwiftLing\Builders\Registry;
use SwiftLing\Forms\MailPoet;

require_once __DIR__ . '/stubs/FakeMailPoet.php';
require_once __DIR__ . '/stubs/FakeMailPoetLists.php';

/**
 * What SwiftLing translates of MailPoet: the texts of a form's blocks and its message after
 * subscribing, offered by form, and put into the HTML the plugin printed, wherever it printed it; the
 * names of its lists and the labels and choices of its custom fields, offered once, in its forms and on
 * the page to manage a subscription; and the language a visitor subscribed in, kept as a tag.
 */
class MailPoetTest extends TestCase {

	/**
	 * The class.
	 *
	 * @var FakeMailPoet
	 */
	private $mailpoet;

	/**
	 * The class of the plugin's lists and custom fields.
	 *
	 * @var FakeMailPoetLists
	 */
	private $lists;

	/**
	 * The blocks of the form of the tests: a paragraph, a field with a value it is filled with, and a
	 * button in columns.
	 *
	 * @var array
	 */
	private $body = array(
		array(
			'type'   => 'paragraph',
			'id'     => 'paragraph',
			'params' => array( 'content' => 'Savjeti iz vrta.' ),
		),
		array(
			'type'   => 'text',
			'id'     => 'first_name',
			'params' => array(
				'label' => 'Ime',
				'value' => 'Gost',
			),
		),
		array(
			'type' => 'columns',
			'body' => array(
				array(
					'type'   => 'submit',
					'id'     => 'submit',
					'params' => array( 'label' => 'Pretplati se!' ),
				),
			),
		),
	);

	/**
	 * Puts the fake in the registry and hooks it, with the plugin's table and a form.
	 */
	public function set_up() {
		parent::set_up();
		FakeMailPoet::install(
			$this->body,
			array(
				'success_message' => 'Provjerite poštu.',
				'segments'        => array( 1 ),
			)
		);
		$this->mailpoet = new FakeMailPoet();
		$this->lists    = new FakeMailPoetLists();
		$builders       = array();
		foreach ( Registry::all() as $id => $builder ) {
			if ( $builder instanceof MailPoet ) {
				$builder = $this->mailpoet;
			} elseif ( $builder instanceof MailPoetLists ) {
				$builder = $this->lists;
			}
			$builders[ $id ] = $builder;
		}
		self::set_static( Registry::class, 'builders', $builders );
		self::reset_static( Registry::class, 'active' );
		$this->mailpoet->register();
		$this->lists->register();
		API::$tags = array();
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
	 * Returns a form as the plugin prints it: its blocks rendered, and the message after subscribing.
	 *
	 * @param array|null $body The blocks, if not those of the tests.
	 */
	private function printed( $body = null ) {
		$renderer = new \MailPoet\Form\Renderer();
		return '<form class="mailpoet_form"><input type="hidden" name="data[form_id]" value="1" />' . $renderer->renderBlocks( $body ?? $this->body, array(), 1 ) . "<div class=\"mailpoet_message\"><p class=\"mailpoet_validate_success\" style=\"display:none;\">Provjerite poštu.\n</p></div></form>";
	}

	/**
	 * Translates every text of the form into German.
	 */
	private function translate_form() {
		$units = array();
		foreach ( swiftling_save_field_list( swiftling_subject( 'mailpoet-form:1' ) )['units'] as $unit ) {
			$units[ $unit['v'] ] = $unit;
		}
		foreach ( array(
			'Savjeti iz vrta.'  => 'Tipps aus dem Garten.',
			'Ime'               => 'Vorname',
			'Pretplati se!'     => 'Abonnieren!',
			'Provjerite poštu.' => 'Sehen Sie in Ihr Postfach.',
		) as $original => $text ) {
			$this->translate( $units[ $original ]['o'], $units[ $original ]['p'], $original, 'de', $text );
		}
	}

	/**
	 * A form offers the texts of its blocks, also in columns, and its message after subscribing; not the
	 * value a field is filled with, which the plugin keeps. A form in the plugin's bin is not listed.
	 */
	public function test_texts_offered() {
		$units = array();
		foreach ( swiftling_save_field_list( swiftling_subject( 'mailpoet-form:1' ) )['units'] as $unit ) {
			$units[ $unit['v'] ] = $unit;
		}
		$this->assertSame( array( 'Savjeti iz vrta.', 'Ime', 'Pretplati se!', 'Provjerite poštu.' ), array_keys( $units ) );
		$this->assertSame( 'First name › Label', Registry::fieldLabel( $units['Ime']['o'], $units['Ime']['p'] ) );
		$this->assertSame( 'Message after subscribing', Registry::fieldLabel( $units['Provjerite poštu.']['o'], $units['Provjerite poštu.']['p'] ) );

		self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_content' => '<!-- wp:mailpoet/subscription-form-block {"formId":1} /-->',
			)
		);
		$forms = $this->mailpoet->forms();
		$this->assertCount( 1, $forms );
		$this->assertSame( 1, $forms[0]['pages'] );
		$this->assertSame( array( 'mailpoet', 'mailpoet_subscription_form' ), $this->mailpoet->sendingActions() );
	}

	/**
	 * Translated, a form the plugin printed is printed in the language of the page, with names of its
	 * own, wherever it was printed, as often as it was; the original stays, and so does a form another
	 * plugin changed, and HTML without a form.
	 */
	public function test_printed_form_translated() {
		$this->translate_form();
		$page = '<main>Vrt</main>' . $this->printed() . '<aside>' . $this->printed() . '</aside>';
		$this->assertSame( 11, has_filter( 'the_content', array( $this->mailpoet, 'translateMarkup' ) ), 'After the plugin adds its forms below the content' );
		$this->assertSame( $page, $this->mailpoet->translateMarkup( $page ), 'The original' );

		$this->show_in( 'de' );
		$html = apply_filters( 'mailpoet_form_widget_post_process', $page, array( 'form_id' => 1 ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- The plugin's own filter, as it runs it.
		$this->assertSame( 2, substr_count( $html, '<label>Vorname</label>' ) );
		$this->assertSame( 2, substr_count( $html, 'placeholder="Vorname"' ) );
		$this->assertSame( 2, substr_count( $html, '<p class="mailpoet_form_paragraph">Tipps aus dem Garten.</p>' ) );
		$this->assertSame( 2, substr_count( $html, 'placeholder="Abonnieren!"' ) );
		$this->assertSame( 2, substr_count( $html, '>Sehen Sie in Ihr Postfach.</p>' ) );
		$this->assertSame( 2, substr_count( $html, 'value="Gost"' ), 'The value a field is filled with' );
		$this->assertStringStartsWith( '<main>Vrt</main>', $html );
		preg_match_all( '/mailpoet_error_\w+/', $html, $names );
		$this->assertCount( 4, array_unique( $names[0] ), 'Names of its own for each field of each printed form' );

		$changed = str_replace( '<label>Ime</label>', '<label>Ime *</label>', $this->printed() );
		$this->assertStringContainsString( '<label>Ime *</label>', $this->mailpoet->translateMarkup( $changed ), 'Changed by another plugin' );
		$this->assertSame( '<p>Ime</p>', $this->mailpoet->translateMarkup( '<p>Ime</p>' ) );
	}

	/**
	 * A form printed at the foot of the page, as a popup, is translated there; in the original, nothing
	 * printed there is kept back.
	 */
	public function test_form_at_the_foot_of_the_page() {
		$this->translate_form();
		$level = ob_get_level();
		$this->mailpoet->startFooter();
		$this->assertSame( $level, ob_get_level(), 'The original' );
		$this->mailpoet->endFooter();

		$this->show_in( 'de' );
		ob_start();
		$this->mailpoet->startFooter();
		echo $this->printed(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The plugin's form, as it prints it.
		$this->mailpoet->endFooter();
		$this->assertStringContainsString( '<label>Vorname</label>', (string) ob_get_clean() );
		$this->assertSame( $level, ob_get_level() );
	}

	/**
	 * Returns the texts the subject of the plugin's lists and custom fields offers, by their originals.
	 *
	 * @return array<string, array>
	 */
	private function lists_units() {
		$units = array();
		foreach ( swiftling_save_field_list( swiftling_subject( 'mailpoet-lists' ) )['units'] as $unit ) {
			$units[ $unit['v'] ] = $unit;
		}
		return $units;
	}

	/**
	 * Translates names of lists, labels and choices of custom fields into German.
	 *
	 * @param array<string, string> $texts Original => German.
	 */
	private function translate_lists( array $texts ) {
		$units = $this->lists_units();
		foreach ( $texts as $original => $text ) {
			$this->translate( $units[ $original ]['o'], $units[ $original ]['p'], $original, 'de', $text );
		}
	}

	/**
	 * The names of the plugin's lists and what a visitor reads of each, and the labels and choices of its
	 * custom fields, are offered once, on a subject of their own: not the description of a list the
	 * plugin's screens show, nor lists of other kinds or in its bin.
	 */
	public function test_lists_and_fields_offered() {
		$units = $this->lists_units();
		$this->assertSame( array( 'Vrtni savjeti', 'Jednom mjesečno.', 'Sajam biljaka', 'Što uzgajate?', 'Ruže', 'Povrće & začini', 'Veličina vrta', 'Mali', 'Veliki', 'Ponude', 'Šaljite mi ponude sjemena', 'Grad' ), array_keys( $units ) );
		$this->assertSame( 'List Vrtni savjeti › Name', Registry::fieldLabel( $units['Vrtni savjeti']['o'], $units['Vrtni savjeti']['p'] ) );
		$this->assertSame( 'List Vrtni savjeti › Description', Registry::fieldLabel( $units['Jednom mjesečno.']['o'], $units['Jednom mjesečno.']['p'] ) );
		$this->assertSame( 'Field Interes › Label', Registry::fieldLabel( $units['Što uzgajate?']['o'], $units['Što uzgajate?']['p'] ) );
		$this->assertSame( 'Field Interes › Choice', Registry::fieldLabel( $units['Ruže']['o'], $units['Ruže']['p'] ) );
		$this->assertSame( 'Field Grad › Label', Registry::fieldLabel( $units['Grad']['o'], $units['Grad']['p'] ), 'A field without a label shows its name' );
		$this->assertSame( 'Interes › Label', Registry::fieldLabel( 'mailpoet:1', 'form/texts/fields/1/label' ), "A custom field's block in a form, by the field's name" );
		$this->assertSame( 'First name › Label', Registry::fieldLabel( 'mailpoet:1', 'form/texts/fields/first_name/label' ) );
	}

	/**
	 * Translated, a form shows the names of the lists a visitor chooses from and the choices of its
	 * custom fields in the language of the page, also where its own texts are rendered again; the value
	 * of a choice, which the plugin keeps with the subscriber, stays in the original, and so does a name
	 * without a translation. Translating twice changes nothing more; the original stays.
	 */
	public function test_form_lists_and_choices_translated() {
		global $wpdb;
		$body = array_merge(
			$this->body,
			array(
				array(
					'type'   => 'segment',
					'id'     => 'segments',
					'params' => array(
						'label'  => 'Liste:',
						'values' => array( array( 'id' => '2' ), array( 'id' => '3' ) ),
					),
				),
				array(
					'type'   => 'select',
					'id'     => '1',
					'params' => array(
						'label'  => 'Što uzgajate?',
						'values' => array( array( 'value' => 'Ruže' ), array( 'value' => 'Povrće & začini' ) ),
					),
				),
				array(
					'type'   => 'radio',
					'id'     => '2',
					'params' => array(
						'label'  => 'Veličina vrta',
						'values' => array( array( 'value' => 'Mali' ), array( 'value' => 'Veliki' ) ),
					),
				),
				array(
					'type'   => 'checkbox',
					'id'     => '3',
					'params' => array(
						'label'  => 'Ponude',
						'values' => array( array( 'value' => 'Šaljite mi ponude sjemena' ) ),
					),
				),
			)
		);
		$wpdb->update( $wpdb->prefix . 'mailpoet_forms', array( 'body' => serialize( $body ) ), array( 'id' => 1 ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- The tests' form, as the plugin stores it.
		$this->translate_form();
		$this->translate_lists(
			array(
				'Vrtni savjeti'             => 'Gartentipps',
				'Ruže'                      => 'Rosen',
				'Povrće & začini'           => 'Gemüse & Kräuter',
				'Mali'                      => 'Klein',
				'Šaljite mi ponude sjemena' => 'Schicken Sie mir Saatgut-Angebote',
			)
		);
		$page = $this->printed( $body );

		$this->show_in( 'de' );
		$html = apply_filters( 'mailpoet_form_widget_post_process', $page, array( 'form_id' => 1 ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- The plugin's own filter, as it runs it.
		$this->assertStringContainsString( '<label>Vorname</label>', $html, 'Its own texts, rendered again' );
		$this->assertMatchesRegularExpression( '#value="2" checked="checked" data-parsley-required="true" /> Gartentipps</label>#', $html );
		$this->assertMatchesRegularExpression( '#value="3" checked="checked" data-parsley-required="true" /> Sajam biljaka</label>#', $html, 'Without a translation' );
		$this->assertStringContainsString( '<option value="Ruže">Rosen</option><option value="Povrće &amp; začini">Gemüse &amp; Kräuter</option>', $html );
		$this->assertMatchesRegularExpression( '#name="data\[cf_2\]" value="Mali" data-parsley-group="custom_field_2" /> Klein</label>#', $html );
		$this->assertMatchesRegularExpression( '#name="data\[cf_2\]" value="Veliki" data-parsley-group="custom_field_2" /> Veliki</label>#', $html );
		$this->assertMatchesRegularExpression( '#name="data\[cf_3\]" value="1" data-parsley-group="custom_field_3" /> Schicken Sie mir Saatgut-Angebote</label>#', $html );
		$this->assertSame( $html, $this->mailpoet->translateMarkup( $html ), 'Translated twice' );

		$this->reset_state();
		$this->assertSame( $page, $this->mailpoet->translateMarkup( $page ), 'The original' );
	}

	/**
	 * On the page to manage a subscription, the labels of custom fields and the names of lists with what
	 * a visitor reads of each are in the language of the page, handed back to the plugin before it
	 * renders the fields; the choices are translated in what it rendered, where it names its fields with
	 * codes, and the choice the subscriber made stays chosen, with its value. The original stays.
	 */
	public function test_manage_page_translated() {
		$this->translate_lists(
			array(
				'Vrtni savjeti'    => 'Gartentipps',
				'Jednom mjesečno.' => 'Einmal im Monat.',
				'Što uzgajate?'    => 'Was bauen Sie an?',
				'Grad'             => 'Stadt',
				'Ruže'             => 'Rosen',
				'Mali'             => 'Klein',
			)
		);
		$fields = array(
			array(
				'id'     => 'cf_1',
				'type'   => 'select',
				'params' => array(
					'label'  => 'Što uzgajate?',
					'values' => array( array( 'value' => 'Ruže' ), array( 'value' => 'Povrće & začini' ) ),
					'value'  => 'Ruže',
				),
			),
			array(
				'id'     => 'cf_4',
				'type'   => 'text',
				'params' => array(
					'required' => '',
					'label'    => 'Grad',
				),
			),
			array(
				'id'     => 'segments',
				'type'   => 'segment',
				'params' => array(
					'label'  => 'Your lists',
					'values' => array(
						array(
							'id'                 => 2,
							'name'               => 'Vrtni savjeti',
							'is_checked'         => true,
							'public_description' => 'Jednom mjesečno.',
						),
						array(
							'id'                 => 3,
							'name'               => 'Sajam biljaka',
							'is_checked'         => false,
							'public_description' => '',
						),
					),
				),
			),
		);
		$select = 'data[form_field_' . base64_encode( '67fc7d4b286b_cf_1' ) . ']'; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- As the plugin names the fields of the page.
		$radio  = 'data[form_field_' . base64_encode( '97d3fa909637_cf_2' ) . ']'; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- As above.
		$page   = '<form class="mailpoet-manage-subscription" method="post" action="/wp-admin/admin-post.php" novalidate><input type="hidden" name="action" value="mailpoet_subscription_update" />'
			. '<div class="mailpoet_paragraph"><label class="mailpoet_select_label" >Što uzgajate?</label><select' . "\n      " . 'class="mailpoet_select"' . "\n      \n      " . 'name="' . $select . '" style=""><option value="">&#8211;</option><option value="Ruže" selected="selected">Ruže</option><option value="Povrće &amp; začini">Povrće &amp; začini</option></select></div>'
			. '<label class="mailpoet_radio_label" for="mailpoet_radio_2" ><input type="radio" class="mailpoet_radio" id="mailpoet_radio_2" name="' . $radio . '" value="Mali" checked="checked"data-parsley-errors-container=".mailpoet_error_1dt9c" data-parsley-group="custom_field_cf_2" /> Mali</label>'
			. '<select class="mailpoet_select" name="data[status]"><option value="subscribed" selected="selected">Subscribed</option></select></form>';

		$this->assertSame( 11, has_filter( 'the_content', array( $this->lists, 'translatePage' ) ), 'After the plugin puts the page in the content (10)' );
		$this->assertSame( $fields, apply_filters( 'mailpoet_manage_subscription_page_form_fields', $fields ), 'The original' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- The plugin's own filter, as it runs it.
		$this->assertSame( $page, $this->lists->translatePage( $page ), 'The original' );

		$this->show_in( 'de' );
		$translated = apply_filters( 'mailpoet_manage_subscription_page_form_fields', $fields ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- The plugin's own filter, as it runs it.
		$this->assertSame( 'Was bauen Sie an?', $translated[0]['params']['label'] );
		$this->assertSame( $fields[0]['params']['values'], $translated[0]['params']['values'], 'The values of choices' );
		$this->assertSame( 'Ruže', $translated[0]['params']['value'], 'What the subscriber chose' );
		$this->assertSame( 'Stadt', $translated[1]['params']['label'] );
		$this->assertSame( 'Gartentipps', $translated[2]['params']['values'][0]['name'] );
		$this->assertSame( 'Einmal im Monat.', $translated[2]['params']['values'][0]['public_description'] );
		$this->assertSame( 'Sajam biljaka', $translated[2]['params']['values'][1]['name'], 'Without a translation' );
		$this->assertSame( 2, $translated[2]['params']['values'][0]['id'] );

		$html = $this->lists->translatePage( $page );
		$this->assertStringContainsString( '<option value="Ruže" selected="selected">Rosen</option><option value="Povrće &amp; začini">Povrće &amp; začini</option>', $html );
		$this->assertStringContainsString( 'value="Mali" checked="checked"data-parsley-errors-container=".mailpoet_error_1dt9c" data-parsley-group="custom_field_cf_2" /> Klein</label>', $html );
		$this->assertStringContainsString( '<option value="subscribed" selected="selected">Subscribed</option>', $html, 'A field that is not a custom field' );
		$this->assertSame( '<p>Ruže</p>', $this->lists->translatePage( '<p>Ruže</p>' ), 'Another page' );
	}

	/**
	 * A visitor who subscribes through a form gets the name of the language of the page as a tag, so the
	 * site's owner can write to the subscribers of each language; the tag of a language the subscriber
	 * signed up in before is taken off, and other tags stay. In the original, the original's name.
	 */
	public function test_subscriber_tagged_with_language() {
		API::$tags = array( 7 => array( 'Hrvatski', 'VIP' ) );
		$this->show_in( 'de' );
		do_action( 'mailpoet_subscription_after_subscribe', new SubscriberEntity( 7 ), array(), array( 2 ), null ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- The plugin's own action, as it runs it.
		$this->assertSame( array( 'VIP', 'Deutsch' ), API::$tags[7] );

		$this->reset_state();
		do_action( 'mailpoet_subscription_after_subscribe', new SubscriberEntity( 8 ), array(), array( 2 ), null ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- As above.
		$this->assertSame( array( 'Hrvatski' ), API::$tags[8] );
	}

	/**
	 * Writes the emails to confirm a subscription into the plugin's tables: the text of its settings,
	 * the email of its newsletter editor (1) and one of a form's own (2).
	 *
	 * @param bool $editor Whether the settings say to use the newsletter editor.
	 */
	private function confirmation_emails( bool $editor ): void {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- The tests' copy of the plugin's tables.
		foreach ( array(
			'Potvrdite prijavu' => array( 'Pozdrav!', 'Potvrdi' ),
			'Klub ruža'         => array( 'Dobro došli u klub.', 'Želim ruže' ),
		) as $subject => $texts ) {
			$wpdb->insert(
				$wpdb->prefix . 'mailpoet_newsletters',
				array(
					'type'    => 'confirmation_email',
					'subject' => $subject,
					'body'    => wp_json_encode(
						array(
							'content' => array(
								'type'   => 'container',
								'blocks' => array(
									array( 'type' => 'spacer' ),
									array(
										'type' => 'text',
										'text' => '<h1>[site:title]</h1>',
									),
									array(
										'type' => 'text',
										'text' => '<p>' . $texts[0] . ' [lists_to_confirm]</p>',
									),
									array(
										'type' => 'button',
										'text' => $texts[1],
										'url'  => '[activation_link]',
									),
								),
							),
						)
					),
				)
			);
		}
		$wpdb->insert(
			$wpdb->prefix . 'mailpoet_settings',
			array(
				'name'  => 'signup_confirmation',
				'value' => serialize( // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- As the plugin stores it.
					array(
						'enabled'                => '1',
						'use_mailpoet_editor'    => $editor ? '1' : '',
						'transactional_email_id' => 1,
						'subject'                => 'Potvrda',
						'body'                   => 'Potvrdite ovdje: [activation_link]',
					)
				),
			)
		);
		// phpcs:enable
		MailPoetConfirmation::forget();
	}

	/**
	 * Hands an email to the filter, as the plugin does before it sends it.
	 *
	 * @param array $email      The email.
	 * @param int   $subscriber Subscriber ID.
	 */
	private function confirm( array $email, int $subscriber = 7 ): array {
		return apply_filters( 'mailpoet_confirmation_email', $email, new SubscriberEntity( $subscriber ), array( 'Vrtni savjeti' ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- The plugin's own filter, as it runs it.
	}

	/**
	 * The email to confirm a subscription that is sent is the one offered: that of the newsletter editor,
	 * or the text of the settings, and always the emails of single forms.
	 */
	public function test_confirmation_email_offered() {
		$this->confirmation_emails( true );
		$units = $this->lists_units();
		$this->assertArrayHasKey( 'Potvrdite prijavu', $units );
		$this->assertArrayHasKey( 'Klub ruža', $units );
		$this->assertArrayNotHasKey( 'Potvrda', $units, 'The text of the settings, not sent' );
		$this->assertArrayNotHasKey( '<h1>[site:title]</h1>', $units, 'Nothing to translate' );
		$this->assertSame( 'Confirmation email › Subject', Registry::fieldLabel( $units['Potvrdite prijavu']['o'], $units['Potvrdite prijavu']['p'] ) );
		$this->assertSame( 'Confirmation email › Text 2', Registry::fieldLabel( $units['Potvrdi']['o'], $units['Potvrdi']['p'] ) );

		$GLOBALS['wpdb']->query( "DELETE FROM {$GLOBALS['wpdb']->prefix}mailpoet_newsletters" ); // phpcs:ignore WordPress.DB -- The tests' copy of the plugin's table.
		$GLOBALS['wpdb']->query( "DELETE FROM {$GLOBALS['wpdb']->prefix}mailpoet_settings" ); // phpcs:ignore WordPress.DB -- As above.
		$this->confirmation_emails( false );
		$this->assertArrayHasKey( 'Potvrda', $this->lists_units() );
	}

	/**
	 * A visitor who subscribes on a page in a language gets the email in it, with the names of the lists
	 * and a link to the page the plugin chose, in HTML and in plain text; in the original, or without a
	 * translation, the email stays, and so do the texts the plugin keeps.
	 */
	public function test_confirmation_email_in_the_language_of_the_page() {
		global $wpdb;
		$this->confirmation_emails( true );
		$this->translate_lists(
			array(
				'Vrtni savjeti'                      => 'Gartentipps',
				'Potvrdite prijavu'                  => 'Bitte bestätigen',
				'<p>Pozdrav! [lists_to_confirm]</p>' => '<p>Hallo! [lists_to_confirm]</p>',
				'Potvrdi'                            => 'Bestätigen',
			)
		);
		$mailer = new ConfirmationEmailMailer();
		$kept   = ( new NewslettersRepository() )->findOneById( 1 );
		$other  = ( new NewslettersRepository() )->findOneById( 2 );
		$before = $wpdb->get_col( "SELECT CONCAT( subject, body ) FROM {$wpdb->prefix}mailpoet_newsletters" ); // phpcs:ignore WordPress.DB -- The tests' copy of the plugin's table.
		$email  = $mailer->getMailBodyWithCustomizer( new SubscriberEntity( 7 ), array( 'Vrtni savjeti' ), $kept, 55 );
		$this->assertSame( $email, $this->confirm( $email ), 'The original' );

		$this->show_in( 'de' );
		$sent = $this->confirm( $email );
		$this->assertSame( 'Bitte bestätigen', $sent['subject'] );
		$this->assertStringContainsString( '<p>Hallo! Gartentipps</p>', $sent['body']['html'] );
		$this->assertStringContainsString( '>Bestätigen</a>', $sent['body']['html'] );
		foreach ( $sent['body'] as $part ) {
			$this->assertStringContainsString( 'page_id=55', $part, 'The page the form names for the link' );
			$this->assertStringContainsString( 'action=confirm&data=abc7', $part );
		}
		$own = $mailer->getMailBodyWithCustomizer( new SubscriberEntity( 7 ), array( 'Vrtni savjeti' ), $other );
		$this->assertSame( 'Klub ruža', $this->confirm( $own )['subject'], "A form's own email, not translated: never the text of another" );
		$foreign = array(
			'subject' => 'X',
			'body'    => array(
				'html' => 'Y',
				'text' => 'Z',
			),
		);
		$this->assertSame( $foreign, $this->confirm( $foreign ), 'An email another plugin changed' );
		$this->assertSame( $before, $wpdb->get_col( "SELECT CONCAT( subject, body ) FROM {$wpdb->prefix}mailpoet_newsletters" ) ); // phpcs:ignore WordPress.DB -- As above.
	}

	/**
	 * Sent again from the admin, the email is in the language kept with the subscriber as a tag, and the
	 * request is as it was after it. While a visitor subscribes in the original, an earlier tag does not
	 * count.
	 */
	public function test_confirmation_email_sent_again() {
		$this->confirmation_emails( false );
		$this->translate_lists(
			array(
				'Potvrda'                            => 'Bestätigung',
				'Potvrdite ovdje: [activation_link]' => 'Hier bestätigen: [activation_link]',
			)
		);
		API::$tags = array(
			7 => array( 'VIP', 'Deutsch' ),
			8 => array( 'Hrvatski' ),
		);
		$texts     = array(
			'subject' => 'Potvrda',
			'body'    => 'Potvrdite ovdje: [activation_link]',
		);
		$mailer    = new ConfirmationEmailMailer();
		$email     = $mailer->getMailBody( $texts, new SubscriberEntity( 7 ), array( 'Vrtni savjeti' ) );
		$sent      = $this->confirm( $email );
		$this->assertSame( 'Bestätigung', $sent['subject'] );
		$this->assertStringContainsString( 'Hier bestätigen: http', $sent['body']['html'] );
		$this->assertSame( '', swiftling_mode(), 'Back in the original' );

		$other = $mailer->getMailBody( $texts, new SubscriberEntity( 8 ), array( 'Vrtni savjeti' ) );
		$this->assertSame( $other, $this->confirm( $other, 8 ), 'Subscribed in the original' );

		do_action( 'mailpoet_subscription_before_subscribe', array(), array( 2 ), null ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- The plugin's own action, as it runs it.
		$this->assertSame( $email, $this->confirm( $email ), 'Subscribing in the original now' );
	}

	/**
	 * A translation without the link to confirm is not sent: no one could confirm with it.
	 */
	public function test_confirmation_email_keeps_its_link() {
		$this->confirmation_emails( false );
		$this->translate_lists( array( 'Potvrdite ovdje: [activation_link]' => 'Hier bestätigen.' ) );
		$email = ( new ConfirmationEmailMailer() )->getMailBody(
			array(
				'subject' => 'Potvrda',
				'body'    => 'Potvrdite ovdje: [activation_link]',
			),
			new SubscriberEntity( 7 ),
			array( 'Vrtni savjeti' )
		);
		$this->show_in( 'de' );
		$this->assertSame( $email, $this->confirm( $email ) );
	}

	/**
	 * At the checkout of WooCommerce the email is in the language of the page, whatever language the
	 * customer subscribed in before, and the customer gets the language as a tag, as after a form.
	 */
	public function test_confirmation_email_at_the_checkout() {
		$this->confirmation_emails( false );
		$this->translate_lists( array( 'Potvrda' => 'Bestätigung' ) );
		$texts     = array(
			'subject' => 'Potvrda',
			'body'    => 'Potvrdite ovdje: [activation_link]',
		);
		$email     = ( new ConfirmationEmailMailer() )->getMailBody( $texts, new SubscriberEntity( 7 ), array( 'Vrtni savjeti' ) );
		API::$tags = array( 7 => array( 'VIP', 'Deutsch' ) );
		do_action( 'woocommerce_checkout_update_order_meta', 1, array() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own action, as it runs it.
		$this->assertSame( $email, $this->confirm( $email ), 'A checkout in the original' );
		MailPoetConfirmation::tagSubscribers();
		$this->assertSame( array( 'VIP', 'Hrvatski' ), API::$tags[7] );

		$this->show_in( 'de' );
		$this->assertSame( 'Bestätigung', $this->confirm( $email )['subject'] );
		MailPoetConfirmation::tagSubscribers();
		$this->assertSame( array( 'VIP', 'Deutsch' ), API::$tags[7] );
	}

	/**
	 * The screen where WordPress registers users has no address in a language: the email is in the
	 * language of the screen, when the site is translated into it.
	 */
	public function test_confirmation_email_while_registering() {
		$this->confirmation_emails( false );
		$this->translate_lists( array( 'Potvrda' => 'Bestätigung' ) );
		$email = ( new ConfirmationEmailMailer() )->getMailBody(
			array(
				'subject' => 'Potvrda',
				'body'    => 'Potvrdite ovdje: [activation_link]',
			),
			new SubscriberEntity( 9 ),
			array( 'Vrtni savjeti' )
		);
		$page  = $GLOBALS['pagenow'] ?? null;

		$_POST['mailpoet']  = array( 'subscribe_on_register' => '1' );
		$GLOBALS['pagenow'] = 'wp-login.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The screen the test is on; put back below.
		$german             = static function () {
			return 'de_DE';
		};
		$original           = $this->confirm( $email, 9 );
		add_filter( 'determine_locale', $german );
		$sent = $this->confirm( $email, 9 );
		remove_filter( 'determine_locale', $german );
		MailPoetConfirmation::tagSubscribers();
		unset( $_POST['mailpoet'] );
		$GLOBALS['pagenow'] = $page; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- As above.

		$this->assertSame( $email, $original, 'The screen in the original' );
		$this->assertSame( 'Bestätigung', $sent['subject'] );
		$this->assertSame( array( 'Deutsch' ), API::$tags[9] );
	}
}
