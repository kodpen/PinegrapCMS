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

// The payment rows are the orders list's Awaiting payment: a part the gift
// cards left unpaid waits, an order of nothing does not.
function test_workspace_digest_sheet_payments_as_the_orders_list()
{
	$now = 100 * 86400;
	$sql = ws_digest_sheet_payments_sql($now, true, true);

	pg_assert_contains(pg_order_list_quick_sql('awaiting_payment', date('Y-m-d', $now), true, false, true), $sql, 'the list\'s own condition');

	$db = new PDO('sqlite::memory:');
	$db->exec('CREATE TABLE orders (id INTEGER PRIMARY KEY, status TEXT, payment_method TEXT, transaction_id TEXT, paid_at INT, total INT, gift_card_short INT, order_date INT)');
	$orders = array(
		array(1, 'complete', 'Offline Payment', '', 0, 3000, 0, $now - 5 * 86400),
		array(2, 'complete', 'Offline Payment', '', 0, 0, 0, $now - 5 * 86400),
		array(3, 'complete', 'Credit/Debit Card', 'x', $now - 5 * 86400, 3000, 500, $now - 4 * 86400),
		array(4, 'cancelled', 'Offline Payment', '', 0, 3000, 0, $now - 5 * 86400),
		array(5, 'complete', 'Offline Payment', '', 0, 3000, 0, $now - 3600),
		array(6, 'complete', 'Offline Payment', '', 0, 3000, 0, $now - 40 * 86400),
		array(7, 'exported', 'PayPal Checkout', '', 0, 3000, 0, $now - 3 * 86400),
	);

	foreach ($orders as $order) {
		$db->prepare('INSERT INTO orders VALUES (?, ?, ?, ?, ?, ?, ?, ?)')->execute($order);
	}

	$result = $db->query($sql);
	pg_assert_true($result !== false, 'the query runs');
	pg_assert_same(array(1, 3, 7), $result ? array_map('intval', $result->fetchAll(PDO::FETCH_COLUMN)) : array(), 'over a day, within a month, money owed');
	pg_assert_same('', ws_digest_sheet_payments_sql($now, false, false), 'nothing known to be unpaid before the columns');
}

// "Paid and not shipped" is told of paid orders alone, from the day the
// money came.
function test_workspace_digest_sheet_shipping_waits_from_the_payment()
{
	$now = mktime(10, 0, 0, 12, 21, 2026); // a Monday
	$old = mktime(9, 0, 0, 12, 10, 2026);
	$parcels = array();

	foreach (array(1, 2, 2, 3, 4, 5, 6) as $id) {
		$parcels[] = array('order_id' => $id, 'order_date' => ($id === 6) ? $now - 3600 : $old);
	}

	$waits = ws_digest_sheet_shipping_waits($parcels, array(
		1 => array('paid_at' => $old, 'awaiting' => 0, 'cod' => 0),
		2 => array('paid_at' => mktime(9, 0, 0, 12, 15, 2026), 'awaiting' => 0, 'cod' => 0),
		3 => array('paid_at' => $now - 3600, 'awaiting' => 0, 'cod' => 0),
		4 => array('paid_at' => 0, 'awaiting' => 1, 'cod' => 0),
		5 => array('paid_at' => 0, 'awaiting' => 1, 'cod' => 1),
		6 => array('paid_at' => 0, 'awaiting' => 1, 'cod' => 1),
	), $now);

	pg_assert_same(array(1, 2), array_column($waits['shipping'], 'id'), 'not the transfer that came today, nor the one not paid');
	pg_assert_same(mktime(9, 0, 0, 12, 15, 2026), $waits['shipping'][1]['since'], 'it waits from its payment');
	pg_assert_same(array(5), array_column($waits['cod'], 'id'), 'paid at the door: not shipped, never "paid"');
	pg_assert_same(array(5, 6), $waits['cod_ids'], 'its payment comes with the parcel');
	pg_assert_contains('To be paid on delivery and not shipped', ws_digest_sheet_order_rows('cod', $waits['cod'], $now)[0]['facts'], 'in its own words');

	$waits = ws_digest_sheet_shipping_waits($parcels, array(), $now);
	pg_assert_same(array(1, 2, 3, 4, 5), array_column($waits['shipping'], 'id'), 'before the columns: from the order\'s day');

	$waits = ws_digest_sheet_shipping_waits(array(array('order_id' => 1, 'order_date' => $old), array('order_id' => 2, 'order_date' => $old + 60)), array(
		1 => array('paid_at' => mktime(9, 0, 0, 12, 15, 2026), 'awaiting' => 0, 'cod' => 0),
		2 => array('paid_at' => $old + 60, 'awaiting' => 0, 'cod' => 0),
	), $now);
	pg_assert_same(array(2, 1), array_column($waits['shipping'], 'id'), 'the longest wait first');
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
