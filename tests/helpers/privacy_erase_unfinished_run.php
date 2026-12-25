<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs pg_privacy_erase_run() over a site kept in an array, with every entry
 * of pg_privacy_erase_tables() made to fail in turn, finishes each erasure
 * and prints what happened as JSON. The functions are read from their files
 * and declared in a namespace, where stand-ins take the place of the db()
 * family. A process of its own, because the test runner has the real ones.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgPrivacyEraseUnfinished {

if (PHP_SAPI !== 'cli') {
	exit;
}

$root = dirname(dirname(__DIR__)) . '/pinegrap';
define('PG_FUNCTIONS_DIR', $root);

class state
{
	/** @var array entry => rows of the person */
	public static $rows = array();
	/** @var array config_text name => value */
	public static $kept = array();
	/** @var string the entry that fails, and how */
	public static $fail = '';
	public static $how = 'query';
	/** @var string[] what was written, in order */
	public static $done = array();
	/** @var string[] statements of db() */
	public static $sql = array();
	public static $throws = false;
	public static $refused = 0;
	public static $log = array();
}

// --- stand-ins ---------------------------------------------------------------

function key_of($table, array $find)
{
	foreach (pg_privacy_erase_tables() as $key => $spec) {
		if ((($spec['table'] ?? $key) === $table) && ($spec['find'] === $find)) {
			return $key;
		}
	}
}

function pg_privacy_erase_where(array $find, array $scope, $table = '') { return '[' . key_of($table, $find) . ']'; }
function key_in($where) { return preg_match('/\[(\w+)\]/', $where, $m) ? $m[1] : ''; }
function db_value($sql) { return state::$rows[key_in($sql)] ?? 0; }
function db($sql) { state::$sql[] = $sql; return true; }
function db_items($sql) { return array_map(function ($name, $value) { return array('name' => $name, 'value' => $value); }, array_keys(state::$kept), state::$kept); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function error_log($text) { state::$log[] = $text; }
function pg_schema_has($table, $column = null) { return true; }
function pg_error_throws($set = null) { $was = state::$throws; state::$throws = ($set === null) ? $was : (bool) $set; return $was; }
function pg_db_refused() { return state::$refused; }
function pg_config_text_save($name, $value) { if ($value === '') { unset(state::$kept[$name]); } else { state::$kept[$name] = $value; } return true; }
function _pg_privacy_erase_apply_webhook_queue($where, array $fields, array $scope, $name) { step('webhook_queue:step'); }
function _pg_privacy_erase_unproven_requests(array $scope) { step('privacy_requests:step'); }
function pg_consent_log_erasure(array $scope, array $marks) { step('consent_log:step'); }

function step($key)
{
	if (state::$fail === $key) {
		if (state::$how === 'refused') {
			state::$refused++;
			return;
		}

		throw (state::$how === 'error') ? new \Error('Call to undefined function x()') : new \RuntimeException('Query failed. Dora dora@example.com');
	}

	state::$done[] = $key;
}

function _pg_privacy_erase_write($table, $where, array $fields, $name)
{
	if (strpos($where, '1 = 0') !== false) {
		if ((state::$fail === key_in($where)) && (state::$how === 'error')) {
			throw new \Error('Call to undefined function x()');
		}

		return;
	}

	$key = key_in($where);
	step($key);
	$spec = pg_privacy_erase_tables()[$key];

	if ($spec['action'] === 'delete') {
		state::$rows[$key] = 0;
	}
}

// --- the product's functions -------------------------------------------------

foreach (array(
	'privacy.php' => array('pg_privacy_erase_tables', 'pg_privacy_erase_run', 'pg_privacy_erase_labels', 'pg_privacy_erase_audit_entry'),
	'privacy_erase_state.php' => null,
) as $file => $names) {
	$source = str_replace("\r\n", "\n", (string) file_get_contents($root . '/includes/fn/' . $file));

	if ($names === null) {
		preg_match_all('/^function (\w+)\(/m', $source, $found);
		$names = $found[1];
	}

	foreach ($names as $name) {
		preg_match('/^function ' . $name . '\(.*?^\}$/ms', $source, $match);
		eval('namespace ' . __NAMESPACE__ . '; use stdClass; ' . preg_replace('/^\s*require_once\(.*$/m', '', $match[0]));
	}
}

// An entry without a table calls its function by the name.
foreach (pg_privacy_erase_tables() as $key => $spec) {
	if (isset($spec['files'])) {
		eval('namespace { function ' . $spec['files'] . '($list, $apply) { return pg_test_erase_files(\'' . $key . '\', $apply); } }');
	}
}

// --- the runs ----------------------------------------------------------------

function fresh()
{
	foreach (pg_privacy_erase_tables() as $key => $spec) {
		state::$rows[$key] = 2;
	}

	state::$kept = state::$done = state::$log = state::$sql = array();
	state::$fail = '';
	state::$how = 'query';
}

function scope()
{
	return array('tokens' => array('t1'), 'contact_ids' => array(7), 'user_ids' => array(9), 'order_ids' => array(3, 4), 'phones' => array('123'), 'meant' => null, 'public_addresses' => array());
}

/** One press: what is kept is read back, as another request would. */
function press($answer = null, $request = 5)
{
	$works = pg_privacy_erase_left_works();
	$work = $works ? reset($works) : pg_privacy_erase_work();
	$scope = pg_privacy_erase_scope_kept(scope(), $work);
	$scope['work'] = $work;
	$work->steps = pg_privacy_erase_steps($scope, array());
	pg_privacy_erase_start($work, $scope, array('answer' => $answer), 1, $request);
	state::$done = array();
	$tables = pg_privacy_erase_run($scope, true);
	$entry = pg_privacy_erase_audit_entry($scope, $tables);
	pg_privacy_erase_close($work);

	return array('work' => $work, 'entry' => $entry, 'done' => state::$done, 'sql' => state::$sql, 'log' => state::$log);
}

function counts(array $entry)
{
	return array('deleted' => $entry['deleted'], 'anonymised' => $entry['anonymised']);
}

function sum(array $a, array $b)
{
	foreach ($b as $side => $rows) {
		foreach ($rows as $key => $value) {
			$a[$side][$key] = ($a[$side][$key] ?? 0) + $value;
		}

		ksort($a[$side]);
	}

	return $a;
}

$out = array('entries' => array());
$mails = 0;
$answer = function () use (&$mails) { $mails++; return true; };
$tables = pg_privacy_erase_tables();
$steps = array('webhook_queue:step', 'privacy_requests:step', 'consent_log:step');

fresh();
$whole = press($answer);
$out['whole'] = array('mails' => $mails, 'whole' => $whole['work']->whole, 'order' => $whole['done'], 'entry' => array_diff_key($whole['entry'], array('deleted' => 0, 'anonymised' => 0)));
$want = sum(array('deleted' => array(), 'anonymised' => array()), counts($whole['entry']));
$out['whole']['entries'] = count($want['deleted']) + count($want['anonymised']);

foreach (array_merge(array_keys($tables), $steps) as $index => $key) {
	fresh();
	$mails = 0;
	state::$fail = $key;
	state::$how = array('query', 'error', 'refused')[$index % 3];

	$entry = (strpos($key, ':') === false) ? $key : strstr($key, ':', true);
	$mark = ($entry === $key) ? (int) ($tables[$key]['last'] ?? 0) : 2;
	$first = press($answer);
	$row = array('mark' => $mark, 'failed' => $first['work']->failed, 'mails_first' => $mails, 'partial' => $first['entry']['partial'] ?? false, 'left' => $first['entry']['left_sections'] ?? '',
		'kept' => count(state::$kept), 'rollback' => in_array('ROLLBACK', $first['sql'], true), 'said' => implode(' ', $first['log']), 'state' => implode(' ', state::$kept),
		// The marked entries that ran although one before them had failed.
		'beside' => count(array_filter($first['done'], function ($done) use ($tables, $steps) { return !in_array($done, $steps, true) && empty($tables[$done]['last']); })),
		'over' => array_values(array_filter($first['done'], function ($done) use ($tables, $mark) { return (int) ($tables[$done]['last'] ?? 0) > max($mark, 0); })),
		'counted' => isset($first['entry']['deleted'][$key]) || isset($first['entry']['anonymised'][$key]),
		'roots' => array(state::$rows['contacts'], state::$rows['user']));
	state::$fail = '';
	$second = press($answer);
	$row += array('whole' => $second['work']->whole, 'mails' => $mails, 'finished' => $second['entry']['finished'] ?? false, 'counts' => sum(counts($first['entry']), counts($second['entry'])) === $want,
		'left_rows' => array_keys(array_filter(state::$rows, function ($rows, $key) use ($tables) { return ($rows > 0) && ($tables[$key]['action'] === 'delete') && !isset($tables[$key]['files']); }, ARRAY_FILTER_USE_BOTH)));
	$out['entries'][$key] = $row;
}

$out['unmarked'] = count(array_filter($tables, function ($spec) { return empty($spec['last']) && !isset($spec['files']); }));

// The answer that could not be sent, then sent.
fresh();
$first = press(function () { return false; });
$mails = 0;
$second = press($answer);
$out['mail'] = array('failed' => $first['work']->failed, 'requests' => in_array('privacy_requests', $first['done'], true), 'mails' => $mails, 'whole' => $second['work']->whole);

// Gone, and the last section failed: not sent twice.
fresh();
$mails = 0;
state::$fail = 'privacy_requests';
press($answer);
state::$fail = '';
press($answer);
$out['mail']['once'] = $mails;

// A request ended inside a section after it had deleted its rows.
fresh();
state::$rows['watchers'] = 5;
$work = pg_privacy_erase_work();
pg_privacy_erase_start($work, scope(), array(), 1, 0);
pg_privacy_erase_begin($work, 'watchers', 5);
state::$rows['watchers'] = 0;
$again = press(null, 0);
$out['ended'] = array('rows' => $again['entry']['deleted']['watchers'], 'whole' => $again['work']->whole, 'kept' => count(state::$kept));

// The dry run calls every section and says the one that cannot run.
fresh();
state::$fail = 'chat_messages';
state::$how = 'error';
$work = pg_privacy_erase_work();
$scope = scope() + array('work' => $work);
$dry = pg_privacy_erase_run($scope, false);
$out['dry'] = array('cannot' => $work->cannot, 'failed' => $work->failed, 'entries' => count($dry), 'done' => state::$done, 'whole' => $work->whole, 'kept' => count(state::$kept));

// A retention rule's run: its own entries, the finding one last.
fresh();
state::$fail = 'ship_tos';
$work = pg_privacy_erase_work();
$scope = scope() + array('work' => $work);
$tables_done = pg_privacy_erase_run($scope, true, array('ship_tos', 'order_returns', 'shipment_labels', 'orders'));
$left = $work->done;
state::$fail = '';
$next = pg_privacy_erase_work(array('done' => $left));
$scope['work'] = $next;
$out['rule'] = array('failed' => $work->failed, 'first' => array_keys($tables_done), 'second' => array_keys(pg_privacy_erase_run($scope, true, array('ship_tos', 'order_returns', 'shipment_labels', 'orders'))), 'whole' => $next->whole, 'kept' => count(state::$kept));

echo json_encode($out);
}

namespace {
	// What an entry's own function answers: two rows, on each run.
	function pg_test_erase_files($key, $apply)
	{
		if ($apply) {
			\PgPrivacyEraseUnfinished\step($key);
		}

		return 2;
	}
}
