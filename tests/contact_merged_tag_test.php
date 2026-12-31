<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what still names a contact by its old number after a merge: a
 * Workspace tag (ws_refs_resolve(), ws_refs_store(), ws_ref_source_write())
 * and a saved link to edit_contact.php. Each follows the contact that
 * stayed, and the right to see is asked for that contact.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_ws_records.php');

function test_contact_merged_tag_store()
{
	$tag = function ($type, $id) {
		return array('sigil' => '#', 'type' => $type, 'id' => $id);
	};
	$into = array(3 => 8);
	$got = ws_ref_tokens_stayed(array($tag('contact', 3), $tag('order', 3), $tag('contact', 5)), function ($ids) use ($into) {
		return array_intersect_key($into, array_flip($ids));
	});

	pg_assert_same(array(8, 3, 5), array_column($got, 'id'), 'the contact alone, an order of the same number stays');
	pg_assert_same(array(array('type' => 'order', 'id' => 3)), ws_ref_tokens_stayed(array(array('type' => 'order', 'id' => 3)), function () {
		pg_assert_true(false, 'nothing is read without a contact tag');
	}));

	$both = ws_ref_tokens_stayed(array($tag('contact', 3), $tag('contact', 8)), function () use ($into) {
		return $into;
	});
	pg_assert_same(array(8), array_column($both, 'id'), 'the old and the new number of one contact are one tag');
}

/** What tests/helpers/contact_tag_day_run.php answers, null without pdo_sqlite. */
function _contact_tag_day_run()
{
	static $got = false;

	if ($got === false) {
		$lines = array();
		exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/contact_tag_day_run.php') . ' 2>&1', $lines);
		$got = json_decode(implode("\n", $lines), true);
		pg_assert_true(is_array($got), 'the run answers: ' . implode(' ', $lines));
	}

	return (is_array($got) && !isset($got['skipped'])) ? $got : null;
}

// 7 was merged into 30 and given out again, 8 was given out again and then
// merged into 30, 9 was merged into 30.
function test_contact_merged_tag_is_of_the_day_of_its_text()
{
	$got = _contact_tag_day_run();

	if ($got === null) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	pg_assert_same(array('contact:7', 'contact:30', 'order:7'), $got['new'], 'a text of today names the contacts of today');
	pg_assert_same(array('contact:30', 'contact:8', 'order:7'), $got['old'], 'an old text names those of its day');
	pg_assert_same(array('contact:7', 'contact:30'), $got['added'], 'a tag the change put in is of today');
	pg_assert_same(array('contact:7', 'contact:30'), $got['again'], 'and stays so when the text is changed again');
	pg_assert_same(array('contact:30'), $got['kept'], 'a tag the text had is of its day');
	pg_assert_same(array('contact:7', 'contact:30'), $got['copy 50'], 'a new copy takes a tag put in later as its message keeps it');
	pg_assert_same(array('contact:30'), $got['copy 60'], 'and one of the message\'s day as of that day');
}

// Whoever writes the tags of a text that was there before says when it was
// written; a new text has no day.
function test_contact_merged_tag_callers()
{
	$stores = array(
		'ws_message_edit' => array(1, "(int) \$message['created_at'], \$old_tokens)"),
		'ws_thread_copy_sync' => array(2, "(int) \$message['created_at']"),
		'ws_task_update' => array(1, "(int) \$task['created_at'], ws_tokens(\$task['description']))"),
		'_pg_privacy_ws_message_write' => array(1, "(int) (\$at ?? \$message['created_at']))"),
	);

	foreach ($stores as $function => $expected) {
		$source = pg_test_function_source($function);
		preg_match_all('/ws_refs_store\(.*?;/s', $source, $calls);
		pg_assert_same($expected[0], count($calls[0]), $function);

		foreach ($calls[0] as $call) {
			pg_assert_contains($expected[1], $call, $function);
		}
	}
}

function test_contact_merged_tag_wiring()
{
	foreach (array('ws_refs_store', 'ws_ref_source_write') as $function) {
		pg_assert_contains('ws_ref_tokens_stayed(', pg_test_function_source($function), $function);
	}

	$source = pg_test_function_source('ws_refs_resolve');
	$stayed = strpos($source, 'ws_contacts_stayed($gone)');
	$right = strpos($source, 'ws_viewer_contacts_open($viewer, ');
	pg_assert_true(($stayed !== false) && ($right !== false) && ($stayed < $right), 'the contact that stayed is found before the right is asked');
}

// An old link goes on only when the person may open the contact that stayed.
function test_contact_merged_old_link()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_contact.php');
	$into = strpos($source, 'pg_contact_merged_into($id)');
	$right = strpos($source, 'validate_contact_access($user, $stayed_id)');
	$go = strpos($source, "header('Location: '", (int) $right);
	$gone = strpos($source, "output_error(lang('Record not found.')");

	pg_assert_true(($into !== false) && ($into < $right) && ($right < $go) && ($go < $gone), 'found, asked, sent on, else the answer of a missing contact');
}
