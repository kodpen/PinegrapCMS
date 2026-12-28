<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Parts of a Site Settings pane read when their drawer first opens
 * (includes/settings/later.php): the address and the skeleton lines, the
 * part names an agent drawer's Requests answer to, settings_pane.php's part
 * read behind the pane's gate, and that a part drawn later holds no posted
 * field, so a Save of the pane leaves a never-opened part alone.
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

if (!defined('PG_SETTINGS_ENTRY')) {
	define('PG_SETTINGS_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/settings/later.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/agents_settings.php');

function settings_pane_later_test_source($file)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
}

/**
 * The body of one function in a source file, from its name to the next
 * top-level function.
 */
function settings_pane_later_test_body($file, $name)
{
	$source = settings_pane_later_test_source($file);
	$start = strpos($source, 'function ' . $name . '(');

	if ($start === false) {
		return '';
	}

	$end = strpos($source, "\nfunction ", $start + 10);

	return substr($source, $start, ($end === false) ? strlen($source) : $end - $start);
}

function test_settings_pane_later_url()
{
	pg_assert_same('settings_pane.php?pane=workspace_assistants&part=agent-requests-5', pg_settings_later_url('workspace_assistants', 'agent-requests-5', true), 'the dialog asks with the pane and the part');
	pg_assert_same('settings_pane.php?pane=workspace_assistants&part=agent-requests-5&page=1', pg_settings_later_url('workspace_assistants', 'agent-requests-5', false), 'the page names itself, for its form');
}

function test_settings_pane_later_skeleton_holds_no_field()
{
	$html = pg_settings_later_html('settings_pane.php?pane=a&part=b"c');

	pg_assert_contains('data-pg-set-later="settings_pane.php?pane=a&amp;part=b&quot;c"', $html, 'the address is escaped');
	pg_assert_contains('aria-busy="true"', $html, 'busy while it loads');
	pg_assert_same(3, substr_count($html, 'pg-set-later-bar'), 'three skeleton lines');
	pg_assert_same(0, preg_match('/<(input|select|textarea)\b|\bname=/i', $html), 'no field a Save would post');
}

function test_settings_pane_later_agent_part_names()
{
	pg_assert_same(5, ws_settings_agents_later_id('agent-requests-5'), 'an agent');
	pg_assert_same(1234567890, ws_settings_agents_later_id('agent-requests-1234567890'), 'a long id');
	pg_assert_same(5, ws_settings_agents_later_id('agent-test-5'), 'its Security test');
	pg_assert_same(0, ws_settings_agents_later_id('agent-requests-0'), 'no agent 0');
	pg_assert_same(0, ws_settings_agents_later_id('agent-requests-05'), 'no leading zero');
	pg_assert_same(0, ws_settings_agents_later_id('agent-requests-5x'), 'nothing after the id');
	pg_assert_same(0, ws_settings_agents_later_id('mcp-requests-5'), 'another part');
	pg_assert_same(0, ws_settings_agents_later_id(array('agent-requests-5')), 'a list is no name');
}

function test_settings_pane_later_part_unknown_pane()
{
	pg_assert_same(null, pg_settings_pane_part('general', 'agent-requests-5', array(), true), 'a pane without later parts answers none');
	pg_assert_same(null, pg_settings_pane_part('workspace_assistants', '', array(), true), 'no part named');
	pg_assert_same(null, pg_settings_pane_part('workspace_assistants', str_repeat('a', 65), array(), true), 'a name too long');
}

// The agent drawer's Requests are drawn later: what they hold must never be a
// posted field, or a Save before the drawer opened would post without it. The
// rows' buttons are named submit buttons of the form, posted only when pressed.
function test_settings_pane_later_agent_requests_post_nothing()
{
	$block = settings_pane_later_test_body('includes/workspace/agent_activity.php', 'ws_agent_activity_block');

	pg_assert_true($block !== '', 'the Requests block is found');
	pg_assert_same(0, preg_match('/<(input|select|textarea)\b/i', $block), 'no input, select or textarea in the Requests block');
	pg_assert_contains('<button type="submit" name="ws_', $block, 'its buttons are submit buttons, posted only when pressed');
}

function test_settings_pane_later_drawn_by_the_pane()
{
	$pane = settings_pane_later_test_source('includes/settings/workspace_assistants.php');

	pg_assert_contains("pg_settings_later_url('workspace_assistants', 'agent-requests-' . (int) \$ws_agent['id']", $pane, 'each agent drawer gets its Requests address');
	pg_assert_contains('pg_settings_later_script()', $pane, 'the pane carries the script that reads them');
	pg_assert_true(strpos($pane, 'ws_agent_activity_read_counts(') === false, 'the first draw no longer reads every agent\'s figures');

	$drawer = settings_pane_later_test_body('includes/workspace/agents_settings.php', 'ws_settings_agent_drawer');
	pg_assert_contains('pg_settings_later_html($later)', $drawer, 'the drawer draws skeleton lines in their place');
	pg_assert_contains("'pgset-ws-agent-' . (int) \$agent['id']", $drawer, 'the drawer keeps its id');

	$endpoint = settings_pane_later_test_source('settings_pane.php');
	$gate = strpos($endpoint, 'pg_settings_may_open($pane');
	$part = strpos($endpoint, "isset(\$_GET['part'])");
	pg_assert_true(($gate !== false) && ($part !== false) && ($gate < $part), 'a part is answered past the pane\'s gate');
	pg_assert_contains('if (!$_POST && isset($_GET[\'part\'])) {' . "\n\n" . '    pg_settings_pane_let_go(false);', $endpoint, 'a part read lets go of the session');
}

function test_settings_pane_later_provider_read_once()
{
	$form = settings_pane_later_test_source('includes/workspace/agents_settings.php');

	pg_assert_contains('ws_agents_settings_connected($provider_id)', $form, 'the agent form asks each provider through the request\'s one read');
	pg_assert_contains('static $ready = array();', settings_pane_later_test_body('includes/workspace/agents_settings.php', 'ws_agents_settings_connected'), 'kept for the request');
}
