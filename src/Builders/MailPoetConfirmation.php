<?php
/**
 * MailPoet: the email asking to confirm a subscription, in the language of the subscriber.
 *
 * @package SwiftLing
 */

declare( strict_types=1 );

namespace SwiftLing\Builders;

defined( 'ABSPATH' ) || exit;

/**
 * The email MailPoet sends to ask a visitor to confirm a subscription. The site's owner writes it either
 * as one text in the plugin's settings, or in the plugin's newsletter editor, where a form may have an
 * email of its own. Its texts are offered with the plugin's lists and custom fields, see texts(), at
 * paths such as "confirmation/subject" or "confirmation_1/text_2".
 *
 * The plugin hands the finished email to the filter mailpoet_confirmation_email, in the versions after
 * 5.48; an older one never runs it, and its email stays as the owner wrote it. By then the names, the
 * site's title and the link to confirm are in the text, so the text is not looked for in the email: the
 * plugin writes the email again from the translated text, see translate(), and puts those in itself, in
 * the HTML and in the plain text. The filter does not say which of the owner's emails it was handed, so
 * the one that gives the same email when the plugin writes it again is taken, and when none does the
 * email is left as it is.
 *
 * The plugin sends the email before the action after which SwiftLing gives the subscriber the tag of a
 * language, so the language is that of the page the form was sent from, and the tag only counts when the
 * email is sent again later, see language().
 */
class MailPoetConfirmation {
	/**
	 * The type of the plugin's newsletters that are emails to confirm a subscription.
	 */
	const TYPE = 'confirmation_email';

	/**
	 * The blocks of the plugin's newsletter editor that hold a text.
	 */
	const BLOCKS = array( 'text', 'header', 'footer', 'button' );

	/**
	 * A shortcode of the plugin's texts, as [site:title] or [activation_link].
	 */
	const PLACEHOLDER = '/\[(?:subscriber|site|date|link|newsletter):[^\]]+\]|\[\/?activation_link\]|\[lists_to_confirm\]/';

	/**
	 * The address of the link to confirm a subscription, in HTML or in plain text.
	 */
	const LINK = '#https?://[^\s"\'<>]*?[?&](?:amp;)?mailpoet_router&(?:amp;)?endpoint=subscription&(?:amp;)?action=confirm&(?:amp;)?data=[A-Za-z0-9_=%-]+#';

	/**
	 * The emails the site's owner wrote, read once a request.
	 *
	 * @var array{plain: array<string, string>, emails: array<int, array{subject: string, body: array}>}|null
	 */
	private static $emails = null;

	/**
	 * Forgets what was read, so a request that changes the emails reads them anew.
	 */
	public static function forget(): void {
		self::$emails = null;
	}

