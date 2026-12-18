<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the orders of a contact (view_orders_for_contact.php): open carts
 * are left out and each row shows its status.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_view_orders_for_contact_leaves_out_open_carts()
{
	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_orders_for_contact.php');

	pg_assert_contains("WHERE contact_id = ? AND status != 'incomplete'", $screen, 'an open cart is not an order of the contact');
}

function test_view_orders_for_contact_shows_the_status()
{
	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_orders_for_contact.php');

	pg_assert_contains("'status'       => lang('Status'),", $screen, 'the status column sorts');
	pg_assert_contains("'status' => array('heading' => lang('Status'), 'kind' => 'badge'", $screen, 'the status column');
	pg_assert_contains('pg_order_list_status_html($row, $paid_at_column_exists)', $screen, 'the badge the orders list draws');
	pg_assert_contains('$paid_at_column_exists = pg_schema_has(\'orders\', \'paid_at\');', $screen, 'the paid_at column is probed before it is read');
	pg_assert_contains("array('url' => 'view_orders.php', 'columns' => \$quick_edit)", $screen, 'the status changes in place through the orders list\'s answer');
}

// A market's order keeps its total in the currency it was charged in: the
// row prints it in that currency, as the orders list's amount cell does, not
// as a base amount (a EUR order of 50.00 read "TRY 50,00" on a lira store).
function test_view_orders_for_contact_total_in_the_order_currency()
{
	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_orders_for_contact.php');

	pg_assert_contains('charged_currency, charged_rate', pg_order_contact_list_columns_sql(true, false, false), 'the row reads the order\'s currency');
	pg_assert_contains("pg_order_list_amount_html(\$status, \$row['total'], null, \$row)", $screen, 'the total in the order\'s own currency');
	pg_assert_false(strpos($screen, 'BASE_CURRENCY_SYMBOL') !== false, 'no total is named in the base currency');
}

function test_view_orders_for_contact_needs_commerce_rights()
{
	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_orders_for_contact.php');

	// A User (role 3) without the commerce right sees no order list: Edit
	// Contact hides View Orders from them, and the orders list refuses them.
	$gate = strpos($screen, 'validate_ecommerce_access($user);');
	pg_assert_true($gate !== false, 'the screen asks for the commerce right');
	pg_assert_true($gate < strpos($screen, 'FROM orders'), 'before any order is read');
}

// The Awaiting Payment pill reads the transaction id: a card payment left
// pending at the service (a "pi_" id, paid_at still 0) waits for its money.
// The contact's list did not read the id, so the pill the orders list shows
// for such an order was missing there.
function test_view_orders_for_contact_reads_what_awaiting_payment_needs()
{
	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_orders_for_contact.php');
	pg_assert_contains('pg_order_contact_list_columns_sql(pg_order_charged_ready(), $paid_at_column_exists, pg_order_gift_card_short_ready())', $screen, 'the screen reads the columns the cells need');

	$sql = pg_order_contact_list_columns_sql(true, true, true);

	foreach (array('status', 'payment_method', 'transaction_id', 'paid_at', 'gift_card_short', 'charged_currency', 'parasut_invoice_id') as $column) {
		pg_assert_true(preg_match('/\b' . $column . '\b/', $sql) === 1, 'the row reads ' . $column);
	}

	pg_assert_true(strpos(pg_order_contact_list_columns_sql(false, false, false), 'paid_at') === false, 'paid_at is read only where the column exists');
	pg_assert_true(strpos(pg_order_contact_list_columns_sql(false, false, false), 'charged_currency') === false, 'the charged currency only where the column exists');

	$row = array('status' => 'complete', 'payment_method' => 'Credit/Debit Card', 'transaction_id' => 'pi_3Q', 'paid_at' => 0, 'gift_card_short' => 0);
	pg_assert_true(pg_order_awaiting_payment($row), 'a pending card payment awaits its money');
}
