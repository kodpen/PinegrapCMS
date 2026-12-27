<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of what an assistant's message search (search_messages,
 * includes/workspace/search_ai.php) reads of a person's own talks with the assistants, on an SQLite database: the conversation of now of the talk it
 * was asked in, as a reply's parent line does, and what it reads of the
 * channels stays as it was.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/assistant_conversations_world.php');

/**
 * Runs $scenario with search_messages itself over the conversations' world:
 * $found gives the ids it finds for "door". Line 2 is put away in talk 7
 * (Pinegrap AI) and 64 stands in its conversation of now, 12 is put away in
 * talk 8 (Claude) and 65 stands in its conversation of now, 300 in the
 * channel 30.
 *
 * @param string $scenario echoes one JSON value
 * @return mixed
 */
function workspace_message_search_talks_run($scenario)
{
	return assistant_conversations_test_view(<<<'PHP'
define('WS_SEARCH_AI_MESSAGES_READ', 100);
define('WS_SEARCH_AI_LINE', 300);
define('WS_SEARCH_AI_MESSAGES_MAX', 30);
$pdo->exec("ALTER TABLE ws_messages ADD COLUMN kind TEXT DEFAULT 'message';
INSERT INTO ws_messages (id, channel_id, body) VALUES (2, 7, 'door'), (12, 8, 'door'), (64, 7, 'door'), (65, 8, 'door'), (300, 30, 'door')");
$source = (string) file_get_contents($pg_dir . '/includes/workspace/search_ai.php');
foreach (array('ws_search_ai_messages', 'ws_search_ai_message_where', 'ws_search_ai_talks_sql', 'ws_search_ai_range_times') as $name) {
	if (preg_match('/^function ' . $name . '\(.*?^}/ms', $source, $code)) { eval(preg_replace('/^ *require_once.*$/m', '', $code[0])); }
}
function ws_search_ai_range($args) { return array('from' => '', 'to' => '', 'error' => ''); }
function ws_search_ai_channel($asker, $asked) { return ws_channel((int) $asked); }
preg_match('/^function ws_answer_draws_on\(.*?^}/ms', (string) file_get_contents($pg_dir . '/includes/workspace/access.php'), $code);
eval(preg_replace('/^ *require_once.*$/m', '', str_replace('ws_answer_draws_on(', 'draws_on(', $code[0])));
// The gate of a found line's channel, as an answer others read has it; none
// in the person's own talk, so that only the search's own condition speaks.
function ws_search_ai_channel_reached($asker, $channel) { return draws_on($asker['answers_in'], ws_channel((int) $channel['id'])); }
function ws_search_message_fields($wide = false) { return array(); }
function ws_search_phrase_first($words, $fields, $limit, $read) { return $read("body = 'door'", $limit); }
function ws_palette_message_rows($asker, $where, $channel_id, $limit) { return array_map(function ($row) { return $row + array('_channel' => array('id' => (int) $row['channel_id'], 'name' => '')); }, db_items('SELECT * FROM ws_messages WHERE ' . $where . (($channel_id > 0) ? ' AND channel_id = ' . (int) $channel_id : '') . ' ORDER BY id')); }
function ws_forwards_told($asker, $rows) { return array(); }
function ws_ai_author($row, $mail) { return ''; }
function ws_ai_heard_text($asker, $row, $max) { return $row['body']; }
function ws_search_ai_cut($text) { return $text; }
function ws_ai_seen_add(&$state, $text) { }
function ws_search_count_told($count, $all) { return array(); }
$found = function ($channel, $args = array()) {
	$state = array();
	$answer = ws_search_ai_messages(array('id' => 5, 'answers_in' => array('channel' => $channel, 'told' => $channel, 'alone' => in_array($channel, array(7, 8), true))), $state, array('words' => 'door', 'query' => 'door') + $args);
	return array_map(function ($row) { return (int) preg_replace('/\D/', '', $row['tag']); }, $answer['results'] ?? array());
};

PHP
		. $scenario);
}

function test_workspace_message_search_talks_reads_the_conversation_of_now()
{
	$run = workspace_message_search_talks_run(<<<'PHP'
echo json_encode(array('ai' => $found(7), 'claude' => $found(8), 'by name' => array($found(7, array('channel' => '8')), $found(8, array('channel' => '7')), $found(7, array('channel' => '7')))));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(64, 300), $run['ai'], 'asked in the talk with Pinegrap AI: not what was put away, not a line said to Claude');
	pg_assert_same(array(65, 300), $run['claude'], 'and the other way round');
	pg_assert_same(array(array(), array(), array(64)), $run['by name'], 'nor when the talk is named');
}

function test_workspace_message_search_talks_leaves_a_channels_search_as_it_was()
{
	$run = workspace_message_search_talks_run(<<<'PHP'
$pdo->exec("INSERT INTO ws_messages (id, channel_id, body) VALUES (301, 30, 'door'), (302, 30, 'window')");
$out = array($found(30), $found(30, array('channel' => '30')), $found(0));
$pdo->exec("DELETE FROM ws_channels WHERE kind = 'assistant'");
$out[] = $found(30, array('channel' => '30'));
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(array(300, 301), array(300, 301), array(300, 301), array(300, 301)), $run, 'every line of the channel, for a person with talks and for one without');
}
