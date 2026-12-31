<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A person allows an assistant one of two changes for good and takes it back
 * (includes/workspace/standing_leave.php): whose permission counts for whose
 * work, that it holds only while its giver could give it, that a change
 * carrying something else still goes by what that is asked by, who is
 * offered the button, who takes one back, and that two presses keep one row.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/standing_leave.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/standing_site_card.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistants_permission_save.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/php_run.php');

/**
 * Runs $script with the real standing_leave.php and the functions it asks,
 * over tables kept in memory. $leaves, $requests, $jobs, $people and
 * $channels are its tables; change() makes a proposal, asks() says whether a
 * person is asked. Person 3 is the one the assistant works for.
 */
function standing_leave_test_run($script)
{
	$code = '';

	foreach (array('ws_agent_tier_allows', 'ws_change_asks_fields', 'ws_change_asks_always', 'ws_change_row_names', 'ws_change_row_values', 'ws_change_replaces', 'ws_change_row_asks_always', 'ws_change_standing_kinds',
		'ws_change_standing_permission', 'ws_change_standing_leave', 'ws_change_tier', 'ws_change_row_tier', 'ws_change_deletes_upload', 'ws_change_takes_canvas', 'ws_agent_applies_at_once', 'ws_task_run_key',
		'ws_talk_leave_standing', 'ws_talk_leave_may') as $name) {
		$code .= pg_test_function_source($name) . "\n";
	}

	// The file under test stands below; the functions that load it find it there.
	$code = preg_replace('/^\s*require_once\([^;]*standing_leave\.php\'\);$/m', '', $code);
	$script = preg_replace('/^\s*require_once\([^;]*standing_leave\.php\'\);$/m', '', $script);
	// The lines written meanwhile are $unread's.
	$file = str_replace("require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_added.php');", '', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/standing_leave.php'));

	$ran = pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir);' . "\n" . <<<'PHP'
define('WS_TIER_READ', 1); define('WS_TIER_REVERSIBLE', 2); define('WS_TIER_IRREVERSIBLE', 3);
class db { public static $con = null; public static $hit = 0; }
$leaves = array(); $log = array(); $sql_ran = array(); $applied = array(); $ready = true; $next = 1; $pending = array(); $unread = array();
$people = array(
	1 => array('id' => 1, 'role' => 0, 'can' => array('product', 'offer')),
	2 => array('id' => 2, 'role' => 2, 'can' => array('product')),
	3 => array('id' => 3, 'role' => 3, 'can' => array('product', 'offer')),
	4 => array('id' => 4, 'role' => 3, 'can' => array('product', 'offer')),
	5 => array('id' => 5, 'role' => 3, 'can' => array()),
);
$channels = array(8 => array('id' => 8, 'name' => 'Shop', 'managers' => array(3)), 9 => array('id' => 9, 'name' => 'Talk', 'managers' => array(3)));
$tier = 2;
$jobs = array(30 => array('id' => 30, 'actor_id' => 3, 'assistant' => 'ai', 'trial' => 0), 31 => array('id' => 31, 'actor_id' => 0, 'assistant' => 'ai', 'trial' => 0),
	32 => array('id' => 32, 'actor_id' => 3, 'assistant' => 'ai', 'trial' => 1));
$own = array('channel_id' => 9, 'message_id' => 50, 'note_id' => 0, 'task_id' => 0, 'requested_by' => 3, 'agent' => 'ai', 'mcp_server_id' => 0, 'assist_job_id' => 0, 'sender_kind' => 'user', 'sender_id' => 3, 'via_client_id' => 0);
$requests = array(
	10 => $own, 11 => array('agent' => 'claude') + $own, 12 => array('requested_by' => 4, 'sender_id' => 4) + $own, 13 => array('requested_by' => 5, 'sender_id' => 5) + $own,
	14 => array('agent' => 'app:6', 'message_id' => 0, 'channel_id' => 8, 'sender_kind' => null, 'sender_id' => null, 'via_client_id' => null) + $own,
	15 => array('assist_job_id' => 30) + $own, 16 => array('assist_job_id' => 31) + $own, 17 => array('task_id' => 4, 'message_id' => 0) + $own,
	18 => array('via_client_id' => 2) + $own, 19 => array('sender_kind' => 'app') + $own, 20 => array('mcp_server_id' => 7) + $own, 21 => array('assist_job_id' => 32) + $own,
	22 => array('agent' => 'model:12') + $own,
);
function lang($text) { return is_array($text) ? preg_replace_callback('/\{var:(\d)\}/', function ($m) use ($text) { return ((array) $text['vars'])[$m[1] - 1]; }, $text['string']) : $text; }
function e($text) { return addslashes((string) $text); }
function pg_schema_has($table) { return $GLOBALS['ready']; }
function log_activity($line, $user) { $GLOBALS['log'][] = $line; }
function mysqli_affected($con) { return db::$hit; }
function db_value($sql) {
	if (strpos($sql, 'FROM ws_channel_agents ca JOIN') !== false) { return (strpos($sql, "channel_id = '8'") !== false) && (strpos($sql, "app_id = '6'") !== false) ? 5 : 0; }
	if (strpos($sql, 'SELECT tier FROM ws_channel_agents') === 0) { return $GLOBALS['tier']; }
	if (preg_match("/^SELECT scopes FROM api_apps WHERE id = '(\d+)'/", $sql, $m)) { return isset($GLOBALS['apps'][$m[1]]) ? json_encode($GLOBALS['apps'][$m[1]]) : null; }
	if (preg_match("/^SELECT app_id FROM ws_agents WHERE id = '(\d+)'/", $sql, $m)) { return $GLOBALS['agents'][$m[1]] ?? null; }
	if (preg_match("/SELECT agent FROM ws_ai_requests WHERE id = '(\d+)'/", $sql, $m)) { return $GLOBALS['requests'][$m[1]]['agent']; }
	throw new Exception($sql);
}
function db_item($sql) {
	if (preg_match("/FROM ws_assist_jobs WHERE id = '(\d+)'/", $sql, $m)) { return $GLOBALS['jobs'][$m[1]] ?? null; }
	if (preg_match("/FROM ws_standing_leaves WHERE id = '(\d+)'/", $sql, $m)) { return $GLOBALS['leaves'][$m[1]] ?? null; }
	if (preg_match("/FROM ws_ai_changes WHERE id = '(\d+)'/", $sql, $m)) { return $GLOBALS['pending'][$m[1]] ?? null; }
	throw new Exception($sql);
}
function db_items($sql) {
	if (strpos($sql, 'FROM ws_ai_changes') !== false) { return array_values($GLOBALS['pending']); }
	if (preg_match('/FROM ws_ai_requests r LEFT JOIN.*r\.id IN \(([\d,]+)\)/s', $sql, $m)) {
		$out = array();
		foreach (array_intersect_key($GLOBALS['requests'], array_flip(explode(',', $m[1]))) as $id => $row) { $out[] = array('id' => $id) + $row; }
		return $out;
	}
	if (strpos($sql, 'FROM ws_standing_leaves') === false) { throw new Exception($sql); }
	preg_match("/assistant = '([^']*)'/", $sql, $a); preg_match("/kind = '([^']*)'/", $sql, $k);
	$place = preg_match("/user_id = '(\d+)' AND channel_id = '(\d+)'/", $sql, $p) ? array((int) $p[1], (int) $p[2]) : null;
	$site = strpos($sql, 'user_id = 0 AND channel_id = 0') !== false;
	$out = array_values(array_filter($GLOBALS['leaves'], function ($row) use ($a, $k, $place, $site) {
		$here = array((int) $row['user_id'], (int) $row['channel_id']);
		return (!$a || $row['assistant'] === $a[1]) && (!$k || $row['kind'] === $k[1]) && (($place && $here === $place) || ($site && $here === array(0, 0)));
	}));
	usort($out, function ($x, $y) { return array($y['user_id'], $y['channel_id']) <=> array($x['user_id'], $x['channel_id']); });
	return $out;
}
function db($sql) {
	$GLOBALS['sql_ran'][] = $sql; db::$hit = 0;
	if (preg_match("/^INSERT INTO ws_standing_leaves.*?VALUES \('(\d+)', '(\d+)', '([^']+)', '([^']+)', '(\d+)', '(\d+)'\)/s", $sql, $m)) {
		foreach ($GLOBALS['leaves'] as $id => $row) {
			if (array((string) $row['user_id'], (string) $row['channel_id'], $row['assistant'], $row['kind']) === array_slice($m, 1, 4)) {
				if ((string) $row['given_by'] !== $m[5]) { $GLOBALS['leaves'][$id]['given_by'] = $m[5]; $GLOBALS['leaves'][$id]['given_at'] = $m[6]; db::$hit = 2; }
				return true;
			}
		}
		allow($m[1], $m[2], $m[3], $m[4], $m[5]); db::$hit = 1;
	} elseif (preg_match("/^UPDATE ws_agents SET .*?\bapp_id = '(\d+)'.* WHERE id = '(\d+)'/s", $sql, $m)) {
		$GLOBALS['agents'][$m[2]] = $m[1];
	} elseif (preg_match("/^DELETE FROM ws_standing_leaves WHERE id = '(\d+)'/", $sql, $m)) {
		db::$hit = isset($GLOBALS['leaves'][$m[1]]) ? 1 : 0; unset($GLOBALS['leaves'][$m[1]]);
	} elseif (preg_match("/^UPDATE api_apps SET scopes = '(.*?)', updated.* WHERE id = '(\d+)'/s", $sql, $m)) {
		$GLOBALS['apps'][$m[2]] = json_decode(stripslashes($m[1]), true); db::$hit = 1;
	}
	return true;
}
function ws_change_types() { return array(
	'product' => array('actions' => array('create', 'update', 'delete'), 'asks' => array('enabled'), 'fields' => array('enabled' => array('bool'), 'short_description' => array('text'), 'price' => array('price'))),
	'offer' => array('actions' => array('create', 'update', 'delete'), 'asks' => array('status'), 'fields' => array('status' => array('select'), 'description' => array('text'))),
	'page' => array('actions' => array('update'), 'fields' => array('title' => array('text')))); }
function ws_change_money_kinds() { return array('price'); }
function ws_change_tier3_types() { return array(); }
function ws_change_tier3_fields() { return array(); }
function ws_change_person_only($type, $types = null) { return false; }
function ws_talk_leave_kinds() { return array('product' => 'may', 'offer' => 'may'); }
function ws_change_allowed($viewer, $type, $id = 0) { return $viewer && in_array($type, $viewer['can'], true); }
function ws_request_carried() { return false; }
function ws_person_ask_again($id) { $GLOBALS['again'][] = $id; }
function ws_ai_viewer($id) { return $GLOBALS['people'][$id] ?? null; }
function ws_talk_added_unread($request_id) { return (bool) array_shift($GLOBALS['unread']); }
function ws_person_name($id) { return 'Person ' . $id; }
function ws_channel($id) { return $GLOBALS['channels'][$id] ?? null; }
function ws_can_manage_channel($viewer, $channel) { return in_array($viewer['id'], $channel['managers'], true); }
function ws_assistants() { return array('ai' => array('name' => 'Pinegrap AI'), 'claude' => array('name' => 'Claude'), 'agent:5' => array('name' => 'Shop robot')); }
function ws_assistant($key) { return ws_assistants()[$key] ?? null; }
function ws_day_label($day, $year = false) { return 'today'; }
function ws_agent_undo_ready() { return true; }
function ws_assist_decide_context($row) { return $GLOBALS['deciders'] ?? null; }
function ws_assist_gate($job, $type, $action, $id, $fields) { return !empty($job['as_allowed']) ? ($GLOBALS['box'] ?? 'apply') : 'propose'; }
function ws_change_apply($viewer, $id, $by = false, $choices = array()) { $GLOBALS['applied'][] = array($viewer['id'], $id, $by); $GLOBALS['pending'][$id]['status'] = 'applied'; return array('ok' => empty($GLOBALS['refused']), 'error' => ''); }
function allow($user, $channel, $assistant, $kind, $by) { $id = $GLOBALS['next']++; $GLOBALS['leaves'][$id] = array('id' => $id, 'user_id' => $user, 'channel_id' => $channel, 'assistant' => $assistant, 'kind' => $kind, 'given_by' => $by, 'given_at' => 100); return $id; }
function change($request, $fields = array('enabled'), $type = 'product', $more = array()) {
	$list = array(); foreach ($fields as $name) { $list[] = array('name' => $name, 'from' => '0', 'to' => '1'); }
	return $more + array('id' => 70, 'request_id' => $request, 'record_type' => $type, 'record_id' => 7, 'action' => 'update', 'requested_by' => $GLOBALS['requests'][$request]['requested_by'],
		'chain_id' => 0, 'assist_job_id' => $GLOBALS['requests'][$request]['assist_job_id'], 'fields' => json_encode($list), 'status' => 'pending');
}
function asks($row) { return ws_change_row_asks_always($row); }
PHP
	. "\n" . $code . str_replace('mysqli_affected_rows(', 'mysqli_affected(', preg_replace('/^<\?php/', '', $file))
	. "\n" . '$out = array();' . "\n" . $script . "\n" . 'echo json_encode($out);');

	if ($ran !== null) {
		pg_assert_false(is_array($ran) && isset($ran['error']), substr((string) ($ran['error'] ?? ''), 0, 900));
	}

	return $ran;
}

