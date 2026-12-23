<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for looking a phone number up in the panel (pg_phone_search_digits()
 * in includes/fn/sms.php): the contact list's search box and phone filters
 * and the order list's phone filters find a number however it was typed and
 * however it is stored. No database is used.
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

function phone_search_test_source($columns)
{
	return pg_list_table_source(array('list' => 'x', 'columns' => array(), 'search' => array('columns' => $columns)));
}

function test_phone_search_box_keeps_a_spaced_number_whole()
{
	$phones = phone_search_test_source(pg_contact_list_search_columns('default', false, array()));
	pg_assert_same(array('+90 532 000 00 01'), pg_list_table_search_terms($phones, ' +90 532 000 00 01 '));
	pg_assert_same(array('ali', '532'), pg_list_table_search_terms($phones, 'ali 532'), 'other searches as before');
	pg_assert_same(array('2024', '5320'), pg_list_table_search_terms($phones, '2024 5320'), 'too short for a whole number');

	$plain = phone_search_test_source(array('orders.order_number'));
	pg_assert_same(array('+90', '532', '000', '00', '01'), pg_list_table_search_terms($plain, '+90 532 000 00 01'), 'a list without phones');
}

function test_phone_search_contact_list_compares_digits()
{
	$source = phone_search_test_source(pg_contact_list_search_columns('default', false, array()));
	$where = pg_list_table_search_where($source, pg_list_table_search_terms($source, '0532 000 00 01'));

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
