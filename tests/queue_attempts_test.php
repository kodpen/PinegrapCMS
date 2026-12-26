<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the count of attempts in the queues of the general job that send
 * to the outside (webhooks and chat notifications, staff devices, visitor
 * notifications, ActivityPub, ad conversions, the accounting service): the
 * claim counts the attempt before anything is sent, so a row whose outcome
 * cannot be written is sent as often as the limit says and no more, and a
 * queue whose writes work leaves the rows it always left.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/queue_attempts.php');

use pg_queue_attempts as q;

// The queues, or none where PHP has no SQLite.
function _queue_attempts_queues()
{
	return in_array('sqlite', PDO::getAvailableDrivers(), true) ? q\queues() : array();
}

// The outcome is refused by the database on every run: the limit still holds,
// whatever the other side answered and whether or not a refused write ends
// the part.
function test_queue_attempts_limit_holds_when_the_outcome_cannot_be_written()
{
	foreach (_queue_attempts_queues() as $name => $queue) {
		foreach (array('taken' => array('ok' => true, 'status' => 200), 'refused' => array('ok' => false, 'status' => 503, 'error' => 'HTTP 503')) as $case => $answer) {
			foreach (array(false, true) as $throws) {
				q\start($queue, $answer);
				q\db::$refuse = $queue['outcome'];
				q\db::$throws = $throws;

				for ($run = 0; $run < $queue['limit'] + 4; $run++) {
					q\pass($queue);
					q\db::$now += 700;
				}

				pg_assert_same($queue['limit'], count(q\db::$sent), $name . ', ' . $case . ': sent as often as the limit says');
			}
		}
	}
}

// Once the database takes writes again, a row whose claims used up the limit
// is given up in the queue's own way, unsent.
function test_queue_attempts_spent_row_is_given_up_unsent()
{
	foreach (_queue_attempts_queues() as $name => $queue) {
		q\start($queue, array('ok' => true, 'status' => 200));
		q\db::$refuse = $queue['outcome'];

		for ($run = 0; $run < $queue['limit']; $run++) {
			q\pass($queue);
			q\db::$now += 700;
		}

		q\db::$refuse = '';
		q\db::$log = array();
		q\pass($queue);
		q\db::$now += 700;
		q\pass($queue);

		pg_assert_same($queue['limit'], count(q\db::$sent), $name . ': not sent again');

		$row = q\row($queue);
		$words = lang('The outcome of the last attempt was not recorded.');

		switch ($name) {
			case 'webhook':
			case 'chat':
				pg_assert_same(array(7, 0, $words), $row, $name . ': kept and marked as given up, with the reason');
				pg_assert_same(1, count(q\db::$log), $name . ': one line in the activity log');
				pg_assert_contains(($name === 'chat') ? 'Orders' : 'https://shop.example', implode('', q\db::$log), $name . ': which names the receiver');
				pg_assert_same(false, strpos(implode('', q\db::$log), 'secret'), $name . ': and not the secret part of its address');
				pg_assert_same('active', q\db_value('SELECT status FROM api_webhooks'), $name . ': no receiver is called failing that never refused');
				break;
			case 'device':
				pg_assert_same(null, $row, 'device: deleted, as after the last try');
				break;
			case 'visitor':
				pg_assert_same(array(5, (string) PG_SITE_PUSH_FAILED), array($row[0], $row[2]), 'visitor: given up');
				pg_assert_same(array('sent_count' => 0, 'failed_count' => 1), array_map('intval', q\db_item('SELECT sent_count, failed_count FROM site_push_message')), 'visitor: counted once');
				break;
			case 'activitypub':
				pg_assert_same(array(6, 0, 'failed'), $row, 'activitypub: failed, so Try again shows');
				break;
			case 'ads':
				pg_assert_same(array(7, '3'), array($row[0], $row[2]), 'ads: refused');
				pg_assert_same(array('ids' => null, 'last_error' => $words), q\db_item('SELECT ids, last_error FROM ad_conversion_events'), 'ads: without the person, with the reason');
				break;
			case 'accounting':
				pg_assert_same(array(7, 'failed', $words), array($row[0], $row[2], q\db_value('SELECT last_error FROM accounting_sync')), 'accounting: failed with the reason');
				break;
		}
	}
}

