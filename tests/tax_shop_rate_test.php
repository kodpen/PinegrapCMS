<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the shop's own tax rate with no buyer known
 * (includes/fn/tax_shop_rate.php): whole shops, each in a process of its own
 * (helpers/tax_shop_rate_run.php), whose marketplace price and cart have to
 * hold the tax their checkout charges a buyer in the shop's own country.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/marketplace_pricing_settings.php');

/**
 * What a shop's readers answer for its products.
 *
 * @param array $shop
 * @return array
 */
function tax_shop_rate_test_run($shop)
{
	$shop += array('tax' => true, 'by_country' => false, 'zone' => false, 'states' => array(), 'currency' => 'EUR', 'products' => array(
		'standard' => array(),
		'reduced'  => array('tax_class' => 'reduced'),
		'zero'     => array('tax_class' => 'zero'),
		'own'      => array('tax_rate' => '10.000'),
		'untaxed'  => array('taxable' => 0),
	));

	$command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/tax_shop_rate_run.php') . ' ' . escapeshellarg(json_encode($shop)) . ' 2>&1';
	$output = (string) shell_exec($command);
	$result = json_decode($output, true);

	pg_assert_true(is_array($result), 'the shop answers: ' . substr($output, 0, 400));

	return is_array($result) ? $result : array('products' => array(), 'key' => null, 'store_zone' => null);
}

// Checkout, cart and marketplace on the same price, and the declared rate.
function tax_shop_rate_test_expect($shop, $expected, $title)
{
	$result = tax_shop_rate_test_run($shop);

	foreach ($expected as $name => $figures) {
		$row = $result['products'][$name] ?? array('checkout' => null, 'cart' => null, 'marketplace' => null, 'vat_rate' => null);

		pg_assert_same($figures[0], $row['checkout'], $title . ', ' . $name . ': the checkout');
		pg_assert_same($figures[0], $row['cart'], $title . ', ' . $name . ': the cart before an address');
		pg_assert_same($figures[0], $row['marketplace'], $title . ', ' . $name . ': the marketplace');
		pg_assert_same((float) $figures[1], ($row['vat_rate'] === null) ? null : (float) $row['vat_rate'], $title . ', ' . $name . ': the rate declared');
	}

	return $result;
}

// The figures follow the list's rate of the day the test runs.
function tax_shop_rate_test_gross($rate)
{
	return 10000 + (int) round(100 * $rate);
}

function test_tax_shop_rate_german_shop_without_a_zone()
{
	$standard = pg_eu_vat_rate('DE', 'standard', date('Y-m-d'));
	$reduced = pg_eu_vat_rate('DE', 'reduced', date('Y-m-d'));

	$result = tax_shop_rate_test_expect(array('country' => 'DE', 'by_country' => true), array(
		'standard' => array(tax_shop_rate_test_gross($standard), $standard),
		'reduced'  => array(tax_shop_rate_test_gross($reduced), $reduced),
		'zero'     => array(10000, 0),
		'own'      => array(11000, 10),
		'untaxed'  => array(10000, 0),
	), 'Germany, no zone');

	pg_assert_same(number_format($standard, 3, '.', '') . '/' . number_format($reduced, 3, '.', ''), $result['key'], 'the listings are sent again when either rate moves');
	pg_assert_false($result['store_zone'], 'the counter sale stays on the store\'s zone');
}

// Tax off: the stored price is final and holds the VAT, taken out at the
// product's own rate, else the shop's.
function test_tax_shop_rate_tax_switched_off()
{
	$result = tax_shop_rate_test_run(array('country' => 'DE', 'by_country' => true, 'tax' => false));
	$rows = $result['products'];

	pg_assert_same('', $result['key'], 'no tax in the price');
	pg_assert_same(10000, $rows['standard']['marketplace'] ?? null, 'the stored price');
	pg_assert_same(pg_eu_vat_rate('DE', 'standard', date('Y-m-d')), (float) ($rows['standard']['tax_off_rate'] ?? 0), 'standard');
	pg_assert_same(pg_eu_vat_rate('DE', 'reduced', date('Y-m-d')), (float) ($rows['reduced']['tax_off_rate'] ?? 0), 'reduced');
	pg_assert_same(10.0, (float) ($rows['own']['tax_off_rate'] ?? 0), 'its own rate');
	pg_assert_same(10, $rows['standard']['n11'] ?? null, 'n11 declares the nearest of its rates below 19');
	pg_assert_same(10, $rows['standard']['trendyol'] ?? null, 'Trendyol too');
	pg_assert_same(1, $rows['reduced']['n11'] ?? null, 'n11, reduced');
	pg_assert_same(1, $rows['reduced']['trendyol'] ?? null, 'Trendyol, reduced');
}

