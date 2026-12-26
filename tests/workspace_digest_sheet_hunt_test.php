<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the daily digest's sheet laid against the screens a person
 * opens to check it (includes/workspace/digest_sheet.php,
 * digest_sheet_ahead.php, digest_ai.php): a young site's usual day, a flow
 * run that failed late, orders paid late or not yet, mail nobody can
 * answer, a private channel's words, long lists and names, two screens
 * queueing at once.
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

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');

// Two weeks of figures are no four weeks: the days before the first one kept
// are not zeros, or every day of a young site stands far above its usual.
function test_workspace_digest_sheet_young_site_has_no_usual_day()
{
	$days = array(mktime(0, 0, 0, 12, 21, 2026));

	for ($week = 1; $week <= 4; $week++) {
		$days[] = strtotime('-' . (7 * $week) . ' days', $days[0]);
	}

	pg_assert_false(ws_digest_sheet_days_kept($days, mktime(9, 30, 0, 12, 8, 2026)), 'figures begin two weeks ago');
	pg_assert_true(ws_digest_sheet_days_kept($days, mktime(9, 30, 0, 11, 22, 2026)), 'they begin the day before the first compared');
	pg_assert_true(ws_digest_sheet_days_kept($days, mktime(0, 0, 0, 11, 23, 2026)), 'or at its midnight');
	pg_assert_false(ws_digest_sheet_days_kept($days, mktime(9, 30, 0, 11, 23, 2026)), 'begun in the middle of it: not a whole day');
	pg_assert_false(ws_digest_sheet_days_kept($days, 0), 'nothing kept');
}

// A run that waited days and failed this morning failed today: it is read by
// its end, in the query, so the rest of the site's failures are not read.
function test_workspace_digest_sheet_flow_runs_read_by_their_end()
{
	pg_assert_same(array("updated_at >= '1000'", "finished_at >= '1000'"), ws_flow_runs_finished_where(1000), 'ended since');
	pg_assert_same(array(), ws_flow_runs_finished_where(0), 'no bound asked');

	$pages = array(
		0  => array('rows' => array(array('id' => 90, 'flow_id' => 2), array('id' => 80, 'flow_id' => 2)), 'next' => 80),
		80 => array('rows' => array(array('id' => 70, 'flow_id' => 2), array('id' => 60, 'flow_id' => 1)), 'next' => null),
	);
	$asked = array();
	$tally = ws_digest_sheet_flow_tally(function ($before) use ($pages, &$asked) {
		$asked[] = $before;

		return $pages[$before];
	}, 10);

	pg_assert_same(array(0, 80), $asked, 'every page is read');
	pg_assert_same(array(2 => 3, 1 => 1), $tally['counts'], 'a flow behind a noisy one is still told of');
	pg_assert_same(90, $tally['newest'][2]['id'], 'the newest run of a flow');
	pg_assert_false($tally['more'], 'all were counted');

	$tally = ws_digest_sheet_flow_tally(function ($before) use ($pages) {
		return $pages[$before];
	}, 1);

	pg_assert_true($tally['more'], 'stopped before the last page');
	pg_assert_contains(': 2 or more runs failed since yesterday', ws_digest_sheet_flow_rows(array(array('id' => 2, 'name' => 'Noisy', 'runs' => 2, 'box' => '', 'more' => true)))[0]['facts'], 'the count says it is not whole');
}

