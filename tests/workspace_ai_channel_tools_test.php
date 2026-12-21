<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what an assistant does in the channel a request was asked in
 * (includes/workspace/ai_channel_tools.php): the words that ask for each
 * action, the rule that says who may pin, post, edit, delete, react and set
 * the summary or topic, and its refusals; Pinegrap AI's tools and Claude's
 * route going through the one function; the pin's line naming both. Doing
 * the work needs the database and is held in source here.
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

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_parity.php');

// Facts under which every action may be done; each test takes one away.
function ws_ai_channel_test_facts($over = array())
{
	return $over + array(
		'asked'      => true,
		'channel'    => true,
		'talk'       => false,
		'archived'   => false,
		'thread'     => false,
		'may_post'   => true,
		'may_manage' => true,
		'writer'     => true,
		'message'    => array('found' => true, 'kind' => 'message', 'own' => true, 'pinned' => true),
		'text'       => 'Hello',
	);
}

function test_ws_ai_channel_asked_by_words()
{
	pg_assert_true(ws_ai_channel_asked('@ai bu mesajı sabitle', 'pin'));
	pg_assert_true(ws_ai_channel_asked('@ai please pin the plan', 'pin'));
	pg_assert_true(ws_ai_channel_asked('@ai sabitlenmiş mesajı kaldır', 'unpin'));
	pg_assert_true(ws_ai_channel_asked('@ai unpin it', 'unpin'));
	pg_assert_true(ws_ai_channel_asked('@ai kanalın özetini güncelle', 'summary'));
	pg_assert_true(ws_ai_channel_asked('@ai set the channel topic', 'topic'));
	pg_assert_true(ws_ai_channel_asked('@ai SİL son mesajını', 'delete'));
	pg_assert_true(ws_ai_channel_asked('@ai duyuruyu kanala yaz', 'post'));

	// Not asked: another action, or the stem inside a word.
	pg_assert_true(!ws_ai_channel_asked('@ai siparişleri listele', 'pin'));
	pg_assert_true(!ws_ai_channel_asked('@ai bu nasıl çalışıyor', 'delete'), 'sil only at the start of a word');
	pg_assert_true(!ws_ai_channel_asked('@ai ne konuştuk', 'topic'), 'konuş is no topic');
	pg_assert_true(!ws_ai_channel_asked('@ai ne düşünüyorsun', 'summary'));
	pg_assert_true(!ws_ai_channel_asked('@ai pin it', 'dance'), 'an unknown action is never asked');
}

function test_ws_ai_channel_rule_allows()
{
	foreach (ws_ai_channel_tool_actions() as $action) {
		pg_assert_same('', ws_ai_channel_rule($action, ws_ai_channel_test_facts()), $action . ' may be done');
	}
}

function test_ws_ai_channel_rule_not_asked()
{
	foreach (ws_ai_channel_tool_actions() as $action) {
		pg_assert_same('not_asked', ws_ai_channel_rule($action, ws_ai_channel_test_facts(array('asked' => false))), $action . ': never on the model\'s own');
	}

	pg_assert_same('not_asked', ws_ai_channel_rule('poll', ws_ai_channel_test_facts()), 'a poll is not one of the actions');
}

function test_ws_ai_channel_rule_where()
{
	pg_assert_same('no_channel', ws_ai_channel_rule('pin', ws_ai_channel_test_facts(array('channel' => false))));
	pg_assert_same('talk', ws_ai_channel_rule('summary', ws_ai_channel_test_facts(array('talk' => true))));
	pg_assert_same('archived', ws_ai_channel_rule('post', ws_ai_channel_test_facts(array('archived' => true))));

	// A discussion has no pin and no topic, but takes a message or an emoji.
	foreach (array('pin', 'unpin', 'topic') as $action) {
		pg_assert_same('thread', ws_ai_channel_rule($action, ws_ai_channel_test_facts(array('thread' => true))), $action . ' in a discussion');
	}

	pg_assert_same('', ws_ai_channel_rule('react', ws_ai_channel_test_facts(array('thread' => true))));
	pg_assert_same('', ws_ai_channel_rule('summary', ws_ai_channel_test_facts(array('thread' => true))));
}

function test_ws_ai_channel_rule_who()
{
	// The asker's own rights: posting for everything, owning for the topic.
	foreach (ws_ai_channel_tool_actions() as $action) {
		pg_assert_same('cannot_post', ws_ai_channel_rule($action, ws_ai_channel_test_facts(array('may_post' => false))), $action . ' needs the asker to post there');
	}

	pg_assert_same('cannot_manage', ws_ai_channel_rule('topic', ws_ai_channel_test_facts(array('may_manage' => false))));
	pg_assert_same('', ws_ai_channel_rule('summary', ws_ai_channel_test_facts(array('may_manage' => false))), 'the summary is anybody\'s who may post');
	pg_assert_same('', ws_ai_channel_rule('pin', ws_ai_channel_test_facts(array('may_manage' => false))), 'a pin is anybody\'s who may post');

	// The assistant's own words need somebody it writes through.
	foreach (array('react', 'post', 'edit', 'delete') as $action) {
		pg_assert_same('no_writer', ws_ai_channel_rule($action, ws_ai_channel_test_facts(array('writer' => false))), $action);
	}

	pg_assert_same('', ws_ai_channel_rule('pin', ws_ai_channel_test_facts(array('writer' => false))), 'a pin is the asker\'s');
}

