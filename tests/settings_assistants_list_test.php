<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests - Site Settings > Assistants and agents, the one list
 * (includes/workspace/assistants_list.php): a row for each assistant, agent
 * and named MCP server with one state pill and one action, five rows before
 * "Show all N" with those that ask first, one "+ Add" and one "Try" an
 * assistant, and what the pane reads once however many agents there are.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistants_fold.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistants_help.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistants_list.php');

const SETTINGS_ASSISTANTS_LIST_NOW = 1800000000;

function settings_assistants_list_test_source($file)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
}

/** One function's source. */
function settings_assistants_list_test_function($file, $name)
{
	$source = settings_assistants_list_test_source($file);
	$from = strpos($source, "\nfunction " . $name . '(');
	pg_assert_true($from !== false, $name . ' is defined in ' . $file);

	return substr($source, (int) $from, (int) strpos($source, "\n}\n", (int) $from) - (int) $from);
}

function settings_assistants_list_test_agent($id, $fields = array())
{
	return ws_agent_shape($fields + array(
		'id' => $id, 'kind' => 'app', 'handle' => 'agent' . $id, 'name' => 'Agent ' . $id, 'status' => 'active',
		'door_kind' => 'poll', 'app_id' => 4, 'seen_at' => SETTINGS_ASSISTANTS_LIST_NOW - 60,
	));
}

/** A row of an agent. */
function settings_assistants_list_test_row($id, $fields = array(), $lack = '')
{
	return ws_assistants_list_agent(settings_assistants_list_test_agent($id, $fields), array(), SETTINGS_ASSISTANTS_LIST_NOW, $lack);
}

/** The card's values. */
function settings_assistants_list_test_card($rows, &$all = '', $over = array())
{
	return ws_assistants_list_card_html($rows, $over + array('admin' => true, 'add' => ws_assistants_list_add_html(true, true, true), 'people' => '', 'added' => ''), $all);
}

/** The keys of the rows drawn, in their order. */
function settings_assistants_list_test_keys($html)
{
	preg_match_all('/data-ws-assistant-row="([^"]+)"/', $html, $found);

	return $found[1];
}

function test_settings_assistants_list_claude_and_ai_states()
{
	$facts = array('enabled' => true, 'missing' => array(), 'error' => '', 'last_run' => 0);

	pg_assert_same('ready', ws_assistants_list_claude($facts, SETTINGS_ASSISTANTS_LIST_NOW)['state']['state'], 'nothing missing');

	$short = ws_assistants_list_claude(array('missing' => array('No application is chosen for Claude.')) + $facts, SETTINGS_ASSISTANTS_LIST_NOW);
	pg_assert_same(array('setup', lang('Set-up waits'), 'pg-tone-amber'), array($short['state']['state'], $short['state']['words'], $short['state']['tone']), 'a part missing: the set-up waits');
	pg_assert_same('No application is chosen for Claude.', $short['warning'], 'and what is missing is said');

	$failed = ws_assistants_list_claude(array('error' => 'The routine refused the token.') + $facts, SETTINGS_ASSISTANTS_LIST_NOW);
	pg_assert_same(array('failed', 'The routine refused the token.'), array($failed['state']['state'], $failed['warning']), 'the last error');

	$off = ws_assistants_list_claude(array('enabled' => false, 'missing' => array('Claude is switched off.')) + $facts, SETTINGS_ASSISTANTS_LIST_NOW);
	pg_assert_same(array('off', false, ''), array($off['state']['state'], $off['state']['asks'], $off['warning']), 'switched off is a choice, not a fault');

	$half = ws_assistants_list_claude(array('enabled' => false, 'missing' => array('Claude is switched off.', 'The token is missing.')) + $facts, SETTINGS_ASSISTANTS_LIST_NOW);
	pg_assert_same(array('setup', 'The token is missing.'), array($half['state']['state'], $half['warning']), 'half set up, still off: what is to be done');

	$ai = ws_assistants_list_ai(array('enabled' => false, 'missing' => array('Off.', 'No application.')) + $facts);
	pg_assert_same('off', $ai['state']['state'], 'Pinegrap AI is built in: off is off');
	pg_assert_same('setup', ws_assistants_list_ai(array('missing' => array('No application.')) + $facts)['state']['state'], 'switched on without its application');

	// Claude's last run: the hour today, the day else.
	$at = mktime(9, 30, 0, 11, 20, 2026);
	pg_assert_contains(lang(array('string' => 'last run {var:1}', 'vars' => pg_short_time_text($at, 'time'))), ws_assistants_list_claude(array('last_run' => $at) + $facts, $at + 60)['line']);
	pg_assert_contains(lang(array('string' => 'last run {var:1}', 'vars' => pg_short_time_text($at, 'date_and_time'))), ws_assistants_list_claude(array('last_run' => $at) + $facts, $at + 5 * 86400)['line']);
	pg_assert_contains(lang('no run yet'), ws_assistants_list_claude($facts, $at)['line']);
}

