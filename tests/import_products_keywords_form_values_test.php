<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Import Products with Update Existing Products on: a product the file puts
 * back on sale gets its tag cloud keywords back, and a submit form column
 * writes only its own value.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/import_products_f.php');

function _import_products_form_values_run()
{
	static $result = null;

	if ($result === null) {
		$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/import_products_form_values_run.php') . ' 2>&1');
		$parts = explode('@@RESULT@@', $output);
		$result = (count($parts) === 2) ? json_decode($parts[1], true) : null;

		if (!is_array($result) || (trim($parts[0]) !== '')) {
			throw new Exception('The helper failed: ' . $output);
		}
	}

	return $result;
}

// The clouds follow the stored row: a keywords cell and an enabled cell of one
// row both count, and a file sent again unchanged asks nothing.
function test_products_import_clouds_follow_after_the_row()
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/import_products.php'));
	$update = strpos($source, "UPDATE products \n");
	$follow = strpos($source, "if (\$row_changed && (\$enabled_column_exists || \$keywords_column_exists)) {\n                        pg_tag_cloud_follow_products(\$product_id);");

	pg_assert_true(($update !== false) && ($follow !== false) && ($follow > $update), 'after the update');
	pg_assert_true(strpos($source, 'tag_cloud_keywords') === false, 'the rows are written by the shared function alone');
}

// One submit form column removed every other value of the product.
function test_products_import_submit_form_column_writes_its_own_value()
{
	$run = _import_products_form_values_run();
	$stored = array('create 1 subject', 'create 3 company', 'update 1 subject', 'update 2 notes');

	pg_assert_same(array('create 1 New', 'create 3 company', 'update 1 subject', 'update 2 notes'), $run['one column'], 'the others stay');
	pg_assert_same(array('create 1 subject', 'create 3 company', 'update 1 subject', 'update 2 New note'), $run['empty cell'], 'an empty cell keeps its value');
	pg_assert_same(array('create 1 0', 'create 3 company', 'update 1 subject', 'update 2 notes'), $run['zero'], '0 is a value');
	pg_assert_same(array("create 1 Tea 'n' cake", 'create 3 company', 'update 1 subject', 'update 2 notes'), $run['quote'], 'a quote is stored as typed');

	foreach (array('short row', 'no column', 'unknown field', 'no form') as $case) {
		pg_assert_same($stored, $run[$case], $case . ': nothing is written');
	}
}

// Order completion does not ask which form a value's field is on.
function test_products_import_another_custom_form_drops_the_old_values()
{
	pg_assert_same(array('create 4 New'), _import_products_form_values_run()['another form'], 'only the new form\'s value');
}

function test_products_import_submit_form_write_is_the_only_writer()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/import_products.php');

	pg_assert_same(2, substr_count($source, 'pg_products_import_submit_form_write($product_id, $submit_form_fields, $row);'), 'an updated and a new product');
	pg_assert_same(0, substr_count($source, 'product_submit_form_fields'), 'no query of its own');
}
