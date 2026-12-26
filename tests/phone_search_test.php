<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for looking a phone number up in the panel (pg_phone_search_digits()
 * in includes/fn/sms.php): the contact list's search box and phone filters
 * find a number however it was typed and however it is stored. No database is used.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_list.php');

function test_phone_search_digits_are_one_for_every_spelling()
{
	foreach (array('0532 000 00 01', '+90 532 000 00 01', '0090 532 000 00 01', '(0532) 000-00-01', '905320000001', '5320000001', "\xE2\x80\xAA+90 532 000 00 01\xE2\x80\xAC") as $typed) {
		pg_assert_same('5320000001', pg_phone_search_digits($typed), $typed);
	}

	pg_assert_same('2125550000', pg_phone_search_digits('+90 (212) 555 00 00'), 'a landline');
	pg_assert_same('15551234567', pg_phone_search_digits('+1 555 123 45 67'), 'a foreign number keeps its country code');
	pg_assert_same('0000001', pg_phone_search_digits('000 00 01'), 'the end of a number');
	pg_assert_same('', pg_phone_search_digits('000 01'), 'too short to be a phone');
	pg_assert_same('', pg_phone_search_digits('Ali 5320000001'));
	pg_assert_same('', pg_phone_search_digits(''));
}

// A search looks a number up by its national part, whatever the country: the
// code and the leading 0 are written or left out, in the card and in the box.
function test_phone_search_national_part_of_any_country()
{
	$spellings = array(
		'5320000001' => array('0532 000 00 01', '+90 532 000 00 01', '0090 (532) 000 00 01', '905320000001'),
		'5551234567' => array('(555) 123-4567', '+1 555 123 4567', '1-555-123-4567', '001 555 123 4567'),
		'1711234567' => array('0171 1234567', '+49 171 1234567', '+49 (0)171 1234567', '0049 171 1234567'),
		'30123456' => array('030 123456', '+49 30 123456'),
		'7700900123' => array('07700 900123', '+44 7700 900123'),
		'22123456' => array('+47 22 12 34 56', '22 12 34 56'),
	);

	foreach ($spellings as $part => $typed) {
		foreach ($typed as $number) {
			pg_assert_same((string) $part, pg_phone_search_national($number), $number);
		}
	}

	pg_assert_same('0000001', pg_phone_search_national('000 00 01'), 'the end of a number');
	pg_assert_same('', pg_phone_search_national('0532'));
	pg_assert_same('', pg_phone_search_national('Miller'));
	pg_assert_same(array('Miller', '+1 (555) 123-4567'), pg_list_search_terms('Miller +1 (555) 123-4567', true));
	pg_assert_contains("LIKE '%5551234567%'", pg_phone_search_or_sql(array('phone'), '+1 555 123 4567'));
	pg_assert_same('(555) 123-4567', pg_phone_search_shown(array('a' => '020 7946 0000', 'b' => '(555) 123-4567'), array('a', 'b'), '+1 555 123 4567'));
}

function phone_search_test_source($columns)
{
	return pg_list_table_source(array('list' => 'x', 'columns' => array(), 'search' => array('columns' => $columns)));
}

function test_phone_search_contact_list_compares_digits()
{
	$source = phone_search_test_source(pg_contact_list_search_columns('default', false, array()));
	$where = pg_list_table_search_where($source, pg_list_search_terms('+905320000001'));

	foreach (array('business_phone', 'home_phone', 'mobile_phone') as $column) {
		pg_assert_contains(pg_sms_number_sql('contacts.' . $column) . ' LIKE ?', $where['sql']);
	}

	pg_assert_true(in_array('%5320000001%', $where['params'], true));
	pg_assert_same(substr_count($where['sql'], '?'), count($where['params']));

	$where = pg_list_table_search_where($source, array('ali'));
	pg_assert_false(strpos($where['sql'], 'REPLACE(contacts.mobile_phone'), 'a name is not looked for among the digits');
}

function test_phone_search_filter_boxes_compare_digits()
{
	$where = pg_phone_search_where('contacts.mobile_phone', '+90 532 000 00 01');
	pg_assert_contains(pg_sms_number_sql('contacts.mobile_phone') . ' LIKE ?', $where['sql']);
	pg_assert_same(array('%+90 532 000 00 01%', '%5320000001%'), $where['params']);

	$where = pg_phone_search_where('contacts.mobile_phone', '532');
	pg_assert_same(array('%532%'), $where['params'], 'a part is looked for as typed');

	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/contact_list.php');
	pg_assert_contains("pg_phone_search_where('contacts.' . \$box, \$value)", $source);
}

