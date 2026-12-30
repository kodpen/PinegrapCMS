<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The country the installer's first step asks (includes/fn/install_country.php,
 * includes/install/language.php): the names in the chosen language and its
 * order, the line that says what a site starts with (read from the regions,
 * so a new region file is right by itself), the refusal of a country that is
 * not in the list, the field's markup, the Summary's rows, and the same line
 * and the suggestion as the script makes them (assets/js/pg_install.js).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/core.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/software_languages.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/lang_files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/install_country.php');
require_once(PG_FUNCTIONS_DIR . '/includes/install/frame.php');
require_once(PG_FUNCTIONS_DIR . '/includes/install/language.php');
require_once(PG_FUNCTIONS_DIR . '/includes/install/summary.php');

function install_country_field_test_page($posted = '', $header = '')
{
	return pg_install_country_page(array('en' => 'English', 'tr' => 'Türkçe', 'de' => 'Deutsch'), 'de', $header, $posted);
}

// A region as a file gives it, cut to what the line reads.
function install_country_field_test_region($zones, $methods)
{
	return array(
		'country' => 'XX',
		'states' => array(array('country' => 'XX', 'code' => 'A', 'name' => 'Aland'), array('country' => 'XX', 'code' => 'B', 'name' => 'Bland')),
		'tax_zones' => $zones,
		'zones' => array('home' => array('countries' => array('XX')), 'abroad' => array('countries' => array('YY'))),
		'shipping_methods' => $methods,
	);
}

function test_install_country_field_names_in_every_language()
{
	foreach (array('en', 'tr', 'de', 'es', 'fr') as $language) {
		$names = pg_install_country_names($language);

		pg_assert_same(243, count($names), $language . ': every country');
		pg_assert_same(array(), array_filter($names, function ($name) { return trim($name) === ''; }), $language . ': each with a name');
	}

	$german = pg_install_country_names('de');

	pg_assert_same('Schweiz', $german['CH'], 'in the language asked, not the screen\'s');
	pg_assert_same('Türkei', $german['TR']);
}

// With intl and without it, an accent does not send a name after Z.
function test_install_country_field_order_is_the_languages()
{
	$places = function ($language, $collate) {
		return array_keys(pg_install_country_order(pg_install_country_names($language), $language, $collate));
	};

	foreach (class_exists('Collator') ? array(true, false) : array(false) as $collate) {
		$how = $collate ? ' with intl' : ' without intl';
		$german = array_flip($places('de', $collate));
		pg_assert_true($german['AF'] < $german['EG'] && $german['EG'] < $german['AL'], 'Ägypten stands between Afghanistan and Albanien' . $how);
		pg_assert_true($german['OM'] < $german['AT'] && $german['AT'] < $german['PK'], 'Österreich between Oman and Pakistan' . $how);

		$turkish = array_flip($places('tr', $collate));
		pg_assert_true($turkish['CK'] < $turkish['TD'] && $turkish['CN'] < $turkish['DK'], 'Ç after C and before D' . $how);
		pg_assert_true($turkish['HN'] < $turkish['IQ'] && $turkish['IQ'] < $turkish['IR'], 'Irak before İran' . $how);
		pg_assert_true($turkish['SD'] < $turkish['CL'] && $turkish['CL'] < $turkish['TJ'], 'Şili after S and before T' . $how);
	}
}

function test_install_country_field_tax_is_the_countrys_own()
{
	$zone = function ($rate, $countries, $states) {
		return array('tax_rate' => $rate, 'countries' => $countries, 'states' => $states);
	};
	$tax = function ($zones) {
		return pg_install_country_tax(install_country_field_test_region($zones, array()));
	};

	pg_assert_same(null, $tax(array()), 'no zone');
	pg_assert_same(null, $tax(array($zone('5.000', array('YY'), array()))), 'a zone of another country');
	pg_assert_same(null, $tax(array($zone('0.000', array('XX'), array()))), 'a zone without a rate');
	pg_assert_same(array('rate' => '19.000', 'where' => 'country', 'state' => ''), $tax(array($zone('19.000', array('XX'), array()))), 'the whole country');
	pg_assert_same(array('rate' => '19.000', 'where' => 'country', 'state' => ''), $tax(array($zone('19.000', array('XX'), array('XX' => array('B', 'A'))))), 'every state is the whole country');
	pg_assert_same(array('rate' => '8.250', 'where' => 'state', 'state' => 'Bland'), $tax(array($zone('8.250', array('XX'), array('XX' => array('B'))))), 'one state is named');

	// Several states, not all of them: the tax is there and must not be said to come later.
	$region = install_country_field_test_region(array($zone('21.000', array('XX'), array('XX' => array('A', 'B')))), array());
	$region['states'][] = array('country' => 'XX', 'code' => 'C', 'name' => 'Cland');
	pg_assert_same(array('rate' => '21.000', 'where' => 'most', 'state' => ''), pg_install_country_tax($region));
	$region['states'][] = array('country' => 'XX', 'code' => 'D', 'name' => 'Dland');
	pg_assert_same(array('rate' => '21.000', 'where' => 'part', 'state' => ''), pg_install_country_tax($region));
}

