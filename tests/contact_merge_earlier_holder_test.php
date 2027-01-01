<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Unit tests: a contact merge leaves the records an earlier holder of the
 * merged number made where they are, and its question counts those records.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_people.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_number_since.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_merge_move.php');

/**
 * What the helper process answers, null where it cannot run.
 */
function _contact_merge_earlier_run()
{
	static $got = false;

	if ($got === false) {
		$lines = array();
		exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/contact_merge_earlier_holder_run.php') . ' 2>&1', $lines);
		$got = json_decode(implode("\n", $lines), true);
		pg_assert_true(is_array($got), 'the run answers: ' . implode(' ', $lines));
		$got = (is_array($got) && empty($got['skipped'])) ? $got : null;
	}

	return $got;
}

function test_contact_merge_leaves_an_earlier_holders_records()
{
	$got = _contact_merge_earlier_run();

	if ($got === null) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	pg_assert_same(array(1 => 7, 2 => 7, 3 => 30, 4 => 30, 5 => 30, 6 => 7, 7 => 7, 8 => 8), $got['orders'], 'up to the day they stay, an unpaid fee order by its submission; a number never given again moves whole');
	pg_assert_same(array(1 => 0, 2 => 0, 3 => 9000, 4 => 9000, 5 => 9000, 6 => 0, 7 => 0, 8 => 0), $got['orders_changed'], 'GET /orders?modified_since= lists the ones that name another contact now');
	pg_assert_same(array(1 => 30, 2 => 7, 3 => 30), $got['forms']);
	pg_assert_same(array(1 => 7, 2 => 30), $got['email_recipients'], 'a table without a day');
	pg_assert_same(array(1 => 30, 2 => 7), $got['erp_accounts']);
	pg_assert_same(array(1 => 7, 2 => 30, 3 => 7, 4 => 30), $got['ws_refs'], 'another kind of record with that number is not a contact');
	pg_assert_same(array(1 => 7, 2 => 30), $got['ws_channels']);
	pg_assert_same(array(1 => 7, 2 => 30), $got['ws_channels_customer']);
	pg_assert_same(array(1 => 7, 2 => 30, 3 => 0), $got['ws_flow_runs']);
	pg_assert_same(array(array(7, 0), array(30, 0), array(7, 30)), $got['contexts'], 'of two contacts in one context only the one that had its number moves');
	pg_assert_same(array(7, 30), $got['results'], 'a box\'s result is as old as its run');
	pg_assert_same(array(7, 30), $got['events']);
	pg_assert_same(array('{"1":{"kind":"contact","id":7},"2":{"kind":"contact","id":30}}', '{"1":{"kind":"contact","id":30}}'), $got['cells']);
}

function test_contact_merge_counts_what_it_leaves()
{
	$got = _contact_merge_earlier_run();

	if ($got === null) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	pg_assert_same(array(1, 2, 6, 7), $got['left']['orders'], 'the rows the move left are the rows counted');
	pg_assert_same(array(1, 3), $got['left']['ws_flow_run_context']);
	pg_assert_same(array(1), $got['left']['ws_flow_run_results'], 'counted as its run');
	// orders 4, form, mail, ERP account, reference, channel, 2 runs, event, table row
	pg_assert_same(13, $got['records'], 'a channel tied twice and a run named in three places are one record each');
	pg_assert_same(array(), $got['none'], 'no number given again, nothing is left');
	pg_assert_same(array(), $got['conflicts'][0], 'an account that stays behind does not refuse the merge');
	pg_assert_same(array(), $got['conflicts'][1], 'nor one under the number that stays');
}

function test_contact_merge_moves_an_older_account_its_card_names()
{
	$got = _contact_merge_earlier_run();

	if ($got === null) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	$named = $got['named'];
	pg_assert_same(array(4 => 40, 5 => 42, 7 => 44), $named['accounts'], 'named by the card: moves; not named: stays');
	pg_assert_same(array(array(5)), $named['left'], 'only the one that stays is counted');
	pg_assert_same(array(40 => 4, 44 => 0), $named['cards'], 'the card that stays names the account that moved, never an earlier holder\'s under its own number');
	pg_assert_same(array(), $named['one_moves'], 'one moves and one stays: merged');
	pg_assert_same(array(41, 43), array_values($named['two_move']['erp_accounts'] ?? array()), 'two that would both move: refused');
}

