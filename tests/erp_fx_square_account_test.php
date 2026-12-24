<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An ERP account kept in a foreign currency that comes to zero in it: what is
 * left in the home currency is written as an exchange difference when the
 * posting commits, once, and goes with the movement it was written for
 * (includes/erp/fx.php, includes/erp/ledger.php). The commit runs in a PHP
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

if (!defined('PG_ERP_ENTRY')) {
	define('PG_ERP_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/fx.php');

// One posting on a euro account of a dollar store, run to the settling step
// of its commit. Returns what it wrote.
function erp_fx_square_account_run($case)
{
	return pg_test_php_run('$case = ' . var_export($case + array(
		'auto' => 1, 'currency' => 'EUR', 'balance_fc' => 0, 'base' => 20, 'before' => 0, 'moved' => true, 'date' => '2026-12-10',
	), true) . ";\n" . <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_ERP_ENTRY', true);
define('BASE_CURRENCY_CODE', 'USD');
define('ERP_FX_ENABLED', 1);
define('ERP_FX_AUTO_DIFF', $case['auto']);
function lang($text) { return is_array($text) ? (string) $text['string'] : (string) $text; }
function escape($value) { return (string) $value; }
function db_value($sql) { return 0; }
function db_items($sql) { return array(); }
function db_item($sql)
{
	global $case;

	if (strpos($sql, 'FROM erp_accounts') !== false) {
		return array('id' => 2, 'currency' => $case['currency'], 'balance_fc' => $case['balance_fc']);
	}

	return array('amount' => $case['balance_fc'], 'last_id' => 7, 'last_date' => $case['date'],
		'base' => (strpos($sql, 't.id NOT IN (7)') !== false) ? $case['before'] : $case['base']);
}
$GLOBALS['posted'] = array();
function erp_account_post($movement)
{
	$GLOBALS['posted'][] = $movement['kind'] . ' ' . $movement['doc_type'] . ' ' . $movement['doc_id'] . ' ' . $movement['direction'] . ' ' . $movement['amount_base']
		. ' ' . (($movement['doc_date'] === date('Y-m-d')) ? 'today' : $movement['doc_date']);
	return 8;
}
function erp_account_refresh_balance($id) { return true; }

require $pg_dir . '/includes/erp/money.php';
require $pg_dir . '/includes/erp/fx.php';

$GLOBALS['_erp_tx_withdrawn'] = array();
$GLOBALS['_erp_tx_moves'] = array(2 => array(7 => array('currency' => $case['moved'] ? 'EUR' : 'USD', 'kind' => 'collection',
	'doc_type' => 'collection', 'doc_id' => 5, 'reverses' => 0, 'created_by' => 1)));

echo json_encode(array('ok' => erp_fx_square_settle(), 'posted' => $GLOBALS['posted']));
PHP
	);
}

function test_erp_fx_square_account_writes_what_is_left_on_the_day_of_the_move()
{
	$run = erp_fx_square_account_run(array('base' => 20));

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_same(array('ok' => true, 'posted' => array('fx_diff fx_square 7 credit 20 2026-12-10')), $run, 'they owe: a credit clears it');
	pg_assert_same(array('ok' => true, 'posted' => array('fx_diff fx_square 7 debit 20 2026-12-10')), erp_fx_square_account_run(array('base' => -20)), 'we owe: a debit');
}

function test_erp_fx_square_account_leaves_the_others_alone()
{
	$none = array('ok' => true, 'posted' => array());

	foreach (array(
		'still open in its own currency' => array('balance_fc' => 500),
		'nothing left' => array('base' => 0),
		'kept in the home currency' => array('currency' => 'USD'),
		'differences kept by hand' => array('auto' => 0),
		'an old one the posting did not move' => array('moved' => false, 'before' => 20),
	) as $why => $case) {
		$run = erp_fx_square_account_run($case);

		if ($run !== null) {
			pg_assert_same($none, $run, $why);
		}
	}

	$run = erp_fx_square_account_run(array('moved' => false, 'before' => 0));

	if ($run !== null) {
		pg_assert_same(array('ok' => true, 'posted' => array('fx_diff fx_square 7 credit 20 today')), $run, 'an allocation removed from a square account');
	}
}

function test_erp_fx_square_holds_an_invoice_only_while_nothing_it_counted_changed()
{
	$square = function ($id, $reversal_id = 0) { return array('id' => $id, 'reversal_id' => $reversal_id, 'doc_type' => 'fx_square'); };
	$own = function ($id, $reversal_id) { return array('id' => $id, 'reversal_id' => $reversal_id, 'doc_type' => 'fx_diff'); };

	pg_assert_true(erp_fx_square_holds(array($square(10)), 9), 'all of it was on the account');
	pg_assert_true(!erp_fx_square_holds(array($square(10)), 11), 'money that came later');
	pg_assert_true(!erp_fx_square_holds(array($square(10)), 0), 'an invoice with no movement');
	pg_assert_true(!erp_fx_square_holds(array($square(10, 12)), 9), 'reversed');
	pg_assert_true(!erp_fx_square_holds(array($square(10, 30), $square(20)), 9), 'the later one was worked out with the first in place');
	pg_assert_true(erp_fx_square_holds(array($square(10, 15), $square(20)), 9), 'the later one counted it after the first had gone');
	pg_assert_true(erp_fx_square_holds(array($square(10), $square(20, 30)), 9), 'a later one going changes nothing for the first');
	pg_assert_true(!erp_fx_square_holds(array($own(8, 30), $square(20)), 7), 'its own difference was counted, then reversed');
	pg_assert_true(erp_fx_square_holds(array($own(8, 15), $square(20)), 7), 'reversed before the account was square');
}

function test_erp_fx_square_of_finds_the_difference_a_movement_was_counted_in()
{
	// Two runs to zero: 1..2 and 4..6; the differences are keyed on 2 and 6.
	$moves = array(
		array('id' => 1, 'amount' => 100), array('id' => 2, 'amount' => -100),
		array('id' => 4, 'amount' => 50), array('id' => 5, 'amount' => 50), array('id' => 6, 'amount' => -100),
	);

	pg_assert_same(2, erp_fx_square_of($moves, array(2, 6), 1));
	pg_assert_same(2, erp_fx_square_of($moves, array(2, 6), 2));
	pg_assert_same(6, erp_fx_square_of($moves, array(6), 4));
	pg_assert_same(6, erp_fx_square_of($moves, array(6), 6));
	pg_assert_same(0, erp_fx_square_of($moves, array(6), 1), 'the account was square before that run began');
	pg_assert_same(0, erp_fx_square_of($moves, array(2), 5), 'a movement after it');
}

function test_erp_fx_square_settles_inside_the_commit()
{
	$ledger = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/ledger.php');
	$commit = substr($ledger, strpos($ledger, 'function erp_tx_commit('), 700);

	pg_assert_true(strpos($commit, 'erp_fx_square_settle()') < strpos($commit, 'mysqli_commit('), 'before the commit, so a refusal rolls all of it back');
	pg_assert_contains("\$GLOBALS['_erp_tx_withdrawn'][] = (int) \$ledger_id;", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/cash.php'),
		'a cancelled receipt and a bounced cheque name the movement they withdraw');
}

// A form inside a form is dropped: both buttons of the Balance card stand in
// the account form and name a form printed after it.
function test_erp_account_balance_card_buttons_send_their_own_forms()
{
	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_erp_account.php');
	$form = substr($screen, strpos($screen, '<form name="form" id="erp_account_form"'));
	$inside = substr($form, 10, strpos($form, '</form>') - 10);

	pg_assert_true(strpos($inside, '<form') === false, 'no form inside the account form');
	pg_assert_contains('$output_fx_square_form . $output_late_fee_form', substr($form, strpos($form, '</form>'), 80));
	pg_assert_contains('form="erp_fx_square_form"', $screen);
	pg_assert_contains("erp_late_fee_panel(\$account, '', '', 'account', 'erp_late_fee_form', \$late_fee_from)", $screen);
}
