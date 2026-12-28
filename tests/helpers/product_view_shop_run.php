<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Draws the views of a shop's products (includes/fn/product_view_shop.php) on
 * a list and a product page over an in-memory SQLite database, and prints the
 * answers with the number of statements they took as JSON. A process of its
 * own, because the test runner has the real db_*().
 *
 * Not a test file.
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
	throw new ErrorException($message, 0, $severity, $file, $line);
});

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('PATH', '/');
define('OUTPUT_PATH', '/');
define('SOFTWARE_DIRECTORY', 'pinegrap');
define('OUTPUT_SOFTWARE_DIRECTORY', 'pinegrap');

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$ran = 0;
$once = array();
$closed_groups = array();

function db_items($sql)
{
	$GLOBALS['ran']++;

	return array_map(function ($row) {
		return array_map('strval', $row);
	}, $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_ASSOC));
}

function db_values($sql) { return array_map('current', db_items($sql)); }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function &_pg_once_state() { return $GLOBALS['once']; }
function pg_file_page_address($name, $base) { return ($name === '') ? '' : $base . $name . '?v=1'; }
function pg_catalog_group_closed($id) { return in_array((int) $id, $GLOBALS['closed_groups'], true); }
function pg_transliterate_to_ascii($text) { return $text; }
function pg_catalog_closed_products($ids) { return array(); }
function pg_product_attribute_title($label, $name) { return ((string) $label !== '') ? $label : $name; }
function pg_product_attribute_title_alone($title) { return rtrim($title, ': '); }
function pg_product_attribute_settings() { return $GLOBALS['settings']; }
function pg_product_attribute_role_ids($role) { return array_keys(array_filter($GLOBALS['settings'], function ($one) use ($role) { return $one['role'] === $role; })); }
function pg_product_attribute_open_pictures($rows, $open) { return $rows; }
function pg_product_pictures_open($names) { return array(); }

// A deleted file's name is blanked, as the product's own reader does.
function pg_product_rows_pictures_shown($rows)
{
	return array_map(function ($row) {
		return ($row['image_name'] === 'gone.jpg') ? array('image_name' => '') + $row : $row;
	}, $rows);
}

// The alt texts of product 2's pictures alone.
function pg_shop_picture_text($id, $name) { return ((int) $id === 2) ? 'Lamp, lit' : ''; }

foreach (file(PG_FUNCTIONS_DIR . '/includes/fn/product_attribute_kinds.php') as $line) {
	if (preg_match("/^define\('PG_ATTRIBUTE_\w+', '\w+'\);/", $line)) {
		eval($line);
	}
}

