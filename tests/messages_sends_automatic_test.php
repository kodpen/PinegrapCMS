<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Communication › Sends: an automatic campaign's message is listed under the
 * day it goes out, in two reads (one without a delay by the day it was made,
 * one with a delay by its send time). Which rows each read takes, run on
 * sample rows, and the index the second one needs.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once PG_FUNCTIONS_DIR . '/includes/fn/mail_queue.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/messages_sends.php';

/** The two reads of the automatic messages, as the list sends them. */
function messages_sends_automatic_test_reads(array $input = array(), $now = 1700000000, $role = 2, array $indexes = array('created_timestamp', 'start_time'))
{
	return pg_messages_sends_from(pg_messages_sends_filters($input), array('id' => 77, 'role' => $role), $now, array('automatic'), $indexes)['branches'];
}

/**
 * What the start time in SQL says for one row: the moment it is due, 0 for
 * none or for one sent by hand before it. The same rule as
 * pg_messages_sends_campaign_start_sql(), whose text is pinned below.
 */
function messages_sends_automatic_test_start(array $row, $now)
{
	return (($row['status'] === 'complete') && ($row['start'] > $now)) ? 0 : $row['start'];
}

// A message made nine days ago with an eight-day delay went out yesterday
// and was missing under the default 7 days.
function test_messages_sends_automatic_is_read_twice_by_its_day()
{
	$now = 1700000000;
	$since = $now - 7 * 86400;
	$reads = messages_sends_automatic_test_reads();
	$start = pg_messages_sends_campaign_start_sql($since, $now);

	pg_assert_same(2, count($reads), 'one read a time column');
	pg_assert_contains('c.created_timestamp AS at', $reads[0]['sql'], 'without a delay: the day it was made');
	pg_assert_contains('c.created_timestamp >= ?', $reads[0]['sql']);
	pg_assert_contains('FORCE INDEX (created_timestamp)', $reads[0]['sql'], 'a long period stays on the index');
	pg_assert_true(in_array($since, $reads[0]['params'], true), 'the period in seconds');

	pg_assert_contains($start . ' AS at', $reads[1]['sql'], 'with a delay: the day it goes out');
	pg_assert_contains('c.start_time >= ?', $reads[1]['sql']);
	pg_assert_contains('FORCE INDEX (start_time)', $reads[1]['sql'], 'read on its own index');
	pg_assert_true(in_array(date('Y-m-d H:i:s', $since), $reads[1]['params'], true), 'the period on the site\'s clock');
	pg_assert_true(strpos($reads[1]['sql'], 'c.created_timestamp >= ?') === false, 'not kept to the day it was made');

	foreach ($reads as $read) {
		pg_assert_same(substr_count($read['sql'], '?'), count($read['params']), 'every value is bound');
		pg_assert_contains('c.id * 8 + 6 AS sid', $read['sql'], 'the row id names one branch in both reads');
	}
}

// One condition and its negation, never NULL, part the rows: none is in both
// reads and none in neither.
function test_messages_sends_automatic_reads_share_no_row_and_lose_none()
{
	$now = 1700000000;
	$since = $now - 7 * 86400;
	$delayed = '(' . pg_messages_sends_campaign_start_sql($since, $now) . ' > c.created_timestamp)';
	$reads = messages_sends_automatic_test_reads();

	pg_assert_contains(' AND NOT ' . $delayed, $reads[0]['sql'], 'the first read leaves out the delayed ones');
	pg_assert_contains(' AND ' . $delayed, $reads[1]['sql'], 'the second takes only them');
	pg_assert_true(strpos($reads[1]['sql'], 'NOT ' . $delayed) === false);
	pg_assert_contains(', 0) END)', $delayed, 'no send time reads 0, not NULL');
	pg_assert_contains("WHEN c.status = 'complete' AND c.start_time > '" . date('Y-m-d H:i:s', $now) . "' THEN 0", $delayed, 'sent by hand before its send time: no delay');

	$rows = array(
		'sent at once'                     => array($now - 86400, $now - 86400, 'complete', 'made'),
		'sent at once, long ago'           => array($now - 9 * 86400, $now - 9 * 86400, 'complete', ''),
		'delayed, went out yesterday'      => array($now - 9 * 86400, $now - 86400, 'complete', 'start'),
		'delayed, both in the period'      => array($now - 3 * 86400, $now - 86400, 'complete', 'start'),
		'delayed, still waiting'           => array($now - 9 * 86400, $now + 86400, 'ready', 'start'),
		'delayed, went out long ago'       => array($now - 30 * 86400, $now - 9 * 86400, 'complete', ''),
		'on the first moment'              => array($since, $since, 'complete', 'made'),
		'due on the first moment'          => array($since - 5, $since, 'complete', 'start'),
		'no send time'                     => array($now - 86400, 0, 'ready', 'made'),
		'sent by hand before its time'     => array($now - 86400, $now + 86400, 'complete', 'made'),
		'sent by hand, made long ago'      => array($now - 9 * 86400, $now + 86400, 'complete', ''),
	);

	foreach ($rows as $name => $row) {
		$start = messages_sends_automatic_test_start(array('start' => $row[1], 'status' => $row[2]), $now);
		$is_delayed = $start > $row[0];
		$made = !$is_delayed && ($row[0] >= $since);
		$due = $is_delayed && ($row[1] >= $since);
		$listed = max($row[0], $start) >= $since;

		pg_assert_same($row[3], $made ? 'made' : ($due ? 'start' : ''), $name);
		pg_assert_same($listed ? 1 : 0, (int) $made + (int) $due, $name . ': in one read when its day is in the period');
	}
}

