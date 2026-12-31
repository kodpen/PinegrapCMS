<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Makes one call of POST /workspace/agent-door (ws_api_agent_door_set())
 * against stand-ins for the database, the API's answers and the network:
 * pg_curl_run() notes what it is sent and gives the answer of the input. A
 * process of its own, because the test runner has the real functions.
 * Usage: php agent_door_set_run.php < json: params, tests (the stored
 * results of the security test, JSON; missing: none), app (fields over the
 * application's key and secret), guide (reads the guide instead), ask (the
 * row of a request for a routine's door), press (a button of its card; raced:
 * the row moved meanwhile, unread: the channel is closed to them, person),
 * save (a person's save of the agent's form: fields over the row, sealed the
 * token written with it), answer (pg_curl_run()'s fields),
 * agent (fields over the default row), dry_run, hits (changes made this
 * hour), knock (a request id: knocks the agent's door instead), moved (the row read again after the trial, null for a gone agent)
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('PG_API_ENTRY', true);
define('PG_INIT_LOADED', true);
define('ENCRYPTION_KEY', 'test');

$pg_ds_input = json_decode((string) stream_get_contents(STDIN), true);
$pg_ds_out = array('sql' => array(), 'lines' => array(), 'log' => array(), 'sent' => array(), 'counted' => 0, 'asked' => array(), 'headers' => array());
$pg_ds_agent = (array) ($pg_ds_input['agent'] ?? array()) + array('id' => 7, 'kind' => 'app', 'status' => 'active', 'handle' => 'helper', 'app_id' => 13,
	'door_kind' => 'poll', 'door_url' => '', 'door_secret_sealed' => '', 'door_last_knock' => 0, 'door_failures' => 0, 'door_error' => '');

function pg_ds_end($status, $body)
{
	global $pg_ds_out;

	echo json_encode(array('status' => $status, 'body' => $body) + $pg_ds_out);
	exit;
}

function lang($text)
{
	if (!is_array($text)) {
		return $text;
	}

	foreach (array_values((array) $text['vars']) as $index => $value) {
		$text['string'] = str_replace('{var:' . ($index + 1) . '}', (string) $value, $text['string']);
	}

	return $text['string'];
}

function e($value)
{
	return addslashes((string) $value);
}

function db($sql)
{
	$GLOBALS['pg_ds_out']['sql'][] = $sql;

	return true;
}

function db_values($sql)
{
	return array(4, 9);
}

function encrypt_string_with_iv($plain)
{
	return array('sealed' . strlen($plain), 'iv');
}

function api_fail($status, $code, $message, $field = null, $errors = null, $id = null, $more = array())
{
	pg_ds_end($status, array('code' => $code, 'message' => $message, 'field' => $field) + $more);
}

function api_fail_validation($message, $field = null)
{
	api_fail(422, 'validation_failed', $message, $field);
}

function api_ok($data)
{
	pg_ds_end(200, $data);
}

function api_extra_headers($name, $value)
{
	$GLOBALS['pg_ds_out']['headers'][$name] = $value;
}

function api_dry_run_requested()
{
	return !empty($GLOBALS['pg_ds_input']['dry_run']);
}

function api_dry_run_stop($would, $resource, $detail = array())
{
	if (api_dry_run_requested()) {
		pg_ds_end(200, array('dry_run' => true, 'would' => $would, 'detail' => $detail));
	}
}

function ws_api_agent_caller()
{
	return $GLOBALS['pg_ds_agent'];
}

function ws_api_agent_caller_row()
{
	global $pg_ds_input, $pg_ds_agent;

	if (!array_key_exists('moved', $pg_ds_input)) {
		return $pg_ds_agent;
	}

	return is_array($pg_ds_input['moved']) ? $pg_ds_input['moved'] + $pg_ds_agent : null;
}

function ws_api_log($what)
{
	$GLOBALS['pg_ds_out']['log'][] = $what;
}

function ws_claude_api_base()
{
	return 'https://shop.example/pinegrap/integration.php';
}

function ws_claude_url_valid($url)
{
	return strpos((string) $url, 'https://api.anthropic.com/v1/claude_code/routines/') === 0;
}

function ws_channel($id)
{
	return array('id' => $id, 'kind' => 'public', 'archived_at' => ($id === 9) ? 5 : 0);
}

function ws_message_system($channel_id, $line)
{
	$GLOBALS['pg_ds_out']['lines'][] = array($channel_id, $line);
}

function ws_model_hold_seconds($failures)
{
	return 60;
}

function waf_rate_hits($subject, $scope, $window)
{
	return (int) ($GLOBALS['pg_ds_input']['hits'] ?? 0);
}

function waf_rate_exceeded($subject, $scope, $limit, $window)
{
	$GLOBALS['pg_ds_out']['counted']++;

	return (waf_rate_hits($subject, $scope, $window) + 1) > $limit;
}

function pg_curl_run($method, $url, $options)
{
	global $pg_ds_input, $pg_ds_out;

	$pg_ds_out['sent'][] = array('method' => $method, 'url' => $url, 'options' => $options);

	return (array) ($pg_ds_input['answer'] ?? array()) + array('status' => 204, 'errno' => 0, 'error' => '', 'body' => '');
}

// The security test's stored row and the application it was made for.
function pg_config_text($name)
{
	return ($name === 'ws_model_tests') ? (string) ($GLOBALS['pg_ds_input']['tests'] ?? '') : (string) ($GLOBALS['pg_ds_input']['ask'] ?? '');
}

function &pg_config_texts_kept()
{
	static $kept = array();

	return $kept;
}

// The one row of a request for a door (agent_door_ask.php).
function pg_config_text_claim($name, $expected, $value)
{
	if (($name !== 'ws_agent_door_ask_7') || ((string) ($GLOBALS['pg_ds_input']['ask'] ?? '') !== (string) $expected) || !empty($GLOBALS['pg_ds_input']['raced'])) {
		return false;
	}

	$GLOBALS['pg_ds_input']['ask'] = $value;
	$GLOBALS['pg_ds_out']['row'] = $value;

	return true;
}

function pg_short_time_text($time)
{
	return 'at ' . (int) $time;
}

function api_time($unix)
{
	return gmdate('c', (int) $unix);
}

function validate_user()
{
	return (array) ($GLOBALS['pg_ds_input']['person'] ?? array()) + array('id' => 74, 'role' => 0, 'member' => true, 'guest_id' => 0);
}

function ws_viewer($user)
{
	return $user;
}

function ws_enabled()
{
	return true;
}

/** No standing permission is kept here: assistant_standing_leave_test.php asks about them. */
function pg_schema_has($table, $column = '')
{
	return $table !== 'ws_standing_leaves';
}

function ws_can_read_channel($viewer, $channel)
{
	return empty($GLOBALS['pg_ds_input']['unread']);
}

function ws_person_name($id)
{
	return 'Zehra';
}

function log_activity($what, $user = '')
{
	$GLOBALS['pg_ds_out']['log'][] = $what;
}

function ws_action_ok($data = array())
{
	return array('status' => 'success', 'data' => $data);
}

function ws_action_error($message, $field = '')
{
	return array('status' => 'error', 'message' => $message);
}

function db_item($sql)
{
	$GLOBALS['pg_ds_out']['asked'][] = $sql;

	if (strpos($sql, 'SELECT * FROM ws_agents') === 0) {
		return $GLOBALS['pg_ds_agent'];
	}

	return ((array) ($GLOBALS['pg_ds_input']['app'] ?? array())) + array('api_key' => 'key', 'api_secret_hash' => 'hash');
}

/** The assistant of these runs is an application: it has no hold of a model. */
function ws_model_hold_clears($current, $values, $key_sealed)
{
	return false;
}

define('WS_MODEL_HOLD_MAX', 3600);
define('WS_CLAUDE_BETA', 'beta');

require(PG_FUNCTIONS_DIR . '/includes/workspace/agents.php');
require(PG_FUNCTIONS_DIR . '/includes/workspace/agent_queue.php');
require(PG_FUNCTIONS_DIR . '/includes/workspace/api_agent_door.php');

if (isset($pg_ds_input['knock'])) {
	pg_ds_end(200, ws_agent_knock($pg_ds_agent, $pg_ds_input['knock']));
}

// A press on the card (ws_agent_door_ask_action()).
if (isset($pg_ds_input['press'])) {
	require(PG_FUNCTIONS_DIR . '/includes/workspace/agent_door_ask.php');
	pg_ds_end(200, ws_agent_door_ask_action($pg_ds_input['press'], $pg_ds_input['params']));
}

// A person's save in Site Settings (ws_agents_settings_write()).
if (isset($pg_ds_input['save'])) {
	require(PG_FUNCTIONS_DIR . '/includes/workspace/agents_settings.php');
	$current = ws_agent_shape($pg_ds_agent + array('name' => 'Helper'));
	ws_agents_settings_write(validate_user(), array('values' => (array) $pg_ds_input['save'] + $current, 'current' => $current, 'key' => null, 'door' => $pg_ds_input['sealed'] ?? null, 'token_limit' => null));
	pg_ds_end(200, array());
}

if (!empty($pg_ds_input['guide'])) {
	ws_api_agent_door(array());
}

ws_api_agent_door_set($pg_ds_input['params']);
pg_ds_end(0, 'no answer');
