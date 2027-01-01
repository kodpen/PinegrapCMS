<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Site Settings > SEO as folded rows: the rows' order and names, each part's
 * line of state with its pill and attention, and the pane drawn as one list
 * of rows that keeps its card ids, fields and scripts.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_SETTINGS_ENTRY')) {
	define('PG_SETTINGS_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/settings/fold.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/seo_settings_fold.php');

function test_settings_seo_fold_order_and_names()
{
	pg_assert_same(array('seo', 'site-icon', 'social', 'structured', 'ai'), pg_seo_fold_order(), 'the rows in the plan\'s order');

	$names = array();

	foreach (pg_seo_fold_order() as $key) {
		$face = pg_seo_fold_face($key);
		$names[] = $face['name'];
		pg_assert_true(strpos($face['icon'], 'bi-') === 0, $key . ': an icon');
	}

	pg_assert_same(array(lang('Search engines'), lang('Site icon'), lang('Social sharing'), lang('Structured data'), lang('AI crawlers')), $names, 'the rows\' names');

	// The icons of boards A and C (ui/settings-last-panes-drawing.md).
	$icons = array();

	foreach (pg_seo_fold_order() as $key) {
		$face = pg_seo_fold_face($key);
		$icons[] = $face['icon'];
	}

	pg_assert_same(array('bi-search', 'bi-app-indicator', 'bi-share', 'bi-braces', 'bi-robot'), $icons, 'the rows\' icons as drawn');
}

function test_settings_seo_fold_search_engines()
{
	$written = pg_seo_fold_search('My shop', 'What we sell', '', false);
	pg_assert_same(lang('Title and description written'), $written['line'], 'title and description');
	pg_assert_same(null, $written['pill'], 'no pill when all is well');
	pg_assert_false($written['attention'], 'no attention when all is well');

	pg_assert_same(lang('Title and description written') . ' · ' . lang('IndexNow connected'), pg_seo_fold_search('My shop', 'What we sell', '', true)['line'], 'IndexNow when connected');
	pg_assert_same(lang('Title written, no description yet'), pg_seo_fold_search('My shop', '  ', '', false)['line'], 'a blank description');

	$untitled = pg_seo_fold_search(" \n", 'What we sell', '', true);
	pg_assert_same(lang('No web browser title yet'), $untitled['line'], 'no title');
	pg_assert_same(array(lang('Title missing'), 'pg-tone-amber'), $untitled['pill'], 'an amber Title missing pill');
	pg_assert_true($untitled['attention'], 'a missing title asks for attention');

	$closed = pg_seo_fold_search('', '', "Sitemap: /a.xml\n\nUser-agent: *\nDisallow: /", false);
	pg_assert_same(lang('Closed to every search engine'), $closed['line'], 'Block All Search Engines closes the site, before the title');
	pg_assert_same(array(lang('Closed to search'), 'pg-tone-amber'), $closed['pill'], 'Closed to search pill');
	pg_assert_true($closed['attention'], 'a closed site asks for attention');

	pg_assert_false(pg_seo_fold_search('T', 'D', "User-agent: *\nDisallow: /private/", false)['attention'], 'a closed folder is not a closed site');
	pg_assert_false(pg_seo_fold_search('T', 'D', "User-agent: GPTBot\nDisallow: /", false)['attention'], 'one crawler shut out is not every search engine');
}

function test_settings_seo_fold_site_icon()
{
	pg_assert_same(lang('No site icon yet'), pg_seo_fold_site_icon('', true, 'app.png')['line'], 'no site icon');
	pg_assert_same(lang('Site icon chosen') . ' · ' . lang('no application icon'), pg_seo_fold_site_icon('icon.png', true, '')['line'], 'no application icon');
	pg_assert_same(lang('Site icon chosen') . ' · ' . lang('application icon chosen'), pg_seo_fold_site_icon('icon.svg', true, 'app.png')['line'], 'both icons');
	pg_assert_same(lang('Site icon chosen'), pg_seo_fold_site_icon('icon.png', false, '')['line'], 'no word on a field that is not drawn');
	pg_assert_false(pg_seo_fold_site_icon('', true, '')['attention'], 'no attention');
}

