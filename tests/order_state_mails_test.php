<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the e-mails that follow an order's state
 * (includes/fn/order_state_mails.php): a cancelled order's waiting automatic
 * e-mails stop and start again with a restore, a restore tells the customer
 * the cancellation wrote to, and an order paid after its shipment is asked
 * for a review. The statements run on SQLite.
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

if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/order_state_mails.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_state_mails.php');
}

function order_state_mails_test_source($name)
{
	$function = new ReflectionFunction($name);
	$lines = explode("\n", pg_test_read_source($function->getFileName()));

	return implode("\n", array_slice($lines, $function->getStartLine() - 1, $function->getEndLine() - $function->getStartLine() + 1));
}

// Order 9's e-mails, and one of order 8. Null without SQLite.
function order_state_mails_test_pdo()
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return null;
	}

	$pdo = new PDO('sqlite::memory:');
	$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$pdo->exec("CREATE TABLE email_campaigns (id INTEGER, action TEXT, order_id INTEGER, status TEXT, start_time TEXT, last_modified_user_id INTEGER, last_modified_timestamp INTEGER)");
	$pdo->exec("INSERT INTO email_campaigns VALUES
		(1, 'order_completed', 9, 'ready', '2026-12-05 09:00:00', 0, 10),
		(2, 'product_ordered', 9, 'ready', '2026-12-06 09:00:00', 0, 10),
		(3, 'order_shipped', 9, 'ready', '2026-12-07 09:00:00', 0, 10),
		(4, 'order_delivered', 9, 'ready', '2026-12-08 09:00:00', 0, 10),
		(5, 'order_shipped', 9, 'complete', '2026-12-01 09:00:00', 0, 10),
		(6, 'order_completed', 9, 'paused', '2026-12-09 09:00:00', 3, 20),
		(7, 'product_ordered', 9, 'cancelled', '2026-12-09 09:00:00', 3, 30),
		(8, 'order_review_request', 9, 'ready', '2026-12-09 09:00:00', 0, 10),
		(9, 'order_abandoned', 9, 'ready', '2026-12-09 09:00:00', 0, 10),
		(10, 'order_completed', 8, 'ready', '2026-12-09 09:00:00', 0, 10),
		(11, 'order_completed', 0, 'ready', '2026-12-09 09:00:00', 0, 10)");

	return $pdo;
}

function order_state_mails_test_ids($pdo, $status)
{
	$ids = $pdo->query("SELECT id FROM email_campaigns WHERE status = '" . $status . "' ORDER BY id")->fetchAll(PDO::FETCH_COLUMN);

	return array_map('intval', $ids);
}