function test_contact_merge_keeps_the_account_the_card_named()
{
	$got = _contact_merge_earlier_run();

	if ($got === null) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	pg_assert_same(array(array(52, 52), 11), $got['of_two'], 'both accounts move and the card that stays names the one the merged card named');
}

function test_contact_merge_is_refused_while_an_account_is_undecided()
{
	$got = _contact_merge_earlier_run();

	if ($got === null) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	pg_assert_same(array(array(8, 9), array(8, 9), array(), array()), $got['undecided'], 'under the merged number and the kept one alike, until the card names one');
	pg_assert_contains('$reasons[] = \'undecided\';', pg_test_function_source('pg_contact_merge_refused'));
}

/**
 * Every function that writes contacts.erp_account_id, as file: function.
 */
function _contact_card_account_writers()
{
	$found = array();

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS)) as $file) {
		if ($file->getExtension() !== 'php') {
			continue;
		}

		$source = str_replace("\r", '', (string) file_get_contents($file->getPathname()));

		if ((strpos($source, 'erp_account_id') === false) && (strpos($source, "['mirror']") === false)) {
			continue;
		}

		// Cut at every top-level function; the first part is the file's own code.
		foreach (preg_split('/^(?=function )/m', $source) as $part) {
			if (!preg_match('/\b(UPDATE|INTO)\s+`?contacts`?[\s(]|\bpg_contact_insert\(/i', $part) || !preg_match('/erp_account_id|\[\'mirror\'\]/', $part)) {
				continue;
			}

			$name = preg_match('/^function (\w+)/', $part, $match) ? $match[1] : '';
			$found[] = str_replace('\\', '/', substr($file->getPathname(), strlen(PG_FUNCTIONS_DIR) + 1)) . ': ' . $name;
		}
	}

	sort($found);

	return $found;
}

/**
 * An account older than the day of its contact number is today's holder's
 * when their card names it (pg_contact_account_told()). That holds
 * only while nothing copies the link from erp_accounts.contact_id onto the
 * card: under a number given again that column may still be an earlier
 * holder's. A new writer goes on this list once it writes the card for an
 * account that is the contact's by its own act, never from that column.
 */
function test_contact_card_account_has_a_closed_list_of_writers()
{
	pg_assert_same(array(
		'includes/erp/accounts.php: erp_account_card_write',
		'includes/fn/contact_merge_move.php: pg_contact_holders_move',
	), _contact_card_account_writers(), 'who writes contacts.erp_account_id: the rule for an older account rests on this list');
}

function test_contact_merge_trail_does_not_hand_the_left_records_on()
{
	$got = _contact_merge_earlier_run();

	if ($got === null) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	pg_assert_same(array(30, 0, 0, 30, 30, 30), $got['follows'], 'a record left behind is not followed to the contact that stayed, one of the merged person is');
	pg_assert_same(array('7' => 1000), $got['since_later'], 'a later holder of the number starts at the merge');
}

function test_contact_since_line_of_a_day()
{
	$line = function ($at, $email, $first) {
		return array('created_at' => $at, 'label' => $email, 'before_json' => json_encode(array('first_name' => $first)));
	};
	$ben = $line(500, 'ben@example.test', 'Ben');
	$ada = $line(1000, 'ada@example.test', 'Ada');
	$again = $line(1500, 'ADA@example.test', 'Ada');

	pg_assert_same($ben, pg_contact_since_line(array($ben, $ada), 500), 'made while it was the earlier holder\'s');
	pg_assert_same($ada, pg_contact_since_line(array($ben, $ada), 501));
	pg_assert_same($ben, pg_contact_since_line(array($ben, $ada), 0), 'without a day it is not the later holder\'s');
	pg_assert_same($again, pg_contact_since_line(array($ada, $again), 0), 'one person twice: the last line');
	pg_assert_same(null, pg_contact_since_line(array(), 700));
}

