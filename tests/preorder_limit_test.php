<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the limit of a pre-order (products.preorder_limit,
 * includes/fn/preorder.php): how the box is read, what counts as sold, how
 * many units a cart may still have, the sentences, and the places that ask.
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

function preorder_limit_test_source($relative)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $relative);
}

// The source of one top-level function, up to the next one.
function preorder_limit_test_body($relative, $name)
{
	$source = preorder_limit_test_source($relative);
	$start = strpos($source, "\nfunction " . $name . '(');

	if ($start === false) {
		return '';
	}

	$next = strpos($source, "\nfunction ", $start + 1);

	return ($next === false) ? substr($source, $start) : substr($source, $start, $next - $start);
}

// Empty is no limit; a limit is a whole number of at least one.
function test_preorder_limit_parse()
{
	pg_assert_same(null, pg_preorder_limit_parse(null));
	pg_assert_same(null, pg_preorder_limit_parse('  '), 'empty: no limit');
	pg_assert_same(3, pg_preorder_limit_parse('3'));
	pg_assert_same(250, pg_preorder_limit_parse(' 250 '));
	pg_assert_same(7, pg_preorder_limit_parse(7), 'a number, as the API sends it');

	foreach (array('0', 0, '-1', -1, '2,5', '2.5', 2.5, 'abc', array(3), true, '1234567890') as $bad) {
		pg_assert_same(false, pg_preorder_limit_parse($bad), 'refused: ' . json_encode($bad));
	}
}

function test_preorder_limit_problem()
{
	$date = '2026-11-03';
	$today = '2026-11-02';

	pg_assert_same('', pg_preorder_problem(true, $date, $today, '5'));
	pg_assert_same('', pg_preorder_problem(true, $date, $today, ''), 'no limit');
	pg_assert_same('The pre-order limit must be a whole number of at least 1; leave it empty for no limit.', pg_preorder_problem(true, $date, $today, '0'));
	pg_assert_same('', pg_preorder_problem(false, '', $today, 'x'), 'off: the limit is not read');
}

// The limit goes with the pre-order: off clears it, a form without the box
// leaves the stored one.
function test_preorder_limit_from_post()
{
	$post = array('preorder' => '1', 'preorder_date' => '2026-12-01');

	pg_assert_same(array('preorder' => 1, 'preorder_date' => '2026-12-01', 'backorder' => 1), pg_preorder_from_post($post, true), 'not sent');
	pg_assert_same(4, pg_preorder_from_post($post + array('preorder_limit' => '4'), true)['preorder_limit']);

	$empty = pg_preorder_from_post($post + array('preorder_limit' => ''), true);
	pg_assert_true(array_key_exists('preorder_limit', $empty) && ($empty['preorder_limit'] === null), 'emptied');

	pg_assert_same(array('preorder' => 0, 'preorder_date' => null, 'preorder_limit' => null), pg_preorder_from_post(array('preorder_limit' => '4'), true), 'off');
	pg_assert_false(array_key_exists('preorder_limit', pg_preorder_from_post($post + array('preorder_limit' => '4'), false)), 'before the upgrade');
}

function test_preorder_limit_ends_with_the_preorder()
{
	pg_assert_contains('SET preorder = 0, preorder_limit = NULL', pg_preorder_end_sql('2026-11-02', 10, true));
	pg_assert_false(strpos(pg_preorder_end_sql('2026-11-02', 10, false), 'preorder_limit') !== false, 'before the upgrade');
}

// Before the upgrade a reader gets the names it got before.
function test_preorder_limit_select()
{
	$ships = ', ' . pg_preorder_ships_sql('p', false) . ' AS preorder_ships';
	pg_assert_same(', p.preorder, p.preorder_date' . $ships, pg_preorder_select_sql('p', true, false, false));
	pg_assert_same(', p.preorder, p.preorder_date' . $ships . ', p.preorder_limit, p.id AS preorder_product_id', pg_preorder_select_sql('p', true, false, true));
}