// The Filters panel's reading of Orders, with the settings and the connection
// class a request has by then.
function phone_search_test_order_list()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_page_list.php');

	if (!class_exists('db', false)) {
		eval('class db { public static $con; }');
	}

	foreach (array('AFFILIATE_PROGRAM' => true, 'ECOMMERCE_MULTICURRENCY' => false) as $setting => $value) {
		if (!defined($setting)) {
			define($setting, $value);
		}
	}
}

// The Filters panel of Orders: the billing and the shipping Phone box find
// the number as typed and the same number written another way.
function test_phone_search_order_list_boxes_compare_digits()
{
	phone_search_test_order_list();

	foreach (array('billing_phone_number' => 'orders.billing_phone_number', 'shipping_phone_number' => 'ship_tos.phone_number') as $box => $column) {
		$read = pg_order_page_list_advanced(array($box => '+90 532 000 00 01'), '');
		pg_assert_contains(
			" AND ((" . $column . " LIKE '%+90 532 000 00 01%') OR (" . pg_sms_number_sql($column) . " LIKE '%5320000001%'))",
			$read['where'],
			$box
		);

		$read = pg_order_page_list_advanced(array($box => '532'), '');
		pg_assert_same(" AND (" . $column . " LIKE '%532%')", $read['where'], 'a part is looked for as typed');
	}
}

// The Order Report's Phone filters: "contains" and "is equal to" also take the
// number written another way, their opposites leave it out.
function test_phone_search_order_report_filters_compare_digits()
{
	$column = 'orders.billing_phone_number';
	$stripped = pg_sms_number_sql($column);
	$typed = '+90 532 000 00 01';

	pg_assert_same(
		"(" . prepare_sql_operation('contains', $column, $typed) . " OR IFNULL(" . $stripped . ", '') LIKE '%5320000001%')",
		pg_order_report_filter_sql($column, 'contains', $typed)
	);
	pg_assert_same(
		"(" . prepare_sql_operation('does not contain', $column, $typed) . " AND IFNULL(" . $stripped . ", '') NOT LIKE '%5320000001%')",
		pg_order_report_filter_sql($column, 'does not contain', $typed)
	);

	$same = pg_order_report_same_phone_sql("IFNULL(" . $stripped . ", '')", $typed);
	pg_assert_same(
		"(" . prepare_sql_operation('is equal to', $column, $typed) . " OR " . $same . ")",
		pg_order_report_filter_sql($column, 'is equal to', $typed)
	);
	pg_assert_same(
		"(" . prepare_sql_operation('is not equal to', $column, $typed) . " AND NOT " . $same . ")",
		pg_order_report_filter_sql($column, 'is not equal to', $typed)
	);

	$shipping = pg_order_report_filter_sql('ship_tos.phone_number', 'does not contain', $typed);
	pg_assert_contains('NOT EXISTS (SELECT 1 FROM orders AS filter_order', $shipping, 'no recipient may match');
	pg_assert_contains(pg_sms_number_sql('ship_tos.phone_number') . ", '') LIKE '%5320000001%'", $shipping, 'in any spelling');

	foreach (array('contains', 'does not contain', 'is equal to', 'is not equal to') as $operator) {
		pg_assert_same(prepare_sql_operation($operator, $column, '532'), pg_order_report_filter_sql($column, $operator, '532'), 'a part as typed: ' . $operator);
	}

	pg_assert_same(prepare_sql_operation('is less than', $column, $typed), pg_order_report_filter_sql($column, 'is less than', $typed), 'a size comparison stays');
}

/** The numbers of the four countries every search is tried with, by country. */
function phone_search_test_countries()
{
	return array(
		'2079460958' => array('+44 20 7946 0958', '020 7946 0958', '0044 (0)20 7946-0958'),
		'5551234567' => array('+1 (555) 123-4567', '555.123.4567', '001 555 123 4567', '1-555-123-4567'),
		'1711234567' => array('+49 171 1234567', '0171/1234567', '0049 171 123 45 67'),
		'5321112233' => array('+90 532 111 22 33', '0532 111 22 33', '905321112233'),
		'22123456' => array('+47 22 12 34 56', '22 12 34 56', '0047 22123456'),
	);
}

