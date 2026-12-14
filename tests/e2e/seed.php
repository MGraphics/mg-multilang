<?php
/**
 * Seeds the E2E site like hbgo.app: Polish default without prefix, /en/ and /de/.
 * Run with: wp eval-file tests/e2e/seed.php
 *
 * @package MG_Multilang
 */

$mg = mg_multilang();
$mg->languages()->save(
	array(
		array( 'code' => 'pl', 'locale' => 'pl_PL', 'name' => 'Polski', 'flag' => 'pl', 'order' => 0 ),
		array( 'code' => 'en', 'locale' => 'en_GB', 'name' => 'English', 'flag' => 'gb', 'order' => 1 ),
		array( 'code' => 'de', 'locale' => 'de_DE', 'name' => 'Deutsch', 'flag' => 'de', 'order' => 2 ),
	),
	'pl'
);
$mg->settings()->update(
	array(
		'detect'       => 'server',
		'shared_slugs' => true,
	)
);

$switcher = '<!-- wp:mg-multilang/language-switcher {"show":"flag_name"} /-->';

$page = static function ( $lang, $slug, $title, $content ) use ( $mg ) {
	return $mg->posts()->with_pending_language(
		$lang,
		static function () use ( $slug, $title, $content ) {
			return wp_insert_post(
				array(
					'post_type'    => 'page',
					'post_status'  => 'publish',
					'post_name'    => $slug,
					'post_title'   => $title,
					'post_content' => $content,
				)
			);
		}
	);
};

$home_pl = $page( 'pl', 'start', 'Strona główna', $switcher . '<!-- wp:paragraph --><p>Witaj w HBGO</p><!-- /wp:paragraph -->' );
$home_en = $page( 'en', 'home', 'Home', $switcher . '<!-- wp:paragraph --><p>Welcome to HBGO</p><!-- /wp:paragraph -->' );
$home_de = $page( 'de', 'startseite', 'Startseite', $switcher . '<!-- wp:paragraph --><p>Willkommen bei HBGO</p><!-- /wp:paragraph -->' );
$mg->posts()->link( $home_pl, $home_en );
$mg->posts()->link( $home_pl, $home_de );
update_option( 'show_on_front', 'page' );
update_option( 'page_on_front', $home_pl );

$about_pl = $page( 'pl', 'kontakt', 'Kontakt', $switcher . '<!-- wp:paragraph --><p>Napisz do nas</p><!-- /wp:paragraph -->' );
$about_de = $page( 'de', 'kontakt', 'Kontakt', $switcher . '<!-- wp:paragraph --><p>Schreib uns</p><!-- /wp:paragraph -->' );
$mg->posts()->link( $about_pl, $about_de );

$page( 'pl', 'polityka-prywatnosci', 'Polityka prywatności', $switcher . '<!-- wp:paragraph --><p>Polityka</p><!-- /wp:paragraph -->' );
$page( 'pl', 'usuniecie-konta', 'Usunięcie konta', '<!-- wp:paragraph --><p>Jak usunąć konto</p><!-- /wp:paragraph -->' );
$page( 'pl', 'activate', 'Aktywacja', '<!-- wp:paragraph --><p>Aktywacja konta</p><!-- /wp:paragraph -->' );

$mg->strings()->register_string( 'blogname', get_option( 'blogname' ), 'WordPress' );
$mg->strings()->save_translation( 'WordPress', 'blogname', 'en', 'HBGO (English)' );

update_user_meta( 1, 'locale', 'pl_PL' );
flush_rewrite_rules( false );
echo "seeded\n";
