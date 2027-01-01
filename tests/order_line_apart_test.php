<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that two sizes of one name can be told apart where a buyer withdraws
 * from an order or returns goods of it (includes/fn/order_line_apart.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function order_line_apart_test_run()
{
	static $out = null;

	if ($out === null) {
		$text = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/order_line_apart_run.php') . ' 2>&1');
		$at = strpos($text, '@@RESULT@@');
		$out = ($at === false) ? array() : (array) json_decode(substr($text, $at + 10), true);
		pg_assert_true($out !== array(), 'the helper ran: ' . substr($text, 0, 800));
		pg_assert_same('', trim(substr($text, 0, (int) $at)), 'without a warning');
	}

	return $out;
}

function test_order_line_apart_a_withdrawal_names_the_size()
{
	pg_assert_same(array(
		1 => 'Duvar boyası (PAINT-1)',
		2 => 'Duvar boyası (PAINT-10)',
		3 => 'Brush',
		4 => 'Workshop',
		5 => 'Workshop',
		6 => 'Duvar boyası',
	), order_line_apart_test_run()['withdrawal'], 'the code only where another product of the order has the name');
}

// Twelve shirts of one size with a name on each are twelve lines of one
// product: what was typed tells them apart, for who reads the order alone.
function test_order_line_apart_lines_of_one_product_say_what_was_typed()
{
	$out = order_line_apart_test_run();

	pg_assert_same(array(
		4 => 'Workshop',
		7 => 'Shirt (SHIRT-S, Name: Ann)',
		8 => 'Shirt (SHIRT-S, Name: Ben / Name: Cleo)',
		10 => 'Shirt (SHIRT-M)',
		11 => 'Brush',
	), $out['typed'], 'only where the product stands on another line too');
	pg_assert_same(0, $out['typed_reads'], 'no line alike: nothing typed is read');
	pg_assert_true($out['long'] < 120, 'a long text is cut: ' . $out['long']);
	pg_assert_same(array(7 => 'Shirt (SHIRT-S)'), $out['not_asked'], 'a card or a log holds no text of the buyer');
}

function test_order_line_apart_the_buyers_pages_and_mails_ask_for_it()
{
	foreach (array('withdrawal_told', 'shipping', 'order_proofs_buyer') as $module) {
		require_once(PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php');
	}

	foreach (array('pg_withdrawals_told', 'pg_shipment_still_to_come') as $name) {
		pg_assert_contains(', true)', pg_test_function_source($name), $name);
	}

	pg_assert_contains('pg_order_line_apart_told(', pg_test_function_source('pg_order_proof_buyer_rows'));
	pg_assert_contains('pg_withdrawal_line_names(array_keys($quantities))', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/change_return_open.php'));
	pg_assert_same(3, substr_count((string) file_get_contents(PG_FUNCTIONS_DIR . '/withdraw.php'), ', true)'), 'the form, the check and the receipt');
}

function test_order_line_apart_a_return_names_the_size()
{
	$out = order_line_apart_test_run();

	pg_assert_same(array('Duvar boyası (PAINT-10)', 'Brush'), $out['mail'], 'also when the other size stays with the buyer');
	pg_assert_same(array('Duvar boyası'), $out['mail_other']);
	pg_assert_true($out['reads'] <= 2, 'one read for the codes of all returns: ' . $out['reads']);
}

function test_order_line_apart_my_account_and_the_return_form_say_it()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_line_apart.php');

	pg_assert_same('PAINT-1', pg_order_line_apart_name('PAINT-1', 'PAINT-1'));
	pg_assert_same('Wall paint', pg_order_line_apart_name('Wall paint', null));
	pg_assert_contains("pg_order_line_apart_name(pg_tr_data_text((string) \$shown['name']), \$item['apart'] ?? '')", pg_test_function_source('pg_return_present'));
	pg_assert_contains("pg_order_line_apart_name(pg_tr_data_text((string) \$line['name']), \$line['apart'] ?? '')", pg_test_function_source('pg_return_customer_view'));
	pg_assert_contains("'apart'            => \$apart[\$id] ?? ''", pg_test_function_source('pg_return_order_lines'));
}
