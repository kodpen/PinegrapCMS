<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a box renewed month after month
 * (includes/fn/subscription_renewal.php): the renewal order carries the
 * answers and the shipping method the packer reads, and a price change is
 * told only when a payment is left to charge it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function monthly_box_year_test_order_write()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/subscription_renewal.php');
	$start = strpos($source, 'function pg_subscription_renewal_order_write(');

	return substr($source, $start, strpos($source, "\n}\n", $start) - $start);
}

// The first order's line 9001 to recipient 31, its answers and those of other
// lines and recipients.
function monthly_box_year_test_answers()
{
	$pdo = new PDO('sqlite::memory:');
	$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$pdo->exec("CREATE TABLE form_data (id INTEGER PRIMARY KEY, form_id INT DEFAULT 0, form_field_id INT DEFAULT 0, data TEXT,
		file_id INT DEFAULT 0, order_id INT DEFAULT 0, order_item_id INT DEFAULT 0, quantity_number INT DEFAULT 0,
		name TEXT DEFAULT '', type TEXT DEFAULT 'standard', ship_to_id INT DEFAULT 0)");
	$add = $pdo->prepare("INSERT INTO form_data (form_field_id, data, file_id, order_id, order_item_id, quantity_number, name, type, ship_to_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");

	foreach (array(
		array(3, 'Whole bean', 0, 501, 9001, 1, 'grind', 'standard', 0),
		array(3, 'Espresso', 0, 501, 9001, 2, 'grind', 'standard', 0),
		array(4, '', 88, 501, 9001, 1, 'label', 'standard', 0),
		array(3, 'Filter', 0, 501, 9002, 1, 'grind', 'standard', 0),
		array(7, 'Leave with the neighbour', 0, 501, 0, 0, 'door', 'standard', 31),
		array(7, 'Ring twice', 0, 501, 0, 0, 'door', 'standard', 32),
		array(9, 'How did you hear of us', 0, 501, 0, 0, 'source', 'standard', 0),
	) as $row) {
		$add->execute($row);
	}

	return $pdo;
}

// The grind and the gift note were kept on the first order only: from the
// second box on the packer read nothing.
function test_monthly_box_renewal_carries_the_answers()
{
	$pdo = monthly_box_year_test_answers();
	$copy = $pdo->prepare(pg_subscription_renewal_answers_sql());
	$copy->execute(pg_subscription_renewal_answers_params(array('id' => '9001', 'ship_to_id' => '31'), 502, 41, 9101));

	pg_assert_same(array(
		'9101|1|0|3|grind|Whole bean|0',
		'9101|2|0|3|grind|Espresso|0',
		'9101|1|0|4|label||88',
		'0|0|41|7|door|Leave with the neighbour|0',
	), $pdo->query("SELECT order_item_id || '|' || quantity_number || '|' || ship_to_id || '|' || form_field_id || '|' || name || '|' || data || '|' || file_id
		FROM form_data WHERE order_id = 502 ORDER BY id")->fetchAll(PDO::FETCH_COLUMN), 'the line\'s and the recipient\'s, no other\'s');

	$pdo = monthly_box_year_test_answers();
	$copy = $pdo->prepare(pg_subscription_renewal_answers_sql());
	$copy->execute(pg_subscription_renewal_answers_params(array('id' => '9002', 'ship_to_id' => '0'), 503, 0, 9102));
	pg_assert_same(array('Filter'), $pdo->query('SELECT data FROM form_data WHERE order_id = 503')->fetchAll(PDO::FETCH_COLUMN), 'a line without a recipient');

	$write = monthly_box_year_test_order_write();
	$copied = strpos($write, 'db_q(pg_subscription_renewal_answers_sql(), pg_subscription_renewal_answers_params($item, $order_id, $ship_to_id, $line_id))');
	pg_assert_true($copied !== false, 'the order is written with them');
	pg_assert_true($copied < strpos($write, 'pg_order_complete($order_id'), 'before the receipt and the webhooks read the order');
}

// Without its method a recipient has no ship date: the box was on no day's
// packing, over a holiday as on a working day.
function test_monthly_box_renewal_keeps_the_shipping_method()
{
	$write = monthly_box_year_test_order_write();

	pg_assert_same(1, preg_match("/\\\$copied = '([^']+)'/", $write, $found));
	$columns = explode(', ', $found[1]);
	pg_assert_true(in_array('shipping_method_id', $columns, true), 'the ship date is counted by it');
	pg_assert_true(in_array('shipping_method_code', $columns, true), 'the packer reads it');

	foreach (array('arrival_date', 'shipping_cost', 'original_shipping_cost', 'offer_id', 'ship_date', 'delivery_date', 'packages') as $column) {
		pg_assert_false(in_array($column, $columns, true), $column . ' is the first parcel\'s own');
	}
}
