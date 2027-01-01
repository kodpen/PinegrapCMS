<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the shop's country (includes/fn/shop_country.php): an empty
 * Merchant Country takes the organization's in the shipping and return
 * markup, the law the returns are under, the line that names another country
 * of the Countries list, and where the lines are drawn.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

function shop_country_test_site($over)
{
	$site = array_merge(array('organization' => '', 'merchant' => '', 'language' => 'en', 'page' => ''), $over);
	$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/shop_country_run.php') . ' ' . escapeshellarg(json_encode($site)) . ' 2>&1');
	$result = json_decode($output, true);
	pg_assert_true(is_array($result), 'the shop answers: ' . substr($output, 0, 300));

	return $result;
}

function shop_country_test_source($relative)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $relative);
}

// With the box empty the site told neither shipping nor returns, though
// General named the country.
function test_shop_country_empty_merchant_country_takes_the_organization()
{
	$shop = shop_country_test_site(array('organization' => 'Germany'));

	pg_assert_same('DE', $shop['merchant'], 'the organization\'s');
	pg_assert_true($shop['configured'], 'the markup is told');
	pg_assert_same(array('DE', 'DE'), array($shop['shipping'], $shop['returns']), 'in both blocks');
	pg_assert_same(0, $shop['digital'], 'never on a product that does not ship');
}

function test_shop_country_typed_merchant_country_wins()
{
	$shop = shop_country_test_site(array('organization' => 'TR', 'merchant' => 'DE'));

	pg_assert_same(array('DE', 'DE', 'DE'), array($shop['merchant'], $shop['shipping'], $shop['returns']), 'what was typed is told');
	pg_assert_same('TR', $shop['legal'], 'the law is the organization\'s');
}

function test_shop_country_law_in_every_case()
{
	$cases = array(
		array('TR', '', 'TR', 'TR'),
		array('Türkiye', 'DE', 'TR', 'DE'),
		array('', 'DE', 'DE', 'DE'),
		array('', '', '', ''),
		array('Narnia', 'DE', 'DE', 'DE'),
		array('Narnia', '', '', ''),
	);

	foreach ($cases as $case) {
		$shop = shop_country_test_site(array('organization' => $case[0], 'merchant' => $case[1]));
		pg_assert_same($case[2], $shop['legal'], 'the law: "' . $case[0] . '", "' . $case[1] . '"');
		pg_assert_same($case[3], $shop['merchant'], 'told: "' . $case[0] . '", "' . $case[1] . '"');
		pg_assert_same($case[3] !== '', $shop['configured'], 'nothing told without a country');
	}
}

// A name typed in a Turkish panel is the same country on a German page.
function test_shop_country_name_in_the_panels_language_on_another_page()
{
	$shop = shop_country_test_site(array('organization' => 'Almanya', 'language' => 'tr', 'page' => 'de'));

	pg_assert_same(array('DE', 'DE'), array($shop['merchant'], $shop['legal']), 'Almanya is DE');
}

function test_shop_country_differs_line()
{
	foreach (array(array('', 'US'), array('TR', ''), array('TR', 'TR'), array('Turkey', 'TR'), array('Türkiye', 'TR')) as $same) {
		pg_assert_same('', pg_shop_country_differs_html($same[0], $same[1], 'Turkey'), 'no line: "' . $same[0] . '", "' . $same[1] . '"');
	}

	pg_assert_same('', pg_shop_country_differs_html('Germany', 'ALM', 'Germany'), 'a code of the shop\'s own is read by its name');

	$line = pg_shop_country_differs_html('<b>Germany', 'US', 'United States');
	pg_assert_contains('&lt;b&gt;Germany', $line, 'the value as typed, escaped');
	pg_assert_contains(h(lang('United States')), $line, 'the list\'s default');
	pg_assert_contains('/view_countries.php">' . h(lang('Countries list')) . '</a>', $line, 'and a link to the list');
}

function test_shop_country_merchant_help()
{
	$known = pg_merchant_country_help('Germany');
	pg_assert_contains(': DE.', $known, 'the country an empty box takes');
	pg_assert_contains('href="#settings/general/organization_country"', $known, 'and leads to it');
	pg_assert_same(pg_merchant_country_help(''), pg_merchant_country_help('Narnia'), 'an unknown country is none');
	pg_assert_false(pg_merchant_country_help('') === $known, 'nothing is told then');
}

function test_shop_country_lines_are_drawn()
{
	$prep = shop_country_test_source('includes/settings/prep.php');
	pg_assert_contains('placeholder="\' . h(pg_shop_country_code($organization_country)) . \'" aria-describedby="merchant_country_help"', $prep, 'the organization\'s as the placeholder');
	pg_assert_contains('id="merchant_country_help">\' . pg_merchant_country_help($organization_country)', $prep, 'with its line');
	$line = (int) strpos($prep, "lang('Google is told this rate and time; the checkout charges by the shipping methods. Keep the two alike.')");
	$without = (int) strpos($prep, "lang('No rate is typed: Google is told the cost and the days of the shipping methods");
	$link = (int) strpos($prep, "OUTPUT_SOFTWARE_DIRECTORY . '/view_shipping_methods.php'", $line);
	pg_assert_true(($line > 0) && ($without > $line) && ($link > $without), 'the shipping promise names the shipping methods, with a typed rate and without');
	pg_assert_contains('pg_seo_fold_merchant_told(pg_merchant_country(', shop_country_test_source('includes/settings/seo.php'), 'the row says what is told');

	$general = shop_country_test_source('includes/settings/general.php');
	pg_assert_contains('id="organization_country_differs">\' . $general_country_differs', $general, 'General names the difference');
	pg_assert_contains('<a href="#settings/maintenance/development_mode">', $general, 'Verbose database errors names Development mode');
	pg_assert_contains('<a href="#settings/general/debug">', pg_maintenance_settings_development(false, false), 'and Development mode names it');
}