function test_install_country_field_shipping_counts_methods_that_serve_it()
{
	$count = function ($methods) {
		return pg_install_country_shipping(install_country_field_test_region(array(), $methods));
	};

	pg_assert_same(0, $count(array()));
	pg_assert_same(0, $count(array(array('zones' => array('abroad')))), 'a method for other countries');
	pg_assert_same(1, $count(array(array('zones' => array('abroad', 'home')), array('zones' => array('abroad')))));
	pg_assert_same(2, $count(array(array('zones' => array('home')), array('zones' => array('home')))));
}

// What is there is named, what is not is said to come later.
function test_install_country_field_sentence()
{
	$tax = array('rate' => '19.000', 'where' => 'country', 'state' => '');
	$later = array(
		lang('Taxes and shipping are set up after installation.'),
		lang('Taxes are set up after installation.'),
		lang('Shipping is set up after installation.'),
	);
	$said = function ($sentence) use ($later) {
		return array_values(array_filter($later, function ($line) use ($sentence) { return strpos($sentence, $line) !== false; }));
	};

	pg_assert_same(array($later[0]), $said(pg_install_country_sentence(null, 0)));
	pg_assert_same(array($later[1]), $said(pg_install_country_sentence(null, 1)));
	pg_assert_same(array($later[2]), $said(pg_install_country_sentence($tax, 0)));
	pg_assert_same(array(), $said(pg_install_country_sentence($tax, 1)));
	pg_assert_contains(pg_install_country_rate('19.000'), pg_install_country_sentence($tax, 1));
	pg_assert_contains(lang('sample shipping methods'), pg_install_country_sentence($tax, 3));
	pg_assert_contains(pg_install_country_rate('19.000') . ' GST', pg_install_country_sentence($tax, 1, 'AU'));
	pg_assert_true(strpos(pg_install_country_sentence($tax, 1, 'AU'), lang('VAT')) === false, 'GST is not called VAT');
	pg_assert_same(pg_install_country_sentence($tax, 1), pg_install_country_sentence($tax, 1, 'DE'));
	pg_assert_contains('GST', pg_install_country_sentence(array('where' => 'part') + $tax, 1, 'IN'));
	pg_assert_contains('Bland', pg_install_country_sentence(array('rate' => '8.250', 'where' => 'state', 'state' => 'Bland'), 1));
}

// Every region file, one that lands later too, is what its country's line reads.
function test_install_country_field_line_follows_the_region_files()
{
	$starts = pg_install_country_starts();

	pg_assert_same(243, count($starts['countries']));

	foreach (glob(PG_FUNCTIONS_DIR . '/includes/install/regions/*.php') as $file) {
		$region = pg_install_region_data(basename($file, '.php'));
		$row = $starts['countries'][$region['country']];

		$word = isset($region['config']['erp_tax_name']) ? $region['config']['erp_tax_name'] : '';

		pg_assert_same(pg_install_country_sentence(pg_install_country_tax($region), pg_install_country_shipping($region), $region['country'], $word), $starts['sentences'][$row[2]], basename($file) . ': its tax and shipping');

		if ($region['tax_zones']) {
			pg_assert_true(pg_install_country_tax($region) !== null, basename($file) . ': a tax the file holds is named');
		}

		pg_assert_same($region['currencies'][0]['code'], $row[0], basename($file) . ': its currency');
		pg_assert_same(pg_timezone_canonical($region['config']['timezone']), $row[1], basename($file) . ': its time zone');
	}

	pg_assert_same(array('NOK', 'Europe/Oslo', 0), $starts['countries']['NO'], 'a country without a file: no tax, no shipping');
}

