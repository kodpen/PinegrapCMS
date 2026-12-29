<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the orders the unpaid bank transfer sweep (job.php) reads,
 * pg_offline_payment_cancel_sql() run on an in-memory SQLite database: an
 * order the store restored, one paid on arrival at a booking, one sent
 * without a tracking number, one paid while the sweep runs and one whose
 * ticket was used at the door.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The numbers of the orders the sweep reads after $sql ran on a store whose
// order 1 is an unpaid transfer of day 1000, with $facts for the query;
// null without SQLite. Orders placed before 5000 are due.
function offline_payment_sweep_test_read(array $sql, array $facts)
{
	if (!extension_loaded('pdo_sqlite')) {
		return null;
	}

	$pdo = new PDO('sqlite::memory:');
	$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$pdo->exec("CREATE TABLE orders (id INTEGER, order_number INTEGER, payment_method TEXT, paid_at INTEGER, status TEXT, order_date INTEGER, erp_invoice_id INTEGER, erp_on_account INTEGER, total INTEGER)");
	$pdo->exec("CREATE TABLE shipping_tracking_numbers (order_id INTEGER, number TEXT)");
	$pdo->exec("CREATE TABLE order_items (order_id INTEGER, shipped_quantity INTEGER)");
	$pdo->exec("CREATE TABLE audit_log (entity_type TEXT, entity_id INTEGER, action TEXT, created_at INTEGER)");
	$pdo->exec("CREATE TABLE bookings (order_id INTEGER, status TEXT)");
	$pdo->exec("CREATE TABLE event_tickets (id INTEGER, order_id INTEGER, state TEXT, used_at INTEGER)");
	$pdo->exec("CREATE TABLE event_ticket_checkins (ticket_id INTEGER)");
	$pdo->exec("INSERT INTO orders VALUES (1, 1001, 'Offline Payment', 0, 'complete', 1000, 0, 0, 9900), (2, 1002, 'Offline Payment', 0, 'complete', 2000, 0, 0, 9900)");
	$pdo->exec("INSERT INTO order_items VALUES (1, 0), (2, 0)");

	foreach ($sql as $statement) {
		$pdo->exec($statement);
	}

	return array_map('intval', $pdo->query(pg_offline_payment_cancel_sql(5000, true, 50, false, $facts))->fetchAll(PDO::FETCH_COLUMN, 1));
}

// Restore Order took the cancelled order back; the next run of the job read
// it again by its old order date and cancelled it at once.
function test_offline_payment_sweep_counts_a_restored_order_from_its_restore()
{
	$facts = array('restores' => true);
	$read = offline_payment_sweep_test_read(array("INSERT INTO audit_log VALUES ('order', 1, 'restore', 6000)"), $facts);

	if ($read === null) {
		pg_assert_true(true, 'no SQLite here');
		return;
	}

	pg_assert_same(array(1002), $read, 'restored within the days: left alone');
	pg_assert_same(array(1001, 1002), offline_payment_sweep_test_read(array("INSERT INTO audit_log VALUES ('order', 1, 'restore', 4000)"), $facts), 'the days passed again since the restore');
	pg_assert_same(array(1001, 1002), offline_payment_sweep_test_read(array("INSERT INTO audit_log VALUES ('order', 1, 'update', 6000), ('product', 1, 'restore', 6000)"), $facts), 'another change, another record');
	pg_assert_false(strpos(pg_offline_payment_cancel_sql(5000, true, 50), 'audit_log') !== false, 'without the table the query does not name it');
}

// A booking's deposit offered as "Pay on arrival" is an Offline Payment order
// too; no transfer is coming, the customer pays on the day of the booking.
function test_offline_payment_sweep_leaves_a_booking_paid_on_arrival()
{
	$facts = array('bookings' => true);

	foreach (array('held', 'requested', 'confirmed', 'done') as $status) {
		$read = offline_payment_sweep_test_read(array("INSERT INTO bookings VALUES (1, '" . $status . "')"), $facts);

		if ($read === null) {
			pg_assert_true(true, 'no SQLite here');
			return;
		}

		pg_assert_same(array(1002), $read, 'a ' . $status . ' booking keeps its order');
	}

	foreach (array('cancelled', 'no_show') as $status) {
		pg_assert_same(array(1001, 1002), offline_payment_sweep_test_read(array("INSERT INTO bookings VALUES (1, '" . $status . "')"), $facts), 'a ' . $status . ' booking is paid by nobody');
	}

	pg_assert_false(strpos(pg_offline_payment_cancel_sql(5000, true, 50), 'bookings') !== false, 'without the columns the query does not name them');
}