function test_settings_assistants_list_agent_and_server_states()
{
	$now = SETTINGS_ASSISTANTS_LIST_NOW;

	pg_assert_same('ready', settings_assistants_list_test_row(1)['state']['state']);
	pg_assert_same(array('unseen', false), array_values(array_intersect_key(settings_assistants_list_test_row(1, array('seen_at' => 0))['state'], array('state' => 1, 'asks' => 1))), 'never seen');
	$late = settings_assistants_list_test_row(1, array('seen_at' => $now - 30 * 86400));
	pg_assert_same(array('late', true), array($late['state']['state'], $late['state']['asks']), 'not seen for long');
	pg_assert_same('paused', settings_assistants_list_test_row(1, array('status' => 'paused', 'seen_at' => 0))['state']['state'], 'paused says so first');
	pg_assert_same('off', settings_assistants_list_test_row(1, array('status' => 'off'))['state']['state']);

	$lack = settings_assistants_list_test_row(1, array(), 'Missing: a key.');
	pg_assert_same(array('setup', 'Missing: a key.'), array($lack['state']['state'], $lack['warning']));

	$model = settings_assistants_list_test_agent(2, array('kind' => 'model', 'provider' => 'openai', 'model' => 'gpt-x', 'app_id' => 4));
	$yes = function () { return true; };
	$no = function () { return false; };
	pg_assert_same('', ws_assistants_list_agent_lack($model, $yes), 'a model on a connected provider lacks nothing');
	pg_assert_true(ws_assistants_list_agent_lack($model, $no) !== '', 'no key: something is missing');
	pg_assert_true(ws_assistants_list_agent_lack(array('app_id' => 0) + $model, $yes) !== '', 'no application');

	$server = array('id' => 5, 'name' => 'Docs', 'alias' => 'docs', 'url' => 'https://docs.example.com/mcp');

	foreach (array('ready' => 'ready', 'connect_again' => 'setup', 'not_connected' => 'setup', 'no_tool_on' => 'setup', 'unreachable' => 'failed', 'disabled' => 'off') as $from => $to) {
		pg_assert_same($to, ws_assistants_list_server($server, $from, 'why')['state']['state'], $from);
	}
}

