<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Site keeper's plan asked of an application agent
 * (includes/workspace/site_keeper_plan_queue.php): which request is such a
 * question, how long it waits, what a person is told, what the agent is
 * offered and what it cannot do, and that a replaced question writes nothing.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan_queue.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_ready.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_screen.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/php_run.php');

function site_keeper_plan_queue_test_row($set = array())
{
	return $set + array('id' => 5, 'agent' => 'agent:4', 'message_id' => 0, 'status' => 'queued', 'error' => '', 'claimed_at' => 0, 'created_at' => 1000,
		'ai_state' => '{"keeper_plan":{"duties":[{"key":"a1","text":"Watch","ready":""}],"report_to":["a@b.example"],"channel":3}}');
}

function test_site_keeper_plan_queue_which_request_is_a_question()
{
	$asked = ws_keeper_question_of(site_keeper_plan_queue_test_row());

	pg_assert_same(array('a1', 3), array($asked['duties'][0]['key'], $asked['channel']));
	pg_assert_same(null, ws_keeper_question_of(site_keeper_plan_queue_test_row(array('message_id' => 8))), 'a message\'s request');
	pg_assert_same(null, ws_keeper_question_of(site_keeper_plan_queue_test_row(array('agent' => 'ai'))));
	pg_assert_same(null, ws_keeper_question_of(site_keeper_plan_queue_test_row(array('ai_state' => '{"wake":{"note":"keeper_plan"}}'))), 'a wake');
	pg_assert_same(null, ws_keeper_question_of(site_keeper_plan_queue_test_row(array('ai_state' => null))), 'replaced');
	pg_assert_same(null, ws_keeper_question_of(null));
}

function test_site_keeper_plan_queue_a_question_waits_a_day()
{
	$row = site_keeper_plan_queue_test_row();

	pg_assert_same(true, ws_keeper_question_waits($row, 1000 + 86399));
	pg_assert_same(false, ws_keeper_question_waits($row, 1000 + 86400));
	pg_assert_same(true, ws_keeper_question_waits(array('status' => 'running') + $row, 2000));
	pg_assert_same(false, ws_keeper_question_waits(array('status' => 'cancelled') + $row, 2000));
	pg_assert_same(false, ws_keeper_question_waits(null, 2000));

	pg_assert_same('', ws_keeper_question_ended_said($row, 2000), 'it waits');
	pg_assert_same('', ws_keeper_question_ended_said(array('status' => 'answered') + $row, 2000), 'it gave a plan');
	pg_assert_contains('No time', ws_keeper_question_ended_said(array('status' => 'failed', 'error' => 'No time') + $row, 2000));
	pg_assert_true(ws_keeper_question_ended_said($row, 1000 + 86400) !== '', 'nobody came');
	pg_assert_same('', ws_keeper_question_ended_said($row, 1000 + 2 * 86400), 'an old one is told no more');
}

function test_site_keeper_plan_queue_the_screen_waits()
{
	$all = array('ready' => true, 'open' => true, 'offered' => true);
	$view = function ($asked, $step) use ($all) {
		return ws_keeper_screen_view($all + (($asked === null) ? array() : array('asked' => $asked)), null, $step);
	};

	pg_assert_same(array('waiting', 'waiting', '1', '2'), array($view(true, ''), $view(true, '3'), $view(true, '1'), $view(true, '2')));
	pg_assert_same(array('2', '2', '1', 'empty'), array($view(false, '3'), $view(false, '2'), $view(false, '1'), $view(false, '')), 'it gave none');
	pg_assert_same(array('1', 'empty'), array($view(null, '3'), $view(null, '')));
}

