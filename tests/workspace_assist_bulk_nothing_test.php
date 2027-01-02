<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for how the changes of an assistant's job are counted
 * (includes/workspace/assist_card.php, assist_jobs.php): what was written, and
 * apart from it a bulk change that found nothing to write or whose records
 * were all refused.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_words.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_record.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_bulk.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bulk_reach.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function workspace_assist_bulk_nothing_row($status, $done = null, $failed = 0)
{
	return ($done === null) ? array('status' => $status, 'action' => 'update', 'snapshot' => '')
		: array('status' => $status, 'action' => 'bulk', 'snapshot' => json_encode(array('ids' => array(), 'done' => $done, 'failed' => $failed)));
}

// A yes on every row, then what the rows hold.
function workspace_assist_bulk_nothing_pressed($rows, $answers = array())
{
	return ws_assist_decide_each(array_keys($rows), function ($id) {
		return true;
	}, function ($id) use ($answers) {
		return $answers[$id] ?? true;
	}, function ($ids) use ($rows) {
		return array_map('ws_assist_decided_as', array_intersect_key($rows, array_flip($ids)));
	});
}

function workspace_assist_bulk_nothing_said($counts, $asked = 0)
{
	return ws_assist_decide_all_text(true, $counts['done'], $counts['left'], $counts['failed'], $counts['waiting'], $asked, $counts);
}

function test_workspace_assist_bulk_nothing_decided_as()
{
	pg_assert_same('done', ws_assist_decided_as(workspace_assist_bulk_nothing_row('applied')));
	pg_assert_same('done', ws_assist_decided_as(workspace_assist_bulk_nothing_row('applied', 2)));
	pg_assert_same('done', ws_assist_decided_as(workspace_assist_bulk_nothing_row('applied', 2, 3)), 'some written, some refused: applied');
	pg_assert_same('nothing', ws_assist_decided_as(workspace_assist_bulk_nothing_row('applied', 0)));
	pg_assert_same('refused', ws_assist_decided_as(workspace_assist_bulk_nothing_row('failed', 0, 2)));
	pg_assert_same('writing', ws_assist_decided_as(workspace_assist_bulk_nothing_row('applying', 40)));
	pg_assert_same('waiting', ws_assist_decided_as(workspace_assist_bulk_nothing_row('pending')));
	pg_assert_same('failed', ws_assist_decided_as(workspace_assist_bulk_nothing_row('stale')));
}

function test_workspace_assist_bulk_nothing_approve_all()
{
	$applied = workspace_assist_bulk_nothing_row('applied');
	$nothing = workspace_assist_bulk_nothing_row('applied', 0);
	$some = workspace_assist_bulk_nothing_row('applied', 1, 1);
	$refused = workspace_assist_bulk_nothing_row('failed', 0, 2);
	$writing = workspace_assist_bulk_nothing_row('applying', 40);

	foreach (array(
		'Nothing was changed.' => array($nothing),
		'1 change applied.' => array($some),
		'1 change applied. 1 changed nothing.' => array($applied, $nothing),
		'2 changes applied. 1 changed nothing. 1 could not be applied.' => array($applied, $some, $nothing, $refused),
		'0 changes applied. 1 could not be applied.' => array($refused),
		'Nothing was changed. 1 could not be applied.' => array($nothing, $refused),
		'1 still being applied.' => array($writing),
		'1 still being applied. 1 changed nothing.' => array($writing, $nothing),
	) as $sentence => $rows) {
		pg_assert_same($sentence, workspace_assist_bulk_nothing_said(workspace_assist_bulk_nothing_pressed($rows)));
	}
}

// "Apply none": the last yes writes them all, the earlier answers only waited.
function test_workspace_assist_bulk_nothing_last_yes_writes_all()
{
	$applied = workspace_assist_bulk_nothing_row('applied');
	$counts = workspace_assist_bulk_nothing_pressed(array(5 => $applied, 6 => $applied, 7 => $applied), array(5 => 'waiting', 6 => 'waiting'));

	pg_assert_same(3, $counts['done']);
	pg_assert_same(0, $counts['waiting']);
	pg_assert_same('3 changes applied.', workspace_assist_bulk_nothing_said($counts));

	$short = workspace_assist_bulk_nothing_pressed(array(5 => workspace_assist_bulk_nothing_row('pending')), array(5 => 'waiting'));
	pg_assert_same('1 approved, waiting for the other deciders.', workspace_assist_bulk_nothing_said($short));

	$refused = workspace_assist_bulk_nothing_pressed(array(5 => $applied), array(5 => false));
	pg_assert_same(array(0, 1), array($refused['done'], $refused['failed']), 'a press that was refused stays refused');
}

