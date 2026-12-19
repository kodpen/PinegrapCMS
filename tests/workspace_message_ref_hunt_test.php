<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the faults found reading the Workspace message tag
 * (<#message:N>, includes/workspace/message_refs.php): the # list's Message
 * kind offers no system line, the cut never splits an emoji, and the texts
 * kept for other readers (a poll's result line, a flow's mention event)
 * read a message tag as its number alone.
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
require_once(__DIR__ . '/helpers/source_reader.php');

function test_workspace_message_ref_hunt_search_rows_leave_system_lines_out()
{
	$refs = array(
		'message:1' => array('known' => true, 'message' => array('id' => 1, 'kind' => 'system', 'text' => 'Ayşe joined the channel.')),
		'message:2' => array('known' => true, 'message' => array('id' => 2, 'kind' => 'message', 'text' => 'Hello')),
	);
	$rows = ws_message_ref_search_rows($refs, array(1, 2), 8);

	pg_assert_same(1, count($rows), 'a system line is no message to point at (Copy as reference is not offered on it)');
	pg_assert_same(2, $rows[0]['id']);
}

function test_workspace_message_ref_hunt_search_queries_skip_system_lines()
{
	$source = pg_test_function_source('ws_message_ref_search');

	pg_assert_same(2, substr_count($source, "kind <> 'system'"), 'the latest and the number queries read no system line, so ten real messages are offered');
}

function test_workspace_message_ref_hunt_cut_keeps_emoji_whole()
{
	$flag = "\u{1F1F9}\u{1F1F7}";
	$family = "\u{1F468}\u{200D}\u{1F469}\u{200D}\u{1F467}";

	pg_assert_same(str_repeat('a', 9) . $flag . '…', ws_message_ref_cut(str_repeat('a', 9) . $flag . 'bbbb', 11), 'a flag is one letter, never cut in half');
	pg_assert_same(str_repeat('a', 9) . $family . '…', ws_message_ref_cut(str_repeat('a', 9) . $family . 'bbbb', 11), 'a family is one letter, never cut into one face');
	pg_assert_same(str_repeat('a', 9) . $flag, ws_message_ref_cut(str_repeat('a', 9) . $flag, 10), 'ten letters fit in ten');
	pg_assert_same('İstanbul ılık', ws_message_ref_cut('İstanbul ılık', 13), 'Turkish letters count once each');
	pg_assert_same('Şeker…', ws_message_ref_cut('Şeker çiçeği', 6));
	pg_assert_same('a b', ws_message_ref_cut(" a \n\n b "), 'one line');
}

function test_workspace_message_ref_hunt_poll_result_reads_tags_as_numbers()
{
	$source = pg_test_function_source('ws_poll_close');

	pg_assert_true((bool) preg_match('/\$question_body = ws_message_refs_as_numbers\(/', $source),
		'the result line is posted for every reader of the channel: a message tag in the question is its number, not the asker\'s view of it');
}

function test_workspace_message_ref_hunt_flow_mention_reads_tags_as_numbers()
{
	$source = pg_test_function_source('ws_flow_mention_after_send');

	pg_assert_true((bool) preg_match('/\$text = ws_plain_text\(\$viewer, \(string\) \$body, null, false, true\)/', $source),
		'the event text goes on to the flow: a message tag in it is its number and every other # tag its kind\'s word, as the webhooks read it');
}
