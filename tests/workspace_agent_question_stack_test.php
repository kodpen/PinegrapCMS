<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what an agent question gives the conversation beside its box
 * (agent_question_stack.php): the answer's line (its words, "Other", several
 * answers, written once) and the stack of open questions waiting for the
 * reader (who is asked, the order, the bound, its mark).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/message_refs.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/poll_again.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/agent_question.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/agent_question_stack.php');

function ws_question_stack_test_source($file, $function)
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file);
	$start = strpos($source, "\nfunction " . $function . '(');

	return ($start === false) ? '' : substr($source, $start, strpos($source, "\n}\n", $start) - $start);
}

function test_ws_question_line_names_who_answered_the_question_and_the_answer()
{
	pg_assert_same('<@user:7> answered: Which courier? — Blue Line', ws_agent_question_line_text(7, 'Which courier?', 'Blue Line'));
	pg_assert_same('<@user:7> answered: Which days? — Monday, Friday, "and holidays"',
		ws_agent_question_line_text(7, 'Which days?', ws_agent_question_answer_text(array('labels' => array('Monday', 'Friday'), 'other_text' => 'and holidays'))), 'several answers and "Other"');
	pg_assert_same('<@user:7> answered: Blue', ws_agent_question_line_text(7, '', 'Blue'), 'a question that is a picture alone');
}

// The question and the answer are each cut to the line; a tag is one letter
// and stays whole.
function test_ws_question_line_cuts_the_question_and_the_answer()
{
	$line = ws_agent_question_line_text(7, str_repeat('ğ', 500), str_repeat('b', 300));

	pg_assert_same('<@user:7> answered: ' . str_repeat('ğ', 159) . '… — ' . str_repeat('b', 159) . '…', $line);
	pg_assert_same('<@user:7> answered: Where? — In <#task:5>', ws_agent_question_line_text(7, 'Where?', "In\n<#task:5>"), 'the answer on one line, its tag whole');
	pg_assert_same('Ship <#order:41> now', ws_agent_question_line_cut('Ship <#order:41> now', 10), 'ten letters with the tag');
	pg_assert_same('Ship <#order:41>…', ws_agent_question_line_cut('Ship <#order:41> now', 7));
	pg_assert_same('a <#task:1> b <#task:2>', ws_agent_question_line_cut("a <#task:1>\nb <#task:2>"), 'one line, each tag in its place');
}

// Several lines on "Other": one line in the conversation, whole when opened.
function test_ws_question_line_folds_the_lines_and_opens_them()
{
	$answer = ws_agent_question_answer_text(array('labels' => array(), 'other_text' => "Monday\n\nand Friday"));
	pg_assert_contains('"Monday and Friday"', ws_agent_question_line_text(7, 'Which days?', $answer));

	$viewer = array('id' => 1);
	pg_assert_same("Monday\n\nand Friday", ws_agent_question_line_words($viewer, "Monday\n\nand Friday", array()));
	pg_assert_same("see Launch\nthen", ws_agent_question_line_words($viewer, "see <#task:5>\nthen", array('task:5' => array('label' => 'Launch'))), 'a tag as the reader may see it');
	pg_assert_same("a\n\nb", ws_agent_question_line_words($viewer, "a\n\n<#task:9>\nb", array()), 'a tag that shows nothing leaves one empty line');
	pg_assert_same('', ws_agent_question_line_words($viewer, '', array()));
}

function test_ws_question_line_answer_lists_the_chosen_rows()
{
	$options = array(
		array('id' => 1, 'label' => 'Bar', 'description' => 'Under the head', 'other' => 0, 'file_id' => 9),
		array('id' => 2, 'label' => 'Box', 'description' => '', 'other' => 0),
		array('id' => 3, 'label' => 'Other', 'description' => '', 'other' => 1),
	);

	pg_assert_same(array(
		array('label' => 'Bar', 'description' => 'Under the head', 'text' => '', 'picture' => array('file_id' => 9)),
		array('label' => 'Other', 'description' => '', 'text' => 'Both', 'picture' => null),
	), ws_agent_question_line_answer($options, array(array('option_id' => 3, 'other_text' => 'Both'), array('option_id' => 1, 'other_text' => '')), array(9 => array('file_id' => 9))));
}

