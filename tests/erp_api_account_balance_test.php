<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the balance an ERP account carries on the external API
 * (includes/erp/api_resources.php). balance_fc counts the movements made in
 * the account's own currency, so an account kept in the home currency that
 * paid once in euros answered 4,800.00 beside a balance of 4,914.00, and a
 * square one was listed as having a balance.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_ERP_ENTRY')) {
	define('PG_ERP_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/api_resources.php');

// Kept in the home currency: both figures are the one balance.
function test_erp_api_balance_fc_of_a_home_currency_account_is_its_balance()
{
	pg_assert_same(491400, erp_api_account_balance_fc(array('currency' => 'USD', 'balance' => '491400', 'balance_fc' => '480000'), 'USD'));
	pg_assert_same(0, erp_api_account_balance_fc(array('currency' => '', 'balance' => '0', 'balance_fc' => '-12000'), 'USD'), 'no code: the home currency');
}

// Kept in another currency: its own figure.
function test_erp_api_balance_fc_of_a_foreign_account_is_its_own()
{
	pg_assert_same(50000, erp_api_account_balance_fc(array('currency' => 'EUR', 'balance' => '15000', 'balance_fc' => '50000'), 'USD'));
}

// with_balance asks for the own-currency figure of foreign accounts alone.
function test_erp_api_with_balance_leaves_out_a_square_home_currency_account()
{
	if (!extension_loaded('pdo_sqlite')) {
		pg_assert_true(true, 'no SQLite here');
		return;
	}

	$pdo = new PDO('sqlite::memory:');
	$pdo->exec("CREATE TABLE erp_accounts (id INTEGER, currency TEXT, balance INTEGER, balance_fc INTEGER)");
	$pdo->exec("INSERT INTO erp_accounts VALUES (1, 'USD', 0, -12000), (2, 'USD', 500, 500), (3, 'EUR', 0, 9900), (4, 'EUR', 0, 0), (5, '', 0, 7)");
	$ids = $pdo->query("SELECT a.id FROM erp_accounts a WHERE " . erp_api_accounts_with_balance_sql('USD') . " ORDER BY a.id")->fetchAll(PDO::FETCH_COLUMN);

	pg_assert_same(array(2, 3), array_map('intval', $ids));
}