function test_settings_assistants_list_each_row_has_its_own_face()
{
	$marks = 'assets/images/agent-marks/';
	$server = ws_assistants_list_server(array('id' => 5, 'name' => 'Docs', 'alias' => 'docs', 'url' => 'https://docs.example.com/mcp'), 'ready', '');

	foreach (array(
		'Pinegrap AI, its own picture, whole' => array(ws_assistants_list_ai(array('enabled' => true, 'missing' => array())), 'ai', 'assets/images/pinegrap-ai-static.svg'),
		'Claude'                              => array(ws_assistants_list_claude(array('enabled' => true, 'missing' => array()), SETTINGS_ASSISTANTS_LIST_NOW), 'mark', $marks . 'claude.svg'),
		'a model has its provider\'s mark'    => array(settings_assistants_list_test_row(1, array('kind' => 'model', 'provider' => 'gemini')), 'mark', $marks . 'gemini.svg'),
		'an unknown provider the dashed one'  => array(settings_assistants_list_test_row(1, array('kind' => 'model', 'provider' => 'nobody')), 'mark', $marks . 'other.svg'),
		'an agent without a picture the chip' => array(settings_assistants_list_test_row(1), 'mark', $marks . 'agent.svg'),
		'its own picture is cut'              => array(settings_assistants_list_test_row(1, array('avatar' => '/files/a.png')), 'picture', '/files/a.png'),
		'a server that is an agent the chip'  => array($server, 'mark', $marks . 'agent.svg'),
	) as $who => $case) {
		list($row, $class, $file) = $case;
		pg_assert_contains('ws-agent-face-' . $class . ' ', $row['face'], $who);
		pg_assert_contains($file . '" alt=""', $row['face'], $who . ': the file, silent beside the name');
		pg_assert_contains('aria-hidden="true"', $row['face'], $who);
		pg_assert_false((bool) preg_match('/pg-icon-tile|class="bi /', $row['face']), $who . ': no icon');
	}
}

function test_settings_assistants_list_drawer_heads_have_the_same_faces()
{
	foreach (array('claude' => array('mark', 'agent-marks/claude-plain.svg'), 'ai' => array('ai', 'pinegrap-ai-static.svg')) as $who => $face) {
		$html = ws_settings_assistant_own_drawer('ws-' . $who, $who, 'B', 'F', true);
		pg_assert_contains('ws-agent-face-' . $face[0] . ' ', $html, $who);
		pg_assert_contains($face[1], $html, $who . ': the plain cut at a line\'s head');
		pg_assert_false(strpos($html, 'pg-icon-tile') !== false, $who . ': no tile');
	}
}

function test_settings_assistants_list_row_has_one_pill_and_one_action()
{
	$rows = array(
		settings_assistants_list_test_row(1),
		settings_assistants_list_test_row(2, array(), 'Missing: a key.'),
		ws_assistants_list_ai(array('enabled' => true, 'missing' => array())),
		ws_assistants_list_claude(array('enabled' => true, 'missing' => array('x')), SETTINGS_ASSISTANTS_LIST_NOW),
	);

	foreach ($rows as $row) {
		foreach (array(true, false) as $admin) {
			$html = ws_assistants_list_row_html($row, $admin);
			pg_assert_same(1, substr_count($html, 'pg-pill'), $row['key'] . ': one state pill');
			pg_assert_same(1, substr_count($html, '<button'), $row['key'] . ': one action');
			pg_assert_same(0, preg_match('/type="submit"|<a /', $html), $row['key'] . ': and nothing else to press');
		}
	}

	$claude = ws_assistants_list_row_html($rows[3], true);
	pg_assert_contains('data-bs-target="#pgset-ws-claude-setup"', $claude, 'a set-up that waits is finished in its steps');
	pg_assert_contains(h(lang('Finish the set-up')), $claude);
	pg_assert_contains('data-bs-target="#pgset-ws-claude"', ws_assistants_list_row_html($rows[3], false), 'who may not finish it opens its settings');
	pg_assert_contains('id="pgset-ws-agent-row-1"', ws_assistants_list_row_html($rows[0], true), 'an agent row\'s id');
	pg_assert_false(strpos(ws_assistants_list_row_html($rows[0], true, false), ' id="') !== false, 'its copy has none');
}

function test_settings_assistants_list_finish_button_leaves_the_name_whole_on_a_phone()
{
	$row = settings_assistants_list_test_row(1);
	$row['state'] = array('state' => 'setup') + $row['state'];
	pg_assert_contains(' ws-agset-finish ws-agset-edit"', ws_assistants_list_row_html($row, true), 'the long button is marked');
	pg_assert_false(strpos(ws_assistants_list_row_html($row, false), 'ws-agset-finish') !== false, 'Edit is not');

	$css = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/css/backend.src.css');
	pg_assert_same(1, preg_match('/@media \(max-width: 575\.98px\) \{\s*\.ws-mcp-row > \.ws-agset-edit \{[^}]*\}\s*\.ws-agset-edit\.ws-agset-finish \{\s*grid-column: 1 \/ -1;\s*grid-row: auto;/', $css), 'its own line under the row');
}

