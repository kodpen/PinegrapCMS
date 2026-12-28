<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for includes/fn/accounting_one_piece.php: the names of a product's
 * second item at QuickBooks and at Xero, which line is on it and what a
 * returned line was sold as; and that only the two drivers load the file.
 * The documents each service is sent: tests/quickbooks_one_piece_item_test.php
 * and tests/xero_one_piece_item_test.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/accounting_one_piece.php');

function test_accounting_one_piece_names()
{
	pg_assert_same(array('SKU-1 (pg-9-sum)', 'SKU-1 (pg-9-sum-2)'), pg_accounting_one_piece_names('SKU-1', 9, 100), 'in the order they are tried');

	foreach (array(30, 100) as $limit) {
		$names = pg_accounting_one_piece_names(str_repeat('ş', 200), 4294967295, $limit);
		pg_assert_same(array($limit, $limit), array_map('mb_strlen', $names), 'each as long as the service takes');
		pg_assert_contains(' (pg-4294967295-sum)', $names[0], 'the product\'s id is never cut');
		pg_assert_contains(' (pg-4294967295-sum-2)', $names[1]);
	}

	pg_assert_same(str_repeat('a', 18) . ' (pg-9-sum)', pg_accounting_one_piece_names(str_repeat('a', 18) . ' bcd', 9, 30)[0], 'no space left where it is cut');
}

function test_accounting_one_piece_line()
{
	$asked = array();
	$split = function (array $line, $sold) use (&$asked) {
		$asked[] = $sold;

		return array('one_piece' => $line['quantity'] > 1);
	};

	pg_assert_true(pg_accounting_one_piece_line(array('product_id' => 9, 'quantity' => 3), $split));
	pg_assert_false(pg_accounting_one_piece_line(array('product_id' => 9, 'quantity' => 1), $split));
	pg_assert_true(pg_accounting_one_piece_line(array('product_id' => 9, 'quantity' => 1, 'sale_line' => array('quantity' => 3)), $split), 'on the item it was sold on');
	pg_assert_false(pg_accounting_one_piece_line(array('product_id' => 9, 'quantity' => 3, 'sale_line' => array('quantity' => 1)), $split));
	pg_assert_true(pg_accounting_one_piece_line(array('product_id' => 9, 'quantity' => 3, 'sale_line' => null), $split), 'no sold line known: by its own quantity');
	pg_assert_same(array(false, false, true, true, false), $asked, 'the split is told which one is the sold line');
	pg_assert_false(pg_accounting_one_piece_line(array('product_id' => 0, 'quantity' => 3), $split), 'a line without a product has no second item');
	pg_assert_false(pg_accounting_one_piece_line(array('quantity' => 3), $split));
}

function test_accounting_one_piece_first()
{
	$lines = array(array('product_id' => 7, 'line_total' => 1), array('product_id' => '9', 'line_total' => 2), array('product_id' => 9, 'line_total' => 3), array('line_total' => 4));

	pg_assert_same(2, pg_accounting_one_piece_first($lines, 9)['line_total'], 'the first of two');
	pg_assert_same(null, pg_accounting_one_piece_first($lines, 5));
}

function test_accounting_one_piece_sold_names_no_line()
{
	pg_assert_same(array(array('id' => 1, 'parent_line_id' => '0', 'sale_line' => null), array('id' => 2, 'sale_line' => null)),
		pg_accounting_one_piece_sold(array(array('id' => 1, 'parent_line_id' => '0'), array('id' => 2))), 'nothing is read for lines that name none');
}

// One copy of the rule, and none of it on a site that books into neither.
function test_accounting_one_piece_is_the_drivers_alone()
{
	$loads = array();

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR . '/includes/fn', FilesystemIterator::SKIP_DOTS)) as $file) {
		if (($file->getExtension() === 'php') && (strpos((string) file_get_contents($file->getPathname()), "require_once(PG_FUNCTIONS_DIR . '/includes/fn/accounting_one_piece.php')") !== false)) {
			$loads[] = $file->getFilename();
		}
	}

	sort($loads);
	pg_assert_same(array('accounting_sync_quickbooks.php', 'accounting_sync_xero.php'), $loads);
	pg_assert_false(strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/functions.php'), 'accounting_one_piece'), 'not among the general files');

	foreach ($loads as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $file);
		pg_assert_false(strpos($source, "'products_one_piece'"), $file . ' keeps no name of the pairing of its own');
		pg_assert_false(strpos($source, "'-sum' . ("), $file . ' builds no name of its own');
		pg_assert_false(strpos($source, "'parent_line_id'"), $file . ' looks up no sold line of its own');
	}
}