// The line names the time zone the installation writes: the browser's when
// this PHP takes it, else the country's.
function test_install_country_field_line_names_the_written_time_zone()
{
	$starts = pg_install_country_starts();
	$places = pg_install_timezone_places('en');

	foreach (array('', 'Europe/Istanbul', 'Europe/Kiev', 'Asia/Calcutta', 'CEST', '+03:00', 'UTC', 'Nowhere/Land') as $asked) {
		$region = pg_install_region_for_country('CH', $asked);
		$written = pg_install_timezone_name($region['config']['timezone'], 'en');

		pg_assert_contains($written, pg_install_country_line($starts, $places, 'CH', $asked), 'asked for ' . var_export($asked, true));
	}

	pg_assert_same('', pg_install_country_line($starts, $places, 'ZZ'));
	pg_assert_same('Some Land', pg_install_timezone_name('Nowhere/Some_Land', 'en'), 'a name intl does not know, which newer PHP versions throw for');
	pg_assert_same('localtime', pg_install_timezone_name('localtime', 'en'));
	pg_assert_same('Buenos Aires', pg_install_timezone_place('America/Argentina/Buenos_Aires'));
	pg_assert_same('UTC', pg_install_timezone_place('UTC'));
	pg_assert_same('Etc/GMT+3', pg_install_timezone_place('Etc/GMT+3'));
}

function test_install_country_field_refusal()
{
	$refused = lang('Please choose a country from the list.');

	foreach (array('', 'ZZ', 'AN', 'Germany', array('DE')) as $posted) {
		pg_assert_same($refused, pg_install_country_refusal($posted, true), 'refused: ' . json_encode($posted));
		pg_assert_same('', pg_install_country_refusal($posted, false), 'a backup and the classic sample site are not asked');
	}

	pg_assert_same('', pg_install_country_refusal('DE', true));
	pg_assert_same('', pg_install_country_refusal(null, true), 'a request without the field takes the language\'s country');
}

function test_install_country_field_page_keeps_the_choice()
{
	$page = install_country_field_test_page();
	pg_assert_same(array('DE', false), array($page['country'], $page['chosen']), 'suggested from the language');

	$page = install_country_field_test_page('', 'de-AT,de;q=0.9');
	pg_assert_same(array('AT', false), array($page['country'], $page['chosen']), 'or from the browser');

	$page = install_country_field_test_page('CH');
	pg_assert_same(array('CH', true), array($page['country'], $page['chosen']), 'a form that comes back keeps it');

	$page = install_country_field_test_page('ZZ');
	pg_assert_same(array('DE', false), array($page['country'], $page['chosen']), 'one not in the list gives the suggested one');
}

function test_install_country_field_markup()
{
	$page = install_country_field_test_page('CH');
	$field = pg_install_ui_country_field($page, true);

	pg_assert_contains('<label class="pg-field-label" for="install_country">' . h(lang('Country')) . '</label>', $field, 'a label');
	pg_assert_contains('aria-describedby="install_country_help install_country_error"', $field, 'its line and its fault belong to it');
	pg_assert_contains('<option value="CH" selected>Schweiz</option>', $field);
	pg_assert_same(1, substr_count($field, ' selected>'));
	pg_assert_same(243, substr_count($field, '<option '));
	pg_assert_contains(h(pg_install_country_line($page, $page['places'], 'CH')), $field, 'the line without a script');
	pg_assert_contains('<noscript>Schweiz: </noscript>', $field, 'which cannot follow the select, so it says whose it is');
	pg_assert_contains('<input type="hidden" name="install_timezone"', $field);
	pg_assert_contains('id="install_country_error" hidden></div>', $field, 'no fault');
	pg_assert_true(strpos($field, 'aria-invalid') === false);

	$refused = pg_install_ui_country_field($page, true, 'No <country>');

	pg_assert_contains('aria-invalid="true"', $refused);
	pg_assert_contains('id="install_country_error">No &lt;country&gt;</div>', $refused);
	pg_assert_contains('class="pg-install-field d-none" id="pg_country_row"', pg_install_ui_country_field($page, false), 'a backup is not asked');
}

