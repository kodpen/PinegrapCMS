<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the stock count screen (erp_stock_count.php) as a year-end count
 * uses it: what an applied count says it changed, two people on one count,
 * corrections typed but not saved, products deleted later, who applied it,
 * and a code that names two products (includes/erp/stock_count_screen.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_ERP_ENTRY')) {
	define('PG_ERP_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/money.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/stock_counts.php');

if (is_file(PG_FUNCTIONS_DIR . '/includes/erp/stock_count_screen.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/stock_count_screen.php');
}

function erp_stock_count_year_end_screen()
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/erp_stock_count.php');
}

// A count of 3 on a stock of 10, 6 of it at the default location: only 6
// could be taken off, so the applied count says -6 and that 4 are left.
function test_erp_stock_count_applied_line_says_what_changed()
{
	list($change, $note) = erp_stock_count_line_made(array(7 => -6), 7, 10, -7);
	pg_assert_same(-6, $change, 'the change the history holds');
	pg_assert_contains('4', $note, 'the stock that was left');
	pg_assert_contains('3', $note, 'the count it did not reach');

	list($change, $note) = erp_stock_count_line_made(array(), 7, 4, -4);
	pg_assert_same(0, $change, 'the default location held nothing, nothing changed');
	pg_assert_true($note !== '', 'and the line says so');

	pg_assert_same(array(3, ''), erp_stock_count_line_made(array(7 => 3), 7, 7, 3), 'a count that was reached has no note');
	pg_assert_same(array(-7, ''), erp_stock_count_line_made(null, 7, 10, -7), 'without a history the difference of the count');
}

function test_erp_stock_count_history_from_the_first_location()
{
	pg_assert_true(erp_stock_count_has_moves(200, 100), 'applied after the first location');
	pg_assert_true(erp_stock_count_has_moves(200, 200), 'in the same second');
	pg_assert_false(erp_stock_count_has_moves(100, 200), 'applied before: no moves were written');
	pg_assert_false(erp_stock_count_has_moves(200, 0), 'no locations');
	pg_assert_false(erp_stock_count_has_moves(0, 100), 'not applied');

	pg_assert_contains('erp_stock_count_line_change(', erp_stock_count_year_end_screen(), 'the screen shows it');

	$untracked = array('product_id' => 7, 'counted' => 3, 'scan_stock' => 10, 'system_before' => 10, 'inventory' => '0', 'inventory_quantity' => 6);
	pg_assert_same(-4, erp_stock_count_line_change($untracked, true, false, array(7 => -4))['diff'], 'a product that stopped tracking stock later keeps its line');
	pg_assert_same('untracked', erp_stock_count_line_change($untracked, true, false, array())['skip'], 'one the apply left alone has none');
	pg_assert_same(-7, erp_stock_count_line_change(array('inventory' => '1', 'inventory_quantity' => 10) + $untracked, false, false, null)['diff'], 'an open count: what the apply would change');
}

// Two people on one count: a line the other one scanned after this screen was
// drawn is not overwritten by a correction of the figure it used to show.
function test_erp_stock_count_correction_over_a_newer_read()
{
	$shown = array(5 => '10', 6 => '4', 7 => '2', 8 => '3');
	$typed = array(5 => '9', 6 => '4', 7 => '1', 8 => '5');
	$stored = array(5 => 12, 6 => 6, 7 => 2, 8 => 5);

	pg_assert_same(array(5 => 12), erp_stock_count_overtaken($typed, $shown, $stored),
		'only the changed box whose line moved; the same figure from both is no clash');
	pg_assert_same(array(5 => null), erp_stock_count_overtaken(array(5 => '9'), array(5 => '10'), array()), 'a line taken off meanwhile');
	pg_assert_same(array(), erp_stock_count_overtaken(array(5 => ''), array(5 => '10'), array()), 'taken off by both');
	pg_assert_same(array(), erp_stock_count_overtaken(array(5 => '9'), array(), array(5 => 12)), 'a form without the shown figures writes, as before');

	$screen = erp_stock_count_year_end_screen();
	pg_assert_same(0, preg_match('/erp_stock_count_save\(/', $screen), 'the screen saves through the check');
	pg_assert_contains('erp_stock_count_screen_save(', $screen, 'on save and on apply');
}

// A figure corrected in the list goes with the next scan: the scan has a form
// of its own, so the page came back without it.
function test_erp_stock_count_scan_carries_the_corrections()
{
	$screen = erp_stock_count_year_end_screen();
	$scan = substr($screen, (int) strpos($screen, "if (\$action === 'scan')"));
	$scan = substr($scan, 0, (int) strpos($scan, "if (\$action === 'save')"));

	pg_assert_contains('erp_stock_count_screen_save(', $scan, 'the scan saves the changed boxes');
	pg_assert_true(strpos($scan, 'erp_stock_count_screen_save(') < strpos($scan, 'erp_stock_count_scan('), 'before the read, which may be of the same product');
	pg_assert_contains('id="erp_stock_count_scan"', $screen, 'the scan form');
	pg_assert_contains('box.value === box.defaultValue', $screen, 'only the changed boxes are sent');
}

// The Counts list counts every line; the count's own screen joined the
// products, so a product deleted later left it without a trace.
function test_erp_stock_count_keeps_the_lines_of_deleted_products()
{
	$row = erp_stock_count_gone_row(array('product_id' => 76, 'counted' => 3, 'scan_stock' => 10, 'system_before' => 10), 'applied', null);
	pg_assert_same(array('name' => 'Deleted product #76', 'system' => 10, 'counted' => 3, 'diff' => -7, 'note' => ''), $row, 'an applied line keeps its figures');

	$row = erp_stock_count_gone_row(array('product_id' => 76, 'counted' => 3, 'scan_stock' => 10, 'system_before' => 0), 'open', null);
	pg_assert_same(0, $row['diff'], 'an open count changes nothing for it');
	pg_assert_true($row['note'] !== '', 'and says so');
	pg_assert_same(null, $row['system'], 'it has no stock');

	$screen = erp_stock_count_year_end_screen();
	pg_assert_contains('erp_stock_count_gone_items(', $screen, 'the screen lists them');
	pg_assert_contains('count($items) + count($gone)', $screen, 'and counts them, as the list of counts does');
}

// The apply keeps who pressed it (applied_by); the screen named only who
// started the count. A cancel that came after the apply says it did nothing.
function test_erp_stock_count_says_who_applied_it_and_a_late_cancel()
{
	$screen = erp_stock_count_year_end_screen();
	pg_assert_contains("\$count['applied_by']", $screen, 'the summary names who applied it');

	$cancel = substr($screen, (int) strpos($screen, "if (\$action === 'cancel')"), 900);
	pg_assert_contains("lang('Only an open count can be changed.')", $cancel, 'a refused cancel answers');
}

// A code that is a barcode of one product and the product code of another is
// refused as on the barcode screens, not counted for the first of the two.
function test_erp_stock_count_refuses_a_code_of_two_products()
{
	$screen = erp_stock_count_year_end_screen();
	$at = strpos($screen, 'erp_stock_count_code_refusal(');
	pg_assert_true($at !== false && $at < strpos($screen, 'erp_stock_count_scan($count_id'), 'asked before the read is added');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/stock_count_screen.php');
	pg_assert_contains('pg_barcode_scan_product(', $source, 'by the rule of the barcode screens');
	pg_assert_contains('BARCODE_ENABLED', $source, 'where barcodes are in use');
}
