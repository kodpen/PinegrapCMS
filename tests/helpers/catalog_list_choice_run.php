<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Draws the dots of a designed Catalog List's cards
 * (includes/fn/catalog_list_choice.php) over a shop in an in-memory SQLite
 * database and prints the answers with the number of statements they took as
 * JSON. The members a visitor may not see are left out by the product's own
 * pg_catalog_closed_products() and pg_catalog_group_closed(); only the
 * database and what the visitor may open are given here. A process of its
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

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$ran = 0;

function db_items($sql)
{
	$GLOBALS['ran']++;

	return array_map(function ($row) {
		return array_map(function ($value) { return ($value === null) ? null : (string) $value; }, $row);
	}, $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_ASSOC));
}

function db_page_items($sql) { return db_items($sql); }
function lang($text) { return is_array($text) ? str_replace('{var:1}', $text['vars'], $text['string']) : $text; }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function encode_url_path($path) { return implode('/', array_map('rawurlencode', explode('/', $path))); }
function pg_catalog_reach_visitor() { return $GLOBALS['reach']; }
function pg_shop_rows_pictures($rows) { return $rows; }
function pg_file_page_address($name, $base) { return ($name === '') ? '' : $base . $name; }
function pg_product_picture_url($name, $base) { return pg_file_page_address($name, $base); }
function pg_product_attribute_title($label, $name) { return ((string) $label !== '') ? $label : $name; }
function pg_product_attribute_several_sql($column) { return ''; }
function pg_product_attribute_settings() { return $GLOBALS['settings']; }
function pg_product_attribute_setting($id) { return $GLOBALS['settings'][$id]; }
function pg_product_attribute_open_pictures($rows, $open) { return $rows; }

// The functions $names of a file, from its own text.
function choice_load($file, array $names)
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));

	foreach ($names as $name) {
		if (!preg_match('/^function &?' . $name . '\(.*?^\}/ms', $source, $found)) {
			throw new RuntimeException($name . '() is not in ' . $file);
		}

		eval(preg_replace('/^\s*require_once\(.*$/m', '', $found[0]));
	}
}

// The constants of the kinds, and the file under test without what it loads.
foreach (file(PG_FUNCTIONS_DIR . '/includes/fn/product_attribute_kinds.php') as $line) {
	if (preg_match("/^define\('PG_ATTRIBUTE_\w+', '\w+'\);/", $line)) {
		eval($line);
	}
}

