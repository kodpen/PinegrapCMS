<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Draws the rows of recipes with the real list widget over a small site in
 * SQLite, as the site search index does and as a visitor's page does, and
 * asks which records' entries are due; prints what it was asked as JSON. A
 * process of its own, because the test runner has the real db_items() and
 * UPDATE_SEARCH_INDEX is a constant.
 * Usage: php site_search_rows_run.php <json: index (draw for the index),
 *        cfg (added to the list's settings), row (the row's nodes),
 *        records (code => rows, each name, amount, state, note), draw
 *        (codes, all when empty), do (statements run before "due"), words
 *        (stored text => its translation), search (queries on the page in
 *        the other language)>
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

// What a newer PHP deprecates is not this test's to say.
error_reporting(E_ALL & ~E_DEPRECATED);
set_error_handler(function ($level, $message, $file, $line) {
	if (!(error_reporting() & $level)) {
		return false;
	}

	throw new ErrorException($message, 0, $level, $file, $line);
});

$pg_rows_input = json_decode((string) stream_get_contents(STDIN), true);

if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
	echo json_encode(array('skipped' => true));
	exit;
}

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('OUTPUT_PATH', '/');
define('PATH', '/');
define('DATE_FORMAT', 'day_month');

if (!empty($pg_rows_input['index'])) {
	define('UPDATE_SEARCH_INDEX', true);
}

// PDO's own method for this is deprecated since PHP 8.5.
$pg_rows_class = class_exists('Pdo\\Sqlite') ? 'Pdo\\Sqlite' : 'PDO';
$pg_rows_function = ($pg_rows_class === 'PDO') ? 'sqliteCreateFunction' : 'createFunction';
$pg_rows_db = new $pg_rows_class('sqlite::memory:');
$pg_rows_db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pg_rows_db->$pg_rows_function('FIELD', function ($value) {
	return (int) array_search($value, array_slice(func_get_args(), 1), true) + 1;
});
$pg_rows_db->$pg_rows_function('FIND_IN_SET', function ($value, $list) {
	return (int) in_array((string) $value, explode(',', (string) $list), true);
});
$pg_rows_db->exec('CREATE TABLE forms (id INTEGER PRIMARY KEY, page_id INT, user_id INT DEFAULT 0, complete INT DEFAULT 1, reference_code TEXT, address_name TEXT DEFAULT \'\', submitted_timestamp INT DEFAULT 0, last_modified_timestamp INT DEFAULT 0)');
$pg_rows_db->exec("CREATE TABLE form_fields (id INTEGER PRIMARY KEY, page_id INT, name TEXT, label TEXT, type TEXT DEFAULT 'text box', multiple INT DEFAULT 0, wysiwyg INT DEFAULT 0, office_use_only INT DEFAULT 0, rss_field TEXT DEFAULT '', collection_kind TEXT DEFAULT '', reference_page_id INT DEFAULT 0, sort_order INT DEFAULT 0)");
$pg_rows_db->exec("CREATE TABLE form_data (id INTEGER PRIMARY KEY, form_id INT, form_field_id INT, data TEXT, name TEXT DEFAULT '', file_id INT DEFAULT 0, type TEXT DEFAULT 'standard')");
$pg_rows_db->exec('CREATE TABLE files (id INTEGER PRIMARY KEY, name TEXT)');
$pg_rows_db->exec('CREATE TABLE search_items (url TEXT, timestamp INT)');
$pg_rows_db->exec('CREATE TABLE config_text (name TEXT PRIMARY KEY, value TEXT)');

