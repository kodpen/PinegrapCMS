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

// An invoice row as erp_late_fee_invoices() answers it.
function erp_late_fee_test_invoice($id, $total, $due, $reductions = array(), $total_base = null)
{
	return array(
		'id' => $id,
		'full_number' => 'INV-' . $id,
		'grand_total' => $total,
		'grand_total_base' => ($total_base === null) ? $total : $total_base,
		'effective_due' => $due,
		'reductions' => $reductions,
	);
}

// The offered fee, the days left out of it, and the fee the link gives: the
// first two always add up to the third.
function erp_late_fee_test_left_out($invoices, $charged, $after, $as_of, $rate)
{
	$left_out = erp_late_fee_left_out($invoices, $charged, $after, $as_of, $rate);

	if ($left_out !== null) {
		$linked = date('Y-m-d', strtotime($left_out['from'] . ' -1 day'));
		pg_assert_same(
			erp_late_fee_lines($invoices, $linked, $as_of, $rate)['total'],
			erp_late_fee_lines($invoices, $after, $as_of, $rate)['total'] + $left_out['total'],
			'the offered fee and the days left out add up to the fee from the first of them'
		);
		pg_assert_same(null, erp_late_fee_left_out($invoices, $charged, max($linked, $charged), $as_of, $rate), 'nothing is left out once they are taken in');
	}

	return $left_out;
}

// Never charged: 1,000.00 due 1 November at 2% a month offered 3.33 on 5
// January and said nothing of the 40.00 it offered on 31 December.
function test_erp_late_fee_left_out_never_charged()
{
	$invoices = array(erp_late_fee_test_invoice(1, 100000, '2025-11-01'));

	pg_assert_same(4000, erp_late_fee_lines($invoices, '2024-12-31', '2025-12-31', 2)['total'], 'on 31 December');
	pg_assert_same(333, erp_late_fee_lines($invoices, '2025-12-31', '2026-01-05', 2)['total'], 'on 5 January');
	pg_assert_same(
		array('from' => '2025-11-01', 'to' => '2025-12-31', 'total' => 4000),
		erp_late_fee_test_left_out($invoices, '', '2025-12-31', '2026-01-05', 2)
	);
}

// Charged through December: 1 January leaves nothing out.
function test_erp_late_fee_left_out_charged_through_december()
{
	$invoices = array(erp_late_fee_test_invoice(1, 100000, '2025-11-01'));

	pg_assert_same(null, erp_late_fee_test_left_out($invoices, '2025-12-31', '2025-12-31', '2026-01-05', 2), 'the whole of December');
	pg_assert_same(
		array('from' => '2025-12-02', 'to' => '2025-12-31', 'total' => 2000),
		erp_late_fee_test_left_out($invoices, '2025-12-01', '2025-12-31', '2026-01-05', 2),
		'only its first day'
	);
}

// Charged through a day of this year: the period starts the day after it.
function test_erp_late_fee_left_out_charged_this_year()
{
	$invoices = array(erp_late_fee_test_invoice(1, 100000, '2025-11-01'));

	pg_assert_same(null, erp_late_fee_test_left_out($invoices, '2026-01-10', '2026-01-10', '2026-02-01', 2));
}

// Other due dates: the oldest that earned a fee is the first day; one paid on
// time years before does not pull it back.
function test_erp_late_fee_left_out_several_invoices()
{
	$invoices = array(
		erp_late_fee_test_invoice(1, 50000, '2019-03-01', array(array('date' => '2019-02-20', 'amount' => 50000))),
		erp_late_fee_test_invoice(2, 100000, '2025-12-16'),
		erp_late_fee_test_invoice(3, 60000, '2025-12-01'),
		erp_late_fee_test_invoice(4, 90000, '2026-01-02'),
	);

	// 15 days on 1,000.00 and 30 on 600.00 at 3% a month.
	pg_assert_same(
		array('from' => '2025-12-01', 'to' => '2025-12-31', 'total' => 1500 + 1800),
		erp_late_fee_test_left_out($invoices, '', '2025-12-31', '2026-01-05', 3)
	);

	pg_assert_same(null, erp_late_fee_test_left_out(array($invoices[0], $invoices[3]), '', '2025-12-31', '2026-01-05', 3), 'nothing was late last year');
}

