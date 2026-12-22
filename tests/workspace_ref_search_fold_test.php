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
// numbers and addresses as typed.
function test_workspace_ref_search_fold_every_kind()
{
	$kinds = array(
		'order'          => "array('billing_first_name', 'billing_last_name', 'billing_company'))",
		'product'        => "array('short_description'), array('name'))",
		'contact'        => "array('first_name', 'last_name', \"CONCAT(first_name, ' ', last_name)\", 'company'), array('email_address'))",
		'invoice'        => "array('a.title'), array('i.full_number'))",
		'file'           => "array('name'))",
		'page'           => "array('page_name'))",
		'task'           => "array('title'))",
		'channel'        => "array('name'))",
		'product_group'  => "array('name', 'short_description'))",
		'offer'          => "array('code', 'description'))",
		'cart_quote'     => "array('c.first_name', 'c.last_name', \"CONCAT(c.first_name, ' ', c.last_name)\", 'c.company'), array('c.email_address'))",
		'user_account'   => "array('user_username'), array('user_email'))",
		'erp_account'    => "array('title'), array('email'))",
		'waybill'        => "array('a.title'), array('w.full_number'))",
		'receipt'        => "array('a.title', 'c.description'))",
		'edoc'           => "array('supplier_title'), array('gib_number'))",
		'erp_quote'      => "array('a.title'), array('q.full_number'))",
		'form'           => "array('c.form_name'), array('f.reference_code'))",
		'calendar_event' => "array('name', 'location'))",
		'booking'        => "array('b.name', 's.name'), array('b.email', 'b.phone'))",
		'plan'           => "array('title'))",
	);

	$parts = preg_split("/^\s*case '([a-z_]+)':/m", pg_test_function_source('ws_ref_search'), -1, PREG_SPLIT_DELIM_CAPTURE);
	$cases = array();

	for ($i = 1; $i + 1 < count($parts); $i += 2) {
		$cases[$parts[$i]] = $parts[$i + 1];
	}

	pg_assert_same(array(), array_values(array_diff(array_keys($cases), array_keys($kinds))), 'a new kind says here which columns it folds');

	foreach ($kinds as $kind => $columns) {
		$case = $cases[$kind] ?? '';

		pg_assert_contains('ws_ref_search_like_sql($query, ' . $columns, $case, $kind . ': the columns it is found by');
		pg_assert_true(strpos($case, "LIKE '%\" . \$like") === false, $kind . ': no plain match beside the helper');
	}
}
