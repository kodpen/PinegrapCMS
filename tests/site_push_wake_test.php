<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the message a woken site worker reads (includes/fn/site_push.php):
 * two wakes reading at once each get their own message.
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
	$db->exec('CREATE TABLE site_push_queue (message_id INT, subscription_id INT, status INT, sent_at INT, fetched_at INT)');
	$db->exec("INSERT INTO site_push_message VALUES (1, 'News A', '', '/'), (2, 'Stock B', '', '/')");
	$insert = $db->prepare('INSERT INTO site_push_queue VALUES (?, 7, ?, ?, ?)');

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