// Two kinds, one field each: no other field of any kind, and none of them
// when it is made, deleted, changed on many records or a step of a chain.
function test_standing_leave_covers_two_fields_alone()
{
	$types = ws_change_types();
	$covered = array();

	foreach ($types as $type => $kind) {
		foreach (array_unique(array_merge(array_keys((array) ($kind['fields'] ?? array())), array_keys((array) ($kind['create'] ?? array())), (array) ($kind['asks'] ?? array()))) as $field) {
			foreach (array('update', 'create', 'delete', 'bulk') as $action) {
				if (ws_standing_covers($type, $action, 7, array((string) $field), $types)) {
					$covered[] = $type . '.' . $field . ' ' . $action;
				}
			}
		}
	}

	sort($covered);
	pg_assert_same(array('offer.status update', 'product.enabled update'), $covered);
	pg_assert_false(ws_standing_covers('product', 'update', 0, array('enabled'), $types), 'a record that is not there yet');
	pg_assert_false(ws_standing_covers('product', 'update', 7, null, $types), 'fields that cannot be read');

	$row = array('record_type' => 'product', 'action' => 'update', 'record_id' => 7, 'chain_id' => 0, 'fields' => json_encode(array(array('name' => 'enabled'), array('name' => 'short_description'))));
	pg_assert_true(ws_standing_covers_row($row, $types), 'beside another field its own is covered');
	pg_assert_false(ws_standing_alone($row, $types), 'but it is not let through by the permission alone');
	pg_assert_false(ws_standing_covers_row(array('chain_id' => 4) + $row, $types), 'a step of a chain is asked');
	pg_assert_false(ws_standing_covers_row(array('action' => 'bulk', 'record_id' => 0, 'fields' => json_encode(array('action' => 'update', 'field' => 'enabled', 'to' => '1', 'ids' => array(7, 8)))) + $row, $types), 'many records are asked');
}

