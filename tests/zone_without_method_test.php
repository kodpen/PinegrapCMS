<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a shipping zone no shipping method serves: which method counts
 * as serving a zone, the zones named, and the places that say it (the zones
 * list, the zone form, a shipping method's save, the dashboard's greeting,
 * the set-up step "Taxes and shipping", the API's zone).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/commerce_settings_fold.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/zone_without_method.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/launch_journey.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/zone_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/brief.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');

define('ZONE_METHOD_TEST_NOW', "'2026-06-15 12:00:00'");

/**
 * A German shop's tables: zones for Germany, the EU, Switzerland and one
 * without a country; a product in each.
 *
 * @param array $methods id => array(status, start_time, end_time, address
 *                       type, protected, zone ids)
 * @return PDO
 */
function zone_method_test_shop($methods)
{
	$db = new PDO('sqlite::memory:');
	$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$db->exec('CREATE TABLE countries (id INTEGER)');
	$db->exec('CREATE TABLE zones (id INTEGER, name TEXT)');
	$db->exec('CREATE TABLE zones_countries_xref (zone_id INTEGER, country_id INTEGER)');
	$db->exec('CREATE TABLE products (id INTEGER, enabled TEXT, shippable TEXT, recycled TEXT)');
	$db->exec('CREATE TABLE products_zones_xref (product_id INTEGER, zone_id INTEGER)');
	$db->exec('CREATE TABLE shipping_methods (id INTEGER, status TEXT, start_time TEXT, end_time TEXT, address_type TEXT, protected TEXT)');
	$db->exec('CREATE TABLE shipping_methods_zones_xref (shipping_method_id INTEGER, zone_id INTEGER)');
	$db->exec('INSERT INTO countries VALUES (1), (2), (3)');
	$db->exec("INSERT INTO zones VALUES (1, 'Germany'), (2, 'EU'), (3, 'Switzerland'), (4, 'Empty')");
	$db->exec('INSERT INTO zones_countries_xref VALUES (1, 1), (2, 2), (3, 3)');
	$db->exec("INSERT INTO products VALUES (1, '1', '1', '0'), (2, '0', '1', '0'), (3, '1', '0', '0'), (4, '1', '1', '1')");
	$db->exec('INSERT INTO products_zones_xref VALUES (1, 1), (1, 2), (1, 4), (2, 3), (3, 3), (4, 3)');

	foreach ($methods as $id => $method) {
		$zones = array_pop($method);
		$db->exec('INSERT INTO shipping_methods VALUES (' . (int) $id . ", '" . implode("', '", $method) . "')");

		foreach ($zones as $zone) {
			$db->exec('INSERT INTO shipping_methods_zones_xref VALUES (' . (int) $id . ', ' . (int) $zone . ')');
		}
	}

	return $db;
}

function zone_method_test_method($zones, $changes = array())
{
	return array_values(array_merge(array('status' => 'enabled', 'start' => '2020-01-01 00:00:00', 'end' => '2099-01-01 00:00:00', 'type' => '', 'protected' => '0'), $changes, array('zones' => $zones)));
}

function zone_method_test_names($db, $sql)
{
	return array_column($db->query($sql)->fetchAll(PDO::FETCH_ASSOC), 'name');
}

function test_zone_without_method_which_method_serves()
{
	$cases = array(
		'an ordinary method' => array(array(), true),
		'disabled' => array(array('status' => 'disabled'), false),
		'past its end time' => array(array('end' => '2026-06-15 11:59:59'), false),
		'ends today, later' => array(array('end' => '2026-06-15 18:00:00'), true),
		'starts next month' => array(array('start' => '2026-07-01 00:00:00'), true),
		'business addresses alone' => array(array('type' => 'business'), true),
		'Protected' => array(array('protected' => '1'), false),
	);

	foreach ($cases as $name => $case) {
		$db = zone_method_test_shop(array(1 => zone_method_test_method(array(1), $case[0])));
		$unserved = zone_method_test_names($db, pg_zone_unserved_sql(0, ZONE_METHOD_TEST_NOW));

		pg_assert_same($case[1] ? array('EU', 'Switzerland') : array('EU', 'Germany', 'Switzerland'), $unserved, $name . ': a zone without a country has its own word');
		pg_assert_same($case[1], (bool) $db->query(pg_shipping_method_reaches_sql(ZONE_METHOD_TEST_NOW))->fetchColumn(), $name . ': Site Settings agrees');
	}

	$db = zone_method_test_shop(array(1 => zone_method_test_method(array(1, 2)), 2 => zone_method_test_method(array(2, 3))));
	pg_assert_same(array(), zone_method_test_names($db, pg_zone_unserved_sql(0, ZONE_METHOD_TEST_NOW)), 'every zone served');
	pg_assert_same(array('Germany'), zone_method_test_names($db, pg_zone_unserved_sql(1, ZONE_METHOD_TEST_NOW)), 'without the first method');
	pg_assert_same(array('Switzerland'), zone_method_test_names($db, pg_zone_unserved_sql(2, ZONE_METHOD_TEST_NOW)), 'without the second');
}

