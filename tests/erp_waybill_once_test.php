<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for two requests writing one order's delivery note, or billing one
 * note, at the same moment (includes/erp/waybills.php): each looked before
 * either had written, and the order got two notes, the note two invoices.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_erp_waybill_once_looks_and_writes_under_a_lock()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/waybills.php');

	foreach (array('erp_waybill_create' => 'erp_waybills_for_order(', 'erp_waybill_invoice' => 'erp_waybill_invoice_state(') as $function => $look) {
		$from = strpos($source, 'function ' . $function . '(');
		$body = substr($source, (int) $from, (int) strpos($source, "\n}\n", (int) $from) - (int) $from);

		$lock = strpos($body, 'erp_start_lock(');
		$call = strrpos($body, $function . '_locked(');
		$unlock = strpos($body, 'erp_start_unlock(');

		pg_assert_true(($lock !== false) && ($call !== false) && ($lock < $call), $function . ' takes the lock first');
		pg_assert_true(($unlock !== false) && (strpos($body, 'finally') !== false), $function . ' gives it back whatever happens');
		pg_assert_true(strpos($body, $look) === false, $function . ' does not look before the lock');

		$from = strpos($source, 'function ' . $function . '_locked(');
		pg_assert_true(($from !== false) && (strpos($source, $look, (int) $from) !== false), $function . ' looks inside it');
	}
}