function test_settings_assistants_list_five_rows_then_show_all()
{
	$rows = array();

	for ($id = 1; $id <= 5; $id++) {
		$rows[] = settings_assistants_list_test_row($id);
	}

	$html = settings_assistants_list_test_card($rows, $all);
	pg_assert_same(5, count(settings_assistants_list_test_keys($html)), 'five fit');
	pg_assert_same('', $all, 'nothing more to show');

	for ($id = 6; $id <= 12; $id++) {
		$rows[] = settings_assistants_list_test_row($id, ($id === 12) ? array('door_kind' => 'push', 'door_error' => 'refused') : array(), ($id === 10) ? 'Missing: a key.' : '');
	}

	$html = settings_assistants_list_test_card($rows, $all);
	$keys = settings_assistants_list_test_keys($html);
	pg_assert_same(5, count($keys), 'at most five');
	pg_assert_same(array('agent-12', 'agent-10'), array_slice($keys, 0, 2), 'the failed one first, then the set-up that waits');
	pg_assert_same(12, count(settings_assistants_list_test_keys($all)), 'every one in the drawer');
	pg_assert_false(strpos($all, ' id="') !== false, 'whose copies repeat no id');
	pg_assert_contains(h(lang(array('string' => 'Show all {var:1}', 'vars' => 12))), $html, 'Show all N');

	// More than five that ask: the failed one is still in sight.
	$rows = array();

	for ($id = 1; $id <= 9; $id++) {
		$rows[] = settings_assistants_list_test_row($id, ($id === 9) ? array('door_kind' => 'push', 'door_error' => 'refused') : array(), ($id < 9) ? 'Missing: a key.' : '');
	}

	pg_assert_same('agent-9', settings_assistants_list_test_keys(settings_assistants_list_test_card($rows))[0], 'before the set-ups that wait');

	$added = settings_assistants_list_test_card(array_map('settings_assistants_list_test_row', range(1, 9)), $all, array('added' => 'agent-9'));
	pg_assert_true(in_array('agent-9', settings_assistants_list_test_keys($added), true), 'the one just added is in sight');
}

function test_settings_assistants_list_one_button_that_adds()
{
	$html = settings_assistants_list_test_card(array(settings_assistants_list_test_row(1)));

	pg_assert_same(1, substr_count($html, 'data-ws-assistants-add'), 'one + Add');
	pg_assert_same(1, substr_count($html, 'bi-plus-lg'), 'one plus');
	pg_assert_same(1, substr_count($html, 'class="ws-assistants-help"'), 'one line of help');

	pg_assert_contains('data-bs-target="#pgset-ws-agent-0"', ws_assistants_list_add_html(true), 'it opens the Add window');
	pg_assert_false(strpos(ws_assistants_list_add_html(true), 'menu') !== false, 'no menu of its own');
	pg_assert_contains('data-bs-target="#pgset-ws-mcp-add" data-ws-mcp-reopen', ws_assistants_list_add_html(true, true), 'a refused server\'s drawer opens again');
	pg_assert_same('', ws_assistants_list_add_html(false), 'nothing to add, no button');

	// No other part of the pane has an add button.
	$mcp = settings_assistants_list_test_function('includes/workspace/mcp.php', 'ws_mcp_settings_card');
	$from = (int) strpos($mcp, '<div id="pgset-ws-mcp" class="pg-set-card">');
	$to = (int) strpos($mcp, 'ws_mcp_settings_script(true)');
	pg_assert_true($from > 0 && $to > $from, 'the pane\'s MCP servers row');
	pg_assert_false(strpos(substr($mcp, $from, $to - $from), 'bi-plus-lg') !== false, 'the MCP servers row adds nothing');

	foreach (array('includes/workspace/voice.php' => 'ws_voice_row_html', 'includes/workspace/canvas_templates_card.php' => 'ws_canvas_templates_settings_card') as $file => $name) {
		pg_assert_false(strpos(settings_assistants_list_test_function($file, $name), 'bi-plus-lg') !== false, $name . ' adds nothing');
	}
}

