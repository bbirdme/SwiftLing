<?php
/**
 * Tests of the classes of the plugins of galleries and sliders.
 *
 * @package SwiftLing
 */

namespace SwiftLing\Tests;

use SwiftLing\Builders\Modula;
use SwiftLing\Builders\Registry;

require_once __DIR__ . '/stubs/FakeFooGallery.php';
require_once __DIR__ . '/stubs/FakeMetaSlider.php';
require_once __DIR__ . '/stubs/FakeModula.php';
require_once __DIR__ . '/stubs/FakeEnvira.php';
require_once __DIR__ . '/stubs/FakeNextGen.php';
require_once __DIR__ . '/stubs/FakePhotoGallery.php';
require_once __DIR__ . '/stubs/FakeMasterSlider.php';
require_once __DIR__ . '/stubs/FakeSmartSlider.php';
require_once __DIR__ . '/stubs/ngg-transient.php';

/**
 * What SwiftLing translates of FooGallery, MetaSlider, Modula, Envira Gallery, NextGEN Gallery, Photo
 * Gallery, Master Slider and Smart Slider 3: each gallery or slider a subject of its own, the texts of an
 * image of the media library translated under the image, and the plugin's own texts where it hands them
 * out or prints them, with no translation left in a copy the plugin keeps for every language.
 */
class GalleriesTest extends TestCase {

	/**
	 * An image of the media library.
	 *
	 * @var int
	 */
	private $image;

	/**
	 * German, an image of the media library, and the fakes in the registry.
	 */
	public function set_up() {
		parent::set_up();
		$this->set_languages( array( 'de_DE' => 'de' ) );
		$this->image = $this->image( 'bosiljak.jpg', 'Bosiljak na suncu', 'Bosiljak treba toplinu.', 'Slatki bosiljak, posijan u svibnju.', 'Lonci bosiljka' );
		FakeNextGen::install();
		FakePhotoGallery::install();
		FakeMasterSlider::install();
		FakeSmartSlider::install();
		$fakes    = array(
			'foogallery'    => new FakeFooGallery(),
			'metaslider'    => new FakeMetaSlider(),
			'modula'        => new FakeModula(),
			'envira'        => new FakeEnvira(),
			'nextgen'       => new FakeNextGen(),
			'photo-gallery' => new FakePhotoGallery(),
			'master-slider' => new FakeMasterSlider(),
			'smart-slider'  => new FakeSmartSlider(),
		);
		$builders = array();
		foreach ( Registry::all() as $id => $builder ) {
			$builders[ $id ] = $fakes[ $id ] ?? $builder;
		}
		self::set_static( Registry::class, 'builders', $builders );
		self::reset_static( Registry::class, 'active' );
	}

	/**
	 * Gives the registry back its own builders.
	 */
	public function tear_down() {
		self::reset_static( Registry::class, 'builders' );
		self::reset_static( Registry::class, 'active' );
		FakeSmartSlider::$translations = array();
		parent::tear_down();
	}

	/**
	 * Adds an image to the media library.
	 *
	 * @param string $file        File name.
	 * @param string $title       Title.
	 * @param string $caption     Caption.
	 * @param string $description Description.
	 * @param string $alt         Alt text.
	 * @return int The image's ID.
	 */
	private function image( $file, $title, $caption, $description, $alt ) {
		$id = self::factory()->attachment->create(
			array(
				'post_title'     => $title,
				'post_excerpt'   => $caption,
				'post_content'   => $description,
				'post_mime_type' => 'image/jpeg',
			)
		);
		update_post_meta( $id, '_wp_attached_file', $file );
		update_post_meta( $id, '_wp_attachment_image_alt', $alt );
		return $id;
	}

	/**
	 * Notes the texts of a subject as the editor does, and translates some into German.
	 *
	 * @param string $key          Subject key.
	 * @param array  $translations Original => German.
	 * @return array<string, array> The texts offered, by original.
	 */
	private function units( $key, $translations = array() ) {
		$units = array();
		foreach ( swiftling_save_field_list( swiftling_subject( $key ) )['units'] as $unit ) {
			$units[ $unit['v'] ] = $unit;
		}
		foreach ( $translations as $original => $text ) {
			$this->translate( $units[ $original ]['o'], $units[ $original ]['p'], $original, 'de', $text );
		}
		return $units;
	}

	/**
	 * Returns the subjects the Templates screen lists for a plugin.
	 *
	 * @param string $name The plugin's name.
	 * @return string[] Subject keys.
	 */
	private function listed( $name ) {
		return wp_list_pluck( Registry::subjects()[ $name ][0]['subjects'] ?? array(), 'key' );
	}

	/**
	 * Translations of the image of the media library: its title, caption and description.
	 */
	private function translate_image() {
		$owner = 'post:' . $this->image;
		$this->translate( $owner, 'field/post_title', 'Bosiljak na suncu', 'de', 'Basilikum in der Sonne' );
		$this->translate( $owner, 'field/post_excerpt', 'Bosiljak treba toplinu.', 'de', 'Basilikum braucht Wärme.' );
		$this->translate( $owner, 'field/post_content', 'Slatki bosiljak, posijan u svibnju.', 'de', 'Süßes Basilikum, im Mai gesät.' );
	}

