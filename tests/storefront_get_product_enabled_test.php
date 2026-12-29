<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the public get_product action (pg_panel_get_product()): the
 * variant chooser asks it for one product by id, signed out. A product that
 * is switched off, or in the Recycle Bin (which switches it off), is not on
 * the site: every chooser lists enabled products only, so the action answers
 * "Product not found." for it instead of its texts, price, stock and photos.
 * With an offer the answer carries the strike-through price block beside the
 * amount, which stays as it was.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

// Runs pg_panel_get_product() for product 7 in a fresh PHP, the database
// answering $row for the product read and $discounts (product id => price
// in cents) for the offers, $shown the visitor's market prices (empty in no
// market). Returns the decoded answer plus the queries,
// array('error' => output) on a crash, or null when PHP cannot be started
// again.
function storefront_get_product_run($row, $discounts = array(), $shown = array())
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/panel/commerce.php');
	$start = strpos($source, 'function pg_panel_get_product(');
	pg_assert_true($start !== false, 'pg_panel_get_product not found');
	$next = strpos($source, "\nfunction ", $start + 10);
	$handler = substr($source, $start, ($next === false ? strlen($source) : $next) - $start);

	$file = @tempnam(sys_get_temp_dir(), 'pggetprod');

	if ($file === false) {
		return null;
	}

	$script = <<<'PHP'
set_error_handler(function ($severity, $message, $file, $line) {
	throw new ErrorException($message, 0, $severity, $file, $line);
});

define('PATH', '/');
$GLOBALS['queries'] = array();

function db_item($sql) { $GLOBALS['queries'][] = $sql; return $GLOBALS['row']; }
function db_q($sql, $params = array()) { $GLOBALS['queries'][] = $sql; return false; }
function lang($text) { return $text; }
function encode_url_path($path) { return $path; }
function pg_visitor_money($amount, $symbol) { return $symbol . $amount; }
function _pg_format_price_with_discount($original, $effective, $symbol) { return 'block:' . $original . ':' . $effective . ':' . $symbol; }
function get_discounted_product_prices() { return $GLOBALS['discounts']; }
function pg_product_oos_notice($product) { return ''; }
function pg_product_store_name($short_description, $name) { return trim((string) $short_description) !== '' ? $short_description : $name; }
function encode_json($value) { return json_encode($value); }
// Staff: no page is closed to them, so the pages are not asked for.
function pg_session_view_person() { return array('signed_in' => true, 'id' => 1, 'role' => 0, 'member' => false, 'guest' => false); }
function pg_product_preorder_ready() { return false; }
function pg_product_price_shown($id, $base, $offer = null) { return $GLOBALS['shown'] ?: array('list' => $base, 'price' => ($offer === null) ? $base : $offer, 'market' => false); }
function pg_shown_money($minor, $symbol) { return pg_visitor_money($minor / 100, $symbol); }
function pg_shown_price_block($list, $price, $symbol) { return _pg_format_price_with_discount($list, $price, $symbol); }
function pg_tax_note_html($ids) { return ''; }
function pg_unit_price_html($id, $minor) { return ''; }
function pg_unit_price_tokens($id, $minor) { return array('__unit_price' => '$' . $minor . ' / kg', '__content' => 'Content: 250 g'); }
function pg_config_text_ahead($names) {}
function pg_config_text($name) { return ''; }
function pg_preorder_select_sql($table, $ready) { return ', 0 AS preorder, NULL AS preorder_date'; }
function pg_preorder_today() { return '2026-12-04'; }
function pg_preorder_variant_fields($product, $today) { return array('preorder' => '0', 'preorder_date' => '', 'preorder_label' => ''); }

register_shutdown_function(function () {
	echo "\n" . json_encode($GLOBALS['queries']);
});

// The weight, as a kilogram site's page prints it.
function pg_schema_has($table, $column) { return true; }
function db_value($sql) { return '1'; }
function pg_number_separators() { return array('decimal' => '.', 'thousands' => ','); }
require_once(PG_FUNCTIONS_DIR . '/includes/fn/measure_units.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_entity_fields.php');

// The pictures: red.jpg is in the File Manager, the gallery is empty.
function db_items($sql) { $GLOBALS['queries'][] = $sql; return array(); }
function db_values($sql) { $GLOBALS['queries'][] = $sql; return array('0'); }
function db_page_items($sql) { return db_items($sql); }
function pg_page_read($text, $read) { return call_user_func($read); }
function e($text) { return addslashes((string) $text); }
function pg_recycle_bin_folder_ids() { return array(); }
function pg_product_more_images($ids) { return array(); }
require_once(PG_FUNCTIONS_DIR . '/includes/fn/shop_pictures.php');

// The pictures' addresses, as the site makes them.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/asset_version.php');

eval($handler);

pg_panel_get_product(array('product' => array('id' => '7')), 'get_product');
PHP;

	file_put_contents($file, '<?php' . "\n"
		. 'define(\'PG_FUNCTIONS_DIR\', ' . var_export(PG_FUNCTIONS_DIR, true) . ");\n"
		. "define('FILE_DIRECTORY_PATH', PG_FUNCTIONS_DIR . '/data/files');\n"
		. '$GLOBALS[\'row\'] = ' . var_export($row, true) . ";\n"
		. '$GLOBALS[\'discounts\'] = ' . var_export($discounts, true) . ";\n"
		. '$GLOBALS[\'shown\'] = ' . var_export($shown, true) . ";\n"
		. '$handler = ' . var_export($handler, true) . ";\n"
		. $script . "\n");

	$lines = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d error_reporting=-1 ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	@unlink($file);

	$answer = (count($lines) >= 2) ? json_decode($lines[count($lines) - 2], true) : null;
	$queries = (count($lines) >= 1) ? json_decode($lines[count($lines) - 1], true) : null;

	if (($code !== 0) || !is_array($answer) || !is_array($queries)) {
		return array('error' => implode("\n", $lines));
	}

	return array('answer' => $answer, 'queries' => $queries);
}

