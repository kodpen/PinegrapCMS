<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the orders of a contact (view_orders_for_contact.php,
 * includes/fn/contact_order_list.php): read a batch at a time, open carts
 * left out, who gets them, each row's status and total, and that the search
 * finds what the cells show.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

foreach (array('BASE_CURRENCY_SYMBOL' => '$', 'DATE_FORMAT' => 'month_day', 'TIME_FORMAT' => 'twelve_hours') as $view_orders_for_contact_name => $view_orders_for_contact_value) {
	if (!defined($view_orders_for_contact_name)) {
		define($view_orders_for_contact_name, $view_orders_for_contact_value);
	}
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_order_list.php');

function view_orders_for_contact_source()
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/contact_order_list.php');
}

function view_orders_for_contact_row(array $values)
{
	$row = $values + array('id' => '7', 'order_number' => '1007', 'total' => '5000', 'order_date' => '1700000000', 'status' => 'complete', 'type' => 'online',
		'payment_method' => '', 'transaction_id' => '', 'paid_at' => '1', 'gift_card_short' => '0', 'parasut_exported' => '0', 'parasut_invoice_id' => '');

	return pg_contact_order_list_row($row, true, pg_order_quick_edit_columns(), '/pinegrap/view_orders_for_contact.php?id=3')['cells'];
}

/** The condition of a word, its values written in. */
function view_orders_for_contact_where($word)
{
	$search = pg_contact_order_list_search(true, array('EUR' => '€', '' => '$'), true);
	$where = pg_list_search_where(array($word), $search['columns'], $search['labels'], '');

	return pg_db_bind($where['sql'], $where['params'], 'addslashes');
}

function test_view_orders_for_contact_is_a_server_list()
{
	pg_assert_same('pg_contact_order_list_source', pg_list_table_definition('view_orders_for_contact')['source'] ?? null, 'the next rows come from the server');
	pg_assert_false(in_array('view_orders_for_contact', pg_list_table_printed_lists(), true), 'no longer printed whole');

	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_orders_for_contact.php');
	pg_assert_contains("pg_contact_order_list_source(\$user, array('id' => \$id))", $screen, 'the first rows from the same source');
	pg_assert_false(strpos($screen, 'FROM orders') !== false, 'the screen reads no order itself');
}

function test_view_orders_for_contact_leaves_out_open_carts()
{
	pg_assert_contains("orders.contact_id = ? AND orders.status != 'incomplete'", view_orders_for_contact_source(), 'an open cart is not an order of the contact');
	pg_assert_contains("'params_out' => array('id' => \$contact_id)", view_orders_for_contact_source(), 'every batch names the contact it is asked for');
}

function test_view_orders_for_contact_needs_commerce_rights()
{
	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_orders_for_contact.php');

	// A User (role 3) without the commerce right sees no order list: Edit
	// Contact hides View Orders from them, and the orders list refuses them.
	$gate = strpos($screen, 'validate_ecommerce_access($user);');
	pg_assert_true($gate !== false, 'the screen asks for the commerce right');
	pg_assert_true($gate < strpos($screen, 'pg_contact_order_list_source('), 'before any order is read');

	// A batch asks for the rights by itself: commerce first, then the contacts.
	pg_assert_same(null, pg_contact_order_list_source(false, array('id' => 3)), 'nobody');
	pg_assert_same(null, pg_contact_order_list_source(array('id' => 5, 'role' => 3, 'manage_ecommerce' => false, 'manage_contacts' => true), array('id' => 3)), 'no commerce right');
	pg_assert_same(null, pg_contact_order_list_source(array('id' => 5, 'role' => 3, 'manage_ecommerce' => true, 'manage_contacts' => false), array('id' => 3)), 'no contacts right');
	pg_assert_contains('validate_contact_access($user, $contact_id)', view_orders_for_contact_source(), 'and a group of the contact');
	pg_assert_true(pg_contact_order_list_allowed(array('id' => 1, 'role' => 2), 3), 'a manager');
}

function test_view_orders_for_contact_sorts_as_the_menu_offers()
{
	pg_assert_same(array('order_number', 'total', 'status', 'order_date'), array_keys(pg_contact_order_list_sort_columns()));
	pg_assert_contains("'status' => 'CAST(orders.status AS CHAR)'", view_orders_for_contact_source(), 'an enum sorts as the word it is compared as');
}

