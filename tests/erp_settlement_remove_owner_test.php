<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the owner check of erp_settlement_remove()
 * (includes/erp/settlement.php): the invoice and receipt screens name the
 * record an allocation must hang on, and an allocation of another record is
 * refused before anything is written. Run in a PHP process of its own with a
 * fake db layer.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Calls erp_settlement_remove() for allocation 9 (invoice 5, ledger row 70)
// with $owner and returns its answer and whether a transaction was begun.
// The fake transaction refuses to start, so a call that gets that far writes
// nothing either. Null when PHP cannot be started again.
function erp_settlement_remove_owner_test_run($owner, $lock = '')
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgunsettle');

	if ($file === false) {
		return null;
	}

	$script = <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_ERP_ENTRY', true);

$GLOBALS['began'] = false;

function lang($text) { return is_array($text) ? (string) $text['string'] : (string) $text; }

function db_item($sql)
{
	if (strpos($sql, 'FROM erp_settlements s') !== false) {
		return array('id' => 9, 'invoice_id' => 5, 'account_txn_id' => 70, 'amount' => 1000, 'doc_date' => '2026-10-02',
			'source_type' => 'collection', 'currency' => 'TRY', 'status' => 'issued');
	}
	throw new Exception('unexpected db_item: ' . $sql);
}

function erp_lock_refusal($date) { return ($date <= $GLOBALS['lock']) ? 'locked ' . $date : ''; }
function erp_tx_begin() { $GLOBALS['began'] = true; return false; }
function erp_tx_error() { return 'not begun'; }

require $pg_dir . '/includes/erp/settlement.php';

$result = erp_settlement_remove(9, 1, $GLOBALS['owner']);

echo json_encode(array('result' => $result, 'began' => $GLOBALS['began']));
PHP;

	file_put_contents($file, '<?php' . "\n"
		. '$pg_dir = ' . var_export(PG_FUNCTIONS_DIR, true) . ";\n"
		. '$GLOBALS[\'owner\'] = ' . var_export($owner, true) . ";\n"
		. '$GLOBALS[\'lock\'] = ' . var_export($lock, true) . ";\n"
		. $script . "\n");

	$lines = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d error_reporting=-1 ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	@unlink($file);

	$result = json_decode(implode("\n", $lines), true);

	if (($code !== 0) || !is_array($result) || !isset($result['result'])) {
		return array('error' => implode("\n", $lines));
	}

	return $result;
}

// An allocation of another invoice or another receipt is refused before a
// transaction starts: the screen used to remove it, then report it missing.
function test_erp_settlement_remove_refuses_another_owner()
{
	foreach (array(array('invoice_id' => 6), array('account_txn_id' => 71), array('invoice_id' => 5, 'account_txn_id' => 71)) as $owner) {
		$run = erp_settlement_remove_owner_test_run($owner);

		if ($run === null) {
			pg_assert_true(true, 'PHP cannot be started again here');
			return;
		}

		pg_assert_false(isset($run['error']), isset($run['error']) ? $run['error'] : '');
		pg_assert_false($run['result']['success'], 'refused: ' . json_encode($owner));
		pg_assert_same('The allocation could not be found.', $run['result']['error']);
		pg_assert_false($run['began'], 'nothing written: ' . json_encode($owner));
	}
}

// The record's own allocation, or no owner named (the order flow), goes on
// to the removal.
function test_erp_settlement_remove_goes_on_for_its_owner()
{
	foreach (array(array('invoice_id' => 5), array('account_txn_id' => 70), array()) as $owner) {
		$run = erp_settlement_remove_owner_test_run($owner);

		if ($run === null) {
			pg_assert_true(true, 'PHP cannot be started again here');
			return;
		}

		pg_assert_false(isset($run['error']), isset($run['error']) ? $run['error'] : '');
		pg_assert_true($run['began'], 'reaches the transaction: ' . json_encode($owner));
	}
}

// An allocation dated inside the locked books stays, whoever asks; the day
// after the lock it goes.
function test_erp_settlement_remove_keeps_to_the_period_lock()
{
	foreach (array('2026-10-31' => false, '2026-10-02' => false, '2026-10-01' => true) as $lock => $goes) {
		$run = erp_settlement_remove_owner_test_run(array(), $lock);

		if ($run === null) {
			pg_assert_true(true, 'PHP cannot be started again here');
			return;
		}

		pg_assert_false(isset($run['error']), isset($run['error']) ? $run['error'] : '');
		pg_assert_same($goes, $run['began'], 'locked up to ' . $lock);
		pg_assert_same($goes ? 'not begun' : 'locked 2026-10-02', $run['result']['error']);
	}
}

// The order card asks the lock before the provider lets the document go.
function test_erp_order_cancel_asks_the_lock_before_the_provider()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/order_flow.php');
	$step = substr($source, strpos($source, "case 'invoice_cancel':"));
	$asked = strpos($step, 'erp_invoice_settlements_lock_refusal($cancel_id)');

	pg_assert_true($asked !== false, 'the lock is asked');
	pg_assert_true($asked < strpos($step, 'erp_edoc_invoice_provider_cancel('), 'before the provider');
}

// Both screens draw the button disabled with the reason under the table.
function test_erp_settlement_remove_button_is_disabled_when_locked()
{
	pg_assert_contains('disabled aria-describedby="erp_unsettle_locked"', (string) file_get_contents(PG_FUNCTIONS_DIR . '/erp_receipt.php'));
	pg_assert_contains("aria-describedby=\"' . h(\$locked_id)", (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_erp_invoice.php'));
}

// Both screens name their record.
function test_erp_settlement_remove_screens_name_the_owner()
{
	pg_assert_contains("array('invoice_id' => \$invoice_id)", (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_erp_invoice.php'));
	pg_assert_contains("array('account_txn_id' => \$ledger_id)", (string) file_get_contents(PG_FUNCTIONS_DIR . '/erp_receipt.php'));
}
