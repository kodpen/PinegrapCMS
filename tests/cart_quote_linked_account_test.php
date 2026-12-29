<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the contact box of Create Cart Quote (add_cart_quote.php): a
 * contact is found by the ERP account it is linked to, with the search of
 * Create Order (includes/local_sale.php), and its row names that account.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/local_order.php');
require_once(PG_FUNCTIONS_DIR . '/includes/local_sale.php');

if (!function_exists('add_cart_quote_contact_text')) {
	// The screen itself needs a signed-in request; its text function does not.
	preg_match('/^function add_cart_quote_contact_text\(.*?^\}/ms', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/add_cart_quote.php'), $cart_quote_linked_account_test_match);
	eval($cart_quote_linked_account_test_match[0]);
}

function test_cart_quote_contact_box_searches_the_linked_account()
{
	$page = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/add_cart_quote.php');

	pg_assert_contains("local_sale_account_or_sql('contacts.id', \$q) : '') . \")\" . \$scope", $page, 'the search of Create Order, inside the rule of the contact groups');
	pg_assert_contains('$erp_tables = local_sale_erp_on();', $page, 'with accounting on only');
	pg_assert_false(strpos($page, 'a.title LIKE'), 'no second copy of the condition');
}

function test_cart_quote_contact_row_names_the_linked_account()
{
	$row = array('id' => 5, 'first_name' => 'Bea', 'last_name' => 'Buyer', 'company' => '', 'email_address' => 'bea@example.com', 'mobile_phone' => '', 'business_phone' => '', 'home_phone' => '', 'business_country' => '');

	pg_assert_same('Bea Buyer · bea@example.com · Ledger account: Buyer Supplies Ltd', add_cart_quote_contact_text($row + array('account_title' => 'Buyer Supplies Ltd'), 'Suppl'));
	pg_assert_same('Bea Buyer · bea@example.com', add_cart_quote_contact_text($row, 'Bea'), 'accounting off');
	pg_assert_same('Bea Buyer · bea@example.com', add_cart_quote_contact_text($row + array('account_title' => null), 'Bea'), 'no account');
	pg_assert_same('Bea Buyer · bea@example.com', add_cart_quote_contact_text($row + array('account_title' => 'Bea Buyer'), 'Bea'), 'not the name a second time');
	pg_assert_same('Bea Buyer · bea@example.com', add_cart_quote_contact_text(array('company' => 'Buyer Supplies Ltd', 'account_title' => 'Buyer Supplies Ltd') + $row, 'Suppl'), 'nor the company');
}

function test_cart_quote_account_text_is_the_one_of_create_order()
{
	pg_assert_same('Ledger account: Buyer Supplies Ltd', local_sale_contact_account_text(' Buyer Supplies Ltd ', array('Bea Buyer', '')));
	pg_assert_same('', local_sale_contact_account_text('Buyer Supplies Ltd', array('Bea Buyer', 'Buyer Supplies Ltd')));
	pg_assert_same('', local_sale_contact_account_text('', array('Bea Buyer')));
}
