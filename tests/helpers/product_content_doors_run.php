<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A product's content through the products file, the Site API, the storefront
 * cart and the assistant's change card, each with its own code and stand-ins
 * for the database, in a PHP of its own. Prints one JSON object for
 * tests/product_content_doors_test.php.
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
define('PG_TEST_RUNNER', true);
define('PG_API_PANEL', true);
define('PG_API_ENTRY', true);
define('DB_CONNECTED', true);
define('BASE_CURRENCY_CODE', 'USD');
define('ECOMMERCE_TAX', false);
define('PATH', '/');
define('SOFTWARE_DIRECTORY', 'pinegrap');

foreach (array(1, 2, 3, 4) as $number) {
	define('ECOMMERCE_CUSTOM_PRODUCT_FIELD_' . $number . '_LABEL', '');
}

$upgraded = true;

function pg_schema_has($table, $column = null)
{
	global $upgraded;

	return $upgraded || (strpos((string) $column, 'content_') !== 0);
}

function db_items($sql) { return array(); }
function db_item($sql) { return null; }
function db_value($sql) { return ''; }
function db_values($sql) { return array(); }
function db($sql) { return true; }
function e($text) { return addslashes((string) $text); }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function lang($text)
{
	if (!is_array($text)) {
		return $text;
	}

	foreach (array_values((array) ($text['vars'] ?? array())) as $i => $value) {
		$text['string'] = str_replace('{var:' . ($i + 1) . '}', $value, $text['string']);
	}

	return str_replace('{suffix:1}', $text['suffix'] ?? '', $text['string']);
}

foreach (array('language', 'widget_load', 'tax_inside', 'ecommerce', 'order_currency', 'currency_rates', 'markets', 'compare_at_price', 'price_history', 'product_customs', 'measure_units', 'tax_note', 'preorder', 'editor', 'stock_locations', 'product_bins', 'bundles', 'unit_price') as $module) {
	if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php')) {
		require_once PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php';
	}
}

require_once __DIR__ . '/file_alone.php';
pg_test_file_alone(PG_FUNCTIONS_DIR . '/import_products_f.php');
pg_test_file_alone(PG_FUNCTIONS_DIR . '/export_products_f.php');

$told = function ($columns) {
	return ($columns === null) ? 'left' : (($columns === false) ? 'refused' : (($columns['content_amount'] === null) ? 'off' : $columns['content_amount'] . ' ' . $columns['content_unit']));
};
$both = array('name', 'content_amount', 'content_unit');
$stored = array('content_amount' => '250.0000', 'content_unit' => 'g');
$out = array();

foreach (array(
	'no such column'                => array(array('name'), array('JAR'), $stored),
	'both cells empty'              => array($both, array('JAR', '', ' '), $stored),
	'both cells'                    => array($both, array('JAR', '750', 'ml'), $stored),
	'a comma'                       => array($both, array('JAR', '0,75', 'l'), $stored),
	'one cell with its unit'        => array(array('name', 'content_amount'), array('JAR', '750 ml'), $stored),
	'an amount alone'               => array(array('name', 'content_amount'), array('JAR', '300'), $stored),
	'a unit alone'                  => array(array('content_unit', 'name'), array('KG', 'JAR'), $stored),
	'an amount with another unit'   => array($both, array('JAR', '1', 'lt'), $stored),
	'zero'                          => array($both, array('JAR', '0', ''), $stored),
	'zero with a unit'              => array($both, array('JAR', '0', 'g'), $stored),
	'zero with places'              => array($both, array('JAR', '0,0000', ''), $stored),
	'a unit that is none'           => array($both, array('JAR', '5', 'lb'), $stored),
	'an amount that is none'        => array($both, array('JAR', 'some', 'g'), $stored),
	'an amount and unit that clash' => array($both, array('JAR', '750 ml', 'l'), $stored),
	'new: an amount alone'          => array($both, array('JAR', '5', ''), array()),
	'new: a unit alone'             => array($both, array('JAR', '', 'g'), array()),
	'new: both cells'               => array($both, array('JAR', '6', 'adet'), array()),
	'new: empty'                    => array($both, array('JAR', '', ''), array()),
	'new: zero'                     => array($both, array('JAR', '0', ''), array()),
) as $case => $given) {
	$out['import'][$case] = $told(pg_products_import_content($given[1], $given[0], $given[2]));
}

