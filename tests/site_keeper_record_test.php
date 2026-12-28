<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Site keeper's record (includes/workspace/site_keeper.php):
 * one a site, also when two presses come at once, its states and the moves
 * between them, who may read and change it, and what its reading endpoint
 * answers. The table is the one the baseline creates, in SQLite.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_card.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/php_run.php');

/**
 * Runs $script with the real site_keeper.php over a table with the columns
 * and the key of the baseline. $admin, $manager and $member are viewers;
 * $offered, $ready and $now are what the site answers.
 *
 * @param string $script fills $out
 * @param bool   $open   WS_SITE_KEEPER_OPEN
 * @return mixed $out, null where PHP cannot be started again
 */
function site_keeper_test_run($script, $open = true)
{
	if (!extension_loaded('pdo_sqlite')) {
		return null;
	}

	$ran = pg_test_php_run('define("WS_SITE_KEEPER_OPEN", ' . ($open ? 'true' : 'false') . ');define("PG_FUNCTIONS_DIR", $pg_dir); require $pg_dir . "/../tests/helpers/sqlite.php";' . "\n" . <<<'PHP'
class db { public static $con = null; public static $hit = 0; }
$offered = true; $house = true; $ready = true; $taken = false; $log = array(); $before_insert = null;
$admin = array('id' => 1, 'role' => 0, 'member' => true); $manager = array('id' => 2, 'role' => 2, 'member' => true); $member = array('id' => 3, 'role' => 3, 'member' => true);
$pdo = pg_test_sqlite();
$pdo->exec("CREATE TABLE ws_site_keepers (id INTEGER PRIMARY KEY AUTOINCREMENT, living INTEGER NULL DEFAULT 1, state TEXT NOT NULL DEFAULT 'set_up',
	assistant TEXT NOT NULL DEFAULT '', permission TEXT NULL, share INTEGER NOT NULL DEFAULT 30, report TEXT NULL, allowed_by INTEGER NOT NULL DEFAULT 0,
	allowed_at INTEGER NOT NULL DEFAULT 0, created_by INTEGER NOT NULL DEFAULT 0, created_at INTEGER NOT NULL DEFAULT 0, updated_by INTEGER NOT NULL DEFAULT 0,
	updated_at INTEGER NOT NULL DEFAULT 0, ended_at INTEGER NOT NULL DEFAULT 0)");
$pdo->exec("CREATE UNIQUE INDEX uq_living ON ws_site_keepers (living)");
function lang($text) { return is_array($text) ? preg_replace_callback('/\{var:(\d)\}/', function ($m) use ($text) { return ((array) $text['vars'])[$m[1] - 1]; }, $text['string']) : $text; }
function pg_schema_has($table) { return $GLOBALS['ready'] && ($table === 'ws_site_keepers'); }
function log_activity($line, $user = '') { $GLOBALS['log'][] = $line; }
function mysqli_affected($con) { return db::$hit; }
function pg_site_keeper_number_taken() { return $GLOBALS['taken']; }
function db_item($sql) { $row = $GLOBALS['pdo']->query($sql)->fetch(PDO::FETCH_ASSOC); return $row ?: ''; }
function db_q($sql, $params = array()) {
	if (is_callable($GLOBALS['before_insert']) && (strpos(ltrim($sql), 'INSERT') === 0)) { $press = $GLOBALS['before_insert']; $GLOBALS['before_insert'] = null; $press(); }
	try { $done = $GLOBALS['pdo']->prepare($sql); $done->execute(array_values($params)); } catch (PDOException $gone) { db::$hit = -1; return false; }
	db::$hit = $done->rowCount(); return true;
}
function ws_ai_license_problem() { return $GLOBALS['offered'] ? '' : 'a reason'; }
function ws_assistant($key) { return array('ai' => array('name' => 'Pinegrap AI'), 'model:4' => array('name' => 'Writer'), 'model:5' => array('name' => 'Untested'), 'claude' => array('name' => 'Claude'), 'mcp:7' => array('name' => 'Server'))[$key] ?? null; }
function ws_model_test_passed($key) { return ($key === 'model:4') || (($key === 'ai') && $GLOBALS['house']); }
function db($sql) { $GLOBALS['wakes'][] = $sql; }
function ws_site_keeper_wakes_drop($id, $keys, $by, $now) { $GLOBALS['wakes'][] = 'drop'; }
function ws_site_keeper_wakes_resume($id, $now) { $GLOBALS['wakes'][] = 'resume'; }
function ws_site_keeper_duties_sync($now) { $GLOBALS['synced'][] = ws_site_keeper_state(ws_site_keeper()); }
function rows() { return (int) $GLOBALS['pdo']->query('SELECT COUNT(*) FROM ws_site_keepers')->fetchColumn(); }
PHP
	. "\n" . str_replace('mysqli_affected_rows(', 'mysqli_affected(', preg_replace('/^<\?php|^\s*require_once\([^;]*(delegation|model_test|site_keeper_duties|site_keeper_single_wakes|site_keeper_number)\.php\'\);$/m', '', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper.php')))
	. "\n" . '$out = array();' . "\n" . $script . "\n" . 'echo json_encode($out);');

	if ($ran !== null) {
		pg_assert_false(is_array($ran) && isset($ran['error']), substr((string) ($ran['error'] ?? ''), 0, 900));
	}

	return $ran;
}

// The first is made; a second is refused and leaves the first as it was.
function test_site_keeper_is_one_a_site()
{
	$out = site_keeper_test_run('
		$out["none"] = ws_site_keeper_state(ws_site_keeper());
		$out["first"] = ws_site_keeper_create($admin, "ai", 1000);
		$out["second"] = ws_site_keeper_create($admin, "model:4", 1001);
		$keeper = ws_site_keeper();
		$out["keeper"] = array($keeper["id"], $keeper["state"], $keeper["assistant"], $keeper["share"], $keeper["created_by"], $keeper["created_at"], $keeper["allowed_at"]);
		$out["rows"] = rows(); $out["log"] = count($log);');

	if ($out === null) {
		return;
	}

	pg_assert_same('none', $out['none']);
	pg_assert_same(array('ok' => true, 'error' => '', 'id' => 1), $out['first']);
	pg_assert_same(array('ok' => false, 'error' => 'This site has a Site keeper already; a site has one.', 'id' => 0), $out['second']);
	pg_assert_same(array(1, 'set_up', 'ai', 30, 1, 1000, 0), $out['keeper'], 'nobody has allowed it anything');
	pg_assert_same(1, $out['rows']);
	pg_assert_same(1, $out['log'], 'the refused press writes no line');
}

// The other press lands between this one's look and its write: the table's
// key refuses the write, and the answer is the same sentence.
function test_site_keeper_two_presses_at_once_make_one()
{
	$out = site_keeper_test_run('
		$before_insert = function () { $GLOBALS["other"] = ws_site_keeper_create($GLOBALS["admin"], "model:4", 1000); };
		$out["mine"] = ws_site_keeper_create($admin, "ai", 1000);
		$out["other"] = $other; $out["rows"] = rows(); $out["assistant"] = ws_site_keeper()["assistant"];');

	if ($out === null) {
		return;
	}

	pg_assert_true($out['other']['ok']);
	pg_assert_same(array(false, 'This site has a Site keeper already; a site has one.'), array($out['mine']['ok'], $out['mine']['error']));
	pg_assert_same(array(1, 'model:4'), array($out['rows'], $out['assistant']));
}

// Set up, paused, set up again, ended; an ended one goes nowhere, is still
// read, and leaves the place to a new one.
function test_site_keeper_moves_between_its_states()
{
	$out = site_keeper_test_run('
		$out["nothing"] = ws_site_keeper_move($admin, "paused", 900)["ok"];
		ws_site_keeper_create($admin, "ai", 1000);
		foreach (array("set_up", "paused", "paused", "set_up", "none", "gone", "paused", "ended", "set_up", "ended") as $i => $to) {
			$out["moves"][] = array($to, ws_site_keeper_move($admin, $to, 1100 + $i)["ok"], ws_site_keeper_state(ws_site_keeper()));
		}
		$out["synced"] = $synced; $out["wakes"] = $wakes;
		$keeper = ws_site_keeper();
		$out["ended"] = array($keeper["living"], $keeper["ended_at"], $keeper["updated_by"]);
		$out["new"] = ws_site_keeper_create($admin, "model:4", 2000);
		$keeper = ws_site_keeper();
		$out["now"] = array($keeper["id"], $keeper["state"], $keeper["assistant"]); $out["rows"] = rows();
		ws_site_keeper_move($admin, "ended", 2100);
		$out["last"] = ws_site_keeper()["id"];');

	if ($out === null) {
		return;
	}

	pg_assert_same(false, $out['nothing'], 'no keeper, nothing to pause');
	pg_assert_same(array(
		array('set_up', false, 'set_up'), array('paused', true, 'paused'), array('paused', false, 'paused'), array('set_up', true, 'set_up'),
		array('none', false, 'set_up'), array('gone', false, 'set_up'), array('paused', true, 'paused'),
		array('ended', true, 'ended'), array('set_up', false, 'ended'), array('ended', false, 'ended'),
	), $out['moves']);
	pg_assert_same(array('paused', 'set_up', 'paused', 'ended'), $out['synced'], 'its flows follow each move made');
	pg_assert_same(array('START TRANSACTION', 'COMMIT', 'START TRANSACTION', 'resume', 'COMMIT', 'START TRANSACTION', 'COMMIT', 'START TRANSACTION', 'drop', 'COMMIT'), $out['wakes'], 'so do its waiting wakes, in the same write');
	pg_assert_same(array(false, 1107, 1), $out['ended']);
	pg_assert_same(array(true, 2), array($out['new']['ok'], $out['new']['id']));
	pg_assert_same(array(2, 'set_up', 'model:4'), $out['now']);
	pg_assert_same(2, $out['rows'], 'the ended one stays to be read');
	pg_assert_same(2, $out['last'], 'of two ended ones the later is read');
}

// Administrators alone; an assistant the site has; where it is offered.
function test_site_keeper_refuses_what_may_not_be()
{
	$out = site_keeper_test_run('
		foreach (array("manager" => $manager, "member" => $member, "left" => array("member" => false) + $admin, "nobody" => null) as $who => $viewer) {
			$out["create"][$who] = ws_site_keeper_create($viewer, "ai", 1000)["error"];
		}
		$out["unknown"] = ws_site_keeper_create($admin, "agent:9", 1000)["error"];
		$offered = false; $out["offered"] = ws_site_keeper_offered(); $out["elsewhere"] = ws_site_keeper_create($admin, "ai", 1000)["ok"];
		$offered = true; $out["rows"] = rows();
		ws_site_keeper_create($admin, "ai", 1000);
		$offered = false;
		$out["move"] = array(ws_site_keeper_move($manager, "ended", 1001)["ok"], ws_site_keeper_move($member, "paused", 1001)["ok"], ws_site_keeper_move(null, "paused", 1001)["ok"]);
		$out["kept"] = ws_site_keeper_state(ws_site_keeper());
		$out["admin"] = ws_site_keeper_move($admin, "ended", 1002)["ok"];
		$taken = true; $out["taken"] = ws_site_keeper_create($admin, "ai", 1003)["ok"]; $taken = false;
		$ready = false; $out["old"] = array(ws_site_keeper(), ws_site_keeper_create($admin, "ai", 1000)["ok"]);');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('Only an administrator sets up or changes the Site keeper.'), array_values(array_unique($out['create'])));
	pg_assert_same('Choose an assistant of this site.', $out['unknown']);
	pg_assert_same(array(false, false, 0), array($out['offered'], $out['elsewhere'], $out['rows']));
	pg_assert_same(array(false, false, false), $out['move']);
	pg_assert_same('set_up', $out['kept'], 'where it is no longer offered the record stays');
	pg_assert_same(true, $out['admin'], 'and an administrator can still end it');
	pg_assert_same(false, $out['taken'], 'an account has the number it works under');
	pg_assert_same(array(null, false), $out['old'], 'before the upgrade there is none');
}

// Pinegrap AI is no exception: without its test, or once a later run failed,
// it cannot be set up as the keeper.
function test_site_keeper_takes_pinegrap_ai_only_once_it_passed()
{
	$out = site_keeper_test_run('
		$house = false;
		$out["not yet"] = array(ws_site_keeper_assistant_refusal("ai"), ws_site_keeper_create($admin, "ai", 1000)["ok"], rows());
		$house = true;
		$out["passed"] = array(ws_site_keeper_assistant_refusal("ai"), ws_site_keeper_create($admin, "ai", 1000)["ok"], rows());');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('This assistant has not passed its test yet, so it cannot be the Site keeper.', false, 0), $out['not yet']);
	pg_assert_same(array('', true, 1), $out['passed']);
}

// Nobody is there when it runs: a model assistant whose test does not hold
// cannot be the keeper, nor what makes no call the site could hold.
function test_site_keeper_takes_a_tested_assistant_alone()
{
	$out = site_keeper_test_run('
		foreach (array("model:5", "claude", "mcp:7", "model:4x", "") as $key) {
			$out["refused"][$key] = array(ws_site_keeper_assistant_refusal($key), ws_site_keeper_create($admin, $key, 1000)["ok"]);
		}
		$out["rows"] = rows();
		$out["taken"] = array(ws_site_keeper_assistant_refusal("ai"), ws_site_keeper_assistant_refusal("model:4"), ws_site_keeper_create($admin, "model:4", 1000)["ok"]);');

	if ($out === null) {
		return;
	}

	pg_assert_same(array(
		'model:5'  => array('This assistant has not passed its test yet, so it cannot be the Site keeper.', false),
		'claude'   => array('This assistant cannot be the Site keeper yet.', false),
		'mcp:7'    => array('An MCP server answers and makes no calls to this site, so the site could not hold it to the duties you allow.', false),
		'model:4x' => array('Choose an assistant of this site.', false),
		''         => array('Choose an assistant of this site.', false),
	), $out['refused']);
	pg_assert_same(0, $out['rows']);
	pg_assert_same(array('', '', true), $out['taken']);
}

// WS_SITE_KEEPER_OPEN alone opens it. While it is false it is offered nowhere:
// none can be set up and no row is drawn. An administrator's own connection
// reads whether the site can have one.
function test_site_keeper_is_opened_by_its_switch_alone()
{
	foreach (array(array(false, array(false, false, 0)), array(true, array(true, true, 1))) as $case) {
		$out = site_keeper_test_run('$out = array(ws_site_keeper_offered(), ws_site_keeper_create($admin, "ai", 1000)["ok"], rows());', $case[0]);
		pg_assert_true(($out === null) || ($out === $case[1]), json_encode($out));
	}

	pg_assert_contains('if (!WS_SITE_KEEPER_OPEN ||', pg_test_function_source('ws_site_keeper_part'));

	foreach (ws_site_keeper_api_routes() as $route) {
		pg_assert_same(true, $route['mcp'] ?? true, $route['id']);
	}
}

// One calm sentence either way; the contact page only where it is not offered.
function test_site_keeper_card_says_one_sentence()
{
	$here = ws_site_keeper_card_html(true);
	$elsewhere = ws_site_keeper_card_html(false);

	pg_assert_same(array(1, 0, 1), array(substr_count($here, '<a '), substr_count($here, 'kodpen.com'), substr_count($elsewhere, '<a href="https://www.kodpen.com/iletisim"')));
	pg_assert_contains('href="site_keeper.php"', $here, 'and the way to its screen');
	pg_assert_same(WS_SITE_KEEPER_ALONE, strpos($here, h(lang('The Site keeper does the daily work you give it by itself and writes to you about what it did.'))) !== false, 'says that it works by itself only where it does');
	pg_assert_same(!WS_SITE_KEEPER_ALONE, strpos($here, h(lang('The Site keeper does the daily work you give it, asks you on a card before each change and writes to you about what it did.'))) !== false);
	pg_assert_same(false, strpos($elsewhere, 'site_keeper.php'), 'set-up does not open where it is not offered');

	foreach (array($here, $elsewhere) as $html) {
		pg_assert_same(0, preg_match('/bi-lock|alert|pg-tone-|<button|<input|licen[cs]e/i', $html));
	}
}

// Whether it is offered is asked in one place: no other file of the keeper
// asks the check itself.
function test_site_keeper_offer_is_asked_once()
{
	$asked = array();

	foreach (array_merge(glob(PG_FUNCTIONS_DIR . '/site_keeper*.php'), glob(PG_FUNCTIONS_DIR . '/includes/*/*site_keeper*.php'), glob(PG_FUNCTIONS_DIR . '/includes/*/*/*site_keeper*.php')) as $file) {
		$count = substr_count((string) pg_test_read_source($file), 'ws_ai_license_problem(');

		if ($count > 0) {
			$asked[basename($file)] = $count;
		}
	}

	pg_assert_same(array('site_keeper.php' => 1), $asked);
}

function test_site_keeper_route_reads_alone()
{
	$routes = array_values(array_filter(ws_api_routes(), function ($route) {
		return strpos($route['id'], 'workspace.site_keeper.') === 0;
	}));

	pg_assert_same(1, count($routes), 'nothing writes it over the API');
	pg_assert_same(array('workspace.site_keeper.get', 'GET', 'workspace:read'), array($routes[0]['id'], $routes[0]['method'], $routes[0]['scope']));
	pg_assert_same('ws_api_site_keeper_schema', ws_openapi_objects()[$routes[0]['returns']] ?? null);

	$none = ws_api_site_keeper_present(null, true);
	pg_assert_same(array_keys(ws_api_site_keeper_schema()), array_keys($none));
	pg_assert_same(array(true, 'none', null), array($none['offered'], $none['state'], $none['assistant']));

	$row = ws_site_keeper_row(array('id' => '3', 'living' => '1', 'state' => 'paused', 'assistant' => 'ai', 'permission' => '{"duties":"secret words"}', 'share' => '40', 'report' => '{"to":["owner@example.test"]}',
		'allowed_by' => '1', 'allowed_at' => '1000', 'created_by' => '1', 'created_at' => '900', 'updated_by' => '1', 'updated_at' => '1100', 'ended_at' => '0'));
	$kept = ws_api_site_keeper_present($row, false);
	pg_assert_same(array(false, 'paused', 'ai', 40, api_time(1000), api_time(900), null), array($kept['offered'], $kept['state'], $kept['assistant'], $kept['share'], $kept['allowed_at'], $kept['created_at'], $kept['ended_at']));
	pg_assert_false(strpos((string) json_encode($kept), 'secret words') !== false, 'the permission is not told yet');
	pg_assert_false(strpos((string) json_encode($kept), 'owner@example.test') !== false, 'nor whom it reports to');
}

// The step, the baseline and the installer's list name one table, with the
// key that keeps the keeper one.
function test_site_keeper_table_is_the_same_everywhere()
{
	$step = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');
	$baseline = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/install/baseline.sql');

	pg_assert_same(1, preg_match('/CREATE TABLE ws_site_keepers \((.*?)\) ENGINE=InnoDB/s', $step, $made));
	pg_assert_same(1, preg_match('/CREATE TABLE `ws_site_keepers` \((.*?)\) ENGINE=InnoDB/s', $baseline, $based));
	preg_match_all('/^\s*([a-z_]+)\s+[A-Z]+/m', preg_replace('/^\s*(PRIMARY|UNIQUE) KEY.*$/m', '', $made[1]), $a);
	preg_match_all('/^\s*`([a-z_]+)`/m', $based[1], $b);
	pg_assert_same($a[1], $b[1]);
	pg_assert_same(array('id', 'living', 'state', 'assistant', 'permission', 'share', 'report', 'allowed_by', 'allowed_at', 'created_by', 'created_at', 'updated_by', 'updated_at', 'ended_at'), $b[1]);
	pg_assert_true(strpos($made[1], 'UNIQUE KEY uq_living (living)') !== false && strpos($based[1], 'UNIQUE KEY `uq_living` (`living`)') !== false);
	pg_assert_true(strpos((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/install/index.php'), "'ws_site_keepers',") !== false, 'a reinstall drops it');
}
