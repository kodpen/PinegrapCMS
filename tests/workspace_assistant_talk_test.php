<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a person's talk with an assistant
 * (includes/workspace/assistant_talk.php): a ws_channels row of kind
 * "assistant" whose one member is the person. The tags of the assistants,
 * who may open a talk, the read and write gates, the class of every action
 * that takes a channel, and a second person refused on every road: the
 * panel and the Workspace, the API and MCP, search, the export, Today,
 * notices, agents, events, files and an administrator's inspection. Finding
 * or making the row needs the database and is held in source here; that no
 * list or picker reads one is held by
 * tests/workspace_mail_room_hidden_test.php.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/palette.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/workspace_file_gate.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/runs_ai.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_threads.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_inbox.php');

// The cases of ws_handle_action() that take a channel: their body resolves
// one through ws_action_channel() or asks one of the channel gates.
function workspace_assistant_talk_test_channel_cases()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php');
	$source = substr($source, (int) strpos($source, 'function ws_handle_action('));

	preg_match_all("/^\s*case '(ws_[a-z0-9_]+)':/m", $source, $cases, PREG_OFFSET_CAPTURE);

	$found = array();
	$count = count($cases[1]);

	for ($i = 0; $i < $count; $i++) {
		$start = $cases[0][$i][1];
		$end = ($i + 1 < $count) ? $cases[0][$i + 1][1] : strlen($source);

		if (preg_match('/\b(?:ws_action_channel|ws_can_read_channel|ws_can_post_channel|ws_can_manage_channel)\(/', substr($source, $start, $end - $start))) {
			$found[] = $cases[1][$i][0];
		}
	}

	return $found;
}

function test_workspace_assistant_talk_kind_and_assistants()
{
	pg_assert_true(ws_channel_is_assistant_talk(array('kind' => 'assistant')));
	pg_assert_false(ws_channel_is_assistant_talk(array('kind' => 'direct')));
	pg_assert_false(ws_channel_is_assistant_talk(null));

	pg_assert_same(array('ai', 'claude'), ws_talk_assistants(), 'the tags ws_ai_requests.agent uses');
	pg_assert_true(ws_talk_assistant_known('claude'));
	pg_assert_false(ws_talk_assistant_known('model_3'), 'another tag is refused');
	pg_assert_false(ws_talk_assistant_known(''));
	pg_assert_same(lang('Pinegrap AI'), ws_talk_assistant_name('ai'));
	pg_assert_same('', ws_talk_assistant_name('model_3'));
}

function test_workspace_assistant_talk_who_may_open_one()
{
	pg_assert_same('', ws_talk_open_refusal(true, 'ai', true, true, true));
	pg_assert_same(lang('This assistant is not available.'), ws_talk_open_refusal(false, 'ai', true, true, true), 'before the upgrade');
	pg_assert_same(lang('This assistant is not available.'), ws_talk_open_refusal(true, 'model_3', true, true, true), 'another tag');
	pg_assert_same(lang('You may not use the assistants.'), ws_talk_open_refusal(true, 'ai', true, false, true), 'May use assistants is off');
	pg_assert_same(lang('You may not use the assistants.'), ws_talk_open_refusal(true, 'claude', false, true, true), 'out of the team');
	pg_assert_same(lang('This assistant is not switched on.'), ws_talk_open_refusal(true, 'claude', true, true, false));
}

function test_workspace_assistant_talk_found_or_made_once()
{
	$ids = pg_test_function_source('ws_talk_ids');

	pg_assert_contains("c.kind = 'assistant' AND c.assistant = '\" . e((string) \$assistant) . \"' AND c.created_by = '\" . \$user_id . \"'", $ids, 'the person\'s own row for that assistant');
	pg_assert_contains('ORDER BY c.id', $ids, 'oldest first');

	$open = pg_test_function_source('ws_talk_open');

	pg_assert_contains('$found = ws_talk_ids($me, $assistant);', $open, 'found first');
	pg_assert_true(strpos($open, 'if ($found) {') < strpos($open, 'INSERT INTO ws_channels'), 'made only when none is found');
	pg_assert_contains("VALUES ('', 'assistant', '', 0, 0, 0, '\" . \$me . \"'", $open, 'no name, topic, owner, contact or department');
	pg_assert_contains("VALUES ('\" . \$channel_id . \"', '\" . \$me . \"', 'member', 0, 'all'", $open, 'its one member is the person');
	pg_assert_same(1, substr_count($open, 'INSERT IGNORE INTO ws_channel_members'), 'one member only');
	pg_assert_contains("DELETE FROM ws_channels WHERE id = '\" . \$channel_id . \"' AND kind = 'assistant' AND last_message_id = 0", $open, 'two made at once keep the older');
}