// "Mark as shipped" without a tracking number (the store's own delivery)
// writes the lines' shipped quantities only; the goods are gone all the same.
function test_offline_payment_sweep_leaves_an_order_shipped_without_a_number()
{
	$read = offline_payment_sweep_test_read(array("UPDATE order_items SET shipped_quantity = 1 WHERE order_id = 1"), array());

	if ($read === null) {
		pg_assert_true(true, 'no SQLite here');
		return;
	}

	pg_assert_same(array(1002), $read);
}

// A batch is fifty cancellations, each with its e-mail: an order paid,
// shipped or invoiced after the batch was read is asked again on its turn.
function test_offline_payment_sweep_asks_each_order_again()
{
	$facts = array('order_id' => 1);
	$read = offline_payment_sweep_test_read(array(), $facts);

	if ($read === null) {
		pg_assert_true(true, 'no SQLite here');
		return;
	}

	pg_assert_same(array(1001), $read, 'still due, and no other order');
	pg_assert_same(array(), offline_payment_sweep_test_read(array("UPDATE orders SET paid_at = 5500 WHERE id = 1"), $facts), 'paid meanwhile');
	pg_assert_same(array(), offline_payment_sweep_test_read(array("UPDATE orders SET erp_invoice_id = 9 WHERE id = 1"), $facts), 'invoiced meanwhile');
	pg_assert_same(array(), offline_payment_sweep_test_read(array("INSERT INTO shipping_tracking_numbers VALUES (1, 'TR1')"), $facts), 'shipped meanwhile');

	$job = (string) file_get_contents(PG_FUNCTIONS_DIR . '/job.php');
	$loop = substr($job, (int) strpos($job, 'foreach ((array) $unpaid_orders as $unpaid_order)'), 900);

	pg_assert_contains("array('order_id' => (int) \$unpaid_order['id'])", $loop);
	pg_assert_true(strpos($loop, "'order_id' =>") < strpos($loop, 'process_order_cancellation('), 'asked before the cancellation');
}

// An order whose invoice was written outside Pinegrap is an invoiced order:
// the sweep leaves it, as it leaves one invoiced here.
function test_offline_payment_sweep_leaves_an_order_invoiced_outside()
{
	$marked = array('ALTER TABLE orders ADD erp_invoiced_outside INTEGER NOT NULL DEFAULT 0', 'UPDATE orders SET erp_invoiced_outside = 1 WHERE id = 1');
	$read = offline_payment_sweep_test_read($marked, array('outside' => true));

	if ($read === null) {
		return;
	}

	pg_assert_same(array(1002), $read);
	pg_assert_false(strpos(pg_offline_payment_cancel_sql(5000, true, 50), 'erp_invoiced_outside') !== false, 'before the upgrade the query does not name the column');
	pg_assert_contains("'outside' => pg_schema_has('orders', 'erp_invoiced_outside')", (string) file_get_contents(PG_FUNCTIONS_DIR . '/job.php'), 'the job says when it is there');
}

// A guest let in at the door has had what the order sold, as goods that left
// the shop: the order waits for its money and is not cancelled. A ticket
// nobody came with leaves it as it was.
function test_offline_payment_sweep_leaves_an_order_whose_ticket_was_used()
{
	$facts = array('tickets' => true, 'checkins' => true);
	$read = offline_payment_sweep_test_read(array("INSERT INTO event_tickets VALUES (7, 1, 'used', 3000), (8, 1, 'valid', 0), (9, 2, 'valid', 0)"), $facts);

	if ($read === null) {
		pg_assert_true(true, 'no SQLite here');
		return;
	}

	pg_assert_same(array(1002), $read, 'one of its tickets was used');
	pg_assert_same(array(1002), offline_payment_sweep_test_read(array("INSERT INTO event_tickets VALUES (7, 1, 'valid', 0)", 'INSERT INTO event_ticket_checkins VALUES (7)'), $facts), 'a series ticket stays valid, its entry counts');
	pg_assert_same(array(1001, 1002), offline_payment_sweep_test_read(array("INSERT INTO event_tickets VALUES (7, 1, 'valid', 0)"), $facts), 'nobody came');
	pg_assert_false(strpos(pg_offline_payment_cancel_sql(5000, true, 50), 'event_ticket') !== false, 'without the tables the query does not name them');

	foreach (array('/job.php', '/includes/fn/transfer_cancel_wait.php') as $file) {
		pg_assert_contains("'tickets' => pg_event_tickets_ready(), 'checkins' => pg_event_ticket_checkins_ready()", (string) file_get_contents(PG_FUNCTIONS_DIR . $file), $file . ' says when they are there');
	}
}
