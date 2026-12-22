<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the daily digest sheet's wider rows
 * (includes/workspace/digest_sheet_ahead.php) that need no database: tasks
 * overdue or due today, stock running out at the 30-day pace, coupons and
 * campaigns ending, forms unread for over a day.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/digest_sheet.php');

function test_workspace_digest_sheet_days_to()
{
	$now = mktime(23, 30, 0, 12, 21, 2026);

	pg_assert_same(0, ws_digest_sheet_days_to('2026-12-21', $now), 'today, late in the day');
	pg_assert_same(1, ws_digest_sheet_days_to('2026-12-22', $now), 'tomorrow');
	pg_assert_same(-3, ws_digest_sheet_days_to('2026-12-18', $now), 'gone by');
	pg_assert_same(11, ws_digest_sheet_days_to('2027-01-01', $now), 'across the year');
	pg_assert_same(null, ws_digest_sheet_days_to('0000-00-00', $now), 'no date');
	pg_assert_same(null, ws_digest_sheet_days_to('', $now), 'empty');
	pg_assert_same('today', ws_digest_sheet_days_words(0), 'words: today');
	pg_assert_same('in 3 days', ws_digest_sheet_days_words(3), 'words: ahead');
	pg_assert_same('4 days ago', ws_digest_sheet_days_words(-4), 'words: gone by');
}

function test_workspace_digest_sheet_task_rows()
{
	$now = mktime(10, 0, 0, 12, 21, 2026);
	$rows = ws_digest_sheet_task_rows(array(
		array('id' => 1, 'title' => 'Call the supplier', 'due_date' => '2026-12-18', 'due_time' => null),
		array('id' => 2, 'title' => 'Pack the boxes', 'due_date' => '2026-12-21', 'due_time' => '15:00:00'),
		array('id' => 3, 'title' => 'Morning check', 'due_date' => '2026-12-21', 'due_time' => '09:00:00'),
		array('id' => 4, 'title' => 'Next week', 'due_date' => '2026-12-28', 'due_time' => null),
		array('id' => 5, 'title' => 'All day', 'due_date' => '2026-12-21', 'due_time' => ''),
	), $now);

	pg_assert_same(4, count($rows), 'a task due later is no row');
	pg_assert_same(array('kind' => 'waiting', 'topic' => 'tasks', 'facts' => 'Task "Call the supplier" is overdue: it was due 3 days ago.', 'tag' => '<#task:1>'), $rows[0], 'overdue days ago waits');
	pg_assert_same('Task "Morning check" is overdue: it was due today at 09:00.', $rows[1]['facts'], 'due today at an hour gone by is late');
	pg_assert_same(array('kind' => 'ahead', 'topic' => 'tasks', 'facts' => 'Task "Pack the boxes" is due today at 15:00.', 'tag' => '<#task:2>'), $rows[2], 'due later today is ahead');
	pg_assert_same('Task "All day" is due today.', $rows[3]['facts'], 'no hour comes after the hours');

	$many = array();

	for ($i = 1; $i <= 7; $i++) {
		$many[] = array('id' => $i, 'title' => 'T' . $i, 'due_date' => '2026-12-1' . $i, 'due_time' => '');
	}

	$rows = ws_digest_sheet_task_rows($many, $now);
	pg_assert_same(6, count($rows), 'five named, then the rest counted');
	pg_assert_same('<#task:1>', $rows[0]['tag'], 'the longest overdue first');
	pg_assert_same(array('kind' => 'waiting', 'topic' => 'tasks', 'facts' => '2 more overdue tasks besides these.', 'tag' => ''), $rows[5], 'how many more');
	pg_assert_same(array(), ws_digest_sheet_task_rows(array(), $now), 'no task, no row');
}

