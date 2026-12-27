<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the conversation timeline's server read: the first words never
 * cut inside a letter drawn of several code points, a task's row only for
 * a reader who may see the task, and the words written into a record (a
 * task's title, a poll's option, an approval's title, a check-in's
 * question) read with this reader's tags rather than as raw tokens.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/conversation_timeline.php');

// The read's source, '' when it is not there.
function workspace_conversation_timeline_hunt_test_source()
{
	$file = PG_FUNCTIONS_DIR . '/includes/workspace/conversation_timeline.php';

	return is_file($file) ? str_replace("\r\n", "\n", (string) file_get_contents($file)) : '';
}

function test_workspace_conversation_timeline_hunt_cut_keeps_clusters()
{
	// A family emoji is seven code points; the cut falls inside it at 100.
	$family = "\u{1F468}\u{200D}\u{1F469}\u{200D}\u{1F467}\u{200D}\u{1F466}";
	$text = str_repeat('x', 96) . $family . ' and more words after it';
	$cut = ws_conversation_timeline_cut($text);

	pg_assert_same(str_repeat('x', 96) . '…', $cut, 'the emoji goes whole, not in part');

	$flag = "\u{1F1F9}\u{1F1F7}";
	$cut = ws_conversation_timeline_cut(str_repeat('y', 98) . $flag . ' tail tail tail');
	pg_assert_same(str_repeat('y', 98) . '…', $cut, 'a flag is not split into a lone letter');

	$accent = "e\u{0301}";
	$cut = ws_conversation_timeline_cut(str_repeat('z', 98) . $accent . 'abc def');
	pg_assert_same(str_repeat('z', 98) . '…', $cut, 'an accent stays with its letter');

	$short = str_repeat('w', 50) . $family;
	pg_assert_same($short, ws_conversation_timeline_cut($short), 'a short text is kept whole');

	$cut = ws_conversation_timeline_cut(str_repeat('word ', 40));
	pg_assert_same('word…', mb_substr($cut, -5), 'still cut on a word');
	pg_assert_true(mb_strlen($cut) <= WS_CONVERSATION_TIMELINE_TEXT, 'still at most the length');
}

function test_workspace_conversation_timeline_hunt_task_rows_gated()
{
	$source = workspace_conversation_timeline_hunt_test_source();

	pg_assert_true(strpos($source, 'ws_can_see_task($viewer, $task)') !== false, 'a task outside the message\'s channel is gated by ws_can_see_task()');
	pg_assert_true(strpos($source, "((int) \$task['channel_id'] === (\$channels[\$message_id] ?? -1))") !== false, 'a task still in the channel needs no further check');
	pg_assert_true(substr_count($source, 'channel_id, creator_id, department_id FROM ws_tasks') === 2, 'both task reads take what the gate needs');
}

function test_workspace_conversation_timeline_hunt_record_words_plain()
{
	$source = workspace_conversation_timeline_hunt_test_source();

	foreach (array("\$plain(\$task['title'])", "\$plain(\$option['label'])", "\$plain(\$approval['title'])", "\$plain(\$checkin['question'])") as $needle) {
		pg_assert_true(strpos($source, $needle) !== false, $needle . ' is read as plain words with this reader\'s tags');
	}

	pg_assert_true(strpos($source, "(string) \$approval['title'], \$result") === false, 'no approval title as its raw text');
	pg_assert_true(strpos($source, "'checkin', (string) \$checkin['question']") === false, 'no check-in question as its raw text');
}