function test_install_country_field_summary_rows()
{
	$summary = pg_install_ui_summary_step('', '');

	foreach (array('country', 'currency', 'timezone') as $row) {
		pg_assert_contains('class="pg-value-row d-none" id="pg_review_' . $row . '_row"', $summary, $row . ' is shown by the script for a new site alone');
	}

	pg_assert_contains(h(lang('Change') . ': ' . lang('Country')), $summary);
	pg_assert_true(strpos($summary, h(lang('Change') . ': ' . lang('Currency'))) === false, 'the currency follows the country');
	pg_assert_true(strpos($summary, 'data-step="0"') === false);
}

function test_install_country_field_result_names_what_was_written()
{
	pg_assert_same('Deutsch · Schweiz', pg_install_words_region_detail('de', 'CH'));
	pg_assert_same('Deutsch · Schweiz · Schweizer Franken · ' . pg_install_timezone_name('Europe/Zurich', 'de'), pg_install_words_region_detail('de', 'CH', 'CEST'), 'an unknown time zone is the country\'s');
}

function test_install_country_field_posted_values_reach_the_region()
{
	$php = (string) file_get_contents(PG_FUNCTIONS_DIR . '/install/index.php');

	pg_assert_contains('pg_install_region_write($install_new_site_language, $install_country, $install_timezone)', $php);
	pg_assert_contains('pg_install_words_region_detail($install_new_site_language, $install_country, $install_timezone)', $php);
	pg_assert_contains("pg_install_country_refusal(isset(\$_POST['install_country']) ? \$_POST['install_country'] : null, \$install_baseline)", $php);
	pg_assert_contains("\$_POST['design_template'] = \$_REQUEST['design_template'] = 'later';", $php, 'without a script the country is not lost to the classic sample site');
}

// The script's line and suggestion, run in Node.
function test_install_country_field_script()
{
	$out = array();
	$code = 1;

	if (function_exists('exec')) {
		@exec('node --version 2>&1', $out, $code);
	}

	$file = ($code === 0) ? @tempnam(sys_get_temp_dir(), 'pgcountry') : false;

	if ($file === false) {
		return;
	}

	$starts = pg_install_country_starts();
	$places = pg_install_timezone_places('en');
	$data = $starts + array('places' => $places, 'suggested' => array('de' => 'DE', 'tr' => 'TR'));
	$script = 'var win = {}; var doc = { readyState: "loading", addEventListener: function () {} };'
		. 'new Function("window", "document", ' . json_encode((string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_install.js')) . ')(win, doc);'
		. 'var d = ' . json_encode($data) . '; var I = win.PGInstall;'
		. 'process.stdout.write(JSON.stringify([I.countryLine(d, "CH", "Europe/Istanbul").sentence, I.countryLine(d, "TR", "CEST").sentence, I.countryLine(d, "US", "constructor").sentence, I.countryLine(d, "ZZ", ""),'
		. 'I.countryFor(d, "tr", "DE", false), I.countryFor(d, "tr", "CH", true), I.countryFor(d, "xx", "DE", false)]));';
	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);

	pg_assert_same(array(
		pg_install_country_line($starts, $places, 'CH', 'Europe/Istanbul'),
		pg_install_country_line($starts, $places, 'TR', 'CEST'),
		pg_install_country_line($starts, $places, 'US', 'constructor'),
		null,
		'TR',
		'CH',
		'DE',
	), json_decode(implode("\n", $out), true), 'as the server says it: ' . implode("\n", $out));
}

// The line is one sentence made of pieces: a piece a language lacks is
// English inside it ("fuseau horaire Toronto et the GST or HST …").
function test_install_country_field_line_is_whole_in_every_language()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/install_country.php');
	preg_match_all("/lang\\((?:array\\('string' => )?'([^']+)'/", $source, $found);
	pg_assert_true(in_array('the GST or HST of each province', $found[1], true), 'the pieces are found');

	foreach (array('tr', 'de', 'es', 'fr') as $language) {
		$words = array();
		foreach (glob(PG_FUNCTIONS_DIR . '/includes/local/' . $language . '/*.json') as $file) {
			$words += json_decode(file_get_contents($file), true);
		}
		pg_assert_same(array(), array_values(array_diff(array_unique($found[1]), array_keys($words))), $language . ' has every piece');
	}
}
