<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What leaves the shop of a gasket (product 7) that has the plain attribute
 * Color and the marked attribute Fits with three options, out of a small shop
 * in SQLite: the feed's values, the pack and pick sheets' texts, the facts an
 * assistant writes from and a marketplace listing's attributes, as JSON; and
 * what the API and a change of the Workspace make of lists of options sent to
 * them. A process of its own, because the test runner has the real db_items().
 * Usage: php product_several_goes_out_run.php <json: marked (attribute ids),
 *        definitions (a marketplace category's), chosen (the article's
 *        answers), sent (lists of [attribute id, option id], name => list),
 *        mark_gone (the marks go between the check and the write)>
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

if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
	echo json_encode(array('skipped' => true));
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_paging.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_attributes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_attribute_several.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_several_options.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/variant_set_members.php');

$pg_shop = new PDO('sqlite::memory:');
$pg_shop->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pg_shop->exec('CREATE TABLE products (id INTEGER PRIMARY KEY, name TEXT)');
$pg_shop->exec('CREATE TABLE product_groups (id INTEGER PRIMARY KEY, name TEXT, display_type TEXT)');
$pg_shop->exec('CREATE TABLE product_attributes (id INTEGER PRIMARY KEY, name TEXT, label TEXT, several INT, kind TEXT DEFAULT \'text\', role TEXT DEFAULT \'choice\', meaning TEXT DEFAULT \'\', unit TEXT DEFAULT \'\', view_list TEXT DEFAULT \'switch\', view_product INT DEFAULT 1)');
$pg_shop->exec('CREATE TABLE product_attribute_options (id INTEGER PRIMARY KEY, product_attribute_id INT, label TEXT, no_value INT, sort_order INT, amount TEXT DEFAULT 0, meaning_value TEXT DEFAULT \'\')');
$pg_shop->exec('CREATE TABLE products_groups_xref (product INT, product_group INT, sort_order INT)');
$pg_shop->exec('CREATE TABLE products_attributes_xref (product_id INT, attribute_id INT, option_id INT, sort_order INT, image_name TEXT DEFAULT \'\')');
$pg_shop->exec("INSERT INTO products VALUES (7, 'GASKET'), (8, 'PLAIN')");
$pg_shop->exec("INSERT INTO product_attributes (id, name, label, several) VALUES (1, 'color-code', 'Color:', 0), (9, 'Fits', '', 0)");
$pg_shop->exec("INSERT INTO product_attribute_options (id, product_attribute_id, label, no_value, sort_order) VALUES (10, 1, 'Red', 0, 1), (91, 9, 'A', 0, 1), (92, 9, 'B', 0, 2), (93, 9, 'C', 0, 3), (94, 9, 'None', 1, 4)");
// Written by another hand: neither in the attribute's order nor after the color.
$pg_shop->exec('INSERT INTO products_attributes_xref (product_id, attribute_id, option_id, sort_order) VALUES (7, 9, 93, 1), (7, 9, 91, 2), (7, 1, 10, 3), (7, 9, 92, 4), (7, 9, 94, 5), (8, 1, 10, 1)');

function pg_schema_has() { return true; }
function pg_catalog_bin_ready() { return false; }
function pg_tr_active() { return false; }
function pg_tr_source_language() { return 'en'; }
function pg_tr_data_text($text) { return $text; }
function mp_match_text_pick($texts, $wanted) { $at = array_search(mb_strtolower(trim((string) $wanted)), array_map('mb_strtolower', array_values($texts)), true); return ($at === false) ? null : $at; }
function e($value) { return str_replace("'", "''", (string) $value); }
function db_items($sql) { global $pg_shop; return $pg_shop->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db($sql) { global $pg_shop, $pg_steps; $pg_steps[] = strtok($sql, ' '); return $pg_shop->exec($sql); }
function db_values($sql) { return array_map('current', db_items($sql)); }

function api_rows($sql) { return db_items($sql); }
function api_fail_validation($message, $field) { throw new UnexpectedValueException($field . ': ' . $message); }
function ws_pr_load() {}

function db_value($sql)
{
	global $pg_steps;

	if (preg_match('/GET_LOCK|RELEASE_LOCK/', $sql, $found)) {
		$pg_steps[] = $found[0];

		return 1;
	}

	$rows = db_values($sql);

	return $rows ? $rows[0] : '';
}

function lang($text)
{
	if (!is_array($text)) {
		return $text;
	}

	foreach (array_values((array) $text['vars']) as $index => $value) {
		$text['string'] = str_replace('{var:' . ($index + 1) . '}', (string) $value, $text['string']);
	}

	return $text['string'];
}

// The readers asked, without the files' other needs.
foreach (array('fn/pack' => array('pg_pack_product_facts'), 'fn/ai_write' => array('pg_ai_write_facts'),
	'api/resources/products' => array('api_products_create_attributes', 'api_products_bundle_whole'),
	'workspace/product_reach' => array('ws_pr_field_names', 'ws_pr_options_value', 'ws_pr_check', 'ws_pr_show'),
	'api/outbound/listings' => array('mp_listing_attributes', 'mp_listing_attributes_of', 'mp_listing_variant_value', 'mp_listing_meant_option', 'mp_listing_value')) as $file => $names) {
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/' . $file . '.php'));

	foreach ($names as $name) {
		if (!preg_match('/^function ' . $name . '\\(.*?^}/ms', $source, $found)) {
			echo $name . ' is not in ' . $file . '.php';
			exit;
		}

		eval($found[0]);
	}
}

$input = json_decode((string) $argv[1], true);

if ($input['marked']) {
	$pg_shop->exec('UPDATE product_attributes SET several = 1 WHERE id IN (' . implode(',', array_map('intval', $input['marked'])) . ')');
}

$rows = pg_product_several_rows(array(7, 8));
$pack = pg_pack_product_facts(array(7, 8));
$facts = pg_ai_write_facts('product', 7);

$sent = array();

foreach ($input['sent'] as $name => $list) {
	$list = array_map(function ($pair) {
		return array('attribute_id' => $pair[0], 'option_id' => $pair[1]);
	}, $list);

	try {
		$api = api_products_create_attributes(array('attributes' => $list));
	} catch (UnexpectedValueException $refused) {
		$api = $refused->getMessage();
	}

	$value = ws_pr_options_value($list, 20);
	$sent[$name] = array(
		'api'       => is_array($api) ? array_map('array_values', $api) : $api,
		'workspace' => ($value === null) ? null : array_map('array_values', $value),
		'refused'   => ws_pr_check(array('id' => 1), 'update', array('id' => 3), array('options' => $list)),
		'shown'     => ws_pr_show(array('options'), $list),
	);
}

// The list as it was read, written back.
$read = db_items('SELECT attribute_id, option_id FROM products_attributes_xref WHERE product_id = 7 AND option_id != 94 ORDER BY sort_order');

if (!empty($input['mark_gone'])) {
	$pg_shop->exec('UPDATE product_attributes SET several = 0');
}

$pg_steps = array();
pg_product_options_locked($read, function ($held) {
	pg_product_options_write(7, $held);
});

echo json_encode(array(
	'sent'    => $sent,
	'steps'   => implode(' ', $pg_steps),
	'written' => array_map('current', db_items('SELECT option_id FROM products_attributes_xref WHERE product_id = 7 ORDER BY sort_order')),
	'feed'    => array_map('pg_product_option_values', $rows),
	'pack'    => array(7 => $pack[7]['options'], 8 => $pack[8]['options']),
	'facts'   => $facts['attributes'],
	'listing' => mp_listing_attributes($input['definitions'], $input['chosen'], 7),
));