function test_workspace_digest_sheet_stock_rows()
{
	pg_assert_same(null, ws_digest_sheet_stock_days(10, 0), 'nothing sold: no pace');
	pg_assert_same(null, ws_digest_sheet_stock_days(0, 30), 'nothing left');
	pg_assert_same(5.0, ws_digest_sheet_stock_days(5, 30), 'one a day lasts five days');

	$rows = ws_digest_sheet_stock_rows(array(
		array('id' => 1, 'name' => 'Mug', 'stock' => 6, 'sold' => 30),   // 6 days
		array('id' => 2, 'name' => 'Plate', 'stock' => 8, 'sold' => 30), // 8 days: no row
		array('id' => 3, 'name' => 'Bowl', 'stock' => 2, 'sold' => 60),  // 1 day
		array('id' => 4, 'name' => 'Cup', 'stock' => 7, 'sold' => 30),   // 7 days: a row
		array('id' => 5, 'name' => 'Jug', 'stock' => 1, 'sold' => 90),   // a third of a day
	));

	pg_assert_same(array('<#product:5>', '<#product:3>', '<#product:1>', '<#product:4>'), array_column($rows, 'tag'), 'the soonest first, a week and under');
	pg_assert_same(array('kind' => 'ahead', 'topic' => 'stock', 'facts' => 'Product "Mug": 6 left, which lasts about 6 days at the last 30 days\' pace (30 sold).', 'tag' => '<#product:1>'), $rows[2], 'the row in words');
	pg_assert_same('Product "Jug": 1 left, which lasts about 1 day at the last 30 days\' pace (90 sold).', $rows[0]['facts'], 'under a day reads one day');

	$many = array();

	for ($i = 1; $i <= 6; $i++) {
		$many[] = array('id' => $i, 'name' => 'P' . $i, 'stock' => 1, 'sold' => 30);
	}

	$rows = ws_digest_sheet_stock_rows($many);
	pg_assert_same('1 more product runs out within a week besides these.', $rows[5]['facts'], 'five named, one more');
}

function test_workspace_digest_sheet_offer_rows()
{
	$now = mktime(10, 0, 0, 12, 21, 2026);
	$rows = ws_digest_sheet_offer_rows(array(
		array('id' => 1, 'code' => 'XMAS10', 'description' => 'Christmas', 'require_code' => 1, 'end_date' => '2026-12-24'),
		array('id' => 2, 'code' => '', 'description' => 'Free shipping', 'require_code' => 0, 'end_date' => '2026-12-21'),
		array('id' => 3, 'code' => 'LATER', 'description' => '', 'require_code' => 1, 'end_date' => '2026-12-25'),
		array('id' => 4, 'code' => 'GONE', 'description' => '', 'require_code' => 1, 'end_date' => '2026-12-20'),
		array('id' => 5, 'code' => 'NONE', 'description' => '', 'require_code' => 1, 'end_date' => '0000-00-00'),
	), $now);

	pg_assert_same(2, count($rows), 'within three days only; gone by or no end date is no row');
	pg_assert_same(array('kind' => 'ahead', 'topic' => 'stock', 'facts' => 'Campaign "Free shipping" ends today (its last day is 2026-12-21).', 'tag' => '<#offer:2>'), $rows[0], 'a campaign by its description, the soonest first');
	pg_assert_same('Coupon "XMAS10" ends in 3 days (its last day is 2026-12-24).', $rows[1]['facts'], 'a coupon by its code');
}

function test_workspace_digest_sheet_form_rows()
{
	$now = mktime(10, 0, 0, 12, 21, 2026);
	$rows = ws_digest_sheet_form_rows(array(
		array('name' => 'Contact us', 'count' => 3, 'oldest' => $now - 3 * 86400, 'oldest_id' => 41),
		array('name' => 'Quote', 'count' => 0, 'oldest' => 0, 'oldest_id' => 0),
		array('name' => '', 'count' => 1, 'oldest' => $now - 100000, 'oldest_id' => 7),
	), $now);

	pg_assert_same(2, count($rows), 'a form with nothing unread is no row');
	pg_assert_same(array('kind' => 'waiting', 'topic' => 'tasks', 'facts' => 'Form "Contact us": 3 submissions unread for over a day; the oldest has waited 3 days.', 'tag' => '<#form:41>'), $rows[0], 'the row in words with the oldest one\'s tag');
	pg_assert_same('Form: 1 submission unread for over a day; the oldest has waited 27 hours.', $rows[1]['facts'], 'a form with no name');
}

function test_workspace_digest_sheet_wider_kinds_sorted()
{
	$now = mktime(10, 0, 0, 12, 21, 2026);
	$rows = array_merge(
		ws_digest_sheet_offer_rows(array(array('id' => 2, 'code' => 'A', 'description' => '', 'require_code' => 1, 'end_date' => '2026-12-22')), $now),
		ws_digest_sheet_task_rows(array(array('id' => 1, 'title' => 'Late', 'due_date' => '2026-12-20', 'due_time' => '')), $now)
	);

	pg_assert_same(array('waiting', 'ahead'), array_column(ws_digest_sheet_sorted($rows), 'kind'), 'what waits comes before what is ahead');
}