function test_zone_without_method_protected_beside_an_ordinary_method()
{
	$protected = zone_method_test_method(array(1, 2), array('protected' => '1'));
	$reaches = function ($db, $asked) {
		return (bool) $db->query(pg_shipping_method_reaches_sql(ZONE_METHOD_TEST_NOW, $asked))->fetchColumn();
	};

	$both = zone_method_test_shop(array(1 => $protected, 2 => zone_method_test_method(array(1))));
	pg_assert_same(array('EU', 'Switzerland'), zone_method_test_names($both, pg_zone_unserved_sql(0, ZONE_METHOD_TEST_NOW)), 'Germany has the ordinary one');
	pg_assert_true($reaches($both, false));

	$alone = zone_method_test_shop(array(1 => $protected));
	pg_assert_false($reaches($alone, false));
	pg_assert_true($reaches($alone, true), 'the Protected method is why');

	$off = zone_method_test_shop(array(1 => zone_method_test_method(array(1), array('protected' => '1', 'status' => 'disabled'))));
	pg_assert_false($reaches($off, true), 'one switched off is not');
}

function test_zone_without_method_says_why_a_protected_method_is_none()
{
	$why = lang('A Protected method counts as none: only staff can choose it.');

	pg_assert_contains($why, pg_zone_no_method_text());
	pg_assert_contains($why, pg_zone_left_text(array('EU'), true));
	pg_assert_false(strpos(pg_zone_left_text(array('EU')), $why) !== false, 'a method switched off or deleted');
	pg_assert_same('', pg_zone_left_text(array(), true));

	pg_assert_contains($why, pg_commerce_fold_shipping(true, true, false, array(), '', false, true)['line']);
	pg_assert_same(lang('No shipping method reaches a country yet'), pg_commerce_fold_shipping(true, true, false, array(), '', false)['line']);

	foreach (array('none', 'no_shipping_method') as $reason) {
		$row = array('key' => 'taxes_shipping', 'state' => 'todo', 'reason' => $reason);
		pg_assert_contains($why, pg_launch_journey_step_line($row, array('method_protected' => true)));
		pg_assert_false(strpos(pg_launch_journey_step_line($row, array('method_protected' => false)), $why) !== false);
	}

	$greeting = pg_dashboard_brief_zone_method_advice(array('zones' => array('EU'), 'method_set' => false, 'method_protected' => true));
	pg_assert_contains(h($why), $greeting[0]);
}

function test_zone_without_method_on_sale_names_zones_that_hold_goods()
{
	$db = zone_method_test_shop(array(1 => zone_method_test_method(array(1))));

	pg_assert_same(array('EU'), zone_method_test_names($db, pg_zone_unserved_on_sale_sql(" AND products.recycled = '0'", ZONE_METHOD_TEST_NOW)), 'Switzerland holds only a product off sale, a download and one in the Recycle Bin');
}

function test_zone_without_method_left_by_a_change()
{
	pg_assert_same(array(), pg_zone_left_names(array(), array()));
	pg_assert_same(array(), pg_zone_left_names(array(3 => 'Switzerland'), array(3 => 'Switzerland')), 'unserved before the change');
	pg_assert_same(array('EU'), pg_zone_left_names(array(3 => 'Switzerland'), array(2 => 'EU', 3 => 'Switzerland')));
	pg_assert_same('', pg_zone_left_text(array()));
	pg_assert_contains('EU, Germany', pg_zone_left_text(array('EU', 'Germany')));
}

function test_zone_without_method_long_lists_are_cut()
{
	pg_assert_same('A, B', pg_zone_names_text(array('A', 'B')));
	pg_assert_same('A, B, C, D, E +2', pg_zone_names_text(array('A', 'B', 'C', 'D', 'E', 'F', 'G')));
}

function test_zone_without_method_marks()
{
	$pill = pg_zone_no_method_pill();
	pg_assert_contains('pg-pill pg-tone-amber', $pill);
	pg_assert_contains('title="', $pill);

	$mark = pg_zone_no_method_mark(false);
	pg_assert_contains('href="view_shipping_methods.php"', $mark);
	pg_assert_false(strpos($mark, 'd-none') !== false);
	pg_assert_contains('d-none', pg_zone_no_method_mark(true));

	$values = array('name' => 'EU', 'base_rate' => '0', 'primary_weight_rate' => '0', 'secondary_weight_rate' => '0', 'item_rate' => '0');
	$card = function ($summary) use ($values) {
		return pg_zone_form_cards($values, '', '', array(), $summary);
	};
	$shown = function ($html) {
		return preg_match('/<div class="([^"]*)" id="zone_method_warning"/', $html, $found) ? (strpos($found[1], 'd-none') === false) : null;
	};

	pg_assert_same(true, $shown($card(array('countries' => 2, 'states' => 0, 'no_method' => true))));
	pg_assert_same(false, $shown($card(array('countries' => 0, 'states' => 0, 'no_method' => true))), 'no country is the one reason said');
	pg_assert_same(null, $shown($card(array('countries' => 2, 'states' => 0))), 'served, or Shipping off');
}