// Only a stale change says that its record changed meanwhile: one the write
// refused, or that still waits, has its own reason on its row.
function test_workspace_assist_bulk_nothing_refused_says_no_false_reason()
{
	$single = array('status' => 'failed', 'action' => 'update', 'snapshot' => '');

	foreach (array(
		'0 changes applied. 1 could not be applied.' => $single,
		'0 changes applied. 1 could not be applied: the record changed meanwhile.' => array('status' => 'stale') + $single,
	) as $sentence => $row) {
		pg_assert_same($sentence, workspace_assist_bulk_nothing_said(workspace_assist_bulk_nothing_pressed(array(5 => $row), array(5 => false))));
	}

	$waits = workspace_assist_bulk_nothing_pressed(array(5 => array('status' => 'pending') + $single), array(5 => false));
	pg_assert_same(array(1, 0), array($waits['refused'], $waits['failed']));
}

// The job counts it with what was not applied, and the card agrees.
function test_workspace_assist_bulk_nothing_job()
{
	$nothing = array('id' => 1, 'record_type' => 'product', 'record_id' => 0, 'status' => 'applied', 'nothing' => true);
	$applied = array('id' => 2, 'record_type' => 'product', 'record_id' => 7, 'status' => 'applied');
	$alone = ws_assist_counts(array(), array($nothing));
	$both = ws_assist_counts(array(), array($nothing, $applied));

	pg_assert_same(array(0, 1), array($alone['applied'], $alone['rejected']));
	pg_assert_same('rejected', ws_assist_outcome($alone));
	pg_assert_same(array(1, 1), array($both['applied'], $both['rejected']));
	pg_assert_same('1 change applied', ws_assist_card_pill('done', 'changed', $both)['label']);
	pg_assert_same('None of the proposed changes was applied.', ws_assist_words_now(array('text' => '', 'total' => 1, 'applied' => 0), $alone)['short']);

	$rows = array('4' => workspace_assist_bulk_nothing_row('applied', 0), '5' => workspace_assist_bulk_nothing_row('applied', 3));
	$weighed = ws_assist_changes_weighed(array(array('id' => 4, 'status' => 'applied'), array('id' => 5, 'status' => 'applied'), array('id' => 6, 'status' => 'pending'), array('id' => -4, 'status' => 'applied')),
		function ($ids) use ($rows) {
			pg_assert_same(array(4, 5), $ids, 'only applied changes are read, no page design');

			return $rows;
		});
	pg_assert_same(array(true, false, false, false), array_map(function ($change) {
		return !empty($change['nothing']);
	}, $weighed));

	// Every reader that counts a job's changes weighs them first.
	foreach (array('assist_jobs.php', 'assist_words.php', 'assist_card.php', 'assist_record.php', 'site_keeper_runs.php', 'api_assist_jobs.php') as $file) {
		pg_assert_contains('ws_assist_changes_weighed(', str_replace('weighed(array_merge(', 'weighed(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file)), $file);
	}
}

// The row and the run record say it in the words of a conversation's card.
function test_workspace_assist_bulk_nothing_row_and_record()
{
	$entry = function ($status, $done, $outcome) {
		return array('status' => $status, 'bulk' => array('total' => 2, 'progress' => array('done' => $done, 'outcome' => $outcome)));
	};

	pg_assert_same('0 / 2 records · nothing was changed', ws_assist_bulk_line($entry('applied', 0, 'nothing was changed')));
	pg_assert_same('0 / 2 records', ws_assist_bulk_line($entry('applying', 0, 'nothing was changed')), 'not said while it is written');
	pg_assert_same('2 / 2 records', ws_assist_bulk_line($entry('applied', 2, '')));

	$say = function ($values) {
		return ws_assist_record_sentence(array('t' => 1, 'kind' => 'decided', 'values' => $values, 'tokens' => 0, 'item' => 0), array('title' => function () {
			return 'Products';
		}, 'change' => function () {
			return array('product', 0);
		}, 'place' => function () {
			return '';
		}))['text'];
	};

	pg_assert_same('Nothing was changed.', $say(array('change' => 4, 'status' => 'applied', 'nothing' => 1)));
	pg_assert_same('The change was applied', $say(array('change' => 4, 'status' => 'applied')));
}
