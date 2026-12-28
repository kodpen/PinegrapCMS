<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Application Access's AI agent tab and the sheet's agent fields
 * (includes/api/app_agent_view.php): the names the save reads, the tab
 * drawn into the drawer, the sheet's fields posted only for their card, and
 * the screen's one POST branch.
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
require_once(PG_FUNCTIONS_DIR . '/includes/api/app_drawer_view.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/app_agent_view.php');

function api_app_agent_view_test_channels()
{
	return array(array('id' => 4, 'name' => 'sales', 'kind' => 'public'), array('id' => 7, 'name' => 'board <b>', 'kind' => 'private'));
}

function test_api_app_agent_view_tab_names()
{
	$pane = api_app_agent_tab_html(array('worker' => 'Worker'), api_app_agent_view_test_channels(), 'START');

	foreach (array('name="agent_handle"', 'name="agent_name"', 'name="agent_role"', 'name="agent_door_kind" value="poll"', 'name="agent_door_kind" value="push"',
		'name="agent_door_url"', 'name="agent_channels[]" value="4"', 'name="agent_channels_sent" value="1"', 'name="api_action" value="agent_setup"') as $name) {
		pg_assert_contains($name, $pane, $name);
	}

	pg_assert_contains('id="d_agent"', $pane, 'the pane the button targets');
	pg_assert_contains('data-bs-target="#d_agent"', api_app_agent_tab_button(), 'the button');
	pg_assert_contains('START', $pane, 'the start text with Copy');
	pg_assert_contains('board &lt;b&gt;', $pane, 'a channel name escaped');
	pg_assert_contains('workspace.php?channel=7', $pane, 'each row links to its channel');
	pg_assert_contains('bi-lock', $pane, 'a private channel marked');
	pg_assert_false(strpos($pane, 'btn btn-') !== false, 'look A buttons');
	pg_assert_contains('There is no channel you manage yet.', api_app_agent_channels_html('x', array()), 'no channel');
}

function test_api_app_agent_view_sheet_fields_only_for_their_card()
{
	$sheet = api_app_agent_sheet_html(array(), api_app_agent_view_test_channels());

	pg_assert_contains('id="n_agent" hidden disabled', $sheet, 'a disabled fieldset posts nothing for another card');
	pg_assert_contains('name="agent_handle"', $sheet, 'the handle');
	pg_assert_contains('name="agent_channels[]"', $sheet, 'the channels');
}

function test_api_app_agent_view_drawer_takes_the_tab()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/app_drawer_view.php');

	pg_assert_contains("\$parts['agent_tab']", $source, 'the tab row');
	pg_assert_contains("\$parts['agent_pane']", $source, 'the pane');
}

function test_api_app_agent_view_screen_branch()
{
	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/api_settings.php');

	pg_assert_contains("'agent_channels' => 1", $screen, 'the channel list is the one list besides the permissions and events');
	pg_assert_contains("\$action === 'agent_setup'", $screen, 'one POST branch');
	pg_assert_contains('api_app_agent_setup_post($user, $app_id, $_POST, $liveform)', $screen, 'handed to the view');
	pg_assert_contains("if (\$start === 'agent')", $screen, 'Agent in a channel after Create');
	pg_assert_contains('pg:api-app-open', $screen, 'the drawer tells the tab which application opened');

	// The row-rank check runs before every branch on an existing row.
	pg_assert_true(strpos($screen, 'api_app_row_locked($rank_row') < strpos($screen, "\$action === 'agent_setup'"), 'the locked row refused first');
}

// Return in a field of the AI agent tab saves the agent. The drawer's form
// starts with a hidden default button and posts api_action=update, so Return
// saved the application and said so, and the agent was not made.
function test_api_app_agent_view_return_saves_the_agent()
{
	$script = api_app_agent_script(array(), 0);

	pg_assert_contains('e.key !== "Enter"', $script, 'Return is caught');
	pg_assert_contains('e.target.closest("#d_agent")', $script, 'in the AI agent tab only');
	pg_assert_contains('document.getElementById("da_save").click()', $script, 'the agent\'s own button posts');
}