function test_settings_seo_fold_social()
{
	pg_assert_same(lang('Share card on'), pg_seo_fold_social(true, '')['line'], 'share card on');
	pg_assert_same(lang('Share card off') . ' · ' . lang('default share image chosen'), pg_seo_fold_social(false, 'share.jpg')['line'], 'off, image chosen');
	pg_assert_same(lang('Default share image chosen'), pg_seo_fold_social(null, 'share.jpg')['line'], 'no share card switch: the image alone');
	pg_assert_same(lang('No default share image'), pg_seo_fold_social(null, '')['line'], 'nothing chosen');

	// Switched on where this server draws no card: pages share the default
	// image, so the row says so (pg_share_card_active()).
	$undrawn = pg_seo_fold_social(true, 'share.jpg', false);
	pg_assert_same(lang('Share card on, but this server cannot draw it') . ' · ' . lang('default share image chosen'), $undrawn['line'], 'on but not drawn');
	pg_assert_true($undrawn['attention'], 'the row asks for attention');
	pg_assert_same(array(lang('Not drawn'), 'pg-tone-amber'), $undrawn['pill'], 'an amber pill');
	pg_assert_false(pg_seo_fold_social(true, '', true)['attention'], 'drawn: nothing to see');
	pg_assert_same(lang('Share card off'), pg_seo_fold_social(false, '', false)['line'], 'off: the server does not matter');
}

function test_settings_seo_fold_structured()
{
	pg_assert_same('both', pg_seo_fold_merchant_told('TR', 0, 14), 'free shipping and 14 days');
	pg_assert_same('returns', pg_seo_fold_merchant_told('TR', -1, 14), 'shipping blank');
	pg_assert_same('shipping', pg_seo_fold_merchant_told('TR', 500, -1), 'returns blank');
	// The site prints no shipping or return block without a country
	// (pg_product_merchant_jsonld_parts()), so the row does not say it does.
	pg_assert_same('', pg_seo_fold_merchant_told('', 500, 14), 'country blank');
	pg_assert_same('', pg_seo_fold_merchant_told('  ', 500, 14), 'country only spaces');

	pg_assert_same(lang('On') . ' · ' . lang('shipping and returns told to Google Merchant'), pg_seo_fold_structured(true, 'both')['line'], 'on, merchant facts');
	pg_assert_same(lang('On'), pg_seo_fold_structured(true, '')['line'], 'on');
	pg_assert_same(lang('Off'), pg_seo_fold_structured(false, 'both')['line'], 'off says nothing of the merchant facts');
}

function test_settings_seo_fold_ai()
{
	pg_assert_same(
		lang('Training not allowed') . ' · ' . lang('assistants let in') . ' · ' . lang('llms.txt published'),
		pg_seo_fold_ai(array('training' => false, 'agents' => true, 'llms' => true), true)['line'],
		'training, assistants, llms.txt'
	);
	pg_assert_same(lang('Training allowed') . ' · ' . lang('assistants kept out'), pg_seo_fold_ai(array('training' => true, 'agents' => false, 'llms' => false), true)['line'], 'no llms.txt word when it is off');
	pg_assert_same(lang('Training not allowed'), pg_seo_fold_ai(array('training' => false, 'agents' => true, 'llms' => false), false)['line'], 'no assistants word without the firewall switches');
}

function test_settings_seo_fold_home_noindex()
{
	// The home page saying noindex keeps the site's front door out of the
	// results, as the go-live check says (pg_launch_journey_step_state()).
	$hidden = pg_seo_fold_search('My shop', 'What we sell', '', false, true);
	pg_assert_same(lang('The home page asks search engines to stay away'), $hidden['line'], 'a noindex home page is told');
	pg_assert_same(array(lang('Home page hidden'), 'pg-tone-amber'), $hidden['pill'], 'an amber Home page hidden pill');
	pg_assert_true($hidden['attention'], 'a noindex home page asks for attention');

	pg_assert_same(lang('Closed to every search engine'), pg_seo_fold_search('T', 'D', "User-agent: *\nDisallow: /", false, true)['line'], 'a closed site is told first');
	pg_assert_same(lang('The home page asks search engines to stay away'), pg_seo_fold_search('', '', '', false, true)['line'], 'before the missing title');
	pg_assert_false(pg_seo_fold_search('T', 'D', '', false, false)['attention'], 'an indexed home page: nothing to see');
}