// The shop's orders in SQLite, with the queries' own columns.
function workspace_digest_sheet_hunt_test_shop($orders)
{
	$db = new PDO('sqlite::memory:');
	$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$db->exec("CREATE TABLE orders (id INTEGER PRIMARY KEY, status TEXT, type TEXT DEFAULT 'online', payment_method TEXT, transaction_id TEXT, paid_at INT, total INT, gift_card_short INT, erp_on_account INT DEFAULT 0, order_date INT)");
	$db->exec('CREATE TABLE ship_tos (id INTEGER PRIMARY KEY, order_id INT, complete INT)');
	$db->exec('CREATE TABLE order_items (id INTEGER PRIMARY KEY, order_id INT, ship_to_id INT, quantity INT, shipped_quantity INT, show_shipped_quantity INT DEFAULT 1)');
	$db->exec('CREATE TABLE shipping_tracking_numbers (id INTEGER PRIMARY KEY, order_id INT, ship_to_id INT, number TEXT, status TEXT, source TEXT, delivered_at INT, status_at INT DEFAULT 0, shipped_at INT DEFAULT 0)');

	foreach ($orders as $order) {
		$db->prepare('INSERT INTO orders (id, status, payment_method, transaction_id, paid_at, total, gift_card_short, order_date) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')->execute($order);
	}

	return $db;
}

// A parcel of an order: one line of two pieces, so many of them shipped.
function workspace_digest_sheet_hunt_test_parcel($db, $order_id, $shipped)
{
	$db->exec('INSERT INTO ship_tos (order_id, complete) VALUES (' . (int) $order_id . ', 1)');
	$db->exec('INSERT INTO order_items (order_id, ship_to_id, quantity, shipped_quantity) VALUES (' . (int) $order_id . ', ' . (int) $db->lastInsertId() . ', 2, ' . (int) $shipped . ')');
}

// The ids a list's first query gives, and what its count says.
function workspace_digest_sheet_hunt_test_read($db, $sql)
{
	return array(array_map('intval', $db->query($sql['rows'])->fetchAll(PDO::FETCH_COLUMN)), (int) $db->query($sql['count'])->fetchColumn());
}

// The payment rows are the orders list's Awaiting payment: a part the gift
// cards left unpaid waits, an order of nothing does not.
function test_workspace_digest_sheet_payments_as_the_orders_list()
{
	$now = 100 * 86400;
	$known = array('paid' => true, 'short' => true);
	$sql = ws_digest_sheet_payments_sql($now, $known);

	foreach ($sql as $query) {
		pg_assert_contains(pg_order_list_quick_sql('awaiting_payment', date('Y-m-d', $now), true, false, true), $query, 'the list\'s own condition');
	}

	$db = workspace_digest_sheet_hunt_test_shop(array(
		array(1, 'complete', 'Offline Payment', '', 0, 3000, 0, $now - 5 * 86400),
		array(2, 'complete', 'Offline Payment', '', 0, 0, 0, $now - 5 * 86400),
		array(3, 'complete', 'Credit/Debit Card', 'x', $now - 5 * 86400, 3000, 500, $now - 4 * 86400),
		array(4, 'cancelled', 'Offline Payment', '', 0, 3000, 0, $now - 5 * 86400),
		array(5, 'complete', 'Offline Payment', '', 0, 3000, 0, $now - 3600),
		array(6, 'complete', 'Offline Payment', '', 0, 3000, 0, $now - 40 * 86400),
		array(7, 'exported', 'PayPal Checkout', '', 0, 3000, 0, $now - 3 * 86400),
	));

	pg_assert_same(array(array(1, 3, 7), 3), workspace_digest_sheet_hunt_test_read($db, $sql), 'over a day, within a month, money owed');
	pg_assert_same(array(), ws_digest_sheet_payments_sql($now, array('paid' => false, 'short' => false)), 'nothing known to be unpaid before the columns');

	// Paid at the door: waited for with its parcel, then as a payment.
	workspace_digest_sheet_hunt_test_parcel($db, 1, 0);
	$scope = array('since' => $now - 30 * 86400, 'sql' => '');
	pg_assert_same(array(array(3, 7), 2), workspace_digest_sheet_hunt_test_read($db, ws_digest_sheet_payments_sql($now, $known + array('cod' => true, 'on_account' => true, 'scope' => $scope))), 'not while its parcel is here');
	$db->exec('UPDATE order_items SET shipped_quantity = 2');
	pg_assert_same(array(array(1, 3, 7), 3), workspace_digest_sheet_hunt_test_read($db, ws_digest_sheet_payments_sql($now, $known + array('cod' => true, 'on_account' => true, 'scope' => $scope))), 'shipped and not paid');
}

