<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Draws the whole New Expense screen (add_erp_expense.php) in a process of
 * its own (tests/helpers/expense_form_run.php). A function the screen calls
 * that another change took away left it with a fatal error, which no check of
 * a single function saw.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The screen's HTML in a shop of $base, with $foreign switched on; null when
// PHP cannot be started.
function erp_expense_form_draw_test_html($base, $foreign = '')
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$lines = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/expense_form_run.php') . ' ' . escapeshellarg($base)
		. (($foreign !== '') ? ' ' . escapeshellarg($foreign) : '') . ' 2>&1', $lines, $code);
	$html = implode("\n", $lines);

	pg_assert_same(0, $code, $base . ': the screen is drawn: ' . substr((string) strstr($html, 'Fatal error'), 0, 300));

	return $html;
}

function test_erp_expense_form_draws_with_the_step_of_each_currency()
{
	$cases = array(
		array('JPY', '', '{"JPY":100}'),
		array('JPY', 'EUR', '{"JPY":100}'),
		array('TRY', 'JPY', '{"JPY":100}'),
		array('TRY', 'EUR', '{}'),
		array('KWD', '', '{}'),
	);

	foreach ($cases as $case) {
		$html = erp_expense_form_draw_test_html($case[0], $case[1]);

		if ($html === null) {
			return;
		}

		$label = trim($case[0] . ' ' . $case[1]);
		pg_assert_contains('data-currency-steps="' . htmlspecialchars($case[2], ENT_QUOTES) . '"', $html, $label);
		pg_assert_contains('form.currency.value : "' . $case[0] . '"', $html, $label . ': without the box it is the home currency');
		pg_assert_same($case[1] !== '', strpos($html, 'id="currency"') !== false, $label . ': the Currency box');
		pg_assert_same(1, substr_count($html, '</form>'), $label . ': to the end of the form');
	}
}
