<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The assistants an @ list names that are not set up: where they are
 * offered, what each lacks, what an administrator's answer has and anybody
 * else's has not, and which row a typed word brings
 * (includes/workspace/assistant_setup.php, assets/js/pg_assistant_setup.js).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_setup.php');

// A channel closed to the assistant on purpose names none; one nobody
// decided for does, as the card sends nothing.
function test_assistant_setup_channel_verdict()
{
	pg_assert_true(ws_setup_channel_verdict(array('kind' => 'public', 'ai_access' => 0), 'ai_access'), 'nobody decided');
	pg_assert_true(ws_setup_channel_verdict(array('kind' => 'private', 'ai_access' => 1), 'ai_access'), 'open');
	pg_assert_false(ws_setup_channel_verdict(array('kind' => 'public', 'ai_access' => 2), 'ai_access'), 'closed on purpose');
	pg_assert_true(ws_setup_channel_verdict(array('kind' => 'public', 'ai_access' => 2, 'claude_access' => 1), 'claude_access'), 'each its own switch');
	pg_assert_false(ws_setup_channel_verdict(null, 'ai_access'), 'a channel that cannot be read');

	foreach (array('guest', 'direct', 'assistant') as $kind) {
		pg_assert_false(ws_setup_channel_verdict(array('kind' => $kind, 'ai_access' => 1), 'ai_access'), $kind);
	}
}

function test_assistant_setup_says_what_is_missing()
{
	$app = array('status' => 'active', 'scopes' => array('a', 'b'));

	pg_assert_same(array('key', 'model', 'test'), ws_setup_provider_parts(array('base' => 'x', 'key' => true), false));
	pg_assert_same(array('model', 'test'), ws_setup_provider_parts(array('base' => 'x', 'key' => true), true), 'connected already');
	pg_assert_same(array('address', 'model', 'test'), ws_setup_provider_parts(array('base' => '', 'key' => false), false));

	pg_assert_same(array('app'), ws_setup_house_parts(null, true, array('a')));
	pg_assert_same(array('app_off'), ws_setup_house_parts(array('status' => 'disabled') + $app, true, array('a')));
	pg_assert_same(array('app_off'), ws_setup_house_parts($app, false, array('a')), 'its owner is gone');
	pg_assert_same(array('permissions'), ws_setup_house_parts($app, true, array('a', 'c')));
	pg_assert_same(array(), ws_setup_house_parts($app, true, array('a')));
	pg_assert_same(array('app', 'routine', 'token'), ws_setup_house_parts(null, true, array(), array('address' => false, 'token' => false)));
	pg_assert_same('the key, the model', ws_setup_missing_words(array('model', 'key')), 'in the card\'s order');
}

// The server decides who is told where it is set up, and no answer carries a
// key or a part of one.
function test_assistant_setup_answers_an_administrator_and_a_member()
{
	$got = pg_test_php_run(<<<'PHP'
function lang($text) { return is_array($text) ? str_replace(array('{var:1}', '{var:2}'), $text['vars'], $text['string']) : $text; }
function ws_user_may_use_assistants($id) { return $id !== 9; }
function ws_agent_face($agent) { return array('avatar' => '/' . (string) ($agent['kind'] ?? '') . (string) ($agent['provider'] ?? ''), 'avatar_kind' => 'mark'); }
function ws_claude_schema_ready() { return true; }
function ws_ai_schema_ready() { return true; }
function ws_agents_ready() { return true; }
function ws_claude_config() { return array('routine_url' => '', 'token_set' => false, 'app_id' => 0); }
function ws_claude_app() { return null; }
function ws_ai_app() { return null; }
function ws_claude_required_scopes() { return array('a'); }
function ws_ai_required_scopes() { return array('a'); }
function ws_claude_url_valid($url) { return false; }
function pg_ai_connection_ready($id) { return false; }
function ws_channel($id) { return $id === 5 ? array('kind' => 'public', 'ai_access' => 2, 'claude_access' => 0) : null; }
function ws_can_read_channel($viewer, $channel) { return true; }
function ws_channel_is_thread($channel) { return false; }
function pg_settings_link($pane, $card) { return $pane . '#' . $card; }
function ws_model_providers() { return array('one' => array('base' => 'x', 'key' => true, 'names' => array('First', 'Uno')), 'two' => array('base' => 'x', 'key' => true, 'names' => array('Second'))); }
function ws_model_provider_name($id) { return strtoupper($id); }
function ws_model_provider_named($name) { return array('note' => $name === 'Uno' ? 'A note' : ''); }
function ws_model_agent_missing($agent) { return 'it is paused'; }
function ws_model_agent_lack($agent) { return $agent['lack']; }
function ws_model_agents_read($agents) { return array('keys' => array(), 'apps' => array()); }
function ws_model_agents() { return array(
	array('id' => 3, 'app_id' => 7, 'provider' => 'two', 'name' => 'Helper', 'handle' => 'helper', 'api_key' => 'secret-value', 'lack' => 'key'),
	array('id' => 4, 'app_id' => 8, 'provider' => 'two', 'name' => 'Rest', 'handle' => 'rest', 'api_key' => 'secret-value', 'lack' => 'paused')); }
define('PG_FUNCTIONS_DIR', $pg_dir);
require($pg_dir . '/includes/workspace/assistant_setup.php');
$keys = function ($data) { return array_column($data['items'], 'key'); };
$admin = ws_setup_payload(array('id' => 1, 'role' => 0));
$member = ws_setup_payload(array('id' => 2, 'role' => 3));
echo json_encode(array(
	'admin' => array_column($admin['items'], 'href', 'key'),
	'member' => $keys($member),
	'member_links' => count(array_filter($member['items'], function ($item) { return isset($item['href']) || isset($item['card']); })),
	'secret' => strpos(json_encode($admin), 'secret-value') !== false,
	'note' => $admin['items'][3]['notes'],
	'closed' => $keys(ws_setup_payload(array('id' => 1, 'role' => 0), 5)),
	'unreadable' => $keys(ws_setup_payload(array('id' => 1, 'role' => 0), 6)),
	'barred' => $keys(ws_setup_payload(array('id' => 9, 'role' => 3))),
	'sentence' => ws_setup_sentence(array('name' => 'Helper', 'lack' => 'key')),
	'paused' => ws_setup_sentence(array('name' => 'Rest', 'lack' => 'paused')),
	'fine' => ws_setup_sentence(array('name' => 'Rest', 'lack' => '')),
));
PHP
	);

	pg_assert_same(array(
		'claude'       => 'workspace_assistants#pgset-ws-claude',
		'ai'           => 'workspace_assistants#pgset-ws-ai',
		'agent-3'      => 'workspace_assistants#pgset-ws-agent-3',
		'provider-one' => 'workspace_assistants#pgset-ws-agent-0-one',
	), $got['admin'], 'a paused assistant and its provider are left out');
	pg_assert_same(array('claude', 'ai', 'agent-3', 'provider-one'), $got['member']);
	pg_assert_same(0, $got['member_links'], 'nobody else gets an address');
	pg_assert_false($got['secret'], 'no key');
	pg_assert_same(array('Uno' => 'A note'), $got['note']);
	pg_assert_same(array('claude'), $got['closed'], 'closed to Pinegrap AI: no model either');
	pg_assert_same(array(), $got['unreadable']);
	pg_assert_same(array(), $got['barred'], 'who may not use assistants');
	pg_assert_same('Helper is not set up on this site. Missing: the key. An administrator can set this up.', $got['sentence']);
	pg_assert_same('Rest cannot answer yet: it is paused', $got['paused']);
	pg_assert_same('', $got['fine']);
}

