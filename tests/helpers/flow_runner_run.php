<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the Workspace's flow runner (includes/workspace/flow_runs.php, its
 * loops and its message ceiling) over an in-memory database, in a process of
 * its own: runs are started, their boxes carried out and what they wrote is
 * read back. Not a test file: a test requires it.
 *
 * The files are read into a namespace of their own, so that the stand-ins for
 * the database and for what the boxes reach take the place of the real
 * functions, mysqli_affected_rows() included. What a post, an approval or a
 * mention writes is one row of ws_messages with the tag ws_message_send()
 * gives it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/php_run.php');

/**
 * @param string $steps PHP that fills $out. $flow($id, $nodes, $edges) keeps a
 *                      flow, $start($flow_id) starts a run of it and answers
 *                      its id, $go($run_id) carries it out, $wrote($count,
 *                      $flow_id, $ago) writes messages of a flow, $messages()
 *                      counts all, $clock is the moment, $boxes($run_id) reads "node@pass status:
 *                      sentence", $status($run_id) the run's state.
 * @return array|null $out, null without SQLite
 */
function pg_test_flow_runner_run($steps)
{
	if (!extension_loaded('pdo_sqlite')) {
		return null;
	}

	// The namespace has to be the first statement of what is run.
	return pg_test_php_run('eval(' . var_export('namespace flow_runner_test;' . "\n" . <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
$driver = class_exists('Pdo\\Sqlite') ? 'Pdo\\Sqlite' : 'PDO';
$add_function = ($driver === 'PDO') ? 'sqliteCreateFunction' : 'createFunction';
$pdo = new $driver('sqlite::memory:');
$pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
$pdo->$add_function('FIELD', function () { $list = func_get_args(); $value = array_shift($list); $at = array_search($value, $list); return ($at === false) ? 0 : $at + 1; });
$pdo->exec("CREATE TABLE ws_messages (id INTEGER PRIMARY KEY AUTOINCREMENT, sender_kind, sender_id INTEGER, created_at INTEGER, body, asked_place DEFAULT '', file_group INTEGER DEFAULT 0)");
$pdo->exec("CREATE TABLE ws_flows (id INTEGER PRIMARY KEY, owner_id INTEGER, name, status DEFAULT 'live')");
$pdo->exec("CREATE TABLE ws_flow_runs (id INTEGER PRIMARY KEY AUTOINCREMENT, flow_id INTEGER, version_id INTEGER, status, started_by INTEGER, actor_id INTEGER, context, depth INTEGER DEFAULT 0, boxes_run INTEGER DEFAULT 0, started_at INTEGER DEFAULT 0, updated_at INTEGER DEFAULT 0, finished_at INTEGER DEFAULT 0)");
$pdo->exec("CREATE TABLE ws_flow_run_steps (id INTEGER PRIMARY KEY AUTOINCREMENT, run_id INTEGER, node_id, pass INTEGER DEFAULT 0, status DEFAULT 'ready', outcome DEFAULT '', attempt INTEGER DEFAULT 0, ready_at INTEGER DEFAULT 0, claimed_at INTEGER DEFAULT 0, wait_event DEFAULT '', wait_key DEFAULT '', wake_at INTEGER DEFAULT 0, effect DEFAULT '', result, finished_at INTEGER DEFAULT 0, UNIQUE (run_id, node_id, pass))");

class db { public static $con = null; }
$clock = 1790000000;
$changed = 0;
$graphs = array();
$told = array();
$approvals = array();
$fails = array();

// The moment stands still unless a test moves $clock; no budget of time ends.
function time() { global $clock; return $clock; }
// A part of the module counts as loaded when it was read into this namespace.
function function_exists($name) { return \function_exists(__NAMESPACE__ . '\\' . $name); }
function microtime($float = false) { return 0.0; }
function db($sql) { global $pdo, $changed; $changed = $pdo->exec(str_replace('INSERT IGNORE', 'INSERT OR IGNORE', $sql)); return true; }
function db_items($sql) { global $pdo; return $pdo->query($sql)->fetchAll(\PDO::FETCH_ASSOC); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_value($sql) { global $pdo; return $pdo->query((strpos($sql, 'UNION ALL') !== false) ? preg_replace('/\((SELECT .*?) LIMIT 1\)/s', '$1', $sql) : $sql)->fetchColumn(); }
function db_values($sql) { return array_map('current', db_items($sql)); }
function mysqli_affected_rows($con) { global $changed; return $changed; }
function e($text) { return str_replace("'", "''", (string) $text); }
function lang($text) { if (!is_array($text)) { return $text; } foreach ((array) ($text['vars'] ?? array()) as $at => $value) { $text['string'] = str_replace('{var:' . ($at + 1) . '}', (string) $value, $text['string']); } foreach ((array) ($text['suffix'] ?? array()) as $at => $ending) { $text['string'] = str_replace('{suffix:' . ($at + 1) . '}', (string) $ending, $text['string']); } return $text['string']; }
function pg_format_number($number, $places = 2) { return number_format($number, $places, ',', '.'); }
function pg_short_time_text($time) { return 'T'; }
function pg_schema_has($table, $name = null) { return true; }
function log_activity() {}
function ws_file_group_counted_sql() { return ''; }
function ws_events_awaited($anew = false) { return array(); }
function ws_event_depth($depth = null) { return 1; }
function ws_enabled() { return true; }
function ws_flows_ready() { return true; }
function ws_flow($id) { return db_item("SELECT * FROM ws_flows WHERE id = '" . (int) $id . "'"); }
function ws_flow_run_graph($run, $fresh = false) { global $graphs; return $graphs[(int) $run['version_id']]; }
function ws_flow_run_tell_owner($run, $state) { global $told; $failed = ($state === 'failed') ? ws_flow_run_failure($run, ws_flow($run['flow_id'])) : null; $told[] = (int) $run['id'] . ' ' . $state . ($failed ? ' at ' . $failed['box'] . ': ' . $failed['text'] : ''); }
function ws_flow_run_announce_end() {}
function ws_flow_run_announce_waiting() {}
function ws_flow_anchor_run_ended() {}
function pg_user_id_is_keeper() { return false; }
function ws_request_carry($step) { return $step(); }
function ws_change_viewer_for_id($id) { return array('id' => (int) $id); }
function ws_flow_builder($owner) { return true; }
function ws_flow_builder_kind($owner) { return 'staff'; }
function ws_flow_member_box_refusal($kind, $node) { return ''; }
function ws_flow_owner_disabled($id) { return false; }
function ws_flow_workspace_box_refusal($on, $node) { return ''; }
function ws_person_name($id) { return 'Person ' . $id; }
function ws_flow_run_access($viewer, $flow, $run) { return 'edit'; }
function ws_flow_share_manager($viewer, $flow) { return true; }
function ws_flow_hours_hold() { return false; }
function ws_flow_hours_key_until($key) { return 0; }
function ws_flow_again_key_until($key) { return 0; }
function ws_step_row_wait_table($key) { return 0; }
function ws_step_url_refusal() { return ''; }
function ws_step_starter_refusal() { return ''; }
function ws_step_approvers_gone() { return array(); }
function ws_step_approvers_left($rule, $approvers, $gone) { return $approvers; }
function ws_step_fill_action($kind, $action, $values) { return $action; }
function ws_step_run_values() { return array(); }
function ws_step_run_anchor() { return null; }
function ws_step_trigger_context() { return array(); }
function ws_step_idempotency_key() { return 'k'; }
function ws_step_open_unassigned() { return false; }
function ws_step_row_kinds() { return array(); }
function ws_flow_starts_on_join($graph) { return false; }
function ws_flow_failure_data() { return array(); }
function ws_step_check($owner, $kind, $config) { return array('ok' => true, 'error' => '', 'action' => array('type' => $kind) + (array) $config); }
function ws_flow_run_by_agent() { return false; }
function ws_step_person_check($check) { return $check; }
function ws_approval($id) { global $approvals; return $approvals[(int) $id] ?? null; }
function ws_scheduled_do($owner, $row, $action, $context = array()) {
	global $pdo, $approvals, $fails;
	$name = (string) ($action['body'] ?? '');
	if (($action['type'] ?? '') === 'notify') { return array('ok' => true, 'text' => 'told', 'message_id' => 0); }
	if (isset($fails[$name]) && ($fails[$name]-- > 0)) { return array('ok' => false, 'text' => 'The channel is gone.', 'message_id' => 0); }
	db("INSERT INTO ws_messages (sender_kind, sender_id, created_at, body, asked_place) VALUES ('user', '" . (int) $owner['id'] . "', '" . time() . "', '" . e($name) . "', '" . ws_message_unattended_tag(array('unattended' => true), 0) . "')");
	$done = array('ok' => true, 'text' => 'written', 'message_id' => (int) $pdo->lastInsertId());
	if ($action['type'] === 'approval') { $done['approval_id'] = $done['message_id']; $approvals[$done['message_id']] = array('id' => $done['message_id'], 'title' => 'Yes?', 'message_id' => $done['message_id'], 'closed_at' => 0, 'outcome' => 'open'); }
	return $done;
}

// The source of a file, or only the functions and constants named, in this
// namespace.
$read = function ($file, $names = array()) use ($pg_dir) {
	$source = str_replace("\r\n", "\n", (string) file_get_contents($pg_dir . '/includes/workspace/' . $file . '.php'));
	$source = (string) preg_replace('/^\s*require_once\(.*$/m', '', $source);

	if (empty($names)) {
		preg_match_all('/^function (\w+)\(.*?^\}/ms', $source, $found, PREG_SET_ORDER);
		$names = array_column($found, 1);
	}

	preg_match_all('/^define\(.*\);$/m', $source, $code);
	$code = implode("\n", array_map(function ($line) { return preg_replace("/^define\('(\w+)'/", "defined('$1') || define('$1'", $line); }, $code[0]));

	foreach ($names as $name) {
		if (!function_exists($name) && preg_match('/^function ' . $name . '\(.*?^\}/ms', $source, $found)) {
			$code .= "\n" . $found[0];
		}
	}

	eval('namespace ' . __NAMESPACE__ . ";\n" . $code);
};
defined('WS_MESSAGE_MAX') || define('WS_MESSAGE_MAX', 4000);
$read('messages', array('ws_message_unattended_ready', 'ws_messages_floor', 'ws_messages_of_flow_lately', 'ws_flow_writing', 'ws_message_unattended_tag'));
$read('flows');
$read('flow_failure_reason');
$read('flow_run_chain_notice', array('ws_flow_run_failure'));
$read('steps');
$read('flow_records_find', array('ws_step_records_find_outputs'));
$read('flow_loops');
$read('flow_message_ceiling');
$read('flow_runs');
$read('flow_run_gone');

$flow = function ($id, $nodes, $edges, $owner = 5) use (&$graphs) {
	$graph = array('nodes' => array(), 'edges' => array());
	foreach ($nodes as $node => $about) {
		$graph['nodes'][] = array('id' => $node, 'kind' => $about[0], 'label' => $node, 'config' => ($about[1] ?? array()) + (in_array($about[0], array('post', 'approval'), true) ? array('body' => $node) : array()));
	}
	foreach ($edges as $edge) { $graph['edges'][] = array('from' => $edge[0], 'to' => $edge[1], 'on' => $edge[2]); }
	$graphs[$id] = $graph;
	db("INSERT INTO ws_flows (id, owner_id, name) VALUES ('" . $id . "', '" . $owner . "', 'Flow " . $id . "')");
};
$start = function ($flow_id) use ($pdo, &$graphs) {
	$flow = ws_flow($flow_id);
	db("INSERT INTO ws_flow_runs (flow_id, version_id, status, started_by, actor_id, context, started_at, updated_at) VALUES ('" . $flow_id . "', '" . $flow_id . "', 'running', '" . $flow['owner_id'] . "', '" . $flow['owner_id'] . "', '{}', '" . time() . "', '" . time() . "')");
	$run_id = (int) $pdo->lastInsertId();
	db("INSERT INTO ws_flow_run_steps (run_id, node_id, status, outcome, attempt, finished_at) VALUES ('" . $run_id . "', '" . $graphs[$flow_id]['nodes'][0]['id'] . "', 'done', 'next', 1, '" . time() . "')");
	ws_flow_run_refresh($run_id);
	return $run_id;
};
$go = function ($run_id) { return ws_flow_advance(WS_FLOW_BUDGET_JOB, $run_id); };
$wrote = function ($count, $flow_id, $ago) use ($pdo) {
	$pdo->beginTransaction();
	for ($i = 0; $i < $count; $i++) { db("INSERT INTO ws_messages (sender_kind, sender_id, created_at, body, asked_place) VALUES ('user', 5, '" . (time() - $ago) . "', 'earlier', 'unattended:" . $flow_id . "')"); }
	$pdo->commit();
};
$messages = function ($body = '') { return (int) db_value("SELECT COUNT(*) FROM ws_messages" . (($body !== '') ? " WHERE body = '" . $body . "'" : '')); };
$status = function ($run_id) { return (string) db_value("SELECT status FROM ws_flow_runs WHERE id = '" . $run_id . "'"); };
$boxes = function ($run_id) {
	$lines = array();
	foreach (ws_flow_run_steps($run_id) as $row) { $lines[$row['node_id'] . (((int) $row['pass'] > 0) ? '@' . (int) $row['pass'] : '')] = $row['status'] . ': ' . ws_flow_result_text($row['result']); }
	return $lines;
};
$out = array();
PHP
	. "\n" . $steps . "\necho json_encode(\$out);", true) . ');');
}
