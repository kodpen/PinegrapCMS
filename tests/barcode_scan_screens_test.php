<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what the barcode stock screens (barcode_increase_inventory.php,
 * barcode_decrease_inventory.php) tell the operator: the units a decrease
 * really took, the stock location a row counted at, a blank code, a quantity
 * the screen cannot send, and Enter in the Manual Read box.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function barcode_scan_screens_test_source($file)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
}

// The units a decrease took: what the stock went down by, never below 0.
function test_barcode_scan_taken()
{
	pg_assert_same(3, pg_barcode_scan_taken(5, 2), 'stock enough');
	pg_assert_same(2, pg_barcode_scan_taken(2, 0), 'stopped at 0');
	pg_assert_same(0, pg_barcode_scan_taken(0, 0), 'nothing there');
	pg_assert_same(0, pg_barcode_scan_taken(1, 4), 'a parallel increase is no negative take');
	pg_assert_same(4, pg_barcode_scan_taken('6', '2'), 'text read as numbers');
}

// The note under a decrease that took fewer units than were scanned.
function test_barcode_scan_short_text()
{
	pg_assert_same('', pg_barcode_scan_short_text(3, 3, ''), 'all taken');
	pg_assert_same('', pg_barcode_scan_short_text(3, 5, ''), 'never more than asked');

	$total = pg_barcode_scan_short_text(5, 2, '');
	pg_assert_contains('5', $total, 'the scanned units');
	pg_assert_contains('2', $total, 'the units taken');

	$at = pg_barcode_scan_short_text(4, 0, 'Depot <B>');
	pg_assert_contains('Depot <B>', $at, 'the location named, as text');
	pg_assert_true($at !== pg_barcode_scan_short_text(4, 0, ''), 'a location has its own sentence');
}

// The row, the Summary and the webhook use the units really taken: stock 2,
// a scan of 5 showed "-5" and counted 5 deducted units.
function test_barcode_decrease_answers_the_units_taken()
{
	$source = barcode_scan_screens_test_source('barcode_decrease_inventory.php');

	pg_assert_contains('$taken = pg_barcode_scan_taken($inventory_quantity, $new_inventory_quantity);', $source, 'taken from the figures written');
	pg_assert_contains("'quantity'=> (\$taken > 0) ? '-' . \$taken : '0',", $source, 'row shows the units taken, 0 unsigned');
	pg_assert_contains("'short' => pg_barcode_scan_short_text(\$quantity, \$taken, (\$scan === null) ? '' : \$scan['location']['name']),", $source, 'note in the answer');
	pg_assert_true(strpos($source, "'quantity'=> '-' . \$quantity,") === false, 'not the scanned figure');
	pg_assert_contains('response.data.short', $source, 'the screen shows the note');
}

// With stock locations each row names the location it counted at and what
// is left there; the columns stay the product's total.
function test_barcode_scan_rows_name_the_location()
{
	foreach (array('barcode_increase_inventory.php', 'barcode_decrease_inventory.php') as $file) {
		$source = barcode_scan_screens_test_source($file);

		pg_assert_contains("'location_quantity' => (\$scan === null) ? '' : \$scan['location']['quantity'],", $source, $file . ': units at the location answered');
		pg_assert_contains('if (response.data.location) {', $source, $file . ': row reads the location');
		pg_assert_contains("lang('{var:1}: {var:2} here.')", $source, $file . ': location line text');
	}
}

// A code that is blank after trimming is refused on the server: it matched
// a product whose code is empty.
function test_barcode_scan_refuses_a_blank_code()
{
	foreach (array('barcode_increase_inventory.php', 'barcode_decrease_inventory.php') as $file) {
		$source = barcode_scan_screens_test_source($file);
		$blank = strpos($source, "if (\$barcode === '') {");

		pg_assert_true($blank !== false, $file . ': blank checked');
		pg_assert_true($blank < strpos($source, 'pg_barcode_scan_product($barcode)'), $file . ': before the lookup');
	}
}

// Read with no code or with a quantity the screen cannot send says so; the
// quantity goes back to 1 only once a scan is sent, and comes back when the
// scan is refused, so the retry carries it.
function test_barcode_scan_read_says_why_nothing_was_sent()
{
	foreach (array('barcode_increase_inventory.php', 'barcode_decrease_inventory.php') as $file) {
		$source = barcode_scan_screens_test_source($file);

		pg_assert_true(strpos($source, '$("input#scanner_quantity_input") != 1') === false, $file . ': no reset compared with a jQuery object');
		pg_assert_contains("lang('Scan or type a barcode.')", $source, $file . ': blank code told');
		pg_assert_contains("lang('The quantity must be a whole number from 1 to 1,000,000.')", $source, $file . ': bad quantity told before sending');
		pg_assert_contains('restore_quantity(quantity);', $source, $file . ': quantity back after a refusal');
	}
}

// Enter in the Manual Read box (the Go key of a phone keyboard) reads the
// code, as the Read button does.
function test_barcode_scan_enter_reads()
{
	foreach (array('barcode_increase_inventory.php', 'barcode_decrease_inventory.php') as $file) {
		$source = barcode_scan_screens_test_source($file);

		pg_assert_contains('$("input#scanner_input, input#scanner_quantity_input").on("keydown", function(event){', $source, $file . ': Enter listened to');
		pg_assert_contains('read_button.click();', $source, $file . ': through the button, so its busy state holds');
	}
}

// On a phone the six columns pushed the new stock off screen: the stock
// before and the time are left out below md, header and rows alike.
function test_barcode_scan_table_fits_a_phone()
{
	foreach (array('barcode_increase_inventory.php', 'barcode_decrease_inventory.php') as $file) {
		$source = barcode_scan_screens_test_source($file);

		pg_assert_contains('<th class="align-middle text-center d-none md:d-table-cell">\' . lang(\'Inventory Quantity\') . \'</th>', $source, $file . ': stock before, header');
		pg_assert_contains('<th class="align-middle text-center d-none md:d-table-cell">\' . lang(\'Transaction Time\') . \'</th>', $source, $file . ': time, header');
		pg_assert_contains('$("<td class=\\\'align-middle text-center d-none md:d-table-cell\\\'>").text(response.data.inventory_quantity)', $source, $file . ': stock before, row');
		pg_assert_contains('$("<td class=\\\'align-middle d-none md:d-table-cell\\\'>").html(response.data.scanned_at)', $source, $file . ': time, row');
	}
}