function test_standing_leave_keys()
{
	foreach (array('ai', 'claude', 'mcp:4', 'agent:12', 'model:4294967295') as $key) {
		pg_assert_true(ws_standing_key_is($key), $key);
		pg_assert_true(strlen($key) <= 16, $key . ' fits its column');
	}

	foreach (array('', 'app:3', 'oauth:3', 'agent:', 'agent:0', "ai\n", 'AI', 'agent:1 OR 1=1') as $key) {
		pg_assert_false(ws_standing_key_is($key), $key);
	}
}

function test_standing_leave_a_persons_own_work()
{
	$ran = standing_leave_test_run(<<<'PHP'
$out['none'] = asks(change(10));
$id = allow(3, 0, 'ai', 'product', 3);
$out['theirs'] = asks(change(10));
$out['assistant'] = asks(change(11));
$out['person'] = asks(change(12));
$out['kind'] = asks(change(10, array('status'), 'offer'));
$out['server'] = asks(change(20));
$out['model'] = asks(change(22));
$out['task'] = asks(change(17));
$out['connection'] = asks(change(18));
$out['application'] = asks(change(19));
$out['unknown'] = asks(array('request_id' => 0) + change(10));
$out['other'] = asks(array('requested_by' => 4) + change(10));
$out['bulk'] = asks(array('action' => 'bulk', 'record_id' => 0, 'fields' => json_encode(array('action' => 'update', 'field' => 'enabled', 'to' => '1', 'ids' => array(7, 8)))) + change(10));
$out['chain'] = asks(change(10, array('enabled'), 'product', array('chain_id' => 2)));
$ready = false; $out['no table'] = asks(change(10)); $ready = true;
$people[3]['can'] = array('offer'); $out['lost the right'] = asks(change(10));
unset($people[3]); $out['gone'] = asks(change(10));
$people[3] = array('id' => 3, 'role' => 3, 'can' => array('product'));
$out['again'] = asks(change(10));
ws_standing_take_back($people[3], $id); $out['taken back'] = asks(change(10));
PHP
	);

	if ($ran === null) {
		return;
	}

	foreach ($ran as $what => $asked) {
		pg_assert_same(!in_array($what, array('theirs', 'again'), true), $asked, $what);
	}
}

function test_standing_leave_a_channels_application()
{
	$ran = standing_leave_test_run(<<<'PHP'
$out['none'] = asks(change(14));
allow(3, 0, 'agent:5', 'product', 3); $out['a persons row'] = asks(change(14)); $leaves = array();
allow(0, 9, 'agent:5', 'product', 3); $out['another channel'] = asks(change(14)); $leaves = array();
allow(0, 8, 'agent:5', 'product', 3);
$out['here'] = asks(change(14));
$out['kind'] = asks(change(14, array('status'), 'offer'));
$out['own work'] = asks(change(10));
$row = change(14); $out['tier 1'] = !ws_agent_applies_at_once(array($row), 1); $out['tier 2 here'] = !ws_agent_applies_at_once(array($row), 2);
$out['with a price'] = !ws_agent_applies_at_once(array(change(14, array('enabled', 'price'))), 2);
$out['with a text here'] = !ws_agent_applies_at_once(array(change(14, array('enabled', 'short_description'))), 2);
$channels[8]['managers'] = array(4); $out['no manager any more'] = asks(change(14)); $channels[8]['managers'] = array(3);
$people[3]['can'] = array(); $out['lost the right'] = asks(change(14)); $people[3]['can'] = array('product');
unset($channels[8]); $out['channel gone'] = asks(change(14));
PHP
	);

	if ($ran === null) {
		return;
	}

	foreach ($ran as $what => $asked) {
		pg_assert_same(!in_array($what, array('here', 'tier 2 here', 'with a text here'), true), $asked, $what);
	}
}

function test_standing_leave_the_whole_site()
{
	$ran = standing_leave_test_run(<<<'PHP'
allow(0, 0, 'ai', 'product', 2); allow(0, 0, 'agent:5', 'product', 1);
$out['one here'] = asks(change(10));
$out['another here'] = asks(change(12));
$out['who may not make it'] = asks(change(13));
$out['assistant'] = asks(change(11));
$out['kind'] = asks(change(10, array('status'), 'offer'));
$out['job here'] = asks(change(15));
$out['tier 1'] = !ws_agent_applies_at_once(array(change(14)), 1);
$out['tier 2 here'] = !ws_agent_applies_at_once(array(change(14)), 2);
$people[2]['role'] = 3; $out['giver lost the role'] = asks(change(10)); $people[2]['role'] = 2;
$people[2]['can'] = array(); $out['giver lost the right'] = asks(change(10)); $people[2]['can'] = array('product');
$held = $people[2]; unset($people[2]); $out['giver gone'] = asks(change(10));
allow(3, 0, 'ai', 'product', 3); $out['own beside it here'] = asks(change(10));
$people[2] = $held; $leaves = array_filter($leaves, function ($row) { return (int) $row['user_id'] === 0; });
$out['still here'] = asks(change(10));
ws_standing_take_back($people[1], 1); $out['switched off'] = asks(change(10));
PHP
	);

	if ($ran === null) {
		return;
	}

	foreach ($ran as $what => $asked) {
		pg_assert_same(substr($what, -4) !== 'here', $asked, $what);
	}
}

// A flow's job: the person it runs for; with nobody, and on a trial, asked.
function test_standing_leave_a_flows_job()
{
	$ran = standing_leave_test_run(<<<'PHP'
allow(3, 0, 'ai', 'product', 3); allow(0, 0, 'ai', 'product', 1);
$out['person'] = asks(change(15));
$out['nobody'] = asks(change(16));
$out['trial'] = asks(change(21));
$out['before'] = ws_standing_of_job($jobs[30], 'product', 'update', 7, array('enabled'))['user_id'] ?? null;
$out['before nobody'] = ws_standing_of_job($jobs[31], 'product', 'update', 7, array('enabled'));
$out['before other kind'] = ws_standing_of_job($jobs[30], 'offer', 'update', 7, array('status'));
$out['before bulk'] = ws_standing_of_job($jobs[30], 'product', 'bulk', 0, array('enabled'));
PHP
	);

	if ($ran === null) {
		return;
	}

	pg_assert_same(array('person' => false, 'nobody' => true, 'trial' => true, 'before' => 3, 'before nobody' => null, 'before other kind' => null, 'before bulk' => null), $ran);
	pg_assert_contains("empty(\$job['as_allowed']) && !ws_assist_gate_standing(\$job, \$type, \$action, \$id, (array) \$fields)", pg_test_function_source('ws_assist_gate'));
}

// A change with something else in it goes only where that would go too.
function test_standing_leave_a_mixed_change()
{
	$ran = standing_leave_test_run(<<<'PHP'
allow(3, 0, 'ai', 'product', 3);
$pending = array(70 => change(10, array('enabled', 'short_description')), 71 => array('id' => 71) + change(10), 72 => array('id' => 72) + change(10, array('enabled', 'price')), 73 => array('id' => 73) + change(10, array('short_description')));
$out['ran'] = ws_standing_run(10);
$out['applied'] = $applied;
$out['leave text'] = ws_talk_leave_standing($pending[70]);
$out['leave price'] = ws_talk_leave_standing($pending[72]);
$out['leave alone'] = ws_talk_leave_standing(change(10));
$out['leave other person'] = ws_talk_leave_standing(change(12, array('enabled', 'short_description')));
PHP
	);

	if ($ran === null) {
		return;
	}

	pg_assert_same(1, $ran['ran'], 'the permission alone lets the lone field through');
	pg_assert_same(array(array(3, 71, 'assist')), $ran['applied'], 'in the person\'s name');
	pg_assert_true($ran['leave text'], 'a text goes under the job\'s leave, so both go');
	pg_assert_false($ran['leave price'], 'a price is asked, so both are');
	pg_assert_true($ran['leave alone']);
	pg_assert_false($ran['leave other person']);
	pg_assert_contains('!ws_talk_leave_row_may($row, $types) && !ws_talk_leave_standing($row, $types)', pg_test_function_source('ws_talk_leave_apply'));
}

