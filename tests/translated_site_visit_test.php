<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests the faults found by walking through a site in its second language:
 * the words of buttons that open something and the texts, links and formats
 * a visitor of a translated page meets.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('SOFTWARE_DIRECTORY')) {
	define('SOFTWARE_DIRECTORY', 'pinegrap');
}

// 'Open' is the state of a thing ("Offen", "Açık"); a button that opens
// something takes a key whose translations are verbs. The collection card's
// link is stored in the page, so it takes the word the product card uses.
function test_translated_site_open_is_a_verb_on_buttons()
{
	$js = PG_FUNCTIONS_DIR . '/assets/js/';
	pg_assert_contains("'designOpen'        => lang('Open it'),", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/image_editor.php'), 'the button that opens a design file\'s pages');

	$find = (string) file_get_contents($js . 'style_designer_findreplace.js');
	pg_assert_same(false, strpos($find, "_sdT('Open')"), 'find and replace: a page name\'s tooltip');

	$collection = (string) file_get_contents($js . 'style_designer_collection.js');
	pg_assert_same(false, strpos($collection, "_sdT('Open')"), 'the collection card\'s link');
	pg_assert_contains("contentType: 'link', text: _sdT('View')", $collection, 'the card\'s link says what the product card says');
}

// A screen a script draws without a page of the site never passes the
// language pass of the pages: its forms and its links to other scripts carry
// the language themselves, or the next answer came in the source language.
function test_translated_site_script_screen_keeps_language()
{
	$software = PATH . SOFTWARE_DIRECTORY . '/';
	$html = '<form action="' . $software . 'mfa.php" method="post"><input name="code"></form>'
		. '<form method="get" action="x"><input name="q"></form>'
		. '<form method="post"><input type="hidden" name="pg_lang" value="fr"></form>'
		. '<a class="x" href="' . $software . 'forgot_password.php?send_to=%2F&amp;a=1">f</a><a href="/about">p</a><a href="https://other.test/pinegrap/index.php">o</a>';

	pg_assert_same($html, pg_tr_script_screen($html, ''), 'the source language changes nothing');

	$drawn = pg_tr_script_screen($html, 'fr');
	pg_assert_contains('mfa.php" method="post"><input type="hidden" name="pg_lang" value="fr"><input name="code">', $drawn, 'a form that posts');
	pg_assert_contains('<form method="get" action="x"><input name="q">', $drawn, 'a search form is left alone');
	pg_assert_same(2, substr_count($drawn, 'name="pg_lang"'), 'a form that has the field gets no second one');
	pg_assert_contains('forgot_password.php?send_to=%2F&amp;a=1&amp;pg_lang=fr"', $drawn, 'a link to a script');
	pg_assert_contains('<a href="/about">p</a><a href="https://other.test/pinegrap/index.php">', $drawn, 'a page and another site stay');
	pg_assert_same($drawn, pg_tr_script_screen($drawn, 'fr'), 'a second pass adds nothing');
}

