<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A bank statement line whose payment was cancelled and entered again on the
 * right account goes to the new movement (includes/erp/bank_import.php): it
 * went back to the open lines and the money was recorded twice.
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

function erp_bank_line_entered_again_run($movement)
{
	return pg_test_php_run('$movement = ' . (int) $movement . ";\n" . <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_ERP_ENTRY', true);
function lang($text) { return is_array($text) ? (string) $text['string'] : (string) $text; }
function escape($value) { return (string) $value; }
$GLOBALS['asked'] = '';
$GLOBALS['written'] = array();
function db_value($sql) { $GLOBALS['asked'] = $sql; return $GLOBALS['movement']; }
function db($sql) { $GLOBALS['written'][] = $sql; return true; }

require $pg_dir . '/includes/erp/bank_import.php';

echo json_encode(array(
	'cash_id' => erp_bank_line_rematch(array('id' => 3, 'cash_account_id' => 1, 'doc_date' => '2026-12-08', 'amount' => -7777)),
	'asked' => $GLOBALS['asked'],
	'written' => $GLOBALS['written'],
));
PHP
	);
}

function test_erp_bank_line_goes_to_the_payment_entered_again()
{
	$run = erp_bank_line_entered_again_run(8);

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_same(8, $run['cash_id'] ?? null, json_encode($run));
	pg_assert_contains("t.direction = 'out'", $run['asked']);
	pg_assert_contains("t.amount = '7777'", $run['asked']);
	pg_assert_contains("t.doc_type <> 'cancel'", $run['asked'], 'a cancel is no payment');
	pg_assert_contains("r.doc_type = 'cancel' AND r.doc_id = t.id", $run['asked'], 'nor is a cancelled one');
	pg_assert_same(1, count($run['written']));
	pg_assert_contains("status = 'matched', cash_id = '8' WHERE id = '3'", $run['written'][0]);
}

function test_erp_bank_line_without_another_payment_stays_open()
{
	$run = erp_bank_line_entered_again_run(0);

	if ($run !== null) {
		pg_assert_same(0, $run['cash_id'] ?? null, json_encode($run));
		pg_assert_same(array(), $run['written']);
	}
}

// Only a cancelled movement is looked for again: "Not this movement" on a
// standing one would find the same movement. The screen says which it is.
function test_erp_bank_line_only_a_cancelled_movement_is_replaced()
{
	$import = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/bank_import.php');
	$unmatch = substr($import, (int) strpos($import, 'function erp_bank_line_unmatch('), 1500);

	pg_assert_contains("((int) \$line['cancelled'] === 1)) {\n        erp_bank_line_rematch(\$line);", $unmatch);

	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/erp_bank_statement.php');

	pg_assert_contains("lang('The movement was cancelled, but the books have another one of this amount.')", $screen);
	pg_assert_contains("\$entered_again ? lang('Match it')", $screen);
}
