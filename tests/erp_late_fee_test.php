<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the late payment fee of one invoice: erp_late_fee_for_invoice()
 * (includes/erp/late_fee.php), which charges a monthly rate on what was owed
 * past the due date, day by day, with payments and returns taking their part
 * off on the day they came.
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
require_once(PG_FUNCTIONS_DIR . '/includes/erp/aging.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/late_fee.php');

// An invoice still open: the whole amount, every day from the due date.
function test_erp_late_fee_open_invoice()
{
	// 1,000.00 due 31 January, 30 days to 2 March, 3% a month.
	$fee = erp_late_fee_for_invoice(100000, '2026-01-31', array(), '', '2026-03-02', 3);

	pg_assert_same(array('fee' => 3000, 'days' => 30, 'average' => 100000), $fee);
}

// A part payment lowers what the days after it are charged on.
function test_erp_late_fee_part_payment()
{
	// 10 days on 1,000.00, then 20 days on 600.00.
	$fee = erp_late_fee_for_invoice(100000, '2026-01-01', array(
		array('date' => '2026-01-11', 'amount' => 40000),
	), '', '2026-01-31', 3);

	pg_assert_same(2200, $fee['fee'], 'fee');
	pg_assert_same(30, $fee['days'], 'days');
	pg_assert_same(73333, $fee['average'], 'average owed');
}

// An invoice paid late earns the days it was late, and nothing after.
function test_erp_late_fee_paid_late()
{
	$fee = erp_late_fee_for_invoice(100000, '2026-01-01', array(
		array('date' => '2026-01-16', 'amount' => 100000),
	), '', '2026-03-01', 2);

	pg_assert_same(array('fee' => 1000, 'days' => 15, 'average' => 100000), $fee);
}

// Paid on or before the due date: no fee.
function test_erp_late_fee_paid_on_time()
{
	$none = array('fee' => 0, 'days' => 0, 'average' => 0);

	pg_assert_same($none, erp_late_fee_for_invoice(100000, '2026-01-01', array(
		array('date' => '2025-12-20', 'amount' => 100000),
	), '', '2026-02-01', 3), 'before');

	pg_assert_same($none, erp_late_fee_for_invoice(100000, '2026-01-01', array(
		array('date' => '2026-01-01', 'amount' => 100000),
	), '', '2026-02-01', 3), 'on the day');
}

// A return counts like a payment, and the order they come in does not matter.
function test_erp_late_fee_returns_and_order()
{
	$fee = erp_late_fee_for_invoice(100000, '2026-01-01', array(
		array('date' => '2026-01-21', 'amount' => 50000),
		array('date' => '2026-01-11', 'amount' => 50000),
	), '', '2026-02-28', 3);

	// 10 days on 1,000.00, 10 on 500.00: 15,000,000 kurus-days.
	pg_assert_same(1500, $fee['fee'], 'fee');
	pg_assert_same(20, $fee['days'], 'days');
}

// The days already charged by an issued fee invoice are not charged again.
function test_erp_late_fee_starts_after_the_last_charged_day()
{
	$fee = erp_late_fee_for_invoice(90000, '2026-01-01', array(), '2026-01-21', '2026-01-31', 3);
	pg_assert_same(array('fee' => 900, 'days' => 10, 'average' => 90000), $fee, 'after the charged day');

	$fee = erp_late_fee_for_invoice(90000, '2026-01-21', array(), '2026-01-01', '2026-01-31', 3);
	pg_assert_same(10, $fee['days'], 'a charged day before the due date changes nothing');

	$fee = erp_late_fee_for_invoice(90000, '2026-01-01', array(
		array('date' => '2026-01-15', 'amount' => 90000),
	), '2026-01-21', '2026-01-31', 3);
	pg_assert_same(0, $fee['fee'], 'paid before the charged day: nothing left');
}

// A payment after the as-of date is not known yet.
function test_erp_late_fee_ignores_later_payments()
{
	$fee = erp_late_fee_for_invoice(100000, '2026-01-01', array(
		array('date' => '2026-02-15', 'amount' => 100000),
	), '', '2026-01-31', 3);

	pg_assert_same(array('fee' => 3000, 'days' => 30, 'average' => 100000), $fee);
}