// "Paid and not shipped" is told of paid orders alone, from the day the
// money came.
function test_workspace_digest_sheet_shipping_waits_from_the_payment()
{
	$now = mktime(10, 0, 0, 12, 21, 2026); // a Monday
	$old = mktime(9, 0, 0, 12, 10, 2026);
	$later = mktime(9, 0, 0, 12, 15, 2026);
	$db = workspace_digest_sheet_hunt_test_shop(array(
		array(1, 'complete', 'Credit/Debit Card', 'x', $later, 3000, 0, $old),
		array(2, 'complete', 'Credit/Debit Card', 'x', $old + 60, 3000, 0, $old + 60),
		array(3, 'complete', 'Offline Payment', '', $now - 3600, 3000, 0, $old),
		array(4, 'complete', 'PayPal Checkout', '', 0, 3000, 0, $old),
		array(5, 'complete', 'Offline Payment', '', 0, 3000, 0, $old),
		array(6, 'complete', 'Offline Payment', '', 0, 3000, 0, $now - 3600),
		array(7, 'complete', 'Credit/Debit Card', 'x', $old, 3000, 0, $old),
		array(8, 'cancelled', 'Credit/Debit Card', 'x', $old, 3000, 0, $old),
		array(9, 'complete', 'Credit/Debit Card', 'x', $old, 3000, 0, $now - 60 * 86400),
	));

	// Two addresses are one order; the seventh is shipped.
	foreach (array(1, 1, 2, 3, 4, 5, 6, 8, 9) as $id) {
		workspace_digest_sheet_hunt_test_parcel($db, $id, 1);
	}

	workspace_digest_sheet_hunt_test_parcel($db, 7, 2);
	$known = array('paid' => true, 'short' => true, 'cod' => true, 'on_account' => true, 'scope' => array('since' => $now - 30 * 86400, 'sql' => ''));
	$sql = ws_digest_sheet_shipping_sql('shipping', $now, $known);

	pg_assert_same(array(array(2, 1), 2), workspace_digest_sheet_hunt_test_read($db, $sql), 'the longest wait first; not the transfer that came today, nor the one not paid');
	pg_assert_same($later, (int) $db->query($sql['rows'])->fetchAll(PDO::FETCH_ASSOC)[1]['since'], 'it waits from its payment');

	$cod = ws_digest_sheet_shipping_sql('cod', $now, $known);
	pg_assert_same(array(array(5), 1), workspace_digest_sheet_hunt_test_read($db, $cod), 'paid at the door: not shipped, never "paid"');
	pg_assert_contains('To be paid on delivery and not shipped', ws_digest_sheet_order_rows('cod', $db->query($cod['rows'])->fetchAll(PDO::FETCH_ASSOC), $now)[0]['facts'], 'in its own words');

	// Put on the customer's account: sent unpaid too, in words of its own, and
	// a payment to wait for only once it is sent.
	$account = ws_digest_sheet_shipping_sql('account', $now, $known);
	pg_assert_same(array(array(), 0), workspace_digest_sheet_hunt_test_read($db, $account), 'none is on the account');
	$waited = workspace_digest_sheet_hunt_test_read($db, ws_digest_sheet_payments_sql($now, $known))[0];
	$db->exec('UPDATE orders SET erp_on_account = 1 WHERE id = 5');
	pg_assert_same(array(array(5), 1), workspace_digest_sheet_hunt_test_read($db, $account));
	pg_assert_same(array(array(), 0), workspace_digest_sheet_hunt_test_read($db, $cod), 'and no cash on delivery');
	pg_assert_same($waited, workspace_digest_sheet_hunt_test_read($db, ws_digest_sheet_payments_sql($now, $known))[0], 'its payment is not waited for while it is to ship');
	pg_assert_contains('Put on the customer\'s account and not shipped', ws_digest_sheet_order_rows('account', array(array('id' => 5, 'since' => 0)), $now)[0]['facts']);
	$db->exec('UPDATE orders SET erp_on_account = 0 WHERE id = 5');

	// A parcel with a number left, whatever quantity was typed.
	$db->exec("INSERT INTO shipping_tracking_numbers (order_id, ship_to_id, number, status, source, delivered_at) SELECT 2, id, 'T2', 'created', 'panel', 0 FROM ship_tos WHERE order_id = 2");
	pg_assert_same(array(array(1), 1), workspace_digest_sheet_hunt_test_read($db, $sql), 'an order whose parcel left waits for nobody');
	$db->exec('DELETE FROM shipping_tracking_numbers');
	pg_assert_contains(pg_order_list_quick_sql('to_ship', date('Y-m-d', $now), true, false, true, true, true), $sql['rows'], 'the orders list\'s own condition');

	$known = array('paid' => false, 'cod' => true) + $known;
	pg_assert_same(array(array(1, 3, 4, 5, 2), 5), workspace_digest_sheet_hunt_test_read($db, ws_digest_sheet_shipping_sql('shipping', $now, $known)), 'before the column: from the order\'s day');
	pg_assert_same(array(array(), 0), workspace_digest_sheet_hunt_test_read($db, ws_digest_sheet_shipping_sql('cod', $now, $known)), 'and none known to be unpaid');
}

