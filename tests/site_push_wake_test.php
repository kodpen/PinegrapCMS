<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for visitor notifications' read and send (includes/fn/site_push.php,
 * site_push_panel.php): two wakes at once each get their own message, a
 * wake before the sender writes the answer still gets it, a removed
 * subscription counts as ended, the picker leaves private pages out.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_push.php');
require_once(__DIR__ . '/helpers/source_reader.php');

/**
 * An in-memory SQLite copy of the two tables the read uses, with the given
 * queue rows (message_id, status, sent_at, fetched_at) of subscription 7;
 * null when the runner has no pdo_sqlite.
 */
function _site_push_wake_test_db(array $queue_rows)
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return null;
	}

	$db = new PDO('sqlite::memory:');
	$db->exec('CREATE TABLE site_push_message (id INTEGER PRIMARY KEY, title TEXT, body TEXT, url TEXT)');
	$db->exec('CREATE TABLE site_push_queue (message_id INT, subscription_id INT, status INT, sent_at INT, fetched_at INT, attempts INT DEFAULT 0, next_at INT DEFAULT 0)');
	$db->exec("INSERT INTO site_push_message VALUES (1, 'News A', '', '/'), (2, 'Stock B', '', '/')");
	$insert = $db->prepare('INSERT INTO site_push_queue (message_id, subscription_id, status, sent_at, fetched_at) VALUES (?, 7, ?, ?, ?)');

	foreach ($queue_rows as $row) {
		$insert->execute($row);
	}

	return $db;
}

/**
 * The waiting query and the claim of pg_site_push_waiting_message() on the
 * SQLite copy, as the two callables pg_site_push_read_claim() takes.
 */
function _site_push_wake_test_steps(PDO $db, $now)
{
	$select = function () use ($db, $now) {
		list($sql, $params) = pg_site_push_waiting_query(7, $now);
		$st = $db->prepare($sql);
		$st->execute($params);
		$row = $st->fetch(PDO::FETCH_ASSOC);

		return $row ? $row : null;
	};
	$claim = function ($message_id) use ($db, $now) {
		list($sql, $params) = pg_site_push_read_claim_query(7, $message_id, $now);
		$st = $db->prepare($sql);
		$st->execute($params);

		return $st->rowCount() === 1;
	};

	return array($select, $claim);
}

function test_site_push_wake_a_lost_claim_reads_again()
{
	$news = array('message_id' => '1', 'status' => (string) PG_SITE_PUSH_PUSHED, 'title' => 'News A');
	$stock = array('message_id' => '2', 'status' => (string) PG_SITE_PUSH_PUSHED, 'title' => 'Stock B');
	$rows = array($stock, $news);
	$claims = array();

	// Another wake marked Stock B read between this one's query and its claim.
	$row = pg_site_push_read_claim(function () use (&$rows) {
		return array_shift($rows);
	}, function ($message_id) use (&$claims) {
		$claims[] = $message_id;

		return $message_id !== 2;
	});

	pg_assert_same('News A', $row['title'], 'the lost claim reads again and gets the next unread message');
	pg_assert_same(array(2, 1), $claims, 'each row is claimed before it is shown');

	$reread = array('message_id' => '1', 'status' => (string) PG_SITE_PUSH_READ, 'title' => 'News A');
	$row = pg_site_push_read_claim(function () use ($reread) {
		return $reread;
	}, function () {
		pg_assert_true(false, 'a re-read row is not claimed again');

		return false;
	});
	pg_assert_same('News A', $row['title'], 'a row read a moment ago is shown again as it is');

	$tries = 0;
	$row = pg_site_push_read_claim(function () use ($stock, &$tries) {
		$tries++;

		return $stock;
	}, function () {
		return false;
	});
	pg_assert_same(null, $row, 'claims that keep losing end in the fixed notice');
	pg_assert_same(PG_SITE_PUSH_READ_TRIES, $tries, 'after a few tries');
	pg_assert_same(null, pg_site_push_read_claim(function () {
		return null;
	}, function () {
		return true;
	}), 'nothing waiting');
}