function test_messages_sends_automatic_reads_keep_the_filters_and_rights()
{
	foreach (messages_sends_automatic_test_reads(array('state' => 'failed', 'source' => 'profile'), 1700000000, 3) as $read) {
		pg_assert_contains('c.created_user_id = ?', $read['sql'], 'kept to its maker');
		pg_assert_true(in_array(77, $read['params'], true) && in_array('failed', $read['params'], true) && in_array('profile', $read['params'], true));
		pg_assert_same(substr_count($read['sql'], '?'), count($read['params']));
	}

	pg_assert_same(1, count(messages_sends_automatic_test_reads(array('channel' => 'sms'))), 'no automatic message under SMS: the empty read');
	pg_assert_contains('WHERE 1 = 0', messages_sends_automatic_test_reads(array('channel' => 'sms'))[0]['sql']);
}

// A hint on a missing index fails the query without a word, and the list
// would read empty: a site whose files are newer than its tables gets the
// same read without the hint.
function test_messages_sends_automatic_hints_only_an_index_that_is_there()
{
	$with = messages_sends_automatic_test_reads();
	$old = messages_sends_automatic_test_reads(array(), 1700000000, 2, array('created_timestamp'));
	$none = messages_sends_automatic_test_reads(array(), 1700000000, 2, array());

	pg_assert_contains('FORCE INDEX (created_timestamp)', $old[0]['sql']);
	pg_assert_true(strpos($old[1]['sql'], 'FORCE INDEX') === false, 'the step has not run: no hint on start_time');
	pg_assert_same(2, count($none));

	foreach ($with as $number => $read) {
		pg_assert_true(strpos($none[$number]['sql'], 'FORCE INDEX') === false);
		pg_assert_same(preg_replace('/ FORCE INDEX \(\w+\)/', '', $read['sql']), $none[$number]['sql'], 'the same read otherwise');
		pg_assert_same($read['params'], $none[$number]['params']);
	}

	pg_assert_true(strpos(pg_messages_sends_from(pg_messages_sends_filters(array()), array('id' => 77, 'role' => 2), 1700000000, array('automatic'))['sql'], 'FORCE INDEX') === false, 'no answer from the probe: no hint');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/messages_sends.php');
	pg_assert_contains('pg_messages_sends_ready_branches(), pg_messages_sends_campaign_indexes())', $source, 'the list asks the probe');
}

function test_messages_sends_automatic_indexes_are_there()
{
	$baseline = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/install/baseline.sql');
	$table = preg_match('/^CREATE TABLE `email_campaigns` \(\n(.*?)\n\) ENGINE/ms', $baseline, $match) ? $match[1] : '';
	pg_assert_contains('KEY `start_time` (`start_time`)', $table, 'a new site');
	pg_assert_contains('KEY `created_timestamp` (`created_timestamp`)', $table);

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');
	$step = preg_match('/^function upgrade_2026_11_0_campaign_start_index\(\) \{\n(.*?)\n\}\n/ms', $source, $match) ? $match[1] : '';
	pg_assert_contains("install_add_index('email_campaigns', 'start_time', \"INDEX start_time (start_time)\")", $step, 'an upgraded one');
	pg_assert_true(strpos($source, "\tupgrade_2026_11_0_campaign_start_index();") > strpos($source, "\tupgrade_2026_11_0_session_kind();"), 'called, after the step before it');
}
