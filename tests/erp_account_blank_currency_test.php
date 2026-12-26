<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an ERP account with no currency stored: it is kept in the base
 * currency (erp_account_own_currency() in includes/erp/fx.php), takes a
 * posting, and no save writes an empty currency.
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

function erp_account_blank_currency_run($steps)
{
	return pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_ERP_ENTRY', true);
define('BASE_CURRENCY_CODE', 'GBP');
define('ERP_FX_ENABLED', 1);
class db { public static $con = null; }
$stored = array(3 => '', 4 => ' ', 5 => 'eur');
$asked = array();
function lang($text) { return is_array($text) ? $text['string'] : (string) $text; }
function escape($value) { return str_replace("'", "''", (string) $value); }
function db_value($sql) { return preg_match("/^SELECT currency FROM erp_accounts WHERE id = '(\d+)'/", $sql, $m) ? ($GLOBALS['stored'][(int) $m[1]] ?? null) : null; }
function db_item($sql) { return array('id' => 3, 'currency' => '', 'balance_fc' => 0); }
function db_items($sql) { return array(); }
function erp_query($sql) { $GLOBALS['asked'][] = $sql; return true; }
require $pg_dir . '/includes/erp/fx.php';
// The ledger with its writes kept instead of sent.
eval(str_replace('function erp_query(', 'function real_erp_query(', preg_replace('/^<\?php/', '', (string) file_get_contents($pg_dir . '/includes/erp/ledger.php'))));
require $pg_dir . '/includes/erp/accounts.php';
$answers = array();

PHP
	. $steps . "\necho json_encode(\$answers);");
}

function test_erp_account_blank_currency_is_the_base()
{
	$run = erp_account_blank_currency_run('foreach (array("", "  ", null, " eur ", "GBP") as $code) { $answers[] = erp_account_own_currency($code); }');

	if ($run === null) {
		return;
	}

	pg_assert_same(array('GBP', 'GBP', 'GBP', 'EUR', 'GBP'), $run);
}

// Every receipt, invoice and bank statement line ends here. A blank code
// answered false, so the posting was taken back with no reason to show.
function test_erp_account_blank_currency_takes_a_posting()
{
	$run = erp_account_blank_currency_run('foreach (array(3, 4, 5, 6) as $id) {
		$asked = array();
		$done = erp_account_refresh_balance($id);
		$answers[$id] = array($done, preg_match("/ AND currency = \'(\w*)\'/", implode("", $asked), $m) ? $m[1] : "");
	}');

	if ($run === null) {
		return;
	}

	pg_assert_same(array(
		3 => array(true, 'GBP'),
		4 => array(true, 'GBP'),
		5 => array(true, 'EUR'),
		6 => array(false, ''),
	), $run, 'blank, spaces, a currency of its own, no such account');
}

function test_erp_account_blank_currency_is_not_saved()
{
	$run = erp_account_blank_currency_run('foreach (array(array(), array("currency" => ""), array("currency" => null), array("currency" => "eur")) as $given) {
		$asked = array();
		erp_account_save($given + array("id" => 3, "title" => "Buyer"));
		$answers[] = preg_match("/currency = \'(\w*)\'/", implode("", $asked), $m) ? $m[1] : "none";
	}');

	if ($run === null) {
		return;
	}

	pg_assert_same(array('GBP', 'GBP', 'GBP', 'EUR'), $run, 'not given, empty, null, a currency');
}