// Sold: lines of placed orders that keep their pre-order date, less what
// came back, less the lines of an earlier run that were sent or opened.
function test_preorder_limit_sold_sql()
{
	$sql = pg_preorder_sold_sql(12, '2026-11-02', array('returns' => true, 'parts' => true, 'access' => true));

	pg_assert_same(2, count($sql), 'its own lines and those of the bundles it was in');
	pg_assert_contains("order_items.product_id = '12'", $sql[0]);
	pg_assert_contains("order_item_components.product_id = '12'", $sql[1]);

	foreach ($sql as $query) {
		pg_assert_contains('order_items.preorder_date IS NOT NULL', $query);
		pg_assert_contains("orders.status IN ('complete', 'exported')", $query, 'a cart and a cancelled order hold no place');
		pg_assert_contains("order_items.preorder_date <= '2026-11-02'", $query);
		pg_assert_contains('order_items.shipped_quantity >= order_items.quantity', $query);
		pg_assert_contains('order_items.access_from IS NOT NULL', $query);
		pg_assert_contains("order_returns.status <> 'given_back'", $query);
	}

	$plain = pg_preorder_sold_sql(12, '2026-11-02', array('returns' => false, 'parts' => false, 'access' => false));

	pg_assert_same(1, count($plain));
	pg_assert_false(strpos($plain[0], 'order_returns') !== false);
	pg_assert_false(strpos($plain[0], 'access_from') !== false);
}

function test_preorder_limit_units_left()
{
	pg_assert_same(1, pg_preorder_units_left(3, 2, 0));
	pg_assert_same(0, pg_preorder_units_left(3, 2, 1), 'another checkout is paying for the last one');
	pg_assert_same(0, pg_preorder_units_left(3, 5, 0), 'a limit lowered under what is sold');
}