eval(preg_replace('/^(<\?php|\s*require_once\(.*)$/m', '', str_replace("\r\n", "\n", file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/product_view_shop.php'))));

function view_setting($list, $page = 1)
{
	return array('kind' => 'text', 'role' => 'view', 'view_list' => $list, 'view_product' => $page);
}

$pdo->exec('CREATE TABLE products (id INTEGER, name, image_name, enabled INTEGER)');
$pdo->exec('CREATE TABLE product_groups (id INTEGER, parent_id INTEGER)');
$pdo->exec('CREATE TABLE products_groups_xref (product INTEGER, product_group INTEGER, sort_order INTEGER)');
$pdo->exec('CREATE TABLE products_attributes_xref (product_id INTEGER, attribute_id INTEGER, option_id INTEGER, sort_order INTEGER, image_name)');
$pdo->exec('CREATE TABLE product_attributes (id INTEGER, name, label)');
$pdo->exec('CREATE TABLE product_attribute_options (id INTEGER, product_attribute_id INTEGER, label, sort_order INTEGER)');
$pdo->exec("INSERT INTO product_attributes VALUES (1, 'Light', 'Işık'), (2, 'Angle', '')");
// Written the other way round: the order is the option's own.
$pdo->exec("INSERT INTO product_attribute_options VALUES (12, 1, 'On', 2), (11, 1, 'Off', 1), (21, 2, 'Front', 1), (22, 2, 'Side', 2), (23, 2, 'Back', 3)");
// 1 has both, 2 only the second, 3 none, 4 a deleted file, 5 the first alone.
$pdo->exec("INSERT INTO products_attributes_xref VALUES (1, 1, 12, 1, 'p1-on.jpg'), (1, 1, 11, 2, 'p1-off.jpg'), (2, 1, 12, 1, 'p2-on.jpg'), (4, 1, 12, 1, 'gone.jpg'), (5, 1, 11, 1, 'p5-off.jpg'), (5, 1, 12, 2, '')");
$pdo->exec("INSERT INTO products_attributes_xref VALUES (1, 2, 21, 1, 'p1-front.jpg'), (1, 2, 22, 1, 'p1-side.jpg'), (1, 2, 23, 1, 'p1-back.jpg')");
$pdo->exec('INSERT INTO product_groups VALUES (50, 0), (51, 50), (52, 50)');

foreach (array(1, 2, 3, 4, 5) as $id) {
	$pdo->exec("INSERT INTO products VALUES ($id, 'P$id', 'p$id.jpg', 1)");
}

$pdo->exec('INSERT INTO products_groups_xref VALUES (3, 51, 1), (2, 51, 2), (3, 52, 1)');

// A list of the products and sets, as the renderer draws it.
function view_list(array $products, array $sets = array(), $tools = '', array $picks = array())
{
	$GLOBALS['ran'] = 0;
	$view = pg_product_view_list_open('/');
	$body = '';

	if (!$view) {
		return array('open' => false, 'ran' => $GLOBALS['ran']);
	}

	foreach (array('product' => $products, 'group' => $sets) as $type => $all) {
		foreach ($all as $id => $picture) {
			$body .= pg_product_view_card($view, '<div class="card"><a href="/x"><img data-pg-bind="src:image_url" src="' . $picture . '"></a></div>', $type, $id, $picture);
		}
	}

	return pg_product_view_list_draw($view, $tools . $body, $tools, $picks) + array('open' => true, 'ran' => $GLOBALS['ran']);
}

function view_pictures(array $ids)
{
	$rows = array();

	foreach ($ids as $id) {
		$rows[$id] = '/p' . $id . '.jpg?v=1';
	}

	return $rows;
}

$answer = array();
$settings = array(3 => array('kind' => 'color', 'role' => 'choice', 'view_list' => 'switch', 'view_product' => 1));
$answer['none'] = view_list(view_pictures(array(1, 2)));
$ran = 0;
$answer['none_page'] = array('html' => pg_product_view_page('<img class="image" src="/p1.jpg">', array(1), 1, '/', PG_PRODUCT_VIEW_CLASSIC), 'canvas' => pg_product_view_canvas_sample(), 'ran' => $ran);

$settings = array(1 => view_setting('switch'));
$tools = '<div class="pg-sw-toolbar d-flex">';
$answer['half'] = view_list(view_pictures(array(1, 2, 3, 4)), array(), $tools);
$answer['less'] = view_list(view_pictures(array(1, 3, 4, 5)));
$answer['set'] = view_list(array(), array(51 => '/p2.jpg?v=1'));
$answer['set_picked'] = view_list(array(), array(51 => '/p1.jpg?v=1'), '', array(51 => array('id' => 1)));
$closed_groups = array(51);
$answer['set_closed'] = view_list(array(), array(51 => '/p2.jpg?v=1'));
$closed_groups = array();

$settings = array(1 => view_setting('hover', 0));
$answer['hover'] = view_list(view_pictures(array(1, 3)));
$answer['hover_page'] = pg_product_view_page('<img class="image" src="/p1.jpg">', array(1), 1, '/', PG_PRODUCT_VIEW_CLASSIC);
$settings = array(1 => view_setting('off'));
$answer['off'] = view_list(view_pictures(array(1)));

$settings = array(1 => view_setting('switch'), 2 => view_setting('switch'));
$answer['two'] = view_list(view_pictures(array(1)));
$gallery = '<form><div class="pg-carousel-wrapper"><div class="carousel"><img data-pg-bind="src:image_url" src="/p1.jpg?v=1"></div></div></form>';
$once = array();
$ran = 0;
$answer['page'] = array('html' => pg_product_view_page($gallery, array(1, 2), 1, '/', PG_PRODUCT_VIEW_BOUND), 'ran' => $ran);
$answer['page_none'] = pg_product_view_page($gallery, array(3, 4), 3, '/', PG_PRODUCT_VIEW_BOUND);
$answer['page_set'] = pg_product_view_page('<p><a href="/x"><img class="image big" src="/s.jpg"></a></p>', array(3, 2), 0, '/', PG_PRODUCT_VIEW_CLASSIC);
$answer['canvas'] = pg_product_view_canvas_sample();
$ran = 0;
$many = array();

for ($i = 100; $i < 124; $i++) {
	$pdo->exec("INSERT INTO products_attributes_xref VALUES ($i, 1, 12, 1, 'p$i-on.jpg')");
	$many[] = $i;
}

$answer['many'] = view_list(view_pictures($many))['ran'];
$answer['one'] = view_list(view_pictures(array(100)))['ran'];

echo json_encode($answer);
