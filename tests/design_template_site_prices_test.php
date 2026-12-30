<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The sample prices of the design templates are written in the site's base
 * currency, not in the one a translation happened to name: the figure of
 * each currency stands in the template's data and
 * includes/fn/design_template_prices.php writes it.
 *
 * Run: php tools/test.php design_template_site_prices
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/php_run.php');

// The templates whose price lists were translated texts once.
function _test_site_prices_templates()
{
	return array('clinic', 'salon', 'cafe', 'law', 'realestate', 'portfolio', 'appstudio', 'courses');
}

// A price inside a lang() text follows the language: a Turkish site selling
// in dollars read lira, a euro site in German read dollars. The salon's
// shop.php is left out: what stands there is the editor's sample of a value
// its widget draws.
function test_design_template_site_prices_stand_in_no_translated_text()
{
	$root = PG_FUNCTIONS_DIR . '/includes/design_templates/';
	$found = array();

	$files = array();
	foreach (_test_site_prices_templates() as $name) {
		$files = array_merge($files, array($root . 'pinegrap-' . $name . '.php'), glob($root . 'pinegrap-' . $name . '/*.php'));
	}

	foreach ($files as $file) {
		if (substr($file, -23) === 'pinegrap-salon/shop.php') {
			continue;
		}

		foreach (token_get_all((string) file_get_contents($file)) as $token) {
			if (is_array($token) && ($token[0] === T_CONSTANT_ENCAPSED_STRING) && preg_match('/[$€£₺]\s?\d/u', $token[1])) {
				$found[] = basename(dirname($file)) . '/' . basename($file) . ':' . $token[2] . ' ' . $token[1];
			}
		}
	}

	pg_assert_same(array(), $found);
}

// The functions and the templates in a fresh PHP: the currency and the
// language are the site's constants. $script fills $out.
function _test_site_prices_run($language, $code, $symbol, $script)
{
	$head = '';
	foreach (array('SOFTWARE_LANGUAGE' => $language, 'DATE_FORMAT' => 'day_month', 'BASE_CURRENCY_CODE' => $code, 'BASE_CURRENCY_SYMBOL' => $symbol) as $name => $value) {
		$head .= 'define(' . var_export($name, true) . ', ' . var_export($value, true) . ");\n";
	}

	$answer = pg_test_php_run("define('PG_FUNCTIONS_DIR', \$pg_dir);\n" . $head . "require \$pg_dir . '/functions.php';\npg_widget_load('template');\n" . $script . "\necho json_encode(\$out);");

	// The blanks of a price do not break; a plain one reads better here.
	array_walk_recursive($answer, function (&$text) {
		if (is_string($text)) $text = str_replace(array("\u{00A0}", "\u{202F}"), ' ', $text);
	});

	return $answer;
}

function test_design_template_price_is_written_in_the_currency_of_the_site()
{
	$script = '$whole = array("USD" => 1400, "EUR" => 1300, "GBP" => 1100, "TRY" => 50000);
		$menu = array("USD" => 11.00, "EUR" => 10.20, "GBP" => 8.90, "TRY" => 420);
		$out = array(pg_design_template_price($whole), pg_design_template_price_text($whole), pg_design_template_price_text($menu), pg_design_template_price_from($whole));';

	foreach (array(
		array('en', 'USD', '$', array(1400, '$1,400', '$11.00', 'From $1,400')),
		array('en', 'usd', '$', array(1400, '$1,400', '$11.00', 'From $1,400')),
		array('en', 'GBP', '&pound;', array(1100, '£1,100', '£8.90', 'From £1,100')),
		array('tr', 'TRY', '&#8378;', array(50000, '₺50.000', '₺420', "₺50.000'den itibaren")),
		array('tr', 'USD', '$', array(1400, '$1.400', '$11,00', "$1.400'den itibaren")),
		array('de', 'EUR', '&euro;', array(1300, '1.300 €', '10,20 €', 'Ab 1.300 €')),
		array('fr', 'EUR', '&euro;', array(1300, '1 300 €', '10,20 €', 'Dès 1 300 €')),
		array('es', 'EUR', '&euro;', array(1300, '1.300 €', '10,20 €', 'Desde 1.300 €')),
		// No amount of its own: the dollar's, not converted.
		array('ja', 'JPY', '&yen;', array(1400, '¥1,400', '¥11', 'From ¥1,400')),
		array('ar', 'KWD', 'KWD', array(1400, '1,400 KWD', '11.000 KWD', 'From 1,400 KWD')),
	) as $case) {
		pg_assert_same($case[3], _test_site_prices_run($case[0], $case[1], $case[2], $script), $case[0] . ' ' . $case[1]);
	}
}

// The visits and the treatments booked online cost what the price list says,
// in minor units, whatever the currency.
function test_design_template_site_prices_are_the_ones_booked()
{
	$script = '$out = array();
		foreach (array("clinic", "salon") as $name) {
			$tpl = _pg_tpl_include($pg_dir . "/includes/design_templates/pinegrap-" . $name . ".php");
			foreach ($tpl["booking"]["services"] as $service) $out[$name][] = $service["price"];
		}';

	pg_assert_same(array('clinic' => array(8000, 9000, 14000), 'salon' => array(4500, 9000, 3500)), _test_site_prices_run('en', 'USD', '$', $script), 'dollars');
	pg_assert_same(array('clinic' => array(250000, 280000, 440000), 'salon' => array(140000, 290000, 110000)), _test_site_prices_run('tr', 'TRY', '&#8378;', $script), 'lira');
	pg_assert_same(array('clinic' => array(8000, 9000, 14000), 'salon' => array(4500, 9000, 3500)), _test_site_prices_run('tr', 'USD', '$', $script), 'dollars in Turkish');
}

// The realty lists sort on the number and show the words: one amount, and
// a rent says it is by the month.
function test_design_template_site_prices_of_the_realty_listings()
{
	$script = 'include $pg_dir . "/includes/design_templates/pinegrap-realestate/parts.php";
		$out = array();
		foreach ($listings as $listing) $out[] = array($listing["deal"], $listing["price"], $listing["price_label"]);';

	$rows = _test_site_prices_run('en', 'EUR', '&euro;', $script);
	pg_assert_same(6, count($rows), 'the sample listings');

	foreach ($rows as $row) {
		pg_assert_same((string) $row[1], preg_replace('/\D/', '', $row[2]), $row[2]);
		pg_assert_same($row[0] === 'rent', strpos($row[2], 'a month') !== false, $row[2]);
	}
}

// Every list of amounts holds the four currencies: a missing one would show
// the dollar's figure beside its neighbours' own.
function test_design_template_site_prices_hold_four_currencies()
{
	$root = PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-';

	foreach (_test_site_prices_templates() as $name) {
		$lists = 0;

		foreach (array_merge(array($root . $name . '.php'), glob($root . $name . '/*.php')) as $file) {
			preg_match_all("/array\('USD' => [^()]*\)/", (string) file_get_contents($file), $found);

			foreach ($found[0] as $list) {
				$lists++;
				pg_assert_same(1, preg_match("/^array\('USD' => [\d.]+, 'EUR' => [\d.]+, 'GBP' => [\d.]+, 'TRY' => \d+\)$/", $list), $name . ': ' . $list);
			}
		}

		pg_assert_true($lists > 1, $name . ': its amounts are read');
	}
}
