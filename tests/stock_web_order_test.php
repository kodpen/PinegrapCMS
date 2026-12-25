<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the units one order of the web shop can take
 * (includes/fn/stock_web.php): the SQL expression run on an SQLite copy of
 * the tables beside the counts the cart makes, who asks for which places, what
 * a site with one location reads and with how many queries, what the general
 * job tells when the places change, the panel's line, the next day of a
 * pickup and the cart's notice, and the readers of each page.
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
require_once(__DIR__ . '/bundle_one_location_test.php');

// Product id => units by the expression, for the shop's places as asked.
function stock_web_test_units($asked, $where = '1 = 1')
{
	$db = PgTestOneLocation::$db;
	$pick = function ($most) {
		return function (...$values) use ($most) {
			return in_array(null, $values, true) ? null : ($most ? max($values) : min($values));
		};
	};
	$db->sqliteCreateFunction('GREATEST', $pick(true));
	$db->sqliteCreateFunction('FLOOR', 'floor', 1);
	$sql = str_replace('IF(', 'IIF(', pg_stock_web_sql_of('products', $asked, true));

	return array_map('intval', $db->query('SELECT id, ' . $sql . ' FROM products WHERE ' . str_replace('@', $sql, $where) . ' ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR));
}

function stock_web_test_asked($ids, $stored = true)
{
	return array('ids' => $ids, 'default' => 7, 'stored' => $stored);
}

function test_stock_web_is_the_most_one_place_holds_never_a_sum()
{
	PgTestOneLocation::start(array(1 => array(7 => 2, 9 => 4), 2 => array(9 => 6)));
	PgTestOneLocation::$db->exec("INSERT INTO products (id, name, inventory_quantity) VALUES (3, 'NO ROWS', 5)");
	PgTestOneLocation::$db->exec('UPDATE products SET inventory_quantity = 8 WHERE id = 50');

	pg_assert_same(array(1 => 4, 2 => 6, 3 => 5, 50 => 8), stock_web_test_units(stock_web_test_asked(array(7, 9))), 'six in all: the cart takes four');
	pg_assert_same(array(1 => 2, 2 => 0, 3 => 5, 50 => 8), stock_web_test_units(stock_web_test_asked(array(7))), 'units at the Store no order can use count for nothing');
	pg_assert_same(array(1 => 2, 3 => 5, 50 => 8), stock_web_test_units(stock_web_test_asked(array(7)), '@ > 0'), 'the same in a WHERE');

	// As the cart counts each place.
	foreach (array(1 => array(7 => 2, 9 => 4), 2 => array(9 => 6), 3 => array()) as $id => $rows) {
		$total = $rows ? array_sum($rows) : 5;
		pg_assert_same(max(pg_stock_available_at($rows, 7, 7, $total), pg_stock_available_at($rows, 9, 7, $total)),
			stock_web_test_units(stock_web_test_asked(array(7, 9)))[$id]);
	}
}

// Two mugs and a box make a set; the stored figure is the public's.
function test_stock_web_counts_a_set_from_its_parts_for_other_places()
{
	PgTestOneLocation::start(array(1 => array(7 => 4, 9 => 12), 2 => array(7 => 9, 9 => 5)));
	PgTestOneLocation::$db->exec('UPDATE products SET inventory_quantity = 5 WHERE id = 50');

	pg_assert_same(5, stock_web_test_units(stock_web_test_asked(array(7, 9)))[50], 'read from the row');
	pg_assert_same(2, stock_web_test_units(stock_web_test_asked(array(7), false))[50], 'a marketplace: the default location alone');
	pg_assert_same(5, stock_web_test_units(stock_web_test_asked(array(7, 9), false))[50], 'the most of two places, not 2 + 5');
}

function test_stock_web_asks_by_who_orders()
{
	PgTestOneLocation::load();
	PgTestOneLocation::start(array(1 => array(7 => 2, 9 => 4)));
	PgTestOneLocation::$db->exec("INSERT INTO stock_locations (id, name) VALUES (11, 'Staff')");
	PgTestOneLocation::$db->exec("INSERT INTO shipping_methods (id, name, stock_location_id, protected) VALUES (4, 'Staff', 11, 1)");
	$asked = function ($asker) {
		return PgTestOneLocationRun\pg_stock_web_asked($asker);
	};

	$asked('');
	PgTestOneLocationRun\pg_stock_web_asked('', true);
	pg_assert_same(array('ids' => array(7, 9), 'default' => 7, 'stored' => true), $asked('public'), 'a protected method is nobody\'s in particular');
	pg_assert_same(array('ids' => array(7), 'default' => 7, 'stored' => false), $asked('channel'), 'a marketplace\'s order comes off the default');
	pg_assert_same($asked('public'), $asked('visitor'), 'nobody signed in');

	PgTestOneLocation::$reads = 0;
	$asked('public');
	$asked('channel');
	pg_assert_same(0, PgTestOneLocation::$reads, 'read once a request');

	// The visitor of the staff, whose protected methods count.
	$places = array_map('intval', array_column(PgTestOneLocationRun\pg_stock_web_places(null, true), 'id'));
	pg_assert_same(array(7, 9, 11), $places);
	pg_assert_contains('pg_stock_web_places($locations, true)', pg_test_function_source('pg_stock_web_asked'));
	pg_assert_contains("get_protected_shipping_method_filter() !== ''", pg_test_function_source('pg_stock_web_asked'), 'the rule the checkout offers methods by');
}

// One location, or one alone that is open: the column itself, one small read
// for the whole request and none for a product.
function test_stock_web_one_location_reads_the_total()
{
	PgTestOneLocation::load();

	foreach (array('DELETE FROM stock_locations WHERE id = 9', 'UPDATE stock_locations SET closed_to_sale = 1 WHERE id = 9') as $alone) {
		PgTestOneLocation::start(array(1 => array(7 => 2)));
		PgTestOneLocation::$db->exec($alone);
		PgTestOneLocationRun\pg_stock_web_asked('', true);
		PgTestOneLocation::$reads = 0;

		pg_assert_same('products.inventory_quantity', PgTestOneLocationRun\pg_stock_web_sql('products'));
		pg_assert_same('p.inventory_quantity', PgTestOneLocationRun\pg_stock_web_sql('p'));

		for ($n = 0; $n < 24; $n++) {
			pg_assert_same(2, PgTestOneLocationRun\pg_stock_web_row_quantity(array('id' => 1, 'inventory_quantity' => 2), 'public'));
		}

		pg_assert_same(1, PgTestOneLocation::$reads, 'the locations, once');
	}

	// Two that are open: the locations and the methods, then one query a list.
	PgTestOneLocation::start(array(1 => array(7 => 2, 9 => 4)));
	PgTestOneLocationRun\pg_stock_web_asked('', true);
	PgTestOneLocation::$reads = 0;
	PgTestOneLocation::$db->sqliteCreateFunction('GREATEST', 'max');
	pg_assert_same(array(1 => 4, 2 => 0), PgTestOneLocationRun\pg_stock_web_quantities(array(1, 2), 'public'));
	pg_assert_same(3, PgTestOneLocation::$reads);

	PgTestOneLocationRun\pg_stock_web_asked('', true);
}

function test_stock_web_a_place_runs_out_or_fills_while_the_total_stands()
{
	$at = function ($left) {
		return array('id' => 7, 'quantity' => $left);
	};

	pg_assert_true(pg_stock_web_place_flips(7, 5, $at(0)), 'the last two there were sold, five lie elsewhere');
	pg_assert_true(pg_stock_web_place_flips(5, 8, $at(3)), 'three came to an empty place');
	pg_assert_false(pg_stock_web_place_flips(7, 5, $at(1)));
	pg_assert_false(pg_stock_web_place_flips(5, 8, $at(4)));
	pg_assert_false(pg_stock_web_place_flips(5, 5, $at(0)));
	pg_assert_false(pg_stock_web_place_flips(null, 5, $at(0)), 'tracking was switched on');
	pg_assert_false(pg_stock_web_place_flips(7, 0, null), 'no locations');
}

function test_stock_web_places_told_once_and_only_what_moved()
{
	$first = pg_stock_web_places_diff('', 7, array(9, 7));
	pg_assert_same(array('value' => '7:7,9', 'changed' => true, 'locations' => null), $first, 'after the update every listed product is sent');
	pg_assert_same(array('value' => '7:7,9', 'changed' => false, 'locations' => array()), pg_stock_web_places_diff('7:7,9', 7, array(7, 9)));
	pg_assert_same(array(9), pg_stock_web_places_diff('7:7,9', 7, array(7))['locations'], 'a method ended');
	pg_assert_same(array(9), pg_stock_web_places_diff('7:7', 7, array(7, 9))['locations']);
	pg_assert_same(array(7, 9), pg_stock_web_places_diff('7:7,9', 9, array(7, 9))['locations'], 'another default: the marketplaces\' figure moved at both');

	PgTestOneLocation::load();
	PgTestOneLocation::start(array(1 => array(7 => 2), 2 => array(9 => 4)));
	PgTestOneLocationRun\pg_stock_web_asked('', true);
	pg_assert_true(PgTestOneLocationRun\pg_stock_web_places_due());
	pg_assert_false(PgTestOneLocationRun\pg_stock_web_places_due(), 'the next tick has nothing to do');

	$stamps = function () {
		return PgTestOneLocation::$db->query('SELECT id FROM products WHERE timestamp = 1 ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
	};
	PgTestOneLocation::$db->exec("UPDATE products SET timestamp = 0");
	PgTestOneLocation::$db->exec("UPDATE shipping_methods SET end_time = '2026-01-01'");
	PgTestOneLocationRun\pg_stock_web_asked('', true);
	pg_assert_true(PgTestOneLocationRun\pg_stock_web_places_due(), 'a method\'s end date passed');
	pg_assert_same(array(2), array_map('intval', $stamps()), 'updated_since lists what lies there');
	PgTestOneLocationRun\pg_stock_web_asked('', true);

	pg_assert_contains('pg_stock_web_places_due();', (string) file_get_contents(PG_FUNCTIONS_DIR . '/job.php'));
}

function test_stock_web_unsold_names_the_place()
{
	$locations = bundle_one_location_test_locations();
	$unsold = function ($places, $rows, $locations) {
		return array_map(function ($row) {
			return $row['location']['name'] . ' ' . $row['units'];
		}, pg_stock_web_unsold($locations, $places, $rows));
	};

	pg_assert_same(array('Store 6'), $unsold(array($locations[0]), array(7 => 1, 9 => 6), $locations));
	pg_assert_same(array(), $unsold($locations, array(7 => 1, 9 => 6), $locations), 'a method sells from it');
	pg_assert_same(array(), $unsold(array($locations[0]), array(7 => 1, 9 => 0), $locations));
	pg_assert_same(array(), $unsold(array($locations[0]), array(9 => 6), bundle_one_location_test_locations(array(9 => array('closed_to_sale' => 1)))), 'closed to sale is said in other words');
	pg_assert_same(array(), $unsold(array($locations[0]), array(9 => 6), bundle_one_location_test_locations(array(9 => array('enabled' => 0)))));
	pg_assert_same('', pg_stock_web_unsold_note(array()), 'no rows, no query');
}

function stock_web_test_method($changes = array())
{
	$method = array('end_time' => '2099-01-01 00:00:00');

	foreach (array('monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday') as $day) {
		$method['available_on_' . $day] = in_array($day, array('monday', 'thursday'), true) ? '1' : '0';
		$method['available_on_' . $day . '_cutoff_time'] = '00:00:00';
	}

	return $changes + $method;
}

// 2026-12-24 is a Thursday.
function test_stock_pickup_next_day()
{
	$cutoff = array('available_on_thursday_cutoff_time' => '16:00:00');

	pg_assert_same('2026-12-24', pg_stock_pickup_next_day(stock_web_test_method(), '2026-12-24 18:00:00'), 'no cut-off');
	pg_assert_same('2026-12-24', pg_stock_pickup_next_day(stock_web_test_method($cutoff), '2026-12-24 15:59:59'));
	pg_assert_same('2026-12-28', pg_stock_pickup_next_day(stock_web_test_method($cutoff), '2026-12-24 16:00:00'), 'too late today: Monday');
	pg_assert_same('2026-12-28', pg_stock_pickup_next_day(stock_web_test_method(), '2026-12-25 09:00:00'));
	pg_assert_same('2026-12-31', pg_stock_pickup_next_day(stock_web_test_method($cutoff + array('available_on_monday' => '0')), '2026-12-24 17:00:00'), 'the same weekday a week on, its own cut-off not reached');
	pg_assert_same('2026-12-31', pg_stock_pickup_next_day(stock_web_test_method(), '2026-12-25 09:00:00', array('2026-12-28')), 'closed on Monday');
	pg_assert_same('', pg_stock_pickup_next_day(stock_web_test_method(array('end_time' => '2026-12-27 23:59:59')), '2026-12-25 09:00:00'), 'ended by then');
	pg_assert_same('2026-12-28', pg_stock_pickup_next_day(stock_web_test_method(array('end_time' => '2026-12-28 00:00:00')), '2026-12-25 09:00:00'));
	pg_assert_same('', pg_stock_pickup_next_day(stock_web_test_method(array('available_on_monday' => '0', 'available_on_thursday' => '0')), '2026-12-25 09:00:00'), 'no weekday is on');
	pg_assert_same('', pg_stock_pickup_next_day(array(), '2026-12-25 09:00:00'));
}

function test_stock_pickup_later_notice_names_the_place_and_the_day()
{
	$later = array('place' => 'Store <1>', 'day' => '2026-12-28', 'today' => '2026-12-25');

	pg_assert_same('We\'re sorry, MUG has been removed from your order. It can be collected at Store &lt;1&gt; from Monday.', pg_stock_pickup_later_notice($later, 'MUG', true));
	pg_assert_same('We\'re sorry, the quantity you entered for MUG has been reduced. The whole quantity can be collected at Store &lt;1&gt; from Monday.', pg_stock_pickup_later_notice($later, 'MUG', false));
	pg_assert_same('', pg_stock_pickup_later_notice(array(), 'MUG', true), 'the usual notice');
	pg_assert_same(pg_preorder_date_text('2027-01-01'), pg_stock_pickup_day_text('2027-01-01', '2026-12-25'), 'a week on the weekday would say today');

	// Both checks ask while the cart is still whole, and give both notices.
	foreach (array('check_inventory', 'pg_bundle_check_inventory') as $check) {
		$source = pg_test_function_source($check);
		$asks = strpos($source, 'pg_stock_pickup_later(');
		pg_assert_true(($asks !== false) && ($asks < strpos($source, 'remove_order_item(')), $check);
		pg_assert_same(2, substr_count($source, 'pg_stock_pickup_later_notice($later, '), $check);
	}
}

/**
 * Every page, feed and door that offers a product reads the figure in place
 * of the column; whose figure, by who the page is for.
 */
function test_stock_web_source_pin_of_the_readers()
{
	$readers = array(
		'includes/fn/widgets_catalog.php' => 10, 'includes/fn/widgets_cart.php' => 3, 'includes/fn/widgets_order_form.php' => 1,
		'includes/fn/widgets_wishlist.php' => 1, 'includes/fn/content.php' => 2, 'includes/fn/calendar.php' => 1, 'includes/fn/order_reorder.php' => 1,
		'includes/fn/cart_product_changes.php' => 1, 'includes/fn/cart_quotes.php' => 2, 'includes/fn/product_form_pieces.php' => 1, 'includes/fn/order_access_sale.php' => 1,
		'get_catalog.php' => 1, 'includes/fn/classic_catalog_pages.php' => 1, 'get_catalog_detail.php' => 2, 'get_catalog_item.php' => 1, 'catalog_detail.php' => 1, 'get_order_form.php' => 1, 'order_form.php' => 2,
		'get_shopping_cart.php' => 4, 'get_express_order.php' => 4, 'get_order_preview.php' => 2, 'get_shipping_method.php' => 2, 'shopping_cart.php' => 1,
		'express_order.php' => 1, 'add_to_cart.php' => 1, 'cart_action.php' => 1, 'shipping.php' => 1,
	);

	foreach ($readers as $relative => $count) {
		$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $relative);
		pg_assert_same($count, preg_match_all("/pg_stock_web_sql\\((?:'(?:products|p)')?\\)/", $source), $relative . ' for its visitor');
		// Outside comments, which name the columns a row has.
		$source = preg_replace('#^\s*(?://|/?\*).*$#m', '', $source);
		pg_assert_same(0, preg_match('/(?:SELECT|,)\s+(?:(?:products|p)\.)?inventory_quantity\s*(?:,|\n\s*FROM|\n\s*(?:products\.)?backorder)/', $source), $relative . ' reads the total nowhere');
	}

	// Asked by the cart and by the counter, which sells from its own stock.
	foreach (array('includes/fn/product_form_pieces.php', 'includes/fn/order_completion.php') as $relative) {
		pg_assert_contains("(\$reader === 'staff') ? 'products.inventory_quantity' : pg_stock_web_sql('products')", pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $relative), $relative);
	}

	foreach (array('includes/fn/product_feeds.php', 'includes/fn/stock_notify.php', 'includes/fn/preorder.php', 'includes/fn/preorder_access.php', 'includes/fn/access_ending_mails.php', 'includes/fn/cart_recovery.php',
		'includes/fn/cart_recovery_weak.php', 'includes/fn/customer_rhythm_pass.php', 'mailchimp.php', 'get_page.php', 'includes/fn/widgets_catalog.php',
		'includes/api/outbound/connectors/merchant_center.php', 'includes/api/resources/products.php') as $relative) {
		pg_assert_contains(", 'public')", pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $relative), $relative . ' for nobody in particular');
	}

	// A limit on a pre-order runs as long as the page sells the pre-order.
	pg_assert_contains("pg_stock_web_sql('limited', 'public')", pg_test_function_source('pg_preorder_draws'));

	foreach (array('includes/api/outbound/product_matches.php', 'includes/api/outbound/sync.php', 'includes/api/outbound/listings.php') as $relative) {
		pg_assert_contains("'channel')", pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $relative), $relative);
	}

	pg_assert_contains('mp_stock_asker(', pg_test_function_source('mp_product_row'));
	pg_assert_same('public', mp_stock_asker('merchant_center'), 'Google\'s buyers order in the shop');
	pg_assert_same('channel', mp_stock_asker('trendyol'));
}

// GET /products: the total stays, the figure stands beside it.
function test_stock_web_api_field_beside_the_total()
{
	pg_assert_contains("'quantity'     => (int)\$row['inventory_quantity']", pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/resources/products.php'));
	pg_assert_contains("'web_order_quantity' => 'integer'", pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/resources/products.php'));
	pg_assert_contains('inventory.web_order_quantity', pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/schema.php'));
	pg_assert_contains('inventory.web_order_quantity', pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/agent_guide_store.php'));
}
