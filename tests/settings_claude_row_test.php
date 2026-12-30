<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Site Settings > Assistants and agents, Claude's opened row
 * (ws_claude_drawer_html()), as the architect's drawing has it
 * (docs/memory/ui/settings-claude-row.md): the switch
 * with one sentence and "How does this work?"; a grid of two columns with
 * Application | Summary channel, then the line that leads to the routine
 * address and the token on Connections; Try, then
 * Set up on claude.ai; the fold "Key and secret" holds the key, the
 * secret's hint and Reset secret; no help line longer than 110 characters;
 * the posted names are the ones the save module reads. The drawer "The
 * latest requests" holds the version and the requests.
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

require_once(PG_FUNCTIONS_DIR . '/includes/settings/drawer.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

/**
 * The row's values as ws_settings_claude_drawer() hands them over: ready, a
 * token stored, an application chosen.
 */
function settings_claude_row_test_values($over = array())
{
	return $over + array(
		'form'     => 'pg-settings-form',
		'admin'    => true,
		'config'   => array('enabled' => true, 'app_id' => 4, 'routine_url' => 'https://api.anthropic.com/v1/claude_code/routines/trig_1/fire', 'token_set' => true),
		'missing'  => array(),
		'apps'     => array(array('id' => 4, 'name' => 'Claude', 'status' => 'active')),
		'app'      => array('name' => 'Claude', 'api_key' => 'pk_1234', 'api_secret_hint' => 'a1b2', 'kind' => 'server', 'scopes' => array('workspace:read', 'workspace:write', 'tasks:write', 'content:read')),
		'scopes'   => array('workspace:read', 'workspace:write', 'tasks:write'),
		'notices'  => array(),
		'last'     => 'Last request 14:05 · Claude answered',
		'fresh'    => false,
		'agent'    => null,
	);
}

/** The part of the row before the fold, and the fold. */
function settings_claude_row_test_split($html)
{
	$at = strpos($html, 'ws-claude-fold"');
	pg_assert_true($at !== false, 'the fold is drawn');

	return array(substr($html, 0, $at), substr($html, $at));
}

/** Claude's drawer as its body and its foot, one after the other. */
function settings_claude_row_test_html($v)
{
	return ws_claude_drawer_html($v) . ws_claude_drawer_foot_html($v);
}

function test_settings_claude_row_counts_outside_the_fold()
{
	$v = settings_claude_row_test_values();
	$html = ws_claude_drawer_html($v);
	$foot = ws_claude_drawer_foot_html($v);
	list($outside) = settings_claude_row_test_split($html);

	pg_assert_same(1, substr_count($outside, 'class="pg-switch"'), 'one switch');
	pg_assert_same(0, preg_match_all('/<input[^>]+type="(?:url|password|text)"/', $outside), 'no text field: the routine address and the token are on Connections');
	pg_assert_false(strpos($html, 'ws_claude_token') !== false || strpos($html, 'ws_claude_routine_url') !== false, 'neither the address nor the token');
	pg_assert_same(1, substr_count($outside, '<select'), 'one select: the application');
	pg_assert_same(1, substr_count($outside, '<button'), 'How does this work? alone');
	pg_assert_false(strpos($outside, 'data-ws-copy-field') !== false, 'no copy field');
	pg_assert_false(strpos($html, 'ws-claude-recent') !== false, 'no list of requests');
	pg_assert_false(strpos($html, 'ws-claude-key-prompt') !== false, 'the prompt is only in the set-up drawer');
	pg_assert_false(strpos($html, h(lang('Still missing'))) !== false, 'what is missing stands in the set-up drawer');
	pg_assert_false(strpos($html, 'pg-button-fill') !== false, 'the foot\'s Save is the one filled button');
	pg_assert_false(strpos($html, 'ws_claude_test') !== false, 'Try is not in the body');

	// The sentence and its link.
	pg_assert_contains(h(lang('When @claude is written in a channel, your routine on claude.ai answers.')) . ' <button type="button" class="ws-claude-how-link" data-ws-claude-how data-bs-toggle="drawer" data-bs-target="#pgset-ws-claude-setup"', $outside, 'one sentence, then How does this work? opening the set-up drawer');
	pg_assert_contains(h(lang('The record that holds who connects to the site and with which permissions.')) . ' <a class="ws-claude-how-link" href="api_settings.php">' . h(lang('Application Access')) . '</a>', $outside, 'the application\'s help leads to Application Access');

	// The foot in its order: Save, the one Try, the set-up, the last request.
	$last = -1;

	foreach (array('pg-button-fill', 'name="ws_claude_test" value="1" form="pg-settings-form"', 'data-bs-target="#pgset-ws-claude-setup"', 'data-bs-target="#pgset-ws-claude-requests"', 'Last request 14:05 · Claude answered') as $needle) {
		$at = strpos($foot, $needle);
		pg_assert_true($at !== false && $at > $last, $needle . ' in its place in the foot');
		$last = $at;
	}

	pg_assert_same(1, substr_count($foot, '>' . h(lang('Try')) . '<'), 'one Try');
	pg_assert_false(strpos(ws_claude_drawer_foot_html(settings_claude_row_test_values(array('missing' => array('x')))), 'ws_claude_test') !== false, 'none while the set-up waits');

	// The order of the body's parts.
	$last = -1;

	foreach (array('ws_claude_enabled"', 'ws_claude_app_id"', 'class="ws-claude-routine') as $needle) {
		$at = strpos($outside, $needle);
		pg_assert_true($at !== false && $at > $last, $needle . ' in its place');
		$last = $at;
	}

	// Its name, role and wake settings stay in the drawer of its agent row.
	pg_assert_false(strpos($html, 'pgset-ws-agent-') !== false, 'no link without an agent row');
	pg_assert_contains('data-bs-target="#pgset-ws-agent-3"', ws_claude_drawer_html(settings_claude_row_test_values(array('agent' => array('id' => 3)))), 'one press to its name and waking');
}

// A key that reaches more than Claude's requests: told here, switched in the permission window alone.
function test_settings_claude_row_leads_to_its_permissions()
{
	$html = ws_claude_drawer_html(settings_claude_row_test_values(array('notices' => array(array('tone' => 'info', 'text' => 'A line', 'prompt' => false, 'open' => 'pgset-ws-permission-claude')))));

	pg_assert_contains('data-bs-target="#pgset-ws-permission-claude"', $html);
	pg_assert_false(strpos($html, 'claude_key_narrow') !== false, 'no switch of its own');
}

function test_settings_claude_row_help_lines_are_short()
{
	$rows = array(
		settings_claude_row_test_html(settings_claude_row_test_values()),
		settings_claude_row_test_html(settings_claude_row_test_values(array('app' => null, 'config' => array('enabled' => false, 'app_id' => 0, 'routine_url' => '', 'token_set' => false), 'missing' => array('x')))),
		settings_claude_row_test_html(settings_claude_row_test_values(array('notices' => array(
			array('tone' => 'warning', 'text' => lang('This site is not opened over HTTPS, so the routine cannot reach it.'), 'prompt' => false),
			array('tone' => 'warning', 'text' => lang('The routine still runs the long prompt pasted before.'), 'prompt' => true),
		)))),
	);
	$seen = 0;

	foreach ($rows as $html) {
		preg_match_all('/<(?:div|span)[^>]*class="[^"]*(?:pg-field-help|ws-grow)[^"]*"[^>]*>(.*?)<\/(?:div|span)>/s', $html, $found);

		foreach ($found[1] as $text) {
			$text = trim(html_entity_decode(strip_tags($text), ENT_QUOTES, 'UTF-8'));

			if ($text === '') {
				continue;
			}

			$seen++;
			pg_assert_true(mb_strlen($text) <= 110, 'at most 110 characters: ' . $text);
		}
	}

	pg_assert_true($seen >= 6, 'the help lines were found');

	$prompt = $rows[2];
	pg_assert_contains(h(lang('Show the new prompt')), $prompt, 'an old prompt leads to the new one');
	pg_assert_same(3, substr_count($prompt, 'data-bs-target="#pgset-ws-claude-setup"'), 'the notice, How does this work? and Set up open the set-up drawer');
}

function test_settings_claude_row_fold()
{
	$html = settings_claude_row_test_html(settings_claude_row_test_values());
	list($outside, $fold) = settings_claude_row_test_split($html);

	pg_assert_contains('class="pg-gather-toggle mt-0" data-ws-claude-fold aria-expanded="false" aria-controls="ws-claude-fold">' . h(lang('Key and secret')), $fold, 'shut while an application is chosen');
	pg_assert_contains('id="ws-claude-fold" hidden', $fold, 'its body hidden');
	pg_assert_contains('data-ws-copy-field="ws-claude-key"', $fold, 'the key with Copy');
	pg_assert_contains('••••a1b2', $fold, 'the secret\'s last four');
	pg_assert_contains('name="ws_claude_key_reset" value="1"', $fold, 'Reset secret');
	pg_assert_contains('onclick="return confirm(', $fold, 'its warning in the confirm');
	pg_assert_contains('content:read', $fold, 'what it may read');
	pg_assert_false(strpos($fold, 'name="ws_claude_app_id"') !== false, 'the application select is in the grid');
	pg_assert_contains('name="ws_claude_app_id"', $outside, 'in the grid');

	// No application: the fold is open and holds Create Claude's key.
	$none = settings_claude_row_test_html(settings_claude_row_test_values(array('app' => null, 'config' => array('enabled' => true, 'app_id' => 0, 'routine_url' => '', 'token_set' => false), 'missing' => array('x'))));
	list(, $fold) = settings_claude_row_test_split($none);
	pg_assert_contains('aria-expanded="true"', $fold, 'open with no application');
	pg_assert_false(strpos($fold, 'id="ws-claude-fold" hidden') !== false, 'its body shown');
	pg_assert_contains('name="ws_claude_key_create" value="1"', $fold, 'Create Claude\'s key');

	// An application without a permission the routine needs opens it too.
	$lacking = settings_claude_row_test_values();
	$lacking['app']['scopes'] = array('workspace:read');
	pg_assert_contains('aria-expanded="true"', settings_claude_row_test_split(settings_claude_row_test_html($lacking))[1], 'open while a permission is missing');
}

function test_settings_claude_row_posted_names_unchanged()
{
	$names = function ($html) {
		preg_match_all('/name="([^"]+)"( value="([^"]*)")?/', $html, $found, PREG_SET_ORDER);
		$out = array();

		foreach ($found as $match) {
			$out[] = $match[1] . (isset($match[3]) && strpos($match[1], 'ws_claude_key_') === 0 || $match[1] === 'ws_claude_test' ? '=' . $match[3] : '');
		}

		sort($out);

		return $out;
	};

	pg_assert_same(array('ws_claude_app_id', 'ws_claude_enabled', 'ws_claude_key_reset=1', 'ws_claude_test=1'), $names(settings_claude_row_test_html(settings_claude_row_test_values())), 'with an application');

	$none = settings_claude_row_test_html(settings_claude_row_test_values(array('app' => null, 'missing' => array('x'), 'config' => array('enabled' => true, 'app_id' => 0, 'routine_url' => '', 'token_set' => false))));
	pg_assert_same(array('ws_claude_app_id', 'ws_claude_enabled', 'ws_claude_key_create=1'), $names($none), 'with none');

	// Somebody else who may open the settings: the fields read only, no key.
	$other = settings_claude_row_test_html(settings_claude_row_test_values(array('admin' => false)));
	pg_assert_false(strpos($other, 'ws_claude_key_') !== false, 'no key buttons');
	pg_assert_false(strpos($other, 'data-ws-copy-field') !== false, 'no key');
	pg_assert_contains('id="ws_claude_enabled" aria-label="' . h(lang('Claude can be asked in the channels')) . '" aria-describedby="ws_claude_enabled-help" checked disabled', $other, 'read only');
	pg_assert_false(strpos($other, 'data-ws-claude-clear') !== false, 'no bin');
}

function test_settings_claude_row_requests_drawer()
{
	$body = ws_claude_requests_drawer_html('2026.11.0-3', '<li class="pg-card-inner-row ws-claude-recent-row">r</li>');
	pg_assert_contains('<span class="font-monospace">2026.11.0-3</span>', $body, 'the version as one line');
	pg_assert_contains(h(lang('It changes with every update that changes them. A run takes a request only with the version it read at its start.')), $body, 'with its help');
	pg_assert_true(strpos($body, '2026.11.0-3') < strpos($body, 'ws-claude-recent-row'), 'then the requests');
	pg_assert_contains(h(lang('Nobody has asked Claude yet.')), ws_claude_requests_drawer_html('1', ''), 'none yet');

	$drawer = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/claude.php');
	pg_assert_contains("pg_settings_drawer('pgset-ws-claude-requests', h(lang('The latest requests'))", $drawer, 'the drawer and its title');
	pg_assert_contains('$pg_settings_modals[] = ws_settings_claude_requests_drawer($ws_viewer, $ws_dialog);', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/workspace_assistants.php'), 'the pane draws it');
}

function test_settings_claude_row_leads_to_connections()
{
	$html = settings_claude_row_test_html(settings_claude_row_test_values());
	list($outside) = settings_claude_row_test_split($html);

	pg_assert_contains('<span class="fw-semibold">' . h(lang('Routine address and token')) . '</span><span class="pg-pill pg-tone-teal">' . h(lang('Connected')) . '</span>', $outside, 'both stored: Connected');
	pg_assert_contains('href="' . h(ws_claude_connections_url()) . '">' . h(lang('Manage in Connections')) . '</a>', $outside, 'Manage in Connections');
	pg_assert_contains('/connections.php?service=claude', ws_claude_connections_url(), 'Claude\'s page');

	// No token stored: not connected, and the button connects.
	foreach (array(array('token_set' => false), array('routine_url' => '')) as $gap) {
		$config = $gap + settings_claude_row_test_values()['config'];
		$none = settings_claude_row_test_html(settings_claude_row_test_values(array('config' => $config)));
		pg_assert_contains('<span class="pg-pill pg-tone-gray">' . h(lang('Not connected')) . '</span>', $none, 'not connected');
		pg_assert_contains('>' . h(lang('Connect in Connections')) . '</a>', $none, 'Connect in Connections');
	}
}