// A line the answer never read may take the change back: its card asks.
function test_standing_leave_a_line_nobody_read_leaves_the_card()
{
	$ran = standing_leave_test_run(<<<'PHP'
allow(3, 0, 'ai', 'product', 3);
$pending = array(70 => array('id' => 70) + change(10), 71 => array('id' => 71) + change(10));
$unread = array(true);
$out['waits'] = array(ws_standing_run(10), $applied);
$unread = array(false, true);
$out['between'] = array(ws_standing_run(10), $applied);
$applied = array();
$out['none'] = array(ws_standing_run(10), count($applied));
PHP
	);

	if ($ran === null) {
		return;
	}

	pg_assert_same(array(0, array()), $ran['waits'], 'nothing is applied');
	pg_assert_same(array(1, array(array(3, 70, 'assist'))), $ran['between'], 'one written meanwhile stops the next');
	pg_assert_same(array(2, 2), $ran['none']);
}

// An answer that lands after the permission was taken back applies nothing.
function test_standing_leave_is_read_as_it_is_used()
{
	$ran = standing_leave_test_run(<<<'PHP'
$id = allow(3, 0, 'ai', 'product', 3);
$pending = array(70 => change(10));
$out['before'] = asks($pending[70]);
ws_standing_take_back($people[3], $id);
$out['ran'] = ws_standing_run(10);
$out['applied'] = $applied;
allow(3, 0, 'ai', 'product', 3); $again = array();
ws_standing_of_row(change(10), true);
$out['again'] = $again;
PHP
	);

	if ($ran === null) {
		return;
	}

	pg_assert_same(array('before' => false, 'ran' => 0, 'applied' => array(), 'again' => array(3, 3)), $ran, 'the person\'s rights are read anew too');

	$apply = pg_test_function_source('ws_change_apply');
	pg_assert_contains("(\$by_kind !== '') ? ws_change_standing_leave(\$change, \$types) : null", $apply, 'read where the change is written');
	pg_assert_contains('ws_standing_of_row($row, true, $types)', pg_test_function_source('ws_change_standing_leave'));
	// What was asked is read once; no permission and no right ever is kept.
	$kept = pg_test_function_source('ws_standing_requests');
	pg_assert_contains('static $read', $kept);
	pg_assert_contains('$read = $fresh ? array() : $read;', $kept, 'read again where a change is written');
	pg_assert_contains('ws_standing_place($row, $fresh)', pg_test_function_source('ws_standing_of_row'));
	pg_assert_false(strpos($kept, 'ws_standing_leaves') !== false);
	pg_assert_same(1, substr_count((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/standing_leave.php'), 'static $'), 'no answer is kept');
}

function test_standing_leave_who_is_offered_the_button()
{
	$ran = standing_leave_test_run(<<<'PHP'
$offer = function ($by, $row) use (&$people) { return ws_standing_offer($people[$by], $row); };
$out['own'] = $offer(3, change(10));
$out['offer'] = $offer(3, change(10, array('status'), 'offer'))['help'];
$out['no: another person'] = $offer(4, change(10));
$out['no: mixed'] = $offer(3, change(10, array('enabled', 'short_description')));
$out['no: a text'] = $offer(3, change(10, array('short_description')));
$out['no: a page'] = $offer(3, change(10, array('title'), 'page'));
$out['no: a task'] = $offer(3, change(17));
$out['no: decided'] = $offer(3, change(10, array('enabled'), 'product', array('status' => 'applied')));
$out['no: may not make it'] = $offer(5, change(13));
$out['channel'] = $offer(3, change(14))['help'];
$tier = 1; $out['no: tier'] = $offer(3, change(14)); $tier = 2;
$channels[8]['managers'] = array(1); $out['no: member'] = $offer(3, change(14)); $channels[8]['managers'] = array(3);
$out['job'] = $offer(3, change(15))['help'];
$box = 'propose'; $out['no: box'] = $offer(3, change(15)); $box = 'apply';
$deciders = array('x'); $out['no: deciders'] = $offer(3, change(15));
PHP
	);

	if ($ran === null) {
		return;
	}

	pg_assert_same(array('text' => 'Allow for good', 'help' => 'Allowed for good, Pinegrap AI puts products on and off sale in your own work without asking.'), $ran['own']);
	pg_assert_same('Allowed for good, Pinegrap AI switches offers on and off in your own work without asking.', $ran['offer']);
	pg_assert_same('Allowed for good, Shop robot puts products on and off sale in this channel without asking.', $ran['channel']);
	pg_assert_same($ran['own']['help'], $ran['job']);

	foreach ($ran as $what => $offered) {
		if (strpos($what, 'no: ') === 0) {
			pg_assert_same(null, $offered, $what);
		}
	}
}

// The press applies the change, then keeps the row; pressed twice, one row
// and one line in the log.
function test_standing_leave_the_press()
{
	$ran = standing_leave_test_run(<<<'PHP'
$pending = array(70 => change(10), 71 => array('id' => 71) + change(10), 72 => array('id' => 72) + change(10), 73 => array('id' => 73) + change(12));
$out['first'] = ws_standing_allow($people[3], 70)['ok'];
$out['second'] = ws_standing_allow($people[3], 71)['ok'];
$out['rows'] = count($leaves);
$out['log'] = $log;
$out['applied'] = $applied;
$leaves = array(); $refused = true; ws_standing_allow($people[3], 72); $out['refused keeps'] = count($leaves); $refused = false;
$other = ws_standing_allow($people[3], 73); $out['other'] = array($other['ok'], count($leaves), count($applied));
$out['wrong kind'] = ws_standing_give($people[1], 0, 0, 'ai', 'page');
$out['wrong key'] = ws_standing_give($people[1], 0, 0, 'app:6', 'product');
ws_standing_give($people[1], 0, 0, 'ai', 'product'); ws_standing_give($people[2], 0, 0, 'ai', 'product');
$out['now'] = array_map(function ($row) { return (int) $row['given_by']; }, array_values($leaves));
PHP
	);

	if ($ran === null) {
		return;
	}

	pg_assert_same(array(true, true, 1), array($ran['first'], $ran['second'], $ran['rows']));
	pg_assert_same(array('An assistant was allowed a change for good: Pinegrap AI, "May put a product on or off sale", in the work of Person 3'), $ran['log']);
	pg_assert_same(array(array(3, 70, false), array(3, 71, false)), $ran['applied'], 'a person\'s press');
	pg_assert_same(0, $ran['refused keeps']);
	pg_assert_same(array(false, 0, 3), $ran['other'], 'somebody else\'s change is neither applied nor allowed');
	pg_assert_same(array(false, false), array($ran['wrong kind'], $ran['wrong key']));
	pg_assert_same(array(2), $ran['now'], 'one row, of whoever gave it last');

	foreach (array('includes/install/baseline.sql', 'includes/migrations/2026.11.0.php') as $file) {
		pg_assert_same(1, preg_match('/ws_standing_leaves.{0,1500}UNIQUE KEY[^(]*\([`]?user_id[`]?, ?[`]?channel_id[`]?, ?[`]?assistant[`]?, ?[`]?kind[`]?\)/s', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file)), $file);
	}
}

function test_standing_leave_who_takes_it_back()
{
	$ran = standing_leave_test_run(<<<'PHP'
$a = allow(3, 0, 'ai', 'product', 3); $b = allow(0, 8, 'agent:5', 'product', 1); $c = allow(0, 0, 'claude', 'offer', 1);
$out['an administrator, a persons'] = ws_standing_take_back($people[1], $a);
$out['a member, the channels'] = ws_standing_take_back($people[4], $b);
$out['a user, the sites'] = ws_standing_take_back($people[4], $c);
$out['nobody'] = ws_standing_take_back(array('id' => 0, 'role' => 0), $c);
$out['left'] = count($leaves);
$out['list'] = ws_standing_list(3, 0, 'ai');
$out['resting'] = ws_standing_list(0, 8)[0]['holds'];
$out['neither'] = array(ws_standing_list(0, 0), ws_standing_list(3, 8));
$out['person'] = ws_standing_take_back($people[3], $a);
$out['manager'] = ws_standing_take_back($people[3], $b);
$out['site manager'] = ws_standing_take_back($people[2], $c);
$out['none'] = count($leaves);
$out['log'] = $log;
PHP
	);

	if ($ran === null) {
		return;
	}

	pg_assert_same(array(false, false, false, false, 3), array_slice(array_values($ran), 0, 5));
	pg_assert_same('Allowed by Person 3 on today', $ran['list'][0]['given']);
	pg_assert_true($ran['list'][0]['holds']);
	pg_assert_false($ran['resting'], 'its giver does not manage the channel');
	pg_assert_same(array(array(), array()), $ran['neither']);
	pg_assert_same(array(true, true, true, 0), array($ran['person'], $ran['manager'], $ran['site manager'], $ran['none']));
	pg_assert_same(array(
		'An assistant\'s permission was taken back: Pinegrap AI, "May put a product on or off sale", in the work of Person 3',
		'An assistant\'s permission was taken back: Shop robot, "May put a product on or off sale", in the channel Shop',
		'An assistant\'s permission was taken back: Claude, "May switch an offer on or off", for the whole site',
	), $ran['log']);
}

function test_standing_leave_the_decision_names_it()
{
	$ran = standing_leave_test_run(<<<'PHP'
$row = array('given_by' => 2, 'given_at' => 100, 'user_id' => 0, 'channel_id' => 0);
$out = array(ws_standing_said(array('user_id' => 2) + $row, true), ws_standing_said(array('channel_id' => 8) + $row, false), ws_standing_said($row, false));
$kept = ws_standing_kept('{"choices":{"a":1}}', array('id' => 9, 'user_id' => '2', 'kind' => 'product') + $row);
$out[] = $kept;
$out[] = ws_standing_kept_said($kept);
$out[] = ws_standing_kept_said(null) . ws_standing_kept_said('{"choices":{"a":1}}') . ws_standing_kept_said('{"standing":{"user_id":2}}');
PHP
	);

	if ($ran === null) {
		return;
	}

	pg_assert_same(array(
		'Applied without asking: Person 2 allowed it for good for their own work on today. It may be undone on its card for 7 days.',
		'Applied without asking: Person 2 allowed it for good in this channel on today.',
		'Applied without asking: Person 2 allowed it for good for the whole site on today.',
		'{"choices":{"a":1},"standing":{"user_id":2,"given_by":2,"given_at":100,"channel_id":0}}',
		'Applied without asking: Person 2 allowed it for good for their own work on today.',
		'',
	), $ran);

	// A talk draws no decision line of its own: the card says it.
	$card = array('id' => 4, 'type' => 'product', 'action' => 'update', 'status' => 'applied', 'decided' => '15:24', 'decided_by' => 'Ada', 'fields' => array());
	pg_assert_same('Applied by Ada · 15:24', ws_talk_change_card($card, '')['line']);
	pg_assert_same('Applied without asking: Ada allowed it · 15:24', ws_talk_change_card(array('stood_on' => 'Applied without asking: Ada allowed it.') + $card, '')['line']);
}

// The site's switches: who sees them, and a save that moves only what was moved.
function test_standing_leave_the_settings()
{
	$card = '';

	foreach (array('ws_standing_site_card_values', 'ws_standing_site_card_save') as $name) {
		$card .= pg_test_function_source($name) . "\n";
	}

	$ran = standing_leave_test_run($card . <<<'PHP'
$out['user sees'] = ws_standing_site_card_values($people[3]);
$out['off at first'] = array_map(function ($a) { return array_column($a['switches'], 'on'); }, ws_standing_site_card_values($people[1])['assistants']);
$out['manager may'] = array_column(ws_standing_site_card_values($people[2])['assistants'][0]['switches'], 'may');
$was = array('ai' => array('product' => '0', 'offer' => '0'));
$out['user saves'] = array(ws_standing_site_card_save($people[3], $was, array('ai' => array('product' => '1'))), count($leaves));
$out['on'] = array(ws_standing_site_card_save($people[2], $was, array('ai' => array('product' => '1'))), count($leaves));
$out['no right'] = array(ws_standing_site_card_save($people[2], $was, array('ai' => array('offer' => '1'))), count($leaves));
$out['unknown'] = array(ws_standing_site_card_save($people[1], array('agent:77' => array('product' => '0')), array('agent:77' => array('product' => '1'))), count($leaves));
$out['as drawn'] = array(ws_standing_site_card_save($people[1], $was, array()), count($leaves));
allow(3, 0, 'ai', 'product', 3); allow(0, 8, 'ai', 'product', 3);
$out['off'] = array(ws_standing_site_card_save($people[1], array('ai' => array('product' => '1')), array()), count($leaves));
allow(0, 0, 'ai', 'offer', 5); $rest = ws_standing_site_card_values($people[1]);
$out['resting'] = array($rest['assistants'][0]['switches']['offer']['on'], $rest['assistants'][0]['switches']['offer']['rests'], $rest['assistants'][0]['switches']['offer']['may'], strpos($rest['assistants'][0]['switches']['offer']['line'], 'Not in force now') === 0);
$out['rest off'] = array(ws_standing_site_card_save($people[1], array('ai' => array('offer' => '1')), array()), ws_standing_site_card_values($people[1])['assistants'][0]['switches']['offer']['on']);
allow(0, 0, 'ai', 'offer', 5);
ws_standing_site_card_save($people[1], array('ai' => array('offer' => '0')), array('ai' => array('offer' => '1')));
$out['given anew'] = ws_standing_site_card_values($people[1])['assistants'][0]['switches']['offer']['on'];
$out['nothing posted'] = ws_standing_site_card_save($people[3], null, null);
$out['odd'] = ws_standing_site_card_save($people[1], array('ai' => 'x', 'claude' => array('product' => array('1'))), 'y');
PHP
	);

	if ($ran === null) {
		return;
	}

	pg_assert_same(null, $ran['user sees']);
	pg_assert_same(array(array(false, false), array(false, false), array(false, false)), $ran['off at first']);
	pg_assert_same(array(true, false), $ran['manager may'], 'a switch of a change they may not make cannot be pressed');
	pg_assert_same(array(false, 0), $ran['user saves']);
	pg_assert_same(array(true, 1), $ran['on']);
	pg_assert_same(array(false, 1), $ran['no right']);
	pg_assert_same(array(false, 1), $ran['unknown']);
	pg_assert_same(array(true, 1), $ran['as drawn'], 'one drawn off and posted off leaves what was given meanwhile');
	pg_assert_same(array(true, 2), $ran['off'], 'the person\'s and the channel\'s rows stay');
	pg_assert_same(array(true, true, true, true), $ran['resting'], 'one whose giver may no longer give it is seen, with its reason');
	pg_assert_same(array(true, false), $ran['rest off'], 'and its switch takes it back');
	pg_assert_true($ran['given anew']);
	pg_assert_true($ran['nothing posted']);
	pg_assert_true($ran['odd']);
}

// The site's permission stays while its write permission is held before and
// after a write of the application, for every assistant that works through it.
function test_standing_leave_the_sites_goes_with_its_write_permission()
{
	$card = '';

	foreach (array('ws_claude_scopes_of', 'ws_standing_site_card_save', 'ws_standing_site_app', 'ws_standing_site_follow') as $name) {
		$card .= pg_test_function_source($name) . "\n";
	}

	$card = preg_replace('/^\s*require_once\([^;]*bootstrap\.php\'\);$/m', '', $card);

	$ran = standing_leave_test_run('define("PG_API_PANEL", true); require_once(PG_FUNCTIONS_DIR . "/includes/fn/api_gate.php");' . "\n" . $card . <<<'PHP'
function ws_ai_config($fresh = false) { return array('app_id' => 40); }
function ws_claude_config($fresh = false) { return array('app_id' => 41); }
function ws_mcp_server($id) { return array(7 => array('agent' => false), 8 => array('agent' => true))[$id] ?? null; }
function ws_mcp_agent_on($server) { return $server['agent']; }
$agents = array(5 => 42, 12 => 40);
$both = array('offers:write', 'products:write', 'workspace:write'); $read = array('offers:write', 'products:read');
$run = function ($before, $after, $viewer = 2, $app = 40) use (&$apps, &$leaves, &$people) {
	$leaves = array();
	foreach (array('ai', 'claude', 'agent:5', 'model:12', 'mcp:7', 'mcp:8') as $key) { allow(0, 0, $key, 'product', 1); }
	allow(0, 0, 'ai', 'offer', 1); allow(3, 0, 'ai', 'product', 3); allow(0, 8, 'model:12', 'product', 3);
	$apps = array(40 => $after, 41 => array(), 42 => array());
	$done = ws_standing_site_follow($people[$viewer], $app, is_array($before) ? json_encode($before) : $before);
	return array($done, array_values(array_map(function ($row) { return $row['assistant'] . ' ' . $row['kind'] . ' ' . $row['user_id'] . ' ' . $row['channel_id']; }, $leaves)));
};
$out['held'] = $run($both, $both);
$log = array(); $out['lowered'] = $run($both, $read); $out['log'] = $log;
$out['given again'] = $run($read, $both);
$out['nothing stored'] = $run('', $both);
$out['off'] = $run($both, array());
$out['deleted'] = $run($both, null);
$out['another application'] = $run($both, $read, 2, 42);
$out['a user'] = $run($both, $read, 3);
$ready = false; $out['no table'] = $run($both, $read)[0]; $ready = true;
PHP
	);

	if ($ran === null) {
		return;
	}

	$others = array('claude product 0 0', 'agent:5 product 0 0', 'mcp:8 product 0 0');
	$own = array('ai product 3 0', 'model:12 product 0 8');
	$all = array_merge(array('ai product 0 0', 'claude product 0 0', 'agent:5 product 0 0', 'model:12 product 0 0', 'mcp:7 product 0 0', 'mcp:8 product 0 0', 'ai offer 0 0'), $own);
	$lowered = array(true, array_merge($others, array('ai offer 0 0'), $own));

	pg_assert_same(array(true, $all), $ran['held'], 'a write that leaves the permission takes nothing back');
	pg_assert_same($lowered, $ran['lowered'], 'the kind that lost its permission, of the assistants of that application; a person\'s and a channel\'s stay');
	pg_assert_same(array(
		'An assistant\'s permission was taken back: Pinegrap AI, "May put a product on or off sale", for the whole site',
		'An assistant\'s permission was taken back: model:12, "May put a product on or off sale", for the whole site',
		'An assistant\'s permission was taken back: mcp:7, "May put a product on or off sale", for the whole site',
	), $ran['log']);
	pg_assert_same($lowered, $ran['given again'], 'a write permission given again comes alone');
	pg_assert_same(array(true, array_merge($others, $own)), $ran['nothing stored']);
	pg_assert_same(array(true, array_merge($others, $own)), $ran['off']);
	pg_assert_same(array(true, array_merge($others, $own)), $ran['deleted']);
	pg_assert_same(array(true, array_values(array_diff($all, array('agent:5 product 0 0')))), $ran['another application']);
	pg_assert_same(array(false, $all), $ran['a user'], 'whoever may not take it back is told');
	pg_assert_true($ran['no table']);
}

// Two assistants on one application, a stop moved in the window of the first:
// "Proposes" is that assistant's alone, "Reads" and "Off" take the write
// permission from both.
function test_standing_leave_a_stop_of_the_window_and_the_other_assistant()
{
	$code = '';

	foreach (array('ws_claude_scopes_of', 'ws_standing_site_card_save', 'ws_standing_site_app', 'ws_standing_site_follow', 'ws_permission_window_kinds', 'ws_permission_window_scopes', 'ws_permission_window_write', 'ws_permission_window_leaves') as $name) {
		$code .= str_replace('mysqli_affected_rows(', 'mysqli_affected(', pg_test_function_source($name)) . "\n";
	}

	$code = preg_replace('/^\s*require_once\([^;]*bootstrap\.php\'\);$/m', '', $code);

	$ran = standing_leave_test_run('define("PG_API_PANEL", true); require_once(PG_FUNCTIONS_DIR . "/includes/fn/api_gate.php"); pg_api_panel_require("scopes");' . "\n" . $code . <<<'PHP'
function ws_ai_config($fresh = false) { return array('app_id' => 40); }
function ws_claude_config($fresh = false) { return array('app_id' => 41); }
function pg_audit_fetch() { return array(); } function pg_audit_record() {}
$agents = array(12 => 40);
$run = function ($moved, $given = array('ai', 'model:12', 'claude'), $scopes = array('offers:write', 'products:write')) use (&$apps, &$leaves, &$people, &$log) {
	$leaves = array(); $log = array(); $apps = array(40 => $scopes, 41 => array('offers:write', 'products:write'));
	foreach ($given as $key) { allow(0, 0, $key, 'product', 1); }
	allow(0, 0, 'model:12', 'offer', 1); allow(3, 0, 'model:12', 'product', 3); allow(0, 8, 'ai', 'product', 3);
	$done = ws_permission_window_write($people[2], array('id' => 40, 'name' => 'App', 'api_key' => 'k'), $moved, api_scope_groups(), 'ada') && ws_permission_window_leaves($people[2], 'ai', $moved);
	return array($done, array_values(array_map(function ($row) { return $row['assistant'] . ' ' . $row['kind'] . ' ' . $row['user_id'] . ' ' . $row['channel_id']; }, $leaves)), count(preg_grep('/was taken back/', $log)));
};
$out['proposes'] = $run(array('products' => 'write'));
$out['reads'] = $run(array('products' => 'read'));
$out['off'] = $run(array('products' => ''));
$out['without asking'] = $run(array('products' => 'alone'), array('model:12', 'claude'));
$out['another permission'] = $run(array('orders' => 'read'));
$out['given again'] = $run(array('products' => 'alone'), array('model:12', 'claude'), array('offers:write', 'products:read'));
PHP
	);

	if ($ran === null) {
		return;
	}

	$rest = array('model:12 offer 0 0', 'model:12 product 3 0', 'ai product 0 8');
	$both = array('model:12 product 0 0', 'claude product 0 0');

	pg_assert_same(array(true, array_merge($both, $rest), 1), $ran['proposes'], 'the write permission stays, and with it the other assistant\'s');
	pg_assert_same(array(true, array_merge(array('claude product 0 0'), $rest), 2), $ran['reads'], 'both lose it, each with its line in the Site Log');
	pg_assert_same(array(true, array_merge(array('claude product 0 0'), $rest), 2), $ran['off']);
	pg_assert_same(array(true, array_merge($both, $rest, array('ai product 0 0')), 0), $ran['without asking']);
	pg_assert_same(array(true, array_merge(array('ai product 0 0'), $both, $rest), 0), $ran['another permission']);
	pg_assert_same(array(true, array_merge(array('claude product 0 0'), $rest, array('ai product 0 0')), 1), $ran['given again'], 'the other assistant\'s does not come back with the write permission');
}

// Every statement that changes an application's scopes or takes the
// application away, by file; a new one is named here with what it calls.
function test_standing_leave_every_writer_of_scopes_takes_it_back()
{
	$follow = '/ws_standing_site_follow\(/';
	$doors = array(
		'api_settings.php DELETE' => $follow,
		'api_settings.php UPDATE' => $follow,
		'includes/api/device_switch.php UPDATE' => $follow,
		'includes/fn/assistant_permission.php UPDATE' => $follow,
		'includes/workspace/assistants_permission_save.php UPDATE' => $follow,
		// The documentation screen's credential of 15 minutes.
		'api_docs.php DELETE' => '/Temporary credential for the documentation screen/',
		'includes/api/maintenance.php DELETE' => null,
		// Its list is the outgoing secret, no scope.
		'includes/api/keys.php UPDATE' => '/api_secret_hash = /',
	);
	$found = array();

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS)) as $file) {
		if (($file->getExtension() !== 'php') || (strpos($source = (string) file_get_contents($file->getPathname()), 'api_apps') === false)) {
			continue;
		}

		$name = str_replace('\\', '/', substr($file->getPathname(), strlen(PG_FUNCTIONS_DIR) + 1));
		preg_match_all('/\b(UPDATE|DELETE FROM|REPLACE INTO)\s+`?api_apps\b`?(.*?)\)?;\s*$/ms', $source, $statements, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

		foreach ($statements as $statement) {
			// A list of columns put together elsewhere counts as one with scopes.
			if (($statement[1][0] === 'UPDATE') && !preg_match('/\bscopes`?\s*=|^\s+SET\s*["\']\s*\./', $statement[2][0])) {
				continue;
			}

			$door = $name . ' ' . strtok($statement[1][0], ' ');
			$found[] = $door;
			$calls = $doors[$door] ?? null;

			if ($calls !== null) {
				pg_assert_same(1, preg_match($calls, substr($source, $statement[0][1], 2500)), $door);
			}
		}
	}

	$known = array_keys($doors);
	sort($known);
	sort($found);
	pg_assert_same($known, $found, 'a new writer of an application\'s scopes takes the standing permission back too');
}