// Which row a typed word brings, run by Node on the script itself.
function test_assistant_setup_matches_the_typed_word()
{
	$version = array();
	$status = 1;

	if (function_exists('exec')) {
		@exec('node --version 2>&1', $version, $status);
	}

	$file = ($status === 0) ? @tempnam(sys_get_temp_dir(), 'pgsetup') : false;

	if ($file === false) {
		return;
	}

	file_put_contents($file, 'var window = {addEventListener: function () {}}; var document = {addEventListener: function () {}};' . "\n"
		. file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_setup.js') . <<<'JS'
var data = {items: [
	{key: "claude", names: ["Claude"], name: "Claude"},
	{key: "ai", names: ["Pinegrap AI", "AI"], name: "Pinegrap AI"},
	{key: "agent-3", names: ["Helper", "helper"], name: "Helper", token: "<@app:7>"},
	{key: "provider-x", names: ["ChatGPT", "OpenAI"], name: "", notes: {OpenAI: "n"}}
]};
var labels = function (typed, present) { return window.pgAssistantSetup.match(data, typed, present).map(function (row) { return row.label + (row.note ? "*" : ""); }); };
console.log(JSON.stringify([labels(""), labels("c"), labels("ch"), labels("cha"), labels("CHAT-GPT"), labels("opena\u0131"), labels("he"), labels("he", ["<@app:7>"]), labels("xyz"), labels("a"), labels("."), labels("cha", ["claude"])]));
JS
	);
	$lines = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $lines, $status);
	@unlink($file);

	pg_assert_same(0, $status, implode("\n", array_slice($lines, 0, 5)));
	pg_assert_same(array(
		array('Claude', 'Pinegrap AI'), array('Claude'), array(), array('ChatGPT'), array('ChatGPT'), array('OpenAI*'),
		array(), array('Helper'), array(), array('Pinegrap AI'), array(), array('Claude', 'ChatGPT'),
	), json_decode((string) end($lines), true));
}

// An agent's drawer is opened by its address, the provider after its number
// chosen; every @ field that borrows the picker borrows these rows.
function test_assistant_setup_is_wired()
{
	$dialog = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');
	$workspace = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');

	pg_assert_contains('if (jumpDrawer(section)) {', $dialog);
	pg_assert_contains('/^(pgset-ws-agent-\d+)(?:-([a-z]+))?$/', $dialog);
	pg_assert_contains('entry[1] = valueOf(entry[0]);', $dialog, 'the chosen provider is not taken for a password manager\'s fill');
	pg_assert_same(2, substr_count($workspace, "'openPicker', 'withSetup', 'showSetup', 'drawPicker'"), 'the text box and the formatted box');
	pg_assert_contains('pgAssistantSetup.attach(', pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_talk.js'), 'the talk');

	foreach (array_keys(ws_model_providers()) as $id) {
		pg_assert_same(1, preg_match('/^[a-z]+$/', $id), $id . ' fits the address');
	}
}