// A shop with a zone, and one the list does not reach, keep every figure and
// the key their prices were last sent with, so nothing is sent again.
function test_tax_shop_rate_other_shops_stay()
{
	$with_zone = array('standard' => array(12000, 20), 'reduced' => array(12000, 20), 'zero' => array(12000, 20), 'own' => array(11000, 10), 'untaxed' => array(10000, 0));
	$none = array('standard' => array(10000, 0), 'reduced' => array(10000, 0), 'own' => array(10000, 0), 'untaxed' => array(10000, 0));

	$turkey = tax_shop_rate_test_expect(array('country' => 'TR', 'zone' => '20.000', 'currency' => 'TRY'), $with_zone, 'Türkiye with a zone');
	pg_assert_same('20.000', $turkey['key'], 'Türkiye: the key as before');
	pg_assert_same('20.000', $turkey['store_zone'], 'Türkiye: the store\'s zone');

	$german = tax_shop_rate_test_expect(array('country' => 'DE', 'zone' => '20.000', 'by_country' => true), $with_zone, 'Germany with a zone, the switch on');
	pg_assert_same('20.000', $german['key'], 'a zone comes before the list');

	$states = array('country' => 'US', 'states' => array('CA' => '7.250', 'NY' => '4.000'), 'currency' => 'USD');
	pg_assert_same('none', tax_shop_rate_test_expect($states, $none, 'the United States by state')['key'], 'the United States: the key as before');
	pg_assert_same('none', tax_shop_rate_test_expect(array('by_country' => true) + $states, $none, 'the United States, the switch on')['key'], 'the switch changes nothing outside the list');

	pg_assert_same('none', tax_shop_rate_test_expect(array('country' => 'DE'), $none, 'Germany, no zone, the switch off')['key'], 'the switch off: the key as before');
}

// Zones drawn by state: the rate of the shop's own state, as a buyer there
// pays it, never the oldest zone's ('zone', what no state answers).
function test_tax_shop_rate_of_the_shops_own_state()
{
	$shop = array('country' => 'US', 'zone' => '20.000', 'states' => array('TX' => '20.000', 'NY' => '8.875', 'OR' => false), 'currency' => 'USD');
	$figures = function ($gross, $rate) {
		return array('standard' => array($gross, $rate), 'own' => array(($rate > 0) ? 11000 : 10000, ($rate > 0) ? 10 : 0), 'untaxed' => array(10000, 0));
	};

	$york = tax_shop_rate_test_expect(array('state' => 'NY') + $shop, $figures(10888, 8.875), 'New York');
	pg_assert_same('8.875', $york['key'], 'the listings are sent again');
	pg_assert_same('8.875', $york['store_zone'], 'the counter sale says the same');

	pg_assert_same('8.875', tax_shop_rate_test_run(array('state' => 'new york') + $shop)['store_zone'], 'the state by its name');
	pg_assert_same('20.000', tax_shop_rate_test_run(array('state' => 'Any State') + $shop)['store_zone'], 'a state the country does not have is none');

	$oregon = tax_shop_rate_test_expect(array('state' => 'OR') + $shop, $figures(10000, 0), 'a state in no zone');
	pg_assert_same('none', $oregon['key'], 'no tax is an answer too');
	pg_assert_false($oregon['store_zone'], 'and the counter sale charges none');

	$unset = tax_shop_rate_test_expect($shop, $figures(12000, 20), 'no state set: as before');
	pg_assert_same('20.000', $unset['key'], 'no state set: the key as before');
}

// System Status asks for the state where the zones are drawn by it.
function test_tax_shop_rate_state_missing()
{
	pg_assert_true(pg_shop_state_missing(true, true, '', 2), 'zones by state, no state');
	pg_assert_false(pg_shop_state_missing(true, true, 'NY', 2), 'the state is known');
	pg_assert_false(pg_shop_state_missing(true, true, '', 0), 'one zone for the country');
	pg_assert_false(pg_shop_state_missing(false, true, '', 2), 'the shop off');
	pg_assert_false(pg_shop_state_missing(true, false, '', 2), 'tax off');
}