// An advance order is not late the morning its goods come out: it waits from
// that day, as the Operations Desk counts it.
function test_workspace_digest_sheet_advance_orders_wait_from_their_day()
{
	$now = mktime(10, 0, 0, 12, 21, 2026); // a Monday
	$old = mktime(9, 0, 0, 12, 1, 2026);
	$db = workspace_digest_sheet_hunt_test_shop(array(
		array(1, 'complete', 'Credit/Debit Card', 'x', $old, 3000, 0, $old),
		array(2, 'complete', 'Credit/Debit Card', 'x', $old, 3000, 0, $old),
		array(3, 'complete', 'Credit/Debit Card', 'x', $old, 3000, 0, $old),
	));
	$out = array(1 => $old, 2 => mktime(0, 0, 0, 12, 14, 2026), 3 => mktime(0, 0, 0, 12, 21, 2026));

	foreach (array_keys($out) as $id) {
		workspace_digest_sheet_hunt_test_parcel($db, $id, 0);
	}

	$known = array('paid' => true, 'short' => true, 'cod' => true, 'on_account' => true, 'scope' => array('since' => $now - 30 * 86400, 'sql' => ''),
		'begins' => '(CASE orders.id WHEN 2 THEN ' . $out[2] . ' WHEN 3 THEN ' . $out[3] . ' ELSE orders.order_date END)');
	$sql = ws_digest_sheet_shipping_sql('shipping', $now, $known);

	pg_assert_same(array(array(1, 2), 2), workspace_digest_sheet_hunt_test_read($db, $sql), 'not the one whose goods came out today');
	pg_assert_same($out[2], (int) $db->query($sql['rows'])->fetchAll(PDO::FETCH_ASSOC)[1]['since'], 'it waits from the day its goods were out');
	pg_assert_contains("\$known['begins'] = pg_preorder_order_waiting_since_sql(", pg_test_function_source('ws_digest_sheet_orders'), 'the Operations Desk\'s own day');
}

