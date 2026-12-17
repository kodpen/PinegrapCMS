<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the currency an order's amounts are written in on the order to
 * invoice screens: an order charged in another currency than the home one
 * keeps its amounts in that currency (orders.total, refunded_amount, its
 * invoice's figures), so they are printed with its symbol, never the home
 * currency's. The refund step of the order screen's documents card
 * (erp_order_flow_refund_cover_reason()) and the order picker of Invoice an
 * Order (erp_order_amount_out()). Run in a PHP process of its own with a
 * fake money formatter, since naming another currency's symbol reads the
 * currencies table.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs $call in a fresh PHP with the two order to invoice files loaded, the
// home currency TRY and every amount printed as "<code> <minor units>".
// Returns what the call gave back, or null when PHP cannot be started again.
function erp_order_flow_currency_test_run($call)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgflowcur');

	if ($file === false) {
		return null;
	}

	$script = <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_ERP_ENTRY', true);
define('BASE_CURRENCY_CODE', 'TRY');

function lang($text)
{
	if (!is_array($text)) {
		return (string) $text;
	}
	$out = (string) $text['string'];
	foreach (array_values((array) $text['vars']) as $i => $var) {
		$out = str_replace('{var:' . ($i + 1) . '}', (string) $var, $out);
	}
	return $out;
}
function erp_base_currency() { return 'TRY'; }
function erp_money_out_currency($kurus, $code, $show_sign = true) { return strtoupper((string) $code) . ' ' . (int) $kurus; }
function erp_money_out($kurus, $show_sign = true) { return erp_money_out_currency($kurus, BASE_CURRENCY_CODE); }

require $pg_dir . '/includes/erp/order_bridge.php';
require $pg_dir . '/includes/erp/order_flow.php';

echo json_encode(array('out' => eval('return ' . $call . ';')));
PHP;

	file_put_contents($file, '<?php' . "\n"
		. '$pg_dir = ' . var_export(PG_FUNCTIONS_DIR, true) . ";\n"
		. '$call = ' . var_export((string) $call, true) . ";\n"
		. $script . "\n");

	$lines = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d error_reporting=-1 ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	@unlink($file);

	$result = json_decode(implode("\n", $lines), true);

	if (($code !== 0) || !is_array($result) || !array_key_exists('out', $result)) {
		return array('error' => implode("\n", $lines));
	}

	return $result;
}

// A partly refunded order charged in euros: the refund and what the return
// invoices cover are in euros, as the invoice is.
function test_erp_order_flow_refund_reason_in_the_invoice_currency()
{
	$run = erp_order_flow_currency_test_run("erp_order_flow_refund_cover_reason(2500, 1000, 'eur')");

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_false(isset($run['error']), isset($run['error']) ? $run['error'] : '');
	pg_assert_same('EUR 2500 was refunded, and return invoices cover EUR 1000. Choose the lines that came back.', (string) $run['out']);
}

// The order picker prints an order's total in the currency it was charged
// in; a home order, or one written before the column, in the home currency.
function test_erp_order_amount_out_in_the_charged_currency()
{
	$cases = array(
		"erp_order_amount_out(12000, array('charged_currency' => 'USD', 'charged_rate' => '35'))" => 'USD 12000',
		"erp_order_amount_out(12000, array('charged_currency' => 'TRY', 'charged_rate' => '1'))" => 'TRY 12000',
		"erp_order_amount_out(12000, array())" => 'TRY 12000',
	);

	foreach ($cases as $call => $expected) {
		$run = erp_order_flow_currency_test_run($call);

		if ($run === null) {
			pg_assert_true(true, 'PHP cannot be started again here');
			return;
		}

		pg_assert_false(isset($run['error']), isset($run['error']) ? $run['error'] : '');
		pg_assert_same($expected, (string) $run['out'], $call);
	}
}

// The invoice and order totals that disagree, as the writer and the Site
// API's pre-check refuse them: in the currency the order was charged in. The
// API's check printed a dollar order's totals with the home symbol.
function test_erp_order_invoice_total_mismatch_in_the_charged_currency()
{
	$cases = array(
		"erp_order_invoice_total_mismatch(12001, 12000, array('charged_currency' => 'USD', 'charged_rate' => '35'))" => 'The invoice total (USD 12001) does not match the order total (USD 12000). The invoice was not created.',
		"erp_order_invoice_total_mismatch(12001, 12000, array())" => 'The invoice total (TRY 12001) does not match the order total (TRY 12000). The invoice was not created.',
	);

	foreach ($cases as $call => $expected) {
		$run = erp_order_flow_currency_test_run($call);

		if ($run === null) {
			pg_assert_true(true, 'PHP cannot be started again here');
			return;
		}

		pg_assert_false(isset($run['error']), isset($run['error']) ? $run['error'] : '');
		pg_assert_same($expected, (string) ($run['out'] ?? ''), $call);
	}
}