function test_site_push_wake_two_reads_at_once_get_two_messages()
{
	$now = 1794868200;
	$pushed = PG_SITE_PUSH_PUSHED;
	$db = _site_push_wake_test_db(array(array(1, $pushed, $now - 2, 0), array(2, $pushed, $now - 1, 0)));

	if ($db === null) {
		return;
	}

	list($select, $claim) = _site_push_wake_test_steps($db, $now);

	// Both pushes arrive together: the second wake's query runs before the
	// first wake marks its message read.
	$stale = $select();
	$first = pg_site_push_read_claim($select, $claim);
	$asked = 0;
	$second = pg_site_push_read_claim(function () use (&$asked, $stale, $select) {
		return ($asked++ === 0) ? $stale : $select();
	}, $claim);

	pg_assert_same('Stock B', $first['title'], 'the first wake shows the newest');
	pg_assert_same('News A', $second['title'], 'the second wake shows the other message, not the same one twice');

	$body = pg_test_function_source('pg_site_push_waiting_message');
	pg_assert_contains('pg_site_push_read_claim(', $body, 'the door reads through the claim');
	pg_assert_contains('pg_site_push_read_claim_query(', $body, 'with the same claim statement');
}

function test_site_push_wake_before_the_sender_marks_the_push()
{
	$now = 1794868200;
	$db = _site_push_wake_test_db(array(array(1, PG_SITE_PUSH_WAITING, 0, 0)));

	list($sql, $params) = pg_site_push_flight_query(array(array('message_id' => 1, 'subscription_id' => 7, 'attempts' => 0), array('message_id' => 2, 'subscription_id' => 9, 'attempts' => 0)), $now);
	pg_assert_contains('SET sent_at = ?', $sql, 'the rows of a group are stamped before their pushes go');
	pg_assert_contains('status = ?', $sql, 'only waiting rows');
	pg_assert_same(array((string) $now, (string) PG_SITE_PUSH_WAITING, '1', '7', '0', '2', '9', '0'), $params, 'each row by its key and the count it was read with');

	list($sql) = pg_site_push_waiting_query(7, $now);
	pg_assert_contains('q.status = ? AND q.sent_at >= ?', $sql, 'a row on its way is read as unread');

	$run = pg_test_function_source('pg_site_push_queue_run');
	$claim = strpos($run, 'pg_site_push_claim(');
	pg_assert_true(($claim !== false) && ($claim < strpos($run, 'pg_site_push_deliver_many(')), 'the stamp is written before the pushes go out');
	pg_assert_contains('pg_site_push_flight_query($rows, $time)', pg_test_function_source('pg_site_push_claim'));
	pg_assert_contains('pg_site_push_sent_query(', $run, 'an accepted push keeps a row already read');
	pg_assert_contains('pg_site_push_retry_query(', $run, 'a failed push leaves a row already read');

	if ($db === null) {
		return;
	}

	$exec = function ($query) use ($db) {
		$st = $db->prepare($query[0]);
		$st->execute($query[1]);

		return $st->rowCount();
	};
	list($select, $claim) = _site_push_wake_test_steps($db, $now + 1);

	// The push service delivers the push and the worker asks before the
	// sender has written the accepted answer.
	$exec(pg_site_push_flight_query(array(array('message_id' => 1, 'subscription_id' => 7, 'attempts' => 0)), $now));
	$row = pg_site_push_read_claim($select, $claim);
	pg_assert_same('News A', $row ? $row['title'] : null, 'the wake shows the news, not the fixed notice');

	$exec(pg_site_push_sent_query(1, 7, $now + 2));
	pg_assert_same((string) PG_SITE_PUSH_READ, (string) $db->query('SELECT status FROM site_push_queue')->fetchColumn(), 'the accepted answer keeps the row read');

	list($select) = _site_push_wake_test_steps($db, $now + PG_SITE_PUSH_REREAD + 5);
	pg_assert_same(null, $select(), 'so a later wake does not show it again as unread');

	// A failed push of a row the worker already read leaves it read.
	$db->exec('UPDATE site_push_queue SET status = ' . PG_SITE_PUSH_READ);
	pg_assert_same(0, $exec(pg_site_push_retry_query(1, 7, PG_SITE_PUSH_WAITING, $now + 60)), 'no retry of a message already shown');

	// A waiting row never sent, or sent long ago and failed, is not read.
	$db->exec('UPDATE site_push_queue SET status = ' . PG_SITE_PUSH_WAITING . ', sent_at = ' . ($now - PG_SITE_PUSH_FLIGHT - 1));
	list($select) = _site_push_wake_test_steps($db, $now);
	pg_assert_same(null, $select(), 'a row not on its way is not read');
}