// The same queries on lines of a shop: unsent pieces go on counting when the
// product's day is moved to a later one, and a second pre-order after
// everything was sent starts empty.
function test_preorder_limit_sold_counts_the_running_preorder()
{
	$db = new PDO('sqlite::memory:');
	$db->exec('CREATE TABLE orders (id INT, status TEXT)');
	$db->exec('CREATE TABLE order_items (id INT, order_id INT, product_id INT, quantity INT, shipped_quantity INT, preorder_date TEXT)');
	$db->exec("INSERT INTO orders VALUES (1, 'complete'), (2, 'exported'), (3, 'cancelled'), (4, 'incomplete')");
	$db->exec("INSERT INTO order_items VALUES
		(1, 1, 12, 2, 0, '2026-11-03'), (2, 2, 12, 1, 0, '2026-11-03'),
		(3, 3, 12, 5, 0, '2026-11-03'), (4, 4, 12, 5, 0, '2026-11-03'),
		(5, 1, 12, 4, 0, NULL), (6, 1, 13, 7, 0, '2026-11-03')");

	$sold = function ($today) use ($db) {
		return (int) $db->query(pg_preorder_sold_sql(12, $today, array())[0])->fetchColumn();
	};

	pg_assert_same(3, $sold('2026-10-20'), 'placed lines; no cart, no cancelled order, no line sold from stock');

	$db->exec("UPDATE order_items SET shipped_quantity = 1 WHERE id = 1");
	pg_assert_same(3, $sold('2026-11-10'), 'the day moved past the lines\' own: two unsent orders still count');

	$db->exec('UPDATE order_items SET shipped_quantity = quantity');
	pg_assert_same(3, $sold('2026-10-25'), 'sent before their day: the same pre-order');
	pg_assert_same(0, $sold('2026-12-01'), 'a second pre-order');

	$db->exec("INSERT INTO order_items VALUES (7, 1, 12, 1, 0, '2027-02-01')");
	pg_assert_same(1, $sold('2026-12-01'), 'and counts its own sales');
}

// After the day has come only what the buyer got leaves the count: access that
// opened, or a parcel that was sent. An unpaid order holds a mark in the place
// of the day, and a printed book takes the day too once its product is out,
// though no access came with it.
function test_preorder_limit_sold_keeps_what_was_not_handed_over()
{
	$db = new PDO('sqlite::memory:');
	$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$db->exec("CREATE TABLE orders (id INT, status TEXT, type TEXT DEFAULT '')");
	$db->exec('CREATE TABLE products (id INT, bundle INT, grant_private_access INT, private_folder INT, send_to_page INT)');
	$db->exec('CREATE TABLE order_items (id INT, order_id INT, product_id INT, quantity INT, shipped_quantity INT, preorder_date TEXT, access_from TEXT, ship_to_id INT DEFAULT 0, show_shipped_quantity INT DEFAULT 0)');
	$db->exec('CREATE TABLE order_item_components (order_item_id INT, product_id INT, quantity INT, stock_taken INT)');
	$db->exec("INSERT INTO orders VALUES (1, 'complete', ''), (2, 'cancelled', ''), (3, 'complete', 'local')");
	// An e-book, a printed book, a bundle that opens a folder, a gift card and
	// a printed book that opens a file.
	$db->exec('INSERT INTO products VALUES (12, 0, 1, 104, 0), (13, 0, 0, 0, 0), (14, 1, 1, 104, 0), (15, 0, NULL, NULL, NULL), (16, 0, 1, 0, 7)');

	$sold = function ($product, $lines) use ($db) {
		$db->exec('DELETE FROM order_items');
		$db->exec('DELETE FROM order_item_components');

		foreach ($lines as $id => $line) {
			$line += array('order' => 1, 'product' => $product, 'sent' => 0, 'day' => '2026-11-03', 'ship_to' => 0, 'marked' => 0);
			$db->prepare('INSERT INTO order_items VALUES (?, ?, ?, 1, ?, ?, ?, ?, ?)')->execute(array(
				$id + 1, $line['order'], $line['product'], $line['sent'], $line['day'], $line['access'], $line['ship_to'], $line['marked']));

			if ($line['product'] === 14) {
				$db->exec('INSERT INTO order_item_components VALUES (' . ($id + 1) . ', 12, 2, 0)');
			}
		}

		$units = 0;

		foreach (pg_preorder_sold_sql($product, '2026-11-10', array('access' => true, 'parts' => true)) as $query) {
			$units += (int) $db->query(str_replace('GREATEST(', 'MAX(', $query))->fetchColumn();
		}

		return $units;
	};

	$waits = array('access' => PG_ACCESS_WAITS_PAYMENT);
	$cards_sent = array('access' => PG_ACCESS_WAITS_PAYMENT_CARDS_SENT);
	$opened = array('access' => '2026-11-03');

	pg_assert_same(1, $sold(12, array($waits)), 'waits for its payment');
	pg_assert_same(1, $sold(15, array($waits)), 'a gift card that waits');
	pg_assert_same(1, $sold(13, array(array('order' => 3, 'marked' => 1) + $opened)), 'a book of the counter not handed over yet');
	pg_assert_same(0, $sold(13, array(array('order' => 3, 'marked' => 1, 'sent' => 1) + $opened)), 'handed over');
	pg_assert_same(0, $sold(13, array(array('order' => 3) + $opened)), 'handed over with its sale');
	pg_assert_same(1, $sold(12, array($cards_sent)), 'its cards were sent, its access waits');
	pg_assert_same(1, $sold(12, array(array('access' => null))), 'not opened yet');
	pg_assert_same(0, $sold(12, array($opened)), 'opened: an earlier pre-order');
	pg_assert_same(0, $sold(12, array($waits + array('order' => 2))), 'cancelled');
	pg_assert_same(2, $sold(12, array($waits, $opened, $cards_sent, $waits + array('order' => 2))));

	pg_assert_same(2, $sold(12, array($waits + array('product' => 14))), 'two in a bundle that waits for its payment');
	pg_assert_same(0, $sold(12, array($opened + array('product' => 14))), 'and in one that opened');

	pg_assert_same(1, $sold(13, array($opened + array('ship_to' => 5))), 'a printed book nobody sent');
	pg_assert_same(0, $sold(13, array($opened + array('ship_to' => 5, 'sent' => 1))), 'sent');
	pg_assert_same(0, $sold(13, array($opened)), 'no parcel to wait for: a counter sale');
	pg_assert_same(0, $sold(16, array($opened + array('ship_to' => 5))), 'its file opened');
	pg_assert_same(1, $sold(16, array($waits + array('ship_to' => 5))), 'neither opened nor sent');
}

// A part of a set keeps its place whatever it took from the stock: goods that
// came in early would else let more be sold than the limit says.
function test_preorder_limit_sold_counts_every_part_of_a_set()
{
	$db = new PDO('sqlite::memory:');
	$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$db->exec('CREATE TABLE orders (id INT, status TEXT)');
	$db->exec('CREATE TABLE products (id INT, bundle INT)');
	$db->exec('CREATE TABLE order_items (id INT, order_id INT, product_id INT, quantity INT, shipped_quantity INT, preorder_date TEXT, stock_taken INT)');
	$db->exec('CREATE TABLE order_item_components (order_item_id INT, product_id INT, quantity INT, stock_taken INT)');
	$db->exec('INSERT INTO products VALUES (12, 0), (14, 1)');
	$db->exec("INSERT INTO orders VALUES (1, 'complete'), (2, 'complete')");
	// 30 sets with one shirt each, and 30 shirts alone.
	$db->exec("INSERT INTO order_items VALUES (1, 1, 14, 30, 0, '2026-11-20', NULL), (2, 2, 12, 30, 0, '2026-11-20', 0)");
	$db->exec('INSERT INTO order_item_components VALUES (1, 12, 1, NULL)');

	$sold = function ($today) use ($db) {
		return array_map(function ($query) use ($db) {
			return (int) $db->query(str_replace('GREATEST(', 'MAX(', $query))->fetchColumn();
		}, pg_preorder_sold_sql(12, $today, array('parts' => true)));
	};

	pg_assert_same(array(30, 30), $sold('2026-11-10'));

	// 40 come in early: the older order takes 30 of them, the other 10.
	$db->exec('UPDATE order_item_components SET stock_taken = 30');
	$db->exec('UPDATE order_items SET stock_taken = 10 WHERE id = 2');
	pg_assert_same(array(30, 30), $sold('2026-11-10'), 'the goods are here, the places are still taken');
	pg_assert_same(40, pg_preorder_units_left(100, array_sum($sold('2026-11-10')), 0));

	$db->exec('UPDATE order_items SET shipped_quantity = quantity WHERE id = 1');
	pg_assert_same(array(30, 30), $sold('2026-11-10'), 'sent before its day: the same pre-order');
	pg_assert_same(array(30, 0), $sold('2026-11-25'), 'sent, and its day has come: an earlier one');

	$db->exec("UPDATE orders SET status = 'cancelled' WHERE id = 1");
	pg_assert_same(array(30, 0), $sold('2026-11-10'), 'cancelled');
}

// How many of a product may be had: a bundle is stopped by its own limit and
// by those of its products, whole bundles only.
function test_preorder_limit_most()
{
	pg_assert_same(null, pg_preorder_most(array(5 => 1), array()), 'no limit');
	pg_assert_same(3, pg_preorder_most(array(5 => 1), array(5 => 3)));
	pg_assert_same(2, pg_preorder_most(array(9 => 1, 5 => 2, 6 => 1), array(5 => 5, 9 => 4)), 'two each of five left');
	pg_assert_same(0, pg_preorder_most(array(9 => 1, 5 => 2), array(5 => 1)));
}

// A cart's lines share what is left, in their order.
function test_preorder_limit_cart_allowance()
{
	$line = function ($id, $quantity, $units, $minimum = 0) {
		return array('id' => $id, 'quantity' => $quantity, 'minimum' => $minimum, 'units' => $units);
	};

	pg_assert_same(array(1 => 2, 2 => 1), pg_preorder_cart_allowance(array($line(1, 2, array(5 => 1)), $line(2, 4, array(5 => 1))), array(5 => 3)), 'two recipients');
	pg_assert_same(array(1 => 1, 2 => 1), pg_preorder_cart_allowance(array($line(1, 2, array(9 => 1, 5 => 2)), $line(2, 1, array(5 => 1))), array(5 => 3)), 'in a bundle and alone');
	pg_assert_same(array(1 => 0), pg_preorder_cart_allowance(array($line(1, 6, array(5 => 1), 5)), array(5 => 3)), 'fewer left than the least that is sold');
	pg_assert_same(array(1 => 8), pg_preorder_cart_allowance(array($line(1, 8, array(5 => 1))), array()), 'no limit');
}

function test_preorder_limit_sentences()
{
	pg_assert_same('', pg_preorder_wanted_text(null, 9, 0));
	pg_assert_same('', pg_preorder_wanted_text(3, 3, 0));
	pg_assert_same('The pre-order of this product is full.', pg_preorder_wanted_text(0, 1, 0));
	pg_assert_contains('Only 2 can still be pre-ordered', pg_preorder_wanted_text(2, 3, 0));
	pg_assert_contains('your cart holds 1', pg_preorder_wanted_text(2, 2, 1), 'one in the cart, two more asked');
}

// The hold claims pre-order pieces beside stock under one lock a product, in
// id order, and the submit's refusal path needs no line of its own.
function test_preorder_limit_claimed_before_the_payment()
{
	$place = preorder_limit_test_body('includes/fn/stock_holds.php', 'pg_stock_hold_place');

	pg_assert_contains('pg_preorder_order_needs($order_id)', $place);
	pg_assert_contains('pg_preorder_left_now(', $place);
	pg_assert_true(strpos($place, 'GET_LOCK') < strpos($place, 'pg_preorder_left_now('), 'counted under the lock');
	pg_assert_contains('ksort($claims)', preorder_limit_test_body('includes/fn/stock_holds.php', 'pg_stock_hold_claims'), 'one lock order for every checkout');
}

function test_preorder_limit_rows_of_the_claim()
{
	pg_assert_same(array(
		4 => array(2 => 1),
		7 => array(0 => 3, 2 => 5),
		9 => array(0 => 1),
	), pg_stock_hold_claims(array(4 => 1, 7 => 5), 2, array(9 => 1, 7 => 3)), 'with stock locations');

	pg_assert_same(array(7 => array(0 => 5)), pg_stock_hold_claims(array(7 => 5), 0, array(7 => 3)), 'one row without locations');
}

// Every place that sells asks the helper.
function test_preorder_limit_askers()
{
	pg_assert_contains('pg_preorder_cart_check($liveform)', preorder_limit_test_body('includes/fn/ecommerce.php', 'check_inventory'));
	pg_assert_contains('pg_preorder_add_refusal(', preorder_limit_test_source('add_to_cart.php'));
	pg_assert_contains('pg_preorder_add_refusal(', preorder_limit_test_source('catalog_detail.php'));
	pg_assert_contains('pg_preorder_wanted_refusal(', preorder_limit_test_body('includes/local_sale.php', 'local_sale_stock_error'));
	pg_assert_contains('pg_preorder_line_errors(', preorder_limit_test_body('includes/fn/local_order.php', 'pg_local_order_line_errors'));
	pg_assert_contains('pg_preorder_full(', preorder_limit_test_body('includes/fn/product_feeds.php', 'pg_product_feed_availability'));
	pg_assert_contains('preorder_limit', preorder_limit_test_body('product_builder.php', 'pg_pb_render_preorder_row'));
}

// The API takes the limit with a date and refuses it alone.
function test_preorder_limit_api_needs_a_preorder()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/api/product_fields.php');

	if (!defined('PG_API_PANEL')) {
		define('PG_API_PANEL', true);
	}

	require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/products.php');

	foreach (array(array('preorder_limit' => 3), array('preorder_limit' => 3, 'preorder_date' => null)) as $params) {
		$refused = api_products_preorder_read($params);
		pg_assert_same('preorder_limit', $refused['refused']['field'] ?? '');
	}

	pg_assert_same(array(), api_products_preorder_read(array('preorder_limit' => null)), 'no limit asks for nothing');
}

