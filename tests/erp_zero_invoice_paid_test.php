<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an issued invoice of 0 (a guarantee repair, a part given free):
 * it owes nothing, so the status rule (erp_invoice_paid_status(),
 * includes/erp/settlement.php) reads it as paid from its issue, dated by the
 * invoice's own date, while a fully returned invoice still needs money to be
 * paid.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/settlement.php');

// The body of a function in an ERP file, up to its closing brace.
function erp_zero_invoice_paid_test_body($file, $function)
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));
	$from = strpos($source, 'function ' . $function . '(');

	if ($from === false) {
		return '';
	}

	$to = strpos($source, "\n}\n", $from);

	return substr($source, $from, (($to === false) ? strlen($source) : $to) - $from);
}

function test_erp_zero_invoice_paid_status_rule()
{
	pg_assert_same('paid', erp_invoice_paid_status(0, 0, 0), 'a total of 0 owes nothing');
	pg_assert_same('issued', erp_invoice_paid_status(0, 11800, 11800), 'a positive total unpaid');
	pg_assert_same('partially_paid', erp_invoice_paid_status(5000, 11800, 11800), 'paid in part');
	pg_assert_same('paid', erp_invoice_paid_status(11800, 11800, 11800), 'paid in full');
	pg_assert_same('issued', erp_invoice_paid_status(0, 0, 11800), 'returned in full and never collected on');
	pg_assert_same('issued', erp_invoice_paid_status(0, 6800, 11800), 'returned in part, unpaid');
	pg_assert_same('paid', erp_invoice_paid_status(6800, 6800, 11800), 'returned in part, the rest collected');
	pg_assert_same('issued', erp_invoice_paid_status(0, 0), 'a caller that names no total keeps the rule of the money');
}

function test_erp_zero_invoice_paid_at_issue()
{
	pg_assert_same(array('status' => 'paid', 'payment_date' => '2026-12-10'), erp_invoice_issue_state(0, '2026-12-10', '0000-00-00'), 'dated by the invoice itself');
	pg_assert_same(array('status' => 'paid', 'payment_date' => '2026-12-10'), erp_invoice_issue_state('0', '2026-12-10', ''), 'no date is an empty one too');
	pg_assert_same(array('status' => 'paid', 'payment_date' => '2026-12-08'), erp_invoice_issue_state(0, '2026-12-10', '2026-12-08'), 'a date it states is kept');
	pg_assert_same(array('status' => 'issued', 'payment_date' => '0000-00-00'), erp_invoice_issue_state(11800, '2026-12-10', '0000-00-00'), 'an unpaid sale has none');
	pg_assert_same(array('status' => 'issued', 'payment_date' => '2026-12-08'), erp_invoice_issue_state(11800, '2026-12-10', '2026-12-08'), 'and keeps the one its order gave it');
}

// The rule has to reach the stored status: both writers store it and the
// refresh hands the total over.
function test_erp_zero_invoice_paid_is_stored()
{
	$writer = erp_zero_invoice_paid_test_body('includes/erp/order_bridge.php', 'erp_invoice_from_order_locked');
	pg_assert_contains('erp_invoice_issue_state(', $writer, 'an order\'s invoice');
	pg_assert_same(false, strpos($writer, "status = 'issued'"), 'no status of its own');

	$typed = erp_zero_invoice_paid_test_body('includes/erp/invoice_manual.php', 'erp_invoice_issue');
	pg_assert_contains('erp_invoice_issue_state(', $typed, 'a typed invoice');
	pg_assert_same(false, strpos($typed, "status = 'issued'"), 'no status of its own either');

	$refresh = erp_zero_invoice_paid_test_body('includes/erp/settlement.php', 'erp_invoice_refresh_paid');
	pg_assert_contains("erp_invoice_paid_status(\$paid, \$due, (int) \$invoice['grand_total'])", $refresh, 'the refresh');
}

// The daily job's one UPDATE, run on SQLite: the rows it takes and the rows
// it leaves, among them the invoice a return brought down to 0.
function test_erp_zero_invoices_settle_rows()
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return;
	}

	$pdo = new PDO('sqlite::memory:');
	$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$pdo->exec('CREATE TABLE erp_invoices (id INTEGER, doc_type TEXT, parent_invoice_id INTEGER, status TEXT, grand_total INTEGER, paid_total INTEGER, issue_date TEXT, payment_date TEXT, updated_at INTEGER)');
	$pdo->exec("INSERT INTO erp_invoices VALUES
		(1, 'invoice', 0, 'issued', 0, 0, '2026-12-10', '0000-00-00', 5),
		(2, 'invoice', 0, 'issued', 0, 0, '2026-12-10', '2026-12-08', 5),
		(3, 'invoice', 0, 'draft', 0, 0, '2026-12-10', '0000-00-00', 5),
		(4, 'invoice', 0, 'cancelled', 0, 0, '2026-12-10', '0000-00-00', 5),
		(5, 'invoice', 0, 'issued', 11800, 0, '2026-12-10', '0000-00-00', 5),
		(6, 'invoice', 0, 'partially_paid', 11800, 5000, '2026-12-10', '0000-00-00', 5),
		(7, 'invoice', 0, 'issued', 9900, 0, '2026-12-10', '0000-00-00', 5),
		(8, 'return', 7, 'issued', 9900, 0, '2026-12-11', '0000-00-00', 5),
		(9, 'return', 1, 'issued', 0, 0, '2026-12-11', '0000-00-00', 5),
		(10, 'invoice', 0, 'paid', 0, 0, '2026-12-10', '2026-12-10', 5)");
	$before = $pdo->query('SELECT * FROM erp_invoices WHERE id > 2 ORDER BY id')->fetchAll(PDO::FETCH_NUM);

	pg_assert_same(2, $pdo->exec(erp_zero_invoices_settle_sql(1766500000)), 'only the two issued invoices of 0');

	$taken = array();
	foreach ($pdo->query('SELECT status, paid_total, payment_date, updated_at FROM erp_invoices WHERE id < 3 ORDER BY id')->fetchAll(PDO::FETCH_NUM) as $row) {
		$taken[] = implode(' ', $row);
	}

	pg_assert_same(array('paid 0 2026-12-10 1766500000', 'paid 0 2026-12-08 1766500000'), $taken, 'dated by the invoice, a stated date kept, updated_at moved');
	pg_assert_same($before, $pdo->query('SELECT * FROM erp_invoices WHERE id > 2 ORDER BY id')->fetchAll(PDO::FETCH_NUM), 'every other row is left as it was');
	pg_assert_same(0, $pdo->exec(erp_zero_invoices_settle_sql(1766500000)), 'a second run finds none');
}

// The job runs it and its log line says how many it changed.
function test_erp_zero_invoices_settle_in_the_job()
{
	$job = (string) file_get_contents(PG_FUNCTIONS_DIR . '/erp_overdue_job.php');
	pg_assert_contains('$zero_invoices = erp_zero_invoices_settle();', $job, 'the daily job runs it');
	pg_assert_contains("'vars' => array(\$zero_invoices)", $job, 'the log line carries the count');
}