// What an agent cannot do is said before it is chosen: every ready duty is
// placed, and none it is offered needs what no route gives.
function test_site_keeper_plan_queue_what_an_agent_cannot_do()
{
	$all = array_keys(ws_keeper_ready_duties());

	pg_assert_same(array(), array_diff($all, ws_keeper_outside_ready_not(array())), 'a new ready duty is placed in ws_keeper_outside_ready_not()');
	pg_assert_same(array('watch_site', 'watch_security', 'comments', 'mend_pages', 'news'), ws_keeper_outside_ready_not(array('order', 'form', 'page', 'product', 'task')));
	pg_assert_true(in_array('orders', ws_keeper_outside_ready_not(array('product')), true), 'its key reads no order');

	$types = array('page' => array('tag' => 'page'), 'task' => array('tag' => 'task'), 'note' => array('tag' => ''), 'calendar_event' => array('tag' => 'calendar_event'), 'comment' => array('tag' => ''));
	$row = function ($kinds) {
		return array('kinds' => array_fill_keys($kinds, array('update')));
	};
	pg_assert_same(true, ws_keeper_outside_area('page_info', $row(array('page')), $types, array('page' => '')));
	pg_assert_same(false, ws_keeper_outside_area('page_info', $row(array('page')), $types, array('order' => '')));
	pg_assert_same(false, ws_keeper_outside_area('comments', $row(array('comment')), $types, array('page' => '')), 'no route gives one');
	pg_assert_same(false, ws_keeper_outside_area('workspace', $row(array('task', 'note', 'calendar_event')), $types, array('calendar_event' => '')));
	pg_assert_same(false, isset(ws_keeper_outside_given()['task']));
}

// The answer is judged before the request is closed, and the request is
// closed before anything is kept.
function test_site_keeper_plan_queue_a_replaced_question_writes_nothing()
{
	$answer = pg_test_function_source('ws_keeper_question_answer');
	$facts = pg_test_function_source('ws_keeper_question_facts');
	$order = function ($text, $calls) {
		$at = array_map(function ($call) use ($text) {
			return strpos($text, $call);
		}, $calls);
		$sorted = $at;
		sort($sorted);

		pg_assert_false(in_array(false, $at, true));
		pg_assert_same($sorted, $at);
	};

	$order($answer, array('ws_keeper_question_facts(', 'ws_keeper_ask_parse(', 'ws_keeper_plan_cut_new(', 'api_dry_run_stop(', 'ws_keeper_question_write('));
	$order(pg_test_function_source('ws_keeper_question_write'), array('"START TRANSACTION"', 'ws_keeper_question_close(', 'ws_site_keeper_create(', 'ws_keeper_propose(', '"COMMIT"'));
	pg_assert_contains("((int) \$last['id'] !== (int) \$row['id'])", $facts, 'the newest alone');
	pg_assert_contains('ws_site_keeper_may($viewer)', $facts);
	pg_assert_contains('ws_site_keeper_assistant_refusal(', $facts);
	pg_assert_false(strpos($answer, 'ws_keeper_allow('), 'nothing is allowed by it');
}

/**
 * Runs ws_keeper_question_write() and what it calls against a database that
 * can undo, in a process of its own. W::$fails is a piece of the statement
 * the database refuses, W::$deadlock has it end the transaction too.
 */
