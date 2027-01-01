<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Wordings a customer acts by, read on the page that shows them: a text may
 * be right by itself and say something else beside its neighbour.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/language_map.php');

function test_customer_texts_yes_cancel_does_not_read_as_leave_it()
{
	// Under "Abonnement kündigen" and "Buchung stornieren", "abbrechen" closes
	// the question and cancels nothing.
	pg_assert_same('Ja, stornieren', pg_test_language_map('de')['Yes, cancel']);
}