function test_view_orders_for_contact_shows_the_status()
{
	$cells = view_orders_for_contact_row(array('payment_method' => 'Offline Payment', 'paid_at' => '0'));

	pg_assert_contains(lang('Complete'), $cells['status']['html'], 'the pill the orders list draws');
	pg_assert_contains(lang('Awaiting Payment'), $cells['status']['html'], 'a bank transfer not arrived');
	pg_assert_same('status', $cells['status']['attributes']['data-pg-edit'], 'the status changes in place');
	pg_assert_false(isset(view_orders_for_contact_row(array('status' => 'cancelled'))['status']['attributes']['data-pg-edit']), 'a cancelled order\'s does not');
	pg_assert_contains("array('url' => 'view_orders.php', 'columns' => \$quick_edit)", view_orders_for_contact_source(), 'through the orders list\'s answer');
}

function test_view_orders_for_contact_names_an_order_without_a_number()
{
	pg_assert_contains('>#7</a>', view_orders_for_contact_row(array('order_number' => null))['order_number']['html']);
	pg_assert_contains('>1007</a>', view_orders_for_contact_row(array())['order_number']['html']);
}

// A market's order keeps its total in the currency it was charged in: the
// row prints it in that currency, as the orders list's amount cell does, not
// as a base amount (a EUR order of 50.00 read "TRY 50,00" on a lira store).
function test_view_orders_for_contact_total_in_the_order_currency()
{
	pg_assert_contains('charged_currency, charged_rate', pg_order_contact_list_columns_sql(true, false, false), 'the row reads the order\'s currency');
	pg_assert_contains("pg_order_list_amount_html(\$status, \$row['total'], null, \$row)", view_orders_for_contact_source(), 'the total in the order\'s own currency');
}

function test_view_orders_for_contact_search_finds_what_the_cells_show()
{
	pg_assert_contains("COALESCE(orders.order_number, CONCAT('#', orders.id)) LIKE '%#7%'", view_orders_for_contact_where('#7'), 'an order without a number');
	pg_assert_contains("IN ('complete')", view_orders_for_contact_where(lang('Complete')), 'the status as it reads');
	pg_assert_contains("IN ('1')", view_orders_for_contact_where('Awaiting'), 'the amber pill');
	pg_assert_contains("LIKE '%1,250.00%'", view_orders_for_contact_where('$1,250.00'), 'an amount as printed');
	pg_assert_contains("IN ('EUR')", view_orders_for_contact_where('€'), 'the sign alone finds the orders of that currency');
	pg_assert_contains("= 'EUR', FORMAT(orders.total / 100, 2), '') LIKE '%50.00%'", view_orders_for_contact_where('€50.00'), 'and with an amount');
	pg_assert_false(strpos(view_orders_for_contact_where('50.00'), "= 'EUR', FORMAT") !== false, 'an amount without a sign is asked once');
}

// The Awaiting Payment pill reads the transaction id: a card payment left
// pending at the service (a "pi_" id, paid_at still 0) waits for its money.
// The contact's list did not read the id, so the pill the orders list shows
// for such an order was missing there.
function test_view_orders_for_contact_reads_what_awaiting_payment_needs()
{
	pg_assert_contains('pg_order_contact_list_columns_sql($charged, $paid_known, pg_order_gift_card_short_ready())', view_orders_for_contact_source(), 'the list reads the columns the cells need');

	$sql = pg_order_contact_list_columns_sql(true, true, true);

	foreach (array('status', 'payment_method', 'transaction_id', 'paid_at', 'gift_card_short', 'charged_currency', 'parasut_invoice_id') as $column) {
		pg_assert_true(preg_match('/\b' . $column . '\b/', $sql) === 1, 'the row reads ' . $column);
	}

	pg_assert_true(strpos(pg_order_contact_list_columns_sql(false, false, false), 'paid_at') === false, 'paid_at is read only where the column exists');
	pg_assert_true(strpos(pg_order_contact_list_columns_sql(false, false, false), 'charged_currency') === false, 'the charged currency only where the column exists');

	$row = array('status' => 'complete', 'payment_method' => 'Credit/Debit Card', 'transaction_id' => 'pi_3Q', 'paid_at' => 0, 'gift_card_short' => 0);
	pg_assert_true(pg_order_awaiting_payment($row), 'a pending card payment awaits its money');
}
