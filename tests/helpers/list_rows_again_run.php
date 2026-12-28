<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Reads rows of a small list again by their ids
 * (pg_list_table_again_answer()) on an in-memory SQLite database, in a PHP
 * of its own so its stubs meet no other test's functions. Prints one JSON
 * object for tests/open_screen_follows_test.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE products (id INTEGER PRIMARY KEY, name TEXT, price INTEGER, shop INTEGER, deleted INTEGER)');
$pdo->exec('CREATE TABLE brands (product_id INTEGER, brand TEXT)');

for ($id = 1; $id <= 60; $id++) {
	// Every tenth is of a shop the person may not see, 7 is in the bin.
	$pdo->exec("INSERT INTO products VALUES ($id, 'P$id', " . ($id * 100) . ', ' . (($id % 10) ? 1 : 2) . ', ' . (($id === 7) ? 1 : 0) . ')');
	$pdo->exec("INSERT INTO brands VALUES ($id, 'B$id')");
}

$queries = 0;

function db_q($sql, array $params = array())
{
	global $pdo, $queries;

	$queries++;
	$query = $pdo->prepare($sql);
	$query->execute(array_map('intval', $params));

	return $query;
}

function lang($text) { return is_array($text) ? $text['string'] : $text; }
function h($text) { return htmlspecialchars((string) $text); }
function pg_list_cell($html, $class = '', $attributes = array()) { return array('html' => $html, 'class' => $class, 'attributes' => $attributes); }
function pg_list_sort_value($levels) { return ''; }

eval('?>' . str_replace(array('mysqli_fetch_assoc($result)', 'mysqli_fetch_row($result)'), array('$result->fetch(PDO::FETCH_ASSOC)', '$result->fetch(PDO::FETCH_NUM)'),
	file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php')));

function again_source($joins)
{
	return pg_list_table_source(array(
		'list' => 'view_products',
		'records' => 'product',
		'columns' => array(
			'name' => array('heading' => 'Name', 'sort' => 'products.name'),
			'price' => array('heading' => 'Price', 'sort' => 'products.price'),
			'brand' => array('heading' => 'Brand', 'sort' => $joins ? 'brands.brand' : 'products.name'),
			'score' => array('heading' => 'Score', 'lazy' => true, 'hidden' => true, 'sortable' => false),
		),
		'from' => 'products',
		'joins' => $joins ? array('brands' => 'LEFT JOIN brands ON brands.product_id = products.id') : array(),
		'where' => 'products.shop = ? AND products.deleted = 0',
		'params' => array(1),
		'id' => 'products.id',
		'select' => 'products.name, products.price',
		'levels' => array(array('sort' => 'price', 'order' => 'desc')),
		'lazy' => function ($ids, $keys) {
			return array_combine($ids, array_map(function ($id) { return array('score' => pg_list_cell('S' . $id)); }, $ids));
		},
		'rows' => function ($records) {
			return array_map(function ($record) {
				return array('id' => $record['pg_lt_id'], 'cells' => array('name' => pg_list_cell(h($record['name'])), 'price' => pg_list_cell(number_format($record['price'] / 100, 2))));
			}, $records);
		},
	));
}

$out = array();

foreach (array('plain' => false, 'joined' => true) as $name => $joins) {
	$pdo->exec('UPDATE products SET price = 5 WHERE id = 3');
	$queries = 0;
	$answer = pg_list_table_again_answer(again_source($joins), array(3, 7, 10, 12, 99));
	$out[$name] = array('ids' => array_column($answer['rows'], 'id'), 'price' => $answer['rows'][1]['cells']['price']['html'], 'keys' => array_keys($answer['rows'][0]['cells']), 'more' => array_keys($answer));
	$queries = 0;
	$out[$name]['many'] = count(pg_list_table_again_answer(again_source($joins), range(1, 40))['rows']);
	$out[$name]['queries'] = $queries;
	$shown = pg_list_table_again_answer(pg_list_table_show(again_source($joins), array('score')), array(12));
	$out[$name]['score'] = $shown['rows'][0]['cells']['score']['html'] ?? null;
	$out[$name]['none'] = pg_list_table_again_answer(again_source($joins), array())['rows'];
}

$html = pg_list_table_html(again_source(false), array('rows' => array(), 'next' => null, 'total' => 0), 'Products');
$out['attribute'] = (strpos($html, ' data-pg-records="product"') !== false);

echo json_encode($out);
