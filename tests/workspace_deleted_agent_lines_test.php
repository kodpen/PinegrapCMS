<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the lines of a deleted agent (includes/workspace/deleted_agents.php):
 * which lines of its application were an agent's, under which name they stand,
 * and that every place a guest reaches a line asks the line's time.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

// Function definitions only: nothing in these files runs a query when loaded.
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/guests.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/deleted_agents.php');

/**
 * An agent of an application, deleted when $until is given.
 */
function ws_deleted_agent_test_row($name, $from, $until = 0)
{
	return array('kind' => 'app', 'handle' => strtolower($name), 'name' => $name, 'created_at' => $from) + (($until > 0) ? array('deleted_at' => $until) : array());
}

/**
 * Who each line is by, as a guest reads it ('' for a line not shown).
 */
function ws_deleted_agent_test_read($live, $deleted, $lines)
{
	$eras = ws_agent_eras($live, $deleted);
	$times = array(7 => ws_agent_times($eras));
	$apps = array(7 => array('name' => $live ? $live[0]['name'] : 'nobody', 'eras' => $eras));
	$out = array();

	foreach ($lines as $at) {
		$row = array('sender_kind' => 'app', 'sender_id' => 7, 'kind' => 'message', 'created_at' => $at);
		$shown = (ws_guest_line_sender($row, $times) === 'agent');
		$who = $shown ? ws_guest_agent_of($apps, $row) : array('name' => '');

		$out[$at] = $who['name'] . (empty($who['gone']) ? '' : ' (deleted)');
	}

	return $out;
}

function test_workspace_deleted_agent_lines_at_each_step_of_an_agent_made_again()
{
	$lines = array(50, 150, 200, 250, 300, 350, 400, 450);
	$ada = ws_deleted_agent_test_row('Ada', 100, 200);

	pg_assert_same(array(50 => 'Ada (deleted)', 150 => 'Ada (deleted)', 200 => '', 250 => '', 300 => '', 350 => '', 400 => '', 450 => ''),
		ws_deleted_agent_test_read(array(), array($ada), $lines), 'deleted: what the application writes after is not shown');

	pg_assert_same(array(50 => 'Ada (deleted)', 150 => 'Ada (deleted)', 200 => '', 250 => '', 300 => '', 350 => 'Bob', 400 => 'Bob', 450 => 'Bob'),
		ws_deleted_agent_test_read(array(ws_deleted_agent_test_row('Bob', 300)), array($ada), $lines), 'an agent again: the lines between stay out');

	pg_assert_same(array(50 => 'Ada (deleted)', 150 => 'Ada (deleted)', 200 => '', 250 => '', 300 => '', 350 => 'Bob (deleted)', 400 => '', 450 => ''),
		ws_deleted_agent_test_read(array(), array($ada, ws_deleted_agent_test_row('Bob', 300, 400)), $lines), 'deleted again: both keep their own');
}

function test_workspace_deleted_agent_lines_of_two_agents_at_once()
{
	$lines = array(150, 250, 350);

	pg_assert_same(array(150 => 'Ada', 250 => 'Ada', 350 => 'Ada'),
		ws_deleted_agent_test_read(array(ws_deleted_agent_test_row('Ada', 100)), array(ws_deleted_agent_test_row('Bob', 200, 300)), $lines), 'the one that stays names them');
	pg_assert_same(array(150 => 'Ada (deleted)', 250 => 'Ada (deleted)', 350 => 'Bob'),
		ws_deleted_agent_test_read(array(ws_deleted_agent_test_row('Bob', 200)), array(ws_deleted_agent_test_row('Ada', 100, 300)), $lines), 'no line is lost where the other goes on');
	pg_assert_same(array(array(0, 0)), ws_agent_times(ws_agent_eras(array(ws_deleted_agent_test_row('Bob', 200)), array(ws_deleted_agent_test_row('Ada', 100, 300)))));
	pg_assert_same(array(array(0, 500)), ws_agent_times(ws_agent_eras(array(), array(ws_deleted_agent_test_row('Ada', 100, 500), ws_deleted_agent_test_row('Bob', 200, 300)))), 'a shorter era inside a longer one');
}

function test_workspace_deleted_agent_lines_sql_says_what_the_row_test_says()
{
	$times = array(array(0, 200), array(300, 400), array(500, 0));

	pg_assert_same("(sender_kind IN ('user', 'guest') OR (sender_kind = 'app' AND sender_id = '7' AND "
		. "((created_at > '0' AND created_at < '200') OR (created_at > '300' AND created_at < '400') OR (created_at > '500')))"
		. " OR (sender_kind = 'app' AND sender_id IN (9)))", ws_guest_lines_sql(array(7 => $times, 9 => array(array(0, 0)), 11 => array())));

	foreach (array(1 => true, 199 => true, 200 => false, 300 => false, 301 => true, 399 => true, 400 => false, 500 => false, 501 => true) as $at => $held) {
		pg_assert_same($held, ws_agent_times_hold($times, $at), 'a line of ' . $at);
	}
}