function test_workspace_assistant_talk_read_by_its_person_only()
{
	pg_assert_true(ws_talk_read_verdict(true, true, true, false, true), 'its person');
	pg_assert_false(ws_talk_read_verdict(true, true, true, false, false), 'a second person, an administrator too');
	pg_assert_false(ws_talk_read_verdict(true, false, true, false, true), 'May use assistants switched off for them');
	pg_assert_false(ws_talk_read_verdict(true, true, false, false, true), 'the assistant switched off');
	pg_assert_false(ws_talk_read_verdict(true, true, true, true, true), 'never through an application\'s key or a connection');
	pg_assert_false(ws_talk_read_verdict(false, true, true, false, true), 'out of the team');

	pg_assert_true(ws_talk_post_verdict(true, false));
	pg_assert_false(ws_talk_post_verdict(false, false), 'not a reader');
	pg_assert_false(ws_talk_post_verdict(true, true), 'archived');
}

function test_workspace_assistant_talk_the_gates_by_kind()
{
	$admin = array('id' => 1, 'role' => 0, 'member' => true);
	$talk = array('id' => 9, 'kind' => 'assistant', 'assistant' => 'ai', 'owner_user_id' => 1, 'created_by' => 1, 'archived_at' => 0);

	pg_assert_false(ws_can_manage_channel($admin, $talk), 'nobody manages a talk, not even its person');
	pg_assert_false(ws_can_audit_channel($admin, $talk), 'never opened for inspection');
	pg_assert_false(ws_can_read_channel(array('id' => 1, 'role' => 0, 'member' => false), $talk), 'team accounts only');

	$read = pg_test_function_source('ws_can_read_channel');
	$post = pg_test_function_source('ws_can_post_channel');

	pg_assert_contains("if (\$channel['kind'] === 'assistant') {\n        return ws_talk_can_read(\$rights, \$channel);", $read);
	pg_assert_true(strpos($read, "'assistant'") < strpos($read, 'ws_audit_open('), 'a talk answers before the inspection');
	pg_assert_contains("if (\$channel['kind'] === 'assistant') {\n        return ws_talk_can_post(\$rights, \$channel);", $post);

	$can_read = pg_test_function_source('ws_talk_can_read');

	pg_assert_contains('api_current_app()', $can_read, 'an application\'s key reads none');
	pg_assert_contains('ws_talk_api_reach()', $can_read, 'the person\'s own session only in a route that opened the reads');
	pg_assert_contains('ws_user_may_use_assistants($me)', $can_read, 'May use assistants');
	pg_assert_contains("(ws_talk_model_id(\$assistant) > 0) || ws_talk_assistant_on(\$assistant)", $can_read, 'the assistant switched on; a model assistant\'s talk stays readable');
	pg_assert_contains("ws_talk_assistant_on((string) (\$channel['assistant'] ?? ''))", pg_test_function_source('ws_talk_can_post'), 'nobody writes to one that cannot be asked');
	pg_assert_contains("((int) (\$channel['created_by'] ?? 0) === \$me) && (bool) ws_channel_membership((int) \$channel['id'], \$me)", $can_read, 'its person, as its member');
	pg_assert_false(ws_talk_assistant_on('model_3'), 'no switch for another tag');
}

function test_workspace_assistant_talk_every_action_that_takes_a_channel_is_classed()
{
	$classes = ws_assistant_talk_action_classes();
	$cases = workspace_assistant_talk_test_channel_cases();

	pg_assert_true(count($cases) > 60, 'the cases were found');

	foreach ($cases as $action) {
		pg_assert_true(isset($classes[$action]), $action . ' takes a channel and is not classed for a talk with an assistant');
	}

	foreach (array('ws_send', 'ws_edit', 'ws_delete', 'ws_delete_check', 'ws_attach', 'ws_file_group_done', 'ws_search', 'ws_sync', 'ws_channel_get', 'ws_messages_before') as $action) {
		pg_assert_same('message', ws_assistant_talk_action_class($action), $action . ' answers');
	}

	$refused = array(
		'ws_pin', 'ws_channel_pin', 'ws_check', 'ws_check_task', 'ws_call_start', 'ws_call_join', 'ws_call_sync', 'ws_thread_start',
		'ws_forward', 'ws_channel_members_add', 'ws_channel_member_remove', 'ws_channel_update', 'ws_channel_archive',
		'ws_channel_share', 'ws_channel_ai', 'ws_channel_claude', 'ws_task_save', 'ws_poll_create',
	);

	foreach ($refused as $action) {
		pg_assert_true(in_array(ws_assistant_talk_action_class($action), array('item', 'manage'), true), $action . ' is refused');
	}
}