function site_keeper_plan_queue_test_write($script)
{
	$world = <<<'PHP'
namespace Question;
class db { public static $con = null; }
class W { public static $pdo; public static $hit = 0; public static $fails = ''; public static $deadlock = false; public static $throws = false; public static $refused = 0; public static $open = 0; public static $begun = 0; }
W::$pdo = pg_test_sqlite();
W::$pdo->exec("CREATE TABLE ws_ai_requests (id INTEGER PRIMARY KEY, agent TEXT, status TEXT, error TEXT DEFAULT '', answered_at INTEGER DEFAULT 0, claimed_at INTEGER DEFAULT 0)");
W::$pdo->exec("CREATE TABLE ws_site_keepers (id INTEGER PRIMARY KEY AUTOINCREMENT, living INTEGER NULL UNIQUE, state TEXT, assistant TEXT, permission TEXT NULL, share INTEGER NOT NULL DEFAULT 30, updated_by INTEGER, updated_at INTEGER)");
function run($sql, $params = array()) {
	if ((W::$fails !== '') && (strpos($sql, W::$fails) !== false)) { if (W::$deadlock && W::$open) { W::$pdo->exec('ROLLBACK'); W::$open = 0; } return false; }
	if (strpos($sql, 'START TRANSACTION') === 0) { if (W::$open) { W::$pdo->exec('COMMIT'); } W::$pdo->exec('BEGIN'); W::$open = 1; W::$begun++; return true; }
	if (($sql === 'COMMIT') || ($sql === 'ROLLBACK')) { if (W::$open) { W::$pdo->exec($sql); } W::$open = 0; return true; }
	try { $done = W::$pdo->prepare(str_replace('IF(claimed_at = 0, ?, claimed_at)', 'CASE WHEN claimed_at = 0 THEN ? ELSE claimed_at END', $sql)); $done->execute($params); } catch (\PDOException $error) { return false; }
	W::$hit = $done->rowCount();
	return true;
}
function db($sql) { if (!run($sql)) { throw new \Exception('down'); } return true; }
function db_q($sql, $params = array()) { if (!run($sql, array_values($params))) { W::$refused++; return false; } return true; }
function pg_db_refused() { return W::$refused; }
function pg_error_throws($set = null) { if ($set !== null) { W::$throws = $set; } return W::$throws; }
function mysqli_affected_rows($con) { return W::$hit; }
function mysqli_error($con) { return 'refused'; }
function mysqli_query($con, $sql) { return run($sql); }
function error_log($line) {}
function lang($text) { return $text; }
function rows($sql) { return W::$pdo->query($sql)->fetchAll(\PDO::FETCH_ASSOC); }
function keeper() { $rows = rows('SELECT * FROM ws_site_keepers WHERE living = 1'); return $rows ? $rows[0] : null; }
function ws_site_keeper_create($viewer, $assistant, $now) { return array('ok' => db_q("INSERT INTO ws_site_keepers (living, state, assistant) VALUES (1, 'set_up', ?)", array($assistant)), 'error' => 'no keeper'); }
function ws_site_keeper_offered() { return true; }
function ws_keeper_plan($plan) { return $plan; }
function ws_keeper_plan_difference($old, $new) { return array(); }
function ws_keeper_permission_open($viewer) { return array('keeper' => isset($GLOBALS['stale']) ? $GLOBALS['stale'] : keeper(), 'error' => ''); }
function ws_keeper_permission($keeper) { $kept = json_decode((string) ($keeper['permission'] ?? ''), true); return $kept ?: array('rev' => 0, 'allowed' => null, 'proposed' => null); }
function ws_keeper_permission_propose($keeper, $plan, $by, $now) { return array('allowed' => null, 'proposed' => array('mark' => 'm', 'plan' => $plan)); }
function ws_site_keeper_wakes_drop($id, $keys, $by, $now) { db("UPDATE ws_site_keepers SET updated_at = updated_at WHERE id = -1"); }
function fresh($keeper = false) {
	W::$fails = ''; W::$deadlock = false; W::$begun = 0; unset($GLOBALS['stale']);
	W::$pdo->exec('DELETE FROM ws_ai_requests'); W::$pdo->exec('DELETE FROM ws_site_keepers');
	W::$pdo->exec("INSERT INTO ws_ai_requests (id, agent, status) VALUES (5, 'agent:4', 'running')");
	if ($keeper) { ws_site_keeper_create(array(), 'agent:4', 1); }
}
function answer($create = true) { return ws_keeper_question_write(array('id' => 5, 'agent' => 'agent:4'), array('id' => 1), array('duties' => array('a')), $create, 2000); }
function stands() {
	$row = rows('SELECT status, error FROM ws_ai_requests')[0]; $keeper = keeper();
	return array($row['status'], $row['error'], $keeper !== null, $keeper && (ws_keeper_permission($keeper)['proposed'] !== null));
}
PHP;
	$out = pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir); define("PG_TEST_RUNNER", true); define("WS_KEEPER_PERMISSION_VERSION", 1);
		require ' . var_export(__DIR__ . '/helpers/sqlite.php', true) . '; require ' . var_export(__DIR__ . '/helpers/function_text.php', true) . ';
		class_alias("PDO", "Question\\PDO");
		eval(' . var_export($world, true) . ');
		pg_test_functions_define(array("includes/workspace/site_keeper_plan_queue.php" => array("ws_keeper_question_write", "ws_keeper_question_close"),
			"includes/workspace/site_keeper_permission.php" => array("ws_keeper_propose", "ws_keeper_permission_write")), "Question", function ($code) { return preg_replace("~require_once\([^;]*\);~", "", $code); });
		eval(' . var_export('namespace Question; $out = array(); ' . $script . ' echo json_encode($out);', true) . ');');

	pg_assert_false(is_array($out) && isset($out['error']), substr((string) json_encode($out['error'] ?? ''), 0, 900));

	return $out;
}

