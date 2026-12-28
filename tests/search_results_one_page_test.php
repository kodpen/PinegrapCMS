<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what the Search Results widget reads for the page it draws
 * (_render_system_widget_search_results(), includes/fn/widgets.php): the
 * address and the price of the drawn rows alone, one query a kind, with the
 * same rows, order and figures as when every match was read by itself. Also
 * get_price_range() with the groups of a list read together
 * (_pg_sw_search_groups_read()), and how a result is told apart
 * (pg_search_result_key()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/php_run.php');

// A shop in US dollars in a process of its own, its tables held as arrays.
// $market 2 is a market in euro at 0.90 that rounds up to .99; $offers is
// what get_discounted_product_prices() answers, an offer or a buyer's agreed
// prices. $body runs in the namespace the storefront's files are read into,
// where the database functions hand out the arrays.
function _search_one_page_run($body, $market = 0, $offers = array(), $synonyms = false)
{
	$shop = <<<'PHP'
define('PATH', '/');
define('URL_SCHEME', 'https://');
define('HOSTNAME', 'shop.example');
define('ECOMMERCE', true);
define('SEARCH_TYPE', 'advanced');
define('BASE_CURRENCY_CODE', 'USD');
define('BASE_CURRENCY_SYMBOL', '$');
define('VISITOR_CURRENCY_CODE', VISITOR_MARKET_ID ? 'EUR' : 'USD');
define('VISITOR_CURRENCY_SYMBOL', VISITOR_MARKET_ID ? '&euro;' : '$');
define('VISITOR_CURRENCY_CODE_FOR_OUTPUT', '');
define('VISITOR_CURRENCY_EXCHANGE_RATE', VISITOR_MARKET_ID ? 0.9 : 1);
define('VISITOR_MARKET_ROUNDING', 'end99');
$_SERVER['REQUEST_URI'] = '/search?query=mug';
$_SERVER['HTTP_HOST'] = 'shop.example';
$_SESSION = array();
require_once $pg_dir . '/functions.php';

$sql_log = array();
$products = array();
$groups = array(
	50 => array('id' => '50', 'parent_id' => '0', 'enabled' => '1', 'address_name' => 'nested'),
	51 => array('id' => '51', 'parent_id' => '50', 'enabled' => '1', 'address_name' => 'below'),
	52 => array('id' => '52', 'parent_id' => '51', 'enabled' => '1', 'address_name' => 'two-below'),
	53 => array('id' => '53', 'parent_id' => '50', 'enabled' => '0', 'address_name' => 'switched-off'),
	54 => array('id' => '54', 'parent_id' => '0', 'enabled' => '1', 'address_name' => 'tasse-ü'),
	55 => array('id' => '55', 'parent_id' => '0', 'enabled' => '1', 'address_name' => 'empty'),
	56 => array('id' => '56', 'parent_id' => '0', 'enabled' => '1', 'address_name' => 'donations'),
	57 => array('id' => '57', 'parent_id' => '0', 'enabled' => '1', 'address_name' => 'disabled-product'),
);

for ($id = 1; $id <= 40; $id++) {
	$products[$id] = array('id' => (string) $id, 'address_name' => 'mug-' . $id, 'price' => (string) (995 + $id * 37),
		'selection_type' => ($id === 9) ? 'donation' : 'quantity', 'enabled' => ($id === 8) ? '0' : '1');
}

// group, product
$xref = array(array(50, 11), array(51, 12), array(51, 8), array(52, 13), array(52, 11), array(53, 40), array(54, 7), array(56, 9), array(57, 8));
$fixed = array(5 => '1200', 13 => '300', 24 => '7777');

function rows_of($sql, $params = array())
{
	global $products, $groups, $xref, $fixed, $sql_log;

	$sql = trim(preg_replace('/\s+/', ' ', $sql));
	foreach ($params as $param) {
		$sql = preg_replace('/\?/', "'" . $param . "'", $sql, 1);
	}
	$sql_log[] = $sql;
	$in = function ($column) use ($sql) {
		if (preg_match('/\b' . $column . ' IN \(([^)]*)\)/', $sql, $m)) {
			return array_map(function ($v) { return trim($v, " '"); }, explode(',', $m[1]));
		}
		return preg_match('/\b' . $column . " = '([^']*)'/", $sql, $m) ? array($m[1]) : null;
	};
	$found = array();

	if (strpos($sql, 'FROM market_prices') !== false) {
		foreach ($in('product_id') as $id) {
			if (isset($fixed[$id])) $found[] = array('product_id' => $id, 'price' => $fixed[$id]);
		}
	} elseif (strpos($sql, 'FROM products_groups_xref') !== false) {
		foreach ($xref as $pair) {
			$product = $products[$pair[1]];
			if (in_array((string) $pair[0], $in('products_groups_xref.product_group') ?: $in('product_group'), true) && $product['enabled'] === '1' && $product['selection_type'] !== 'donation') {
				$found[] = array('product_group' => (string) $pair[0], 'id' => $product['id'], 'price' => $product['price']);
			}
		}
	} elseif (strpos($sql, 'FROM product_groups') !== false || strpos($sql, 'FROM products') !== false) {
		foreach ((strpos($sql, 'FROM product_groups') !== false) ? $groups : $products as $row) {
			foreach (array('id', 'parent_id', 'address_name') as $column) {
				$wanted = $in($column);
				if ($wanted !== null && !in_array($row[$column], $wanted, true)) continue 2;
			}
			if (strpos($sql, "enabled = '1'") !== false && $row['enabled'] !== '1') continue;
			$found[] = $row;
		}
	} elseif (strpos($sql, 'FROM page') !== false) {
		$found[] = array('page_name' => 'product', 'page_id' => '3');
	} elseif (strpos($sql, 'FROM files') !== false) {
		// The promoted addresses name no file.
	} else {
		throw new \Exception('No table for: ' . $sql);
	}

	return $found;
}

// The files read twice name their constants twice.
function define($name, $value) { return \defined($name) || \define($name, $value); }
function db_items($sql, $key = '') { return rows_of($sql); }
function db_item($sql) { $rows = rows_of($sql); return $rows ? $rows[0] : null; }
function db_value($sql)
{
	$rows = rows_of($sql);
	if (!$rows) return '';
	preg_match('/^SELECT (\w+)/', trim($sql), $m);
	return $rows[0][$m[1]];
}
function db_q($sql, $params = array()) { return new \ArrayIterator(rows_of($sql, $params)); }
function mysqli_fetch_assoc($rows) { $row = $rows->current(); $rows->next(); return $row; }
function pg_schema_has($table, $column = null) { return true; }
function pg_markets_ready() { return true; }
function e($text) { return addslashes((string) $text); }
function generate_url_id() { return 3; }
function get_discounted_product_prices($for_member = true) { return $GLOBALS['offers']; }
function pg_erp_member_prices() { return array(); }
function pg_search_record_visit_term($query) {}
function pg_site_search_count($query, $total) {}
function pg_preview_as_viewer() { return array('signed_in' => true, 'role' => 1); }
function pg_preview_as_rows($rows, $keys = array()) { return $rows; }
function pg_recycle_bin_folder_ids() { return array(); }
// Every picture's file is there; shop_deleted_pictures_test.php tests the rest.
function pg_shop_rows_pictures($rows, $id_key = 'id', $name_key = 'image_name') { return $rows; }
function pg_designer_not_binned_sql($column) { return ''; }
function pg_search_items_live_sql($binned) { return ''; }
function pg_search_synonyms() { return $GLOBALS['synonyms'] ? array(array('mug', 'cup')) : array(); }
function pg_search_promoted()
{
	return $GLOBALS['synonyms'] ? array(array('terms' => array('mug'), 'url' => 'product/mug-14', 'title' => 'Our mug'),
		array('terms' => array('mug'), 'url' => 'product/tasse-ü', 'title' => 'Our group')) : array();
}
function pg_tr_search_pages($query) { return array(); }
function pg_tr_search_records($query, $folders, $live) { return array(); }
function _pg_sw_search_attach_sections($rows, $query) { return $rows; }

// Three pages, three records and three files.
function pg_search_fulltext_items($sql, array $params)
{
	if (strpos($sql, 'MATCH(keywords) AGAINST (?) AS score') !== false) return array();
	$rows = array();
	foreach (array('page', 'record', 'file') as $n => $kind) {
		for ($i = 1; $i <= 3; $i++) {
			$rows[] = array('id' => $n * 10 + $i, 'url' => $kind . '-' . $i . ($kind === 'file' ? '.pdf' : ($kind === 'record' ? '?r=A' . $i : '')),
				'title' => ($i === 2 ? 'Mug ' : 'Other ') . $kind . ' ' . $i, 'description' => 'About ' . $kind,
				'page_id' => ($kind === 'file') ? 0 : $i, 'page_name' => ($kind === 'record') ? 'topic' : 'page-' . $i, 'page_title' => 'Topic');
		}
	}
	return $rows;
}

// Forty products and the groups for "mug"; "cup" finds five of them again
// and two groups "mug" does not.
function get_catalog_search_results($query, $group_id)
{
	global $products, $groups;
	$items = array();
	foreach ($products as $id => $product) {
		if ($product['enabled'] === '1' && ($query !== 'cup' || $id <= 5)) {
			$items[] = $product + array('type' => 'product', 'name' => 'SKU ' . $id, 'short_description' => ($id % 3) ? 'Mug ' . $id : 'Cup ' . $id, 'image_name' => ($id % 2) ? 'mug ' . $id . '.jpg' : '');
		}
		$group = 49 + $id;
		if (isset($groups[$group]) && $group !== 53 && ($query === 'cup') === in_array($group, array(50, 56), true)) {
			$items[] = $groups[$group] + array('type' => 'product group', 'name' => 'Group ' . $group, 'short_description' => '', 'image_name' => '');
		}
	}
	return $items;
}

// What one row showed when each match was read by itself.
function read_alone($item)
{
	$offers = get_discounted_product_prices();
	$price = '';
	if ($item['type'] === 'product group') {
		$item['price_range'] = get_price_range($item['id'], $offers);
		$item['display_type'] = 'select';
		$price = (string) get_price_info(array('item' => $item, 'discounted_product_prices' => $offers));
	} elseif ($item['selection_type'] !== 'donation') {
		$discounted = isset($offers[$item['id']]);
		$price = pg_product_price_output($item['id'], $item['price'], $discounted, $discounted ? $offers[$item['id']] : '', 'html');
	}
	return array('title' => ($item['short_description'] !== '') ? $item['short_description'] : $item['name'], 'type' => $item['type'],
		'url' => '/product/' . rawurlencode($item['address_name']) . '?previous_url_id=3',
		'full_url' => 'https://shop.example/product/' . rawurlencode($item['address_name']), 'price' => $price,
		'image' => ($item['image_name'] !== '') ? '/' . rawurlencode($item['image_name']) : '');
}

// The widget's page as a list of rows, with the queries it took.
function draw($page, $order, $per_page = 10)
{
	global $sql_log;
	$names = array('title', 'url', 'full_url', 'type', 'image', 'price', 'number');
	$cells = array();
	foreach ($names as $name) {
		$cells[] = array('type' => 'semantic', 'props' => array('tag' => 'p', 'cssClass' => 'cell-' . $name, 'text' => 'x', '_bindings' => array('text' => '__result_' . $name)), 'children' => array());
	}
	$tree = array('type' => 'root', 'props' => array(), 'children' => array(
		array('type' => 'semantic', 'props' => array('tag' => 'h2', 'cssClass' => 'heading', 'text' => 'x', '_bindings' => array('text' => '__results_heading')), 'children' => array()),
		array('type' => 'loop_area', 'props' => array(), 'children' => $cells)));
	$_GET = array('query' => 'mug', 'page_number' => $page);
	$sql_log = array();
	$html = _render_system_widget_search_results(json_encode($tree), 7, array('catalog_detail_page_id' => 3, 'product_group_id' => 1, 'results_per_page' => $per_page, 'result_order' => $order));
	$took = $sql_log;
	$columns = array();
	foreach ($names as $name) {
		preg_match_all('#<p[^>]*cell-' . $name . '[^>]*>(.*?)</p>#s', $html, $m);
		$columns[$name] = array_map('trim', $m[1]);
	}
	$rows = array();
	foreach ($columns['title'] as $i => $title) {
		foreach ($names as $name) $rows[$i][$name] = $columns[$name][$i];
	}
	preg_match('#<h2[^>]*>(.*?)</h2>#s', $html, $m);
	return array('rows' => $rows, 'heading' => isset($m[1]) ? $m[1] : $html, 'queries' => $took);
}

// Read here by name, so that the database functions above are the ones they
// call; a call to any other function reaches the loaded one.
// A function already written above stays the one given there.
$given = array_flip(get_defined_functions()['user']);
foreach (array('ecommerce', 'market_prices', 'site_search_tuning', 'widgets', 'content') as $file) {
	$source = preg_replace_callback('/^function (\w+)\(/m', function ($m) use ($given) {
		return isset($given['searchonepage\\' . strtolower($m[1])]) ? 'function _unused_' . $m[1] . '(' : $m[0];
	}, file_get_contents($pg_dir . '/includes/fn/' . $file . '.php'));
	// A function handed over by its name is looked for outside the namespace.
	$source = str_replace("'pg_search_promoted_row'", "'SearchOnePage\\pg_search_promoted_row'", $source);
	eval('namespace SearchOnePage; ?>' . $source);
}
PHP;

	$head = 'namespace SearchOnePage;
error_reporting(E_ALL);
set_error_handler(function ($no, $text, $file, $line) { if (error_reporting() & $no) { throw new \ErrorException($text, 0, $no, $file, $line); } return true; });
define("VISITOR_MARKET_ID", ' . (int) $market . ');
$offers = ' . var_export($offers, true) . ';
$synonyms = ' . var_export((bool) $synonyms, true) . ';
';

	// A namespace opens its file, so the page is one string read as a file.
	$answer = pg_test_php_run('eval(' . var_export($head . $shop . "\n" . $body, true) . ');');
	$error = is_array($answer) && isset($answer['error']) ? $answer['error'] : '';
	pg_assert_same('', $error, 'the page ran');

	return ($error === '') ? $answer : null;
}

// Every order on page 1, page 3 and the last page, for a guest, a buyer with
// agreed prices and a visitor from a market in euro, with and without
// synonyms and promoted addresses: each row as when it was read alone.
function test_search_results_one_page_draws_what_reading_each_match_drew()
{
	$body = <<<'PHP'
$rows = array('featured' => array(), 'catalog' => array(), 'pages' => array());
$listed = array();
foreach ($synonyms ? array('mug', 'cup') : array('mug') as $word) {
	foreach (get_catalog_search_results($word, 1) as $item) {
		$row = read_alone($item);
		if (isset($listed[$row['url']])) continue;
		$listed[$row['url']] = true;
		// The two promoted addresses leave the list below their line.
		if ($synonyms && in_array($item['address_name'], array('mug-14', 'tasse-ü'), true)) continue;
		$rows['catalog'][] = $row + array('group' => 'catalog');
	}
}
foreach ($synonyms ? array('mug-14' => 'Our mug', 'tasse-%C3%BC' => 'Our group') : array() as $name => $title) {
	$rows['featured'][] = array('title' => $title, 'url' => '/product/' . $name, 'full_url' => 'https://shop.example/product/' . $name, 'type' => 'page', 'image' => '', 'price' => '', 'group' => 'featured');
}
foreach (pg_search_fulltext_items('', array()) as $item) {
	$rows['pages'][] = array('title' => $item['title'], 'url' => '/' . $item['url'], 'full_url' => 'https://shop.example/' . $item['url'],
		'type' => pg_search_item_type($item), 'image' => '', 'price' => '', 'group' => 'pages');
}
$out = array('kinds' => array());
foreach (array('products', 'pages', 'relevance') as $order) {
	$all = pg_search_order_rows(array_merge($rows['featured'], $rows['catalog'], $rows['pages']), 'mug', $order);
	foreach (array(1, 3, (int) ceil(count($all) / 10)) as $page) {
		$expected = array();
		foreach (array_slice($all, ($page - 1) * 10, 10) as $i => $row) {
			$out['kinds'][$row['type']] = true;
			$expected[] = array('title' => $row['title'], 'url' => $row['url'], 'full_url' => $row['full_url'], 'type' => $row['type'],
				'image' => $row['image'], 'price' => $row['price'], 'number' => (string) (($page - 1) * 10 + $i + 1));
		}
		$drawn = draw($page, $order);
		$out['pages'][$order . ' ' . $page] = array('expected' => $expected, 'drawn' => $drawn['rows'], 'heading' => $drawn['heading'], 'total' => count($all));
	}
}
echo json_encode($out);
PHP;

	$offers = array(3 => 700, 7 => 1000, 12 => 900);
	$prices = array();

	foreach (array('guest' => array(0, array()), 'buyer' => array(0, $offers), 'market' => array(2, array())) as $who => $visitor) {
		foreach (array(false, true) as $tuned) {
			$answer = _search_one_page_run($body, $visitor[0], $visitor[1], $tuned);

			if ($answer === null) {
				return;
			}

			$name = $who . ($tuned ? ', tuned' : '');
			pg_assert_same(array('file', 'page', 'product', 'product group', 'record'), _search_one_page_sorted(array_keys($answer['kinds'])), $name . ': every kind is drawn');
			pg_assert_same(9, count($answer['pages']), $name . ': three pages in three orders');

			foreach ($answer['pages'] as $page => $part) {
				pg_assert_true(count($part['expected']) > 0, $name . ', ' . $page . ' has rows');
				pg_assert_same(count($part['expected']), count($part['drawn']), $name . ', ' . $page . ': rows');

				foreach ($part['expected'] as $i => $row) {
					pg_assert_same($row, isset($part['drawn'][$i]) ? $part['drawn'][$i] : null, $name . ', ' . $page . ', row ' . $i);
				}

				pg_assert_contains((string) $part['total'], $part['heading'], $name . ', ' . $page . ': the count');
			}

			$prices[$who] = implode(' ', array_column($answer['pages']['products 1']['drawn'], 'price'));
		}
	}

	pg_assert_true(($prices['guest'] !== $prices['buyer']) && ($prices['guest'] !== $prices['market']), 'each visitor has prices of their own');
	pg_assert_contains('&euro;', $prices['market']);
}

function _search_one_page_sorted($list)
{
	sort($list);

	return $list;
}

// Ten rows or forty, first page or last: the names of the products, those of
// the groups, the groups below them and their products, one query each.
function test_search_results_one_page_asks_once_a_kind()
{
	$body = <<<'PHP'
$count = function ($drawn) {
	$kinds = array();
	foreach ($drawn['queries'] as $sql) {
		preg_match('/ FROM (\w+)/', $sql, $m);
		$kinds[$m[1]] = (isset($kinds[$m[1]]) ? $kinds[$m[1]] : 0) + 1;
	}
	return $kinds;
};
echo json_encode(array('ten' => $count(draw(1, 'products', 10)), 'all' => $count(draw(1, 'products', 200)), 'last' => $count(draw(6, 'products', 10)),
	'third' => $count(draw(3, 'products', 10)),
	'sql' => array_values(array_filter(draw(1, 'products', 10)['queries'], function ($sql) { return strpos($sql, 'FROM products WHERE') !== false; }))));
PHP;
	$answer = _search_one_page_run($body);

	if ($answer === null) {
		return;
	}

	pg_assert_same(array('page' => 1, 'products' => 1, 'product_groups' => 2, 'products_groups_xref' => 1), $answer['ten'], 'six products and four groups');
	pg_assert_same(array('SELECT id, address_name FROM products WHERE id IN (1,2,3,4,5,6)'), $answer['sql'], 'the drawn products alone are named');
	pg_assert_same(array('page' => 1, 'products' => 1), $answer['third'], 'a page of products');
	pg_assert_same(1, $answer['all']['products'], 'forty products');
	pg_assert_same(1, $answer['all']['products_groups_xref'], 'the products of all groups');
	pg_assert_true($answer['all']['product_groups'] <= 4, 'the names, and a query a level');
	pg_assert_true(!isset($answer['last']['products']), 'a page of pages asks for no product');
}

// get_price_range() of every group by itself and out of the groups read
// together: nested groups, one with a disabled product, an offer or an
// agreed price, a market in another currency, donations, an empty group.
function test_search_results_one_page_group_range_reads_the_same_both_ways()
{
	$body = <<<'PHP'
$ids = array_keys($groups);
$out = array('alone' => array(), 'together' => array());
foreach ($ids as $id) $out['alone'][$id] = get_price_range($id, get_discounted_product_prices());
$sql_log = array();
$read = _pg_sw_search_groups_read($ids);
foreach ($ids as $id) $out['together'][$id] = get_price_range($id, get_discounted_product_prices(), $read);
$out['queries'] = count(preg_grep('/market_prices/', $sql_log, PREG_GREP_INVERT));
echo json_encode($out);
PHP;
	$ranges = array();

	foreach (array('guest' => array(0, array()), 'offer' => array(0, array(7 => 1000, 12 => 900)), 'agreed above the list' => array(0, array(13 => 9900)), 'market' => array(2, array())) as $who => $visitor) {
		$answer = _search_one_page_run($body, $visitor[0], $visitor[1]);

		if ($answer === null) {
			return;
		}

		pg_assert_same($answer['alone'], $answer['together'], $who);
		pg_assert_same(2, $answer['queries'], $who . ': one query for the groups below and one for the products');
		$ranges[$who] = $answer['together'];
	}

	pg_assert_same(4, $ranges['guest'][50]['number_of_products'], 'the group switched off and the disabled product are not counted');
	pg_assert_same('900', (string) $ranges['offer'][50]['smallest_price']);
	pg_assert_true($ranges['offer'][54]['discounted_products_exist']);
	pg_assert_same('9900', (string) $ranges['agreed above the list'][50]['largest_price']);
	pg_assert_same(300, $ranges['market'][50]['market']['smallest_price'], 'the price fixed in the market');
	pg_assert_same(0, $ranges['guest'][55]['number_of_products'], 'an empty group');
	pg_assert_false($ranges['guest'][56]['non_donation_products_exist'], 'a group of donations');
	pg_assert_false($ranges['guest'][57]['non_donation_products_exist'], 'a group whose only product is disabled');
}

// A product and a group with one number, or with one address, are two
// results; a page is its address.
function test_search_results_one_page_result_key()
{
	pg_assert_same('product:7', pg_search_result_key(array('type' => 'product', 'item_id' => '7', 'url' => '')));
	pg_assert_same('product group:7', pg_search_result_key(array('type' => 'product group', 'item_id' => 7, 'url' => '')));
	pg_assert_same('/shipping', pg_search_result_key(array('type' => 'page', 'url' => '/shipping?highlight=box#returns')));
}

// A promoted product is asked for by address once and leaves the catalog
// list; without catalog rows nothing is asked.
function test_search_results_one_page_promoted_product_is_listed_once()
{
	$item = function ($id, $type = 'product') {
		return array('title' => $type . $id, 'type' => $type, 'url' => '', 'item_id' => $id);
	};
	$found = array('featured' => array(), 'pages' => array(), 'limited' => false,
		'catalog' => array($item(7), $item(7, 'product group'), $item(8)));
	$asked = array();
	$apply = function ($found) use (&$asked) {
		return pg_search_tuning_apply('mug', $found, function () {
			return array();
		}, array(), array(array('terms' => array('mug'), 'url' => 'product/blue-mug', 'title' => '')), function ($entry) {
			return array('title' => 'Mug', 'type' => 'page', 'url' => '/' . $entry['url']);
		}, function ($addresses) use (&$asked) {
			$asked[] = $addresses;

			return array('product:7');
		});
	};
	$out = $apply($found);

	pg_assert_same(array('product group7', 'product8'), array_column($out['catalog'], 'title'), 'the group with the same number stays');
	pg_assert_same(array('Mug'), array_column($out['featured'], 'title'));
	pg_assert_same(array(array('/product/blue-mug')), $asked, 'one question for all promoted lines');

	$apply(array('catalog' => array()) + $found);
	pg_assert_same(1, count($asked), 'nothing in the catalog list, nothing asked');
}
