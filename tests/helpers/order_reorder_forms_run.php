<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the real copy of a Reorder's answers and files
 * (includes/fn/order_reorder_forms.php, product_form_uploads.php) over an
 * SQLite database held in memory and a directory of its own. Prints what each
 * story leaves as JSON after @@RESULT@@.
 *
 * Not a test file: tests/order_reorder_forms_test.php runs it as a process of
 * its own. The modules are read into a namespace where the stand-ins below
 * take the place of the database helpers.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgOrderReorderForms;

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
ini_set('display_errors', '1');

define('PG_FUNCTIONS_DIR', dirname(__DIR__, 2) . '/pinegrap');
define('FILE_DIRECTORY_PATH', sys_get_temp_dir() . '/pg_reorder_forms_' . getmypid());

class db
{
	public static $con = null;
	public static $last_id = 0;
	public static $parts = false;
	public static $room = true;
	public static $refuse_file_answers = false;
	public static $contents = array();
}

function e($value) { return str_replace("'", "''", (string) $value); }
function lang($value) { return is_array($value) ? $value['string'] : $value; }
function pg_schema_has($table, $column = '') { return ($column !== 'part_product_id') || db::$parts; }
function pg_bundle_items($id) { return ((int) $id === 9) ? db::$contents : array(); }
function pg_recycle_file_binned($id) { return (int) db_value("SELECT folder FROM files WHERE id = '" . (int) $id . "'") === 99; }
function pg_file_reader_path($name) { $path = FILE_DIRECTORY_PATH . '/' . $name; return is_file($path) ? $path : ''; }
function pg_upload_limits() { return array('file_max' => 1048576); }
function pg_upload_file_refusal($file, $max) { return ''; }
function pg_upload_name_blocked($name) { return (bool) preg_match('/\.php$/i', $name); }
function pg_basename($path) { return basename($path); }
function pg_image_file_heic($path) { return false; }
function pg_explorer_disk_has_room($bytes) { return db::$room; }
function pg_cf_upload_folder($id) { return (int) $id; }
function mysqli_insert_id($con) { return db::$last_id; }

function get_unique_name($given)
{
	$name = $given['name'];

	for ($n = 1; is_file(FILE_DIRECTORY_PATH . '/' . $name); $n++) {
		$name = preg_replace('/(\.[a-z]+)$/', '[' . $n . ']$1', $given['name']);
	}

	return $name;
}

function db_q($sql, array $params = array())
{
	if (db::$refuse_file_answers && (strpos($sql, 'INSERT INTO form_data') !== false) && (strpos($sql, 'file_id') !== false)) {
		return false;
	}

	$sql = strtr($sql, array(' IF(' => ' IIF(', 'UNIX_TIMESTAMP()' => '1'));
	$statement = db::$con->prepare($sql);
	$statement->execute(array_map('strval', $params));
	db::$last_id = (int) db::$con->lastInsertId();

	return $statement;
}

function db($sql) { return db_q($sql); }
function db_items($sql) { return db_q($sql)->fetchAll(\PDO::FETCH_ASSOC); }
function db_item($sql) { return db_q($sql)->fetch(\PDO::FETCH_ASSOC) ?: null; }
function db_values($sql) { return db_q($sql)->fetchAll(\PDO::FETCH_COLUMN); }
function db_value($sql) { $value = db_q($sql)->fetchColumn(); return ($value === false) ? '' : $value; }

function source($path)
{
	return str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $path));
}

foreach (array('form_upload_empty', 'product_form_uploads', 'product_form_pieces', 'cart_form_reads', 'order_reorder_forms') as $module) {
	eval('namespace PgOrderReorderForms; ' . preg_replace(array('/^<\?php/', '/^\s*require_once.*$/m'), '', source('includes/fn/' . $module . '.php')));
}

foreach (array('pg_form_data_name_sql' => 'forms', 'pg_product_form_answers_matched' => 'content') as $name => $module) {
	preg_match('/^function ' . $name . '\(.*?^\}/ms', source('includes/fn/' . $module . '.php'), $found);
	eval('namespace PgOrderReorderForms; ' . $found[0]);
}

