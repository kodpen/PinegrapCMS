<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the tests of the Site keeper's notebook share: the real files over
 * tables in SQLite, with stand-ins for the site around them.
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
 * Runs $script after a keeper with the duties `orders` (reads orders) and
 * `blog` was set up at the second 1000. job() makes a run of one, say() lets
 * it call keeper_note, page() gives the texts that stand on a page.
 *
 * @param string $script fills $out
 * @return mixed $out, null where PHP cannot be started again
 */
function site_keeper_notebook_run($script)
{
	if (!extension_loaded('pdo_sqlite')) {
		return null;
	}

	$ran = pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir); require $pg_dir . "/../tests/helpers/sqlite.php";' . "\n" . <<<'PHP'
date_default_timezone_set('UTC');
class db { public static $con = null; public static $hit = 0; }
define('WS_ASSIST_TOKENS_MAX', 10000000); define('WS_SCHEDULED_MIN_MINUTES', 5); define('WS_SCHEDULED_MAX_MINUTES', 1440);
$config = array(); $gone = array(); $log = array(); $ready = true;
$admin = array('id' => 1, 'role' => 0, 'member' => true); $manager = array('id' => 2, 'role' => 2, 'member' => true);
$pdo = pg_test_sqlite(array('CONCAT' => function () { return implode('', func_get_args()); }));
$pdo->exec("CREATE TABLE ws_channel_memory (id INTEGER PRIMARY KEY AUTOINCREMENT, channel_id INTEGER DEFAULT 0, user_id INTEGER DEFAULT 0, project TEXT DEFAULT '', title TEXT DEFAULT '', text TEXT, tags TEXT DEFAULT '', pinned INTEGER DEFAULT 0, expires_at INTEGER DEFAULT 0, author_id INTEGER DEFAULT 0, updated_by_id INTEGER DEFAULT 0, written_via TEXT DEFAULT '', created_at INTEGER DEFAULT 0, updated_at INTEGER DEFAULT 0)");
$pdo->exec("CREATE TABLE ws_site_keepers (id INTEGER, living INTEGER, state TEXT, assistant TEXT, permission TEXT, share INTEGER, report TEXT, allowed_by INTEGER, allowed_at INTEGER, created_by INTEGER, created_at INTEGER, updated_by INTEGER, updated_at INTEGER, ended_at INTEGER)");
$pdo->exec("CREATE TABLE ws_assist_jobs (id INTEGER PRIMARY KEY AUTOINCREMENT, node_id TEXT, actor_id INTEGER, assistant TEXT, config TEXT, log TEXT, finished_at INTEGER DEFAULT 0)");
$pdo->exec("CREATE TABLE ws_ai_changes (id INTEGER, record_type TEXT, action TEXT, record_id INTEGER, assist_job_id INTEGER, status TEXT, undone_by INTEGER)");
$pdo->exec("CREATE TABLE orders (id INTEGER, billing_first_name TEXT, billing_last_name TEXT, status TEXT)"); $pdo->exec("CREATE TABLE contacts (id INTEGER, first_name TEXT, last_name TEXT)"); $pdo->exec("CREATE TABLE ws_tasks (id INTEGER, status TEXT)");
$pdo->exec("INSERT INTO orders VALUES (7, 'Ayşe', 'Yılmaz', 'complete'), (8, 'Jo', 'Doe', 'cancelled')");
function lang($text) { return is_array($text) ? preg_replace_callback('/\{var:(\d)\}/', function ($m) use ($text) { return ((array) $text['vars'])[$m[1] - 1]; }, $text['string']) : $text; }
function e($text) { return str_replace("'", "''", (string) $text); }
function db_items($sql) { return $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { return db_items($sql)[0] ?? null; }
function db_value($sql) { $row = db_item($sql); return $row ? reset($row) : null; }
function db_values($sql) { return array_map('current', db_items($sql)); }
function db_q($sql, $values) { $done = $GLOBALS['pdo']->prepare($sql); $done->execute($values); db::$hit = $done->rowCount(); return $done; }
function mysqli_affected($con) { return db::$hit; }
function insert_id($con) { return (int) $GLOBALS['pdo']->lastInsertId(); }
function pg_schema_has() { return true; }
function log_activity($line) { $GLOBALS['log'][] = $line; }
function pg_config_text($name) { return $GLOBALS['config'][$name] ?? ''; }
function pg_config_text_claim($name, $was, $value) { if (pg_config_text($name) !== $was) { return false; } $GLOBALS['config'][$name] = $value; return true; }
function ws_memory_person_ready() { return $GLOBALS['ready']; }
function ws_ready() { return true; }
function ws_viewer_rights($rights) { return $rights; }
function ws_channel($id) { return null; }
function ws_change_types() { return array('page' => array('label' => 'Page')); }
function ws_scheduled_repeats() { return array_combine($names = array('minutes', 'hourly', 'daily', 'workdays', 'weekly', 'monthly'), $names); }
function ws_assist_record_ref($actor, $type, $id) { return in_array($type . ':' . $id, $GLOBALS['gone'], true) ? null : array('label' => 'x'); }
function ws_assist_job($id) { return db_item("SELECT * FROM ws_assist_jobs WHERE id = " . (int) $id); }
function ws_assist_log_lines($text) { return array_values(array_filter(array_map(function ($line) { return json_decode($line, true); }, explode("\n", (string) $text)))); }
function ws_assist_log($id, $kind, $values = array()) { db_q("UPDATE ws_assist_jobs SET log = log || ? WHERE id = ?", array(json_encode(array('kind' => $kind, 'values' => $values)) . "\n", $id)); }
function ws_assist_config_change($id, $change) { db_q("UPDATE ws_assist_jobs SET config = ? WHERE id = ?", array(json_encode($change((array) json_decode(ws_assist_job($id)['config'], true))), $id)); }
PHP
		. "\n" . <<<'PHP'
foreach (array('notebook', 'upkeep', 'lesson') as $name) {
	$source = str_replace(array('mysqli_affected_rows(', 'mysqli_insert_id('), array('mysqli_affected(', 'insert_id('), file_get_contents($pg_dir . '/includes/workspace/site_keeper_' . $name . '.php'));
	eval('?>' . preg_replace('~require_once\(PG_FUNCTIONS_DIR \. \'/includes/workspace/site_keeper_(?:notebook|upkeep|lesson)\.php\'\);~', '', $source));
}
require_once $pg_dir . '/includes/workspace/scheduled_draft.php'; require_once $pg_dir . '/includes/workspace/assist_areas.php'; require_once $pg_dir . '/includes/workspace/assist_outside.php'; require_once $pg_dir . '/includes/workspace/outside_words.php'; require_once $pg_dir . '/includes/workspace/site_keeper_plan.php';
function duty($key, $set = array()) { return $set + array('key' => $key, 'text' => 'Look at the new orders every morning and tell me which ones are late.', 'name' => ucfirst($key), 'can' => true, 'wakes' => array(array('type' => 'at', 'repeat' => 'daily', 'time' => '08:00')), 'areas' => array(), 'reads' => array()); }
function keeper($duties, $set = array()) {
	$row = $set + array('id' => 1, 'living' => 1, 'state' => 'set_up', 'assistant' => 'ai', 'permission' => json_encode(array('v' => 1, 'rev' => 1, 'alone' => empty($GLOBALS['older']), 'allowed' => array('v' => 1, 'assistant' => 'ai', 'duties' => $duties))), 'share' => 30, 'report' => '{}', 'allowed_by' => 1, 'allowed_at' => 1000, 'created_by' => 1, 'created_at' => 1000, 'updated_by' => 0, 'updated_at' => 0, 'ended_at' => 0);
	db_q('DELETE FROM ws_site_keepers', array());
	db_q('INSERT INTO ws_site_keepers (' . implode(',', array_keys($row)) . ') VALUES (' . implode(',', array_fill(0, count($row), '?')) . ')', array_values($row));
}
function job($duty, $config = array(), $set = array()) { $config += isset($config['opened']) ? array('keeper' => array('opened' => $config['opened'])) : array(); $row = $set + array('node_id' => 'd_' . $duty, 'actor_id' => PG_SITE_KEEPER_ID, 'assistant' => 'ai'); db_q("INSERT INTO ws_assist_jobs (node_id, actor_id, assistant, config, log) VALUES (?, ?, ?, ?, '')", array($row['node_id'], $row['actor_id'], $row['assistant'], json_encode((object) $config))); return insert_id(null); }
function say($job, $args, $at = 2000) { return ws_keeper_note_run(ws_assist_job($job), $args, $at); }
function page($key) { return array_column(ws_keeper_lines(ws_site_keeper(), $key), 'text'); }
function removed() { return array_column(ws_keeper_lines(ws_site_keeper(), null, true), 'why', 'text'); }
keeper(array(duty('orders', array('reads' => array('order'))), duty('blog')));
$out = array();
PHP
		. "\n" . $script . "\n" . 'echo json_encode($out);');

	if ($ran !== null) {
		pg_assert_false(is_array($ran) && isset($ran['error']) && (count($ran) === 1), substr((string) ($ran['error'] ?? ''), 0, 900));
	}

	return $ran;
}