function test_order_state_mails_stop_with_a_cancel_and_start_with_a_restore()
{
	$pdo = order_state_mails_test_pdo();

	if ($pdo === null) {
		pg_assert_true(true, 'SQLite is not available here');
		return;
	}

	$times = $pdo->query('SELECT id, start_time FROM email_campaigns ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR);
	$all = pg_order_state_mails_true_actions(array('shipped' => true, 'delivered' => true));

	$pdo->exec(pg_order_state_mails_withdraw_sql(9, 1000, 3));
	pg_assert_same(array(1, 2, 3, 4, 7), order_state_mails_test_ids($pdo, 'cancelled'), 'what waited for the order, beside the one stopped by hand');
	pg_assert_same(array(6), order_state_mails_test_ids($pdo, 'paused'), 'a paused one stays paused');
	pg_assert_same(array(8, 9, 10, 11), order_state_mails_test_ids($pdo, 'ready'), 'other rules, another order, no order');

	$pdo->exec(pg_order_state_mails_resume_sql(9, 1000, $all, 3, 2000));
	pg_assert_same(array(1, 2, 3, 4, 8, 9, 10, 11), order_state_mails_test_ids($pdo, 'ready'), 'back with the restore');
	pg_assert_same(array(7), order_state_mails_test_ids($pdo, 'cancelled'), 'the one stopped by hand stays stopped');
	pg_assert_same($times, $pdo->query('SELECT id, start_time FROM email_campaigns ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR), 'each at its own time');
}

// Cancelled, restored, one e-mail goes out, cancelled and restored again.
function test_order_state_mails_never_go_twice()
{
	$pdo = order_state_mails_test_pdo();

	if ($pdo === null) {
		pg_assert_true(true, 'SQLite is not available here');
		return;
	}

	$all = pg_order_state_mails_true_actions(array('shipped' => true, 'delivered' => true));
	$rows = (int) $pdo->query('SELECT COUNT(*) FROM email_campaigns')->fetchColumn();

	$pdo->exec(pg_order_state_mails_withdraw_sql(9, 1000, 3));
	$pdo->exec(pg_order_state_mails_resume_sql(9, 1000, $all, 3, 2000));
	$pdo->exec("UPDATE email_campaigns SET status = 'complete' WHERE id = 1");
	$pdo->exec(pg_order_state_mails_withdraw_sql(9, 3000, 3));
	pg_assert_same(array(1, 5), order_state_mails_test_ids($pdo, 'complete'), 'what went out stays sent');

	$pdo->exec(pg_order_state_mails_resume_sql(9, 1000, $all, 3, 4000));
	pg_assert_same(array(2, 3, 4, 7), order_state_mails_test_ids($pdo, 'cancelled'), 'the first cancellation is over');

	$pdo->exec(pg_order_state_mails_resume_sql(9, 3000, $all, 3, 4000));
	pg_assert_same(array(1, 5), order_state_mails_test_ids($pdo, 'complete'), 'and is not started again');
	pg_assert_same(array(2, 3, 4, 8, 9, 10, 11), order_state_mails_test_ids($pdo, 'ready'));
	pg_assert_same($rows, (int) $pdo->query('SELECT COUNT(*) FROM email_campaigns')->fetchColumn(), 'no e-mail is made anew');
}

function test_order_state_mails_say_only_what_is_still_true()
{
	pg_assert_same(array('order_completed', 'product_ordered', 'order_shipped', 'order_delivered'), pg_order_state_mails_true_actions(array('shipped' => true, 'delivered' => true)));
	pg_assert_same(array('order_completed', 'product_ordered', 'order_shipped'), pg_order_state_mails_true_actions(array('shipped' => true, 'delivered' => false)), 'the delivery was taken back');
	pg_assert_same(array('order_completed', 'product_ordered'), pg_order_state_mails_true_actions(array('shipped' => false, 'delivered' => false)), 'so was the shipment');
}

function test_order_state_mails_restore_writes_to_whom_the_cancellation_wrote()
{
	$order = array('id' => 9, 'status' => 'complete', 'type' => '');

	pg_assert_true(pg_order_state_restored_mail_due($order, true, 'ada@example.com'));
	pg_assert_true(pg_order_state_restored_mail_due(array('status' => 'exported') + $order, true, 'ada@example.com'), 'restored to exported');
	pg_assert_false(pg_order_state_restored_mail_due($order, false, 'ada@example.com'), 'the shop mails no cancellation');
	pg_assert_false(pg_order_state_restored_mail_due(array('type' => 'marketplace') + $order, true, 'ada@example.com'), 'the marketplace tells its buyer');
	pg_assert_false(pg_order_state_restored_mail_due($order, true, ''), 'nobody to write to');
	pg_assert_false(pg_order_state_restored_mail_due(array('status' => 'cancelled') + $order, true, 'ada@example.com'), 'cancelled again');
}

function test_order_state_mails_know_a_cancellation_mail_that_did_not_go()
{
	$pdo = order_state_mails_test_pdo();

	if ($pdo === null) {
		pg_assert_true(true, 'SQLite is not available here');
		return;
	}

	$pdo->exec("CREATE TABLE mail_outbox (created_at INTEGER, status TEXT, subject TEXT, properties TEXT)");
	$add = $pdo->prepare('INSERT INTO mail_outbox VALUES (?, ?, ?, ?)');
	$asked = function () use ($pdo) {
		return (bool) $pdo->query(pg_order_state_cancel_mail_refused_sql(9, 1000, 'Cancelled 1004'))->fetchColumn();
	};
	$source = json_encode(array('source' => 'order:9'));

	$add->execute(array(1000, 'sent', 'Cancelled 1004', $source));
	$add->execute(array(1000, 'queued', 'Cancelled 1004', $source));
	$add->execute(array(1000, 'failed', 'Receipt 1004', $source));
	$add->execute(array(1000, 'failed', 'Cancelled 1004', json_encode(array('source' => 'order:91'))));
	$add->execute(array(900, 'failed', 'Cancelled 1004', $source));
	pg_assert_false($asked(), 'sent, waiting, another mail, another order, an earlier cancellation');

	$add->execute(array(1001, 'failed', 'Cancelled 1004', $source));
	pg_assert_true($asked(), 'the customer never heard of the cancellation');
}

function test_order_state_mails_restore_mail_body()
{
	$body = pg_order_state_restored_mail_body(array('customer' => 'Ada <b>', 'order_number' => '1004', 'from_name' => 'Shop & Co'));

	pg_assert_contains('#1004', $body);
	pg_assert_contains('Ada &lt;b&gt;', $body);
	pg_assert_contains('Shop &amp; Co', $body);
	pg_assert_contains(h(lang('You do not need to order again.')), $body, 'an order that came back whole');
	pg_assert_same($body, pg_order_state_restored_mail_body(array('customer' => 'Ada <b>', 'order_number' => '1004', 'from_name' => 'Shop & Co', 'missing' => array('items' => array(), 'sentences' => array()))), 'nothing missing: the text as it was');
}

// What is missing stands where the customer was told not to order again.
function test_order_state_mails_restore_mail_names_what_is_missing()
{
	$mail = array('customer' => 'Ada', 'order_number' => '1004', 'from_name' => 'Shop');
	$items = array(array('name' => 'Lamp <5 W', 'units' => 2), array('name' => 'Harvest 3 May', 'units' => 1));
	$again = h(lang('You do not need to order again.'));

	$body = pg_order_state_restored_mail_body($mail + array('missing' => array('items' => $items, 'sentences' => array())));
	pg_assert_contains('<li>Lamp &lt;5 W × 2</li><li>Harvest 3 May × 1</li>', $body);
	pg_assert_false(strpos($body, $again) !== false, 'units missing');
	pg_assert_contains('your order stands', $body, 'the order stands all the same');

	$body = pg_order_state_restored_mail_body($mail + array('missing' => array('items' => array(), 'sentences' => array('Your booking stays cancelled: Fitting.'))));
	pg_assert_contains('>Your booking stays cancelled: Fitting.</p>', $body);
	pg_assert_false(strpos($body, '<ul') !== false, 'no empty list');
	pg_assert_false(strpos($body, $again) !== false, 'a booking that stays cancelled');
}

// Read from what the restore found, in a process of its own.
function test_order_state_mails_restore_missing_read()
{
	$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/order_restored_missing_run.php') . ' 2>&1');
	$parts = explode('@@RESULT@@', $output);
	$seen = (count($parts) === 2) ? json_decode($parts[1], true) : null;

	if (!is_array($seen) || (trim($parts[0]) !== '')) {
		throw new Exception('The helper failed: ' . $output);
	}

	$whole = array('items' => array(), 'sentences' => array());
	pg_assert_same($whole, $seen['nothing found'], 'nothing missing');
	pg_assert_same($whole, $seen['all there'], 'stock enough, places free, the booking kept');
	pg_assert_same(array('items' => array(array('name' => 'tr:Lamp', 'units' => 2)), 'sentences' => array()), $seen['stock'], 'the units missing, not what the shop has; no location');
	pg_assert_same(array(array('name' => 'tr:Harvest 3 May 10:00 – 12:00', 'units' => 3)), $seen['places']['items']);
	pg_assert_same(array('Your booking stays cancelled: tr:Fitting · 3 May.'), $seen['booking']['sentences']);
	pg_assert_same(array('Your subscription to tr:Wax club is not started again.'), $seen['subscription']['sentences']);
	pg_assert_same(array('Your subscriptions to tr:Wax club, tr:Tea club are not started again.'), $seen['two of them']['sentences'], 'one sentence');
	pg_assert_same($whole, $seen['ended before'], 'stopped before this cancellation: nothing said');
	pg_assert_same(array(2, 2), array(count($seen['all']['items']), count($seen['all']['sentences'])), 'all of them, each once');
}

function test_order_state_mails_shipped_mail_that_stands()
{
	$pdo = order_state_mails_test_pdo();

	if ($pdo === null) {
		pg_assert_true(true, 'SQLite is not available here');
		return;
	}

	pg_assert_same(1, (int) $pdo->query(pg_order_state_shipped_mail_sql(9))->fetchColumn(), 'told of the shipment');
	pg_assert_same(false, $pdo->query(pg_order_state_shipped_mail_sql(8))->fetchColumn(), 'shipped without telling the customer');
	$pdo->exec("UPDATE email_campaigns SET status = 'cancelled' WHERE action = 'order_shipped'");
	pg_assert_same(false, $pdo->query(pg_order_state_shipped_mail_sql(9))->fetchColumn(), 'the e-mail was withdrawn');
}

function test_order_state_mails_are_wired()
{
	$cancel = order_state_mails_test_source('process_order_cancellation_locked');
	$guard = strpos($cancel, 'mysqli_affected_rows(db::$con) < 1');
	pg_assert_true(strpos($cancel, 'pg_order_state_mails_withdraw($order_id, $now)') > $guard, 'by the request that cancelled the order, with its own clock read');

	$restore = order_state_mails_test_source('pg_order_restore_cancelled_locked');
	$guard = strpos($restore, 'mysqli_affected_rows(db::$con) < 1');
	pg_assert_true(strpos($restore, 'pg_order_state_mails_restored($order_id, ') > $guard, 'by the request that restored it');
	pg_assert_true(strpos($restore, "pg_order_state_mails_restored(\$order_id, \$cancelled_order['cancelled_at'] ?? 0, \$found)") > strpos($restore, "\$found['stock'] = "), 'with what the stock really gave');

	pg_assert_contains('pg_order_state_review_on_payment($order_id)', order_state_mails_test_source('pg_order_paid_steps'));
	pg_assert_contains("'order_id' => ", order_state_mails_test_source('pg_order_complete_campaigns'), 'Order Completed names its order');
	pg_assert_contains("'order_id' => ", order_state_mails_test_source('pg_order_complete_line_campaigns'), 'so does Product Ordered');
	pg_assert_contains('pg_order_state_restored_unsent($order_id)', pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/order_restore_said.php'), 'the screen says it did not go');
}