function test_ws_ai_channel_rule_message()
{
	foreach (array('pin', 'react', 'edit', 'delete') as $action) {
		pg_assert_same('not_found', ws_ai_channel_rule($action, ws_ai_channel_test_facts(array('message' => null))), $action . ' needs a message');
		pg_assert_same('not_found', ws_ai_channel_rule($action, ws_ai_channel_test_facts(array('message' => array('found' => false)))), $action . ' of another channel');
	}

	pg_assert_same('', ws_ai_channel_rule('unpin', ws_ai_channel_test_facts(array('message' => null))), 'unpin takes whichever is pinned');

	foreach (array('note', 'decision', 'task') as $kind) {
		pg_assert_same('', ws_ai_channel_rule('pin', ws_ai_channel_test_facts(array('message' => array('found' => true, 'kind' => $kind, 'own' => false)))), $kind . ' is pinned');
	}

	pg_assert_same('not_pinnable', ws_ai_channel_rule('pin', ws_ai_channel_test_facts(array('message' => array('found' => true, 'kind' => 'system', 'own' => false)))));

	// Somebody else's message is pinned or reacted to, never changed.
	$theirs = array('message' => array('found' => true, 'kind' => 'message', 'own' => false));
	pg_assert_same('', ws_ai_channel_rule('pin', ws_ai_channel_test_facts($theirs)));
	pg_assert_same('', ws_ai_channel_rule('react', ws_ai_channel_test_facts($theirs)));
	pg_assert_same('not_own', ws_ai_channel_rule('edit', ws_ai_channel_test_facts($theirs)));
	pg_assert_same('not_own', ws_ai_channel_rule('delete', ws_ai_channel_test_facts($theirs)));
}

function test_ws_ai_channel_rule_text()
{
	pg_assert_same('empty', ws_ai_channel_rule('post', ws_ai_channel_test_facts(array('text' => '  '))));
	pg_assert_same('empty', ws_ai_channel_rule('edit', ws_ai_channel_test_facts(array('text' => ''))));
	pg_assert_same('command', ws_ai_channel_rule('post', ws_ai_channel_test_facts(array('text' => '/poll Lunch?'))));
	pg_assert_same('', ws_ai_channel_rule('summary', ws_ai_channel_test_facts(array('text' => ''))), 'an empty summary clears it');
	pg_assert_same('', ws_ai_channel_rule('topic', ws_ai_channel_test_facts(array('text' => ''))), 'an empty topic clears it');
}

function test_ws_ai_channel_refusals_have_words()
{
	foreach (array('not_asked', 'no_channel', 'talk', 'archived', 'thread', 'cannot_post', 'cannot_manage', 'no_writer', 'not_found', 'not_pinnable', 'not_own', 'empty', 'command') as $code) {
		pg_assert_true(ws_ai_channel_refusal_text($code) !== lang('Invalid request.'), $code . ' has its own sentence');
	}
}

// Pinegrap AI's tools are its own names and run through the one function;
// Claude's route goes through it too.
function test_ws_ai_channel_tools_registered()
{
	$names = ws_ai_tool_names();

	foreach (ws_ai_channel_tool_names() as $name) {
		pg_assert_true(in_array($name, $names, true), $name . ' is a Pinegrap AI tool');
	}

	pg_assert_true(!in_array('poll', ws_ai_channel_tool_actions(), true), 'polls stay out while the owner keeps them from the assistants');

	$routes = array();

	foreach (ws_api_routes() as $route) {
		$routes[$route['id']] = $route;
	}

	pg_assert_true(isset($routes['workspace.claude.requests.channel']), 'Claude has the route');
	pg_assert_same(false, $routes['workspace.claude.requests.channel']['mcp']);
	pg_assert_same(array_values(ws_ai_channel_tool_actions()), $routes['workspace.claude.requests.channel']['params'][1]['values'], 'the route takes every action the tools do');

	$ai = file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
	pg_assert_true(strpos($ai, 'ws_ai_channel_tools($row, $tool)') !== false, 'ws_ai_tools() offers them');
	pg_assert_true(strpos($ai, 'ws_ai_channel_tool_run($row, $asker, $name') !== false, 'ws_ai_tool_run() runs them');

	$claude = file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/api_claude.php');
	pg_assert_true(substr_count($claude, 'ws_ai_channel_act($row, $asker, $action, $params, $who') === 2, 'Claude checks, then acts, through the same function');
}