function test_zone_without_method_greeting()
{
	pg_assert_same(array(), pg_dashboard_brief_zone_method_advice(null), 'Shipping off');
	pg_assert_same(array(), pg_dashboard_brief_zone_method_advice(array('zones' => array(), 'method_set' => true)));

	$one = pg_dashboard_brief_zone_method_advice(array('zones' => array('Bed & Bath <EU>'), 'method_set' => true));
	pg_assert_same(1, count($one));
	pg_assert_contains('Bed &amp; Bath &lt;EU&gt;', $one[0]);
	pg_assert_contains('href="view_shipping_methods.php"', $one[0]);

	$none = pg_dashboard_brief_zone_method_advice(array('zones' => array('Japan'), 'method_set' => false));
	pg_assert_same(1, count($none), 'no method at all is said once, for the shop');
	pg_assert_false(strpos($none[0], 'Japan') !== false);
}

function test_zone_without_method_set_up_step()
{
	$missing = function ($changes) {
		return pg_launch_journey_taxes_shipping_missing(array_merge(array(
			'tax_on' => true, 'tax_set' => true, 'shipping_on' => true, 'method_set' => true, 'zone_set' => true, 'zone_any' => true,
			'on_sale' => 3, 'taxable' => 3, 'shippable' => 3, 'no_zone' => 0, 'zones_unserved' => array('Canada'),
		), $changes))['zones_no_method'];
	};

	pg_assert_same(array('Canada'), $missing(array()));
	pg_assert_same(array(), $missing(array('method_set' => false)), 'a new shop hears that no method reaches a country, and no more');
	pg_assert_same(array(), $missing(array('zone_set' => false)), 'or that it has no zone');
	pg_assert_same(array(), $missing(array('shipping_on' => false)), 'Shipping off');
	pg_assert_same(array(), $missing(array('zones_unserved' => array())));

	$facts = array('shop' => true, 'shop_sells' => true, 'tax_zone_missing' => true, 'shipping_method_missing' => false, 'zone_missing' => false, 'products_no_zone' => true, 'zones_no_method' => array('Canada', 'Mexico'));
	pg_assert_true(in_array('taxes_shipping', pg_launch_journey_steps('shop', array('tax_zone_missing' => false, 'products_no_zone' => false) + $facts), true), 'listed for this alone');

	$rule = pg_launch_journey_rule('taxes_shipping', $facts, 'shop');
	pg_assert_same(array('state' => 'todo', 'level' => 'warning', 'reason' => 'zones_no_method'), $rule);

	$row = array('key' => 'taxes_shipping') + $rule;
	pg_assert_same('view_shipping_methods.php', pg_launch_journey_step_url($row));
	pg_assert_contains('Canada, Mexico', pg_launch_journey_step_line($row, $facts));
	pg_assert_same('no_shipping_method', pg_launch_journey_rule('taxes_shipping', array('shipping_method_missing' => true, 'tax_zone_missing' => false) + $facts, 'shop')['reason']);
}

function test_zone_without_method_is_read_where_it_is_said()
{
	$read = function ($file) {
		return (string) file_get_contents(PG_FUNCTIONS_DIR . $file);
	};

	$brief = $read('/includes/dashboard/brief.php');
	$gate = strpos($brief, "if ((ECOMMERCE == true) && ((\$user['role'] < 3) || (\$user['manage_ecommerce'] == true))) {");
	$reading = strpos($brief, "\$sig['zone_method'] = pg_zone_unserved_on_sale();");
	pg_assert_true(($gate !== false) && ($reading > $gate) && ($reading < strpos($brief, "\$sig['carts_week']       =")), 'behind the shop\'s gate');

	pg_assert_same(2, substr_count($read('/edit_shipping_method.php'), 'pg_zone_left_text('), 'the Delete confirmation, and after a save or a delete');
	pg_assert_contains('pg_zone_left_text(', $read('/includes/fn/shipping_method_list_edit.php'));
	pg_assert_contains('pg_zone_served_sql()', $read('/includes/fn/zone_list_edit.php'));
	pg_assert_contains("'served'                => 'boolean'", $read('/includes/api/resources/store.php'));
}