// With writes that work a refusing receiver sees the ladder it always saw,
// and each run leaves the count and the next time it always left.
function test_queue_attempts_ladder_is_unchanged()
{
	foreach (_queue_attempts_queues() as $name => $queue) {
		q\start($queue, array('ok' => false, 'status' => 503, 'error' => 'HTTP 503'));

		foreach ($queue['waits'] as $index => $wait) {
			q\pass($queue);
			$row = q\row($queue);
			pg_assert_same(array($index + 1, q\db::$now + $wait), array($row[0], $row[1]), $name . ': after attempt ' . ($index + 1));
			q\db::$now += $wait - 1;
			q\pass($queue);
			pg_assert_same($index + 1, count(q\db::$sent), $name . ': not a second earlier');
			q\db::$now++;
			// A message of the visitor queue lives a day; the ladder is what is asked here.
			q\db::$con->exec('UPDATE site_push_message SET created_at = ' . q\db::$now);
		}

		q\pass($queue);
		pg_assert_same($queue['limit'], count(q\db::$sent), $name . ': the last attempt');

		$row = q\row($queue);
		$ends = array('webhook' => array(7, 'HTTP 503'), 'chat' => array(7, 'HTTP 503'), 'device' => null,
			'visitor' => array(5, '3'), 'activitypub' => array(6, 'failed'), 'ads' => array(7, '3'), 'accounting' => array(7, 'failed'));
		pg_assert_same($ends[$name], $row ? array($row[0], $row[2]) : null, $name . ': given up');

		if (isset($queue['given_up'])) {
			pg_assert_same(1, count(q\db::$log), $name . ': told once');
			pg_assert_contains('7', q\db::$log[0], $name . ': with the number of attempts');
		}
	}
}

// One send that arrives is one attempt.
function test_queue_attempts_first_send_that_arrives()
{
	$rows = array('webhook' => null, 'chat' => null, 'device' => null, 'visitor' => array(1, '1'),
		'activitypub' => array(1, 'sent'), 'ads' => array(1, '2'), 'accounting' => array(1, 'sent'));

	foreach (_queue_attempts_queues() as $name => $queue) {
		q\start($queue, array('ok' => true, 'status' => 200));
		q\pass($queue);
		q\db::$now += 700;
		q\pass($queue);

		$row = q\row($queue);
		pg_assert_same($rows[$name], $row ? array($row[0], $row[2]) : null, $name);
		pg_assert_same(1, count(q\db::$sent), $name . ': sent once');
	}
}

// A claim the database refuses sends nothing and counts nothing.
function test_queue_attempts_no_claim_no_send()
{
	foreach (_queue_attempts_queues() as $name => $queue) {
		q\start($queue, array('ok' => true, 'status' => 200));
		q\db::$refuse = $queue['claim'];
		q\pass($queue);
		pg_assert_same(array(), q\db::$sent, $name . ': nothing is sent');
		pg_assert_same(0, q\row($queue)[0], $name . ': nothing is counted');
	}
}

// A run that starts while the first one waits for the answer sends nothing.
function test_queue_attempts_overlapping_runs_send_once()
{
	foreach (_queue_attempts_queues() as $name => $queue) {
		// Its pass runs under a lock of its own; what keeps two passes apart
		// that both read the row is tested below.
		if ($name === 'visitor') {
			continue;
		}

		q\start($queue, array('ok' => false, 'status' => 503, 'error' => 'HTTP 503'));
		q\db::$during = function () use ($queue) { q\pass($queue); };
		q\pass($queue);
		pg_assert_same(1, count(q\db::$sent), $name . ': sent once');
		pg_assert_same(1, q\row($queue)[0], $name . ': one attempt');
	}
}