function storefront_get_product_row($enabled)
{
	return array(
		'id' => '7', 'name' => 'TSHIRT-RED-XL', 'address_name' => 'tshirt-red-xl',
		'short_description' => 'Red XL', 'full_description' => 'Unreleased colour',
		'details' => '', 'code' => '', 'image_name' => 'red.jpg', 'inventory' => '1',
		'inventory_quantity' => '5', 'backorder' => '0', 'out_of_stock_message' => '',
		'price' => '12990', 'mpn' => '', 'gtin' => '', 'brand' => '', 'weight' => '2.7558',
		'length' => '11.8110', 'width' => '0.0000', 'height' => '3.9370',
		'shippable' => '1', 'taxable' => '1', 'reward_points' => '0', 'seo_score' => '0',
		'custom_field_1' => '', 'custom_field_2' => '', 'custom_field_3' => '',
		'custom_field_4' => '', 'timestamp' => '0', 'enabled' => $enabled);
}

// A switched-off variant (or one in the Recycle Bin) answers "not found"
// without its fields.
function test_storefront_get_product_refuses_disabled_product()
{
	$run = storefront_get_product_run(storefront_get_product_row('0'));

	if ($run === null) {
		return;
	}

	pg_assert_false(isset($run['error']), isset($run['error']) ? $run['error'] : '');
	pg_assert_same('error', $run['answer']['status']);
	pg_assert_same('Product not found.', $run['answer']['message']);
	pg_assert_false(isset($run['answer']['product']), 'a disabled product was answered');
}

// An enabled product is answered, and the switch itself is not handed out.
function test_storefront_get_product_answers_enabled_product()
{
	$run = storefront_get_product_run(storefront_get_product_row('1'));

	if ($run === null) {
		return;
	}

	pg_assert_false(isset($run['error']), isset($run['error']) ? $run['error'] : '');
	pg_assert_same('success', $run['answer']['status']);
	pg_assert_same('$12990 / kg', $run['answer']['product']['unit_price'], 'the price per unit follows the variant');
	pg_assert_same('Content: 250 g', $run['answer']['product']['content']);
	pg_assert_same('TSHIRT-RED-XL', $run['answer']['product']['name']);
	pg_assert_same(12990, $run['answer']['product']['price_cents']);
	pg_assert_same('1.25', $run['answer']['product']['weight'], 'the site\'s unit, never the stored pounds');
	pg_assert_same('1.25 kg', $run['answer']['product']['weight_with_unit']);
	pg_assert_same('30', $run['answer']['product']['length'], 'the sizes too: the page writes them over the variant shown before');
	pg_assert_same('30 cm', $run['answer']['product']['length_with_unit']);
	pg_assert_same('10', $run['answer']['product']['height']);
	pg_assert_same('10 cm', $run['answer']['product']['height_with_unit']);
	pg_assert_same('', $run['answer']['product']['width'], 'a size not set clears the one shown before');
	pg_assert_same('', $run['answer']['product']['width_with_unit']);
	pg_assert_same(1, preg_match('/\blength,\s+width,\s+height,/', $run['queries'][0]), 'the three are read');
	pg_assert_false(array_key_exists('enabled', $run['answer']['product']), 'the enabled column is in the answer');
	pg_assert_contains('enabled', $run['queries'][0]);
}

// With an offer the answer carries the strike-through block the product's
// page draws (price_block_html), for the variant chooser; price_formatted
// stays the amount for the layouts that read it.
function test_storefront_get_product_sends_the_price_block()
{
	$run = storefront_get_product_run(storefront_get_product_row('1'), array(7 => 9990));

	if ($run === null) {
		return;
	}

	pg_assert_false(isset($run['error']), isset($run['error']) ? $run['error'] : '');
	pg_assert_same('block:12990:9990:$', $run['answer']['product']['price_block_html'], 'the block of the offer');
	pg_assert_same('$99.9', $run['answer']['product']['price_formatted'], 'the amount, as before');
	pg_assert_same('1', $run['answer']['product']['has_discount']);
}

// In a market the texts name the market's prices; the figures stay the base
// ones.
function test_storefront_get_product_names_the_market_price()
{
	$run = storefront_get_product_run(storefront_get_product_row('1'), array(7 => 10392), array('list' => 12000, 'price' => 9000, 'market' => true));

	if ($run === null) {
		return;
	}

	pg_assert_false(isset($run['error']), isset($run['error']) ? $run['error'] : '');
	$product = $run['answer']['product'];
	pg_assert_same('$90', $product['price_formatted']);
	pg_assert_same('$120', $product['original_price_formatted']);
	pg_assert_same('$30', $product['discount_amount_formatted']);
	pg_assert_same('25', $product['discount_percent']);
	pg_assert_same('block:12000:9000:$', $product['price_block_html']);
	pg_assert_same(10392, $product['price_cents'], 'the figure is the base one');
}

// A product saved with only its Product ID / SKU gives its pictures that
// name as their alternative text.
function test_storefront_get_product_names_a_picture_by_the_sku()
{
	$run = storefront_get_product_run(array('short_description' => '') + storefront_get_product_row('1'));

	if ($run === null) {
		return;
	}

	pg_assert_false(isset($run['error']), isset($run['error']) ? $run['error'] : '');
	pg_assert_contains('"alt":"TSHIRT-RED-XL"', json_encode($run['answer']));
}