$columns = pg_products_export_columns();
$headings = array_column($columns, 'heading');
$cells = function ($product) use ($columns) {
	return array_map(function ($column) use ($product) {
		return pg_products_export_value($product, $column);
	}, array_slice($columns, -2));
};
$products = array(
	'jar'    => $stored,
	'bottle' => array('content_amount' => '0.7500', 'content_unit' => 'l'),
	'none'   => array('content_amount' => null, 'content_unit' => ''),
);
$out['export'] = array_map($cells, $products);
$out['export']['headings'] = $headings;
$out['export']['read as'] = array_map('pg_products_import_fixed_column', array('content_amount', 'content_unit'));
$out['export']['imported again'] = array_values(array_map(function ($product) use ($cells, $told) {
	return $told(pg_products_import_content($cells($product), array('content_amount', 'content_unit'), $product));
}, $products));
$upgraded = false;
$out['export']['headings before the upgrade'] = array_column(pg_products_export_columns(), 'heading');
$upgraded = true;

require_once PG_FUNCTIONS_DIR . '/includes/api/response.php';
require_once PG_FUNCTIONS_DIR . '/includes/api/seo.php';
require_once PG_FUNCTIONS_DIR . '/includes/api/product_measures.php';
require_once PG_FUNCTIONS_DIR . '/includes/api/product_fields.php';
pg_test_file_alone(PG_FUNCTIONS_DIR . '/includes/api/resources/products.php');

$none = array('content_amount' => null, 'content_unit' => '');
$read = function ($params, $stored) {
	$read = api_products_content_read($params, $stored);

	return isset($read['refused']) ? array($read['refused']['field'], $read['refused']['status']) : $read;
};

foreach (array(
	'nothing sent'                    => array(array('price' => 5), $stored),
	'both'                            => array(array('content_amount' => 250.0, 'content_unit' => 'g'), $none),
	'a decimal'                       => array(array('content_amount' => 0.75, 'content_unit' => 'l'), $none),
	'the amount alone'                => array(array('content_amount' => 300.0), $stored),
	'the unit alone'                  => array(array('content_unit' => 'kg'), $stored),
	'both null'                       => array(array('content_amount' => null, 'content_unit' => null), $stored),
	'the amount null'                 => array(array('content_amount' => null), $stored),
	'the unit null'                   => array(array('content_unit' => null), $stored),
	'the unit empty'                  => array(array('content_unit' => ''), $stored),
	'null with a unit'                => array(array('content_amount' => null, 'content_unit' => 'g'), $stored),
	'an amount with null'             => array(array('content_amount' => 5.0, 'content_unit' => null), $stored),
	'an amount on a product without one' => array(array('content_amount' => 5.0), $none),
	'a unit on a product without one' => array(array('content_unit' => 'g'), $none),
	'zero'                            => array(array('content_amount' => 0.0, 'content_unit' => 'g'), $stored),
	'five places'                     => array(array('content_amount' => 0.12345, 'content_unit' => 'g'), $stored),
	'too large'                       => array(array('content_amount' => 100000000.0, 'content_unit' => 'g'), $stored),
	'a spelling'                      => array(array('content_amount' => 5.0, 'content_unit' => 'gr'), $stored),
) as $case => $given) {
	$out['api'][$case] = $read($given[0], $given[1]);
}

$upgraded = false;
$out['api']['before the upgrade'] = $read(array('content_amount' => 5.0, 'content_unit' => 'g'), array());
$out['api']['before the upgrade, not sent'] = $read(array('price' => 5), array());
$upgraded = true;