function test_workspace_digest_sheet_tasks_read_leaves_the_bin_out()
{
	foreach (array('late', 'today') as $which) {
		foreach (ws_digest_sheet_tasks_sql(4, mktime(10, 0, 0, 12, 21, 2026), $which) as $sql) {
			pg_assert_contains('FROM ws_tasks', $sql, 'it reads the tasks');
			pg_assert_contains(ws_task_live_sql(), $sql, 'binned tasks are left out');
			pg_assert_contains("channel_id = '4'", $sql, 'of the digest\'s channel');
			pg_assert_contains("status NOT IN ('done', 'cancelled')", $sql, 'the open ones');
		}
	}
}

// What a list's two queries give: the rows to name, and how many there are.
function workspace_digest_sheet_ahead_test_read($db, $sql)
{
	return array('rows' => $db->query($sql['rows'])->fetchAll(PDO::FETCH_ASSOC), 'total' => (int) $db->query($sql['count'])->fetchColumn());
}

// Two hundred overdue tasks hide neither the one due today nor each other:
// each list is read on its own, five named and all counted.
function test_workspace_digest_sheet_many_overdue_tasks_leave_today_its_row()
{
	$now = mktime(10, 0, 20, 12, 21, 2026);
	$db = new PDO('sqlite::memory:');
	$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$db->exec('CREATE TABLE ws_tasks (id INTEGER PRIMARY KEY, channel_id INT, title TEXT, status TEXT, due_date TEXT, due_time TEXT, deleted_at INT DEFAULT 0)');
	$add = function ($channel, $status, $date, $time = null) use ($db) {
		$db->prepare("INSERT INTO ws_tasks (channel_id, title, status, due_date, due_time) VALUES (?, 'T', ?, ?, ?)")->execute(array($channel, $status, $date, $time));
	};

	for ($i = 0; $i < 209; $i++) {
		$add(4, 'todo', date('Y-m-d', strtotime('-' . (1 + $i % 40) . ' days', $now)));
	}

	$add(4, 'todo', '2026-12-21', '09:00:00');
	$add(4, 'todo', '2026-12-21', '10:00:45'); // this minute, as the rows read it
	$add(4, 'todo', '2026-12-21');
	$add(4, 'todo', '2026-12-21', '10:01:00');
	$add(4, 'todo', '2026-12-22');
	$add(4, 'todo', null);
	$add(4, 'done', '2026-12-01');
	$add(4, 'cancelled', '2026-12-21');
	$add(5, 'todo', '2026-12-01');

	$late = workspace_digest_sheet_ahead_test_read($db, ws_digest_sheet_tasks_sql(4, $now, 'late'));
	$today = workspace_digest_sheet_ahead_test_read($db, ws_digest_sheet_tasks_sql(4, $now, 'today'));

	pg_assert_same(array(6, 211), array(count($late['rows']), $late['total']), 'the overdue ones: few read, all counted');
	pg_assert_same(array(array(213, 212), 2), array(array_map('intval', array_column($today['rows'], 'id')), $today['total']), 'today\'s, the hour before no hour');

	$rows = ws_digest_sheet_task_rows(array_merge($late['rows'], $today['rows']), $now, array('late' => $late['total'], 'today' => $today['total']));
	pg_assert_same(8, count($rows), 'five overdue, how many more, two of today');
	pg_assert_same('206 more overdue tasks besides these.', $rows[5]['facts'], 'the real number');
	pg_assert_same('Task "T" is due today at 10:01.', $rows[6]['facts'], 'today\'s task is told of');
}