// A page of plain system lines asks nothing; every shipped language's words
// of the answer's line are known by.
function test_ws_question_line_is_asked_for_only_where_it_can_be()
{
	foreach (array('<@user:7> joined the channel', 'The price of Shirt changed: 5', '<#task:5> moved: done', '') as $body) {
		pg_assert_false(ws_agent_question_line_may_be($body), $body);
	}

	pg_assert_true(ws_agent_question_line_may_be('<@user:7> answered: Blue'));

	$found = 0;

	foreach ((array) glob(PG_FUNCTIONS_DIR . '/includes/local/*') as $place) {
		foreach (is_dir($place) ? (array) glob($place . '/*.json') : array($place) as $file) {
			$words = json_decode((string) file_get_contents($file), true);

			if (isset($words['{var:1} answered: {var:2}'])) {
				$found++;
				pg_assert_true(ws_agent_question_line_may_be(strtr($words['{var:1} answered: {var:2}'], array('{var:1}' => '<@user:7>', '{var:2}' => 'Blue'))), $file);
			}
		}
	}

	pg_assert_true($found > 0, 'the line is translated');
	pg_assert_contains('ws_agent_question_line_may_be($row[\'body\'])', ws_question_stack_test_source('agent_question_stack.php', 'ws_agent_question_lines_map'));
}

// Written once: by the answer that settled the question, before the agent is
// woken; closing and a second answer never reach it.
function test_ws_question_line_is_written_by_the_settling_answer()
{
	$vote = ws_question_stack_test_source('interact.php', 'ws_poll_vote');
	$settle = strpos($vote, 'ws_agent_question_settle(');
	$votes = strpos($vote, 'ws_poll_vote_write(');
	$line = strpos($vote, 'ws_agent_question_line_write(');
	$wake = strpos($vote, 'ws_agent_question_wake(');

	pg_assert_true($settle && ($settle < $votes) && ($votes < $line) && ($line < $wake), 'settle, votes, line, wake');
	pg_assert_same(1, substr_count($vote, 'ws_agent_question_line_write('));

	$write = ws_question_stack_test_source('agent_question_stack.php', 'ws_agent_question_line_write');
	pg_assert_contains('ws_message_system(', $write);
	pg_assert_false(strpos($write, 'ws_notify') !== false, 'rings nobody');
	pg_assert_contains('ws_agent_question_message_deleted(', ws_question_stack_test_source('messages.php', 'ws_message_delete'));
}

// The same people ws_question_asked_ids() names.
function test_ws_question_stack_asks_whom_the_question_asks()
{
	$readers = array(4, 5, 7);
	$reads = function ($user_id) use ($readers) { return in_array($user_id, $readers, true); };

	pg_assert_true(ws_question_stack_asks(4, array(4, 9), array(7), $reads), 'mentioned');
	pg_assert_false(ws_question_stack_asks(7, array(4), array(7), $reads), 'an owner while a mentioned person reads');
	pg_assert_true(ws_question_stack_asks(7, array(), array(7), $reads), 'an owner, nobody mentioned');
	pg_assert_true(ws_question_stack_asks(7, array(9), array(7), $reads), 'an owner, the mentioned one does not read');
	pg_assert_false(ws_question_stack_asks(9, array(9), array(9), $reads), 'mentioned but lost the right to read');
	pg_assert_false(ws_question_stack_asks(5, array(4), array(7), $reads), 'a reader who is not asked');
	pg_assert_false(ws_question_stack_asks(0, array(0), array(0), function () { return true; }), 'a guest');

	foreach (array(array(4, 9), array(9), array(), array(7, 4), array(5, 5)) as $mentioned) {
		foreach (array(array(7), array(9, 5), array()) as $owners) {
			$asked = ws_question_ring_pick(ws_question_ring_pick($mentioned, array(), $reads), $owners, $reads);

			foreach (array(4, 5, 7, 9) as $me) {
				pg_assert_same(in_array($me, $asked, true), ws_question_stack_asks($me, $mentioned, $owners, $reads), $me . ' of ' . implode(',', $mentioned) . ' / ' . implode(',', $owners));
			}
		}
	}
}