// Every other column the select names, empty: those its readers take by name.
preg_match_all('/\$row\[\'(\w+)\'\]/', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/products.php') . file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/product_fields.php') . file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/seo.php'), $named);
$empty = array_diff_key(array_fill_keys($named[1], ''), array('bundle' => 0));

foreach (array(
	'jar'             => $stored,
	'bottle'          => array('content_amount' => '0.7500', 'content_unit' => 'l'),
	'none'            => $none,
	'the base itself' => array('content_amount' => '1.0000', 'content_unit' => 'kg'),
	'gift card'       => $stored + array('gift_card' => 1),
	'donation'        => $stored + array('selection_type' => 'donation'),
	'no price'        => $stored + array('price' => 0),
) as $case => $row) {
	$answer = api_product_present($row + array('id' => 7, 'price' => 8990, 'gift_card' => 0, 'selection_type' => 'quantity', 'tax_rate' => null) + $empty);
	$out['present'][$case] = array($answer['content_amount'], $answer['content_unit'], $answer['unit_price']);
}

$out['present']['schema'] = array_values(array_intersect_key(api_product_schema(), array('content_amount' => 1, 'content_unit' => 1, 'unit_price' => 1)));

pg_test_file_alone(PG_FUNCTIONS_DIR . '/includes/api/resources/storefront_cart.php');

$line = function ($price, $contents, $step = 1) {
	return api_storefront_cart_line_present(array('id' => '4', 'product_id' => '70', 'product_name' => 'JAR', 'name' => 'Jar', 'quantity' => '3', 'price' => (string) $price,
		'added_by_offer' => '0', 'saved_for_later' => '0', 'ship_to_id' => '0'), '0', $contents, $step)['unit_price_per_base'];
};
$jar = array(70 => $stored + array('gift_card' => '0', 'selection_type' => 'quantity'));

$out['cart'] = array(
	'jar'                         => $line(8990, $jar),
	'schema'                      => api_storefront_cart_schema()['lines'][0]['unit_price_per_base'],
	'at an offer price'           => $line(7192, $jar),
	'a currency without cents'    => $line(8990, $jar, 100),
	'none'                        => $line(8990, array()),
	'free with an offer'          => $line(0, $jar),
	'a product that is gone'      => $line(8990, array(71 => $jar[70])),
);

require_once PG_FUNCTIONS_DIR . '/includes/workspace/changes.php';

require_once PG_FUNCTIONS_DIR . '/includes/workspace/product_reach.php';
require_once PG_FUNCTIONS_DIR . '/includes/workspace/product_reach_fields.php';
require_once __DIR__ . '/source_reader.php';

$field = pg_test_ws_change_types()['product']['fields']['content'];
$value = function ($given) use ($field) { return ws_change_value($field, $given); };
$check = function ($given) { return ws_pf_refusal(ws_pf_content_read(array('content' => $given)), array('content' => array('content', 24, 'Content'))); };

$out['assistant'] = array(
	'field'              => array($field[0], $field[1], $field[3]),
	'record'             => ws_pf_record($stored + array('id' => 7))['content'],
	'record without one' => ws_pf_record($none + array('id' => 7))['content'],
	'values'             => array_map($value, array('0,75 LT', '0.7500 l', '6 adet', '', ' ')),
	'shown'              => array_map(function ($given) { return ws_pf_show('product', 'content', $given); }, array('250 g', '0.75 l', '6 piece', '')),
	'set'                => pg_product_content_set_sql(ws_pf_content_read(array('content' => '0.75 l'))),
	'taken off'          => pg_product_content_set_sql(ws_pf_content_read(array('content' => ''))),
	'refused'            => $check('a handful'),
	'not refused'        => $check('5 kg'),
);

echo json_encode($out, JSON_PRESERVE_ZERO_FRACTION | JSON_UNESCAPED_UNICODE);