function test_settings_assistants_list_who_is_in_it()
{
	$rows = settings_assistants_list_test_function('includes/workspace/assistants_list.php', 'ws_assistants_list_rows');

	pg_assert_true((bool) preg_match('/if \(function_exists\(\'ws_ai_schema_ready\'\) && ws_ai_schema_ready\(\)\) \{\s*\$rows\[\] = ws_assistants_list_ai\(/', $rows), 'Pinegrap AI is always a row');
	pg_assert_contains('ws_assistants_list_claude_added(ws_claude_config())', $rows, 'Claude once it is added');
	pg_assert_contains("(string) \$agent['kind'] !== 'claude'", $rows, 'and never twice');

	$none = array('enabled' => false, 'app_id' => 0, 'routine_url' => '', 'token_set' => false);
	pg_assert_false(ws_assistants_list_claude_added($none), 'nothing of it set up');

	foreach (array('enabled' => true, 'app_id' => 4, 'routine_url' => 'https://x', 'token_set' => true) as $key => $value) {
		pg_assert_true(ws_assistants_list_claude_added(array($key => $value) + $none), $key . ' is enough');
	}

	// No folded row is named after one of them.
	foreach (array('ws-claude', 'ws-ai') as $key) {
		pg_assert_false(in_array($key, ws_assistants_fold_order(), true), $key . ' is no folded row');
	}

	pg_assert_same(lang('Assistants and agents'), ws_assistants_fold_face('ws-agents')['name'], 'the one list\'s name');
}

function test_settings_assistants_list_fold_line_and_pill()
{
	$ready = settings_assistants_list_test_row(1);
	$setup = settings_assistants_list_test_row(2, array(), 'Missing: a key.');
	$failed = settings_assistants_list_test_row(3, array('door_kind' => 'push', 'door_error' => 'refused'));
	$unseen = settings_assistants_list_test_row(4, array('seen_at' => 0));

	$fold = ws_assistants_list_fold(array($ready));
	pg_assert_same(array(lang('1 assistant or agent'), array(lang('Ready'), 'pg-tone-teal'), false), array_values($fold));

	$fold = ws_assistants_list_fold(array($ready, $setup, $failed, $unseen), 2);
	pg_assert_same(lang('Failed'), $fold['pill'][0], 'a failed one goes first');
	pg_assert_true($fold['attention']);
	pg_assert_contains(lang(array('string' => '{var:1} not seen yet', 'vars' => 1)), $fold['line']);

	pg_assert_same(lang('Set-up waits'), ws_assistants_list_fold(array($ready, $setup), 2)['pill'][0]);
	pg_assert_same(array(array(lang(array('string' => '{var:1} waiting', 'vars' => 2)), 'pg-tone-amber'), false), array_slice(array_values(ws_assistants_list_fold(array($ready), 2)), 1), 'a waiting request is no fault of the settings');
}

function test_settings_assistants_list_one_try_in_the_foot()
{
	$foots = array(
		'Claude'      => ws_claude_drawer_foot_html(array('admin' => true, 'form' => 'f', 'missing' => array(), 'last' => 'x')),
		'Pinegrap AI' => ws_ai_drawer_foot_html(array('admin' => true, 'form' => 'f', 'config' => array('license_set' => true), 'last' => 'x')),
		'a model'     => ws_agents_settings_buttons(settings_assistants_list_test_agent(1, array('kind' => 'model')), true, 'f'),
		'an agent'    => ws_agents_settings_buttons(settings_assistants_list_test_agent(1), true, 'f'),
	);

	foreach ($foots as $who => $foot) {
		pg_assert_same(1, preg_match_all('~(?:</i>|>)' . preg_quote(h(lang('Try')), '~') . '<~', $foot), $who . ': one Try in its foot');
	}

	pg_assert_contains('name="ws_claude_test" value="1" form="f"', $foots['Claude'], 'the same named button');
	pg_assert_contains('name="ws_ai_test" value="1" form="f"', $foots['Pinegrap AI']);
}