// No rate, or an as-of date not past the due date: no fee.
function test_erp_late_fee_no_rate_or_not_due()
{
	$none = array('fee' => 0, 'days' => 0, 'average' => 0);

	pg_assert_same($none, erp_late_fee_for_invoice(100000, '2026-01-01', array(), '', '2026-03-01', 0), 'rate 0');
	pg_assert_same($none, erp_late_fee_for_invoice(100000, '2026-01-01', array(), '', '2026-01-01', 3), 'due today');
	pg_assert_same($none, erp_late_fee_for_invoice(100000, '2026-02-01', array(), '', '2026-01-15', 3), 'not due yet');
}

// A part of a percent and a rounding half way.
function test_erp_late_fee_fractional_rate()
{
	// 1,000.00 for 1 day at 1.5% a month: 100000 * 1.5 / 100 / 30 = 50.
	$fee = erp_late_fee_for_invoice(100000, '2026-01-01', array(), '', '2026-01-02', 1.5);
	pg_assert_same(50, $fee['fee'], '1.5%');

	// 1.00 at 3%: 0.4 kurus over 4 days rounds down, 0.5 over 5 days up.
	pg_assert_same(0, erp_late_fee_for_invoice(100, '2026-01-01', array(), '', '2026-01-05', 3)['fee'], 'four days');
	pg_assert_same(1, erp_late_fee_for_invoice(100, '2026-01-01', array(), '', '2026-01-06', 3)['fee'], 'five days');
}

// The period a fee starts from by default: the first day of the as-of year.
// The fee is the exact product rounded half away from zero on every PHP
// version: a float round($kurus_days * $rate / 100 / 30) gave 42.43 for
// 1035.00 owed thirty days at 4.1% on PHP 8.4 and later, where round() no
// longer pre-rounds 4243.4999...
function test_erp_late_fee_exact_on_every_php_version()
{
	pg_assert_same(4244, erp_late_fee_for_invoice(103500, '2026-01-01', array(), '', '2026-01-31', 4.1)['fee'], '4.1% of 1035.00 a month');
	pg_assert_same(8306, erp_late_fee_for_invoice(367500, '2026-01-01', array(), '', '2026-01-31', 2.26)['fee'], '2.26% of 3675.00 a month');

	for ($i = 0; $i < 3000; $i++) {
		$owed = mt_rand(1, 2000000);
		$days = mt_rand(1, 90);
		$hundredths = mt_rand(1, 500);
		$product = $owed * $days * $hundredths * 10;
		$expected = intdiv($product, 3000000) + ((($product % 3000000) * 2 >= 3000000) ? 1 : 0);
		$as_of = date('Y-m-d', strtotime('2026-01-01 +' . $days . ' days'));

		pg_assert_same($expected, erp_late_fee_for_invoice($owed, '2026-01-01', array(), '', $as_of, $hundredths / 100)['fee'], $owed . ' for ' . $days . ' days at ' . ($hundredths / 100) . '%');
	}

	$function = new ReflectionFunction('erp_late_fee_for_invoice');
	$lines = array_slice(pg_test_read_source_lines($function->getFileName()), $function->getStartLine() - 1, $function->getEndLine() - $function->getStartLine() + 1);
	pg_assert_true(strpos(implode('', $lines), 'erp_multiply_units(') !== false, 'the fee goes through erp_multiply_units()');
}

function test_erp_late_fee_default_from()
{
	pg_assert_same('2026-01-01', erp_late_fee_default_from('2026-10-13'));
	pg_assert_same('2025-01-01', erp_late_fee_default_from('2025-12-31'));
}

// A foreign-currency invoice is measured in its own currency, then the fee is
// turned into the base currency at the invoice's booked rate. Paid in full at
// a lower rate, its base figures left 2,000.00 "owed" for good, and the fee
// ran on that every day after it was paid.
function test_erp_late_fee_foreign_invoice_paid_at_a_lower_rate()
{
	// 1,000.00 USD booked at 30 (30,000.00 base), due 1 January, paid in
	// full on 16 January; 2% a month.
	$fee = erp_late_fee_for_document(100000, 3000000, '2026-01-01', array(
		array('date' => '2026-01-16', 'amount' => 100000),
	), '', '2026-03-01', 2);

	pg_assert_same(array('fee' => 30000, 'days' => 15, 'average' => 3000000), $fee);
}