function test_site_push_wake_dropped_subscription_counted_on_every_message()
{
	list($sql, $params) = pg_site_push_drop_counts_query(7, 31);

	pg_assert_contains('SET m.removed_count = m.removed_count + 1', $sql, 'every other message still waiting for it counts the ended subscription');
	pg_assert_contains('q.status = ?', $sql, 'only rows still waiting: a pushed or failed row is counted already');
	pg_assert_contains('m.id <> ?', $sql, 'the message whose push answered gone counts it itself');
	pg_assert_same(array('7', (string) PG_SITE_PUSH_WAITING, '31'), $params, 'bound');

	$drop = pg_test_function_source('pg_site_push_subscription_drop');
	pg_assert_true(strpos($drop, 'pg_site_push_drop_counts_query(') < strpos($drop, 'DELETE FROM site_push_queue'), 'counted before its rows are deleted');
	$stop = pg_test_function_source('pg_site_push_subscription_remove');
	pg_assert_true(strpos($stop, 'pg_site_push_drop_counts_query($id, 0)') < strpos($stop, 'DELETE FROM site_push_queue'), 'a Stop counts as ended on the messages still waiting for it');
	pg_assert_contains('pg_site_push_subscription_drop($subscription_id, $message_id)', pg_test_function_source('pg_site_push_queue_run'), 'the pass names the message it counts');
}

function test_site_push_wake_pick_leaves_private_pages_out()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_push_panel.php');

	$items = pg_site_push_pick_items(array(
		array('url' => 'news', 'title' => 'News', 'description' => '', 'page_id' => 4, 'page_name' => 'news', 'access' => 'public'),
		array('url' => 'plans', 'title' => 'Staff plans', 'description' => 'Internal', 'page_id' => 5, 'page_name' => 'plans', 'access' => 'private'),
		array('url' => 'club', 'title' => 'Club', 'description' => '', 'page_id' => 6, 'page_name' => 'club', 'access' => 'registration'),
	), array('shop.test'), '/');

	pg_assert_same(array('/news', '/club'), array_column($items, 'url'), 'a page of a private folder is not offered to every subscriber; what site search shows a visitor is');

	$pick = pg_test_function_source('pg_site_push_pick');
	pg_assert_contains('search_items.folder_id', $pick, 'the picker reads each item\'s folder');
	pg_assert_contains('get_access_control_type(', $pick, 'and its access');
}

function test_site_push_wake_failed_push_is_not_on_its_way()
{
	$now = 1794868200;
	// News A (1) went out in a later group than Stock B (2) and its push
	// service failed; Stock B's push was accepted a moment before.
	$db = _site_push_wake_test_db(array(
		array(1, PG_SITE_PUSH_WAITING, 0, 0),
		array(2, PG_SITE_PUSH_PUSHED, $now - 2, 0),
	));

	list($sql, $params) = pg_site_push_retry_query(1, 7, PG_SITE_PUSH_WAITING, $now + 60);
	pg_assert_contains('sent_at = 0', $sql, 'a failed push is no longer on its way');

	list($sql, $params) = pg_site_push_grounded_query(1, 7);
	pg_assert_contains('SET sent_at = 0', $sql, 'a push held by a 429 is not on its way either');
	pg_assert_contains('status = ?', $sql, 'only a row still waiting');
	pg_assert_same(array('1', '7', (string) PG_SITE_PUSH_WAITING), $params, 'bound');

	$run = pg_test_function_source('pg_site_push_queue_run');
	pg_assert_true(strpos($run, 'pg_site_push_grounded_query(') > strpos($run, "'hold'"), 'the held row loses its stamp');

	if ($db === null) {
		return;
	}

	$exec = function ($query) use ($db) {
		$st = $db->prepare($query[0]);
		$st->execute($query[1]);

		return $st->rowCount();
	};

	foreach (array('retry' => pg_site_push_retry_query(1, 7, PG_SITE_PUSH_WAITING, $now + 60), 'hold' => pg_site_push_grounded_query(1, 7)) as $case => $query) {
		$db->exec('UPDATE site_push_queue SET status = ' . PG_SITE_PUSH_WAITING . ', fetched_at = 0 WHERE message_id = 1');
		$db->exec('UPDATE site_push_queue SET status = ' . PG_SITE_PUSH_PUSHED . ', fetched_at = 0 WHERE message_id = 2');
		$exec(pg_site_push_flight_query(array(array('message_id' => 1, 'subscription_id' => 7, 'attempts' => 0)), $now));
		$exec($query);

		// Stock B's push wakes the worker.
		list($select, $claim) = _site_push_wake_test_steps($db, $now + 1);
		$row = pg_site_push_read_claim($select, $claim);
		pg_assert_same('Stock B', $row ? $row['title'] : null, $case . ': the wake shows the message whose push arrived');
		pg_assert_same((string) PG_SITE_PUSH_WAITING, (string) $db->query('SELECT status FROM site_push_queue WHERE message_id = 1')->fetchColumn(), $case . ': the failed one still waits for its own push');
	}
}