function test_settings_seo_fold_site_icon_not_served()
{
	// A chosen icon the site cannot link (its file gone from Files, or no
	// sizes drawn from it: pg_site_icon_page_head()) is told, not "chosen".
	$missing = pg_seo_fold_site_icon('icon.png', true, '', 'missing');
	pg_assert_same(pg_site_icon_error_text('missing'), $missing['line'], 'the file is gone');
	pg_assert_same(array(lang('Not shown'), 'pg-tone-amber'), $missing['pill'], 'an amber Not shown pill');
	pg_assert_true($missing['attention'], 'asks for attention');
	pg_assert_same(pg_site_icon_error_text('engine'), pg_seo_fold_site_icon('icon.png', true, '', 'engine')['line'], 'no sizes drawn');
	pg_assert_same(lang('No site icon yet'), pg_seo_fold_site_icon('', true, '', '')['line'], 'nothing chosen');

	pg_assert_same('', pg_seo_fold_site_icon_fault(''), 'nothing chosen: no fault');
	pg_assert_same('not_png', pg_seo_fold_site_icon_fault('icon.gif'), 'a picture the site never links');
}

function test_settings_seo_fold_merchant_partly()
{
	// Each block is printed on its own (pg_product_merchant_jsonld_parts()).
	pg_assert_same('both', pg_seo_fold_merchant_told('TR', 0, 14), 'both told');
	pg_assert_same('shipping', pg_seo_fold_merchant_told('TR', 500, -1), 'shipping alone');
	pg_assert_same('returns', pg_seo_fold_merchant_told('TR', -1, 0), 'returns alone');
	pg_assert_same('', pg_seo_fold_merchant_told('', 500, 14), 'no country: nothing told');
	pg_assert_same('', pg_seo_fold_merchant_told('TR', -1, -1), 'neither filled');
	pg_assert_same('methods', pg_seo_fold_merchant_told('', -1, -1, true), 'no rate: the shipping methods, for their own countries');
	pg_assert_same('methods_returns', pg_seo_fold_merchant_told('TR', -1, 14, true), 'and the returns');
	pg_assert_same('shipping', pg_seo_fold_merchant_told('TR', 0, -1, true), 'a typed rate wins');
	pg_assert_same(lang('On') . ' · ' . lang('shipping told from the shipping methods'), pg_seo_fold_structured(true, 'methods')['line'], 'the row says where it comes from');

	pg_assert_same(lang('On') . ' · ' . lang('shipping told to Google Merchant'), pg_seo_fold_structured(true, 'shipping')['line'], 'shipping alone is told');
	pg_assert_same(lang('On') . ' · ' . lang('returns told to Google Merchant'), pg_seo_fold_structured(true, 'returns')['line'], 'returns alone are told');
	pg_assert_same(lang('On') . ' · ' . lang('shipping and returns told to Google Merchant'), pg_seo_fold_structured(true, 'both')['line'], 'both');
	pg_assert_same(lang('On'), pg_seo_fold_structured(true, '')['line'], 'none');
}

function test_settings_seo_fold_pane_source()
{
	$pane = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/seo.php');

	pg_assert_contains('$pg_settings_cards[] = pg_settings_fold($seo_rows);', $pane, 'the pane is one list of folded rows');
	pg_assert_same(1, substr_count($pane, '$pg_settings_cards[]'), 'no card outside the rows');

	foreach (array('pgset-seo', 'pgset-ai') as $card) {
		pg_assert_contains('<div id="' . $card . '" class="pg-set-card">', $pane, $card . ': its card id kept');
	}
}

