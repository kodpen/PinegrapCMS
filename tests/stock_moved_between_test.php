<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * One save that moves units between a product's stock locations (Goods in
 * Stock of a return put right, two boxes of Edit Product, two stock columns
 * of an import): its total does not rise, yet the orders that wait at the
 * location that got them take them, and what counts by location is told.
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

function _stock_moved_between_out()
{
	static $out = null;

	if ($out === null) {
		$text = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/stock_moved_between_run.php') . ' 2>&1');
		$out = json_decode($text, true);

		if (!is_array($out)) {
			throw new Exception('The helper failed: ' . $text);
		}
	}

	return $out;
}

function test_stock_moved_between_a_return_put_right()
{
	$out = _stock_moved_between_out();

	pg_assert_same(array('rows' => array(3, 0, 0, 0), 'waits' => 0, 'told' => array('moved')), $out['to another location'], 'the same total: the bundles and marketplaces are told');
	pg_assert_same(array('rows' => array(0, 0, 0, 0), 'waits' => 0, 'told' => array('1 to 0')), $out['to where an order waits'], 'the order that waits there takes it, and the new total is announced');
	pg_assert_same(array('rows' => array(0, 0, 0, 2), 'waits' => 1, 'told' => array('3 to 0')), $out['fewer fit, one where an order waits'], 'a lower total keeps nobody waiting beside a unit');
	pg_assert_same(array('rows' => array(2, 0, 0, 2), 'waits' => 1, 'told' => array()), $out['only the closed location'], 'units not for sale are nobody\'s news');
	pg_assert_same(array('rows' => array(1, 0, 0, 0), 'waits' => 1, 'told' => array('2 to 1')), $out['taken out'], 'units that leave give nobody any');
}

function test_stock_moved_between_two_boxes_of_one_save()
{
	$out = _stock_moved_between_out();

	pg_assert_same(array(5, true), array($out['two boxes']['total'], $out['two boxes']['raised'] ?? null), 'the total stands, a location got units');
	pg_assert_same(false, $out['one box down']['raised'] ?? null);
	pg_assert_same(false, $out['the closed one up']['raised'] ?? null, 'a closed location sells nothing');
	pg_assert_same(array('0' => 5, 'rows' => array(2, 3, 0, 0), 'waits' => 0, 'told' => array('moved')), $out['saved'] ?? null);
	pg_assert_same(array('0' => 3, 'rows' => array(2, 1, 0, 0), 'waits' => 0, 'told' => array()), $out['saved, an order waits'] ?? null, 'the save announces the new total itself');

	$save = pg_test_read_source(PG_FUNCTIONS_DIR . '/product_builder.php');
	pg_assert_contains("pg_stock_moved_between(\$product_id, \$stock_applied['total_before'])", $save, 'Edit Product asks it');
}

function test_stock_moved_between_columns_of_an_import()
{
	$out = _stock_moved_between_out();

	pg_assert_same(0, $out['import, a location got units'], 'the order that waits there is served');
	pg_assert_same(2, $out['import, none did'], 'a row that brought nothing gives nothing');
	pg_assert_same(2, $out['import, a mark from before'], 'an import begun before the update goes on as it did');

	$import = pg_test_read_source(PG_FUNCTIONS_DIR . '/import_products.php');
	pg_assert_contains('$row_raised = pg_stock_import_write($product_id, $row_stock, $row_quantity);', $import);
	pg_assert_contains(', $row_changed, $row_raised);', $import, 'and the row\'s commit hears of it');
}
