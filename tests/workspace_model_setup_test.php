<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Setting up a model assistant (includes/workspace/model_setup.php): the
 * names proposed for a provider, the models read out of a provider's list,
 * the key a list is read with, and the application a save makes and keeps.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/model_setup.php');

function test_workspace_model_setup_names()
{
	pg_assert_same('OpenAI (ChatGPT)', ws_model_setup_label('openai'));
	pg_assert_same('Azure OpenAI', ws_model_setup_label('azure'));

	$names = ws_model_setup_names(array('gemini', 'gemini2'));
	pg_assert_same(array('name' => 'Gemini', 'handle' => 'gemini3'), $names['gemini'], 'the next free handle');
	pg_assert_false(isset($names['custom']), 'nothing is known of an address of one\'s own');

	foreach ($names as $provider => $name) {
		pg_assert_same('', ws_agent_handle_problem($name['handle'], array(), array()), $provider . '\'s handle can be saved');
	}
}

function test_workspace_model_setup_list_names()
{
	pg_assert_same(array('a-2', 'a-10', 'org/b:free'), ws_model_list_names(array('data' => array(
		array('id' => 'a-10'), array('id' => 'org/b:free'), array('id' => 'a-2'), array('id' => 'a-2'),
		array('id' => 'text-embedding-3'), array('id' => 'gpt-4o-mini-tts'), array('id' => 'gpt-image-1'), array('id' => 'whisper-1'),
	))), 'sorted, each once, without what writes no answer');
	pg_assert_same(array('gemini-x'), ws_model_list_names(array('data' => array(array('id' => 'models/gemini-x')))));
	pg_assert_same(array('yes'), ws_model_list_names(array('data' => array(
		array('id' => 'yes', 'capabilities' => array('completion_chat' => true, 'function_calling' => true)),
		array('id' => 'no', 'capabilities' => array('completion_chat' => true, 'function_calling' => false)),
	))));
	pg_assert_same(array('local'), ws_model_list_names(array('models' => array(array('name' => 'local')))));
	pg_assert_same(array(), ws_model_list_names(array('data' => array(array('id' => "a\nb"), array('id' => array('x')), array('id' => str_repeat('a', 101)), array('id' => '<b>x y</b>'), 7))));
	pg_assert_same(array(), ws_model_list_names(null));
	pg_assert_same(array(), ws_model_list_names(array('error' => array('message' => 'no such address'))), 'an error names no model');
	pg_assert_same(WS_MODEL_LIST_MAX, count(ws_model_list_names(array('data' => array_map(function ($i) { return array('id' => 'm' . $i); }, range(1, 1500))))));
	pg_assert_same('', ws_model_list_path('azure'), 'Azure is called by a deployment\'s name');
	pg_assert_same('/models', ws_model_list_path('openai'));
	pg_assert_same('https://api.anthropic.com/v1/models?limit=1000', ws_model_endpoint('anthropic', '', ws_model_list_path('anthropic')));
}

// A stored key never goes to another provider or address than its own.
function test_workspace_model_setup_list_key()
{
	$stored = array('id' => 3, 'provider' => 'custom', 'door_url' => 'https://ai.example/v1', 'key_sealed' => 'SEALED');

	pg_assert_same('SEALED', ws_model_list_asker($stored, 'custom', 'https://ai.example/v1', '')['key_sealed']);
	pg_assert_same('', ws_model_list_asker($stored, 'custom', 'https://other.example/v1', '')['key_sealed'], 'another address');
	pg_assert_same('', ws_model_list_asker($stored, 'openai', '', '')['key_sealed'], 'another provider');
	pg_assert_same('', ws_model_list_asker(array('provider' => 'openai', 'door_url' => 'https://ai.example/v1') + $stored, 'custom', 'https://ai.example/v1', '')['key_sealed'], 'a key kept for another provider');
	pg_assert_same('typed', ws_model_list_asker($stored, 'custom', 'https://other.example/v1', ' typed ')['key_plain']);
	pg_assert_false(isset(ws_model_list_asker(null, 'openai', '', 'typed')['key_plain']), 'a connected provider takes no key on the form');
	pg_assert_same('', ws_model_list_asker(null, 'openai', 'https://evil.example', '')['door_url'], 'a fixed address stays');
}

function test_workspace_model_setup_action_is_an_administrators()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/model_setup.php');
	$from = strpos($source, 'function ws_model_list_action(');
	$to = strpos($source, "ws_model_http(\$agent, 'GET'");
	$before = substr($source, $from, $to - $from);

	foreach (array('ws_enabled()', 'validate_user()', "((int) \$viewer['role'] !== 0)", 'ws_model_base_problem(', 'session_write_close()') as $check) {
		pg_assert_contains($check, $before, $check . ' stands before the call');
	}

	pg_assert_contains("'ws_model_list'", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/panel/actions.php'));
}

/**
 * The save of an assistant in a process of its own.
 *
 * @param int    $app    the application on its row
 * @param string $scopes PHP: what the person may hand on
 * @return array|null
 */
function workspace_model_setup_save($app, $scopes)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$code = 'define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . ');'
		. 'function ws_claude_app($id) { return ((int) $id === 5) ? array("id" => 5, "status" => "revoked") : null; }'
		. 'function lang($text) { return is_array($text) ? $text["string"] : $text; }'
		. 'function pg_api_panel_require($file) {}'
		. 'function api_app_create($name, $note, $scopes, $user, $test, $who) { $GLOBALS["made"][] = array($name, $scopes, $user); return array("id" => 9, "key" => "k"); }'
		. 'require PG_FUNCTIONS_DIR . "/includes/workspace/model_setup.php"; $made = array();'
		. '$kept = ws_model_setup_app_kept(array("app_id" => ' . (int) $app . ')); $scopes = ' . $scopes . ';'
		. 'if (!$kept) { $kept = ws_model_setup_app_make(array("id" => 74), "Gemini", $scopes); }'
		. 'echo json_encode(array("app" => $kept, "made" => $made));';
	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -r ' . escapeshellarg($code) . ' 2>&1', $lines);

	return json_decode(implode("\n", $lines), true);
}

function test_workspace_model_setup_application()
{
	if (($got = workspace_model_setup_save(0, 'array("pages:write")')) === null) { return; }

	pg_assert_same(array('app' => 9, 'made' => array(array('Gemini', array('pages:write'), 74))), $got, 'made with it, with the scopes handed on');
	pg_assert_same(array('app' => 5, 'made' => array()), workspace_model_setup_save(5, 'array()'), 'kept, also while it is switched off');
	pg_assert_same(9, workspace_model_setup_save(6, 'array()')['app'], 'a deleted one is made again');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/agents_settings.php');
	pg_assert_contains("\$fields['app_id'] = (string) ws_model_setup_app_kept(\$current);", $source, 'a posted application is not read');
	pg_assert_true(strpos($source, 'if (empty($app_scopes))') < strpos($source, 'ws_model_setup_app_make('), 'refused before anything is written');
}