	/**
	 * Returns the emails the plugin may send: the text of its settings, unless the settings say to use
	 * the newsletter editor, and the emails of that editor. Settings that were never saved hold no text:
	 * the plugin then writes its own, which its language pack translates.
	 *
	 * @return array{plain: array<string, string>, emails: array<int, array{subject: string, body: array}>}
	 */
	private static function emails(): array {
		if ( null !== self::$emails ) {
			return self::$emails;
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table of settings, once a request.
		$settings = maybe_unserialize( (string) $wpdb->get_var( $wpdb->prepare( "SELECT value FROM %i WHERE name = 'signup_confirmation'", $wpdb->prefix . 'mailpoet_settings' ) ) );
		$settings = is_array( $settings ) ? $settings : array();
		$editor   = ! empty( $settings['use_mailpoet_editor'] );
		$emails   = array(
			'plain'  => array(),
			'emails' => array(),
		);
		if ( ! $editor ) {
			foreach ( array( 'subject', 'body' ) as $part ) {
				if ( isset( $settings[ $part ] ) && is_string( $settings[ $part ] ) ) {
					$emails['plain'][ $part ] = $settings[ $part ];
				}
			}
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table of newsletters, once a request.
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, subject, body FROM %i WHERE type = %s AND deleted_at IS NULL ORDER BY id', $wpdb->prefix . 'mailpoet_newsletters', self::TYPE ), ARRAY_A ) as $row ) {
			// The email of the settings is not sent while the settings say to use the text.
			if ( ! $editor && (int) ( $settings['transactional_email_id'] ?? 0 ) === (int) $row['id'] ) {
				continue;
			}
			$body                                 = json_decode( (string) $row['body'], true );
			$emails['emails'][ (int) $row['id'] ] = array(
				'subject' => (string) $row['subject'],
				'body'    => is_array( $body ) ? $body : array(),
			);
		}
		self::$emails = $emails;
		return $emails;
	}

	/**
	 * Returns the texts of the emails by their paths below the plugin's base.
	 *
	 * @return array<string, string>
	 */
	public static function texts(): array {
		$texts = array();
		foreach ( self::emails()['plain'] as $part => $text ) {
			$texts[ 'confirmation/' . $part ] = $text;
		}
		foreach ( self::emails()['emails'] as $id => $email ) {
			$texts[ 'confirmation_' . $id . '/subject' ] = $email['subject'];
			self::walk(
				$email['body'],
				static function ( string $text, int $number ) use ( &$texts, $id ): string {
					$texts[ 'confirmation_' . $id . '/text_' . $number ] = $text;
					return $text;
				}
			);
		}
		return $texts;
	}

	/**
	 * Returns the body of an email of the newsletter editor with its texts replaced, each counted from 1
	 * in the order a reader meets them.
	 *
	 * @param array    $body    The body, as the plugin keeps it.
	 * @param callable $replace Gets a text and its number, returns the text to put there.
	 */
	private static function walk( array $body, callable $replace ): array {
		$number = 0;
		if ( isset( $body['content'] ) && is_array( $body['content'] ) ) {
			$body['content'] = self::walkBlock( $body['content'], $replace, $number );
		}
		return $body;
	}

	/**
	 * Whether a text has words of its own to translate, beside the shortcodes the plugin fills in.
	 *
	 * @param string $text A text of an email.
	 */
	private static function holdsWords( string $text ): bool {
		return 1 === preg_match( '/\p{L}/u', swiftling_visible_text( (string) preg_replace( self::PLACEHOLDER, '', $text ) ) );
	}

	/**
	 * Returns a block with its text and those of the blocks inside it replaced.
	 *
	 * @param array    $block   A block of the newsletter editor.
	 * @param callable $replace Gets a text and its number, returns the text to put there.
	 * @param int      $number  How many texts came before.
	 */
	private static function walkBlock( array $block, callable $replace, int &$number ): array {
		if ( in_array( $block['type'] ?? '', self::BLOCKS, true ) && isset( $block['text'] ) && is_string( $block['text'] ) && self::holdsWords( $block['text'] ) ) {
			++$number;
			$block['text'] = $replace( $block['text'], $number );
		}
		if ( isset( $block['blocks'] ) && is_array( $block['blocks'] ) ) {
			foreach ( $block['blocks'] as $at => $inner ) {
				if ( is_array( $inner ) ) {
					$block['blocks'][ $at ] = self::walkBlock( $inner, $replace, $number );
				}
			}
		}
		return $block;
	}

	/**
	 * Returns the email in the language of the subscriber, or as the plugin wrote it when the language is
	 * the original, nothing of it is translated, or anything goes wrong: an email in the original is
	 * better than none.
	 *
	 * @param mixed $email      The email: its subject, and its body as html and text.
	 * @param mixed $subscriber The subscriber, as the plugin hands it.
	 * @param mixed $lists      The names of the lists to confirm.
	 * @return mixed
	 */
	public static function translate( $email, $subscriber = null, $lists = array() ) {
		if ( ! is_array( $email ) || ! isset( $email['subject'], $email['body']['html'], $email['body']['text'] ) || ! is_object( $subscriber ) ) {
			return $email;
		}
		$slug = self::language( $subscriber );
		if ( '' === $slug ) {
			return $email;
		}
		$switched = false;
		try {
			$lists = array_map( 'strval', is_array( $lists ) ? $lists : array() );
			$write = self::writerOf( $email, $subscriber, $lists );
			if ( null === $write ) {
				return $email;
			}
			if ( 'translate' !== swiftling_mode() ) {
				swiftling_switch_translation( $slug );
				$switched = true;
			}
			return self::withLinkOf( $email, $write( array_map( array( MailPoet::class, 'listName' ), $lists ), true ) );
		} catch ( \Throwable $e ) {
			swiftling_log(
				'warning',
				'mailpoet',
				__( 'The MailPoet email to confirm a subscription was sent in the original.', 'swiftling' ),
				array(
					'detail' => $e->getMessage(),
					'object' => 'mailpoet-subscriber:' . ( method_exists( $subscriber, 'getId' ) ? (int) $subscriber->getId() : 0 ),
				)
			);
			return $email;
		} finally {
			if ( $switched ) {
				swiftling_resume_translation();
			}
		}
	}

	/**
	 * Returns the slug of the language to write to a subscriber in, or empty for the original: the
	 * language of the page while a visitor subscribes, and otherwise, as when the email is sent again
	 * from the admin or by a scheduled task, the one kept with the subscriber as a tag.
	 *
	 * @param object $subscriber The subscriber.
	 */
	private static function language( $subscriber ): string {
		if ( 'translate' === swiftling_mode() ) {
			return (string) swiftling_state()['language'];
		}
		if ( '' !== swiftling_mode() || did_action( 'mailpoet_subscription_before_subscribe' ) || ! method_exists( $subscriber, 'getSubscriberTags' ) ) {
			return '';
		}
		$names = array();
		foreach ( $subscriber->getSubscriberTags() as $kept ) {
			$tag = is_object( $kept ) && method_exists( $kept, 'getTag' ) ? $kept->getTag() : null;
			if ( is_object( $tag ) ) {
				$names[] = (string) $tag->getName();
			}
		}
		foreach ( swiftling_languages()['targets'] as $target ) {
			if ( in_array( $target['name'], $names, true ) ) {
				return (string) $target['slug'];
			}
		}
		return '';
	}

	/**
	 * Returns what writes the email the plugin handed over, found by writing each of the owner's emails
	 * again: a function that gets the names of the lists and whether to translate. Null when none gives
	 * that email.
	 *
	 * @param array    $email      The email.
	 * @param object   $subscriber The subscriber.
	 * @param string[] $lists      The names of the lists to confirm.
	 */
	private static function writerOf( array $email, $subscriber, array $lists ): ?callable {
		$plugin  = \MailPoet\DI\ContainerWrapper::getInstance();
		$mailer  = $plugin->get( \MailPoet\Subscribers\ConfirmationEmailMailer::class );
		$writers = array();
		foreach ( self::emails()['emails'] as $id => $kept ) {
			$writers[] = static function ( array $lists, bool $translate ) use ( $plugin, $mailer, $subscriber, $id ): array {
				$newsletter = $plugin->get( \MailPoet\Newsletter\NewslettersRepository::class )->findOneById( $id );
				if ( $translate ) {
					// A copy has no ID and is not known to the plugin's database layer, so it is never saved.
					$newsletter = clone $newsletter;
					$newsletter->setSubject( MailPoet::text( 'confirmation_' . $id . '/subject', $newsletter->getSubject() ) );
					$newsletter->setBody(
						self::walk(
							(array) $newsletter->getBody(),
							static function ( string $text, int $number ) use ( $id ): string {
								return MailPoet::text( 'confirmation_' . $id . '/text_' . $number, $text );
							}
						)
					);
				}
				return $mailer->getMailBodyWithCustomizer( $subscriber, $lists, $newsletter );
			};
		}
		if ( self::emails()['plain'] ) {
			$writers[] = static function ( array $lists, bool $translate ) use ( $mailer, $subscriber ): array {
				$texts = array_merge(
					array(
						'subject' => '',
						'body'    => '',
					),
					self::emails()['plain']
				);
				if ( $translate ) {
					foreach ( $texts as $part => $text ) {
						$texts[ $part ] = MailPoet::text( 'confirmation/' . $part, $text );
					}
				}
				return $mailer->getMailBody( $texts, $subscriber, $lists );
			};
		}
		foreach ( $writers as $write ) {
			if ( self::withoutLink( $write( $lists, false ) ) === self::withoutLink( $email ) ) {
				return $write;
			}
		}
		return null;
	}

	/**
	 * Returns an email as one text, without the address of its link to confirm: a form may name another
	 * page for it, which the filter does not say.
	 *
	 * @param array $email An email.
	 */
	private static function withoutLink( array $email ): string {
		return (string) preg_replace( self::LINK, '[link]', $email['subject'] . "\n" . $email['body']['html'] . "\n" . $email['body']['text'] );
	}

	/**
	 * Returns a translated email with the link to confirm of the email the plugin wrote, to the same page
	 * in the language. An email that lost the link in its translation is not sent, as no one could
	 * confirm with it.
	 *
	 * @param array $email      The email, as the plugin wrote it.
	 * @param array $translated The translated email.
	 * @throws \RuntimeException When a translation has no link to confirm.
	 */
	private static function withLinkOf( array $email, array $translated ): array {
		foreach ( array( 'html', 'text' ) as $part ) {
			if ( ! preg_match( self::LINK, $email['body'][ $part ], $found ) ) {
				continue;
			}
			$link                        = swiftling_localize_url( str_replace( '&amp;', '&', $found[0] ) );
			$count                       = 0;
			$translated['body'][ $part ] = (string) preg_replace_callback(
				self::LINK,
				static function ( $old ) use ( $link ) {
					return false !== strpos( $old[0], '&amp;' ) ? str_replace( '&', '&amp;', $link ) : $link;
				},
				$translated['body'][ $part ],
				-1,
				$count
			);
			if ( 0 === $count ) {
				throw new \RuntimeException( 'The translation has no link to confirm: keep [activation_link].' );
			}
		}
		return $translated;
	}
}