function test_workspace_assistant_talk_refusal_by_class()
{
	$talk = array('id' => 9, 'kind' => 'assistant');
	$said = lang('A talk with an assistant takes messages only.');

	pg_assert_same('', ws_assistant_talk_refusal($talk, 'ws_send'));
	pg_assert_same($said, ws_assistant_talk_refusal($talk, 'ws_pin'));
	pg_assert_same($said, ws_assistant_talk_refusal($talk, 'ws_call_start'));
	pg_assert_same($said, ws_assistant_talk_refusal($talk, 'ws_something_new'), 'an action not classed is refused');
	pg_assert_same('', ws_assistant_talk_refusal(array('id' => 9, 'kind' => 'direct'), 'ws_call_start'), 'any other channel');
	pg_assert_same('', ws_assistant_talk_request_refusal('ws_send', array('channel_id' => 9)), 'a message action reads nothing');
	pg_assert_same('', ws_assistant_talk_request_refusal('ws_task_save', array()), 'no channel named');

	pg_assert_contains('ws_assistant_talk_refusal($channel, ws_action_current())', pg_test_function_source('ws_action_channel'));

	$handle = pg_test_function_source('ws_handle_action');

	pg_assert_true(strpos($handle, 'ws_assistant_talk_request_refusal($action, $request)') < strpos($handle, 'switch ($action) {'), 'refused before it starts');
	pg_assert_contains("if ((string) \$target['kind'] === 'assistant') {", pg_test_function_source('ws_forward_to_channel_check'), 'nothing is forwarded into a talk');
	pg_assert_contains('ws_assistant_talk_commands()', pg_test_function_source('ws_command_run'), 'its / commands only');
	pg_assert_same(array('search', 'help'), array_keys(ws_assistant_talk_commands()));
}

