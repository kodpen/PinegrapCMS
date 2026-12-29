<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An import writes the options of a shop (in SQLite) that has the attribute
 * Size without a meaning: the meanings its attributes end up with, as JSON.
 * A process of its own, because the test runner has the real db_items().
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
define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');

if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
	echo json_encode(array('skipped' => true));
	exit;
}

$pg_shop = new PDO('sqlite::memory:');
$pg_shop->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pg_shop->sqliteCreateFunction('UNIX_TIMESTAMP', 'time');
$pg_shop->exec("CREATE TABLE product_attributes (id INTEGER PRIMARY KEY, name TEXT, label TEXT, several INT DEFAULT 0, kind TEXT DEFAULT 'text', role TEXT DEFAULT 'choice',
	meaning TEXT DEFAULT '', unit TEXT DEFAULT '', view_list TEXT DEFAULT 'switch', view_product INT DEFAULT 1,
	created_user_id INT, created_timestamp INT, last_modified_user_id INT, last_modified_timestamp INT)");
$pg_shop->exec('CREATE TABLE product_attribute_options (id INTEGER PRIMARY KEY, product_attribute_id INT, label TEXT, no_value INT DEFAULT 0, sort_order INT, amount NUMERIC DEFAULT 0, color TEXT DEFAULT "", color_2 TEXT DEFAULT "", image TEXT DEFAULT "", meaning_value TEXT DEFAULT "")');
$pg_shop->exec("INSERT INTO product_attributes (id, name, label) VALUES (1, 'Size', 'Size')");
$pg_shop->exec("INSERT INTO product_attributes (id, name, label, kind) VALUES (8, 'Length', 'Length', 'number'), (9, 'Safe', 'Safe', 'yesno')");
$pg_shop->exec("INSERT INTO product_attribute_options (id, product_attribute_id, label, amount) VALUES (81, 8, '1,5', 1.5), (91, 9, 'Has it', 0)");

function pg_schema_has() { return true; }
function pg_number_separators() { return array('decimal' => ',', 'thousands' => '.'); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function e($value) { return str_replace("'", "''", (string) $value); }
function db_items($sql) { global $pg_shop; return $pg_shop->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_value($sql) { return preg_match('/GET_LOCK|RELEASE_LOCK/', $sql) ? 1 : (current(db_items($sql)[0] ?? array('')) ?? ''); }
function db($sql) { global $pg_shop; return preg_match('/RELEASE_LOCK/', $sql) ? 1 : $pg_shop->exec($sql); }
function db_q($sql, $values = array()) { global $pg_shop; return $pg_shop->prepare($sql)->execute($values); }
function pg_import_product_option_told($attribute_id, $label, $made) {}
function pg_shop_insert_id() { global $pg_shop; return $pg_shop->lastInsertId(); }

foreach (array('text_direction', 'order_currency', 'collections', 'import_cell', 'list_paging', 'product_attributes', 'product_attribute_several', 'product_attribute_kinds_write', 'product_attribute_meanings') as $file) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/' . $file . '.php');
}

preg_match('/^function pg_import_product_option\(.*?^}/ms', str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/import/write_product.php')), $found);
eval(str_replace('mysqli_insert_id(db::$con)', 'pg_shop_insert_id()', $found[0]));

$open = array();
pg_import_product_option('Renk', 'Kırmızı', 1, $open);
pg_import_product_option('Renk', 'Mavi', 1);
pg_import_product_option('Size', 'M', 1);
pg_import_product_option('Ayak', 'Ahşap', 1);
pg_import_product_option('Cinsiyet', 'Kadın', 1, $open);
pg_import_product_option('Cinsiyet', 'Başka', 1, $open);
pg_import_product_option('Cinsiyet', 'Unisex', 1, $open);

$written = count(db_items('SELECT id FROM product_attribute_options'));
$chosen = array();

foreach (array(array('Length', '1.5'), array('Length', '1,50'), array('Length', '12'), array('Length', '12.0'), array('Safe', 'Yes'), array('Safe', 'TRUE'), array('Safe', 'no'), array('Safe', 'No')) as $pair) {
	$option_id = pg_import_product_option($pair[0], $pair[1], 1)['option_id'];
	$chosen[] = array($option_id, db_items('SELECT label, no_value, amount FROM product_attribute_options WHERE id = ' . $option_id)[0]);
}

echo json_encode(array(
	'chosen'   => $chosen,
	'meanings' => array_column(db_items("SELECT name, meaning FROM product_attributes WHERE id NOT IN (8, 9) ORDER BY name = 'Renk' DESC, id"), 'meaning', 'name'),
	'values'   => array_column(db_items("SELECT label, meaning_value FROM product_attribute_options WHERE label IN ('Kadın', 'Başka') ORDER BY id"), 'meaning_value', 'label'),
	'open'     => $open,
	'options'  => $written,
));