	/**
	 * FooGallery: a gallery offers the texts of its images under each image, with their file names;
	 * translated, the plugin's object of an image and the captions it reads once more from the image's
	 * post are in the language, a value the image does not hold, as its file name, stays; in a language
	 * the plugin's copy of a gallery's HTML is not used.
	 */
	public function test_foogallery() {
		$foogallery = Registry::get( 'foogallery' );
		register_post_type( 'foogallery' );
		$gallery = self::factory()->post->create(
			array(
				'post_type'  => 'foogallery',
				'post_title' => 'Bilje',
			)
		);
		update_post_meta( $gallery, 'foogallery_attachments', array( (string) $this->image ) );
		$this->assertSame( array( 'foogallery:' . $gallery ), $this->listed( 'FooGallery' ) );
		$units = $this->units( 'foogallery:' . $gallery );
		$this->assertSame( array( 'Bosiljak na suncu', 'Bosiljak treba toplinu.', 'Slatki bosiljak, posijan u svibnju.', 'Lonci bosiljka' ), array_keys( $units ) );
		$this->assertSame( 'post:' . $this->image, $units['Bosiljak treba toplinu.']['o'], 'Under the image, once for every gallery' );
		$this->assertSame( 'bosiljak.jpg › Caption', $units['Bosiljak treba toplinu.']['place'] );
		$this->translate_image();
		unregister_post_type( 'foogallery' );

		$this->show_in( 'de' );
		$image = (object) array(
			'ID'          => $this->image,
			'title'       => 'Bosiljak na suncu',
			'caption'     => 'Bosiljak treba toplinu.',
			'description' => 'Moj vlastiti opis',
		);
		$foogallery->translateImage( $image );
		$this->assertSame( array( 'Basilikum in der Sonne', 'Basilikum braucht Wärme.', 'Moj vlastiti opis' ), array( $image->title, $image->caption, $image->description ), 'A value the image does not hold stays' );
		$this->assertSame( 'Basilikum braucht Wärme.', $foogallery->translateCaption( 'Bosiljak treba toplinu.', get_post( $this->image ) ) );
		$this->assertSame( 'Basilikum in der Sonne', $foogallery->translateCaption( 'Bosiljak na suncu', get_post( $this->image ) ) );
		$this->assertSame( 'bosiljak.jpg', $foogallery->translateCaption( 'bosiljak.jpg', get_post( $this->image ) ) );

		$foogallery->start( 'translate', false );
		$this->assertTrue( apply_filters( 'foogallery_html_cache_disabled', false, null ), 'No copy of the HTML in a language' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- The plugin's own filter, as it runs it.
		remove_all_filters( 'foogallery_html_cache_disabled' );
		$foogallery->start( 'control', true );
		$this->assertFalse( apply_filters( 'foogallery_html_cache_disabled', false, null ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- The plugin's own filter, as it runs it.

		$this->reset_state();
		$this->assertSame( 'Bosiljak treba toplinu.', $foogallery->translateCaption( 'Bosiljak treba toplinu.', get_post( $this->image ) ) );
	}

	/**
	 * MetaSlider: a slider offers a slide's caption of its own and the texts of the images its slides
	 * take theirs from; translated, the plugin prints the slide's caption and the image's in the language.
	 */
	public function test_metaslider() {
		$metaslider = Registry::get( 'metaslider' );
		register_post_type( 'ml-slider' );
		register_post_type( 'ml-slide' );
		register_taxonomy( 'ml-slider', 'ml-slide' );
		$slider = self::factory()->post->create(
			array(
				'post_type'  => 'ml-slider',
				'post_title' => 'Vrt',
			)
		);
		$own    = self::factory()->post->create(
			array(
				'post_type'    => 'ml-slide',
				'post_excerpt' => 'Naše riječi: staza lavande otvara se u srpnju.',
			)
		);
		$taken  = self::factory()->post->create( array( 'post_type' => 'ml-slide' ) );
		$told   = self::factory()->post->create( array( 'post_type' => 'ml-slide' ) );
		update_post_meta( $told, '_thumbnail_id', $this->image );
		update_post_meta( $told, 'ml-slider_caption_source', 'image-description' );
		update_post_meta( $own, '_thumbnail_id', $this->image );
		update_post_meta( $taken, '_thumbnail_id', $this->image );
		update_post_meta( $taken, 'ml-slider_inherit_image_caption', 1 );
		update_post_meta( $taken, 'ml-slider_inherit_image_title', 1 );
		foreach ( array( $own, $taken, $told ) as $slide ) {
			wp_set_object_terms( $slide, (string) $slider, 'ml-slider' );
		}
		$this->assertSame( array( 'metaslider:' . $slider ), $this->listed( 'MetaSlider' ) );
		$units = $this->units( 'metaslider:' . $slider, array( 'Naše riječi: staza lavande otvara se u srpnju.' => 'Unsere Worte: Der Lavendelweg öffnet im Juli.' ) );
		$this->assertEqualsCanonicalizing( array( 'Naše riječi: staza lavande otvara se u srpnju.', 'Lonci bosiljka', 'Bosiljak treba toplinu.', 'Bosiljak na suncu', 'Slatki bosiljak, posijan u svibnju.' ), array_keys( $units ), 'The caption each slide shows: its own, or its image\'s caption or description' );
		$this->assertSame( 'Caption of the slide', $units['Naše riječi: staza lavande otvara se u srpnju.']['place'] );
		$this->translate_image();
		unregister_post_type( 'ml-slider' );
		unregister_post_type( 'ml-slide' );
		unregister_taxonomy( 'ml-slider' );

		$this->show_in( 'de' );
		$slide = $metaslider->translateSlide(
			array(
				'id'          => $own,
				'caption'     => 'Naše riječi: staza lavande otvara se u srpnju.',
				'caption_raw' => 'Naše riječi: staza lavande otvara se u srpnju.',
				'title'       => '',
			),
			$slider
		);
		$this->assertSame( array( 'Unsere Worte: Der Lavendelweg öffnet im Juli.', 'Unsere Worte: Der Lavendelweg öffnet im Juli.' ), array( $slide['caption'], $slide['caption_raw'] ) );
		$slide = $metaslider->translateSlide(
			array(
				'id'          => $taken,
				'caption'     => 'Bosiljak treba toplinu.',
				'caption_raw' => 'Bosiljak treba toplinu.',
				'title'       => 'Bosiljak na suncu',
			),
			$slider
		);
		$this->assertSame( array( 'Basilikum braucht Wärme.', 'Basilikum in der Sonne' ), array( $slide['caption'], $slide['title'] ) );

		$slide = $metaslider->translateSlide(
			array(
				'id'      => $told,
				'caption' => 'Slatki bosiljak, posijan u svibnju.',
			),
			$slider
		);
		$this->assertSame( 'Süßes Basilikum, im Mai gesät.', $slide['caption'], 'The image\'s description, as the slide chose' );

		$this->reset_state();
		$this->assertSame( 'Bosiljak treba toplinu.', $metaslider->translateSlide( array( 'id' => $taken, 'caption' => 'Bosiljak treba toplinu.' ), $slider )['caption'] ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One short slide.
	}

	/**
	 * Modula: the texts of the images, which the plugin reads from the media library over the copies in
	 * its meta, are translated under each image; a caption of the gallery's own, shown where the image has
	 * none, under the gallery; the copies in the meta are no text.
	 */
	public function test_modula() {
		$modula = Registry::get( 'modula' );
		register_post_type( Modula::POST_TYPE );
		$bare    = $this->image( 'metvica.jpg', 'Metvica', '', '', '' );
		$gallery = self::factory()->post->create(
			array(
				'post_type'  => Modula::POST_TYPE,
				'post_title' => 'Bilje',
			)
		);
		update_post_meta(
			$gallery,
			Modula::IMAGES,
			array(
				array(
					'id'          => $this->image,
					'title'       => 'Bosiljak na suncu',
					'description' => 'Bosiljak treba toplinu.',
				),
				array(
					'id'          => $bare,
					'title'       => 'Metvica',
					'description' => 'Metvica raste uz vodu.',
				),
			)
		);
		$this->assertSame( array( 'modula:' . $gallery ), $this->listed( 'Modula' ) );
		$units = $this->units(
			'modula:' . $gallery,
			array(
				'Metvica raste uz vodu.' => 'Minze wächst am Wasser.',
				'Metvica'                => 'Minze',
			)
		);
		$this->assertSame( array( 'Bosiljak na suncu', 'Bosiljak treba toplinu.', 'Lonci bosiljka', 'Metvica', 'Metvica raste uz vodu.' ), array_keys( $units ) );
		$this->assertSame( 'modula:gallery:' . $gallery, $units['Metvica raste uz vodu.']['o'] );
		$this->assertFalse( $modula->fieldHoldsText( 'post:' . $gallery, 'meta/' . Modula::IMAGES . '/0/title' ), 'The plugin shows the image\'s own' );
		$this->translate_image();
		unregister_post_type( Modula::POST_TYPE );

		$this->show_in( 'de' );
		$images = $modula->translateImages(
			array(
				array(
					'id'          => $this->image,
					'title'       => 'Bosiljak na suncu',
					'description' => 'Bosiljak treba toplinu.',
					'alt'         => 'Moj alt',
				),
				array(
					'id'          => $bare,
					'title'       => 'Metvica',
					'description' => 'Metvica raste uz vodu.',
				),
			),
			array( 'gallery_id' => $gallery )
		);
		$this->assertSame( array( 'Basilikum in der Sonne', 'Basilikum braucht Wärme.', 'Moj alt' ), array( $images[0]['title'], $images[0]['description'], $images[0]['alt'] ) );
		$this->assertSame( array( 'Minze', 'Minze wächst am Wasser.' ), array( $images[1]['title'], $images[1]['description'] ) );
	}

	/**
	 * Envira Gallery: a gallery offers the title, alt text and caption of each image and its description
	 * from its meta, no address or setting; translated, the gallery the plugin took from its cache, made
	 * in the original, prints in the language, and the plugin's cache never keeps what a page in a
	 * language read.
	 */
	public function test_envira() {
		$envira = Registry::get( 'envira' );
		register_post_type( 'envira' );
		$gallery = self::factory()->post->create(
			array(
				'post_type'  => 'envira',
				'post_title' => 'Bilje',
			)
		);
		$data    = array(
			'id'      => $gallery,
			'gallery' => array(
				$this->image => array(
					'status'  => 'active',
					'src'     => 'http://example.org/bosiljak.jpg',
					'title'   => 'Bosiljak na suncu',
					'alt'     => 'Lonci bosiljka',
					'caption' => 'Bosiljak u loncu',
					'link'    => 'http://example.org/bosiljak.jpg',
				),
			),
			'config'  => array(
				'columns'     => '3',
				'description' => 'Bilje iz našeg vrta.',
			),
		);
		update_post_meta( $gallery, '_eg_gallery_data', $data );
		$this->assertSame( array( 'envira:' . $gallery ), $this->listed( 'Envira Gallery' ) );
		$units = $this->units(
			'envira:' . $gallery,
			array(
				'Bosiljak na suncu'    => 'Basilikum in der Sonne',
				'Bilje iz našeg vrta.' => 'Kräuter aus unserem Garten.',
			)
		);
		$this->assertSame( array( 'Bosiljak na suncu', 'Lonci bosiljka', 'Bosiljak u loncu', 'Bilje iz našeg vrta.' ), array_keys( $units ) );
		$this->assertSame( 'bosiljak.jpg › Title', $units['Bosiljak na suncu']['place'] );

		$this->show_in( 'de' );
		$envira->start( 'translate', false );
		$cached                                       = $data;
		$cached['gallery'][ $this->image ]['caption'] = 'Moj opis';
		$printed                                      = apply_filters( 'envira_gallery_pre_data', $cached, $gallery ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- The plugin's own filter, as it runs it.
		$this->assertSame( array( 'Basilikum in der Sonne', 'Lonci bosiljka', 'Moj opis' ), array( $printed['gallery'][ $this->image ]['title'], $printed['gallery'][ $this->image ]['alt'], $printed['gallery'][ $this->image ]['caption'] ), 'Only what the meta holds' );
		$this->assertSame( 'Kräuter aus unserem Garten.', $printed['config']['description'] );
		set_transient( '_eg_cache_id_' . $gallery, get_post_meta( $gallery, '_eg_gallery_data', true ) );
		$this->assertFalse( get_transient( '_eg_cache_id_' . $gallery ), 'What a language read is not kept' );
		set_transient( 'swiftling_test', 'kept' );
		$this->assertSame( 'kept', get_transient( 'swiftling_test' ) );
		remove_all_filters( 'envira_gallery_pre_data' );
		remove_action( 'set_transient', array( $envira, 'forgetCache' ) );

		$this->reset_state();
		$envira->start( 'control', true );
		set_transient( '_eg_cache_id_' . $gallery, $data );
		$this->assertSame( $data, get_transient( '_eg_cache_id_' . $gallery ), 'The original is kept' );
		$this->assertSame( $data, apply_filters( 'envira_gallery_pre_data', $data, $gallery ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- The plugin's own filter, as it runs it.
		unregister_post_type( 'envira' );
	}

	/**
	 * NextGEN Gallery: a gallery offers the alt texts and descriptions of its images, one text of all its
	 * galleries; translated, the filter the plugin hands them to answers in the language, the plugin keeps
	 * what it printed by language, and a translation saved of one of its texts empties what it keeps.
	 */
	public function test_nextgen() {
		global $wpdb;
		$nextgen = Registry::get( 'nextgen' );
		$wpdb->insert( $wpdb->prefix . 'ngg_gallery', array( 'title' => 'Bilje', 'galdesc' => 'Nije prikazano.' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- The tests' copy of the plugin's table.
		$gallery = (int) $wpdb->insert_id;
		foreach ( array(
			'Lonci bosiljka' => 'Bosiljak treba toplinu.',
			'Metvica'        => '',
		) as $alt => $description ) {
			$wpdb->insert( $wpdb->prefix . 'ngg_pictures', array( 'galleryid' => $gallery, 'alttext' => $alt, 'description' => $description ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- As above.
		}
		$this->assertSame( array( 'nextgen:' . $gallery ), $this->listed( 'NextGEN Gallery' ) );
		$nextgen->register();
		\Imagely\NGG\Util\Transient::$flushed = array();
		$units                                = $this->units( 'nextgen:' . $gallery, array( 'Lonci bosiljka' => 'Töpfe mit Basilikum' ) );
		$this->assertSame( array( 'Lonci bosiljka', 'Bosiljak treba toplinu.', 'Metvica' ), array_keys( $units ), 'Not the gallery\'s title or description, shown nowhere' );
		$this->assertSame( 'nextgen:gallery:all', $units['Metvica']['o'] );
		$this->assertSame( array( 'displayed_gallery_rendering' ), \Imagely\NGG\Util\Transient::$flushed, 'A translation of its text empties what the plugin keeps' );
		$this->translate( 'post:' . $this->image, 'field/post_title', 'Bosiljak na suncu', 'de', 'Basilikum in der Sonne' );
		$this->assertCount( 1, \Imagely\NGG\Util\Transient::$flushed, 'Another translation does not' );
		remove_filter( 'localization', array( $nextgen, 'translateText' ) );
		remove_filter( 'ngg_displayed_gallery_cache_params', array( $nextgen, 'cacheLanguage' ) );
		remove_action( 'swiftling_translations_saved', array( $nextgen, 'translationsSaved' ) );

		$this->show_in( 'de' );
		$this->assertSame( 'Töpfe mit Basilikum', $nextgen->translateText( 'Lonci bosiljka' ) );
		$this->assertSame( 'Lonci', $nextgen->translateText( 'Lonci' ) );
		$this->assertSame(
			array(
				'x',
				'swiftling_language' => 'de',
			),
			$nextgen->cacheLanguage( array( 'x' ) )
		);
		$this->reset_state();
		$this->assertSame( 'Lonci bosiljka', $nextgen->translateText( 'Lonci bosiljka' ) );
		$this->assertSame( array( 'x' ), $nextgen->cacheLanguage( array( 'x' ) ) );
	}

	/**
	 * Photo Gallery: a gallery offers its name and description and the alt texts and descriptions of its
	 * images; translated, they print in the language wherever the plugin prints one whole, in its HTML and
	 * its JSON, also in the lightbox it loads from admin-ajax.php in the language of the page, and a word
	 * of an address stays.
	 */
	public function test_photo_gallery() {
		global $wpdb;
		$photo = Registry::get( 'photo-gallery' );
		$wpdb->insert( $wpdb->prefix . 'bwg_gallery', array( 'name' => 'Bilje', 'description' => 'Četiri biljke iz vrta.' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- The tests' copy of the plugin's table.
		$gallery = (int) $wpdb->insert_id;
		$wpdb->insert( $wpdb->prefix . 'bwg_image', array( 'gallery_id' => $gallery, 'alt' => 'Bosiljak', 'description' => 'Bosiljak treba toplinu.' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- As above.
		$this->assertSame( array( 'photo-gallery:' . $gallery ), $this->listed( 'Photo Gallery by 10Web' ) );
		$units = $this->units(
			'photo-gallery:' . $gallery,
			array(
				'Bosiljak'                => 'Basilikum',
				'Bosiljak treba toplinu.' => 'Basilikum braucht Wärme.',
			)
		);
		$this->assertSame( array( 'Bilje', 'Četiri biljke iz vrta.', 'Bosiljak', 'Bosiljak treba toplinu.' ), array_keys( $units ) );
		$this->assertSame( array( 'GalleryBox', 'bwg_frontend_data' ), $photo->sendingActions() );

		$this->show_in( 'de' );
		$html    = '<a href="http://example.org/Bosiljak.jpg" title="Bosiljak"><img src="http://example.org/Bosiljak.jpg" alt="Bosiljak"></a><div class="bwg-desc"> Bosiljak treba toplinu. </div><p>Bosiljak je biljka.</p>';
		$printed = $photo->translateShortcode( $html, 'Best_Wordpress_Gallery' );
		$this->assertSame( '<a href="http://example.org/Bosiljak.jpg" title="Basilikum"><img src="http://example.org/Bosiljak.jpg" alt="Basilikum"></a><div class="bwg-desc"> Basilikum braucht Wärme. </div><p>Bosiljak je biljka.</p>', $printed, 'Whole values only: an address and a longer text keep the word' );
		$this->assertSame( $html, $photo->translateShortcode( $html, 'gallery' ) );
		$json = 'var data = ' . wp_json_encode(
			array(
				array(
					'alt'         => 'Bosiljak',
					'description' => 'Bosiljak treba toplinu.',
				),
			)
		) . ';';
		$this->assertSame(
			'var data = ' . wp_json_encode(
				array(
					array(
						'alt'         => 'Basilikum',
						'description' => 'Basilikum braucht Wärme.',
					),
				)
			) . ';',
			$photo->translateOutput( $json ),
			'The lightbox\'s JSON'
		);

		$this->reset_state();
		$this->assertSame( $html, $photo->translateShortcode( $html, 'Best_Wordpress_Gallery' ) );
	}

	/**
	 * Master Slider: a slider offers the texts of its slides from the plugin's own table; translated,
	 * they print in the language where the plugin hands out the slider, after its cache; a deleted
	 * slider is not listed.
	 */
	public function test_master_slider() {
		global $wpdb;
		$master = Registry::get( 'master-slider' );
		$slides = array(
			'MSPanel.Slide' => array(
				'1' => wp_json_encode(
					array(
						'info'  => '<h3>Vrt</h3><p>Naše bilje.</p>',
						'bgAlt' => 'Lonci bosiljka',
					)
				),
			),
		);
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- The tests' copy of the plugin's table, as it keeps its slides.
		$wpdb->insert(
			$wpdb->prefix . 'masterslider_sliders',
			array(
				'title'  => 'Vrt',
				'params' => base64_encode( (string) wp_json_encode( $slides ) ),
				'status' => 'draft',
			)
		);
		$slider = (int) $wpdb->insert_id;
		$wpdb->insert(
			$wpdb->prefix . 'masterslider_sliders',
			array(
				'title'  => 'Obrisan',
				'params' => '',
				'status' => 'deleted',
			)
		);
		// phpcs:enable
		$this->assertSame( array( 'master-slider:' . $slider ), $this->listed( 'Master Slider' ) );
		$units = $this->units(
			'master-slider:' . $slider,
			array(
				'<h3>Vrt</h3><p>Naše bilje.</p>' => '<h3>Garten</h3><p>Unsere Kräuter.</p>',
				'Lonci bosiljka'                 => 'Töpfe mit Basilikum',
			)
		);
		$this->assertSame( array( '<h3>Vrt</h3><p>Naše bilje.</p>', 'Lonci bosiljka' ), array_keys( $units ) );
		$this->assertSame( 'master-slider:slider:' . $slider, $units['Lonci bosiljka']['o'] );

		$this->show_in( 'de' );
		$html = '<div class="ms-info"><h3>Vrt</h3><p>Naše bilje.</p></div><img src="x.jpg" alt="Lonci bosiljka">';
		$this->assertSame( '<div class="ms-info"><h3>Garten</h3><p>Unsere Kräuter.</p></div><img src="x.jpg" alt="Töpfe mit Basilikum">', $master->translateSlider( $html, $slider ) );
		$this->reset_state();
		$this->assertSame( $html, $master->translateSlider( $html, $slider ) );
	}

	/**
	 * Smart Slider 3: a slider offers the title of each slide and the texts of its layers, not an
	 * address; translated, the slider the plugin hands out whole, from the copy it keeps in the
	 * original, prints in the language; a group or a slider in the bin is not listed.
	 */
	public function test_smart_slider() {
		global $wpdb;
		$smart = Registry::get( 'smart-slider' );
		$ids   = array();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery -- The tests' copy of the plugin's tables.
		foreach ( array(
			array( 'Vrt', 'simple', 'published' ),
			array( 'Grupa', 'group', 'published' ),
			array( 'U košu', 'simple', 'trash' ),
		) as $row ) {
			$wpdb->insert(
				$wpdb->prefix . 'nextend2_smartslider3_sliders',
				array(
					'title'         => $row[0],
					'type'          => $row[1],
					'slider_status' => $row[2],
				)
			);
			$ids[] = (int) $wpdb->insert_id;
		}
		$layers = array(
			array(
				'type'   => 'content',
				'layers' => array(
					array(
						'type' => 'layer',
						'item' => array(
							'type'   => 'heading',
							'values' => array(
								'heading' => 'Dobro došli u vrt',
								'href'    => 'https://example.org/vrt/',
							),
						),
					),
					array(
						'type' => 'layer',
						'item' => array(
							'type'   => 'text',
							'values' => array( 'content' => '<p>Uzgajamo bilje.</p>' ),
						),
					),
				),
			),
		);
		$wpdb->insert(
			$wpdb->prefix . 'nextend2_smartslider3_slides',
			array(
				'title'       => 'Pozadina',
				'slider'      => $ids[0],
				'description' => '',
				'slide'       => wp_json_encode( $layers ),
			)
		);
		// phpcs:enable
		$this->assertSame( array( 'smart-slider:' . $ids[0] ), $this->listed( 'Smart Slider 3' ) );
		$units = $this->units(
			'smart-slider:' . $ids[0],
			array(
				'Pozadina'               => 'Hintergrund',
				'Dobro došli u vrt'      => 'Willkommen im Garten',
				'<p>Uzgajamo bilje.</p>' => '<p>Wir ziehen Kräuter.</p>',
			)
		);
		$this->assertSame( array( 'Pozadina', 'Dobro došli u vrt', '<p>Uzgajamo bilje.</p>' ), array_keys( $units ) );
		$this->assertSame( 'smart-slider:slider:all', $units['Pozadina']['o'] );
		$this->assertSame( 'Slider', $units['Pozadina']['place'], 'A text of the slider, not of an image' );

		$this->show_in( 'de' );
		$html = '<div class="n2-ss-slide" data-title="Pozadina"><h2 class="n2-ss-item-content"><a href="https://example.org/vrt/">Dobro došli u vrt</a></h2><div class="n2-ss-item-content"><p>Uzgajamo bilje.</p></div></div>';
		$this->assertSame( '<div class="n2-ss-slide" data-title="Hintergrund"><h2 class="n2-ss-item-content"><a href="https://example.org/vrt/">Willkommen im Garten</a></h2><div class="n2-ss-item-content"><p>Wir ziehen Kräuter.</p></div></div>', $smart->translateText( $html ) );
		$this->assertSame( 'Willkommen im Garten', $smart->translateText( 'Dobro došli u vrt' ) );
		$this->reset_state();
		$this->assertSame( $html, $smart->translateText( $html ) );
	}

	/**
	 * Adds a slider of Smart Slider 3 with one slide.
	 *
	 * @param array  $items The items of the slide's layers: type => values, as a list of pairs.
	 * @param string $title The slide's title.
	 * @return int The slider's ID.
	 */
	private function smart_slider( array $items, $title = 'Slajd' ) {
		global $wpdb;
		$layers = array();
		foreach ( $items as $item ) {
			$layers[] = array(
				'type' => 'layer',
				'item' => array(
					'type'   => $item[0],
					'values' => $item[1],
				),
			);
		}
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery -- The tests' copy of the plugin's tables.
		$wpdb->insert(
			$wpdb->prefix . 'nextend2_smartslider3_sliders',
			array(
				'title'         => 'Slider',
				'type'          => 'simple',
				'slider_status' => 'published',
			)
		);
		$slider = (int) $wpdb->insert_id;
		$wpdb->insert(
			$wpdb->prefix . 'nextend2_smartslider3_slides',
			array(
				'title'       => $title,
				'slider'      => $slider,
				'description' => '',
				'slide'       => wp_json_encode(
					array(
						array(
							'type'   => 'content',
							'layers' => $layers,
						),
					)
				),
			)
		);
		// phpcs:enable
		return $slider;
	}

	/**
	 * Smart Slider 3, as the plugin prints its layers (copied from a site with Smart Slider 3.5.1): a
	 * heading with a line break, which the plugin prints as <br>, inside a link or not; a text of two
	 * paragraphs or with a line break, and one saved with its own <p>, which the plugin runs through its
	 * own wpautop with classes on the <p>; the tablet and mobile versions of a text, offered only where
	 * they are on. Each is one text in the editor, and prints translated in the plugin's shape, the
	 * markup around it as it was; untranslated, the slider stays as printed.
	 */
	public function test_smart_slider_layers_as_the_plugin_prints_them() {
		$smart  = Registry::get( 'smart-slider' );
		$slider = $this->smart_slider(
			array(
				array( 'heading', array( 'heading' => 'Naslov u jednom retku' ) ),
				array( 'heading', array( 'heading' => "Prvi red naslova\nDrugi red naslova" ) ),
				array(
					'heading',
					array(
						'heading' => "Prvi red poveznice\nDrugi red poveznice",
						'href'    => 'https://example.org/x/',
					),
				),
				array( 'text', array( 'content' => 'Jedan odlomak' ) ),
				array( 'text', array( 'content' => "Prvi odlomak\n\nDrugi odlomak & još" ) ),
				array( 'text', array( 'content' => "Prvi red\nDrugi red s <a href=\"https://example.org/y/\">poveznicom</a>" ) ),
				array( 'text', array( 'content' => '<p>Spremljeni odlomak</p>' ) ),
				array(
					'text',
					array(
						'content'                => 'Za računalo',
						'content-tablet-enabled' => 1,
						'contenttablet'          => 'Za tablet',
						'content-mobile-enabled' => 1,
						'contentmobile'          => "Za mobitel\n\nDrugi za mobitel",
					),
				),
				array(
					'text',
					array(
						'content'                => 'Bez mobitela',
						'content-mobile-enabled' => 0,
						'contentmobile'          => 'Skriveni mobilni',
					),
				),
			)
		);
		$units  = $this->units(
			'smart-slider:' . $slider,
			array(
				'Slajd'                                   => 'Folie',
				'Naslov u jednom retku'                   => 'Überschrift in einer Zeile',
				"Prvi red naslova\nDrugi red naslova"     => "Erste Zeile der Überschrift\nZweite Zeile der Überschrift",
				"Prvi red poveznice\nDrugi red poveznice" => "Erste Zeile des Links\nZweite Zeile des Links",
				'Jedan odlomak'                           => 'Ein Absatz',
				"Prvi odlomak\n\nDrugi odlomak & još"     => "Erster Absatz\n\nZweiter Absatz & mehr",
				"Prvi red\nDrugi red s <a href=\"https://example.org/y/\">poveznicom</a>" => "Erste Zeile\nZweite Zeile mit <a href=\"https://example.org/y/\">Link</a>",
				'<p>Spremljeni odlomak</p>'               => '<p>Gespeicherter Absatz</p>',
				'Za računalo'                             => 'Für den Computer',
				'Za tablet'                               => 'Für das Tablet',
				"Za mobitel\n\nDrugi za mobitel"          => "Für das Handy\n\nZweiter für das Handy",
			)
		);
		$this->assertSame(
			array(
				'Slajd',
				'Naslov u jednom retku',
				"Prvi red naslova\nDrugi red naslova",
				"Prvi red poveznice\nDrugi red poveznice",
				'Jedan odlomak',
				"Prvi odlomak\n\nDrugi odlomak & još",
				"Prvi red\nDrugi red s <a href=\"https://example.org/y/\">poveznicom</a>",
				'<p>Spremljeni odlomak</p>',
				'Za računalo',
				'Za tablet',
				"Za mobitel\n\nDrugi za mobitel",
				'Bez mobitela',
			),
			array_keys( $units ),
			'Each text whole, the tablet and mobile ones only where they are on'
		);

		$p    = '<p class="n2-font-b-paragraph   ">';
		$html = '<div class="n2-section-smartslider" data-ssid="' . $slider . '"><div class="n2-ss-slide" data-title="Slajd">'
			. '<div id="n2-ss-1item1" class="n2-font-a-hover   n2-ss-item-content n2-ss-text n2-ow" style="display:block;">Naslov u jednom retku</div>'
			. '<div id="n2-ss-1item2" class="n2-font-a-hover   n2-ss-item-content n2-ss-text n2-ow" style="display:block;">Prvi red naslova<br>Drugi red naslova</div>'
			. '<div id="n2-ss-1item3" class="  n2-ss-item-content n2-ss-text n2-ow" style="display:block;"><a class="n2-ow n2-font-a-hover " style="display:block;" href="https://example.org/x/">Prvi red poveznice<br>Drugi red poveznice</a></div>'
			. '<div class="n2-ss-item-content n2-ss-text n2-ow-all"><div class="">' . $p . "Jedan odlomak</p>\n</div></div>"
			. '<div class="n2-ss-item-content n2-ss-text n2-ow-all"><div class="">' . $p . "Prvi odlomak</p>\n" . $p . "Drugi odlomak &amp; još</p>\n</div></div>"
			. '<div class="n2-ss-item-content n2-ss-text n2-ow-all"><div class="">' . $p . "Prvi red<br />\nDrugi red s <a href=\"https://example.org/y/\">poveznicom</a></p>\n</div></div>"
			. '<div class="n2-ss-item-content n2-ss-text n2-ow-all"><div class="">' . $p . "Spremljeni odlomak</p>\n</div></div>"
			. '<div class="n2-ss-item-content n2-ss-text n2-ow-all">'
			. '<div data-hide-desktoplandscape="1" data-hide-desktopportrait="1" data-hide-tabletlandscape="1" data-hide-tabletportrait="1">' . $p . "Za mobitel</p>\n" . $p . "Drugi za mobitel</p>\n</div>"
			. '<div class="" data-hide-desktoplandscape="1" data-hide-desktopportrait="1" data-hide-mobilelandscape="1" data-hide-mobileportrait="1"><p class="n2-font-b-paragraph  ">' . "Za tablet</p>\n</div>"
			. '<div class="" data-hide-mobilelandscape="1" data-hide-mobileportrait="1" data-hide-tabletlandscape="1" data-hide-tabletportrait="1">' . $p . "Za računalo</p>\n</div></div>"
			. '</div></div>';

		$this->show_in( 'de' );
		$this->assertSame(
			'<div class="n2-section-smartslider" data-ssid="' . $slider . '"><div class="n2-ss-slide" data-title="Folie">'
			. '<div id="n2-ss-1item1" class="n2-font-a-hover   n2-ss-item-content n2-ss-text n2-ow" style="display:block;">Überschrift in einer Zeile</div>'
			. '<div id="n2-ss-1item2" class="n2-font-a-hover   n2-ss-item-content n2-ss-text n2-ow" style="display:block;">Erste Zeile der Überschrift<br>Zweite Zeile der Überschrift</div>'
			. '<div id="n2-ss-1item3" class="  n2-ss-item-content n2-ss-text n2-ow" style="display:block;"><a class="n2-ow n2-font-a-hover " style="display:block;" href="https://example.org/x/">Erste Zeile des Links<br>Zweite Zeile des Links</a></div>'
			. '<div class="n2-ss-item-content n2-ss-text n2-ow-all"><div class="">' . $p . "Ein Absatz</p>\n</div></div>"
			. '<div class="n2-ss-item-content n2-ss-text n2-ow-all"><div class="">' . $p . "Erster Absatz</p>\n" . $p . "Zweiter Absatz &amp; mehr</p>\n</div></div>"
			. '<div class="n2-ss-item-content n2-ss-text n2-ow-all"><div class="">' . $p . "Erste Zeile<br />\nZweite Zeile mit <a href=\"https://example.org/y/\">Link</a></p>\n</div></div>"
			. '<div class="n2-ss-item-content n2-ss-text n2-ow-all"><div class="">' . $p . "Gespeicherter Absatz</p>\n</div></div>"
			. '<div class="n2-ss-item-content n2-ss-text n2-ow-all">'
			. '<div data-hide-desktoplandscape="1" data-hide-desktopportrait="1" data-hide-tabletlandscape="1" data-hide-tabletportrait="1">' . $p . "Für das Handy</p>\n" . $p . "Zweiter für das Handy</p>\n</div>"
			. '<div class="" data-hide-desktoplandscape="1" data-hide-desktopportrait="1" data-hide-mobilelandscape="1" data-hide-mobileportrait="1"><p class="n2-font-b-paragraph  ">' . "Für das Tablet</p>\n</div>"
			. '<div class="" data-hide-mobilelandscape="1" data-hide-mobileportrait="1" data-hide-tabletlandscape="1" data-hide-tabletportrait="1">' . $p . "Für den Computer</p>\n</div></div>"
			. '</div></div>',
			$smart->translateText( $html )
		);
		$this->reset_state();
		$this->assertSame( $html, $smart->translateText( $html ), 'The original as printed' );
	}

	/**
	 * Smart Slider 3: a slider is translated from the texts of its own slides, so on a site with more
	 * slides than are read at once the newest slider is translated too.
	 */
	public function test_smart_slider_reads_the_slider_it_prints() {
		global $wpdb;
		$smart = Registry::get( 'smart-slider' );
		$this->smart_slider( array( array( 'heading', array( 'heading' => 'Stari slajd' ) ) ) );
		$rows = implode( ',', array_fill( 0, FakeSmartSlider::SLIDES_LIMIT, "('Punjenje', 0, 1, '', '[]')" ) );
		$wpdb->query( "INSERT INTO {$wpdb->prefix}nextend2_smartslider3_slides ( title, slider, published, description, slide ) VALUES {$rows}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The tests' copy of the plugin's tables, fixed values.
		$slider = $this->smart_slider( array( array( 'heading', array( 'heading' => 'Najnoviji slajd' ) ) ) );
		$this->units( 'smart-slider:' . $slider, array( 'Najnoviji slajd' => 'Neueste Folie' ) );

		$this->show_in( 'de' );
		$item = '<div id="n2-ss-1item1" class="n2-ss-item-content n2-ss-text n2-ow" style="display:block;">%s</div>';
		$this->assertSame(
			'<div class="n2-section-smartslider" data-ssid="' . $slider . '">' . sprintf( $item, 'Neueste Folie' ) . '</div>',
			$smart->translateText( '<div class="n2-section-smartslider" data-ssid="' . $slider . '">' . sprintf( $item, 'Najnoviji slajd' ) . '</div>' )
		);
	}

	/**
	 * Smart Slider 3 with its setting for stronger CSS on: the plugin prints a text's paragraphs as
	 * <ss-p>, and the translation keeps them.
	 */
	public function test_smart_slider_text_with_stronger_css() {
		$smart  = Registry::get( 'smart-slider' );
		$slider = $this->smart_slider( array( array( 'text', array( 'content' => "Prvi odlomak\n\nDrugi odlomak" ) ) ) );
		$this->units( 'smart-slider:' . $slider, array( "Prvi odlomak\n\nDrugi odlomak" => "Erster Absatz\n\nZweiter Absatz" ) );

		$this->show_in( 'de' );
		$item = '<div class="n2-section-smartslider" data-ssid="' . $slider . '"><div class="n2-ss-item-content n2-ss-text n2-ow-all"><div class="">%s</div></div></div>';
		$p    = '<ss-p class="n2-font-b-paragraph   ">';
		$this->assertSame(
			sprintf( $item, $p . "Erster Absatz</ss-p>\n" . $p . "Zweiter Absatz</ss-p>\n" ),
			$smart->translateText( sprintf( $item, $p . "Prvi odlomak</ss-p>\n" . $p . "Drugi odlomak</ss-p>\n" ) )
		);
	}

	/**
	 * Smart Slider 3 Pro, as it prints its layers (copied from a site with Smart Slider 3 Pro 3.5.1): the
	 * texts before and after of an Animated and a Highlighted Heading and its highlighted text, the
	 * animated words one by one, as a List its items; the label of a Progress Bar or a Counter, and the
	 * texts the plugin prints with its number; the placeholder and button of an Input; the description of
	 * an Image Box and the label of its link; the labels and caption of a Before After. Each is offered,
	 * and prints translated; untranslated, the slider stays as printed.
	 */
	public function test_smart_slider_pro_layers() {
		$smart  = Registry::get( 'smart-slider' );
		$slider = $this->smart_slider(
			array(
				array(
					'animatedHeading',
					array(
						'before-text'   => 'Animirano prije',
						'animated-text' => "Prva riječ \r\nDruga riječ\n",
						'after-text'    => 'Animirano poslije',
					),
				),
				array(
					'highlightedHeading',
					array(
						'before-text'      => 'Istaknuto prije',
						'highlighted-text' => 'Istaknuto',
						'after-text'       => 'Istaknuto poslije',
					),
				),
				array(
					'progressbar',
					array(
						'label' => 'Napredak',
						'pre'   => '',
						'post'  => ' bodova',
					),
				),
				array(
					'counter',
					array(
						'label' => 'Brojač',
						'pre'   => 'Oko ',
						'post'  => ' korisnika',
					),
				),
				array(
					'input',
					array(
						'placeholder' => 'Vaš e-mail',
						'buttonlabel' => 'Prijavi se',
						'name'        => 'email',
					),
				),
				array( 'list', array( 'content' => "Prva stavka\nDruga stavka" ) ),
				array(
					'imagebox',
					array(
						'heading'         => 'Naslov kutije',
						'alt'             => 'Slika kutije',
						'description'     => 'Opis kutije',
						'href-aria-label' => 'Otvori kutiju',
					),
				),
				array(
					'beforeafter',
					array(
						'textbefore'  => 'Prije',
						'textafter'   => 'Poslije',
						'captiontext' => 'Usporedba',
					),
				),
			)
		);
		$german = array(
			'Animirano prije'   => 'Animiert davor',
			'Prva riječ'        => 'Erstes Wort',
			'Druga riječ'       => 'Zweites Wort',
			'Animirano poslije' => 'Animiert danach',
			'Istaknuto prije'   => 'Hervorgehoben davor',
			'Istaknuto'         => 'Hervorgehoben',
			'Istaknuto poslije' => 'Hervorgehoben danach',
			'Napredak'          => 'Fortschritt',
			' bodova'           => ' Punkte',
			'Brojač'            => 'Zähler',
			'Oko '              => 'Etwa ',
			' korisnika'        => ' Nutzer',
			'Vaš e-mail'        => 'Ihre E-Mail',
			'Prijavi se'        => 'Anmelden',
			'Prva stavka'       => 'Erster Punkt',
			'Druga stavka'      => 'Zweiter Punkt',
			'Naslov kutije'     => 'Titel der Box',
			'Slika kutije'      => 'Bild der Box',
			'Opis kutije'       => 'Beschreibung der Box',
			'Otvori kutiju'     => 'Box öffnen',
			'Prije'             => 'Vorher',
			'Poslije'           => 'Nachher',
			'Usporedba'         => 'Vergleich',
		);
		$units  = $this->units( 'smart-slider:' . $slider, $german );
		$this->assertSame( array_merge( array( 'Slajd' ), array_keys( $german ) ), array_keys( $units ), 'Each text, the animated words and the items of a list one by one' );

		$html = '<div class="n2-section-smartslider" data-ssid="' . $slider . '">'
			. '<div id="n2-ss-1item37" class="n2-ss-animated-heading-wrapper n2-font-a-highlight  n2-style-b-highlight  n2-ss-item-content n2-ss-text n2-ow-all"><ss-text class="n2-ss-animated-heading-before">Animirano prije</ss-text> <ss-text class="n2-highlighted n2-ss-animated-heading-i"><div class="n2-ss-animated-heading-i2"><div class="n2-ss-animated-heading-i-text">Prva riječ</div><div class="n2-ss-animated-heading-i-text">Druga riječ</div></div></ss-text> <ss-text class="n2-ss-animated-heading-after">Animirano poslije</ss-text></div>'
			. '<div id="n2-ss-1item36" class="n2-ss-highlighted-heading-wrapper n2-font-a-highlight  n2-style-c-highlight  n2-ss-item-content n2-ss-text n2-ow"><div class="n2-ss-highlighted-heading-before">Istaknuto prije</div><div class="n2-highlighted n2-ss-highlighted-heading-highlighted n2-ow" data-highlight="circle" data-animate="1" data-loop-delay="2000"><div class="n2-ss-highlighted-heading-highlighted-text">Istaknuto</div></div><div class="n2-ss-highlighted-heading-after">Istaknuto poslije</div></div>'
			. '<div class="n2-ss-item-content n2-ow"><div class="n2-ss-item-progressbar-label n2-ow n2-font-d-simple ">Napredak</div><div id="n2-ss-1item35" class="n2-ow n2-ss-item-progressbar" style="background-color: RGBA(53,124,189,1);"><div class="n2-ow n2-ss-item-progressbar-inner" style="width:0%;background-color: RGBA(0,0,0,1);"><div class="n2-ss-item-progressbar-counting n2-ow n2-font-e-simple ">0 bodova</div></div></div></div>'
			. '<div class="n2-ss-item-content n2-ow"><div id="n2-ss-1item34" class="n2-ow"><div class="n2-ss-item-counter-counting-div n2-ow n2-font-f-simple ">Oko 0 korisnika</div></div><div class="n2-font-g-simple ">Brojač</div></div>'
			. '<form class="n2-ss-item-input-form  n2-ss-item-content n2-ow " id="n2-ss-1item32" action="#" method="post" target="_self" onsubmit=""><input name="email" type="text" placeholder="Vaš e-mail" class="n2-input n2-ow" style="display: block; width: 100%;white-space:nowrap;" onkeyup=""><input style="white-space:nowrap;" type="submit" value="Prijavi se" class="n2-form-button n2-ow"></form>'
			. '<ol class="n2-font-h-list n2-ss-item-content n2-ow" style="list-style-type:disc"><li class="n2-style-i-heading  n2-ow" style="list-style-type:inherit;">Prva stavka</li><li class="n2-style-i-heading  n2-ow" style="list-style-type:inherit;">Druga stavka</li></ol>'
			. '<div class="n2-ss-item-imagebox-container n2-ss-item-content n2-ow-all " data-layout="top"><a href="https://example.org/k/" aria-label="Otvori kutiju"><div class="n2-ss-item-imagebox-image"><img alt="Slika kutije" src="https://example.org/k.png" /></div></a><div class="n2-ss-item-imagebox-content"><h3 class="n2-font-j-hover ">Naslov kutije</h3><div class="n2-font-k-paragraph ">Opis kutije</div></div></div>'
			. "<div class='n2-ss-item-ba-label n2-ss-item-ba-label--before n2-ss-item-ba-label--show-normal n2-ss-text n2-ow n2-font-l-simple '> Prije</div><img alt=\"Prije\" class=\"n2-ss-item-ba-image\" src=\"https://example.org/p.png\" />"
			. "<div class='n2-ss-item-ba-label n2-ss-item-ba-label--after n2-ss-item-ba-label--show-normal n2-ss-text n2-ow n2-font-l-simple '> Poslije</div><img alt=\"Poslije\" class=\"n2-ss-item-ba-image\" src=\"https://example.org/p.png\" />"
			. "<div class='n2-ss-item-ba-caption n2-ss-item-ba-caption--show-normal n2-ss-text n2-ow n2-font-l-simple '> Usporedba</div>"
			. '</div>';

		$this->show_in( 'de' );
		$this->assertSame(
			strtr(
				$html,
				array_merge(
					$german,
					array(
						'0 bodova'        => '0 Punkte',
						'Oko 0 korisnika' => 'Etwa 0 Nutzer',
					)
				)
			),
			$smart->translateText( $html )
		);
		$this->reset_state();
		$this->assertSame( $html, $smart->translateText( $html ), 'The original as printed' );
	}

	/**
	 * Smart Slider 3 Pro: the script the plugin puts in the page's head counts the number of a Counter,
	 * Circle Counter or Progress Bar with the texts before and after it, so those come in the language
	 * there too; another value of the script, or a script of anything else, stays as it is.
	 */
	public function test_smart_slider_pro_counter_script() {
		$smart  = Registry::get( 'smart-slider' );
		$slider = $this->smart_slider(
			array(
				array(
					'counter',
					array(
						'label' => 'Brojač',
						'pre'   => 'Oko ',
						'post'  => ' korisnika',
					),
				),
			)
		);
		$this->units(
			'smart-slider:' . $slider,
			array(
				'Oko '       => 'Über ',
				' korisnika' => ' Nutzer',
				'Brojač'     => 'Zähler',
			)
		);
		// A value of the counter that is no text around its number, here one of the slider's words.
		$page = '<html><head><script>_N2.r(\'documentReady\',function(){new _N2.SmartSliderSimple(\'n2-ss-' . $slider . '\',{"admin":false,"label":"Brojač","initCallbacks":function(){new _N2.FrontendItemCounter(this,"n2-ss-' . $slider . 'item34",{"name":"Brojač","pre":"Oko ","post":" korisnika","fromPercent":0,"toPercent":1,"counting":".n2-ss-item-counter-counting-div"});}})});</script>'
			. '<script>var other = {"pre":"Oko ","post":" korisnika"};</script></head><body></body></html>';

		$smart->register();
		$this->assertSame( 20, has_filter( 'wordpress_prepare_output', array( $smart, 'translateScripts' ) ), 'After the plugin puts its script in the page' );
		remove_filter( 'wordpress_prepare_output', array( $smart, 'translateScripts' ), 20 );
		remove_filter( 'translate_text', array( $smart, 'translateText' ) );

		$this->show_in( 'de' );
		$this->assertSame( str_replace( '"pre":"Oko ","post":" korisnika","fromPercent"', '"pre":' . wp_json_encode( 'Über ' ) . ',"post":" Nutzer","fromPercent"', $page ), $smart->translateScripts( $page ) );
		$this->reset_state();
		$this->assertSame( $page, $smart->translateScripts( $page ), 'The original as printed' );
		$probed = $this->probe(
			function () use ( $smart, $page ) {
				$this->assertSame( $page, $smart->translateScripts( $page ), 'A page check notes the texts where the slider prints them, not in the script' );
			}
		);
		$this->assertSame( array(), $probed );
	}

	/**
	 * Smart Slider 3 Pro: the HTML layer, as the plugin prints it (copied from a site with Smart Slider 3
	 * Pro 3.5.1), and as it prints it where PHP has tidy, which repairs the HTML, a line break of a text
	 * one space, and moves its scripts after it (from PHP 7.4 with tidy, with the plugin's settings).
	 * Each text between its tags is a text of its own, and the texts of its attributes a visitor reads;
	 * its scripts, styles and comments, the value of a field other than a button, and the same words in
	 * another layer stay as they are, as does a text not translated.
	 */
	public function test_smart_slider_pro_html_layer() {
		$smart   = Registry::get( 'smart-slider' );
		$inner   = '<div class="html-case"><h4>Naslov HTML-a</h4><p>Odlomak s <a href="https://example.org/h/" title="Naslov poveznice">poveznicom</a> unutra' . "\n" . '&amp; još.</p><small>Pravila & uvjeti</small>'
			. '<input type="text" placeholder="Upišite grad"><select name="grad"><option value="Beč">Beč</option></select><input type="hidden" name="kat" value="Naslov HTML-a"><button type="submit">Pošalji</button>'
			. '<!-- <p>Stari tekst</p> <p>Naslov HTML-a</p> --><script>var cfg = {"label":"Naslov HTML-a","close":"</div>"};</script><style>.html-case::after{content:"Naslov HTML-a"}</style></div>';
		$slider  = $this->smart_slider(
			array(
				array(
					'html',
					array(
						'html'      => $inner,
						'css'       => '',
						'textalign' => 'inherit',
						'tidy'      => 1,
					),
				),
			)
		);
		$german  = array(
			'Naslov poveznice'   => 'Link-Titel',
			'Upišite grad'       => 'Stadt eingeben',
			'Naslov HTML-a'      => 'HTML-Überschrift',
			'Odlomak s'          => 'Absatz mit',
			'poveznicom'         => 'Link',
			"unutra\n&amp; još." => 'drinnen & mehr.',
			'Beč'                => 'Wien',
			'Pošalji'            => 'Senden',
		);
		$units   = $this->units( 'smart-slider:' . $slider, $german );
		$offered = array_keys( $german );
		array_splice( $offered, 6, 0, array( 'Pravila & uvjeti' ) );
		$this->assertSame( array_merge( array( 'Slajd' ), $offered ), array_keys( $units ), 'The texts of the HTML, none of its code' );

		$plain  = '<div><div class="n2-ss-item-content n2-ow"><div style="text-align:inherit;">' . $inner . '</div></div></div>';
		$tidied = '<div><div class="n2-ss-item-content n2-ow">' . "\n" . '<div style="text-align:inherit;">' . "\n" . '<div class="html-case">' . "\n"
			. '<h4>Naslov HTML-a</h4>' . "\n"
			. '<p>Odlomak s <a href="https://example.org/h/" title="Naslov poveznice">poveznicom</a> unutra &amp; još.</p>' . "\n"
			. '<small>Pravila & uvjeti</small><input type="text" placeholder="Upišite grad"><select name="grad">' . "\n"
			. '<option value="Beč">Beč</option>' . "\n"
			. '</select><input type="hidden" name="kat" value="Naslov HTML-a"><button type="submit">Pošalji</button><!-- <p>Stari tekst</p> <p>Naslov HTML-a</p> --></div>' . "\n"
			. '</div>' . "\n" . '</div>' . "\n" . '<script>var cfg = {"label":"Naslov HTML-a","close":"</div>"};</script></div>';
		// The slider, with another layer the plugin prints in the same element, with words of the HTML.
		$slide   = static function ( $layer ) use ( $slider ) {
			return '<div class="n2-section-smartslider" data-ssid="' . $slider . '">' . $layer . '<div class="n2-ss-item-content n2-ow"><div class="n2-font-g-simple ">Beč</div></div></div>';
		};
		$printed = array(
			'<h4>Naslov HTML-a<'             => '<h4>HTML-Überschrift<',
			'>Odlomak s <'                   => '>Absatz mit <',
			'title="Naslov poveznice"'       => 'title="Link-Titel"',
			'>poveznicom<'                   => '>Link<',
			"> unutra\n&amp; još.<"          => '> drinnen &amp; mehr.<',
			'> unutra &amp; još.<'           => '> drinnen &amp; mehr.<',
			'placeholder="Upišite grad"'     => 'placeholder="Stadt eingeben"',
			'<option value="Beč">Beč<'       => '<option value="Beč">Wien<',
			'<button type="submit">Pošalji<' => '<button type="submit">Senden<',
		);

		$this->show_in( 'de' );
		foreach ( array(
			'As printed'       => $plain,
			'Repaired by tidy' => $tidied,
		) as $case => $layer ) {
			$this->assertSame( $slide( strtr( $layer, $printed ) ), $smart->translateText( $slide( $layer ) ), $case );
		}
		$this->reset_state();
		$this->assertSame( $slide( $plain ), $smart->translateText( $slide( $plain ) ), 'The original as printed' );
		$probed = $this->probe(
			function () use ( $smart, $slide, $plain ) {
				$smart->translateText( $slide( $plain ) );
			}
		);
		$this->assertEqualsCanonicalizing( $offered, array_values( array_unique( wp_list_pluck( $probed, 'v' ) ) ), 'A page check notes the texts of the HTML' );
	}

	/**
	 * Smart Slider 3 Pro: the labels of a Countdown, as the plugin prints them (copied from a site with
	 * Smart Slider 3 Pro 3.5.1), from its own translations: in German its own, in a language it has none
	 * for the English. They are offered where a Countdown shows them; a translation is printed in either
	 * case, and without one the plugin's own label stays. The same words in another layer stay as they
	 * are.
	 */
	public function test_smart_slider_pro_countdown_labels() {
		$smart  = Registry::get( 'smart-slider' );
		$hidden = $this->smart_slider( array( array( 'countdown', array( 'label' => 0 ) ) ) );
		$this->assertSame( array( 'Slajd' ), array_keys( $this->units( 'smart-slider:' . $hidden ) ), 'No labels where the Countdown shows none' );
		$slider = $this->smart_slider(
			array(
				array(
					'countdown',
					array(
						'date'    => '2027-06-01 12:00:00',
						'label'   => 1,
						'columns' => 4,
					),
				),
			)
		);
		$units  = $this->units(
			'smart-slider:' . $slider,
			array(
				'Days'  => 'Tg.',
				'Hours' => 'Std.',
			)
		);
		$this->assertSame( array( 'Slajd', 'Days', 'Hours', 'Minutes', 'Seconds' ), array_keys( $units ) );

		$card  = '<div class="n2-ss-item-countdown_element n2-ss-item-countdown_%1$s "><div class="n2-ss-item-countdown_number n2-font-a-simple ">19</div><div class="n2-ss-item-countdown_label n2-font-b-simple ">%2$s</div></div>';
		$slide = static function ( array $labels ) use ( $slider, $card ) {
			return '<div class="n2-section-smartslider" data-ssid="' . $slider . '"><div class="n2-ss-item-countdown_container n2-ss-item-content n2-ow-all" style="--ss-counter-columns:4" data-timestamp="1811851200" data-action="" data-redirect-url="">'
				. sprintf( $card, 'day', $labels[0] ) . sprintf( $card, 'hour', $labels[1] ) . sprintf( $card, 'minute', $labels[2] ) . sprintf( $card, 'second', $labels[3] )
				. '</div><div class="n2-font-g-simple ">Days</div><div class="n2-font-g-simple ">Tage</div></div>';
		};

		$this->show_in( 'de' );
		FakeSmartSlider::$translations = array(
			'Days'    => 'Tage',
			'Hours'   => 'Stunden',
			'Minutes' => 'Minuten',
			'Seconds' => 'Sekunden',
		);
		$this->assertSame( $slide( array( 'Tg.', 'Std.', 'Minuten', 'Sekunden' ) ), $smart->translateText( $slide( array( 'Tage', 'Stunden', 'Minuten', 'Sekunden' ) ) ), 'The plugin has the language' );
		FakeSmartSlider::$translations = array();
		$this->assertSame( $slide( array( 'Tg.', 'Std.', 'Minutes', 'Seconds' ) ), $smart->translateText( $slide( array( 'Days', 'Hours', 'Minutes', 'Seconds' ) ) ), 'The plugin has not the language' );
		$this->reset_state();
		$english = $slide( array( 'Days', 'Hours', 'Minutes', 'Seconds' ) );
		$this->assertSame( $english, $smart->translateText( $english ), 'The original as printed' );
		$probed = $this->probe(
			function () use ( $smart, $english ) {
				$smart->translateText( $english );
			}
		);
		$this->assertEqualsCanonicalizing( array( 'Days', 'Hours', 'Minutes', 'Seconds' ), array_values( array_unique( wp_list_pluck( $probed, 'v' ) ) ), 'A page check notes the labels' );
	}

	/**
	 * Smart Slider 3: a dynamic slide, as the plugin prints it (copied from a site with Smart Slider 3
	 * Pro 3.5.1 and a slide from posts), each of its texts with the plugin's placeholders filled in once
	 * for every post. A text with words of its own around a placeholder is offered with its
	 * placeholders, and printed translated with each placeholder's value as the plugin printed it, in a
	 * heading, a text and an attribute, escaped as the plugin escapes it there (an attribute keeps its
	 * apostrophes, and escapes an entity of a value again); the text with more words of its own counts
	 * where a shorter one could have written the same. A text may start with a placeholder, and a
	 * placeholder alone is no text. Machine translation keeps the placeholders as they are.
	 */
	public function test_smart_slider_dynamic_slide_texts() {
		$smart  = Registry::get( 'smart-slider' );
		$slider = $this->smart_slider(
			array(
				array(
					'heading',
					array(
						'heading' => 'Pročitaj "{title}"',
						'href'    => '{url}',
					),
				),
				array( 'heading', array( 'heading' => 'Autor: {author_name}' ) ),
				array( 'text', array( 'content' => 'Autor: {author_name} & {date}' ) ),
				array( 'text', array( 'content' => '{excerpt}' ) ),
				array(
					'image',
					array(
						'image' => '{image}',
						'alt'   => 'Slika:&nbsp;"{title}" (Ana\'s)',
					),
				),
				array( 'heading', array( 'heading' => '{cleanhtml(excerpt)} …više' ) ),
			),
			'{title}'
		);
		$german = array(
			'Pročitaj "{title}"'             => 'Lies "{title}"',
			'Autor: {author_name}'           => 'Verfasst von {author_name}',
			'Autor: {author_name} & {date}'  => 'Von {author_name} & am {date}',
			'Slika:&nbsp;"{title}" (Ana\'s)' => 'Bild:&nbsp;"{title}" (Anas)',
			'{cleanhtml(excerpt)} …više'     => '{cleanhtml(excerpt)} …mehr',
		);
		$units  = $this->units( 'smart-slider:' . $slider, $german );
		$this->assertSame( array_keys( $german ), array_keys( $units ), 'Texts with their placeholders, not a placeholder alone' );

		$p     = '<p class="n2-font-a-paragraph   ">';
		$slide = static function ( $post, $words ) use ( $p ) {
			list( $title, $author, $date, $excerpt ) = $post;
			return '<div data-title="' . $title . '" class="n2-ss-slide n2-ow"><div role="note" class="n2-ss-slide--focus" tabindex="-1">' . $title . '</div>'
				. '<div id="n2-ss-1item1" class="  n2-ss-item-content n2-ss-text n2-ow" style="display:block;"><a class="n2-ow n2-font-b-hover " style="display:block;" href="https://example.org/' . sanitize_title( $title ) . '/">' . sprintf( $words[0], $title ) . '</a></div>'
				. '<div id="n2-ss-1item3" class="n2-font-c-hover   n2-ss-item-content n2-ss-text n2-ow" style="display:block;">' . sprintf( $words[4], $author ) . '</div>'
				. '<div class="n2-ss-item-content n2-ss-text n2-ow-all"><div class="">' . $p . sprintf( $words[1], $author, $date ) . "</p>\n</div></div>"
				. '<div class="n2-ss-item-content n2-ss-text n2-ow-all"><div class="">' . $p . $excerpt . "</p>\n</div></div>"
				. '<div class="n2-ss-item-content n2-ow"><img src="https://example.org/a.png" alt="' . sprintf( $words[2], str_replace( '&', '&amp;', $title ) ) . '" class="skip-lazy" loading="lazy"></div>'
				. '<div id="n2-ss-1item2" class="n2-font-c-hover   n2-ss-item-content n2-ss-text n2-ow" style="display:block;">' . sprintf( $words[3], $excerpt ) . '</div></div>';
		};
		$posts = array(
			array( 'Prvi članak', 'Ana', '1. lipnja', 'Kratki sažetak prvog' ),
			array( 'Ljeto &amp; more', 'Ivo', '2. lipnja', 'Drugi &#8211; sažetak' ),
		);
		$words = array( 'Pročitaj "%s"', 'Autor: %s &amp; %s', 'Slika:&amp;nbsp;&quot;%s&quot; (Ana\'s)', '%s …više', 'Autor: %s' );
		$html  = '<div class="n2-section-smartslider" data-ssid="' . $slider . '">' . $slide( $posts[0], $words ) . $slide( $posts[1], $words ) . '</div>';

		$this->show_in( 'de' );
		$german_words = array( 'Lies "%s"', 'Von %s &amp; am %s', 'Bild:&amp;nbsp;&quot;%s&quot; (Anas)', '%s …mehr', 'Verfasst von %s' );
		$this->assertSame(
			'<div class="n2-section-smartslider" data-ssid="' . $slider . '">' . $slide( $posts[0], $german_words ) . $slide( $posts[1], $german_words ) . '</div>',
			$smart->translateText( $html )
		);
		$this->reset_state();
		$this->assertSame( $html, $smart->translateText( $html ), 'The original as printed' );
		$probed = $this->probe(
			function () use ( $smart, $html ) {
				$smart->translateText( $html );
			}
		);
		$this->assertEqualsCanonicalizing( array_keys( $german ), array_values( array_unique( wp_list_pluck( $probed, 'v' ) ) ), 'A page check notes the texts of the slide' );

		$smart->register();
		$this->assertSame( 10, has_filter( 'swiftling_machine_items', array( $smart, 'keepPlaceholders' ) ) );
		remove_filter( 'swiftling_machine_items', array( $smart, 'keepPlaceholders' ) );
		remove_filter( 'wordpress_prepare_output', array( $smart, 'translateScripts' ), 20 );
		remove_filter( 'translate_text', array( $smart, 'translateText' ) );
		$this->assertSame(
			array(
				'a' => array(
					'text' => 'Sažetak {title/2}: {cleanhtml(excerpt)}, {Title}',
					'keep' => array( '{title/2}', '{cleanhtml(excerpt)}', '{Title}' ),
				),
				'b' => array( 'text' => 'Bez {} i { razmak }' ),
			),
			$smart->keepPlaceholders(
				array(
					'a' => array( 'text' => 'Sažetak {title/2}: {cleanhtml(excerpt)}, {Title}' ),
					'b' => array( 'text' => 'Bez {} i { razmak }' ),
				)
			)
		);
	}
}
