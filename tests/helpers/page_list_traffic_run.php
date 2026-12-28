<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Reads the pages list of a small site batch by batch on an in-memory SQLite
 * database, in a PHP of its own so its stubs meet no other test's functions:
 * the list's source, the driver and the impact figures are the product's own
 * code. The view and the sort come as JSON in the first argument; prints one
 * JSON object for tests/page_list_traffic_test.php.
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
set_error_handler(function ($severity, $message, $file, $line) {
    if (!(error_reporting() & $severity)) {
        return false;
    }
    throw new ErrorException($message, 0, $severity, $file, $line);
});

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('VISITOR_TRACKING', true);

// PDO's own sqliteCreateFunction() is deprecated from PHP 8.5 on.
$class = class_exists('Pdo\\Sqlite') ? 'Pdo\\Sqlite' : 'PDO';
$define = ($class === 'PDO') ? 'sqliteCreateFunction' : 'createFunction';
$pdo = new $class('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$queries = array();
$ask = json_decode((string) $argv[1], true);

// The servers' functions the figure uses; IF() is written as PG_IF(), and
// the null-safe comparison as SQLite's IS.
$pdo->$define('LOG10', function ($number) { return ($number > 0) ? log10($number) : null; }, 1);
$pdo->$define('PG_IF', function ($when, $then, $else) { return $when ? $then : $else; }, 3);

$pdo->exec('CREATE TABLE page (page_id INTEGER PRIMARY KEY, page_name TEXT, page_folder INTEGER, page_style INTEGER, mobile_style_id INTEGER, layout_type TEXT, page_tree_json TEXT,
    page_search INTEGER, page_home TEXT, page_type TEXT, comments INTEGER, seo_score INTEGER, seo_flags INTEGER, seo_checked_at INTEGER, seo_analysis_current INTEGER, sitemap INTEGER,
    page_user INTEGER, page_timestamp INTEGER)');
$pdo->exec('CREATE TABLE folder (folder_id INTEGER PRIMARY KEY, folder_name TEXT, folder_access_control_type TEXT, folder_archived INTEGER)');
$pdo->exec('CREATE TABLE style (style_id INTEGER PRIMARY KEY, style_name TEXT)');
$pdo->exec('CREATE TABLE user (user_id INTEGER PRIMARY KEY, user_username TEXT)');
$pdo->exec('CREATE TABLE custom_form_pages (page_id INTEGER, form_name TEXT, enabled INTEGER)');
$pdo->exec('CREATE TABLE form_list_view_pages (page_id INTEGER, custom_form_page_id INTEGER, collection TEXT)');
$pdo->exec('CREATE TABLE form_fields (page_id INTEGER, rss_field TEXT)');
$pdo->exec('CREATE TABLE visitor_content_hourly (page_id INTEGER, item_type TEXT, item_id INTEGER, stat_date TEXT, views INTEGER)');
$pdo->exec("INSERT INTO folder VALUES (1, 'Public', 'public', 0), (2, 'Old', 'public', 1)");
$pdo->exec("INSERT INTO style VALUES (1, 'Plain')");
$pdo->exec("INSERT INTO user VALUES (1, 'editor')");

// 24 pages, one of them archived: every fourth without a visit, every fifth
// never scored; visits of an old day, and of a record with the id of a page
// on a page that is gone, which count for none. Every third page is a list of
// a form with three RSS fields.
for ($id = 1; $id <= 24; $id++) {
    $type = ($id % 3) ? 'standard' : 'form list view';
    $pdo->exec('INSERT INTO page VALUES (' . $id . ", 'page-" . $id . "', " . (($id === 24) ? 2 : 1) . ", 1, 0, 'system', NULL, 1, 'no', '" . $type . "', 0, " . (10 * ($id % 9)) . ', 0, '
        . (($id % 5) ? 1700000000 : 0) . ', 1, 1, 1, ' . (1700000000 + $id % 6) . ')');

    if ($type !== 'standard') {
        $pdo->exec('INSERT INTO form_list_view_pages VALUES (' . $id . ", 900, 'a'), (" . $id . ", 900, 'b')");
    }

    if ($id % 4) {
        $pdo->exec('INSERT INTO visitor_content_hourly VALUES (' . $id . ", '', 0, '2026-12-20', " . ($id % 3 + 1) . '), (' . $id . ", 'form', 7, '2026-12-21', 40)");
    }

    $pdo->exec('INSERT INTO visitor_content_hourly VALUES (' . $id . ", '', 0, '2026-01-01', 5000), (0, 'page', " . $id . ", '2026-12-20', 700)");
}

$pdo->exec("INSERT INTO form_fields VALUES (900, 'title'), (900, 'description'), (900, 'content'), (900, '')");

function db_q($sql, array $params = array())
{
    global $pdo, $queries;

    $queries[] = $sql;
    $query = $pdo->prepare(str_replace(' <=> NULL', ' IS NULL', preg_replace('/\bIF\(/', 'PG_IF(', $sql)));

    // SQLite never finds a number equal to its text, MySQL does.
    foreach (array_values($params) as $at => $value) {
        $query->bindValue($at + 1, is_numeric($value) ? (int) $value : $value, is_numeric($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }

    $query->execute();

    return $query;
}

function lang($text) { return is_array($text) ? $text['string'] : $text; }
function e($text) { return str_replace("'", "''", (string) $text); }
function pg_visitor_rollup_ready() { return true; }
function pg_seo_schema_ready() { return true; }
function pg_seo_structure_schema_ready() { return false; }
function pg_seo_impact_since($days) { return '2026-12-01'; }
function pg_multi_page_design_ready() { return true; }
function pg_recycle_bin_folder_ids() { return array(); }
function pg_pages_bin_sql($ids, $in) { return ''; }
function get_access_control_type($id) { return 'public'; }
function get_page_type_names() { return array(); }
function pg_list_label_order($column, $names) { return $column; }
function pg_list_cell($html = '', $class = '', $attributes = array()) { return array('html' => $html, 'class' => $class, 'attributes' => $attributes); }
function pg_page_quick_edit_columns($user = null) { return array(); }
function pg_list_state($list, $columns, $default) { global $ask; return array('sorts' => array(array('sort' => $ask['sort'], 'order' => $ask['order']))); }

// What the row builder is handed.
function pg_page_list_rows($view, $records)
{
    return array_map(function ($record) { return array('id' => $record['page_id'], 'cells' => array(), 'record' => $record); }, $records);
}

// The product's file, reading its results from SQLite; what it loads is
// loaded here.
function page_list_traffic_run_code($file)
{
    return preg_replace('/^\s*require_once\(.*$/m', '', str_replace(array('mysqli_fetch_assoc($result)', 'mysqli_fetch_row($result)', 'function pg_page_list_rows('),
        array('$result->fetch(PDO::FETCH_ASSOC)', '$result->fetch(PDO::FETCH_NUM)', 'function page_list_traffic_run_drawn_rows('), file_get_contents(PG_FUNCTIONS_DIR . '/' . $file)));
}

eval('?>' . page_list_traffic_run_code('includes/fn/list_table.php'));
eval('?>' . page_list_traffic_run_code('includes/fn/page_list.php'));

foreach (array(
    'seo.php' => array('pg_seo_traffic_ready', 'pg_seo_impact_window_days', 'pg_seo_traffic_join', 'pg_seo_traffic_views', 'pg_seo_impact_sql', 'pg_seo_impact_value'),
    'includes/fn/list_table_edit.php' => array('pg_list_table_record_row'),
) as $file => $functions) {
    foreach ($functions as $function) {
        preg_match('/^function ' . $function . '\(.*?^}/ms', page_list_traffic_run_code($file), $code);
        eval($code[0]);
    }
}

$source = pg_page_list_source(array('id' => 1, 'role' => 0), array('filter' => $ask['filter']));
$walk = array('rows' => array(), 'totals' => array(), 'queries' => array());
$cursor = null;

do {
    $queries = array();
    $page = pg_list_table_page($source, array(), $cursor, 5);
    $walk['queries'][] = $queries;
    $walk['totals'][] = $page['total'];
    $walk['rows'] = array_merge($walk['rows'], array_column($page['rows'], 'record'));
    $cursor = $page['next'];
} while (($cursor !== null) && (count($walk['queries']) < 20));

// A selection, and one row drawn again after a quick edit.
$queries = array();
$walk['selected'] = pg_list_table_selected_ids($source, array('mode' => 'ids', 'ids' => array(3, 7, 24)));
$walk['selected_queries'] = $queries;
$queries = array();
pg_list_table_record_row($source, 7);
$walk['edited_queries'] = $queries;

echo json_encode($walk);