choice_load('includes/fn/catalog_reach.php', array('pg_catalog_group_closed', 'pg_catalog_closed_products'));
choice_load('includes/fn/product_attribute_choice.php', array('pg_product_attribute_kind_pressed', 'pg_product_attribute_option_mark', 'pg_product_attribute_looks'));
choice_load('includes/fn/product_attribute_kinds.php', array('pg_product_attribute_option_drawn'));
eval(preg_replace('/^(<\?php|require_once\(.*)$/m', '', str_replace("\r\n", "\n", file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/catalog_list_choice.php'))));

// The alt texts of the members' pictures.
function pg_shop_picture_text($id, $name) { return ((int) $id === 101) ? 'Red "mug"' : ''; }

$settings = array(
	1 => array('kind' => 'color', 'role' => 'choice'),
	2 => array('kind' => 'button', 'role' => 'choice'),
	3 => array('kind' => 'swatch', 'role' => 'view'),
);

$pdo->exec('CREATE TABLE products (id INTEGER, address_name, image_name, price INTEGER, enabled INTEGER)');
$pdo->exec('CREATE TABLE product_groups (id INTEGER, enabled INTEGER, display_type)');
$pdo->exec('CREATE TABLE products_groups_xref (product INTEGER, product_group INTEGER, sort_order INTEGER)');
$pdo->exec('CREATE TABLE products_attributes_xref (product_id INTEGER, attribute_id INTEGER, option_id INTEGER, sort_order INTEGER)');
$pdo->exec('CREATE TABLE product_attributes (id INTEGER, name, label)');
$pdo->exec('CREATE TABLE product_groups_attributes_xref (product_group_id INTEGER, attribute_id INTEGER, sort_order INTEGER)');
$pdo->exec('CREATE TABLE product_attribute_options (id INTEGER, product_attribute_id INTEGER, label, sort_order INTEGER, color, color2, image_name)');
$pdo->exec("INSERT INTO product_attributes VALUES (1, 'Colour', 'Colour'), (2, 'Size', 'Size'), (3, 'Tone', 'Tone')");

for ($o = 1; $o <= 8; $o++) {
	// The eighth has no color.
	$pdo->exec("INSERT INTO product_attribute_options VALUES (" . (10 + $o) . ", 1, 'Colour $o', $o, '" . (($o < 8) ? '00000' . $o : '') . "', '', '')");
}

$pdo->exec("INSERT INTO product_attribute_options VALUES (21, 2, 'S', 1, '', '', ''), (22, 2, 'M', 2, '', '', '')");

// Set $set of $count members, each a color; product ids are set * 100 + color.
function choice_set($set, $count)
{
	global $pdo;

	$pdo->exec("INSERT INTO product_groups VALUES ($set, 1, 'select')");
	$pdo->exec("INSERT INTO product_groups_attributes_xref VALUES ($set, 2, 1), ($set, 1, 2)");

	for ($o = 1; $o <= $count; $o++) {
		$id = $set * 100 + $o;
		$pdo->exec("INSERT INTO products VALUES ($id, 'p-$id', 'p-$id.jpg', $id, 1)");
		$pdo->exec("INSERT INTO products_groups_xref VALUES ($id, $set, $o)");
		$pdo->exec("INSERT INTO products_attributes_xref VALUES ($id, 1, " . (10 + $o) . ", 0), ($id, 2, 21, 0)");
	}
}

$open = array('any' => false, 'all' => false, 'groups' => array());
$reach = $open;

// The cards of the sets and the products, with their dots.
function choice_draw(array $sets, array $products = array(), array $filters = array(), array $rows = array())
{
	$choice = pg_catalog_choice_open('/item/', '/', $filters);
	$html = '';
	$GLOBALS['ran'] = 0;

	if ($rows) {
		$kept = pg_catalog_choice_group_rows($choice, array_map(function ($set) {
			return array('id' => $set, 'display_type' => 'select');
		}, $sets), $rows);
	}

	foreach (array('group' => $sets, 'product' => $products) as $type => $ids) {
		foreach ($ids as $id) {
			$html .= '[' . $type . $id . ']' . pg_catalog_choice_card($choice, '<div><img data-pg-bind="src:image_url" src="/a.jpg"><h5 data-pg-bind="text:name">N</h5></div>', $type, $id, '/a.jpg');
		}
	}

	$html = pg_catalog_choice_draw($choice, $html);
	$cards = array();

	foreach (array_slice(explode('[', $html), 1) as $card) {
		preg_match_all('~aria-checked="(\w+)" href="/item/p-(\d+)"~', $card, $dots);
		$cards[strstr($card, ']', true)] = array(
			'dots' => array_map('intval', $dots[2]),
			'own'  => (int) array_search('true', array_combine($dots[2], $dots[1]) ?: array(), true),
			'more' => preg_match('/>\+(\d+)</', $card, $m) ? (int) $m[1] : 0,
			'html' => $card,
		);
	}

	return array('cards' => $cards, 'ran' => $GLOBALS['ran'], 'picks' => $choice['picks'], 'kept' => isset($kept) ? array_column($kept, 'pid') : null);
}

choice_set(1, 8);
choice_set(2, 3);
choice_set(3, 1);
$answer = array();

$answer['plain'] = choice_draw(array(1, 2, 3), array(107, 202));
$pdo->exec('UPDATE products SET enabled = 0 WHERE id IN (102, 103)');
$answer['off'] = choice_draw(array(1));
$pdo->exec('UPDATE products SET enabled = 1');

// Product 201 stands in group 9 as well, which no visitor may open; 202 in
// the open group 8 too. Set 2 itself is closed.
$pdo->exec("INSERT INTO product_groups VALUES (8, 1, 'browse')");
$pdo->exec('INSERT INTO products_groups_xref VALUES (202, 8, 1)');
$reach = array('any' => true, 'all' => false, 'groups' => array(2 => false, 8 => true));
$answer['closed'] = choice_draw(array(1, 2), array(202));
$reach = $open;

$rows = array();

foreach (array(104, 102, 203) as $id) {
	$rows[] = array('gid' => (string) (int) ($id / 100), 'pid' => (string) $id, 'price' => (string) $id);
}

$answer['followed'] = choice_draw(array(1, 2), array(), array(1 => 12), $rows);
$answer['followed_size'] = choice_draw(array(1, 2), array(), array(2 => 21), $rows);
$reach = array('any' => true, 'all' => false, 'groups' => array(2 => false));
$answer['followed_closed'] = choice_draw(array(1, 2), array(), array(1 => 12), $rows);
$reach = $open;

$many = range(20, 67);

foreach ($many as $set) {
	choice_set($set, 6);
}

$answer['many'] = array('ran' => choice_draw($many)['ran']);
$answer['one'] = array('ran' => choice_draw(array(20))['ran']);
$settings = array(1 => array('kind' => 'text', 'role' => 'choice'), 3 => array('kind' => 'color', 'role' => 'view'));
$answer['none'] = pg_catalog_choice_open('/item/', '/', array());

echo json_encode($answer);