function test_phone_search_every_box_finds_any_country()
{
	phone_search_test_order_list();
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_check_in.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/picker.php');

	foreach (phone_search_test_countries() as $national => $spellings) {
		foreach ($spellings as $typed) {
			$like = "LIKE '%" . $national . "%'";

			pg_assert_contains($like, pg_order_page_list_advanced(array('billing_phone_number' => $typed), '')['where'], 'Orders, billing: ' . $typed);
			pg_assert_contains($like, pg_order_page_list_advanced(array('shipping_phone_number' => $typed), '')['where'], 'Orders, shipping: ' . $typed);
			pg_assert_contains($like, pg_order_report_filter_sql('orders.billing_phone_number', 'contains', $typed), 'Order report: ' . $typed);
			pg_assert_contains('NOT ' . $like, pg_order_report_filter_sql('orders.billing_phone_number', 'does not contain', $typed), 'Order report: ' . $typed);
			pg_assert_same((string) $national, pg_check_in_search_phone($typed), 'the check-in list: ' . $typed);

			foreach ($spellings as $stored) {
				$rows = array(array('id' => 1, 'title' => 'Ada', 'tax_number' => '', 'email' => '', 'phone' => $stored));
				pg_assert_same(1, count(pg_picker_erp_account_matches($rows, $typed)), 'the account picker: ' . $typed . ' for ' . $stored);
			}
		}
	}

	pg_assert_same('2079460958', pg_check_in_search_phone('442079460958'), 'the code without its +');
	pg_assert_contains("pg_phone_search_or_sql(array('b.phone'), \$try)", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/ai_agenda_kinds.php'), 'a booking in the assistant');
}

/** Whether the report's "is equal to" holds a stored number for the typed one. */
function phone_search_test_same($typed, $stored)
{
	$sql = pg_order_report_same_phone_sql('x', $typed);
	pg_assert_same(1, preg_match("/^\(x REGEXP '(.+)'\)$/D", $sql, $match), $sql);

	return preg_match('/' . $match[1] . '/D', str_replace(pg_sms_number_separators(), '', $stored)) === 1;
}

function test_phone_search_report_equal_is_the_very_number()
{
	foreach (phone_search_test_countries() as $spellings) {
		foreach ($spellings as $typed) {
			foreach ($spellings as $stored) {
				pg_assert_true(phone_search_test_same($typed, $stored), $typed . ' is ' . $stored);
			}

			pg_assert_false(phone_search_test_same($typed, ''), 'an empty phone is no number');
			pg_assert_false(phone_search_test_same($typed, $spellings[0] . '9'), 'a longer number');
		}
	}

	$others = array(
		array('+47 22 12 34 56', '+45 22 12 34 56', 'another country'),
		array('22 12 34 56', '+33 1 22 12 34 56', 'the end of a French number'),
		array('+1 532 111 2233', '0532 111 22 33', 'no 0 is dialled in North America'),
		array('0532 111 22 33', '+1 532 111 2233', 'nor the other way round'),
		array('+44 20 7946 0958', '+20 7946 0958', 'a code is not an area'),
	);

	foreach ($others as $pair) {
		pg_assert_false(phone_search_test_same($pair[0], $pair[1]), $pair[2]);
	}

	pg_assert_true(phone_search_test_same('+7 912 345-67-89', '8 (912) 345-67-89'), 'Russia dials 8');
	pg_assert_true(phone_search_test_same('+20 2 1234 5678', '02 12345678'), 'a code that ends with 0');
	pg_assert_true(phone_search_test_same('442079460958', '+44 20 7946 0958'), 'typed without its +');
	pg_assert_same('', pg_order_report_same_phone_sql('x', '532'));
}

// Countries with short numbers: the pieces of one are joined with its code,
// or with the 0 of a short area code; other short pieces stay words.
function test_phone_search_words_of_short_numbers()
{
	$cases = array(
		'+47 22 12 34 56' => array('+47 22 12 34 56'),
		'+65 6123 4567' => array('+65 6123 4567'),
		'+351 912 345 678' => array('+351 912 345 678'),
		'+298 123 456' => array('+298 123 456'),
		'00298 123 456' => array('00298 123 456'),
		'Ada 030 123456' => array('Ada', '030 123456'),
		'01 234 5678' => array('01 234 5678'),
		// May be a tax number, two numbers, or a postcode beside a number.
		'123 456 789' => array('123', '456', '789'),
		'1001 1002' => array('1001', '1002'),
		'01067 1234' => array('01067', '1234'),
		'+44 20 794' => array('+44', '20', '794'),
	);

	foreach ($cases as $typed => $terms) {
		pg_assert_same($terms, pg_list_search_terms((string) $typed, true), (string) $typed);
	}
}