// The note before and after a send caused by reading the shop's own state.
function test_tax_shop_rate_state_note()
{
	pg_assert_true(mp_pricing_tax_from_state('20.000', '8.875', '20.000'), 'the oldest zone was sent, the own state charges');
	pg_assert_true(mp_pricing_tax_from_state('20.000', 'none', '20.000'), 'a state without tax');
	pg_assert_false(mp_pricing_tax_from_state('8.500', '8.875', '20.000'), 'the own zone\'s rate was changed by hand');
	pg_assert_false(mp_pricing_tax_from_state('8.875', '8.875', '20.000'), 'nothing moved');
	pg_assert_false(mp_pricing_tax_from_state('20.000', '20.000', '20.000'), 'the own state is the oldest zone');
	pg_assert_false(mp_pricing_tax_from_state('20.000 in', '8.875 in', '20.000 in'), 'prices with tax are sent as they are');
	pg_assert_false(mp_pricing_tax_from_state(null, '8.875', '20.000'), 'nothing was sent before');
	pg_assert_false(mp_pricing_tax_from_state('20.000', '', ''), 'tax switched off');
	pg_assert_false(mp_pricing_tax_from_state('20.000', '19.000/7.000', '20.000'), 'the list has its own note');
}

// System Status names a shop that charges tax and gives its own buyers none.
function test_tax_shop_rate_zone_missing()
{
	$date = '2026-12-01';
	$missing = function ($country, $zone, $by_country, $listed) use ($date) {
		return pg_shop_tax_zone_missing(true, true, pg_shop_own_tax_state_for($zone, $country, $by_country, $date), $listed);
	};

	foreach (array('CH', 'AU', 'JP', 'TR') as $country) {
		pg_assert_true($missing($country, false, true, false), $country . ' is not on the list: it needs its zone');
		pg_assert_false($missing($country, '8.100', true, true), $country . ' with its zone');
	}

	pg_assert_false($missing('CH', '0.000', false, true), 'a zone of 0 is a zone');
	pg_assert_false($missing('US', false, false, true), 'zones drawn by state');
	pg_assert_false($missing('DE', false, true, false), 'on the list in use');
	pg_assert_true($missing('DE', false, false, false), 'the list not in use');

	$swiss = pg_shop_own_tax_state_for(false, 'CH', false, $date);
	pg_assert_false(pg_shop_tax_zone_missing(false, true, $swiss, false), 'the shop off');
	pg_assert_false(pg_shop_tax_zone_missing(true, false, $swiss, false), 'tax off');
	pg_assert_false($missing('', false, true, false), 'no country chosen');

	foreach (array('pg_store_tax_zone_save', 'pg_store_tax_zone_delete', 'pg_store_country_save', 'pg_store_country_delete') as $writer) {
		pg_assert_contains('pg_system_status_forget();', pg_test_function_source($writer), $writer . ' drops the cached answer');
	}
}

// Denmark has no reduced rate; a class never moves a zone's rate.
function test_tax_shop_rate_product_rate()
{
	$denmark = pg_shop_own_tax_state_for(false, 'DK', true, '2026-12-01');
	pg_assert_same(25.0, (float) pg_shop_own_product_rate($denmark, null, 'reduced'), 'Denmark, reduced');
	pg_assert_same('25.000/25.000', mp_pricing_tax_key(array('enabled' => true) + $denmark), 'Denmark\'s key');
	pg_assert_same('0.000', pg_shop_own_product_rate($denmark, '0.000', 'standard'), 'its own 0 wins');

	$zone = pg_shop_own_tax_state_for('18.000', 'DE', true, '2026-12-01');
	pg_assert_same(null, pg_shop_own_product_rate($zone, null, 'reduced'), 'the zone\'s rate, whatever the class');
}