function test_contact_merge_every_moved_holder_has_a_day()
{
	$none = array();

	foreach (pg_contact_holders() as $key => $holder) {
		$table = isset($holder['table']) ? $holder['table'] : $key;

		if (in_array($holder['merge'], array('move', 'one', 'cells', 'flow'), true) && (string) pg_contact_holder_day($table, $holder) === '') {
			$none[] = $key;
		}
	}

	sort($none);
	pg_assert_same(array('customer_rhythm', 'email_recipients'), $none, 'a new holder says when its rows were made');
	pg_assert_same('', pg_contact_holder_day('email_recipients', array()), 'no day: every row of a number given again stays');
	pg_assert_same(null, pg_contact_holder_day('customer_rhythm', array()), 'worked out each night: today\'s holder\'s');
}

function test_contact_merge_question_and_move_ask_one_function()
{
	pg_assert_contains('pg_contact_merge_left(', pg_test_function_source('pg_contact_merge_left_count'), 'the count');
	pg_assert_contains('pg_contact_merge_plan($contacts, $by_hand, $refused, $again)', pg_test_function_source('pg_contact_merge_left_count'), 'over the groups of the merge');
	pg_assert_contains('$left = pg_contact_merge_left($merged_ids);', pg_test_function_source('pg_contact_holders_move'), 'the move');
	pg_assert_contains('pg_contact_merge_plan($contacts, $by_hand, $refused)', pg_test_function_source('merge_contacts'));
	pg_assert_contains('pg_contact_merge_left_count($contacts, true)', pg_test_function_source('pg_contact_merge_question'), 'Merge Selected says it');

	$screen = pg_test_read_source(PG_FUNCTIONS_DIR . '/view_contacts.php');
	pg_assert_contains('pg_contact_merge_left_count(pg_contact_duplicates_to_merge($list_filter), false)', $screen, 'Merge says it');

	pg_assert_same('', pg_contact_merge_left_text(0));
	pg_assert_contains('12', pg_contact_merge_left_text(12));
	pg_assert_same(0, pg_contact_merge_left_records(array()));
	pg_assert_same(2, pg_contact_merge_left_records(array('a' => array('table' => 't', 'ids' => array(1, 2)), 'b' => array('table' => 't', 'ids' => array(2)))));
}

function test_contact_merge_plan_picks_who_stays()
{
	$row = function ($id, $email, $stamp, $user = '') {
		return array('id' => (string) $id, 'email_address' => $email, 'first_name' => 'Ada', 'last_name' => '', 'user_id' => $user, 'timestamp' => (string) $stamp);
	};
	$refused = array();
	$groups = pg_contact_merge_plan(array(
		$row(1, 'ada@example.test', 10), $row(2, 'ADA@example.test', 30), $row(3, 'ada@example.test', 20),
		$row(4, 'zoe@example.test', 90), $row(5, 'zoe@example.test', 10, '7'), $row(6, 'zoe@example.test', 20, '8'),
		$row(7, 'max@example.test', 10, '9'), $row(8, 'max@example.test', 10, '10'),
	), false, $refused);
	$ids = array_map(function ($group) {
		return array($group['keep']['id'], array_column($group['merged'], 'id'));
	}, $groups);

	pg_assert_same(array(array('2', array('3', '1')), array('5', array('4'))), $ids, 'the last changed stays, or the first with an account; accounts are never merged away');
	pg_assert_same(array(), $refused);

	$some = pg_contact_merge_plan(array($row(1, 'ada@example.test', 10), $row(2, 'ada@example.test', 30), $row(3, 'zoe@example.test', 1), $row(4, 'zoe@example.test', 2)), false, $refused, array(3 => 500));
	pg_assert_same(array('4'), array_column(array_column($some, 'keep'), 'id'), 'only the groups asked about');
}
