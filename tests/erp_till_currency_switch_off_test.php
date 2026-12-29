<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the currency a till's money is in once foreign currencies are
 * switched off (erp_till_money_currency(), includes/erp/cash.php): a bank
 * account of euros still holds euros, while the one fixed code old versions
 * wrote on every till says nothing.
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

/** Runs the money doors in their own process, with the switch off. */
function erp_till_currency_switch_off_test_run()
{
	static $out = null;

	if ($out !== null) {
		return $out;
	}

	$code = 'error_reporting(E_ALL & ~E_DEPRECATED);'
		. 'define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . ');'
		. 'function erp_base_currency() { return "USD"; }'
		. 'function erp_fx_enabled() { return false; }'
		. 'function erp_fx_rate_for($c, $d) { return ($c === "USD") ? array("rate" => 1.0, "rate_date" => $d, "source" => "base") : array("rate" => 1.2, "rate_date" => $d, "source" => "x"); }'
		. 'function erp_rate_same($a, $b) { return abs((float) $a - (float) $b) < 0.00000001; }'
		. 'function erp_home_value($a, $r) { return (int) round($a * $r); }'
		. 'function erp_receipt_rate_refusal($a, $r) { return ""; }'
		. 'function erp_fx_money_currency($row, $on = null) { return erp_rate_same($row["exchange_rate"], 1) ? "USD" : $row["currency"]; }'
		. 'function lang($s) { return is_array($s) ? $s["string"] : $s; }'
		. 'function escape($s) { return addslashes($s); }'
		// 1 home, 2 euros with a movement at a rate, 3 the old fixed code.
		. '$tills = array(1 => "USD", 2 => "EUR", 3 => "TRY");'
		. 'function db_item($q) { global $tills; preg_match("/id = .(\d+)/", $q, $m); return array("id" => $m[1], "currency" => $tills[(int) $m[1]], "is_active" => 1); }'
		. 'function db_value($q) { return (strpos($q, "exchange_rate <> 1") !== false) && (strpos($q, "cash_account_id = \'2\'") !== false) ? "9" : null; }';

	foreach (array(
		'includes/erp/cash.php' => array('erp_transfer_till_currency', 'erp_till_money_currency', 'erp_till_id_money_currency', 'erp_transfer_received_refusal', 'erp_transfer_sides', 'erp_transfer_rate_pick', 'erp_transfer_money', 'erp_cash_till_row_refusal'),
		'includes/erp/expenses.php' => array('erp_expense_till_refusal', 'erp_expense_till_row_refusal'),
		'includes/erp/cheques.php' => array('erp_cheque_till_rate', 'erp_cheque_bank_till_refusal', 'erp_cheque_bank_till_id_refusal'),
	) as $file => $functions) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);

		foreach ($functions as $function) {
			$start = strpos($source, 'function ' . $function . '(');
			pg_assert_true($start !== false, $function . '() is found');
			$code .= substr($source, $start, strpos($source, "\n}\n", $start) + 3 - $start);
		}
	}

	$code .= '$t = "erp_till_id_money_currency"; $d = "2026-12-20"; $c = array("portfolio_till_id" => 1);'
		. 'echo json_encode(array('
		. '"kept" => array($t(1), $t(2), $t(3)),'
		. '"unsaid" => erp_transfer_money($t(2), $t(1), 100000, 0, $d)["field"],'
		. '"sides" => erp_transfer_money($t(2), $t(1), 100000, 119000, $d),'
		. '"old" => erp_transfer_money($t(3), $t(1), 100000, 0, $d),'
		. '"expense" => array(erp_expense_till_refusal(2, "USD", 1) !== "", erp_expense_till_refusal(1, "USD", 1), erp_expense_till_refusal(3, "TRY", 1), erp_expense_till_refusal(2, "EUR", 1.2), erp_expense_till_refusal(1, "EUR", 1.2) !== ""),'
		. '"cheque" => array(erp_cheque_till_rate(2, $d)["currency"], erp_cheque_till_rate(3, $d)["currency"], erp_cheque_bank_till_id_refusal(2, $c) !== "", erp_cheque_bank_till_id_refusal(3, $c)),'
		. '));';

	$raw = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code) . ' 2>&1');
	$out = json_decode($raw, true);
	pg_assert_true(is_array($out), "the run answers: " . substr($raw, 0, 500));

	return $out;
}

function test_erp_till_currency_switch_off_reads_what_the_till_holds()
{
	$out = erp_till_currency_switch_off_test_run();
	pg_assert_same(array('USD', 'EUR', 'USD'), $out['kept'] ?? null, 'home, euros booked at a rate, and the old fixed code as home');
}

function test_erp_till_currency_switch_off_transfer()
{
	$out = erp_till_currency_switch_off_test_run();
	pg_assert_same('amount_received', $out['unsaid'], '1,000.00 euros do not arrive as 1,000.00 dollars');
	pg_assert_same('', $out['sides']['error'], 'with both amounts it is recorded');
	pg_assert_same(array('EUR', 'USD'), array($out['sides']['out']['currency'], $out['sides']['in']['currency']), 'each row in its own till\'s currency');
	pg_assert_same('', $out['old']['error'], 'a till with the old fixed code still moves home money');
	pg_assert_same('USD', $out['old']['out']['currency']);
}

function test_erp_till_currency_switch_off_expense_and_cheque()
{
	$out = erp_till_currency_switch_off_test_run();
	pg_assert_same(array(true, '', '', '', true), $out['expense'], 'an expense is paid only from a till of its money');
	pg_assert_same(array('EUR', 'USD', true, ''), $out['cheque'], 'a cheque is in its till\'s money and collected into the same');
}

function test_erp_till_currency_switch_off_receipt_and_form()
{
	$cash = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/cash.php');
	$start = strpos($cash, 'function erp_post_receipt_check(');
	$check = substr($cash, $start, strpos($cash, "\n}\n", $start) - $start);
	pg_assert_contains('erp_till_id_money_currency($cash_account_id)', $check, 'home money asks what the till holds');
	pg_assert_contains("empty(\$data['undoes_receipt'])", $check, 'a bounced cheque goes back in its own currency');

	$form = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/add_erp_transfer.php');
	pg_assert_contains('erp_till_money_currency($till', $form, 'Transfer asks for what arrived while a till holds another currency');
}
