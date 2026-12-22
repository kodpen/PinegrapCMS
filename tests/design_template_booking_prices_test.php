<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the prices of the sample services the design templates give
 * their online booking: each is the figure of the site's base currency, and
 * the one the template's own price list shows where it lists the service.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The minor units the booking takes for a price list's figures.
function _test_booking_prices_minor($prices)
{
	$base = defined('BASE_CURRENCY_CODE') ? strtoupper((string) BASE_CURRENCY_CODE) : 'USD';

	return 100 * (isset($prices[$base]) ? $prices[$base] : $prices['USD']);
}

function _test_booking_prices_of($id)
{
	$tpl = _pg_tpl_include(PG_FUNCTIONS_DIR . '/includes/design_templates/' . $id . '.php');
	$prices = array();
	foreach ($tpl['booking']['services'] as $service) $prices[] = $service['price'];

	return $prices;
}

// A number written into the service would be read in whatever currency the
// site has: 40.00 dollars became 40 lira on a Turkish site.
function test_booking_prices_are_never_one_bare_number()
{
	$checked = 0;
	foreach (glob(PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-*.php') as $file) {
		$source = file_get_contents($file);
		if (strpos($source, "'booking' ") === false) continue;
		$checked++;
		pg_assert_same(0, preg_match("/'minutes' => [^,]+, 'price' => [1-9(]/", $source), basename($file) . ': a price per currency');
	}
	pg_assert_true($checked > 20, 'the templates with a booking are read');
}

function test_booking_prices_are_the_price_lists()
{
	$dir = PG_FUNCTIONS_DIR . '/includes/design_templates/';
	$lists = array(
		'pinegrap-brewery'    => function ($d) { return array($d['tours']['classic']['price'], $d['tours']['tasting']['price']); },
		'pinegrap-coworking'  => function ($d) { return array($d['spaces']['boardroom']['price'], $d['spaces']['huddle']['price'], $d['plans']['day']['price']); },
		'pinegrap-pharmacy'   => function ($d) { return array(array('USD' => 0), $d['checks']['blood_pressure']['price'], $d['services']['vaccinations']['from']); },
		'pinegrap-photo'      => function ($d) { return array($d['package_prices']['portrait'], $d['package_prices']['family']); },
		'pinegrap-veterinary' => function ($d) { return array($d['services']['wellness']['from'], $d['services']['vaccination']['from'], $d['services']['dental']['from']); },
	);
	foreach ($lists as $id => $read) {
		$parts = (function () use ($dir, $id) {
			include $dir . $id . '/parts.php';
			return get_defined_vars();
		})();
		$expected = array_map('_test_booking_prices_minor', $read($parts));
		$booked = _test_booking_prices_of($id);
		pg_assert_same($expected, array_slice($booked, 0, count($expected)), $id . ': the booking and the price list give one figure');
	}
}

// The clinic writes its prices as text, so the figures are compared by
// their digits, the dollar's and the lira's.
function test_booking_prices_of_the_clinic_follow_its_price_list()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-clinic.php');
	$tr = json_decode(file_get_contents(PG_FUNCTIONS_DIR . '/includes/local/tr/_.json'), true)
		+ json_decode(file_get_contents(PG_FUNCTIONS_DIR . '/includes/local/tr/0.json'), true);
	$tr = isset($tr['strings']) ? $tr['strings'] : $tr;
	foreach (array('family', 'children', 'heart') as $key) {
		pg_assert_same(1, preg_match("/'" . $key . "' => array\('icon'.*?'duration' => lang\('(\d+) minutes'\), 'price' => lang\('(\\$\d+)'\)/s", $source, $list), $key . ': in the price list');
		pg_assert_same(1, preg_match("/'" . $key . "' +=> array\('USD' => (\d+), 'TRY' => (\d+)\)/", $source, $price), $key . ': a price for the booking');
		pg_assert_same((int) substr($list[2], 1), (int) $price[1], $key . ': the dollar price');
		pg_assert_same((int) preg_replace('/\D/', '', $tr[$list[2]]), (int) $price[2], $key . ': the lira price');
		pg_assert_contains("\$services['" . $key . "']['title'], 'minutes' => " . $list[1] . ',', $source, $key . ': the length of the list');
	}
}
