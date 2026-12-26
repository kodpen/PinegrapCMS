<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of the record columns a form data list's search box reads beside the
 * form's own fields (includes/fn/widgets_list_search.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

$_test_flsr_module = PG_FUNCTIONS_DIR . '/includes/fn/widgets_list_search.php';
if (is_file($_test_flsr_module)) {
	require_once($_test_flsr_module);
}

// A code as it is read aloud, written down or typed on another keyboard.
function test_form_list_search_code_as_typed()
{
	foreach (array(
		'7KQ2MX90AB'             => '7KQ2MX90AB',
		' 7kq2mx90ab '           => '7KQ2MX90AB',
		'7KQ2 MX90 AB'           => '7KQ2MX90AB',
		'7kq2-mx90-ab'           => '7KQ2MX90AB',
		"7KQ2\u{2013}MX90\u{00A0}AB" => '7KQ2MX90AB',
		"\u{200F}7KQ2MX90AB\u{200E}" => '7KQ2MX90AB',
		'#7KQ2MX90AB'            => '7KQ2MX90AB',
		'90AB'                   => '90AB',
		'ıstı12'                 => 'ISTI12',
		'İST9'                   => 'IST9',
		"i\u{0307}st9"           => 'IST9',
		'٧KQ٢'                   => '7KQ2',
		'۷KQ۲'                   => '7KQ2',
		'７ＫＱ２'                   => '7KQ2',
	) as $typed => $code) {
		pg_assert_same($code, pg_sw_list_search_code((string)$typed), 'typed: ' . $typed);
	}
}

// Text that is no part of a code is looked for in no code.
function test_form_list_search_code_refuses()
{
	foreach (array('', '  ', '-', '9', '9A', 'Müller', 'Şahin', 'محمد', 'anna@example.com', '50%', "O'Neil", '7KQ2MX90ABC', "7KQ2'", "\xC3\x28AB12") as $typed) {
		pg_assert_same('', pg_sw_list_search_code($typed), 'no code: ' . $typed);
	}
}

// A record's or an order's number, whole.
function test_form_list_search_number()
{
	pg_assert_same('1284', pg_sw_list_search_number('1284'));
	pg_assert_same('1284', pg_sw_list_search_number(' #1284 '));
	pg_assert_same('1284', pg_sw_list_search_number('١٢٨٤'));
	foreach (array('', '0', '12a', '1.284', '-5', str_repeat('9', 20)) as $typed) {
		pg_assert_same('', pg_sw_list_search_number($typed), 'no number: ' . $typed);
	}
}

// Only the names listed are read, a form's own field of that name wins, and
// the order's number needs the fee columns.
function test_form_list_search_columns()
{
	pg_assert_same(array(), pg_sw_list_search_columns(array('first_name', 'status'), array('first_name', 'status'), true));
	pg_assert_same(array('reference_code'), pg_sw_list_search_columns(array('first_name', ' reference_code '), array('first_name'), true));
	pg_assert_same(array(), pg_sw_list_search_columns(array('reference_code'), array('Reference_Code'), true));
	pg_assert_same(array(), pg_sw_list_search_columns(array('order_number'), array(), false));
	pg_assert_same(array('order_number'), pg_sw_list_search_columns(array('order_number'), array(), true));
	pg_assert_same(array(), pg_sw_list_search_columns(array('user_id', 'forms.id', 'tracking_code', array('reference_code')), array(), true));
}

function test_form_list_search_record_sql()
{
	pg_assert_same(array(), pg_sw_list_search_record_sql(array(), '7KQ2'));
	pg_assert_same(array("forms.reference_code LIKE '%7KQ2%'"), pg_sw_list_search_record_sql(array('reference_code'), '7kq-2'));
	// Three characters stand in too many codes: they are read as its end.
	pg_assert_same(array("forms.reference_code LIKE '%0AB'"), pg_sw_list_search_record_sql(array('reference_code'), '0ab'));
	pg_assert_same(array("forms.reference_code = '7KQ2MX90AB'"), pg_sw_list_search_record_sql(array('reference_code'), '7KQ2 MX90 AB'));
	pg_assert_same(array(), pg_sw_list_search_record_sql(array('reference_code', 'submitted_form_id'), 'Müller'));
	pg_assert_same(array("forms.id = '12'"), pg_sw_list_search_record_sql(array('submitted_form_id'), '12'));
	$order = implode('', pg_sw_list_search_record_sql(array('order_number'), '12'));
	pg_assert_contains("orders.order_number = '12'", $order);
}

// The renderer: the record's columns stand beside the fields' condition in
// the one search condition, ahead of which nothing of the viewer filter moves.
function test_form_list_search_record_columns_wiring()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php');
	pg_assert_contains('pg_sw_list_search_columns($search_fields,', $source);
	pg_assert_contains('pg_sw_list_search_record_sql($search_columns, $text)', $source);
	pg_assert_contains("(!empty(\$search_field_ids) || !empty(\$search_columns))", $source);
	// The fields and the columns are one set of ids, built once; the columns
	// are read in the list's own form, under the viewer filter.
	pg_assert_contains('pg_sw_list_search_union_sql($custom_form_page_id, $sf_in, $q_found, $record_or,', $source, 'one set of ids');
	pg_assert_true(preg_match('/UNION\s+SELECT forms\.id FROM forms\s+WHERE forms\.page_id = \'7\'/', pg_sw_list_search_union_sql(7, '1', 'x', array('y'), array())) === 1, 'read in the list\'s own form');
	pg_assert_same(3, preg_match_all('/\$search_where\s+\$sql_viewer_filter/', $source), 'the count, the page check and the rows keep the viewer filter beside the search');
}