function test_workspace_deleted_agent_line_of_an_unknown_time_is_not_shown()
{
	pg_assert_same(false, ws_agent_times_hold(array(array(0, 200)), 0));
	pg_assert_same(true, ws_agent_times_hold(array(array(0, 0)), 0), 'no agent was deleted: every line, as ever');
	pg_assert_same(false, ws_agent_times_hold(array(), 150), 'an application that never was an agent');
}

function test_workspace_deleted_agent_line_keeps_its_file_page_and_quote()
{
	$times = array(7 => array(array(0, 200)));
	$row = array('id' => 150, 'channel_id' => 3, 'deleted_at' => 0, 'created_at' => 150, 'sender_kind' => 'app', 'sender_id' => 7, 'kind' => 'message', 'file_id' => 5);
	$after = array('created_at' => 250) + $row;

	pg_assert_same(true, ws_guest_file_reached($row, 3, 100, $times));
	pg_assert_same(true, ws_guest_page_reached($row, 3, 100, $times, true, 10, 100));
	pg_assert_same(true, ws_guest_quote_reached($row, 3, 100, $times));
	pg_assert_same(false, ws_guest_file_reached($after, 3, 100, $times));
	pg_assert_same(false, ws_guest_page_reached($after, 3, 100, $times, true, 10, 100));
	pg_assert_same(false, ws_guest_quote_reached($after, 3, 100, $times));
}

function test_workspace_deleted_agent_every_read_of_a_guest_asks_the_time()
{
	foreach (array('ws_guest_has_earlier', 'ws_guest_earlier_changed', 'ws_guest_messages', 'ws_guest_page_send', 'ws_guest_file_send', 'ws_guest_send', 'ws_guest_react') as $name) {
		pg_assert_contains('ws_guest_agent_times()', pg_test_function_source($name), $name);
	}

	// A row handed to the tests above carries its time.
	foreach (array('ws_guest_page_send' => 1, 'ws_guest_file_send' => 2, 'ws_guest_messages' => 2) as $name => $reads) {
		pg_assert_same($reads, preg_match_all('/SELECT (?:m\.)?id, (?:m\.)?channel_id,[^"]*created_at|"id, channel_id, [^"]*created_at/', pg_test_function_source($name)), $name);
	}
}

function test_workspace_deleted_agent_is_named_by_its_name_else_its_handle()
{
	pg_assert_same('Ada', ws_agent_deleted_name(array('name' => ' Ada ', 'handle' => 'ada')));
	pg_assert_same('@ada', ws_agent_deleted_name(array('name' => '', 'handle' => 'ada')));

	$sender = ws_agent_deleted_sender(7, array('name' => 'Ada', 'handle' => 'ada'));

	pg_assert_same(array('Ada', lang('AI agent'), lang('Deleted'), true, 7), array($sender['name'], $sender['title'], $sender['deleted_agent'], $sender['agent'], $sender['app_id']));
}

function test_workspace_deleted_agent_is_kept_before_its_row_goes()
{
	$delete = pg_test_function_source('ws_agent_delete');

	pg_assert_true(strpos($delete, 'ws_agent_deleted_keep(') < strpos($delete, 'DELETE FROM ws_agents '));
	pg_assert_contains("pg_schema_has('ws_agents_deleted')", pg_test_function_source('ws_agent_deleted_keep'), 'files landed before the upgrade');
	pg_assert_contains("pg_schema_has('ws_agents_deleted')", pg_test_function_source('ws_agents_deleted'));
}

function test_workspace_deleted_agent_tag_reads_as_when_the_message_was_written()
{
	eval(str_replace(
		array('function ws_agent_deleted_refs(', 'ws_agents_deleted(', 'ws_agent_deleted_line('),
		array('function ws_deleted_agent_test_refs(', 'ws_deleted_agent_test_deleted(', 'ws_deleted_agent_test_line('),
		pg_test_function_source('ws_agent_deleted_refs')
	) . '
		function ws_deleted_agent_test_deleted() { return array(7 => array(), 8 => array()); }
		function ws_deleted_agent_test_line($app_id, $at) { return ($at < 200) ? array("handle" => "ada", "name" => "Ada") : null; }');

	$refs = array('app:7' => array('label' => '@bob', 'id' => 7), 'app:9' => array('label' => '@other', 'id' => 9));

	pg_assert_same(array('@ada', 7), array(ws_deleted_agent_test_refs($refs, 150)['app:7']['label'], ws_deleted_agent_test_refs($refs, 150)['app:7']['id']));
	pg_assert_same('@other', ws_deleted_agent_test_refs($refs, 150)['app:9']['label'], 'another application\'s tag');
	pg_assert_same($refs, ws_deleted_agent_test_refs($refs, 250), 'a later message names the agent of its time');
}