// Another application takes the site's permission back at each save that
// chooses one, whatever it may do; the assistants left on theirs keep it.
function test_standing_leave_the_sites_goes_with_another_application()
{
	$code = '';

	foreach (array('ws_standing_site_card_save', 'ws_standing_site_app', 'ws_standing_site_apps', 'ws_standing_site_name_off', 'ws_standing_site_moved', 'ws_claude_settings_app_checked',
		'ws_claude_settings_save', 'ws_ai_settings_write', 'ws_agent_save', 'ws_mcp_agent_settings_save') as $name) {
		$code .= pg_test_function_source($name) . "\n";
	}

	$code = preg_replace('/^\s*require_once\([^;]*\);$/m', '', $code);

	$ran = standing_leave_test_run($code . <<<'PHP'
class form { public $said = array(); function add_notice($text) { $this->said[] = $text; } function add_error($text) { $this->said[] = 'error ' . $text; } }
function h($text) { return htmlspecialchars((string) $text); }
function stored($column, $else) { foreach (array_reverse($GLOBALS['sql_ran']) as $sql) { if (preg_match("/\b" . $column . " = '([^']*)'/", $sql, $m)) { return $m[1]; } } return $else; }
function ws_ai_config($fresh = false) { return array('app_id' => (int) stored('ws_ai_app_id', 40), 'license_set' => false); }
function ws_claude_config($fresh = false) { return array('app_id' => (int) stored('ws_claude_app_id', 41)); }
function ws_claude_app($id) { return array('id' => $id); }
function ws_claude_key_narrow_write() { return true; }
function ws_agent_hourly_max($agent) { return 1; }
function ws_agent_role_key($role) { return ''; }
function ws_agent_duty_clean($duty) { return ''; }
function ws_agent_door_error_clears($current, $values, $sealed) { return false; }
function ws_model_hold_clears($current, $values, $sealed) { return false; }
function ws_agent($id) { return array('name' => 'Model ' . $id); }
function ws_mcp_server($id) { return array('id' => $id, 'alias' => 'depot', 'agent_tool' => stored('agent_tool', ($id === 8) ? 'chat' : '')); }
function ws_mcp_servers($fresh = false) { return array(); }
function ws_mcp_agent_on($server) { return $server['agent_tool'] !== ''; }
function ws_mcp_agent_ready() { return true; }
function ws_mcp_agent_preamble_save($server, $post) {}
function ws_mcp_agent_candidates($server) { return array('chat' => 1); }
function ws_mcp_can_approve($server) { return false; }
$run = function ($save) use (&$leaves, &$agents, &$sql_ran, &$log, &$people) {
	$leaves = array(); $agents = array(5 => 42, 12 => 40); $sql_ran = array(); $log = array();
	foreach (array('ai', 'claude', 'agent:5', 'model:12', 'mcp:7') as $key) { allow(0, 0, $key, 'product', 1); }
	allow(0, 0, 'ai', 'offer', 1); allow(3, 0, 'ai', 'product', 3); allow(3, 0, 'claude', 'product', 3); allow(0, 8, 'agent:5', 'product', 3);
	$form = new form();
	$said = (string) $save($people[1], $form);
	$left = array(); foreach ($leaves as $row) { $left[] = $row['assistant'] . ' ' . $row['kind'] . ' ' . $row['user_id'] . ' ' . $row['channel_id']; }
	$taken = count(array_filter($log, function ($line) { return strpos($line, 'taken back') !== false; }));
	return array($left, $taken, array_values(array_filter(array_merge($form->said, array($said)), function ($line) { return strpos($line, 'taken back') !== false; })));
};
$ai = function ($app, $enabled = true) { return function ($viewer, $form) use ($app, $enabled) { ws_ai_settings_write(array('enabled' => $enabled, 'app_id' => $app), $form, 'strlen', $viewer); }; };
$claude = function ($app) { return function ($viewer) use ($app) { return ws_claude_settings_save(array('enabled' => false, 'app_id' => $app, 'routine_url' => null, 'token' => '', 'token_clear' => false), $viewer)['standing']; }; };
$agent = function ($id, $app) { return function ($viewer) use ($id, $app) {
	$values = array_fill_keys(array('kind', 'handle', 'name', 'provider', 'model', 'status', 'door_kind', 'door_url', 'wake_note'), 'x') + array('wake_every' => 0, 'app_id' => $app);
	$said = ''; ws_agent_save($viewer, $values, array('id' => $id, 'wake_every' => 0), null, null, $said); return $said; }; };
$mcp = function ($tool) { return function ($viewer, $form) use ($tool) { ws_mcp_agent_settings_save(array('id' => 7, 'alias' => 'shop', 'agent_tool' => ''), array('chat' => 'auto'), $form, array('mcp_agent_tool' => $tool), $viewer); }; };
$out['ai'] = $run($ai(50)); $out['ai none'] = $run($ai(0)); $out['ai same'] = $run($ai(40, false));
$out['claude'] = $run($claude(50)); $out['claude same'] = $run($claude(41));
$out['agent'] = $run($agent(5, 50)); $out['agent same'] = $run($agent(5, 42)); $out['model'] = $run($agent(12, 50));
$out['server'] = $run($mcp('chat')); $out['server same'] = $run($mcp(''));
PHP
	);

	if ($ran === null) {
		return;
	}

	$all = array('ai product 0 0', 'claude product 0 0', 'agent:5 product 0 0', 'model:12 product 0 0', 'mcp:7 product 0 0', 'ai offer 0 0', 'ai product 3 0', 'claude product 3 0', 'agent:5 product 0 8');
	$expect = function ($taken, $names) use ($all) {
		return array(array_values(array_diff($all, $taken)), count($taken), $taken ? array('The application changed, so what was allowed without asking was taken back: ' . $names . '.') : array());
	};
	$ai = $expect(array('ai product 0 0', 'mcp:7 product 0 0', 'ai offer 0 0'), 'Pinegrap AI, @depot');

	pg_assert_same($ai, $ran['ai'], 'with the servers that work through it; a person\'s own and the others stay');
	pg_assert_same($ai, $ran['ai none'], 'no application chosen');
	pg_assert_same($expect(array('claude product 0 0'), 'Claude'), $ran['claude']);
	pg_assert_same($expect(array('agent:5 product 0 0'), 'Shop robot'), $ran['agent'], 'a channel\'s own stays');
	pg_assert_same($expect(array('model:12 product 0 0'), 'Model 12'), $ran['model']);
	pg_assert_same($expect(array('mcp:7 product 0 0'), '@depot'), $ran['server'], 'a server that answers itself works through no application');

	foreach (array('ai same', 'claude same', 'agent same', 'server same') as $same) {
		pg_assert_same($expect(array(), ''), $ran[$same], $same . ': nothing is taken back or said');
	}
}

