<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for pg_payment_driver_label() (includes/fn/payments.php): a driver's
 * label, '' for an empty or unknown key, where indexing pg_payment_driver()'s
 * null used to log "Trying to access array offset on null" on the order
 * screen and the Commerce settings.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A shipped driver answers its own label.
function test_payment_driver_label_of_a_shipped_driver()
{
	pg_assert_same('iyzico', pg_payment_driver_label('iyzico'));
}

// No driver: an empty answer, and no warning on the way.
function test_payment_driver_label_without_a_driver()
{
	$warnings = array();
	set_error_handler(function ($errno, $errstr) use (&$warnings) {
		$warnings[] = $errstr;
		return true;
	});

	try {
		pg_assert_same('', pg_payment_driver_label(''), 'empty key');
		pg_assert_same('', pg_payment_driver_label('nosuchdriver'), 'unknown key');
		pg_assert_same('', pg_payment_driver_label(null), 'null key');
	} finally {
		restore_error_handler();
	}

	pg_assert_same(array(), $warnings, 'no warning');
}
