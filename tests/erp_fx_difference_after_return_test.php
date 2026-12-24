<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The exchange difference of a foreign-currency invoice that was paid, then
 * partly given back, and loses one of its payments while its returns still
 * cover it (includes/erp/settlement.php, includes/erp/fx.php). Run in a PHP
 * process of its own with a fake db layer.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/php_run.php');

// 100.00 EUR bought at 1.10, 60.00 sent back, one payment of 50.00 at 1.12
// left. $standing is the difference on the account. Returns what was posted.
// The second payment is of 20 November, the return of 1 December; $left is the
// day the movement behind the removal was turned round, '' for none.
function erp_fx_difference_after_return_run($standing, $auto = 1, $left = '', $lock = '')
{
	return pg_test_php_run('$standing = ' . (int) $standing . '; define("ERP_FX_ENABLED", 1); define("ERP_FX_AUTO_DIFF", ' . (int) $auto . '); $left = ' . var_export($left, true) . '; $lock = ' . var_export($lock, true) . ";\n" . <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_ERP_ENTRY', true);
define('BASE_CURRENCY_CODE', 'USD');
function lang($text) { return is_array($text) ? (string) $text['string'] : (string) $text; }
function escape($value) { return (string) $value; }
function erp_lock_date() { return $GLOBALS['lock']; }

function db_value($sql)
{
	if (strpos($sql, 'SELECT exchange_rate') === 0) { return '1.10000000'; }
	if (strpos($sql, 'SELECT status') === 0) { return 'paid'; }
	if (strpos($sql, 'SELECT COUNT(*) FROM erp_settlements') === 0) { return 0; }
	if (strpos($sql, "d.kind = 'fx_diff'") !== false) { return $GLOBALS['standing'] ? 1 : 0; }
	throw new Exception('unexpected db_value: ' . $sql);
}
function db_item($sql)
{
	if (strpos($sql, 'FROM erp_settlements') !== false) { return array('amount' => 5000, 'base' => 5600); }
	if (strpos($sql, 'WHERE parent_invoice_id') !== false) { return array('amount' => 6000, 'base' => 6600); }
	if (strpos($sql, 'SELECT issue_date') === 0) { return array('issue_date' => '2026-11-10', 'grand_total' => 10000); }
	if (strpos($sql, 'SELECT grand_total') === 0) { return array('grand_total' => 10000, 'grand_total_base' => 11000, 'exchange_rate' => '1.10000000'); }
	if (strpos($sql, 'COUNT(*) AS movements') !== false) { return array('movements' => $GLOBALS['standing'] ? 1 : 0, 'amount' => $GLOBALS['standing']); }
	if (strpos($sql, 'SELECT id, account_id') === 0) { return array('id' => 4, 'account_id' => 2, 'direction' => 'purchase', 'currency' => 'EUR', 'full_number' => 'A4'); }
	throw new Exception('unexpected db_item: ' . $sql);
}
function db_items($sql)
{
	if (strpos($sql, "s.doc_type = 'fx_square'") !== false) { return array(); }
	if (strpos($sql, 'UNION ALL') !== false) { return array(array('doc_date' => '2026-11-12', 'amount' => 5000), array('doc_date' => '2026-12-01', 'amount' => 6000)); }
	return array(array('id' => 7, 'doc_date' => '2026-12-05', 'account_id' => 2, 'direction' => 'credit', 'amount' => $GLOBALS['standing'], 'amount_base' => $GLOBALS['standing'], 'currency' => 'USD', 'description' => ''));
}
$GLOBALS['posted'] = array();
function erp_account_post($movement)
{
	$GLOBALS['posted'][] = $movement['doc_type'] . ' ' . $movement['direction'] . ' ' . $movement['amount_base'] . ' ' . $movement['doc_date'];
	if ($movement['doc_type'] === 'cancel') { $GLOBALS['standing'] = 0; }
	return 1;
}
function erp_account_refresh_balance($id) { return true; }

require $pg_dir . '/includes/erp/money.php';
require $pg_dir . '/includes/erp/fx.php';
require $pg_dir . '/includes/erp/settlement.php';

echo json_encode(array('ok' => erp_settlement_after_reopen(4, 'EUR', 1, $left), 'posted' => $GLOBALS['posted']));
PHP
	);
}

// The closing posted 3.50 for both payments. The one left carries 1.00: its
// 56.00 against 44.00 still owed and 11.00 the supplier gives back.
function test_erp_fx_difference_follows_the_payments_left()
{
	$run = erp_fx_difference_after_return_run(350);

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_same(array('ok' => true, 'posted' => array('cancel debit 350 2026-12-05', 'fx_diff credit 100 2026-12-01')), $run,
		'an allocation removed: off its own day, written again on the day the return closed the invoice');

	pg_assert_same(array('ok' => true, 'posted' => array('cancel debit 350 2026-12-20', 'fx_diff credit 100 2026-12-20')),
		erp_fx_difference_after_return_run(350, 1, '2026-12-20'), 'a receipt cancelled: the old one stood until then');

	pg_assert_same(array('ok' => true, 'posted' => array('cancel debit 350 2027-01-01', 'fx_diff credit 100 2027-01-01')),
		erp_fx_difference_after_return_run(350, 1, '', '2026-12-31'), 'the period is locked: the first open day');
}

function test_erp_fx_difference_that_still_holds_is_left()
{
	$run = erp_fx_difference_after_return_run(100);

	if ($run !== null) {
		pg_assert_same(array('ok' => true, 'posted' => array()), $run);
	}

	// Kept by hand, with none on the account: none is posted.
	$run = erp_fx_difference_after_return_run(0, 0);

	if ($run !== null) {
		pg_assert_same(array('ok' => true, 'posted' => array()), $run);
	}
}
