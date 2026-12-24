<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for two documents posted to one account at the same moment
 * (includes/erp/ledger.php, erp_lock_rows() and erp_account_post();
 * includes/erp/cash.php, erp_cash_post()). The movement was written first and
 * the account locked after it, so two requests each held a new row the other
 * had to read and one was refused with a deadlock. The account and the till
 * are now locked before the movement, and every step takes its locks in one
 * order. Run in a PHP process of its own with a fake database.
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

// Runs $code against ledger.php and cash.php. fake_query() stands for the
// database: it keeps each statement in $GLOBALS['sql'] and fails a locking
// read with the error number in $GLOBALS['fail']. Returns what $code left in
// $out, or null when PHP cannot be started again.
function erp_lock_order_test_run($code)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pglockorder');

	if ($file === false) {
		return null;
	}

	// The two files call mysqli directly; the calls are pointed at the fakes.
	$script = <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_ERP_ENTRY', true);

$GLOBALS['sql'] = array();
$GLOBALS['fail'] = 0;

function lang($text) { return is_array($text) ? (string) $text['string'] : (string) $text; }
function escape($value) { return addslashes((string) $value); }
function erp_lock_refusal($date) { return ''; }
function erp_lock_refused($message) { $GLOBALS['_erp_refusal'] = (string) $message; }
function erp_base_currency() { return 'TRY'; }
function erp_rate_text($rate) { return (string) $rate; }
function fake_query($con, $sql)
{
	$GLOBALS['sql'][] = trim(preg_replace('/\s+/', ' ', $sql));
	return !(($GLOBALS['fail'] > 0) && (strpos($sql, 'FOR UPDATE') !== false));
}
function fake_errno($con) { return $GLOBALS['fail']; }
function fake_error($con) { return 'database error ' . $GLOBALS['fail']; }
function fake_insert_id($con) { return 9; }

class db { public static $con = true; }

foreach (array('ledger', 'cash') as $name) {
	$source = (string) file_get_contents($pg_dir . '/includes/erp/' . $name . '.php');
	eval('?>' . preg_replace('/\bmysqli_(query|errno|error|insert_id)\(/', 'fake_$1(', $source));
}

$out = null;
PHP;

	file_put_contents($file, '<?php' . "\n"
		. '$pg_dir = ' . var_export(PG_FUNCTIONS_DIR, true) . ";\n"
		. $script . "\n" . $code . "\n" . 'echo json_encode(array(\'out\' => $out, \'sql\' => $GLOBALS[\'sql\']));' . "\n");

	$lines = array();
	$status = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d error_reporting=-1 ' . escapeshellarg($file) . ' 2>&1', $lines, $status);
	@unlink($file);

	$result = json_decode(implode("\n", $lines), true);

	if (($status !== 0) || !is_array($result)) {
		return array('error' => implode("\n", $lines), 'out' => null, 'sql' => array());
	}

	return $result;
}

// The body of a function in a file of includes/erp/.
function erp_lock_order_test_body($file, $function)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/' . $file);
	$start = strpos($source, 'function ' . $function . '(');
	$end = strpos($source, "\n}\n", $start);

	return substr($source, $start, $end - $start);
}

// Each piece is in the body, one after the other.
function erp_lock_order_test_follow($body, array $pieces, $what)
{
	$at = -1;

	foreach ($pieces as $piece) {
		$next = strpos($body, $piece, $at + 1);
		pg_assert_true($next !== false, $what . ': ' . $piece);

		if ($next === false) {
			return;
		}

		$at = $next;
	}
}

function test_erp_lock_order_account_before_its_movement()
{
	$run = erp_lock_order_test_run('$out = erp_account_post(array("account_id" => 7, "amount" => 100, "doc_date" => "2026-12-01"));');

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_false(isset($run['error']), isset($run['error']) ? $run['error'] : '');
	pg_assert_same(9, $run['out']);
	pg_assert_same('SELECT id FROM erp_accounts WHERE id IN (7) ORDER BY id FOR UPDATE', $run['sql'][0] ?? '');
	pg_assert_contains('INSERT INTO erp_account_transactions', $run['sql'][1] ?? '');
}

function test_erp_lock_order_till_before_its_movement()
{
	$run = erp_lock_order_test_run('$out = erp_cash_post(array("cash_account_id" => 3, "amount" => 100, "doc_date" => "2026-12-01"));');

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_false(isset($run['error']), isset($run['error']) ? $run['error'] : '');
	pg_assert_same('SELECT id FROM erp_cash_accounts WHERE id IN (3) ORDER BY id FOR UPDATE', $run['sql'][0] ?? '');
	pg_assert_contains('INSERT INTO erp_cash_transactions', $run['sql'][1] ?? '');
}

// Two rows are locked by id, whichever way round they were given; nothing
// is asked for no row.
function test_erp_lock_order_rows_by_id()
{
	$run = erp_lock_order_test_run('$out = array(erp_lock_rows("erp_cash_accounts", array("9", 0, 4, 9)), erp_lock_rows("erp_invoices", array(0)));');

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_false(isset($run['error']), isset($run['error']) ? $run['error'] : '');
	pg_assert_same(array(true, true), $run['out']);
	pg_assert_same(array('SELECT id FROM erp_cash_accounts WHERE id IN (4,9) ORDER BY id FOR UPDATE'), $run['sql']);
}

