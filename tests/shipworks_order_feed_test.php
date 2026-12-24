<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Source checks on shipworks.php getcount and getorders: the feed counts and
 * sends only orders a warehouse ships (complete or exported), so a cancelled
 * order never reaches ShipWorks as an order to ship, and the move of a sent
 * order from complete to exported leaves an Audit trail line as the order
 * list's exports do. The handler runs on a request and a database, so its
 * shape is checked here.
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

// The source of one action of shipworks.php, from its case to the next one.
function shipworks_order_feed_test_action($action)
{
	$src = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/shipworks.php');
	$start = strpos($src, "case '" . $action . "':");

	pg_assert_true($start !== false, 'the ' . $action . ' action is there');

	$end = strpos($src, "\n    case '", (int) $start + 1);

	return (string) substr($src, (int) $start, ($end === false) ? strlen($src) : $end - $start);
}

// Only complete and exported orders are orders to ship; a cancelled order,
// one whose status was lost ('') and a cart are left out.
function test_shipworks_order_feed_status_sql()
{
	pg_assert_same("(orders.status IN ('complete', 'exported'))", pg_order_to_ship_sql());
	pg_assert_same("(o.status IN ('complete', 'exported'))", pg_order_to_ship_sql('o.status'));
}

// The count and the download take the same orders, so the count ShipWorks is
// told matches what it then downloads (#9142).
function test_shipworks_order_feed_leaves_cancelled_orders_out()
{
	foreach (array('getcount', 'getorders') as $action) {
		$source = shipworks_order_feed_test_action($action);

		pg_assert_true(strpos($source, 'pg_order_to_ship_sql()') !== false, $action . ' takes only orders to ship');
		pg_assert_true(strpos($source, "orders.status != 'incomplete'") === false, $action . ' no longer takes every status but a cart');
	}
}

// An order the download moves from complete to exported gets the same
// Audit trail line as the order list's exports, only when the UPDATE
// changed it (#9138).
function test_shipworks_order_feed_mark_is_audited()
{
	$source = shipworks_order_feed_test_action('getorders');

	pg_assert_true(strpos($source, 'pg_order_export_done($sent_orders, ') !== false, 'the order list\'s own function marks them');

	$status = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/order_status.php');
	$mark = strpos($status, "db(pg_order_export_mark_sql(\$order['id']));");
	$guard = strpos($status, 'if (mysqli_affected_rows(db::$con) > 0)', (int) $mark);
	$audit = strpos($status, "pg_audit('update', 'order', (int) \$order['id'], array('status' => 'complete'), array('status' => 'exported'), pg_audit_label_of('orders', \$order));");

	pg_assert_true($mark !== false, 'the export mark');
	pg_assert_true(($guard !== false) && ($guard > $mark), 'guarded by the rows it changed');
	pg_assert_true(($audit !== false) && ($audit > $guard), 'the audit line after the guard');
}

// The buyer's note is a public note of its own ("customer comments and the
// like" in ShipWorks' schema), on each recipient's order, and none without one.
function test_shipworks_order_feed_carries_the_buyers_note()
{
	$source = shipworks_order_feed_test_action('getorders');

	pg_assert_contains("\$output_buyer_note = pg_order_note(\$order['id']);", $source);
	pg_assert_contains("if (\$output_buyer_note !== '') {", $source);
	pg_assert_contains("'<Note public=\"true\">' . pg_product_feed_xml_text(lang('Buyer\\'s note') . ': ' . \$output_buyer_note) . '</Note>'", $source);
	pg_assert_contains('$output_notes .= $output_buyer_note;', $source);
}

// Every value the endpoint prints goes through the XML text writer: h()
// keeps the control bytes XML 1.0 cannot carry, so one address with a
// vertical tab made the whole download unreadable to ShipWorks, and it
// prints a value with broken UTF-8 as nothing at all.
function test_shipworks_order_feed_values_are_xml_text()
{
	$src = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/shipworks.php');

	pg_assert_same(0, preg_match('/\bh\(/', $src), 'no value is printed with h()');
	pg_assert_true(substr_count($src, 'pg_product_feed_xml_text(') >= 30, 'the values go through the XML text writer');

	pg_assert_same('Main St 1', pg_product_feed_xml_text("Main\x0B St\x1F 1"));
	pg_assert_same('A &amp; B &lt;C&gt; &quot;D&quot; &apos;E&apos;', pg_product_feed_xml_text('A & B <C> "D" \'E\''));
	$broken = pg_product_feed_xml_text("Caf\xE9");
	pg_assert_true((strpos($broken, 'Caf') === 0) && (mb_strlen($broken, 'UTF-8') === 4) && mb_check_encoding($broken, 'UTF-8'), 'broken UTF-8 is replaced, not dropped');
	pg_assert_same('', pg_product_feed_xml_text(null));
}

// ShipWorks downloads by modified time: the orders come oldest change
// first, so the stamp it carries on from is the newest one it was sent.
function test_shipworks_order_feed_sorted_by_modified_time()
{
	$source = shipworks_order_feed_test_action('getorders');

	pg_assert_true(strpos($source, 'ORDER BY orders.last_modified_timestamp ASC, orders.id ASC') !== false, 'oldest change first');
	pg_assert_true(strpos($source, 'ORDER BY orders.order_number ASC') === false, 'not by order number');
}

// Pack and the waves hold an order whose money is not in; the feed sends it,
// so it says so to whoever ships from the feed.
function test_shipworks_order_feed_names_an_unpaid_order()
{
	$src = shipworks_order_feed_test_action('getorders');

	pg_assert_contains('pg_pick_payment_ready_sql()', $src);
	pg_assert_contains("if (empty(\$order['payment_ready'])) {", $src);
	pg_assert_contains('<Note>Payment has not been received yet.</Note>', $src);
}
