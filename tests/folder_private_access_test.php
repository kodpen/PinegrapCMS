<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for who may open a private folder (pg_folder_private_access() in
 * includes/authentication.php): a valid row on the folder or on a folder
 * above it opens it, an ended row counts as no row, and "expired" is the
 * answer only when nothing gives access and a row has ended.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/clock_turn.php');

function _folder_private_access_run()
{
	static $result = null;

	if ($result === null) {
		// The helper and the code it runs each read today's date.
		$output = pg_test_in_one(PG_TEST_ONE_DAY, function () {
			return (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/folder_private_access_run.php') . ' 2>&1');
		});
		$parts = explode('@@RESULT@@', $output);
		$result = (count($parts) === 2) ? json_decode($parts[1], true) : null;

		if (!is_array($result) || (trim($parts[0]) !== '')) {
			throw new Exception('The helper failed: ' . $output);
		}
	}

	return $result;
}

function _folder_private_access_answer($access, $expired)
{
	return array('access' => $access, 'expired' => $expired);
}

// The reported case: the 30 days of the course ended, the parent is held.
function test_folder_private_access_ended_row_leaves_the_parent_open()
{
	$chains = _folder_private_access_run()['chains'];

	foreach (array('today', 'future', 'forever', 'edit') as $parent) {
		pg_assert_same(_folder_private_access_answer(true, false), $chains['ended ' . $parent . ' none']['folder'], 'parent row: ' . $parent);
		pg_assert_same(_folder_private_access_answer(true, false), $chains['ended none ' . $parent]['folder'], 'root row: ' . $parent);
	}
}

// Nothing valid above: still refused, still told that the access ended.
function test_folder_private_access_ended_row_alone_is_expired()
{
	$chains = _folder_private_access_run()['chains'];

	foreach (array('ended none none', 'ended blank none', 'ended ended none', 'ended ended ended', 'none ended none', 'none none ended') as $chain) {
		pg_assert_same(_folder_private_access_answer(false, true), $chains[$chain]['folder'], $chain);
	}

	pg_assert_same(_folder_private_access_answer(false, false), $chains['none none none']['folder'], 'no row at all');
	pg_assert_same(_folder_private_access_answer(false, false), $chains['blank blank blank']['folder'], 'rows without rights');
}

// The end date is the last day of access.
function test_folder_private_access_last_day_counts()
{
	$chains = _folder_private_access_run()['chains'];

	pg_assert_same(_folder_private_access_answer(true, false), $chains['today none none']['folder'], 'ends today');
	pg_assert_same(_folder_private_access_answer(false, true), $chains['ended none none']['folder'], 'ended yesterday');
}

// Every combination of rows over three folders: access exactly when one of
// them is valid, "expired" exactly when none is and one has ended. A folder
// below without a row, and check_view_access(), answer the same.
function test_folder_private_access_every_chain()
{
	$chains = _folder_private_access_run()['chains'];
	$wrong = array();

	pg_assert_same(343, count($chains), 'combinations');

	foreach ($chains as $chain => $answer) {
		$held = explode(' ', $chain);
		$access = (count(array_intersect($held, array('today', 'future', 'forever', 'edit'))) > 0);
		$expected = _folder_private_access_answer($access, !$access && in_array('ended', $held, true));

		if (($answer['folder'] !== $expected) || ($answer['below'] !== $expected) || ($answer['view'] !== $access)) {
			$wrong[] = $chain;
		}
	}

	pg_assert_same(array(), $wrong, 'chains answered wrongly');
}

// The Site API's reader list (api_folder_readers_walk()) names the user exactly
// when the page opens for them.
function test_folder_private_access_api_reader_list_agrees()
{
	$wrong = array();

	foreach (_folder_private_access_run()['chains'] as $chain => $answer) {
		if (($answer['api'] !== $answer['folder']['access']) || ($answer['api_below'] !== $answer['below']['access'])) {
			$wrong[] = $chain;
		}
	}

	pg_assert_same(array(), $wrong, 'chains the API answers differently');
}

// Rows below, beside or of somebody else open nothing.
function test_folder_private_access_unrelated_rows_open_nothing()
{
	$other = _folder_private_access_run()['other'];

	pg_assert_same(_folder_private_access_answer(false, true), $other['rows below and beside'], 'child and sister folders');
	pg_assert_same(_folder_private_access_answer(false, false), $other['another user'], 'another user');
	pg_assert_same(_folder_private_access_answer(true, false), $other['manager'], 'a manager needs no row');
}

// A view right opens nothing while the folder is in the Recycle Bin, and is
// not told as ended; an edit right, held or inherited, and a manager stay.
function test_folder_private_access_in_the_recycle_bin()
{
	$run = _folder_private_access_run();
	$wrong = array();

	pg_assert_same(98, count($run['binned']), 'combinations');

	foreach ($run['binned'] as $case => $answer) {
		$edits = in_array('edit', explode(' ', $case), true);

		if (($answer['private'] !== _folder_private_access_answer($edits, false)) || ($answer['view'] !== $edits)) {
			$wrong[] = $case;
		}
	}

	pg_assert_same(array(), $wrong, 'answered wrongly');
	pg_assert_same(_folder_private_access_answer(true, false), $run['other']['manager in the bin']['private'], 'a manager');
	pg_assert_true($run['other']['manager in the bin']['view'], 'a manager views');
}

// Every reader of a private folder asks the one rule.
function test_folder_private_access_readers_ask_one_rule()
{
	foreach (array(
		'includes/fn/file_open.php'   => 'pg_folder_private_access($folder_id, $viewer[\'id\'], $viewer[\'role\'])',
		'get_page.php'                => 'check_private_access($folder_id)',
		'get_photo_gallery.php'       => 'check_private_access($folder_id)',
		'includes/fn/course_blocks.php' => 'check_private_access((int) $folder_id)',
		'includes/fn/panel_entry.php' => 'pg_folder_private_access($folder_id, (int) $user_id, 3)',
	) as $file => $call) {
		pg_assert_contains($call, (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}
}
