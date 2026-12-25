<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An order found by what it carries itself (includes/fn/order_search.php),
 * in the panel's search box and the Workspace's: its billing e-mail address,
 * its billing and shipping phone numbers in any spelling, and the tracking
 * number of a parcel; the last two asked only when what is typed can be one.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The file only defines the panel actions; its gate is the dispatcher's.
if (!defined('PG_PANEL_ACTIONS')) {
	define('PG_PANEL_ACTIONS', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_paging.php');
require_once(PG_FUNCTIONS_DIR . '/includes/panel/search.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/refs.php');

// Both boxes' conditions of an order for what is typed.
function order_search_own_test_sql($query)
{
	return array(
		'panel'     => pg_panel_search_record_sql('order', $query, ''),
		'workspace' => ws_record_search_where('order', $query, function ($names, $exact, $words) {
			return ws_ref_search_like_sql($words, $names, $exact, '');
		}),
	);
}

function test_order_search_own_email()
{
	foreach (order_search_own_test_sql('old@example.com') as $box => $sql) {
		pg_assert_contains("orders.billing_email_address LIKE '%old@example.com%'", $sql, 'the address the order carries, ' . $box);
		pg_assert_contains("contacts.email_address LIKE '%old@example.com%'", $sql, 'the contact\'s address of today, ' . $box);
		pg_assert_true(strpos($sql, 'phone_number') === false, 'an address is no phone number, ' . $box);
		pg_assert_true(strpos($sql, 'shipping_tracking_numbers') === false, 'nor a parcel, ' . $box);
	}
}

function test_order_search_own_phone()
{
	// One number of each country, typed four ways.
	$spellings = array(
		'5551234567' => array('(555) 123-4567', '+1 555 123 4567', '0015551234567', '5551234567'),
		'5320000001' => array('0532 000 00 01', '+90 532 000 00 01', '905320000001', '0090 532 0000001'),
		'1711234567' => array('+49 171 1234567', '0049 171 123 4567', '0171 1234567'),
	);

	foreach ($spellings as $digits => $typed) {
		$loose = "LIKE '%" . implode('%', str_split((string) $digits)) . "%'";

		foreach ($typed as $query) {
			foreach (order_search_own_test_sql($query) as $box => $sql) {
				foreach (array('orders.billing_phone_number', 'ship_tos.phone_number') as $column) {
					// The cheap condition stands first: the digits in their
					// order, whatever is between them.
					pg_assert_contains('(' . $column . ' ' . $loose . ' AND ' . pg_sms_number_sql($column) . " LIKE '%" . $digits . "%')", $sql, $query . ', ' . $column . ', ' . $box);
				}
			}
		}
	}
}

function test_order_search_own_parcel()
{
	foreach (array('1Z999AA10123456784', '1Z 999 AA1 01 2345 6784', '1z999aa1-0123456784') as $query) {
		foreach (order_search_own_test_sql($query) as $box => $sql) {
			pg_assert_contains("1Z999AA10123456784%'", strtoupper($sql), $query . ', ' . $box);
			pg_assert_contains('SELECT shipping_tracking_numbers.order_id FROM shipping_tracking_numbers', $sql, $query . ', the parcels, ' . $box);
			pg_assert_true(strpos($sql, 'phone_number') === false, $query . ' is no phone number, ' . $box);
		}
	}

	foreach (order_search_own_test_sql('7350000000778') as $box => $sql) {
		pg_assert_contains('shipping_tracking_numbers', $sql, 'digits alone may be a parcel, ' . $box);
		pg_assert_contains("orders.order_number LIKE '%7350000000778%'", $sql, 'and an order number, ' . $box);
	}
}

// Words with a space are no address, short digits no phone and no parcel.
function test_order_search_own_asked_only_when_it_can_be()
{
	foreach (array('', 'Ada Moss', 'Q4 2026', 'Ali 0532 000 00 01', "x' OR 1234567") as $query) {
		pg_assert_same('', pg_order_search_own_sql($query), $query);
	}

	foreach (array('moss' => 'moss', '1045' => '1045', '123456' => '123456', 'ada1234567@example.com' => 'ada1234567@example.com', '100%1234567' => '100\\\\%1234567', "o'neil1234567@example.com" => "o\\'neil1234567@example.com") as $query => $pattern) {
		pg_assert_same("(orders.billing_email_address LIKE '%" . $pattern . "%')", pg_order_search_own_sql((string) $query), $query . ': the address alone');
	}

	foreach (order_search_own_test_sql('1045') as $box => $sql) {
		pg_assert_true(strpos($sql, 'ship_tos') === false && strpos($sql, 'shipping_tracking_numbers') === false, 'four digits read no other table, ' . $box);
	}
}

// The number a payment service, its message in the bell and a bank's notice
// name the payment by finds the order that keeps it.
function test_order_search_own_payment_number()
{
	foreach (array('pi_3Qx7Lk2eZvKYlo2C' => 'pi\\\\_3Qx7Lk2eZvKYlo2C', '5O190127TN364715T' => '5O190127TN364715T', '24517893' => '24517893') as $query => $pattern) {
		foreach (order_search_own_test_sql((string) $query) as $box => $sql) {
			pg_assert_contains("orders.transaction_id LIKE '%" . $pattern . "%'", $sql, $query . ', ' . $box);
		}
	}

	foreach (array('1045', '1234567', 'Lindqvist', 'Ada Moss 24517893', 'ada24517893@example.com') as $query) {
		pg_assert_true(strpos(pg_order_search_own_sql($query), 'transaction_id') === false, $query . ' is no payment number');
	}
}

// What stands on the paper a customer still has: the order's reference code,
// the number of its invoice, its return or its delivery note.
function test_order_search_own_paper()
{
	foreach (array('DPECULATWQ', 'dpeculatwq', ' 5HLJ6C0IEH ') as $query) {
		foreach (order_search_own_test_sql($query) as $box => $sql) {
			pg_assert_contains("orders.reference_code = '" . strtoupper(trim($query)) . "'", $sql, $query . ', ' . $box);
		}
	}

	foreach (array('DPECULATW', 'DPECULATWQX', 'Ada Moss 1', 'ada@mail.c') as $query) {
		pg_assert_true(strpos(pg_order_search_own_sql($query), 'reference_code') === false, $query . ' is no reference code');
	}

	$sql = pg_order_search_papers_sql('PGF2025000000004');
	pg_assert_contains("SELECT erp_invoices.order_id FROM erp_invoices WHERE (erp_invoices.order_id > 0) AND ((erp_invoices.full_number = 'PGF2025000000004') OR (erp_invoices.gib_number = 'PGF2025000000004'))", $sql, 'the invoice');
	pg_assert_contains("SELECT erp_waybills.order_id FROM erp_waybills WHERE (erp_waybills.order_id > 0) AND (erp_waybills.full_number = 'PGF2025000000004')", $sql, 'the delivery note');
	pg_assert_contains("erp_invoices.full_number = 'INV-2025/12'", pg_order_search_papers_sql(' INV-2025/12 '), 'a number with its signs');

	foreach (array('', '1004', 'moss', 'Ada 12', 'ada1@example.com', "INV'12", '100%A1', array('A1')) as $query) {
		pg_assert_same('', pg_order_search_papers_sql($query), 'no paper number');
	}
}

// The search never widens what a reader finds: the same scope is appended.
function test_order_search_own_scope()
{
	pg_assert_same(" AND orders.status <> 'incomplete'", ws_record_search_scope('order', array('id' => 7, 'role' => 3)), 'no unfinished order');
	pg_assert_same('ecommerce', ws_record_kinds()['order']['right'], 'the right to orders');

	foreach (order_search_own_test_sql('5551234567') as $box => $sql) {
		pg_assert_same('(', $sql[0], 'one condition in brackets, ' . $box);
		pg_assert_same(substr_count($sql, '('), substr_count($sql, ')') + substr_count($sql, "'('") - substr_count($sql, "')'"), 'closed before the scope, ' . $box);
	}
}