// Part paid at a higher rate: the base figures read it as settled while half
// the dollars were still owed, and the fee stopped on the payment day.
function test_erp_late_fee_foreign_invoice_part_paid_at_a_higher_rate()
{
	// 10 days on 1,000.00 USD, then 20 days on 500.00 USD, 3% a month:
	// 20.00 USD, 600.00 base at 30.
	$fee = erp_late_fee_for_document(100000, 3000000, '2026-01-01', array(
		array('date' => '2026-01-11', 'amount' => 50000),
	), '', '2026-01-31', 3);

	pg_assert_same(60000, $fee['fee'], 'fee');
	pg_assert_same(30, $fee['days'], 'days');
}

// A base-currency invoice gives the same figures as the plain sum.
function test_erp_late_fee_document_in_base_currency()
{
	$reductions = array(array('date' => '2026-01-11', 'amount' => 40000));

	pg_assert_same(
		erp_late_fee_for_invoice(100000, '2026-01-01', $reductions, '', '2026-01-31', 3),
		erp_late_fee_for_document(100000, 100000, '2026-01-01', $reductions, '', '2026-01-31', 3)
	);
}

// Runs erp_late_fee_draft() for account 7 in a PHP process of its own on a
// fake database where draft $open (0 for none) is already waiting. Answers
// the result and the statements run, null when PHP cannot be started.
function erp_late_fee_test_draft_run($open)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pglatefee');

	if ($file === false) {
		return null;
	}

	$script = '<?php' . "\n"
		. 'define("PG_ERP_ENTRY", true);' . "\n"
		. 'define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . ');' . "\n"
		. '$GLOBALS["open"] = ' . var_export((int) $open, true) . ';' . "\n"
		. '$GLOBALS["ran"] = array();' . "\n"
		. <<<'PHP'
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function escape($value) { return addslashes((string) $value); }
function waf_table_has_column($table, $column) { return true; }
function erp_account($id) { return array('id' => (int) $id); }
function db_value($sql)
{
	if (strpos($sql, 'GET_LOCK') !== false) {
		$GLOBALS['ran'][] = 'lock';
		return 1;
	}
	if (strpos($sql, 'RELEASE_LOCK') !== false) {
		$GLOBALS['ran'][] = 'unlock';
		return 1;
	}
	if (strpos($sql, "status = 'draft'") !== false) {
		$GLOBALS['ran'][] = 'look';
		return $GLOBALS['open'];
	}
	$GLOBALS['ran'][] = 'other';
	return null;
}
PHP
		. "\n" . 'require_once(' . var_export(PG_FUNCTIONS_DIR . '/includes/erp/expense_recurring.php', true) . ');' . "\n"
		. 'require_once(' . var_export(PG_FUNCTIONS_DIR . '/includes/erp/late_fee.php', true) . ');' . "\n"
		. 'echo json_encode(array("result" => erp_late_fee_draft(7, "", "", 1), "ran" => $GLOBALS["ran"]));';

	file_put_contents($file, $script);
	$out = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $out);
	@unlink($file);

	$decoded = json_decode(implode("\n", $out), true);
	pg_assert_true(is_array($decoded), 'the fake run answered: ' . implode("\n", $out));

	return is_array($decoded) ? $decoded : null;
}

// Two late fee invoice calls sent at once both passed the API's waiting-draft
// look; the second found the first one's draft under the account's lock and
// got it back as if written, so it answered 201 and logged a second write.
// A found draft now says it was not written, and the API answers it with 200.
function test_erp_late_fee_found_draft_says_it_was_not_written()
{
	$found = erp_late_fee_test_draft_run(42);

	if ($found === null) {
		return;
	}

	pg_assert_same(array('success' => true, 'invoice_id' => 42, 'error' => '', 'created' => false), $found['result'], 'the waiting draft');
	pg_assert_same(array('lock', 'look', 'unlock'), $found['ran'], 'looked for under the lock, nothing else read');

	$api = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/api_reports.php');
	pg_assert_contains("if (empty(\$made['created'])) {\n        erp_api_invoice_answer((int) \$made['invoice_id'], 200);", $api, 'the API answers a found draft with 200');

	$panel = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/add_erp_late_fee_invoice.php');
	pg_assert_contains("if (!empty(\$result['created'])) {\n    log_activity(", $panel, 'the panel logs only a written draft');
}
