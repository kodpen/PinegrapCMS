<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The answers of tests/helpers/order_refund_rights_run.php, run once for the
 * tests that read them. Not a test file: a test requires it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/clock_turn.php');

/**
 * @return array|null null where PHP has no SQLite
 */
function pg_test_order_refund_rights()
{
	static $run = null;

	if (!extension_loaded('pdo_sqlite')) {
		return null;
	}

	if ($run === null) {
		// The helper and the code it runs each read today's date.
		$text = pg_test_in_one(PG_TEST_ONE_DAY, function () {
			return (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/order_refund_rights_run.php') . ' 2>&1');
		});
		$run = json_decode((string) substr((string) strstr($text, '@@RESULT@@'), 10), true);
		pg_assert_true(is_array($run) && (strpos($text, '@@RESULT@@') === 0), 'the helper ran: ' . substr($text, 0, 400));
	}

	return $run;
}
