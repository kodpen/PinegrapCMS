<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests - Site Settings > Assistants and agents, the Add window
 * (includes/workspace/assistants_add.php): four starting cards, the steps
 * Who, Connection and Try after any of them, the application an outside
 * agent gets and its key, shown once.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_SETTINGS_ENTRY')) {
	define('PG_SETTINGS_ENTRY', true);
}

if (!defined('PG_SETTINGS_MENU')) {
	define('PG_SETTINGS_MENU', true);
}

if (!defined('PATH')) {
	define('PATH', '/');
}

if (!defined('SOFTWARE_DIRECTORY')) {
	define('SOFTWARE_DIRECTORY', 'pinegrap');
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/settings/registry.php');
require_once(PG_FUNCTIONS_DIR . '/includes/settings/drawer.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/agents_settings.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/claude.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mcp.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistants_add.php');

function settings_assistants_add_test_offer($change = array())
{
	return $change + array('agents' => true, 'claude' => true, 'claude_added' => false, 'server' => true);
}

function test_settings_assistants_add_four_cards()
{
	$cards = ws_assistants_add_cards(settings_assistants_add_test_offer());

	pg_assert_same(array('model', 'claude', 'app', 'mcp'), array_keys($cards), 'the four, in their order');
	pg_assert_same(array('', 'pgset-ws-claude-setup', '', 'pgset-ws-mcp-add'), array_values(array_column($cards, 'drawer')), 'Claude and a server go on in their own drawer');
	pg_assert_same(array('mcp'), array_keys(ws_assistants_add_cards(array('server' => true))), 'only what the site has');
	pg_assert_same(array(), ws_assistants_add_cards(array()), 'nothing to add');
}

function test_settings_assistants_add_cards_show_who_is_added()
{
	$cards = ws_assistants_add_cards(settings_assistants_add_test_offer());
	$html = function ($key) use ($cards) {
		return ws_assistants_add_cards_html(array($key => $cards[$key]), true);
	};

	pg_assert_contains('agent-marks/claude-plain.svg" alt=""', $html('claude'), 'Claude\'s mark');
	pg_assert_contains('agent-marks/agent-plain.svg" alt=""', $html('app'), 'an outside agent\'s, the chip');
	pg_assert_contains('<i class="bi bi-key">', $html('model'), 'a key names no assistant yet');
	pg_assert_contains('<i class="bi bi-plug">', $html('mcp'), 'a server that gives tools is no agent');
	pg_assert_same(2, substr_count(ws_assistants_add_cards_html($cards, true), 'pg-icon-tile-lg'), 'no tile behind a mark');
}

function test_settings_assistants_add_claude_once_added_opens_its_own_drawer()
{
	$cards = ws_assistants_add_cards(settings_assistants_add_test_offer(array('claude_added' => true)));

	pg_assert_true($cards['claude']['added'], 'marked');
	pg_assert_same('pgset-ws-claude', $cards['claude']['drawer'], 'its settings, not a second set-up');
}

function test_settings_assistants_add_cards_are_no_setting()
{
	$html = ws_assistants_add_cards_html(ws_assistants_add_cards(settings_assistants_add_test_offer()), true);

	pg_assert_same(4, substr_count($html, 'type="radio"'), 'a radio each');
	pg_assert_same(1, substr_count($html, ' checked'), 'the first is chosen');
	pg_assert_false(strpos($html, ' form='), 'a look at a card is no change to save');
	pg_assert_same(2, substr_count($html, 'data-pgdrawer="open"'), 'the dialog\'s openers');
	pg_assert_same(2, substr_count(ws_assistants_add_cards_html(ws_assistants_add_cards(settings_assistants_add_test_offer()), false), 'data-bs-toggle="drawer"'), 'the page\'s openers');
}

function test_settings_assistants_add_the_same_three_steps()
{
	pg_assert_same(array('who', 'connection', 'try'), array_keys(ws_assistants_add_steps()), 'three');

	$line = ws_assistants_add_line_html('connection');
	pg_assert_same(3, substr_count($line, 'data-ws-step-name='), 'all three are named');
	pg_assert_same(1, substr_count($line, 'aria-current="step"'), 'one is the current');
	pg_assert_same(1, substr_count($line, 'is-done'), 'the one before is done');
	pg_assert_contains(' d-none', ws_assistants_add_line_html('start'), 'no line over the cards');

	foreach (array('ws_settings_claude_setup_drawer', 'ws_settings_mcp_add_drawer') as $function) {
		$source = pg_test_function_source($function);

		pg_assert_contains('ws_assistants_add_line_html(', $source, $function . ' shows the same line');
		pg_assert_contains('ws_assistants_add_foot_html(', $source, $function . ' has the same foot');
	}
}

function test_settings_assistants_add_foot_has_one_filled_button_at_a_time()
{
	$last = '<button data-last></button>';

	foreach (array('start' => array(true, false, true), 'connection' => array(false, false, true), 'try' => array(false, true, false)) as $step => $hidden) {
		$foot = ws_assistants_add_foot_html($step, 'start', $last, true);

		pg_assert_same($hidden[0], (bool) preg_match('/d-none" data-ws-step-back/', $foot), $step . ': Back');
		pg_assert_same($hidden[1], (bool) preg_match('/d-none" data-ws-step-next/', $foot), $step . ': Continue');
		pg_assert_same($hidden[2], (bool) preg_match('/d-none" data-ws-step-last/', $foot), $step . ': the last step\'s own');
	}
}

function test_settings_assistants_add_only_an_administrator_gets_the_window()
{
	pg_assert_same('', ws_settings_assistants_add_drawer(settings_assistants_add_test_offer(), array('role' => 1), array(), 'f', true), 'a designer');
	pg_assert_same('', ws_settings_assistants_add_drawer(array(), array('role' => 0), array(), 'f', true), 'nothing to add');

	$html = ws_settings_assistants_add_drawer(array('server' => true), array('role' => 0), array(), 'f', true);
	pg_assert_contains('id="pgset-ws-agent-0"', $html, 'the old address');
	pg_assert_false(strpos($html, 'name="ws_agent_save"'), 'no agent to save without the agents\' table');
}

// A drawer stands outside the settings form.
function test_settings_assistants_add_every_field_belongs_to_the_form()
{
	$html = ws_agents_settings_form(null, array(array('id' => 4, 'name' => 'App', 'status' => 'active')), true, 'the-form');

	preg_match_all('/<(?:input|select|textarea)\b[^>]*\bname="ws_agent\[[^>]*>/', $html, $found);
	pg_assert_true(count($found[0]) > 10, 'the fields');

	foreach ($found[0] as $field) {
		pg_assert_same(1, substr_count($field, ' form="the-form"'), $field);
	}

	foreach (array('who', 'connection', 'try') as $step) {
		pg_assert_same(1, substr_count($html, 'data-ws-step="' . $step . '"'), 'the step ' . $step);
	}

	pg_assert_contains('name="ws_agent[0][app_make]"', $html, 'a new application or one that is there');
}

// Azure OpenAI and Alibaba Cloud type an address, their key is in Connections.
function test_settings_assistants_add_no_key_field_for_a_service_with_a_page()
{
	$html = ws_agents_settings_form(null, array(), true, 'the-form');

	pg_assert_same(1, preg_match_all('/data-ws-agent-when="provider=([^"]*)"[^>]*>(?:(?!data-ws-agent-when).)*name="ws_agent\[0\]\[key\]"/s', $html, $key), 'one key field');
	pg_assert_same(array('custom'), explode('|', $key[1][0]), 'a custom address alone');

	pg_assert_same(1, preg_match_all('/data-ws-agent-when="provider=([^"]*)"[^>]*>(?:(?!data-ws-agent-when).)*name="ws_agent\[0\]\[base\]"/s', $html, $base), 'one address field');
	$typed = explode('|', $base[1][0]);
	sort($typed);
	pg_assert_same(array('alibaba', 'azure', 'custom'), $typed, 'the three whose address is typed');

	foreach (array('azure', 'alibaba') as $service) {
		pg_assert_contains('data-ws-agent-when="provider=' . $service . '"', $html, $service . ' leads to Connections');
	}
}

function test_settings_assistants_add_an_outside_agents_application_only_reaches_the_workspace()
{
	$source = pg_test_function_source('ws_assistants_add_app_scopes');

	pg_assert_contains("array('workspace' => 'write')", $source, 'the Workspace alone');
	pg_assert_contains('api_owner_scopes($user)', $source, 'cut to what the person may hand on');
	pg_assert_contains("in_array('workspace:write', \$scopes, true)", $source, 'none without it');

	$check = pg_test_function_source('ws_agents_settings_check');
	pg_assert_true(strpos($check, "(int) \$viewer['role'] !== 0") < strpos($check, 'ws_assistants_add_app_scopes('), 'an administrator, before anything');
	pg_assert_false(strpos($check, 'ws_assistants_add_app_make('), 'the check makes nothing');
}

function test_settings_assistants_add_the_secret_is_taken_once()
{
	$before = $_SESSION ?? null;
	$_SESSION = array();
	$admin = array('role' => 0);

	ws_assistants_add_hand_over(7, 'Console', array('key' => 'pk_1', 'secret' => 'sk_1'));

	pg_assert_same(null, ws_assistants_add_take($admin, true), 'never for the search index');
	pg_assert_same(null, ws_assistants_add_take(array('role' => 1), false), 'never for anybody but an administrator');

	$held = ws_assistants_add_take($admin, false);
	pg_assert_same(array(7, 'Console', 'pk_1', 'sk_1'), array($held['id'], $held['name'], $held['key'], $held['secret']), 'the draw after the save');
	pg_assert_same(null, ws_assistants_add_take($admin, false), 'the page read again');

	$_SESSION['software']['ws_assistant_credentials'] = array('agent' => 'claude', 'key' => 'k', 'secret' => 's');
	pg_assert_same(null, ws_assistants_add_take($admin, false), 'Claude\'s is not this drawer\'s');
	pg_assert_true(isset($_SESSION['software']['ws_assistant_credentials']), 'and stays for its own');

	if ($before === null) {
		unset($_SESSION);
	} else {
		$_SESSION = $before;
	}
}

function test_settings_assistants_add_script_returns_to_a_refused_field()
{
	$script = ws_assistants_add_script();

	pg_assert_contains("attributeFilter: ['data-pg-sm-marked', 'class']", $script, 'the dialog\'s mark and the page\'s');
	pg_assert_contains('/(^|\s)is-invalid(\s|$)/', $script, 'only a new mark moves the window');

	$after = ws_assistants_add_after_script(12);
	pg_assert_contains("'pgset-ws-agent-12'", $after, 'the new agent\'s drawer');
	pg_assert_contains('still(drawer)', $after, 'after its slide');
}