// A second person reaches the talk on no road: the gates above, and each
// road that reads a channel outside them.
function test_workspace_assistant_talk_a_second_person_on_every_road()
{
	pg_assert_contains('(ws_channel_is_assistant_talk($channel) && !ws_talk_api_reach())', pg_test_function_source('ws_api_channel_or_404'), 'the API and MCP: no channel to an application');
	pg_assert_contains('ws_channel_is_assistant_talk($channel) && (($kind !== \'message\') || $ack)', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/api_resources.php'), 'the API posts lines only');
	pg_assert_contains('ws_channel_is_assistant_talk($channel)', pg_test_function_source('ws_api_scheduled_message_channel_hidden'), 'no scheduled message over the API');
	pg_assert_contains('ws_channel_is_assistant_talk($channel) ||', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/workspace_channel_export.php'), 'the channel export');
	pg_assert_contains('!ws_channel_is_assistant_talk($channel)', pg_test_function_source('ws_home_talk'), 'Today');
	pg_assert_contains('ws_channel_is_assistant_talk($channel)', pg_test_function_source('ws_agent_reach_rows'), 'no agent wakes or is briefed');
	pg_assert_contains('!ws_channel_is_assistant_talk($channel)', pg_test_function_source('ws_runs_ai_channel_reached'), 'Pinegrap AI\'s waiting list');
	pg_assert_false(ws_runs_ai_channel_reached(array('id' => 1), array('id' => 3, 'kind' => 'assistant')));
	pg_assert_contains("array('direct', 'assistant')", pg_test_function_source('ws_direct_event_quiet'), 'no webhook, flow start, scheduled action or outside target');

	// The two message searches give a line to whoever reads its channel.
	pg_assert_contains('ws_can_read_channel($viewer, $channel)', pg_test_function_source('ws_message_readable_rows'));
	pg_assert_contains('ws_message_readable_rows($viewer, ', pg_test_function_source('ws_message_search'));
	pg_assert_contains('ws_message_readable_rows($viewer, ', pg_test_function_source('ws_palette_message_rows'));

	// A notice names the place "Assistant", never a #channel.
	pg_assert_same(array('thread' => false, 'name' => lang('Assistant')), ws_inbox_place(array('kind' => 'assistant', 'name' => ''), null));
	pg_assert_same(array('name' => lang('Claude'), 'private' => true), ws_record_ref_where(array('kind' => 'assistant', 'assistant' => 'claude'), ''));
	pg_assert_same(lang('Claude'), ws_palette_where(array('kind' => 'assistant', 'assistant' => 'claude'), ''), 'no # before it');
	pg_assert_same(lang('Assistant'), ws_message_ref_place(array('kind' => 'assistant')));

	// Mark all as read reads it with everything else Unread lists.
	pg_assert_same(array(4 => 9), ws_read_all_marks(array(array('channel_id' => 4, 'kind' => 'assistant', 'last_read_id' => 1, 'newest_id' => 9))));
}

function test_workspace_assistant_talk_inbox_lines_over_the_api()
{
	pg_assert_same('', ws_api_inbox_reach_where(true, true), 'the person\'s own session in a route that opened both reads');
	pg_assert_contains("ws_channels.kind = 'assistant'", ws_api_inbox_reach_where(true, false), 'a direct-message route passes over a talk\'s lines');
	pg_assert_contains("ws_channels.kind IN ('direct', 'assistant')", ws_api_inbox_reach_where(false, false), 'a key or a connection passes over both');
	pg_assert_contains("ws_channels.kind IN ('direct', 'assistant')", pg_test_function_source('ws_runs_ai_inbox'), 'Pinegrap AI\'s list_waiting');
	pg_assert_contains('ws_talk_api_reach()', pg_test_function_source('ws_api_direct_inbox_rows'));
}

function test_workspace_assistant_talk_files_open_to_its_person_only()
{
	pg_assert_same('open', pg_ws_channel_file_verdict('assistant', 3, true, true, false), 'its person');
	pg_assert_same('refuse', pg_ws_channel_file_verdict('assistant', 0, true, false, true), 'an administrator, inspection or not');
	pg_assert_same('folder', pg_ws_channel_file_verdict('assistant', 3, true, false, false), 'a user is left to the folder, given to its person only');
	pg_assert_contains('pg_folders_hidden_ids()', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php'), 'the File Manager drops the folder for everybody else');
	pg_assert_contains("lang('Assistant') . ' ' . (int) \$channel['id']", pg_test_function_source('ws_channel_folder_id'), 'its folder is named by its number');
}

function test_workspace_assistant_talk_the_schema_step()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');
	$step = strstr((string) strstr($source, 'function upgrade_2026_11_0_ws_assistant_talk()'), "\n}\n", true);

	pg_assert_contains('upgrade_2026_11_0_ws_assistant_talk();       // 11.0.323', $source, 'called, with its label');
	pg_assert_contains("strpos((string) \$kind['Type'], \"'assistant'\") === false", $step, 'widened only when the value is missing');
	pg_assert_contains("\$values[] = \"'assistant'\";", $step, 'every value the enum holds is kept and the new one added');
	pg_assert_contains("install_add_column('ws_channels', 'assistant', \"VARCHAR(16) NOT NULL DEFAULT ''\");", $step);
	pg_assert_contains("install_add_column('ws_channels', 'assistant_compact_tokens', \"INT UNSIGNED NOT NULL DEFAULT 0\");", $step);
	pg_assert_contains("install_add_column('ws_messages', 'asked_place', \"VARCHAR(100) NOT NULL DEFAULT ''\");", $step);
	pg_assert_contains("install_add_column('user', 'use_assistants', \"TINYINT UNSIGNED NOT NULL DEFAULT 1\");", $step, 'every existing person may use them, with no data update');
	pg_assert_contains("install_create_table('ws_assistant_memory_choices'", $step);
	pg_assert_contains('PRIMARY KEY (channel_id, user_id, assistant)', $step);
	pg_assert_true(strpos($step, 'db("ALTER') === false, 'the idempotent helpers only');
	pg_assert_contains("'ws_assistant_memory_choices',", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/install/index.php'), 'get_tables() lists the new table');
}