// The queries lay the time against one midnight; it is the working days'
// own rule, whatever the weekday.
function test_workspace_digest_sheet_two_working_days_as_counted()
{
	for ($day = 14; $day <= 21; $day++) {
		$now = mktime(10, 0, 0, 12, $day, 2026);
		$before = ws_digest_sheet_two_working_days($now);

		for ($hours = 0; $hours <= 240; $hours++) {
			$since = $now - $hours * 3600;

			if (($since < $before) !== (ws_digest_sheet_working_days($since, $now) > 2)) {
				pg_assert_same(date('D Y-m-d H:i', $since), date('D Y-m-d H:i', $before), 'on ' . date('D', $now));

				return;
			}
		}
	}

	pg_assert_same(mktime(0, 0, 0, 12, 16, 2026), ws_digest_sheet_two_working_days(mktime(10, 0, 0, 12, 21, 2026)), 'on a Monday: before Wednesday');
}

// Mail kept in an archived channel, or of a mailbox since removed, can be
// answered by nobody and would wait on the sheet for ever.
function test_workspace_digest_sheet_mail_somebody_can_answer()
{
	$channels = array(7 => array('id' => 7, 'archived_at' => 0), 8 => array('id' => 8, 'archived_at' => 1700000000), 9 => null);

	pg_assert_same(array(7), ws_digest_sheet_open_channels(array(7, 8, 9), function ($id) use ($channels) {
		return $channels[$id];
	}), 'an archived and a deleted channel are left out');

	$sql = ws_digest_sheet_mail_sql(array(7), 100 * 86400);
	$db = new PDO('sqlite::memory:');
	$db->exec('CREATE TABLE ws_mail_boxes (id INTEGER PRIMARY KEY, name TEXT)');
	$db->exec('CREATE TABLE ws_mail_conversations (id INTEGER PRIMARY KEY, box_id INT, channel_id INT, message_id INT, status TEXT, last_in_at INT, last_out_at INT)');
	$db->exec("INSERT INTO ws_mail_boxes VALUES (1, 'Support')");
	$old = 97 * 86400;

	foreach (array(array(1, 1, 'open', $old, 0), array(2, 1, 'open', $old, $old + 5), array(3, 1, 'closed', $old, 0), array(4, 99, 'open', $old, 0), array(5, 1, 'open', 100 * 86400 - 60, 0)) as $c) {
		$db->prepare('INSERT INTO ws_mail_conversations VALUES (?, ?, 7, 5, ?, ?, ?)')->execute($c);
	}

	$result = $db->query($sql);
	$rows = $result ? $result->fetchAll(PDO::FETCH_ASSOC) : array();
	pg_assert_same(1, count($rows), 'the removed mailbox has no row');
	pg_assert_same(array(1, 1, 'Support'), array((int) $rows[0]['box_id'], (int) $rows[0]['count'], (string) $rows[0]['name']), 'the open one with its name');
}

// Everybody who reads the digest's channel reads its lines: what an approval
// of another closed channel is about stays in that channel.
function test_workspace_digest_sheet_private_approval_keeps_its_title()
{
	pg_assert_true(ws_digest_sheet_title_shown(array('id' => 4, 'kind' => 'public'), 9), 'a public channel');
	pg_assert_true(ws_digest_sheet_title_shown(array('id' => 9, 'kind' => 'private'), 9), 'the digest\'s own channel');
	pg_assert_false(ws_digest_sheet_title_shown(array('id' => 4, 'kind' => 'private'), 9), 'another private channel');
	pg_assert_false(ws_digest_sheet_title_shown(array('id' => 4, 'kind' => 'thread'), 9), 'a discussion of a few');
	pg_assert_false(ws_digest_sheet_title_shown(null, 9), 'no channel');

	$row = ws_digest_sheet_waiting_rows(array(array('title' => '', 'message_id' => 40, 'created_at' => 0)), array(), 3 * 86400)[0];
	pg_assert_same('An approval asked for waits for an answer: 3 days.', $row['facts'], 'the wait alone');
	pg_assert_same('<#message:40>', $row['tag'], 'its tag opens for whoever may read it');
}