function test_site_keeper_plan_queue_the_answer_and_the_close_stand_together()
{
	$out = site_keeper_plan_queue_test_write('
		fresh(); $out["new"] = array(answer(), stands(), W::$begun, W::$throws); $out["twice"] = array(answer(), stands(), rows("SELECT COUNT(*) AS n FROM ws_site_keepers")[0]["n"]);
		fresh(true); $out["living"] = array(answer(false), stands(), W::$begun);
		foreach (array("keeper" => "INSERT INTO ws_site_keepers", "proposal" => "SET permission", "wakes" => "WHERE id = -1", "close" => "status = ?", "commit" => "COMMIT") as $name => $fails) {
			foreach (array(false, true) as $deadlock) {
				fresh(); W::$fails = $fails; W::$deadlock = $deadlock;
				$first = array(answer(), stands(), W::$throws);
				W::$fails = "";
				$out["fails"][$name . ($deadlock ? " deadlock" : "")] = array($first, answer(), stands());
			}
		}');

	if ($out === null) {
		return;
	}

	$whole = array('answered', '', true, true);
	pg_assert_same(array('', $whole, 1, false), $out['new'], 'one transaction, none begun inside it');
	pg_assert_same(array('closed', $whole, 1), array($out['twice'][0], $out['twice'][1], (int) $out['twice'][2]), 'of two answers one is taken');
	pg_assert_same(array('', $whole, 1), $out['living']);

	foreach ($out['fails'] as $name => $case) {
		pg_assert_same(array(array('failed', array('running', '', false, false), false), '', $whole), $case, $name . ': open and nothing written, then the same answer is taken');
	}
}

// A keeper somebody changed in between: the question ends and says why.
function test_site_keeper_plan_queue_a_refused_proposal_closes_with_its_reason()
{
	$out = site_keeper_plan_queue_test_write('fresh(true); $GLOBALS["stale"] = array("state" => "paused") + keeper(); $out = array(answer(false), stands());');

	if ($out !== null) {
		pg_assert_same(array('', array('answered', 'The Site keeper has changed in the meantime. Look again.', true, false)), $out);
	}
}

/**
 * ws_site_keeper_agent_refusal() as it stands in the source, with the site
 * answered by $world: agent, marked, owner (role, disabled), passed.
 */
function site_keeper_plan_queue_test_refusal($world)
{
	if (!function_exists('PgKeeperAgentTest\ws_site_keeper_agent_refusal')) {
		eval('namespace PgKeeperAgentTest; class S { public static $w; } ' . pg_test_function_source('ws_site_keeper_agent_refusal') . '
			function lang($text) { return $text; }
			function ws_assist_agent_row($key) { return S::$w["agent"] ? array("id" => 4, "app_id" => 3) : null; }
			function ws_agent_asked_only($id) { return S::$w["marked"]; }
			function ws_claude_app($id) { return array("owner_user_id" => 7); }
			function ws_change_viewer_for_id($id) { return S::$w["owner"] ? array("id" => 7, "role" => S::$w["owner"][0]) : null; }
			function pg_user_id_is_disabled($id) { return S::$w["owner"][1]; }
			function ws_agent_test_passed($agent) { return S::$w["passed"]; }');
	}

	\PgKeeperAgentTest\S::$w = $world + array('agent' => true, 'marked' => true, 'owner' => array(0, false), 'passed' => true);

	return \PgKeeperAgentTest\ws_site_keeper_agent_refusal('agent:4');
}

function test_site_keeper_plan_queue_which_agent_can_be_the_keeper()
{
	pg_assert_same('', site_keeper_plan_queue_test_refusal(array()));
	pg_assert_same('', site_keeper_plan_queue_test_refusal(array('owner' => array(2, false))));
	pg_assert_contains('not active', site_keeper_plan_queue_test_refusal(array('agent' => false)));
	pg_assert_contains('Works only on what it is asked', site_keeper_plan_queue_test_refusal(array('marked' => false)));
	pg_assert_contains('not on the staff', site_keeper_plan_queue_test_refusal(array('owner' => array(3, false))));
	pg_assert_contains('not on the staff', site_keeper_plan_queue_test_refusal(array('owner' => array(0, true))));
	pg_assert_contains('not on the staff', site_keeper_plan_queue_test_refusal(array('owner' => null)));
	pg_assert_contains('security test', site_keeper_plan_queue_test_refusal(array('passed' => false)));
}