function test_settings_assistants_list_reads_once_for_all()
{
	$pane = settings_assistants_list_test_source('includes/settings/workspace_assistants.php');
	$loop = strpos($pane, 'foreach ($ws_agents as $ws_agent)');

	foreach (array('ws_agent_request_counts($ws_agents', 'ws_model_test_months($ws_agents)', 'ws_agents_not_asked_only()', 'ws_agent_door_asks_ahead($ws_agents', 'ws_mcp_accounts_ahead();') as $read) {
		$at = strpos($pane, $read);
		pg_assert_true($at !== false && $at < $loop, $read . ' before the drawers, for all of them');
	}

	pg_assert_contains('ws_mcp_app_ahead($server)', settings_assistants_list_test_function('includes/workspace/mcp.php', 'ws_mcp_settings_form'), 'the servers\' applications in one query');
	pg_assert_contains("ws_row_ahead('door_ask'", settings_assistants_list_test_function('includes/workspace/agent_door_ask.php', 'ws_agent_door_ask_words'), 'the agents\' door requests in one query');
}

// The drawers are drawn outside the settings form: a field without the form's
// id would be neither saved nor seen as a change.
function test_settings_assistants_list_drawer_fields_belong_to_the_form()
{
	$claude = ws_claude_drawer_html(array(
		'form' => 'the-form', 'admin' => true, 'missing' => array(), 'notices' => array(), 'last' => '', 'fresh' => false,
		'config' => array('enabled' => true, 'app_id' => 4, 'routine_url' => '', 'token_set' => false),
		'apps' => array(array('id' => 4, 'name' => 'Claude', 'status' => 'active')),
		'app' => array('name' => 'Claude', 'api_key' => 'pk_1', 'api_secret_hint' => 'a1b2', 'kind' => 'server', 'scopes' => array('workspace:read')),
		'scopes' => array('workspace:read'),
	));

	$ai = ws_ai_drawer_html(array(
		'form' => 'the-form', 'admin' => true, 'missing' => array(), 'notices' => array(), 'last' => '', 'tokens' => '',
		'config' => array('enabled' => true, 'app_id' => 7, 'model' => '', 'license_set' => true),
		'apps' => array(array('id' => 7, 'name' => 'Pinegrap AI', 'status' => 'active')),
		'app' => array('id' => 7, 'name' => 'Pinegrap AI', 'status' => 'active', 'scopes' => array('workspace:read')),
		'scopes' => array('workspace:read'), 'license' => array('label' => 'Valid', 'tone' => 'pg-tone-teal'),
	));

	foreach (array('Claude' => $claude, 'Pinegrap AI' => $ai) as $who => $html) {
		$fields = 0;

		preg_match_all('/<(?:input|select|textarea)\b[^>]*\bname="[^>]*>/', $html, $found);

		foreach ($found[0] as $field) {
			$fields++;
			pg_assert_same(1, substr_count($field, ' form="the-form"'), $who . ': ' . $field);
		}

		pg_assert_same(2, $fields, $who . ': the switch and the application');
	}
}

function test_settings_assistants_list_loads_its_faces_itself()
{
	// Design examples loads the list without the Workspace's bootstrap, so
	// the file is loaded alone, in a process of its own.
	$code = 'define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . ');'
		. ' require PG_FUNCTIONS_DIR . "/includes/workspace/assistants_list.php";'
		. ' echo implode(",", array_map("intval", array_map("function_exists", array("ws_agent_face_html", "ws_agent_card_avatar", "pg_agent_mark_file"))));';

	pg_assert_same('1,1,1', trim((string) shell_exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code))), 'the faces come with the list');
}