// Order 1 holds line 10 of product 5 (a text and a file) or, for the set
// stories, of set 9 that holds product 5; line 20 is the new cart's.
function story(callable $change = null, $product_id = 5)
{
	db::$con = new \PDO('sqlite::memory:');
	db::$con->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
	db::$parts = db::$refuse_file_answers = false;
	db::$room = true;
	db::$contents = array();

	@mkdir(FILE_DIRECTORY_PATH);
	array_map('unlink', glob(FILE_DIRECTORY_PATH . '/*'));
	file_put_contents(FILE_DIRECTORY_PATH . '/art.pdf', 'PDF');

	foreach (array(
		"CREATE TABLE products (id INTEGER, form INTEGER, form_quantity_type TEXT)",
		"CREATE TABLE orders (id INTEGER, order_date INTEGER)",
		"INSERT INTO orders VALUES (1, 50), (2, 100), (3, 50)",
		"CREATE TABLE order_items (id INTEGER, order_id INTEGER)",
		"CREATE TABLE form_field_options (id INTEGER, form_field_id INTEGER, value TEXT, sort_order INTEGER)",
		"CREATE TABLE form_fields (id INTEGER, product_id INTEGER, form_type TEXT, name TEXT, label TEXT, type TEXT, multiple INTEGER DEFAULT 0, wysiwyg INTEGER DEFAULT 0, maxlength INTEGER DEFAULT 0, upload_folder_id INTEGER DEFAULT 0, rules TEXT, sort_order INTEGER)",
		"CREATE TABLE files (id INTEGER PRIMARY KEY, name TEXT, folder INTEGER, type TEXT, size INTEGER, user INTEGER, design INTEGER, attachment INTEGER, timestamp INTEGER, description TEXT DEFAULT '')",
		"CREATE TABLE form_data (id INTEGER PRIMARY KEY, order_id INTEGER, order_item_id INTEGER, quantity_number INTEGER, form_field_id INTEGER, form_id INTEGER DEFAULT 0, data TEXT, file_id INTEGER DEFAULT 0, name TEXT, type TEXT, part_product_id INTEGER DEFAULT 0)",
		"INSERT INTO products VALUES (5, 1, 'One Form per Product'), (9, 1, 'One Form per Product')",
		"INSERT INTO order_items VALUES (10, 1), (20, 2)",
		"INSERT INTO form_fields (id, product_id, form_type, name, label, type, upload_folder_id, rules, sort_order) VALUES
			(1, 5, 'product', 'text', 'Text', 'text box', 0, NULL, 1),
			(2, 5, 'product', 'art', 'Artwork', 'file upload', 3, '{\"upload\":{\"pdf\":true}}', 2),
			(3, 9, 'product', 'text', 'Text', 'text box', 0, NULL, 1)",
		"INSERT INTO files VALUES (4, 'art.pdf', 3, 'pdf', 3, 7, 0, 1, 1, '見本.pdf')",
		"INSERT INTO form_data (order_id, order_item_id, quantity_number, form_field_id, data, file_id, name, type) VALUES
			(1, 10, 1, 1, 'For Ada', 0, 'text', 'standard'),
			(1, 10, 1, 2, 'art.pdf', 4, 'art', 'standard'),
			(2, 20, 1, 1, 'From a link', 0, 'text', 'standard')",
	) as $sql) {
		db($sql);
	}

	$change && $change();

	$result = pg_order_reorder_forms_copy(1, 2, array(array('from' => 10, 'line' => 20, 'product_id' => $product_id, 'quantity' => 1, 'before' => 0)), 7);

	return array(
		'answers' => $result['answers'],
		'copied' => $result['files'],
		'lost' => $result['lost'],
		'failed' => $result['failed'],
		'left' => $result['left'],
		'data' => array_values(array_diff(db_values("SELECT data FROM form_data WHERE order_item_id = 20 AND file_id = 0 ORDER BY id"), array('From a link'))),
		'files' => db_values("SELECT files.name FROM form_data INNER JOIN files ON files.id = form_data.file_id WHERE order_item_id = 20"),
		'given' => db_values("SELECT files.description FROM form_data INNER JOIN files ON files.id = form_data.file_id WHERE order_item_id = 20"),
		'parts' => db_values("SELECT part_product_id || ':' || data FROM form_data WHERE order_item_id = 20 AND file_id = 0 AND data <> 'From a link' ORDER BY part_product_id"),
		'bytes' => array_map('file_get_contents', glob(FILE_DIRECTORY_PATH . '/*')),
		'on_disk' => count(glob(FILE_DIRECTORY_PATH . '/*')),
	);
}

function make_set()
{
	db::$parts = true;
	db::$contents = array(array('product_id' => 5, 'quantity' => 1));
	db("UPDATE form_data SET part_product_id = 5 WHERE order_item_id = 10");
	db("INSERT INTO form_data (order_id, order_item_id, quantity_number, form_field_id, data, name, type) VALUES (1, 10, 1, 3, 'Set text', 'text', 'standard')");
}

$out = array(
	'plain' => story(),
	'unnamed' => story(function () { db("UPDATE files SET description = ''"); }),
	'erased' => story(function () { unlink(FILE_DIRECTORY_PATH . '/art.pdf'); }),
	'binned' => story(function () { db("UPDATE files SET folder = 99"); }),
	'other_file' => story(function () { db("UPDATE files SET name = 'someone.pdf', timestamp = 90"); rename(FILE_DIRECTORY_PATH . '/art.pdf', FILE_DIRECTORY_PATH . '/someone.pdf'); }),
	'refused_type' => story(function () { db("UPDATE form_fields SET rules = '{\"upload\":{\"extensions\":[\"png\"]}}'"); }),
	'no_room' => story(function () { db::$room = false; }),
	'write_failed' => story(function () { db::$refuse_file_answers = true; }),
	'other_order' => story(function () { db("UPDATE order_items SET order_id = 3 WHERE id = 10"); }),
	'form_off' => story(function () { db("UPDATE products SET form = 0"); }),
	'set' => story(__NAMESPACE__ . '\\make_set', 9),
	'set_part_gone' => story(function () { make_set(); db::$contents = array(); }, 9),
);

array_map('unlink', glob(FILE_DIRECTORY_PATH . '/*'));
rmdir(FILE_DIRECTORY_PATH);

echo '@@RESULT@@' . json_encode($out);