// Oldest first, past the questions asked of others, up to the limit.
function test_ws_question_stack_collects_oldest_first()
{
	$fetch = function ($after_id, $page) {
		$rows = array();

		for ($id = $after_id + 1; ($id <= 250) && (count($rows) < $page); $id++) {
			$rows[] = array('id' => $id);
		}

		return $rows;
	};
	$kept = ws_agent_questions_collect($fetch, function ($row) { return $row['id'] >= 120; }, 21, 100);

	pg_assert_same(120, $kept[0]['id']);
	pg_assert_same(21, count($kept));
	pg_assert_same(140, $kept[20]['id']);
	pg_assert_contains('ORDER BY p.id' . "\n", ws_question_stack_test_source('agent_question_stack.php', 'ws_question_stack_rows'));
}

// Answered, taken back, deleted: left out by the read itself.
function test_ws_question_stack_reads_only_open_questions()
{
	$source = ws_question_stack_test_source('agent_question_stack.php', 'ws_question_stack_rows');

	pg_assert_contains('p.closed_at = 0 AND p.agent_question = 1', $source);
	pg_assert_contains('p.withdrawn_at = 0', $source);
	pg_assert_contains('m.deleted_at = 0', $source);
	pg_assert_contains('ws_message_hidden_ids(', $source);
	pg_assert_contains('ws_can_post_channel(', $source);
}

function test_ws_question_stack_stamp_moves_with_its_questions()
{
	$row = array('id' => 3, 'touched_at' => 10, 'edited_at' => 0, 'body' => 'Which?');
	$stamp = ws_question_stack_stamp(array($row));

	pg_assert_same($stamp, ws_question_stack_stamp(array($row + array('label' => 'x'))), 'the same questions');
	pg_assert_true($stamp !== ws_question_stack_stamp(array()), 'answered or taken back');
	pg_assert_true($stamp !== ws_question_stack_stamp(array($row, array('id' => 4) + $row)), 'a new one');
	pg_assert_true($stamp !== ws_question_stack_stamp(array(array('touched_at' => 11) + $row)), 'its options changed');
	pg_assert_true($stamp !== ws_question_stack_stamp(array(array('body' => 'Which one?') + $row)), 'its words changed in the same second');
	pg_assert_true($stamp !== ws_question_stack_stamp(array($row), true), 'more wait past those counted');
}

// A guest gets an empty stack without a read; null while nothing moved.
function test_ws_question_stack_of_a_guest_is_empty()
{
	$stack = ws_question_stack(array('id' => 0, 'guest_id' => 4), array('id' => 2, 'kind' => 'guest'));

	pg_assert_same(array(), $stack['items']);
	pg_assert_same(0, $stack['total']);
	pg_assert_false($stack['more']);
	pg_assert_same(null, ws_question_stack(array('id' => 0, 'guest_id' => 4), array('id' => 2, 'kind' => 'guest'), $stack['stamp']));
}

// The pager counts every waiting question, those past the bound too, and the
// stamp moves with them.
function test_ws_question_stack_counts_past_its_bound()
{
	$source = ws_question_stack_test_source('agent_question_stack.php', 'ws_question_stack');

	pg_assert_true(WS_QUESTION_STACK_COUNT > WS_QUESTION_STACK_MAX);
	pg_assert_contains('ws_question_stack_rows($viewer, $channel, WS_QUESTION_STACK_COUNT)', $source);
	pg_assert_true(strpos($source, 'ws_question_stack_stamp(') < strpos($source, 'array_slice('), 'the stamp is of all that are counted');
	pg_assert_contains("'total' => \$total", $source);
}

function test_ws_question_stack_is_given_with_the_channel_and_its_looks()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php');

	pg_assert_contains("'question_stack' => ws_question_stack(\$viewer, \$channel),", $source);
	pg_assert_contains("isset(\$request['question_stack'])", $source);
}
