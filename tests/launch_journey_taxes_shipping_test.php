<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the set-up step "Taxes and shipping": a shop with no tax zone or
 * no shipping method finds it on "Set up your site" and in the go-live
 * check, a shop that charges no tax or ships nothing can finish without
 * them, a site that sells nothing sees nothing new, and the sentence that
 * names the installation's sample shipping methods.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/launch_journey.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/launch_journey_site.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/commerce_settings_fold.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipping_method_list_edit.php');

// The facts of a shop that is on; $tax and $method: what is missing.
function taxes_shipping_test_facts($tax, $method, $changes = array())
{
	return array_merge(array('shop' => true, 'shop_sells' => true, 'tax_zone_missing' => $tax, 'shipping_method_missing' => $method), $changes);
}

function taxes_shipping_test_keys($rows)
{
	return array_map(function ($row) {
		return $row['key'];
	}, $rows);
}

function test_taxes_shipping_step_is_listed_while_something_is_missing()
{
	foreach (array(array(true, true), array(true, false), array(false, true)) as $missing) {
		$facts = taxes_shipping_test_facts($missing[0], $missing[1]);
		pg_assert_same(array('domain_ssl', 'payment_live', 'taxes_shipping'), array_slice(pg_launch_journey_steps('shop', $facts), 0, 3), 'a shop, right after its payments');
		pg_assert_same(array('domain_ssl', 'payment_live', 'taxes_shipping'), array_slice(pg_launch_journey_steps('company', $facts), 0, 3), 'a company that sells');
		pg_assert_same(array('domain_ssl', 'payment_live', 'taxes_shipping'), array_slice(pg_launch_journey_steps('blog', $facts), 0, 3), 'a blog that sells');
	}

	pg_assert_true(in_array('taxes_shipping', pg_launch_journey_steps('shop', taxes_shipping_test_facts(true, true, array('shop_sells' => false))), true), 'a shop with no product yet');
	pg_assert_true(pg_launch_journey_catalogue()['taxes_shipping']['card'], 'a step of the card');
}

function test_taxes_shipping_step_is_new_to_nobody_else()
{
	$plain = pg_launch_journey_steps('shop', array('shop_sells' => true));

	pg_assert_same($plain, pg_launch_journey_steps('shop', taxes_shipping_test_facts(false, false)), 'a shop that has both');
	pg_assert_false(in_array('taxes_shipping', $plain, true), 'facts not read');
	pg_assert_same(pg_launch_journey_steps('shop'), pg_launch_journey_steps('shop', taxes_shipping_test_facts(true, true, array('shop' => false, 'shop_sells' => false))), 'the shop switched off: the payment step says so');

	foreach (pg_launch_journey_purposes() as $purpose) {
		if ($purpose !== 'shop') {
			pg_assert_same(pg_launch_journey_steps($purpose), pg_launch_journey_steps($purpose, taxes_shipping_test_facts(true, true, array('shop_sells' => false))), $purpose . ' that sells nothing');
		}
	}
}

function test_taxes_shipping_step_says_what_is_missing_and_where_it_is_done()
{
	$expected = array(
		'none' => array(taxes_shipping_test_facts(true, true), 'No tax zone and no shipping method yet', '#settings/commerce/pgset-store'),
		'no_tax_zone' => array(taxes_shipping_test_facts(true, false), 'No tax zone covers a country yet', '#settings/commerce/pgset-store'),
		'no_shipping_method' => array(taxes_shipping_test_facts(false, true), 'No shipping method reaches a country yet', '#settings/commerce/pgset-shipping'),
	);

	foreach ($expected as $reason => $case) {
		$rule = pg_launch_journey_rule('taxes_shipping', $case[0], 'shop');
		pg_assert_same(array('state' => 'todo', 'level' => 'warning', 'reason' => $reason), $rule);

		$row = array('key' => 'taxes_shipping') + $rule;
		pg_assert_same(lang($case[1]), pg_launch_journey_step_line($row, $case[0]), $reason);
		pg_assert_same($case[2], pg_launch_journey_step_url($row), $reason . ': where Tax or Shipping can be switched off too');
	}

	pg_assert_same('done', pg_launch_journey_rule('taxes_shipping', taxes_shipping_test_facts(false, false), 'shop')['state']);
	pg_assert_same('unknown', pg_launch_journey_rule('taxes_shipping', array('shop' => true), 'shop')['state'], 'not read');
	pg_assert_same(lang('Taxes and shipping'), pg_launch_journey_step_face('taxes_shipping')['name']);
}