// A payment in between lowers the days after it; one that settled the invoice
// last December leaves this year nothing to charge, and the days are still named.
function test_erp_late_fee_left_out_with_a_payment()
{
	$part = array(erp_late_fee_test_invoice(1, 100000, '2025-12-01', array(array('date' => '2025-12-11', 'amount' => 40000))));

	// 10 days on 1,000.00, 20 on 600.00 at 3% a month.
	pg_assert_same(2200, erp_late_fee_test_left_out($part, '', '2025-12-31', '2026-01-05', 3)['total'], 'part paid');

	$paid = array(erp_late_fee_test_invoice(1, 100000, '2025-12-01', array(array('date' => '2025-12-11', 'amount' => 100000))));

	pg_assert_same(0, erp_late_fee_lines($paid, '2025-12-31', '2026-01-05', 3)['total'], 'nothing this year');
	pg_assert_same(
		array('from' => '2025-12-01', 'to' => '2025-12-31', 'total' => 1000),
		erp_late_fee_test_left_out($paid, '', '2025-12-31', '2026-01-05', 3),
		'paid late last year'
	);
}

// A foreign-currency invoice: its own currency, at its booked rate.
function test_erp_late_fee_left_out_foreign_currency()
{
	// 1,000.00 USD booked at 30, half paid after 10 days: 10 days on 1,000.00
	// and 20 on 500.00 at 3% a month are 20.00 USD.
	$invoices = array(erp_late_fee_test_invoice(1, 100000, '2025-12-01', array(array('date' => '2025-12-11', 'amount' => 50000)), 3000000));

	pg_assert_same(60000, erp_late_fee_test_left_out($invoices, '', '2025-12-31', '2026-01-05', 3)['total']);
}

// A rate changed meanwhile: the days left out are counted at the rate given,
// as the offered ones are, and days charged at the old rate stay out of it.
function test_erp_late_fee_left_out_after_a_rate_change()
{
	$invoices = array(erp_late_fee_test_invoice(1, 100000, '2025-11-01'));

	pg_assert_same(2000, erp_late_fee_test_left_out($invoices, '2025-12-01', '2025-12-31', '2026-01-05', 2)['total'], 'at 2%');
	pg_assert_same(4000, erp_late_fee_test_left_out($invoices, '2025-12-01', '2025-12-31', '2026-01-05', 4)['total'], 'at 4%');
	pg_assert_same(null, erp_late_fee_test_left_out($invoices, '', '2025-12-31', '2026-01-05', 0), 'switched off');
}

// 29 February is a day like any other, and the day after a charged 28
// February in a leap year.
function test_erp_late_fee_left_out_leap_year()
{
	$invoices = array(erp_late_fee_test_invoice(1, 300000, '2028-02-01'));

	pg_assert_same(
		array('from' => '2028-02-29', 'to' => '2028-12-31', 'total' => 307 * 300),
		erp_late_fee_test_left_out($invoices, '2028-02-28', '2028-12-31', '2029-01-05', 3)
	);
	pg_assert_same('2028-02-29', erp_late_fee_day('2028-02-29'), 'a day of a leap year');
	pg_assert_same('', erp_late_fee_day('2026-02-29'), 'no day of another');
}

// A period that starts after the as-of day: the days named stop there.
function test_erp_late_fee_left_out_stops_at_the_as_of_day()
{
	$invoices = array(erp_late_fee_test_invoice(1, 100000, '2025-12-01'));

	pg_assert_same(
		array('from' => '2025-12-01', 'to' => '2025-12-31', 'total' => 3000),
		erp_late_fee_test_left_out($invoices, '', '2026-03-01', '2025-12-31', 3)
	);
}

// 2026-13-45 has the shape of a date: strtotime() answered false and the
// period started on 1 January 1970, charging every year at once.
function test_erp_late_fee_day_refuses_what_is_no_day()
{
	pg_assert_same('2026-01-05', erp_late_fee_day(' 2026-01-05 '));

	foreach (array('', '2026-13-45', '05.01.2026', '2026-1-5', array('2026-01-05'), null) as $value) {
		pg_assert_same('', erp_late_fee_day($value));
	}
}