// A permission window sent along with another choice of application is not
// written: it was drawn for the one before.
function test_standing_leave_a_window_is_of_its_application()
{
	$save = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/settings/workspace_assistants.save.php');
	$loop = strpos($save, 'foreach ($ws_permissions as $ws_permission) {');
	$check = strpos($save, "ws_permission_window_subject(\$ws_permission[0]['key'])['app']['id']", (int) $loop);

	pg_assert_true(($loop !== false) && (strpos($save, 'ws_ai_settings_write(') < $loop) && (strpos($save, 'ws_agents_settings_write(') < $loop), 'the choices are written first');
	pg_assert_true(($check !== false) && ($check < strpos($save, 'ws_permission_window_save(', (int) $loop)), 'and the window is read against them');
}

// Every function that writes which application an assistant works through, by
// file; a new one is named here and does the same.
function test_standing_leave_every_choice_of_application_takes_it_back()
{
	$found = array();

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS)) as $file) {
		$name = str_replace('\\', '/', substr($file->getPathname(), strlen(PG_FUNCTIONS_DIR) + 1));

		// The upgrade steps lay the columns down.
		if (($file->getExtension() !== 'php') || preg_match('#^(install|includes/migrations)/#', $name)) {
			continue;
		}

		$source = (string) file_get_contents($file->getPathname());

		if (!preg_match('/ws_ai_app_id|ws_claude_app_id|agent_tool|ws_agents/', $source)) {
			continue;
		}

		// A list of columns put together elsewhere counts as one with the application.
		preg_match_all('/\b(?:ws_ai_app_id|ws_claude_app_id|agent_tool)`?\s*=\s*(?:\'"|\?|\d)|UPDATE\s+`?ws_agents`?\s+SET\s*(?:["\']\s*\.|[^;]*?\bapp_id`?\s*=[^;]*?\bWHERE\b)/', $source, $writes, PREG_OFFSET_CAPTURE);

		foreach ($writes[0] as $write) {
			$start = (int) strrpos(substr($source, 0, $write[1]), "\nfunction ");
			$body = substr($source, $start, (int) (strpos($source, "\n}\n", $start) ?: strlen($source)) - $start);
			$door = $name . ' ' . (preg_match('/^\nfunction (\w+)/', $body, $match) ? $match[1] : '');
			$found[] = $door;
			$read = strpos($body, 'ws_standing_site_apps()');
			$moved = strpos($body, 'ws_standing_site_moved(');
			pg_assert_true(($read !== false) && ($moved !== false) && ($start + $moved > $write[1]), $door);
		}
	}

	sort($found);
	pg_assert_same(array(
		'includes/workspace/agents.php ws_agent_save',
		'includes/workspace/ai.php ws_ai_key_post',
		'includes/workspace/ai.php ws_ai_settings_write',
		'includes/workspace/claude.php ws_claude_key_post',
		'includes/workspace/claude.php ws_claude_settings_save',
		'includes/workspace/mcp_agent.php ws_mcp_agent_settings_save',
	), $found, 'a new writer of the choice takes the standing permission back too');
}