// The products running out are found by the query, not among the first
// hundreds it happens to give.
function test_workspace_digest_sheet_stock_found_among_many_products()
{
	$now = mktime(10, 0, 0, 12, 21, 2026);
	$db = new PDO('sqlite::memory:');
	$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$db->exec('CREATE TABLE products (id INTEGER PRIMARY KEY, name TEXT, enabled INT, inventory INT, inventory_quantity INT, recycled INT)');
	$db->exec('CREATE TABLE orders (id INTEGER PRIMARY KEY, status TEXT, cancelled_at INT, order_date INT)');
	$db->exec('CREATE TABLE order_items (id INTEGER PRIMARY KEY, order_id INT, product_id INT, quantity INT)');
	$db->exec("INSERT INTO orders VALUES (1, 'complete', NULL, " . ($now - 86400) . "), (2, 'exported', 0, " . ($now - 86400) . "), (3, 'complete', 5, " . ($now - 86400) . "), (4, 'complete', NULL, " . ($now - 40 * 86400) . "), (5, 'incomplete', NULL, " . ($now - 86400) . ")");
	$db->beginTransaction();

	for ($id = 1; $id <= 620; $id++) {
		// The last eight run out: the later one the sooner.
		$db->exec('INSERT INTO products VALUES (' . $id . ", 'P" . $id . "', 1, 1, " . (($id > 612) ? 621 - $id : 900) . ', 0)');
		$db->exec('INSERT INTO order_items (order_id, product_id, quantity) VALUES (1, ' . $id . ', 20), (2, ' . $id . ', 20)');
	}

	// A week to the day is a row; a piece more, or sold otherwise, is none.
	foreach (array(701 => array(7, 1, 30), 702 => array(8, 1, 30), 703 => array(1, 3, 90), 704 => array(1, 4, 90), 705 => array(1, 5, 90), 706 => array(0, 1, 90)) as $id => $p) {
		$db->exec('INSERT INTO products VALUES (' . $id . ", 'P" . $id . "', 1, 1, " . $p[0] . ', 0)');
		$db->exec('INSERT INTO order_items (order_id, product_id, quantity) VALUES (' . $p[1] . ', ' . $id . ', ' . $p[2] . ')');
	}

	$db->exec("INSERT INTO products VALUES (707, 'Binned', 1, 1, 1, 1), (708, 'Off', 0, 1, 1, 0), (709, 'Not counted', 1, 0, 1, 0)");
	$db->exec('INSERT INTO order_items (order_id, product_id, quantity) VALUES (1, 707, 90), (1, 708, 90), (1, 709, 90)');
	$db->commit();

	$found = workspace_digest_sheet_ahead_test_read($db, ws_digest_sheet_stock_sql($now, true, true));
	pg_assert_same(array(620, 619, 618, 617, 616, 615), array_map('intval', array_column($found['rows'], 'id')), 'the soonest first');
	pg_assert_same(9, $found['total'], 'every one that runs out is counted');

	$rows = ws_digest_sheet_stock_rows($found['rows'], $found['total']);
	pg_assert_same(array('<#product:620>', '4 more products run out within a week besides these.'), array($rows[0]['tag'], $rows[5]['facts']), 'five named, the rest counted');
}

function test_workspace_digest_sheet_lists_count_past_the_rows_read()
{
	$now = mktime(10, 0, 0, 12, 21, 2026);
	$db = new PDO('sqlite::memory:');
	$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$db->exec('CREATE TABLE offers (id INTEGER PRIMARY KEY, code TEXT, description TEXT, require_code INT, status TEXT, end_date TEXT)');

	for ($i = 1; $i <= 130; $i++) {
		$db->exec("INSERT INTO offers VALUES (" . $i . ", 'C" . $i . "', '', 1, '" . (($i <= 5) ? 'disabled' : 'enabled') . "', '" . (($i <= 10) ? '2026-12-25' : '2026-12-24') . "')");
	}

	$found = workspace_digest_sheet_ahead_test_read($db, ws_digest_sheet_offers_sql($now));
	$rows = ws_digest_sheet_offer_rows($found['rows'], $now, $found['total']);
	pg_assert_same('115 more coupons and campaigns end within three days besides these.', $rows[5]['facts'], 'coupons');

	$orders = array_fill(0, 6, array('id' => 1, 'since' => $now - 5 * 86400));
	pg_assert_contains(': 245 more orders besides these.', ws_digest_sheet_order_rows('refund', $orders, $now, 250)[5]['facts'], 'orders');
	$approvals = array_fill(0, 5, array('title' => '', 'message_id' => 1, 'created_at' => $now - 86400));
	pg_assert_same('75 more approvals wait besides these.', ws_digest_sheet_waiting_rows($approvals, array(), $now, 80)[5]['facts'], 'approvals');
	pg_assert_same(5, count(ws_digest_sheet_waiting_rows($approvals, array(), $now, 5)), 'five are all of them: no count');
}
