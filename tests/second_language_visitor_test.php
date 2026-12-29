<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a visitor of a page in another language reads and where a
 * page sends them: a name from the database joined into one of the
 * software's sentences is the translated one (pg_tr_data_text()), as the
 * page's last pass finds only a text that stands alone.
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
require_once(__DIR__ . '/helpers/php_run.php');

foreach (array('product_form_pieces', 'bundle_piece_limit', 'customer_quantity_limit', 'cart_product_changes') as $module) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php');
}

/**
 * What named functions answer where every text of the database has a
 * translation: "Mug" is read as "de:Mug", a second pass leaves it.
 *
 * @param string[] $functions the product's functions to run as they are
 * @param string   $script    sets $out
 * @return array
 */
function second_language_visitor_run(array $functions, $script)
{
	$code = 'function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES, "UTF-8"); }
function lang($text) { return is_array($text) ? preg_replace_callback("/\\{var:(\\d+)\\}/", function ($m) use ($text) { $vars = (array) $text["vars"]; return $vars[$m[1] - 1]; }, $text["string"]) : $text; }
function pg_tr_data_text($text) { return (((string) $text === "") || (strpos($text, "de:") === 0)) ? $text : "de:" . $text; }
function pg_format_number($number) { return (string) $number; }
';

	foreach (array_merge(array('pg_product_store_name', 'pg_product_pair_name'), $functions) as $function) {
		$code .= pg_test_function_source($function) . "\n";
	}

	return pg_test_php_run($code . '$out = array();' . "\n" . $script . "\n" . 'echo json_encode($out);');
}

/**
 * The lines of a product file that hold a text.
 *
 * @param string $file   under pinegrap/
 * @param string $needle
 * @return string[]
 */
function second_language_visitor_lines($file, $needle)
{
	return array_values(array_filter(pg_test_read_source_lines(PG_FUNCTIONS_DIR . '/' . $file), function ($line) use ($needle) {
		return strpos($line, $needle) !== false;
	}));
}

function test_second_language_visitor_a_refusal_names_the_product_in_the_language()
{
	foreach (array('add_to_cart.php', 'cart_action.php', 'catalog_detail.php', 'express_order.php', 'order_form.php', 'shopping_cart.php', 'includes/fn/pasted_order_site.php') as $file) {
		$lines = second_language_visitor_lines($file, "'Sorry, {var:1} is not currently available.'");
		pg_assert_true(count($lines) > 0, $file . ' refuses a product');

		foreach ($lines as $line) {
			pg_assert_contains('pg_tr_data_text(', $line, $file);
		}
	}

	$run = second_language_visitor_run(array('pg_product_form_line_quantity_error', 'pg_bundle_piece_error', 'pg_customer_quantity_left'), '
function pg_product_form_pieces() { return "9"; }
function pg_bundle_piece_most() { return 2; }
$out["pieces"] = pg_product_form_line_quantity_error(array("name" => "MUG-1", "short_description" => "Mug"));
$out["set"] = pg_bundle_piece_error(array("name" => "SET-1", "short_description" => ""), array("name" => "MUG-1", "short_description" => "Mug"));
$out["customer"] = pg_customer_quantity_left(array("maximum_quantity" => 3, "maximum_quantity_scope" => 1, "name" => "Mug"), 0, false)["sentence"];');

	pg_assert_same('de:Mug:', substr($run['pieces'] ?? json_encode($run), 0, 7));
	pg_assert_contains('de:SET-1: each piece of de:Mug in it', $run['set']);
	pg_assert_contains('At most 3 of de:Mug for one customer', $run['customer']);
}
