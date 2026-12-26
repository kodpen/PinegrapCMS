<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Reads the products list of a small shop batch by batch on an in-memory
 * SQLite database, in a PHP of its own so its stubs meet no other test's
 * functions: the driver, the list's joins and the impact figures are the
 * product's own code. The sort comes as JSON in the first argument; prints
 * one JSON object for tests/product_list_traffic_test.php.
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

// The servers' functions the figure uses; IF() is written as PG_IF(), and
// the null-safe comparison as SQLite's IS.
$pdo->$define('CONCAT', function ($text) { return (string) $text; }, 1);
$pdo->$define('LOG10', function ($number) { return ($number > 0) ? log10($number) : null; }, 1);
$pdo->$define('PG_IF', function ($when, $then, $else) { return $when ? $then : $else; }, 3);

$pdo->exec('CREATE TABLE products (id INTEGER PRIMARY KEY, timestamp INTEGER, seo_score INTEGER, seo_checked_at INTEGER)');
$pdo->exec('CREATE TABLE visitor_content_hourly (item_type TEXT, item_id INTEGER, stat_date TEXT, views INTEGER)');

// 23 products: every fourth without a visit, every fifth never scored, some
// with the same figure; visits of an old day and of a product group with the
// same id, which count for none.
for ($id = 1; $id <= 23; $id++) {
    $pdo->exec('INSERT INTO products VALUES (' . $id . ', ' . (1700000000 + $id % 6) . ', ' . (10 * ($id % 9)) . ', ' . (($id % 5) ? 1700000000 : 0) . ')');

    if ($id % 4) {
        $pdo->exec("INSERT INTO visitor_content_hourly VALUES ('product', " . $id . ", '2026-12-20', " . ($id % 3 + 1) . "), ('product', " . $id . ", '2026-12-21', 40)");
    }

    $pdo->exec("INSERT INTO visitor_content_hourly VALUES ('product', " . $id . ", '2026-01-01', 5000), ('product_group', " . $id . ", '2026-12-20', 700)");
}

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
function pg_seo_impact_since($days) { return '2026-12-01'; }

// The driver reads its results from SQLite.
function product_list_traffic_run_code($file)
{
    return str_replace(array('mysqli_fetch_assoc($result)', 'mysqli_fetch_row($result)'), array('$result->fetch(PDO::FETCH_ASSOC)', '$result->fetch(PDO::FETCH_NUM)'),
        file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));
}

eval('?>' . product_list_traffic_run_code('includes/fn/list_table.php'));

foreach (array(
    'seo.php' => array('pg_seo_traffic_ready', 'pg_seo_impact_window_days', 'pg_seo_traffic_join', 'pg_seo_traffic_views', 'pg_seo_impact_sql', 'pg_seo_impact_value'),
    'includes/fn/product_list.php' => array('pg_product_list_joins', 'pg_product_list_impacts'),
) as $file => $functions) {
    foreach ($functions as $function) {
        preg_match('/^function ' . $function . '\(.*?^}/ms', product_list_traffic_run_code($file), $code);
        eval($code[0]);
    }
}

$source = pg_list_table_source(array(
    'list' => 'view_products',
    'columns' => array(
        'impact' => array('heading' => 'Impact', 'sort' => pg_seo_impact_sql('products.seo_score', 'products.seo_checked_at')),
        'last_modified' => array('heading' => 'Last Modified', 'sort' => 'products.timestamp'),
    ),
    'from' => 'products',
    'joins' => pg_product_list_joins(),
    'id' => 'products.id',
    'id_order' => 'asc',
    'select' => 'products.id, products.seo_score, products.seo_checked_at',
    'levels' => array(json_decode((string) $argv[1], true)),
    'rows' => function ($records) {
        return array_map(function ($record) { return array('id' => $record['id'], 'cells' => array(), 'record' => $record); }, pg_product_list_impacts($records));
    },
));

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

echo json_encode($walk);
