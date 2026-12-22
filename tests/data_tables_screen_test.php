<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Data screen with the Workspace off: the screen's gate, the
 * actions its switch lets through (ws_wtable_action_switch_allows()), the
 * problem lines of a table tied to a channel, and the parts that live in a
 * channel left out of the screen.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A product file with Windows line ends read as Unix ones.
function data_tables_screen_test_file($file)
{
	return str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));
}

// Every wt_action the screen handles, read from its switch.
function data_tables_screen_test_actions()
{
	$source = data_tables_screen_test_file('workspace_wtables.php');
	$start = strpos($source, "    switch (\$action) {\n");
	$end = ($start !== false) ? strpos($source, "\n    go(\$back);\n", $start) : false;
	$block = (($start !== false) && ($end !== false)) ? substr($source, $start, $end - $start) : '';

	preg_match_all("/\n        case '([a-z_]+)':/", $block, $matches);

	return array_values(array_unique($matches[1]));
}

// While the Workspace is on, every action passes as before.
function test_data_tables_screen_all_actions_with_workspace_on()
{
	foreach (data_tables_screen_test_actions() as $action) {
		pg_assert_true(ws_wtable_action_switch_allows($action, array('target' => 'channel:4', 'message' => '9'), true), $action . ' with the Workspace on');
	}

	pg_assert_true(ws_wtable_action_switch_allows('anything', array(), true), 'nothing is refused while it is on');
}

// With it off, the listed actions are real cases of the screen and the
// ones that live in a channel are refused.
function test_data_tables_screen_actions_with_workspace_off()
{
	$actions = data_tables_screen_test_actions();

	pg_assert_true(count($actions) > 20, 'the screen\'s actions are read');

	foreach (ws_wtable_actions_without_workspace() as $action) {
		pg_assert_true(in_array($action, $actions, true), $action . ' is a case of the screen');
		pg_assert_true(ws_wtable_action_switch_allows($action, array(), false), $action . ' passes with the Workspace off');
	}

	foreach (array('table_home', 'card_post', 'import_note', 'flow_from_table') as $action) {
		pg_assert_true(in_array($action, $actions, true), $action . ' is a case of the screen');
		pg_assert_false(ws_wtable_action_switch_allows($action, array(), false), $action . ' is refused with the Workspace off');
	}

	// Every case is decided: let through or named as refused.
	pg_assert_same(array(), array_values(array_diff($actions, ws_wtable_actions_without_workspace(), array('table_home', 'card_post', 'import_note', 'flow_from_table'))), 'no case is left undecided');

	pg_assert_false(ws_wtable_action_switch_allows('', array(), false), 'no action');
	pg_assert_false(ws_wtable_action_switch_allows('ws_bootstrap', array(), false), 'a panel action is not the screen\'s');
}

// A share goes to a person only and a file is read from an upload only.
function test_data_tables_screen_channel_requests_with_workspace_off()
{
	pg_assert_true(ws_wtable_action_switch_allows('share_set', array('target' => 'user:3'), false), 'a share with a person');
	pg_assert_false(ws_wtable_action_switch_allows('share_set', array('target' => 'channel:3'), false), 'a share with a channel');
	pg_assert_true(ws_wtable_action_switch_allows('share_remove', array('wt_share' => '5'), false), 'taking a share back');
	pg_assert_true(ws_wtable_action_switch_allows('import_read', array(), false), 'a file uploaded');
	pg_assert_true(ws_wtable_action_switch_allows('import_read', array('message' => '0'), false), 'no message');
	pg_assert_false(ws_wtable_action_switch_allows('import_read', array('message' => '12'), false), 'a channel\'s file');
	pg_assert_true(ws_wtable_action_switch_allows('row_save', 'not an array', false), 'a request that is no array');
}

// A channel's tie shows as a problem line only with the Workspace off.
function test_data_tables_screen_problems()
{
	pg_assert_same(array(), ws_wtable_workspace_problems(true, 'sales', 3), 'none while it is on');
	pg_assert_same(array(), ws_wtable_workspace_problems(false, null, 0), 'none without a tie');

	$home = ws_wtable_workspace_problems(false, 'sales', 0);
	pg_assert_same(1, count($home), 'the table\'s channel');
	pg_assert_contains('#sales', $home[0], 'the channel is named');

	pg_assert_same(1, count(ws_wtable_workspace_problems(false, null, 1)), 'one channel share');
	pg_assert_contains('2', ws_wtable_workspace_problems(false, null, 2)[0], 'the shares are counted');
	pg_assert_same(2, count(ws_wtable_workspace_problems(false, 'sales', 2)), 'both ties');
}

// The screen opens through Data's gate and asks the switch before a write.
function test_data_tables_screen_gate_and_writes()
{
	$page = data_tables_screen_test_file('workspace_wtables.php');

	pg_assert_contains('$viewer = ws_screen_gate($user, false, false, false, true);', $page, 'the Data screen asks Data\'s gate');
	pg_assert_contains('$workspace_on = ws_enabled();', $page, 'the switch is read once');
	pg_assert_contains('if (!ws_wtable_action_switch_allows($action, $_POST, $workspace_on)) {', $page, 'a write asks the switch first');

	$source = data_tables_screen_test_file('includes/workspace/screen.php');
	pg_assert_contains('!($data && pg_data_enabled())', $source, 'the gate lets Data through with the Workspace off');
}

// What lives in a channel is left out of the screen with the Workspace off.
function test_data_tables_screen_channel_parts_left_out()
{
	$page = data_tables_screen_test_file('workspace_wtables.php');

	foreach (array(
		'$with_channels = $workspace_on && ws_wtable_home_ready();'                               => 'the list\'s Channels scope',
		'foreach ($workspace_on ? $channels_read() : array() as $channel) {'                   => 'a channel to share with',
		'$home_card = $workspace_on ? ws_wtable_home_drawer($viewer, $table, $self_url, $can_manage ? $channels_read() : null) : \'\';' => 'Belongs to',
		'if ($workspace_on && ws_wtable_card_post_check($viewer, $table)[\'ok\']) {'             => 'Show in the channel',
		'if ($workspace_on && ws_flows_ready() && ws_can_schedule($viewer) && !empty($columns)) {' => 'Run from table',
		'$show = $workspace_on ? pg_image_editor_data_show_check('                               => 'Show on a canvas',
		'$problems = ws_wtable_workspace_problems($workspace_on,'                                 => 'the problem line',
		'h($workspace_on ? lang(\'Share with\') : lang(\'Colleague to share with\'))'            => 'the Share window names no channel',
		'$list_columns = ws_wtable_list_columns($workspace_on);'                                  => 'the list\'s Canvases column',
		'\'canvases\' => $workspace_on ? ws_canvas_uses($viewer, array_column($tables, \'id\')) : array(),' => 'no canvases read',
	) as $needle => $label) {
		pg_assert_contains($needle, $page, $label);
	}

	pg_assert_contains('($workspace_on ? \'<h6 class="pg-group-label mt-5" id="ws-wt-import-note-rows">', $page, 'rows from a note');
	pg_assert_contains("(\$workspace_on ? '\n            <h6 class=\"pg-group-label mt-5\" id=\"ws-wt-import-note\">", $page, 'a table from a note');
}