function test_taxes_shipping_step_in_the_go_live_check()
{
	$facts = taxes_shipping_test_facts(true, true);
	$view = pg_launch_journey_golive_view('shop', $facts, array());

	pg_assert_true(in_array('taxes_shipping', taxes_shipping_test_keys($view['worth']), true), 'Worth a look');
	pg_assert_false(in_array('taxes_shipping', taxes_shipping_test_keys($view['must']), true), 'never keeps the site closed');
	pg_assert_false(in_array('taxes_shipping', taxes_shipping_test_keys(pg_launch_journey_golive_view('shop', $facts, array('taxes_shipping'))['worth']), true), '"Not for this site"');
	pg_assert_false(in_array('taxes_shipping', taxes_shipping_test_keys(pg_launch_journey_golive_view('company', array('shop_sells' => false) + $facts, array())['worth']), true), 'a site that sells nothing');

	foreach (pg_launch_journey_card('shop', $facts, array())['rows'] as $row) {
		if ($row['key'] === 'taxes_shipping') {
			pg_assert_true($row['hide'] && !$row['done'], 'to do, with "Not for this site"');
		}
	}
}

// What a shop lacks, from its switches, its tables and what it has on sale.
function test_taxes_shipping_missing()
{
	$missing = function ($changes) {
		return array_slice(array_values(pg_launch_journey_taxes_shipping_missing(array_merge(array(
			'tax_on' => true, 'tax_set' => false, 'shipping_on' => true, 'method_set' => false,
			'on_sale' => 3, 'taxable' => 3, 'shippable' => 3,
		), $changes))), 0, 2);
	};

	pg_assert_same(array(true, true), $missing(array()), 'nothing set');
	pg_assert_same(array(true, true), $missing(array('on_sale' => 0, 'taxable' => 0, 'shippable' => 0)), 'nothing on sale yet: a shop is taken to need both');
	pg_assert_same(array(false, true), $missing(array('tax_set' => true)));
	pg_assert_same(array(true, false), $missing(array('method_set' => true)));
	pg_assert_same(array(false, true), $missing(array('tax_on' => false)), 'no taxes on purpose');
	pg_assert_same(array(true, false), $missing(array('shipping_on' => false)), 'Shipping switched off');
	pg_assert_same(array(true, false), $missing(array('shippable' => 0)), 'only downloads, tickets or bookings on sale');
	pg_assert_same(array(false, true), $missing(array('taxable' => 0)), 'nothing on sale is taxed');
	pg_assert_same(array(false, false), $missing(array('tax_on' => false, 'shippable' => 0)), 'finished with neither');
	pg_assert_same(array('tax_zone_missing', 'shipping_method_missing', 'zone_missing', 'zones_empty', 'products_no_zone', 'zones_no_method', 'method_protected'), array_keys(pg_launch_journey_taxes_shipping_missing(array())), 'the facts');
}

// Site Settings and the step ask the tables with the same two queries.
function test_taxes_shipping_asks_the_tables_as_site_settings_does()
{
	pg_assert_contains('INNER JOIN tax_zones_countries_xref', pg_tax_zone_covers_sql());

	foreach (array('/includes/settings/commerce.php', '/includes/fn/launch_journey_site.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . $file);
		pg_assert_contains('pg_tax_zone_covers_sql()', $source, $file);
		pg_assert_contains('pg_shipping_method_reaches_sql()', $source, $file);
		pg_assert_contains('pg_tax_by_country_on()', $source, $file);
	}
}

// A method the installation wrote carries no user until somebody saves it.
function test_shipping_method_sample_sentence()
{
	pg_assert_same('', pg_shipping_method_sample_text(array()), 'no method');
	pg_assert_same('', pg_shipping_method_sample_text(array(array('name' => 'Courier', 'user_id' => '7'))), 'saved by a person');
	pg_assert_same('', pg_shipping_method_sample_text(array(array('name' => 'Courier'))), 'not read');

	$text = pg_shipping_method_sample_text(array(
		array('name' => 'Standard Shipping', 'user_id' => '0'),
		array('name' => 'Courier', 'user_id' => '7'),
		array('name' => 'Express', 'user_id' => '0'),
	));
	pg_assert_contains('Standard Shipping, Express', $text);
	pg_assert_false(strpos($text, 'Courier') !== false);
	pg_assert_contains('shipping_methods.user AS user_id', pg_shipping_method_list_sql());
	pg_assert_contains('pg_shipping_method_sample_text(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_shipping_methods.php'));
}
