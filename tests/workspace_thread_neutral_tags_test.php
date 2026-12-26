<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the texts read by others than their writer: a discussion's
 * title (ws_thread_start()), the workspace.message.created,
 * workspace.task.note_added and workspace.poll.closed webhooks' texts and
 * workspace.flow.mentioned's text. A # tag reads as a word of its kind
 * (ws_tag_neutral_label()), never named by the writer's rights; a message
 * tag reads as its number and an @ tag as before.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_mention.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/language_map.php');

// A message with a private channel, a page, an order, a contact, a message
// and a person tag; the person resolved already, so no query runs.
function workspace_thread_neutral_tags_test_body()
{
	return 'Ask <@user:4> about <#channel:7>: <#page:12>, <#order:3>, <#contact:5> and <#message:42>';
}

function workspace_thread_neutral_tags_test_people()
{
	return array('user:4' => array('type' => 'user', 'id' => 4, 'label' => '@Ayşe', 'plain' => '@Ayşe'));
}

function test_workspace_thread_neutral_tags_read_as_their_kind()
{
	$line = pg_tr_hold_language('en', function () {
		return ws_plain_line(array('id' => 1), workspace_thread_neutral_tags_test_body(), workspace_thread_neutral_tags_test_people(), false, true);
	});

	pg_assert_same('Ask @Ayşe about a channel: a page, an order, a contact and Message #42', $line,
		'no # tag is named by the writer\'s rights; the message tag keeps its number, the @ tag its name');
}

function test_workspace_thread_neutral_tags_win_over_resolved_names()
{
	// Refs resolved with the writer's rights do not leak through the option.
	$refs = workspace_thread_neutral_tags_test_people() + array(
		'channel:7' => array('type' => 'channel', 'id' => 7, 'label' => '#board-secret', 'plain' => '#board-secret'),
		'page:12'   => array('type' => 'page', 'id' => 12, 'label' => 'Layoffs draft', 'plain' => 'Layoffs draft'),
	);

	$line = pg_tr_hold_language('en', function () use ($refs) {
		return ws_plain_line(array('id' => 1), workspace_thread_neutral_tags_test_body(), $refs, false, true);
	});

	pg_assert_true(strpos($line, 'board-secret') === false && strpos($line, 'Layoffs') === false, 'the private names never reach the text');
	pg_assert_same('Ask @Ayşe about a channel: a page, an order, a contact and Message #42', $line);

	pg_assert_same('See #board-secret', ws_plain_line(array('id' => 1), 'See <#channel:7>', $refs), 'without the option the reader is as before');
}

function test_workspace_thread_neutral_tags_turkish()
{
	if (!pg_test_language_map('tr')) {
		return;
	}

	$line = pg_tr_hold_language('tr', function () {
		return ws_plain_line(array('id' => 1), workspace_thread_neutral_tags_test_body(), workspace_thread_neutral_tags_test_people(), false, true);
	});

	pg_assert_same('Ask @Ayşe about bir kanal: bir sayfa, bir sipariş, bir kişi and Mesaj #42', $line);
}

function test_workspace_thread_neutral_tags_every_kind_has_a_word()
{
	$fallback = ws_tag_neutral_label('no_such_kind', 1);

	foreach (array_diff(ws_tag_type_keys(), array('user', 'dept', 'app')) as $type) {
		$label = ws_tag_neutral_label($type, 9);
		pg_assert_true(($label !== '') && ($label !== $fallback), 'a # tag kind reads as its own word: ' . $type);
	}
}

function test_workspace_thread_neutral_tags_excerpt_cuts_the_neutral_line()
{
	$excerpt = pg_tr_hold_language('en', function () {
		return ws_plain_excerpt(array('id' => 1), 'See <#channel:7> and <#message:42> now', 20, true);
	});

	pg_assert_same('See a channel and M…', $excerpt);
}

// Each place reads its text with the option.
function test_workspace_thread_neutral_tags_every_place_asks_for_them()
{
	$places = array(
		'ws_thread_start'            => array("ws_plain_excerpt(\$viewer, ws_app_text_as_read(\$message['body'], null, null), WS_THREAD_TITLE_MAX, true)", 'a discussion\'s title'),
		'ws_message_send'            => array('ws_plain_text($viewer, $body, null, false, true)', 'workspace.message.created'),
		'ws_task_note_add'           => array("ws_plain_text(\$viewer, \$clean['body'], null, false, true)", 'workspace.task.note_added'),
		'ws_poll_close'              => array("'question'          => ws_plain_line(\$asker, \$question_body, null, false, true)", 'workspace.poll.closed'),
		'ws_flow_mention_after_send' => array('ws_plain_text($viewer, (string) $body, null, false, true)', 'workspace.flow.mentioned'),
	);

	foreach ($places as $function => $place) {
		pg_assert_contains($place[0], pg_test_function_source($function), $place[1]);
	}
}