// The copy keeps the limit; the three ways the order form adds a product ask.
function test_preorder_limit_copy_and_order_form()
{
	pg_assert_contains('preorder_limit = ', preorder_limit_test_body('includes/fn/product_copy_parts.php', 'pg_product_copy_parts'));
	pg_assert_same(3, substr_count(preorder_limit_test_source('order_form.php'), 'pg_preorder_add_refusal('));
	pg_assert_contains("'preorder_product_id' => $" . "_vr['preorder_product_id']", preorder_limit_test_source('includes/fn/widgets_catalog.php'));
}

// What a cancelled order takes again when it is restored: the units that were
// not given back, by the same count as the limit's.
function test_preorder_limit_sold_of_one_order_alone()
{
	$db = new PDO('sqlite::memory:');
	$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$db->exec('CREATE TABLE orders (id INT, status TEXT)');
	$db->exec('CREATE TABLE products (id INT, bundle INT)');
	$db->exec('CREATE TABLE order_items (id INT, order_id INT, product_id INT, quantity INT, shipped_quantity INT, preorder_date TEXT)');
	$db->exec('CREATE TABLE order_item_components (order_item_id INT, product_id INT, quantity INT)');
	$db->exec('CREATE TABLE order_returns (id INT, received_at INT, refunded_at INT, status TEXT)');
	$db->exec('CREATE TABLE order_return_items (return_id INT, order_item_id INT, quantity INT)');
	$db->exec('INSERT INTO products VALUES (12, 0), (14, 1)');
	$db->exec("INSERT INTO orders VALUES (1, 'cancelled'), (2, 'complete')");
	// Two sets of two and one alone, a set of them given back before the cancellation.
	$db->exec("INSERT INTO order_items VALUES (1, 1, 14, 2, 0, '2026-11-20'), (2, 1, 12, 1, 0, '2026-11-20'), (3, 2, 12, 9, 0, '2026-11-20')");
	$db->exec('INSERT INTO order_item_components VALUES (1, 12, 2)');
	$db->exec("INSERT INTO order_returns VALUES (1, 0, 5, 'refunded')");
	$db->exec('INSERT INTO order_return_items VALUES (1, 1, 1)');

	$sold = function ($order_id) use ($db) {
		return array_map(function ($query) use ($db) {
			return (int) $db->query(str_replace(array('GREATEST(', ' AS SIGNED'), array('MAX(', ' AS INT'), $query))->fetchColumn();
		}, pg_preorder_sold_sql(12, '2026-11-10', array('returns' => true, 'parts' => true), $order_id));
	};

	pg_assert_same(array(9, 0), $sold(0), 'a cancelled order holds no place');
	pg_assert_same(array(1, 2), $sold(1), 'restored it takes the set that is left and the one alone');
}