// The account's card names the send before it goes out and for two weeks after.
function test_tax_shop_rate_marketplace_note()
{
	$now = 1800000000;

	pg_assert_same('waits', mp_pricing_tax_note_state('none', '19.000/7.000', 0, $now), 'before the send');
	pg_assert_same('sent', mp_pricing_tax_note_state('19.000/7.000', '19.000/7.000', $now - 86400, $now), 'the day after');
	pg_assert_same('', mp_pricing_tax_note_state('19.000/7.000', '19.000/7.000', $now - 14 * 86400, $now), 'two weeks later');
	pg_assert_same('', mp_pricing_tax_note_state('none', '18.000', 0, $now), 'a zone was added: no list');
	pg_assert_same('', mp_pricing_tax_note_state('18.000', '18.000', 0, $now), 'a shop with a zone');
	pg_assert_same('', mp_pricing_tax_note_state(null, '19.000/7.000', 0, $now), 'nothing was sent before');
}

// Only listings whose price moves are sent again: a price typed on the
// listing holds its tax already, a product of 0 stays at 0.
function test_tax_shop_rate_only_moved_listings()
{
	pg_assert_same(3, mp_pricing_tax_level('none', '19.000/7.000'), 'no zone, now the list');
	pg_assert_same(2, mp_pricing_tax_level('18.000', '20.000'), 'a zone\'s rate moved');
	pg_assert_same(2, mp_pricing_tax_level('19.000/7.000', '19.000'), 'a zone takes the zero class in');
	pg_assert_same(1, mp_pricing_tax_level('', '18.000'), 'tax switched on: the floor of every product may move');

	pg_assert_same('', mp_pricing_tax_level_sql(0), 'every listing');
	pg_assert_contains('own.own_price > 0', mp_pricing_tax_level_sql(1), 'a typed price stays');
	pg_assert_contains('products.taxable = 1', mp_pricing_tax_level_sql(2), 'without tax');

	$state = mp_pricing_requeue_mark(array(), 4, 1000, 3);
	pg_assert_same(3, $state['4']['level'], 'the level is kept with the mark');
	pg_assert_same(3, mp_pricing_requeue_step($state, 4, 1000, 250, false)['4']['level'], 'and from batch to batch');
	pg_assert_same(array('4' => array('after' => 0, 'at' => 1200)), mp_pricing_requeue_mark($state, 4, 1200), 'a rule change sends every listing');
	pg_assert_same(array('4' => array('after' => 0, 'at' => 1200)),
		mp_pricing_requeue_mark(mp_pricing_requeue_mark(array(), 4, 1000), 4, 1200, 3), 'and is not cut short by the tax');

	$source = pg_test_function_source('mp_pricing_product_price');
	pg_assert_true(strpos($source, "'price' => \$own_prices[\$product_id]") < strpos($source, 'mp_pricing_rule_price_of'), 'a typed price goes out as typed, before any tax or rule');

	pg_assert_true(mp_pricing_rule_marks_up(array('percent' => 1900, 'fixed' => 0)), 'a percent');
	pg_assert_true(mp_pricing_rule_marks_up(array('percent' => 0, 'fixed' => 500)), 'an amount');
	pg_assert_false(mp_pricing_rule_marks_up(array('percent' => -500, 'fixed' => 0)), 'a discount');
	pg_assert_false(mp_pricing_rule_marks_up(null), 'no rule');
}

// Who reads the shop's own rate, and who stays on the store's zone.
function test_tax_shop_rate_readers()
{
	$read = function ($path) {
		return (string) file_get_contents(__DIR__ . '/../pinegrap/' . $path);
	};

	pg_assert_contains('? (float)pg_shop_own_rate()', $read('includes/api/resources/meta.php'), 'the API\'s default_tax_rate');
	pg_assert_contains("pg_shop_own_rate((string) \$v('tax_class', 'standard'))", $read('product_builder.php'), 'the product screen');
	pg_assert_contains('mp_pricing_tax_notes()', $read('marketplace_settings.php'), 'the account\'s card');
	pg_assert_contains('mp_pricing_tax_notes()', $read('includes/fn/system_status.php'), 'and System Status say the same');

	pg_assert_contains('get_default_tax_rate()', $read('includes/local_sale.php'), 'the counter sale stays on the zone');
	pg_assert_false(strpos($read('includes/local_sale.php'), 'pg_shop_own_'), 'and asks nothing else');
	pg_assert_false(strpos(pg_test_function_source('get_default_tax_rate'), 'pg_tax_by_country_on'), 'whose reader knows no list');
}
