<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the lines an agent's change writes into a channel
 * (includes/workspace/agents.php): added, how it wakes, removed, deleted;
 * which channels take them; and that a line rings nobody, is not unread and
 * wakes no agent.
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

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');

function ws_test_channel_agent_lines_body($name)
{
	$reflection = new ReflectionFunction($name);
	$lines = file($reflection->getFileName());

	return implode('', array_slice($lines, $reflection->getStartLine() - 1, $reflection->getEndLine() - $reflection->getStartLine() + 1));
}

function test_workspace_channel_agent_line_due()
{
	pg_assert_true(ws_channel_agent_line_due(array('kind' => 'public', 'archived_at' => 0)), 'a public channel');
	pg_assert_true(ws_channel_agent_line_due(array('kind' => 'private', 'archived_at' => 0)), 'a private channel');
	pg_assert_true(ws_channel_agent_line_due(array('kind' => 'thread', 'archived_at' => 0)), 'a discussion');
	pg_assert_false(ws_channel_agent_line_due(array('kind' => 'public', 'archived_at' => 1800000000)), 'an archived channel gets no line');

	foreach (array('dm', 'assistant', 'mailbox') as $kind) {
		pg_assert_false(ws_channel_agent_line_due(array('kind' => $kind, 'archived_at' => 0)), $kind . ' gets no line');
	}

	pg_assert_false(ws_channel_agent_line_due(null), 'a channel that is gone');
}

function test_workspace_channel_agent_wake_changed()
{
	$row = array('allowed' => 1, 'wake_rule' => 'mention', 'wake_prefix' => '', 'tier' => 1, 'loop_guard' => 1);

	pg_assert_true(ws_channel_agent_wake_changed(null, $row), 'a new row');
	pg_assert_false(ws_channel_agent_wake_changed($row, $row), 'a save that changes nothing');
	pg_assert_false(ws_channel_agent_wake_changed($row, array('tier' => 3, 'loop_guard' => 0) + $row), 'the tier and the loop guard write nothing');
	pg_assert_true(ws_channel_agent_wake_changed($row, array('wake_rule' => 'all') + $row), 'the wake rule');
	pg_assert_true(ws_channel_agent_wake_changed(array('allowed' => 0) + $row, $row), 'the allowed switch');

	$prefix = array('wake_rule' => 'prefix', 'wake_prefix' => '[ci]') + $row;

	pg_assert_true(ws_channel_agent_wake_changed($prefix, array('wake_prefix' => '[build]') + $prefix), 'the prefix of the prefix rule is how it wakes');
	pg_assert_false(ws_channel_agent_wake_changed(array('wake_prefix' => 'old') + $row, $row), 'a prefix left under another rule is not');
}

function test_workspace_channel_agent_line_words()
{
	pg_assert_same(lang(array('string' => '{var:1} added the agent {var:2} to this channel: {var:3}.', 'vars' => array('<@user:3>', '@ci', lang('wakes on every message')))),
		ws_channel_agent_line('added', 3, 'ci', array('wake_rule' => 'all', 'wake_prefix' => '')), 'added, with how it wakes');
	pg_assert_same(lang(array('string' => '{var:1} changed how {var:2} wakes here: {var:3}.', 'vars' => array('<@user:3>', '@ci', lang(array('string' => 'wakes on {var:1}', 'vars' => '[ci]'))))),
		ws_channel_agent_line('changed', 3, 'ci', array('wake_rule' => 'prefix', 'wake_prefix' => '[ci]')), 'how it wakes now');
	pg_assert_same(lang(array('string' => '{var:1} removed the agent {var:2} from this channel.', 'vars' => array('<@user:3>', '@ci'))),
		ws_channel_agent_line('removed', 3, 'ci'), 'removed');
	pg_assert_same(lang(array('string' => 'The agent {var:1} was deleted and no longer answers here.', 'vars' => '@ci')),
		ws_channel_agent_line('deleted', 0, 'ci'), 'deleted, with no actor');
}

// A discussion speaks of itself, as its joining, leaving and renaming do.
function test_workspace_channel_agent_line_words_in_a_discussion()
{
	$row = array('wake_rule' => 'all', 'wake_prefix' => '');

	pg_assert_same(lang(array('string' => '{var:1} added the agent {var:2} to this discussion: {var:3}.', 'vars' => array('<@user:3>', '@ci', lang('wakes on every message')))),
		ws_channel_agent_line('added', 3, 'ci', $row, 'thread'));
	pg_assert_same(lang(array('string' => '{var:1} removed the agent {var:2} from this discussion.', 'vars' => array('<@user:3>', '@ci'))),
		ws_channel_agent_line('removed', 3, 'ci', array(), 'thread'));

	foreach (array('ws_channel_agent_save', 'ws_channel_agent_remove') as $function) {
		pg_assert_true(strpos(ws_test_channel_agent_lines_body($function), "['kind']") !== false, $function . ' hands the line the kind');
	}
}

// The screen, the API and the setup page call these functions; the line is
// written in them, never in a caller.
function test_workspace_channel_agent_lines_written_in_the_function()
{
	$save = ws_test_channel_agent_lines_body('ws_channel_agent_save');

	pg_assert_true(strpos($save, "ws_channel_agent_line('added'") !== false, 'a new row writes the added line');
	pg_assert_true(strpos($save, "ws_channel_agent_line('changed'") !== false, 'a changed wake writes its line');
	pg_assert_true(strpos($save, 'ws_channel_agent_wake_changed(') < strpos($save, "ws_channel_agent_line('changed'"), 'only when how it wakes changed');

	$remove = ws_test_channel_agent_lines_body('ws_channel_agent_remove');

	pg_assert_true(strpos($remove, 'return false;') < strpos($remove, "ws_channel_agent_line('removed'"), 'an agent that was not there writes nothing');

	$delete = ws_test_channel_agent_lines_body('ws_agent_delete');

	pg_assert_true(strpos($delete, 'ws_channel_agent_line_write(') < strpos($delete, 'DELETE FROM ws_channel_agents'), 'each channel is told before its rows are gone');

	foreach (array('includes/workspace/api_agents.php', 'includes/workspace/channel_agents_panel.php', 'includes/workspace/agent_app_setup.php', 'includes/workspace/agents_settings.php') as $file) {
		pg_assert_false(strpos(file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), 'ws_channel_agent_line') !== false, $file . ' writes no line of its own');
	}
}

// A system line rings nobody, is not counted as unread and wakes no agent.
function test_workspace_channel_agent_lines_quiet()
{
	$write = ws_test_channel_agent_lines_body('ws_channel_agent_line_write');

	pg_assert_true(strpos($write, 'ws_message_system(') !== false, 'written as a system line');

	$system = ws_test_channel_agent_lines_body('ws_message_system');

	pg_assert_true(strpos($system, "'system', 0, 'system'") !== false, 'sender_kind system');

	foreach (array('ws_notify', 'ws_inbox', 'ws_push', 'ws_agent_queue', 'ws_agent_wake', 'ws_agents_wake', 'ws_ai_request') as $call) {
		pg_assert_false(strpos($system, $call) !== false, 'the system line calls no ' . $call);
	}

	pg_assert_true(strpos(file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/channels.php'), "msg.sender_kind <> 'system'") !== false, 'the unread count leaves system lines out');
}
