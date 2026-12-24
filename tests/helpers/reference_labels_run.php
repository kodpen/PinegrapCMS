<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Names stored product and page answers over a small shop in SQLite and
 * prints the names and how many queries they took as JSON. A process of its
 * own, because the test runner has the real db_items().
 * Usage: php reference_labels_run.php <json: products, pages,
 *        recycled (whether products has the column), bars, ask>
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
set_error_handler(function ($level, $message, $file, $line) {
	throw new ErrorException($message, 0, $level, $file, $line);
});

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');

$pg_labels_input = json_decode((string) $argv[1], true);

if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
	echo json_encode(array('skipped' => true));
	exit;
}

$pg_labels_queries = 0;
$pg_labels_db = new PDO('sqlite::memory:');
$pg_labels_db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pg_labels_db->exec("CREATE TABLE products (id INTEGER PRIMARY KEY, name TEXT, short_description TEXT, enabled TEXT, recycled TEXT DEFAULT '0')");
$pg_labels_db->exec('CREATE TABLE page (page_id INTEGER PRIMARY KEY, page_name TEXT, page_folder INT)');
$pg_labels_db->exec("CREATE TABLE folder (folder_id INTEGER PRIMARY KEY, folder_archived TEXT)");
// 1 public, 2 private, 3 archived, 4 the recycle bin.
$pg_labels_db->exec("INSERT INTO folder VALUES (1, '0'), (2, '0'), (3, '1'), (4, '0')");

function pg_labels_fill($table, $columns, $rows)
{
	global $pg_labels_db;
	$pg_labels_db->beginTransaction();
	$insert = $pg_labels_db->prepare("INSERT INTO $table (" . implode(', ', $columns) . ') VALUES (' . implode(', ', array_fill(0, count($columns), '?')) . ')');

	foreach ($rows as $row) {
		$insert->execute(array_slice($row, 0, count($columns)));
	}

	$pg_labels_db->commit();
}

pg_labels_fill('products', array('id', 'name', 'short_description', 'enabled', 'recycled'), $pg_labels_input['products']);
pg_labels_fill('page', array('page_id', 'page_name', 'page_folder'), $pg_labels_input['pages']);

function e($value) { return str_replace("'", "''", (string) $value); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_schema_has($table, $column = '') { global $pg_labels_input; return ($column !== 'recycled') || $pg_labels_input['recycled']; }
function pg_designer_not_binned_sql($column) { return " AND $column NOT IN (4)"; }
function check_view_access($folder) { return $folder !== 2; }
function pg_geo_label_compare($a, $b, $natural = false) { return strcmp($a, $b); }

function db_items($sql)
{
	global $pg_labels_db, $pg_labels_queries;
	$pg_labels_queries++;

	return $pg_labels_db->query(preg_replace('/\bIF\(/', 'IIF(', $sql))->fetchAll(PDO::FETCH_ASSOC);
}

require(PG_FUNCTIONS_DIR . '/includes/fn/collections.php');
require(PG_FUNCTIONS_DIR . '/includes/fn/form_summary.php');

preg_match('/^function pg_sw_feed_reference_label\(.*?^}/ms', str_replace("\r", '', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php')), $pg_labels_found);
eval($pg_labels_found[0]);

$pg_labels_out = array('labels' => array(), 'bars' => array());

if (!empty($pg_labels_input['bars'])) {
	$pg_labels_bars = array_map(function ($value) { return array('label' => $value, 'value' => $value); }, $pg_labels_input['bars']);
	$pg_labels_out['bars'] = array_column(pg_form_summary_reference_labels($pg_labels_bars, array('kind' => 'product', 'reference_page_id' => 0)), 'label');
}

foreach ($pg_labels_input['ask'] as $pg_labels_ask) {
	$pg_labels_out['labels'][] = pg_sw_feed_reference_label(array('kind' => $pg_labels_ask[0], 'reference_page_id' => 0), (string) $pg_labels_ask[1]);
}

$pg_labels_out['queries'] = $pg_labels_queries;
echo json_encode($pg_labels_out);
