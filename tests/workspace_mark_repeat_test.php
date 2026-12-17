<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for marking a message again with the mark it already carries
 * (ws_message_mark_changes() in includes/workspace/messages.php): nothing is
 * written, so the first marker and the time of the mark stay. An agent
 * marking a person's decision again would otherwise take the mark over and
 * move the decision up the brief.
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

function test_workspace_mark_repeat_changes()
{
	pg_assert_true(function_exists('ws_message_mark_changes'), 'ws_message_mark_changes() exists');

	pg_assert_false(ws_message_mark_changes(array('kind' => 'decision'), 'decision'), 'a decision marked a decision again changes nothing');
	pg_assert_false(ws_message_mark_changes(array('kind' => 'note'), 'note'), 'a note marked a note again changes nothing');
	pg_assert_false(ws_message_mark_changes(array('kind' => 'message'), 'message'), 'an unmarked message unmarked again changes nothing');
	pg_assert_true(ws_message_mark_changes(array('kind' => 'note'), 'decision'), 'a note made a decision changes');
	pg_assert_true(ws_message_mark_changes(array('kind' => 'decision'), 'message'), 'a mark taken off changes');
	pg_assert_true(ws_message_mark_changes(array('kind' => 'message'), 'decision'), 'a message marked changes');
}

function test_workspace_mark_repeat_writes_nothing()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/messages.php');

	pg_assert_true((bool) preg_match('/function ws_message_mark\(.*?if \(!ws_message_mark_changes\(\$message, \$kind\)\) \{\s*return \$check;.*?UPDATE ws_messages SET/s', $source), 'ws_message_mark() stops before the write when the mark is the same');

	$api = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/api_memory.php');

	pg_assert_contains("'changes'    => ws_message_mark_changes(\$message, \$kind),", $api, 'the dry run tells the same answer');
}