// The start the link chose travels from the screen's address through the
// form to the draft, on both screens, and back with a refusal.
function test_erp_late_fee_link_start_reaches_the_draft()
{
	$account = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_erp_account.php');
	pg_assert_contains("erp_late_fee_form(\$account_id, '', '', 'account', 'erp_late_fee_form', '', \$late_fee_from)", $account);

	$letter = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/erp_reconciliation.php');
	pg_assert_contains("'reconciliation', '', \$late_fee_from, 'erp_reconciliation.php?' . \$query)", $letter);

	$post = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/add_erp_late_fee_invoice.php');
	pg_assert_contains("erp_late_fee_draft(\$account_id, (\$take_in !== '') ? \$take_in : ", $post);
	pg_assert_contains("\$back .= '&late_fee_from=' . \$take_in;", $post);
}

// The API names the same days and figure.
function test_erp_late_fee_api_names_the_days_left_out()
{
	$api = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/api_reports.php');

	foreach (array('uncharged_from', 'uncharged_to', 'uncharged_total') as $field) {
		pg_assert_same(3, substr_count($api, "'" . $field . "' =>"), $field . ' in the answer, its schema and the dry run');
	}
}

/**
 * In a home currency without decimals the fee is an amount on an invoice, so
 * each invoice's fee is whole and the fees make the draft's one line.
 */
function test_erp_late_fee_whole_units()
{
	$invoices = array(
		array('id' => 1, 'full_number' => 'A1', 'grand_total' => 1020700, 'grand_total_base' => 1020700, 'effective_due' => '2026-12-31',
			'reductions' => array(array('date' => '2027-02-10', 'amount' => 500000))),
		array('id' => 2, 'full_number' => 'A2', 'grand_total' => 1020700, 'grand_total_base' => 1020700, 'effective_due' => '2027-01-31', 'reductions' => array()),
	);
	$hundredths = erp_late_fee_lines($invoices, '', '2027-03-02', 2);
	$whole = erp_late_fee_lines($invoices, '', '2027-03-02', 2, 100);

	pg_assert_same(array(34842, 20414), array_column($hundredths['lines'], 'fee'), 'a currency with decimals, as before');
	pg_assert_same(array(34800, 20400), array_column($whole['lines'], 'fee'));
	pg_assert_same(array(856800, 1020700), array_column($whole['lines'], 'average'));
	pg_assert_same(55200, $whole['total'], 'the notes add up to the line');

	// The days left out are whole too, and the two parts make the whole.
	$left_out = erp_late_fee_left_out($invoices, '', '2027-01-31', '2027-03-02', 2, 100);
	pg_assert_same($whole['total'], erp_late_fee_lines($invoices, '2027-01-31', '2027-03-02', 2, 100)['total'] + $left_out['total']);

	// Rounded once, on the exact product: 149.4966 is 149, never 149.50 and
	// then 150.
	pg_assert_same(14900, erp_late_fee_for_invoice(747483, '2026-01-01', array(), '', '2026-01-31', 2, 100)['fee']);
	pg_assert_same(15000, erp_late_fee_for_invoice(747500, '2026-01-01', array(), '', '2026-01-31', 2, 100)['fee']);
}

// An invoice in another currency than the home one: its own cents while it is
// worked out, the home currency's unit once it is converted, both ways round.
function test_erp_late_fee_whole_units_foreign_invoice()
{
	// $146.80 at 150.5 is 22,093 yen; 30 days at 2% is $2.94, 442.45 yen.
	$fee = erp_late_fee_for_document(14680, 2209300, '2026-01-01', array(), '', '2026-01-31', 2, 100);
	pg_assert_same(array('fee' => 44200, 'days' => 30, 'average' => 2209300), $fee);

	// 22,093 yen booked as $146.80 in a dollar shop keeps its cents.
	$fee = erp_late_fee_for_document(2209300, 14680, '2026-01-01', array(), '', '2026-01-31', 2, 1);
	pg_assert_same(array('fee' => 294, 'days' => 30, 'average' => 14680), $fee);
}

function test_erp_late_fee_asks_the_home_unit()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/late_fee.php');

	pg_assert_same(4, substr_count($source, "\$as_of, \$result['rate'], \$unit)"), 'the fee without the money held, with it, with the firm\'s own debt too, and the days left out');
	pg_assert_contains('$unit = erp_home_unit();', $source);
}