// The sheet's Agent name follows Application name until it is typed in. It
// was copied when the card was picked in step 1, before Application name
// (step 2) held anything, so Create refused the agent for a missing name.
function test_api_app_agent_view_sheet_name_follows_the_application_name()
{
	$script = api_app_agent_script(array(), 0);

	pg_assert_contains('e.target.id === "n_name"', $script, 'Application name is followed as it is typed');
	pg_assert_contains('dataset.agentTyped', $script, 'a name typed for the agent is kept');
}

// A refused agent comes back with what was typed: the tab was filled again
// from the saved agent (or left empty for a new one), so a handle someone
// else had took the name, role, door and channels with it.
function test_api_app_agent_view_refused_values_come_back()
{
	$typed = api_app_agent_typed(array('handle' => 'sales<b>', 'name' => 'Sales', 'role' => 'worker', 'door_kind' => 'push',
		'door_url' => 'https://agent.example.com/knock', 'channels' => array(4, 7), 'channels_sent' => true));

	pg_assert_same(array('handle' => 'sales<b>', 'name' => 'Sales', 'role' => 'worker', 'door_kind' => 'push',
		'door_url' => 'https://agent.example.com/knock', 'asked' => true, 'channels' => array(4, 7)), $typed, 'the fields the tab draws');
	pg_assert_same(null, api_app_agent_typed('x'), 'nothing posted');

	$script = api_app_agent_script(array(), 5, $typed);

	pg_assert_contains('var TYPED = {"handle":"sales' . '\\u003Cb' . '\\u003E"', $script, 'handed to the script, escaped for it');
	pg_assert_contains('fillTyped(', $script, 'the tab takes them after it opens');
	pg_assert_contains('var TYPED = null', api_app_agent_script(array(), 5), 'none by default');
}

// A save of the AI agent tab opens the window again, over the page's notice:
// at 390 px it covers the page, so a taken handle left no reason to see.
function test_api_app_agent_view_the_window_says_what_the_save_answered()
{
	$said = api_app_agent_said(array('Another agent has @a&amp;b.'), array(), 'handle');

	pg_assert_same(array('message' => 'Another agent has @a&b.', 'focus' => 'da_handle', 'done' => ''), $said, 'plain text at the field');
	pg_assert_same('', api_app_agent_said(array('x'), array(), 'app_id')['focus'], 'a field the tab does not draw');
	pg_assert_same(array('message' => 'One. Two.', 'focus' => '', 'done' => 'Saved.'), api_app_agent_said(array('One.', 'Two.'), array('Saved.')), 'a refused channel beside what was written');

	$script = api_app_agent_script(array(), 5, null, $said);

	pg_assert_contains('var SAID = {"message":"Another agent has @a\\u0026b.","focus":"da_handle"', $script, 'handed to the script');
	pg_assert_contains('focus: SAID ? SAID.focus', $script, 'the window marks the field');
	pg_assert_contains('id="da_done"', api_app_agent_tab_html(array(), array(), ''), 'the line for what was written');
	pg_assert_contains("\$_SESSION['software']['api_agent_said']", (string) file_get_contents(PG_FUNCTIONS_DIR . '/api_settings.php'), 'read by the screen');
}

// The sheet asks for the handle and the name before Create: without them the
// application was made and its agent refused. The tab's fields share the
// form that saves the application, so they never hold that save back.
function test_api_app_agent_view_the_sheet_asks_for_handle_and_name()
{
	$sheet = api_app_agent_sheet_html(array(), array());
	$pane = api_app_agent_tab_html(array(), array(), '');

	pg_assert_same(1, preg_match('/id="na_handle"[^>]* required>/', $sheet), 'the handle');
	pg_assert_same(1, preg_match('/id="na_name"[^>]* required>/', $sheet), 'the name');
	pg_assert_false(strpos($pane, ' required') !== false, 'none on the tab');
}

// An application's name takes 190 characters, an agent's 100: a longer one
// was put into Agent name whole and the save refused it.
function test_api_app_agent_view_the_agent_name_offered_fits()
{
	$script = api_app_agent_script(array(), 0);

	pg_assert_contains('agent ? agent.name : app.name.slice(0, 100)', $script, 'on the tab');
	pg_assert_contains('name.value = document.getElementById("n_name").value.slice(0, 100)', $script, 'in the sheet');
}