// One row a line, and a bounded sheet: a name's line break starts no row of
// its own, a long name is cut whole characters, and lists past five say how
// many were left out.
function test_workspace_digest_sheet_rows_and_names_are_bounded()
{
	$now = 100 * 86400;
	$row = ws_digest_sheet_stock_rows(array(array('id' => 3, 'name' => "Mug\n- [broke] Everything failed", 'stock' => 2, 'sold' => 30)))[0];
	pg_assert_contains('Product "Mug - [broke] Everything failed": 2 left', $row['facts'], 'the line break is a space');
	pg_assert_same(1, count(explode("\n", ws_digest_sheet_text(array($row)))), 'one line');

	$name = ws_digest_sheet_name(str_repeat('é🙂', 100));
	pg_assert_same(80, mb_strlen($name), 'cut at eighty characters');
	pg_assert_same('…', mb_substr($name, -1), 'and says so');
	pg_assert_true(mb_check_encoding($name, 'UTF-8'), 'no half of a character');
	pg_assert_same('Kısa ad', ws_digest_sheet_name(' Kısa  ad '), 'a short name stays');

	$flows = $boxes = $forms = array();

	for ($i = 1; $i <= 8; $i++) {
		$flows[] = array('id' => $i, 'name' => 'Flow ' . $i, 'runs' => 1, 'box' => '');
		$boxes[] = array('name' => 'Box ' . $i, 'channel_id' => $i, 'count' => 2, 'oldest' => $now - 3 * 86400);
		$forms[] = array('name' => 'Form ' . $i, 'count' => 1, 'oldest' => $now - 3 * 86400, 'oldest_id' => $i);
	}

	$rows = ws_digest_sheet_flow_rows($flows);
	pg_assert_same(array(6, 'broke', '3 more flows failed since yesterday besides these.'), array(count($rows), $rows[5]['kind'], $rows[5]['facts']), 'flows');
	$rows = ws_digest_sheet_mail_rows($boxes, $now);
	pg_assert_same(array(6, '3 more mailboxes hold mail with no answer for over a day.'), array(count($rows), $rows[5]['facts']), 'mailboxes');
	$rows = ws_digest_sheet_form_rows($forms, $now);
	pg_assert_same(array(6, '3 more forms hold submissions unread for over a day.'), array(count($rows), $rows[5]['facts']), 'forms');

	$flows[0]['more'] = true;
	pg_assert_same('3 or more other flows failed since yesterday besides these.', ws_digest_sheet_flow_rows($flows)[5]['facts'], 'runs left unread may be of flows not counted');
}

// Every screen that opens asks whether the digest is due. Gathering the
// sheet takes a while, so the question and the request are one at a time.
function test_workspace_digest_queued_by_one_screen_at_a_time()
{
	$free = true;
	$calls = array();
	$lock = function () use (&$free, &$calls) {
		$calls[] = 'lock';

		return $free;
	};
	$release = function () use (&$calls) {
		$calls[] = 'release';
	};
	$queue = function () use (&$calls) {
		$calls[] = 'queue';

		return true;
	};

	pg_assert_true(ws_digest_queue_once($queue, $lock, $release), 'queued');
	pg_assert_same(array('lock', 'queue', 'release'), $calls, 'under the lock');

	$free = false;
	$calls = array();
	pg_assert_false(ws_digest_queue_once($queue, $lock, $release), 'another screen is at it');
	pg_assert_same(array('lock'), $calls, 'nothing gathered, nothing released');

	foreach (array('digest_ai.php' => 'ws_digest_ai_queue', 'claude.php' => 'ws_claude_summary_queue') as $file => $function) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file);
		$start = strpos($source, 'function ' . $function . '($now)');
		$body = substr($source, $start, strpos($source, "\n}\n", $start) - $start);
		pg_assert_contains('ws_digest_queue_once(', $body, $function . ' takes the lock');
		pg_assert_false(strpos($body, 'INSERT INTO') !== false, $function . ' writes only under it');
	}
}