// Recipes are form 7, their ingredients form 8.
$pg_rows_db->exec("INSERT INTO form_fields (id, page_id, name, label, office_use_only, rss_field, collection_kind, reference_page_id) VALUES
	(1, 7, 'title', 'Title', 0, 'title', '', 0), (2, 7, 'ingredients', 'Ingredients', 0, '', 'rows', 8),
	(11, 8, 'name', 'Name', 0, 'title', '', 0), (12, 8, 'amount', 'Amount', 0, '', '', 0),
	(13, 8, 'state', 'State', 0, '', '', 0), (14, 8, 'note', 'Office note', 1, '', '', 0)");
$pg_rows_db->beginTransaction();
$pg_rows_form = $pg_rows_db->prepare('INSERT INTO forms (page_id, reference_code, last_modified_timestamp) VALUES (?, ?, 100)');
$pg_rows_data = $pg_rows_db->prepare('INSERT INTO form_data (form_id, form_field_id, data, name) VALUES (?, ?, ?, ?)');
$pg_rows_made = 0;

foreach ($pg_rows_input['records'] as $code => $rows) {
	$codes = array();

	foreach ($rows as $row) {
		$codes[] = 'ROW' . str_pad((string) (++$pg_rows_made), 7, '0', STR_PAD_LEFT);
		$pg_rows_form->execute(array(8, end($codes)));
		$id = $pg_rows_db->lastInsertId();

		foreach (array(11 => 'name', 12 => 'amount', 13 => 'state', 14 => 'note') as $field => $name) {
			$pg_rows_data->execute(array($id, $field, $row[$name] ?? '', $name));
		}
	}

	$pg_rows_form->execute(array(7, (string) $code));
	$id = $pg_rows_db->lastInsertId();
	$pg_rows_data->execute(array($id, 1, 'Recipe ' . $code, 'title'));
	$pg_rows_data->execute(array($id, 2, implode(', ', $codes), 'ingredients'));
}

$pg_rows_db->commit();

class db
{
	public static $con = true;
}

function pg_rows_query($sql)
{
	global $pg_rows_db;

	return $pg_rows_db->query($sql);
}

function e($value) { return str_replace("'", "''", (string) $value); }
function h($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_software_language_spoken() { return 'en'; }
function db($sql) { return pg_rows_query($sql); }
function db_items($sql, $key = '') { $rows = pg_rows_query($sql)->fetchAll(PDO::FETCH_ASSOC); return ($key === '') ? $rows : array_column($rows, null, $key); }
function db_item($sql) { return db_items($sql)[0] ?? null; }
function db_value($sql) { $row = pg_rows_query($sql)->fetch(PDO::FETCH_NUM); return $row ? $row[0] : null; }
function db_page_value($sql) { return db_value($sql); }
function db_page_items($sql) { return db_items($sql); }
function db_values($sql) { return pg_rows_query($sql)->fetchAll(PDO::FETCH_COLUMN); }
function pg_schema_has($table, $column = '') { return in_array($table . '.' . $column, array('form_fields.collection_kind', 'form_fields.reference_page_id', 'custom_form_pages.collection', 'config_text.'), true); }

function db_q($sql, $params)
{
	global $pg_rows_db;

	// The note of a deleted row: an older SQLite has no upsert.
	if (strpos($sql, 'ON DUPLICATE KEY UPDATE') !== false) {
		$kept = db_value("SELECT value FROM config_text WHERE name = 'search_rows_due'");
		$sql = "REPLACE INTO config_text (name, value) VALUES ('search_rows_due', ?)";
		$params = array((($kept === null) ? '' : $kept . ',') . $params[0]);
	}

	return $pg_rows_db->prepare($sql)->execute($params);
}

// Every module of functions.php but the ones that open the database and read
// the language files; of the first, what a list asks for.
preg_match_all("~^require_once\(PG_FUNCTIONS_DIR \. '(/includes/[^']+\.php)'\);~m", str_replace("\r", '', (string) file_get_contents(PG_FUNCTIONS_DIR . '/functions.php')), $pg_rows_modules);

foreach ($pg_rows_modules[1] as $pg_rows_module) {
	if (!in_array(basename($pg_rows_module), array('core.php', 'lang.php'), true)) {
		require_once(PG_FUNCTIONS_DIR . $pg_rows_module);
	}
}

$pg_rows_core = str_replace("\r", '', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/core.php'));

foreach (array('unhtmlspecialchars', 'pg_seo_rendering', 'escape_like', 'encode_url_path') as $pg_rows_name) {
	preg_match('/^function ' . $pg_rows_name . '\(.*?^}/ms', $pg_rows_core, $pg_rows_found);
	eval($pg_rows_found[0]);
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_search_rows.php');

function pg_rows_node($type, $props = array(), $children = array())
{
	return array('type' => $type, 'props' => $props, 'children' => $children);
}

$pg_rows_out = array('text' => array(), 'due' => array());
$pg_rows_cfg = $pg_rows_input['cfg'] + array(
	'regionType'         => 'form_list_view',
	'custom_form_page_id' => 8,
	'empty_message'      => 'No ingredients',
	'filters'            => array(
		array('field' => 'reference_code', 'operator' => 'is equal to', 'value' => '', 'dynamic_value' => 'shown record rows', 'dynamic_value_attribute' => 'ingredients'),
		array('field' => 'state', 'operator' => 'is equal to', 'value' => 'live', 'dynamic_value' => ''),
	),
);
$pg_rows_tree = json_encode(pg_rows_node('root', array(), array(
	pg_rows_node('semantic', array('tag' => 'ul'), array(pg_rows_node('loop_area', array(), array(pg_rows_node('semantic', array('tag' => 'li'), $pg_rows_input['row']))))),
)));

foreach (($pg_rows_input['draw'] ?: array_keys($pg_rows_input['records'])) as $code) {
	$_GET = array('r' => (string) $code) + ($pg_rows_input['get'] ?? array());
	pg_sw_finish_open(array('sid' => 1, 'kind' => 'form_list_view'));
	$html = _render_system_widget_form_list(8, $pg_rows_tree, 1, $pg_rows_cfg);
	$html = pg_sw_finish_widget_html($html, pg_sw_finish_scope());
	pg_sw_finish_close();
	$pg_rows_out['text'][$code] = trim((string) preg_replace('/\s+/', ' ', pg_search_index_text($html)));
}

foreach ($pg_rows_input['do'] ?? array() as $step) {
	if (isset($step['sql'])) {
		pg_rows_query($step['sql']);
	} else {
		pg_search_rows_deleted(8, $step['deleted']);
	}
}

if (!empty($pg_rows_input['search'])) {
	define('FRONTEND_LANGUAGE', 'en');
	require_once(PG_FUNCTIONS_DIR . '/includes/translate/search.php');
	$pg_rows_db->exec('DROP TABLE search_items');
	$pg_rows_db->exec('CREATE TABLE search_items (url TEXT, title TEXT, description TEXT, content TEXT, page_id INT, timestamp INT)');
	$pg_rows_db->exec('CREATE TABLE page (page_id INTEGER PRIMARY KEY, page_name TEXT, page_title TEXT, page_style INT, page_folder INT)');
	$pg_rows_db->exec('CREATE TABLE style (style_id INTEGER PRIMARY KEY, style_tree_json TEXT)');
	$pg_rows_db->exec('CREATE TABLE shared_components (id INTEGER PRIMARY KEY, system_region_config TEXT)');
	$pg_rows_db->exec('CREATE TABLE translation_strings (id INTEGER PRIMARY KEY, source_text TEXT)');
	$pg_rows_db->exec('CREATE TABLE translation_uses (string_id INT, owner_type TEXT, owner_id INT, field TEXT)');
	$pg_rows_db->exec('CREATE TABLE translations (string_id INT, language TEXT, text TEXT)');
	$pg_rows_db->exec("INSERT INTO page VALUES (9, 'recipe', 'Recipe', 3, 1)");
	$pg_rows_db->prepare('INSERT INTO style VALUES (3, ?)')->execute(array(json_encode(pg_rows_node('root', array(), array(pg_rows_node('shared_ref', array('sharedId' => 1)))))));
	$pg_rows_db->prepare('INSERT INTO shared_components VALUES (1, ?)')->execute(array(json_encode($pg_rows_cfg)));

	foreach ($pg_rows_out['text'] as $code => $text) {
		$pg_rows_db->prepare('INSERT INTO search_items VALUES (?, ?, ?, ?, 9, 100)')->execute(array('recipe?r=' . $code, $code, '', $text));
	}

	foreach ($pg_rows_input['words'] as $source => $text) {
		$pg_rows_db->prepare('INSERT INTO translation_strings (source_text) VALUES (?)')->execute(array($source));
		$id = (int) $pg_rows_db->lastInsertId();
		$pg_rows_db->prepare("INSERT INTO translations VALUES ($id, 'en', ?)")->execute(array($text));
		$pg_rows_db->prepare("INSERT INTO translation_uses SELECT $id, 'form_records', forms.page_id, 'r' || forms.id || ':' || form_data.form_field_id FROM form_data INNER JOIN forms ON forms.id = form_data.form_id WHERE form_data.data = ?")->execute(array($source));
	}

	foreach ($pg_rows_input['search'] as $query) {
		$pg_rows_out['found'][$query] = array_column(pg_search_rows_translated($query, '', ''), 'title');
	}

	echo json_encode($pg_rows_out);
	exit;
}

$pg_rows_out['changed'] = pg_search_rows_changed();
$pg_rows_out['due'] = array_keys(pg_search_rows_due());
$pg_rows_out['due_again'] = array_keys(pg_search_rows_due());

echo json_encode($pg_rows_out);