function test_translated_site_script_screens_use_it()
{
	$auth = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/auth.php');
	pg_assert_contains('pg_tr_script_screen($body)', $auth, 'pg_secure_card()');
	pg_assert_contains('pg_tr_script_screen($card[2])', $auth, 'pg_secure_cards()');

	foreach (array('mfa.php', 'get_login.php', 'tickets.php') as $file) {
		pg_assert_contains('pg_tr_script_screen(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}
}

// A redirect from one visitor script to the next has no language directory:
// the second sign-in step answered in the source language.
function test_translated_site_redirect_to_script_keeps_language()
{
	$software = PATH . SOFTWARE_DIRECTORY . '/';
	pg_assert_same($software . 'mfa.php?pg_lang=fr', pg_tr_redirect_script_url($software . 'mfa.php', 'fr'));
	pg_assert_same($software . 'registration_entrance.php?send_to=%2F&pg_lang=fr', pg_tr_redirect_script_url($software . 'registration_entrance.php?send_to=%2F', 'fr'));
	pg_assert_same($software . 'mfa.php?pg_lang=de', pg_tr_redirect_script_url($software . 'mfa.php?pg_lang=de', 'fr'), 'one it has stays');
	pg_assert_same($software . 'welcome.php', pg_tr_redirect_script_url($software . 'welcome.php', 'fr'), 'the panel keeps its own language');
	pg_assert_same(PATH . 'about', pg_tr_redirect_script_url(PATH . 'about', 'fr'), 'a page has its directory');
	pg_assert_same('https://pay.test' . $software . 'mfa.php', pg_tr_redirect_script_url('https://pay.test' . $software . 'mfa.php', 'fr'), 'another site');
	pg_assert_same($software . 'mfa.php', pg_tr_redirect_script_url($software . 'mfa.php', ''), 'the source language');
	pg_assert_contains('pg_tr_redirect_script_url($rewritten, pg_tr_language())', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/translate/seo.php'));
}

// The links the software writes into a visitor's mail open a script, which
// answers in the source language unless the link says otherwise.
function test_translated_site_mailed_links_carry_language()
{
	foreach (array(
		'event_tickets.php'        => "/tickets.php?o=",
		'booking_messages.php'     => "/booking_manage.php?b=",
		'email_address_proof.php'  => "/confirm_email_address.php?",
		'form_subscription.php'    => "/confirm_subscription.php?",
		'privacy_request_form.php' => "/privacy_request.php?r=",
	) as $file => $address) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $file);
		pg_assert_true(preg_match('~return pg_tr_script_url\([^;]*' . preg_quote($address, '~') . '~', $source) === 1, $file . ': ' . $address);
	}
}

// Switching the language on a sign-in page also turns the page the visitor
// is sent back to.
function test_translated_site_switcher_turns_send_to()
{
	$prefixes = array('fr' => 'fr', 'de' => 'de');
	$pages = function ($path, $prefix) {
		return ($path === '/pinegrap/tickets.php') ? $path : '/' . $prefix . $path;
	};
	$cases = array(
		array('/fr/my-account?a=1#b', 'de', '/de/my-account?a=1#b'),
		array('/fr/my-account', '', '/my-account'),
		array('/my-account', 'de', '/de/my-account'),
		array('/pinegrap/tickets.php?o=1', 'de', '/pinegrap/tickets.php?o=1'),
		array('/fr/caf%C3%A9', 'de', '/de/caf%C3%A9'),
		array('//evil.test/x', 'de', '//evil.test/x'),
		array('https://evil.test/x', 'de', 'https://evil.test/x'),
		array('', 'de', ''),
	);

	foreach ($cases as $case) {
		pg_assert_same($case[2], pg_sw_language_send_to($case[0], $case[1], '/', $prefixes, $pages), $case[0] . ' in "' . $case[1] . '"');
	}
}

// The tickets page is drawn by a script, so nothing translated the product's
// name on it: the shop said "Billet adulte", the ticket "Adult Ticket".
function test_translated_site_ticket_names_product_in_language()
{
	pg_assert_contains('pg_tr_data_text((string) ($row[\'product_title\'] ?? \'\'))', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/event_tickets_page.php'));
}

// A design's link to a visitor's script, and an order's legal documents,
// opened in the source language: a script has no language directory.
function test_translated_site_page_links_to_scripts_carry_language()
{
	$software = PATH . SOFTWARE_DIRECTORY . '/';
	$html = '<a href="' . $software . 'track_shipment.php">t</a><a class="d" href="' . $software . 'legal_document.php?order_id=4&amp;type=preinfo">l</a>'
		. '<a href="' . $software . 'welcome.php">w</a><a href="/fr/about">p</a>';
	pg_assert_same('<a href="' . $software . 'track_shipment.php?pg_lang=fr">t</a><a class="d" href="' . $software . 'legal_document.php?order_id=4&amp;type=preinfo&amp;pg_lang=fr">l</a>'
		. '<a href="' . $software . 'welcome.php">w</a><a href="/fr/about">p</a>',
		pg_tr_script_links($html, 'fr', pg_tr_visitor_scripts()), 'the panel and the pages stay');
	pg_assert_contains('pg_tr_script_links($content, $current, pg_tr_visitor_scripts())', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/translate/render.php'));
}

// The installer writes the country names in the site's language. Those intl
// words another way were taken for names the operator typed, and an English
// country list kept "Fildişi Sahili" and "Çek Cumhuriyeti".
function test_translated_site_installed_country_names_are_not_edited_ones()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/sales_map.php');
	pg_assert_same(true, pg_geo_country_name_seeded('Fildişi Sahili', 'CI', 'tr'));
	pg_assert_same(true, pg_geo_country_name_seeded('Çek Cumhuriyeti', 'CZ', 'tr'));
	pg_assert_same(false, pg_geo_country_name_seeded('Fildişi Sahili', 'CZ', 'tr'), 'the name of another code');
	pg_assert_same(false, pg_geo_country_name_seeded('Our Ivory Coast', 'CI', 'tr'), 'a name the operator typed');
	pg_assert_same(false, pg_geo_country_name_seeded('Nowhere', 'ZZ', 'tr'), 'an unknown code');
}

// The installer's own settings texts and arrival dates are no owner of the
// Translations screen: a page in another language takes the software's word.
function test_translated_site_installed_texts_in_page_language()
{
	pg_tr_load();
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/install_seed.php');
	$keys = pg_tr_seed_keys(pg_install_seed_rows(), function ($entry) {
		return lang(array('string' => $entry['string'], 'language' => 'tr'));
	});
	pg_assert_same('Send me offers', $keys['Tekliflerden haberdar et'] ?? null);
	pg_assert_same('At Once', $keys['En kısa sürede'] ?? null);
	pg_assert_same('Requested Arrival Date', $keys['İstenen Varış Tarihi'] ?? null);
	pg_assert_same(false, in_array('My Website', $keys, true), 'the site\'s name is the operator\'s');
	pg_assert_same(null, pg_tr_seed_text('Weekly offers by e-mail, please'), 'a text the operator wrote');
}