// Nobody but a person writes the table: no file of the API or the MCP door
// names it or the functions that write it.
function test_standing_leave_no_application_writes_it()
{
	$writers = array();

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS)) as $file) {
		if (($file->getExtension() === 'php') && preg_match('/ws_standing_(give|allow|take_back|site_card_save)\(|(INTO|UPDATE|DELETE FROM) ws_standing_leaves/', (string) file_get_contents($file->getPathname()))) {
			$writers[] = str_replace('\\', '/', substr($file->getPathname(), strlen(PG_FUNCTIONS_DIR) + 1));
		}
	}

	sort($writers);
	pg_assert_same(array(
		'includes/fn/assistant_panel_context.php', 'includes/fn/user_write.php', 'includes/settings/workspace_assistants.save.php', 'includes/workspace/actions.php',
		'includes/workspace/assistants_permission_save.php', 'includes/workspace/channel_agents_panel.php', 'includes/workspace/standing_leave.php', 'includes/workspace/standing_site_card.php',
	), $writers);
	pg_assert_contains('ws_change_row_asks_always($change) || ws_agent_undo_asked($change)', pg_test_function_source('ws_api_proposal_decision_gate'), 'a connection presses no such card, allowed for good or not');
}

// A deleted account's and an erased person's rows go, given to them or by them.
function test_standing_leave_goes_with_its_person()
{
	pg_assert_same("DELETE FROM ws_standing_leaves WHERE user_id = '7' OR given_by = '7'", pg_user_doors_close_queries(7)['ws_standing_leaves'] ?? '');

	foreach (array('agents.php', 'mcp.php', 'threads.php') as $file) {
		pg_assert_contains('ws_standing_forget(', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file), $file);
	}
}

