<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the box of a flow that finds records (flow_records_find.php) in a
 * process of its own, on tables in the memory of SQLite and with the
 * software's own reach of each kind: argument 1 names a file of JSON
 * with the tables (name => rows, the first row naming the columns) and the runs
 * (viewer, config, lost: SQL run between the check and the box). Prints
 * @@RESULT@@ and a JSON list: each run's check and what the box gave.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

$ask = json_decode((string) file_get_contents($argv[1]), true);

date_default_timezone_set('Europe/Istanbul');

define('PG_TEST_RUNNER', true);
define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('PG_INIT_LOADED', true);
define('ECOMMERCE', true);
define('ERP_ENABLED', true);
define('WORKSPACE_ENABLED', true);
define('BASE_CURRENCY_CODE', 'TRY');
define('ECOMMERCE_LOW_STOCK_THRESHOLD', 5);

class db
{
	public static $con = null;
	public static $pdo;
	public static $queries = 0;
}

// The store a run starts from: each has its own, as one may take a right away.
function records_find_run_store($tables)
{
	db::$pdo = new PDO('sqlite::memory:');
	db::$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

	foreach ($tables as $table => $rows) {
		$columns = array_keys($rows[0]);
		db::$pdo->exec('CREATE TABLE ' . $table . ' (' . implode(' NUMERIC, ', $columns) . ' NUMERIC)');
		$insert = db::$pdo->prepare('INSERT INTO ' . $table . ' VALUES (' . implode(', ', array_fill(0, count($columns), '?')) . ')');

		foreach (array_slice($rows, 1) as $row) {
			$insert->execute(array_values($row));
		}
	}

	// A refusal lists the forms a person may pick instead.
	db::$pdo->exec('CREATE TABLE IF NOT EXISTS custom_form_pages (page_id, form_name)');
	db::$pdo->exec('CREATE TABLE IF NOT EXISTS page (page_id, page_name, page_folder)');
}

// What the two databases spell differently: IF(), and the first ids of a
// group in one text.
function db_items($sql, $key = '')
{
	db::$queries++;
	$cut = null;
	$sql = str_replace(array('GREATEST(', 'CHAR_LENGTH('), array('MAX(', 'LENGTH('), preg_replace('/\bIF\(/', 'IIF(', $sql));
	$sql = preg_replace('/CONVERT\(([\w.]+) USING utf8mb4\)/', '$1', $sql);
	$sql = preg_replace_callback('/SUBSTRING_INDEX\(GROUP_CONCAT\(met\.id ORDER BY met\.id (ASC|DESC)\), \',\', (\d+)\)/', function ($found) use (&$cut) {
		$cut = $found;

		return "GROUP_CONCAT(met.id)";
	}, $sql);
	$rows = db::$pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);

	foreach (($cut !== null) ? $rows : array() as $place => $row) {
		$ids = array_map('intval', explode(',', $row['ids']));
		($cut[1] === 'ASC') ? sort($ids) : rsort($ids);
		$rows[$place]['ids'] = implode(',', array_slice($ids, 0, (int) $cut[2]));
	}

	// Every value of a row reaches the software as text.
	foreach ($rows as $place => $row) {
		foreach ($row as $name => $value) {
			$rows[$place][$name] = ($value === null) ? null : (string) $value;
		}
	}

	return ($key === '') ? $rows : array_column($rows, null, $key);
}

function db_item($sql)
{
	return db_items($sql)[0] ?? null;
}

function db_values($sql)
{
	return array_map(function ($row) {
		return reset($row);
	}, db_items($sql));
}

function db_value($sql)
{
	return db_values($sql)[0] ?? null;
}

function pg_schema_text_length($table, $column, $before, $wide)
{
	return $wide;
}

function e($text)
{
	return str_replace("'", "''", (string) $text);
}

function lang($text)
{
	if (!is_array($text)) {
		return $text;
	}

	// The box has no language file, as English has none.
	if (!empty($text['if_known'])) {
		return null;
	}

	$vars = (array) ($text['vars'] ?? array());

	return preg_replace_callback('/\{var:(\d+)\}/', function ($found) use ($vars) {
		return $vars[$found[1] - 1] ?? '';
	}, $text['string']);
}

// A site has the tables the test gives it, each with every column.
function pg_schema_has($table)
{
	return isset($GLOBALS['ask']['tables'][$table]) || in_array($table, array('product_groups', 'recycle_bin', 'config'), true);
}

// auth.php reads the folders through mysqli.
function get_folders_that_user_has_access_to($user_id)
{
	$folders = db_items('SELECT folder_id AS id, folder_parent AS parent_folder_id FROM folder');
	$out = array();

	foreach (db_values("SELECT aclfolder_folder FROM aclfolder WHERE aclfolder_user = " . (int) $user_id . " AND aclfolder_rights = '2'") as $folder) {
		$waiting = array($folder);

		while ($waiting) {
			$out[] = $here = array_pop($waiting);

			foreach ($folders as $child) {
				if ($child['parent_folder_id'] === $here) {
					$waiting[] = $child['id'];
				}
			}
		}
	}

	return array_unique($out);
}

function escape_like($text)
{
	return addcslashes((string) $text, '%_\\');
}

function db_q($sql)
{
	return db::$pdo->query($sql);
}

// Every module but the three whose functions stand above.
foreach (glob(PG_FUNCTIONS_DIR . '/includes/fn/*.php') as $module) {
	if (!in_array(basename($module), array('core.php', 'auth.php', 'lang.php'), true)) {
		require_once($module);
	}
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

$out = array();

foreach ($ask['runs'] as $run) {
	records_find_run_store($ask['tables']);
	$config = ws_step_records_find_normalize($run['config']);
	$check = ws_step_records_find_check($run['viewer'], $config);
	$result = array('checked' => $check['ok'], 'error' => $check['error']);

	if ($check['ok']) {
		if (!empty($run['lost'])) {
			db::$pdo->exec($run['lost']);
		}

		db::$queries = 0;
		$result += ws_step_records_find_do($run['viewer'], $check['action']);
		$result['queries'] = db::$queries;
	}

	$out[] = $result;
}

echo '@@RESULT@@' . json_encode($out);