// Two passes that read the same visitor row: the second claim finds another
// count and has nothing to send. A row gone since is left out, the others go.
function test_queue_attempts_visitor_claim_is_one_pass_s()
{
	$queues = _queue_attempts_queues();

	if (!$queues) {
		return;
	}

	q\start($queues['visitor'], array());
	q\db::$con->exec('INSERT INTO site_push_queue (message_id, subscription_id, next_at) VALUES (1, 2, 0)');
	$read = array(4 => array('message_id' => 1, 'subscription_id' => 1, 'attempts' => 0), 5 => array('message_id' => 1, 'subscription_id' => 2, 'attempts' => 0));

	pg_assert_same(array(4 => $read[4]), q\pg_site_push_claim(array(4 => $read[4]), 100));
	pg_assert_same(array(5 => $read[5]), q\pg_site_push_claim($read, 101), 'only the row still as it was read, under its index');
	pg_assert_same(array(), q\pg_site_push_claim($read, 102), 'none left');
	pg_assert_same(array(), q\pg_site_push_claim(array(), 103));
}

// The process ends during the send: the attempt stays counted, and the row
// is tried again once its claim has run out.
function test_queue_attempts_process_that_ends_during_the_send()
{
	foreach (_queue_attempts_queues() as $name => $queue) {
		q\start($queue, array('ok' => true, 'status' => 200));
		q\db::$during = function () { throw new RuntimeException('killed'); };
		q\pass($queue);
		pg_assert_same(1, q\row($queue)[0], $name . ': counted');

		q\db::$now += 700;
		q\pass($queue);
		pg_assert_same(2, count(q\db::$sent), $name . ': tried again');
	}
}

// What is no attempt gives back the one its claim counted: a service that
// asked to wait, a record that is not ready.
function test_queue_attempts_what_is_no_attempt()
{
	$queues = _queue_attempts_queues();

	if (!$queues) {
		return;
	}

	foreach (array(array('status' => 429, 'retry_after' => 90), array('status' => 401), array('wait' => 900, 'error' => 'The sale is not sent yet.')) as $answer) {
		q\start($queues['accounting'], $answer);
		q\db::$con->exec('UPDATE accounting_sync SET attempts = 2');
		q\pass($queues['accounting']);
		pg_assert_same(array(2, 'waiting'), array(q\row($queues['accounting'])[0], q\row($queues['accounting'])[2]), 'accounting');
	}

	q\start($queues['visitor'], array('status' => 429, 'retry_after' => 90));
	q\db::$con->exec('UPDATE site_push_queue SET attempts = 2');
	q\pass($queues['visitor']);
	pg_assert_same(array(2, '0'), array(q\row($queues['visitor'])[0], q\row($queues['visitor'])[2]), 'visitor');
}

// A row dropped or left out before anything went out has used up nothing.
function test_queue_attempts_left_out_rows()
{
	$queues = _queue_attempts_queues();

	if (!$queues) {
		return;
	}

	// The receiver's second row waits for the next run after its first failed.
	q\start($queues['webhook'], array('status' => 503));
	q\db::$con->exec(str_replace(':now', (string) q\db::$now, $queues['webhook']['add']));
	q\pass($queues['webhook']);
	pg_assert_same(array('1', '0'), array_map('strval', q\db::$con->query('SELECT attempts FROM api_webhook_queue ORDER BY id')->fetchAll(PDO::FETCH_COLUMN)));

	q\start($queues['webhook'], array('ok' => true));
	q\db::$con->exec("UPDATE api_webhooks SET status = 'disabled'");
	q\pass($queues['webhook']);
	pg_assert_same(null, q\row($queues['webhook']), 'a subscription switched off drops the row');
	pg_assert_same(array(), q\db::$sent);
}

// The panel and the API name the newest error of a subscription: a row on its
// first attempt right now has counted it and has no error to name.
function test_queue_attempts_error_line_skips_a_row_on_its_way()
{
	pg_assert_contains("MAX(CASE WHEN attempts > 0 AND last_error <> '' THEN id END) AS newest", (string) file_get_contents(PG_FUNCTIONS_DIR . '/api_settings.php'));
	pg_assert_same(2, substr_count((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/webhooks.php'), "attempts > 0 AND last_error <> ''"));
}