// The wait ran out: no movement is written, and the caller has a sentence to
// show. Another failure keeps the database's own words.
function test_erp_lock_order_wait_ran_out()
{
	foreach (array(1205 => 'still being saved', 1146 => 'database error 1146') as $errno => $words) {
		$run = erp_lock_order_test_run('$GLOBALS["fail"] = ' . $errno . ';
			$out = array(erp_account_post(array("account_id" => 7, "amount" => 100, "doc_date" => "2026-12-01")), erp_db_error());');

		if ($run === null) {
			pg_assert_true(true, 'PHP cannot be started again here');
			return;
		}

		pg_assert_false(isset($run['error']), isset($run['error']) ? $run['error'] : '');
		pg_assert_same(false, $run['out'][0] ?? null);
		pg_assert_contains($words, (string) ($run['out'][1] ?? ''));
		pg_assert_same(1, count($run['sql']), 'nothing is written');
	}
}

// The balances read their own rows only: a scan of the whole table would lock
// the movements of other accounts and tills.
function test_erp_lock_order_balances_name_their_index()
{
	pg_assert_same(2, substr_count(erp_lock_order_test_body('ledger.php', 'erp_account_refresh_balance'), 'erp_account_transactions FORCE INDEX (idx_statement)'));
	pg_assert_contains('erp_cash_transactions FORCE INDEX (idx_book)', erp_lock_order_test_body('cash.php', 'erp_cash_refresh_balance'));
}

// Tills, then invoices, then the account, in every step that takes more than
// one of them.
function test_erp_lock_order_in_each_step()
{
	$till = "erp_lock_rows('erp_cash_accounts'";
	$invoice = "erp_lock_rows('erp_invoices'";
	$begin = 'erp_tx_begin()';

	erp_lock_order_test_follow(erp_lock_order_test_body('cash.php', 'erp_post_receipt'),
		array($begin, $till, $invoice, 'erp_till_outflow_refusal(', 'erp_cash_post(', 'erp_account_post('), 'receipt');
	erp_lock_order_test_follow(erp_lock_order_test_body('cash.php', 'erp_post_transfer'),
		array($begin, $till . ', array($from_id, $to_id))', 'erp_till_outflow_refusal(', 'erp_cash_post('), 'transfer');
	erp_lock_order_test_follow(erp_lock_order_test_body('cash.php', 'erp_receipt_cancel'),
		array('erp_txn_settlements(', $begin, $till, 'FOR UPDATE', $invoice, 'erp_txn_unsettle_all(', 'erp_account_post('), 'receipt cancel');
	erp_lock_order_test_follow(erp_lock_order_test_body('cash.php', 'erp_txn_unsettle_all'),
		array($invoice, 'DELETE FROM erp_settlements'), 'allocations taken off');
	erp_lock_order_test_follow(erp_lock_order_test_body('settlement.php', 'erp_settlement_remove'),
		array($begin, $invoice, 'erp_unsettle('), 'allocation removed');
	erp_lock_order_test_follow(erp_lock_order_test_body('returns.php', 'erp_invoice_cancel'),
		array($begin, $invoice, "'parent_invoice_id'", 'FOR UPDATE', 'erp_account_post('), 'invoice cancel');
	erp_lock_order_test_follow(erp_lock_order_test_body('cheques.php', 'erp_cheque_step'),
		array('erp_txn_settlements(', $begin, 'FOR UPDATE', $till, $invoice, 'erp_post_transfer(', 'erp_post_receipt('), 'cheque step');
	erp_lock_order_test_follow(erp_lock_order_test_body('bank_import.php', 'erp_bank_line_record'),
		array($begin, $till, $invoice, 'FOR UPDATE', 'erp_bank_line_post('), 'bank line');
}

// A locking read that finds no reversal locks the gap it would go into, and
// two cancels in different tills wait for each other there.
function test_erp_lock_order_reversal_read_without_a_lock()
{
	foreach (array(array('cash.php', 'erp_receipt_cancel'), array('settlement.php', 'erp_settlement_allocate')) as $place) {
		$body = erp_lock_order_test_body($place[0], $place[1]);
		$from = strpos($body, "WHERE doc_type = 'cancel'");
		pg_assert_true($from !== false, $place[1]);
		pg_assert_false(strpos(substr($body, (int) $from, 90), 'FOR UPDATE') !== false, $place[1]);
	}
}

// The exchange difference is on the balance even where nothing else posts.
function test_erp_lock_order_fx_difference_refreshes_the_balance()
{
	foreach (array('erp_fx_post_difference', 'erp_fx_reverse_entries', 'erp_fx_square_write') as $function) {
		erp_lock_order_test_follow(erp_lock_order_test_body('fx.php', $function),
			array('erp_account_post(', 'erp_account_refresh_balance('), $function);
	}
}
