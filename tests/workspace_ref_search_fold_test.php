<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The record search of the Workspace's search box and # list
 * (ws_ref_search() in includes/workspace/refs.php) reads İ, I, ı and i as
 * one letter in every kind's names and titles, so "yildiz" and "YILDIZ"
 * find "Yıldız"; numbers, SKUs and e-mail addresses are matched as typed.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/refs.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/commands.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// The words as they are typed against the names as they are stored.
function test_workspace_ref_search_fold_words()
{
	if (!function_exists('ws_ref_search_like_sql')) {
		pg_assert_true(false, 'ws_ref_search_like_sql() is missing');

		return;
	}

	$rows = array(
		array('Yıldız', 'yildiz', 'yildiz'),
		array('Yıldız', 'YILDIZ', 'yildiz'),
		array('Işık', 'isik', 'isik'),
		array('Işık', 'IŞIK', 'işik'),
		array('IŞIK', 'ışık', 'işik'),
		array('İzmir', 'izmir', 'izmir'),
		array('İzmir', 'IZMIR', 'izmir'),
	);

	foreach ($rows as $row) {
		$sql = ws_ref_search_like_sql($row[1], array('last_name'), array(), 'utf8mb4');

		pg_assert_contains("last_name LIKE '%" . $row[1] . "%'", $sql, $row[1] . ': the plain match stays');
		pg_assert_contains("REPLACE(REPLACE(CONVERT(last_name USING utf8mb4), 'İ', 'i'), 'ı', 'i') LIKE '%" . $row[2] . "%'", $sql, $row[1] . ': the column folded against the folded word');

		// ş and s are one letter to the column's collation.
		pg_assert_contains(str_replace('ş', 's', $row[2]), str_replace('ş', 's', ws_fold($row[0])), $row[1] . ' is in the folded ' . $row[0]);
	}
}

// What is no name is matched as typed, and the condition is one group.
function test_workspace_ref_search_fold_exact_columns()
{
	if (!function_exists('ws_ref_search_like_sql')) {
		pg_assert_true(false, 'ws_ref_search_like_sql() is missing');

		return;
	}

	$sql = ws_ref_search_like_sql('KIT-1', array('short_description'), array('name'), 'utf8mb4');

	pg_assert_contains("OR name LIKE '%KIT-1%')", $sql, 'the SKU as typed');
	pg_assert_true(strpos($sql, 'CONVERT(name ') === false, 'the SKU is not folded');
	pg_assert_contains('CONVERT(short_description ', $sql, 'the name is');

	pg_assert_same("((title LIKE '%kupa%') OR email LIKE '%kupa%')", ws_ref_search_like_sql('kupa', array('title'), array('email'), 'utf8mb4'), 'a word without an i letter keeps the plain match');
	pg_assert_same("((title LIKE '%%') OR email LIKE '%%')", ws_ref_search_like_sql('', array('title'), array('email'), 'utf8mb4'), 'nothing typed matches every row');
	pg_assert_same("((title LIKE '%yildiz%'))", ws_ref_search_like_sql('yildiz', array('title'), array(), ''), 'no fold without a connection');
	pg_assert_contains("email LIKE '%50\\\\%%'", ws_ref_search_like_sql('50%', array('title'), array('email'), 'utf8mb4'), 'a % stands for itself');
}

// Every kind of the search asks the helper, with its names folded and its
// numbers and addresses as typed. The kinds the panel's search box finds too
// have their columns in ws_record_kinds()
// (tests/search_shared_record_kinds_test.php).
function test_workspace_ref_search_fold_every_kind()
{
	$kinds = array(
		'invoice'        => "array(pg_name_search_column('a.title')), array('i.full_number'))",
		'task'           => "array('title'))",
		'channel'        => "array('name'))",
		'cart_quote'     => "pg_name_search_columns(array('c.first_name', 'c.last_name', \"CONCAT(c.first_name, ' ', c.last_name)\", 'c.company')), array('c.email_address'))",
		'erp_account'    => "array(pg_name_search_column('title')), array('email'))",
		'waybill'        => "array(pg_name_search_column('a.title')), array('w.full_number'))",
		'label'          => "array('l.number', 'o.order_number'))",
		'receipt'        => "array_merge(pg_name_search_columns(ws_erp_account_copy_search_columns('erp_cash_transactions', 'c', 'a')), array('c.description')))",
		'edoc'           => "array(pg_name_search_column('supplier_title')), array('gib_number'))",
		'calendar_event' => "array('name', 'location'))",
		'plan'           => "array('title'))",
	);

	pg_assert_contains("ws_erp_receipt_number_sql() . \" LIKE '%\"", pg_test_function_source('ws_ref_search'), 'a receipt is found by its number too');

	$parts = preg_split("/^\s*case '([a-z_]+)':/m", pg_test_function_source('ws_ref_search'), -1, PREG_SPLIT_DELIM_CAPTURE);
	$cases = array();

	for ($i = 1; $i + 1 < count($parts); $i += 2) {
		$cases[$parts[$i]] = $parts[$i + 1];
	}

	$shared = array_keys(array_filter(ws_record_kinds(), function ($entry) {
		return isset($entry['search']);
	}));

	// A quote is found by the search of the list of quotes, folded whatever
	// the panel's language.
	pg_assert_contains('erp_quote_search_sql($query, pg_list_search_connection_charset())', $cases['erp_quote'] ?? '');
	$shared[] = 'erp_quote';

	pg_assert_same(array(), array_values(array_diff(array_keys($cases), array_keys($kinds), $shared)), 'a new kind says here which columns it folds');

	foreach ($kinds as $kind => $columns) {
		$case = $cases[$kind] ?? '';

		pg_assert_contains('ws_ref_search_like_sql($query, ' . $columns, $case, $kind . ': the columns it is found by');
		pg_assert_true(strpos($case, "LIKE '%\" . \$like") === false, $kind . ': no plain match beside the helper');
	}
}