// The pane needs the install's constants and a lot of prep.php's variables:
// it is drawn in a process of its own. '' when it cannot be.
function settings_seo_fold_test_drawn()
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return '';
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgseofold');

	if ($file === false) {
		return '';
	}

	file_put_contents($file, '<?php' . "\n"
		. "define('PG_TEST_RUNNER', true);\n"
		. "define('PATH', '/');\n"
		. "define('SOFTWARE_DIRECTORY', 'pinegrap');\n"
		. "define('OUTPUT_PATH', '/');\n"
		. "define('OUTPUT_SOFTWARE_DIRECTORY', 'pinegrap');\n"
		. "define('HOSTNAME_SETTING', 'example.com');\n"
		. "define('PG_SETTINGS_ENTRY', true);\n"
		. 'require ' . var_export(PG_FUNCTIONS_DIR . '/functions.php', true) . ";\n"
		. "require_once(PG_FUNCTIONS_DIR . '/includes/settings/fold.php');\n"
		. "\$title = '';\n"
		. "\$meta_description = 'What we sell';\n"
		. "\$additional_sitemap_content = '';\n"
		. "\$additional_robots_content = '';\n"
		. "\$max_image_preview_large = 0;\n"
		. "\$main_host_redirect = 0;\n"
		. "\$indexnow_key = 'abc';\n"
		. "\$seo_home_noindex = false;\n"
		. "\$output_site_icon_picker = '';\n"
		. "\$output_app_icon_picker = '';\n"
		. "\$app_icon = '';\n"
		. "\$output_share_image_pickers = '<div class=\"pg-f-md\">share</div>';\n"
		. "\$og_default_image = 'share.jpg';\n"
		. "\$output_structured_data_section = '<div class=\"col-12\">structured</div>';\n"
		. "\$output_structured_data_dependent = '';\n"
		. "\$strutured_data = 1;\n"
		. "\$merchant_shipping_rate = -1;\n"
		. "\$merchant_return_days = -1;\n"
		. "\$output_waf_ai_block = '';\n"
		. "\$ai_crawlers = pg_ai_crawler_settings_from_row(array('robots_ai_rules' => 1, 'robots_ai_training' => 0, 'llms_txt' => 1));\n"
		. "\$pg_settings_cards = array();\n"
		. "\$pg_settings_scripts = array();\n"
		. "include(PG_FUNCTIONS_DIR . '/includes/settings/seo.php');\n"
		. "echo json_encode(array('cards' => \$pg_settings_cards, 'scripts' => implode('', \$pg_settings_scripts)));\n");

	$out = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);
	$drawn = json_decode(implode("\n", $out), true);
	$cards = is_array($drawn) ? $drawn['cards'] : null;

	pg_assert_same(0, $code, 'drawn: ' . implode("\n", array_slice($out, 0, 8)));
	pg_assert_true(is_array($cards) && (count($cards) === 1), 'one list of rows');
	pg_assert_contains('initSeoCounters(', is_array($drawn) ? (string) $drawn['scripts'] : '', 'the counters\' script kept');

	return is_array($cards) ? (string) reset($cards) : '';
}

function test_settings_seo_fold_pane_drawn()
{
	$html = settings_seo_fold_test_drawn();

	if ($html === '') {
		return;
	}

	foreach (array('seo', 'social', 'structured', 'ai') as $key) {
		pg_assert_contains('id="pg-fold-' . $key . '"', $html, $key . ': a row');
		pg_assert_contains('<div id="pgset-' . $key . '" class="pg-set-card">', $html, $key . ': its card id kept inside the row');
	}

	pg_assert_false(strpos($html, 'id="pg-fold-site-icon"') !== false, 'a part with nothing to show has no row');
	pg_assert_true(strpos($html, 'id="pg-fold-seo"') < strpos($html, 'id="pg-fold-social"') && strpos($html, 'id="pg-fold-structured"') < strpos($html, 'id="pg-fold-ai"'), 'in order');

	// The missing title asks for attention, so Search engines arrives open.
	pg_assert_contains('aria-expanded="true" aria-controls="pg-fold-seo-body"', $html, 'Search engines arrives open');
	pg_assert_contains(h(lang('No web browser title yet')), $html, 'its line');
	pg_assert_contains('<span class="pg-pill pg-tone-amber">' . h(lang('Title missing')) . '</span>', $html, 'its pill');
	pg_assert_contains(h(lang('Default share image chosen')), $html, 'Social sharing without a share card switch');
	pg_assert_contains(h(lang('Training not allowed') . ' · ' . lang('llms.txt published')), $html, 'AI crawlers\' line');

	foreach (array('title', 'meta_description', 'additional_sitemap_content', 'additional_robots_content', 'max_image_preview_large', 'main_host_redirect', 'robots_ai_rules', 'robots_ai_training', 'llms_txt', 'additional_llms_content') as $name) {
		pg_assert_contains('name="' . $name . '"', $html, $name . ' still posted');
	}
}