// The pin is the channel's own: its line names the assistant and the asker.
function test_ws_ai_channel_pin_line()
{
	$pins = file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/pins.php');
	pg_assert_true(strpos($pins, 'pinned a message to the top of the channel, asked by {var:2}.') !== false);
	pg_assert_true(strpos($pins, 'took the pinned message off the top of the channel, asked by {var:2}.') !== false);

	$tools = file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/ai_channel_tools.php');
	pg_assert_true(strpos($tools, 'ws_channel_pin_message($asker, $channel, (int) $message[\'row\'][\'id\'], 0, $name)') !== false, 'pinned with the asker\'s rights, named for the assistant');
}

function test_ws_ai_channel_parity_families()
{
	$families = ws_ai_parity();

	pg_assert_same('done', ws_ai_parity_state($families['pins']));
	pg_assert_same('pins', ws_ai_parity_family_of('workspace.claude.requests.channel', $families));
	pg_assert_same('not_for', ws_ai_parity_state($families['question']), 'polls stay out');
}

// A short English stem asks only as a word of its own or with an English
// ending: "Pinegrap", "likely", "poster" or "editor" ask for nothing.
function test_ws_ai_channel_asked_short_english_words_whole()
{
	pg_assert_true(!ws_ai_channel_asked('Pinegrap AI, siparişleri listele', 'pin'), 'Pinegrap is no pin');
	pg_assert_true(!ws_ai_channel_asked('pinegrap.com sayfasını oku', 'unpin'));
	pg_assert_true(!ws_ai_channel_asked('@ai is that likely?', 'react'), 'likely is no like');
	pg_assert_true(!ws_ai_channel_asked('@ai postayı kontrol et', 'post'), 'posta is no post');
	pg_assert_true(!ws_ai_channel_asked('@ai who is the editor here', 'edit'));
	pg_assert_true(!ws_ai_channel_asked('@ai read the fixture list', 'edit'));
	pg_assert_true(!ws_ai_channel_asked('@ai the sender is who?', 'post'));

	pg_assert_true(ws_ai_channel_asked('@ai pinned message must go, unpin it', 'unpin'));
	pg_assert_true(ws_ai_channel_asked('@ai keep this pinned', 'pin'));
	pg_assert_true(ws_ai_channel_asked('@ai like it', 'react'));
	pg_assert_true(ws_ai_channel_asked('@ai post it here', 'post'));
	pg_assert_true(ws_ai_channel_asked('@ai edited version please', 'edit'));
	pg_assert_true(ws_ai_channel_asked('@ai fixes go in your last message', 'edit'));
}

// An unpin naming a message that is not the pinned one is refused: told
// "done", the assistant would say the pin was gone while another stays.
function test_ws_ai_channel_rule_unpin_of_another_message()
{
	pg_assert_same('not_pinned', ws_ai_channel_rule('unpin', ws_ai_channel_test_facts(array('message' => array('found' => true, 'kind' => 'message', 'own' => false, 'pinned' => false)))));
	pg_assert_same('not_pinned', ws_ai_channel_rule('unpin', ws_ai_channel_test_facts(array('message' => array('found' => false)))), 'a message not found is not the pinned one');
	pg_assert_same('', ws_ai_channel_rule('unpin', ws_ai_channel_test_facts(array('message' => array('found' => true, 'kind' => 'message', 'own' => false, 'pinned' => true)))));
	pg_assert_same('', ws_ai_channel_rule('unpin', ws_ai_channel_test_facts(array('message' => null))), 'none named takes whichever is pinned');
	pg_assert_true(ws_ai_channel_refusal_text('not_pinned') !== lang('Invalid request.'));

	// The message id given back never reads a message that was not found.
	$tools = file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/ai_channel_tools.php');
	pg_assert_true(strpos($tools, "\$message ? \$message['row']['id']") === false, 'no offset read on a missing row');
}

// A file of the pinned group names the group's head, the one pinned.
function test_ws_ai_channel_unpin_of_a_group_file()
{
	$tools = file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/ai_channel_tools.php');
	pg_assert_true(strpos($tools, "in_array(\$action, array('pin', 'unpin'), true) && function_exists('ws_file_group_is_member')") !== false);
}

// The topic is the one line under the channel's name: an assistant's line
// breaks and runs of spaces become one space, cut at 255 characters.
function test_ws_ai_channel_topic_one_line()
{
	pg_assert_same('Launch plan: Monday 9:00', ws_ai_channel_topic_text("  Launch plan:\n\n  Monday\t9:00 "));
	pg_assert_same(255, mb_strlen(ws_ai_channel_topic_text(str_repeat('ş', 300)), 'UTF-8'));
	pg_assert_same('', ws_ai_channel_topic_text(" \n "), 'empty clears it');

	$tools = file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/ai_channel_tools.php');
	pg_assert_true(strpos($tools, "array('topic' => ws_ai_channel_topic_text(\$text))") !== false, 'the topic is set as one line');
}