function test_standing_leave_the_press_and_the_question_are_each_at_one_place()
{
	$gives = array();
	$asks = array();

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR . '/includes', FilesystemIterator::SKIP_DOTS)) as $file) {
		if ($file->getExtension() !== 'php') {
			continue;
		}

		$source = (string) file_get_contents($file->getPathname());

		if (preg_match('/(?<!function )ws_standing_allow\(/', $source)) {
			$gives[] = $file->getFilename();
		}

		if (strpos($source, "'as_allowed' =>") !== false) {
			$asks[] = $file->getFilename();
		}
	}

	pg_assert_same(array('actions.php'), $gives, 'a press on the card alone gives one');
	pg_assert_same(array('standing_leave.php'), $asks, 'asked only to know whether the button is shown');
	pg_assert_same(1, substr_count((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/standing_leave.php'), "'as_allowed'"));
	pg_assert_same(1, substr_count(pg_test_function_source('ws_standing_offer_place'), "'as_allowed'"), 'and never where a change is let through');
}

function test_standing_leave_never_covers_a_file()
{
	// A file a save deletes for good is asked of a person every time.
	pg_assert_same(array('offer', 'product'), (function ($kinds) { sort($kinds); return $kinds; })(array_keys(ws_change_standing_kinds())));

	foreach (ws_change_standing_kinds() as $type => $field) {
		foreach (array('form', 'file', 'image', 'images', 'image_name') as $name) {
			pg_assert_false(($type === $name) || in_array($name, (array) $field, true), $type . ' ' . $name);
		}
	}
}
