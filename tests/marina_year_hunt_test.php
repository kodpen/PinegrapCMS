<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a year of a marina's contracts and meters: a unit price written
 * with more decimals than a price keeps is refused, never read as thousands,
 * in the save (erp_price_decimals_lost()) and in the editor's preview.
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
require_once(PG_FUNCTIONS_DIR . '/includes/erp/money.php');

// The late fee invoice is written to the customer: its line, its notes and
// their dates are in the account's document language, not the panel's.
function test_marina_year_hunt_late_fee_texts_in_the_customers_language()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/document.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/late_fee.php');

	$fee = array('from' => '2026-01-01', 'to' => '2026-12-25', 'rate' => 2.0, 'held_off' => 0, 'lines' => array(
		array('full_number' => 'PGF1', 'due_date' => '2026-04-15', 'average' => 98107, 'days' => 71, 'fee' => 4600),
	));
	$panel = pg_tr_hold_language('en', function () use ($fee) {
		return erp_late_fee_invoice_texts($fee, 'tr');
	});

	pg_assert_contains('01.01.2026', $panel['line'], 'the period in the Turkish form');
	pg_assert_same(false, strpos($panel['line'], 'Late payment fee'), 'the line in Turkish');
	pg_assert_same(2, count($panel['notes']), 'the rate and one invoice');
	pg_assert_contains('15.04.2026', $panel['notes'][1], 'the due date in the Turkish form');
	pg_assert_same(false, strpos(implode(' ', $panel['notes']), 'owed'), 'the notes in Turkish');
}
