<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The ids the Workspace's API reads inside a list of objects are whole or
 * refused: "500-BLK" is not record 500. A linked record of a task, a proposed
 * change, and the people of a task an assistant's answer proposes, who are
 * left out by name while the proposal stays.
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

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');

function test_ws_api_ids_whole_number_rule()
{
	foreach (array(500, '500', ' 500 ', 500.0, 0, '-3') as $value) {
		pg_assert_true(pg_is_whole_number($value), var_export($value, true));
	}

	foreach (array('500-BLK', 501.9, '1e3', '0500', '', 'abc', true, false, null, array(5)) as $value) {
		pg_assert_false(pg_is_whole_number($value), var_export($value, true));
	}
}

function test_ws_api_ids_task_refs_keep_a_whole_id()
{
	$data = ws_api_task_input(array('refs' => array(array('type' => 'product', 'id' => 500), array('type' => 'order', 'id' => ' 12 '), array('type' => 'nothing', 'id' => '5-x'))));

	pg_assert_same(array(array('type' => 'product', 'id' => 500), array('type' => 'order', 'id' => 12)), $data['refs']);
}

// api_fail_validation() ends the request, so the refusals are met in a
// process of their own (tests/helpers/ws_task_refs_run.php).
function test_ws_api_ids_task_refs_refuse_the_digits_at_the_front()
{
	$ids = array('"500-BLK"', '501.9', 'true', '"abc"', '[5]');
	$out = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/ws_task_refs_run.php') . ' '
		. implode(' ', array_map('escapeshellarg', array_merge($ids, array('500')))) . ' 2>&1');

	foreach ($ids as $id) {
		pg_assert_contains($id . ' REFUSED refs: ', $out, $id . ' is refused');
	}

	pg_assert_same(count($ids), substr_count($out, 'refs[1].id'), 'each by its name');
	pg_assert_contains('500 READ', $out);
}

// ws_changes_input() reads the database around it: the check stands above
// the first use of the id, and says the field.
function test_ws_api_ids_change_is_checked_before_its_id_is_used()
{
	$source = pg_test_function_source('ws_changes_input');
	$check = strpos($source, "!pg_is_whole_number(\$change['id'])");
	$cast = strpos($source, "\$record_id = (int) (\$change['id'] ?? 0);");

	pg_assert_true(($check !== false) && ($cast !== false) && ($check < $cast), 'checked first');
}

function test_ws_api_ids_draft_people_are_read_whole()
{
	$read = ws_api_claude_draft_people(array(5, '7', '5-x', 999, true, '<@user:7>', '', null, 5), array(1, 5, 7));

	pg_assert_same(array(5, 7), $read['people'], '"5-x" and true are nobody');
	pg_assert_same(array('5-x', '999', 'true', 'user:7'), $read['left_out'], 'said, without the marks of a mention');
	pg_assert_same(array('people' => array(), 'left_out' => array()), ws_api_claude_draft_people(array(), array(1)));
}

function test_ws_api_ids_answer_says_who_was_left_out()
{
	$drafts = array(
		array('title' => 'Order beans', 'left_out' => array()),
		array('title' => 'Call <@user:3>', 'left_out' => array('5-x')),
	);
	$text = ws_api_claude_text_with_left_out('Here are two tasks.', $drafts);

	pg_assert_true(strpos($text, "Here are two tasks.\n\n") === 0, 'after the answer');
	pg_assert_contains('5-x', $text);
	pg_assert_false(strpos($text, 'Order beans') !== false, 'a whole one is not mentioned');
	pg_assert_false(strpos($text, '<@user') !== false, 'nobody is mentioned by it');
	pg_assert_same('Same.', ws_api_claude_text_with_left_out('Same.', array($drafts[0])));

	$long = ws_api_claude_text_with_left_out(str_repeat('a', WS_MESSAGE_MAX - 5), $drafts);
	pg_assert_true(mb_strlen($long) <= WS_MESSAGE_MAX, 'still a message');
	pg_assert_contains('5-x', $long);
}
