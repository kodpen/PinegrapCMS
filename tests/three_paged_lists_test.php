<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for Delivery Notes, All Verified Shipping Addresses and Duplicate
 * Products read a batch at a time (includes/fn/erp_waybill_list.php,
 * verified_shipping_address_list.php, duplicate_product_list.php): who gets a
 * source, their place among the server lists, that each column sorts and is
 * searched by what its cell shows, and which products a posted selection
 * stands for.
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
require_once(__DIR__ . '/helpers/sqlite.php');

foreach (array('erp_waybill_list', 'verified_shipping_address_list', 'duplicate_product_list') as $three_paged_lists_file) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/' . $three_paged_lists_file . '.php');
}

foreach (array('BASE_CURRENCY_SYMBOL' => '$', 'DATE_FORMAT' => 'month_day', 'TIME_FORMAT' => 'twelve_hours') as $three_paged_lists_name => $three_paged_lists_value) {
	if (!defined($three_paged_lists_name)) {
		define($three_paged_lists_name, $three_paged_lists_value);
	}
}

/** The condition of a word, its values written in. */
function three_paged_lists_where(array $search, $word)
{
	$where = pg_list_search_where(array($word), $search['columns'], $search['labels'], '');

	return pg_db_bind($where['sql'], $where['params'], 'addslashes');
}

function three_paged_lists_product_views()
{
	return array_merge(array_keys(pg_duplicate_product_list_views()), array('low_stock_products'));
}

function test_three_paged_lists_are_server_lists()
{
	$lists = array(
		'erp_waybills' => 'pg_erp_waybill_list_source',
		'view_verified_shipping_addresses' => 'pg_verified_address_list_source',
		'duplicate_products' => 'pg_duplicate_product_list_source',
	);

	foreach ($lists as $list => $source) {
		pg_assert_same($source, pg_list_table_definition($list)['source'] ?? null, $list . ' reads its rows from the server');
		pg_assert_true(is_file(PG_FUNCTIONS_DIR . '/' . (pg_list_table_definition($list)['file'] ?? '-')), $list . ': its module is there');
		pg_assert_false(in_array($list, pg_list_table_printed_lists(), true), $list . ' is no longer printed whole');
	}
}

function test_three_paged_lists_give_no_source_without_the_right()
{
	$refused = array(
		'no user' => false,
		'a user without a right' => array('id' => 5, 'role' => 3, 'manage_ecommerce' => false, 'manage_erp' => false),
		'a user without a role' => array('id' => 5),
	);

	foreach ($refused as $who => $user) {
		pg_assert_same(null, pg_erp_waybill_list_source($user, array()), $who . ' gets no delivery notes');
		pg_assert_same(null, pg_verified_address_list_source($user, array()), $who . ' gets no addresses');
		pg_assert_same(null, pg_duplicate_product_list_source($user, array()), $who . ' gets no products');
		pg_assert_same(array(), pg_duplicate_product_list_selected_ids($user, '{"ids":[1,2]}'), $who . ' selects no product');
	}

	pg_assert_same(null, pg_erp_waybill_list_source(array('id' => 5, 'role' => 3, 'manage_ecommerce' => true, 'manage_erp' => false), array()), 'the shop right alone opens no ERP list');
}

function test_three_paged_lists_every_heading_that_sorted_still_sorts()
{
	$columns = pg_list_table_columns(pg_erp_waybill_list_columns(pg_erp_waybill_list_state_sql('(1 = 0)', '(1 = 0)')));
	pg_assert_same(array('number', 'date', 'ship_date', 'account', 'ship_to', 'carrier', 'lines', 'order', 'invoice', 'status'), array_keys(pg_list_table_sort_columns($columns)), 'delivery notes');
	pg_assert_same(array_keys(pg_verified_address_list_columns(true)), array_keys(pg_verified_address_list_sort_sql(array('US' => 'United States'))), 'addresses');

	foreach (three_paged_lists_product_views() as $view) {
		$columns = pg_list_table_columns(pg_duplicate_product_list_columns($view, true, array(1 => 'Material')));
		$plain = array_diff(array_keys($columns), array_keys(pg_list_table_sort_columns($columns)));

		pg_assert_same(array(), array_values(array_diff($plain, array('image', 'allowed_zones', 'disallowed_zones'))), $view . ': only the picture and the zones do not sort');
		pg_assert_true(isset(pg_list_table_sort_columns($columns)[pg_duplicate_product_list_sort_default($view)['sort']]), $view . ' opens sorted by a column it shows');
	}
}

// The driver binds with "?": one in a list's own SQL would shift every value.
function test_three_paged_lists_hold_no_placeholder_of_their_own()
{
	$sql = array_merge(
		array_column(pg_erp_waybill_list_columns(pg_erp_waybill_list_state_sql('(1 = 0)', '(1 = 0)')), 'sort'),
		array_values(pg_verified_address_list_sort_sql(array('US' => 'United States'))),
		array_values(pg_duplicate_product_list_sort_sql()),
		array_values(pg_duplicate_product_list_joins()),
		array(pg_duplicate_product_list_select())
	);

	foreach ($sql as $piece) {
		pg_assert_false(strpos($piece, '?') !== false, substr($piece, 0, 60));
	}
}

function test_three_paged_lists_enum_columns_sort_as_the_word_they_are_compared_as()
{
	$sorts = pg_duplicate_product_list_sort_sql();

	pg_assert_contains('CAST(', $sorts['payment_period']);
	pg_assert_contains('FIELD(', $sorts['selection_type']);
	pg_assert_contains('FIELD(', pg_erp_waybill_list_columns("'open'")['status']['sort']);
}

function test_three_paged_lists_texts_sort_as_the_browser_sorted_them()
{
	$plain = "IF(t.a REGEXP '^[0-9]', CONCAT(LPAD(CAST(t.a AS UNSIGNED), 20, '0'), ' ', t.a), t.a)";

	pg_assert_same($plain, pg_commerce_list_text_sort_sql('t.a', ''), 'a number at the front as a number');
	pg_assert_same('CONVERT(' . $plain . ' USING utf8mb4) COLLATE utf8mb4_turkish_ci', pg_commerce_list_text_sort_sql('t.a', 'utf8mb4'), 'the Turkish alphabet on a Turkish panel');
	pg_assert_contains("FIELD(COALESCE(countries.code, ''), ", pg_verified_address_list_sort_sql(array('US' => 'United States'))['country'], 'an address without a country is in every batch');
	pg_assert_contains('LPAD(CAST(verified_shipping_addresses.address_1', pg_verified_address_list_sort_sql(array())['address_1']);
}

function test_erp_waybill_list_filter()
{
	pg_assert_same('open', pg_erp_waybill_list_filter('open'));

	foreach (array('', 'outside', array('open'), null, "open' OR 1=1") as $value) {
		pg_assert_same('', pg_erp_waybill_list_filter($value), 'not a filter: ' . json_encode($value));
	}

	pg_assert_same('1 = 1', pg_erp_waybill_list_where('', 'x'));
	pg_assert_same("(x) = 'open'", pg_erp_waybill_list_where('open', 'x'));
}

// The SQL state against the functions the rows are drawn with, on SQLite.
function test_erp_waybill_list_state_is_the_one_the_row_shows()
{
	if (!defined('PG_ERP_ENTRY')) {
		define('PG_ERP_ENTRY', true);
	}

	require_once(PG_FUNCTIONS_DIR . '/includes/erp/waybills.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/books_start.php');

	$facts = array('start' => 1000, 'outside' => true, 'resent' => true);
	$state = pg_erp_waybill_list_state_sql(erp_order_outside_sql('o', $facts), erp_order_before_books_sql('o', $facts), erp_order_sent_again_sql('o', $facts));
	$db = pg_test_sqlite();
	$shown = array('none' => 'open', 'draft' => 'drafted', 'invoiced' => 'invoiced', '' => 'open', 'invoiced_outside' => 'outside', 'before_books' => 'before', 'sent_again' => 'sent_again');

	foreach (array('issued', 'cancelled') as $status) {
		foreach (array(null, 'draft', 'issued', 'paid', 'cancelled') as $invoice) {
			foreach (array(null, array(0, 2000), array(1, 2000), array(0, 500), array(1, 500), array(0, 2000, 'resend_lost'), array(1, 2000, 'resend_lost'), array(0, 500, 'resend_lost'), array(0, 2000, 'exchange')) as $order) {
				$sql = 'SELECT ' . $state . ' FROM (SELECT ' . $db->quote($status) . ' AS status) w'
					. ' LEFT JOIN (SELECT 7 AS id, ' . $db->quote((string) $invoice) . ' AS status) i ON ' . (($invoice === null) ? '1 = 0' : '1 = 1')
					. ' LEFT JOIN (SELECT 9 AS id, ' . (int) ($order[0] ?? 0) . ' AS erp_invoiced_outside, ' . (int) ($order[1] ?? 0) . ' AS order_date, ' . $db->quote((string) ($order[2] ?? '')) . ' AS follows_kind) o ON ' . (($order === null) ? '1 = 0' : '1 = 1');
				$result = $db->query($sql);
				$row = array('invoice_id' => ($invoice === null) ? 0 : 7, 'invoice_status' => $invoice, 'erp_invoiced_outside' => $order[0] ?? null, 'order_date' => $order[1] ?? null, 'follows_kind' => $order[2] ?? null);
				$drawn = erp_waybill_invoice_state($row);
				$expected = ($status === 'cancelled') ? 'cancelled' : $shown[($drawn === 'none') ? erp_order_kept_out($row, 1000) : $drawn];

				pg_assert_same($expected, $result ? (string) $result->fetchColumn() : 'no answer', json_encode(array($status, $invoice, $order)));
			}
		}
	}
}

function test_erp_waybill_list_search_finds_what_the_cells_show()
{
	$search = pg_erp_waybill_list_search(pg_erp_waybill_list_state_sql('(1 = 0)', '(1 = 0)'));

	pg_assert_contains("DATE_FORMAT(w.issue_date, '" . ((DATE_FORMAT === 'month_day') ? '%c/%e/%Y' : '%e/%c/%Y') . "') LIKE '%9/26/2026%'", three_paged_lists_where($search, '9/26/2026'), 'a day as printed');
	pg_assert_false(strpos(three_paged_lists_where($search, 'Acme'), 'DATE_FORMAT') !== false, 'no day is written out for a word');
	pg_assert_contains("IN ('open', 'drafted', 'invoiced', 'outside', 'sent_again')", three_paged_lists_where($search, 'invoice'), 'a part of the status words');
	pg_assert_contains("LIKE '%12%'", three_paged_lists_where($search, '12'), 'a count of lines');
	pg_assert_same('', pg_erp_waybill_list_count_term('IRS2026'), 'a number is no count');
}

function test_verified_address_list_search_finds_what_the_cells_show()
{
	$search = pg_verified_address_list_search(array('US' => 'United States', 'TR' => 'Türkiye'));

	pg_assert_contains("CONCAT('#', verified_shipping_addresses.id)", three_paged_lists_where($search, '#9'), 'an address without a company by its number');
	pg_assert_contains("countries.code IN ('TR')", three_paged_lists_where($search, 'turkiye'), 'the country as the panel names it');
	pg_assert_contains("LIKE '%isik%'", three_paged_lists_where($search, 'IŞIK') . three_paged_lists_where($search, 'isik'), 'the letter i');
}

function test_duplicate_product_list_search_reads_the_columns_of_the_view()
{
	$search = function ($view) {
		return pg_duplicate_product_list_search(pg_duplicate_product_list_columns($view, true, array()), false);
	};

	pg_assert_contains("'Unlimited'", three_paged_lists_where($search('recurring_products'), 'unlimited'), 'a word a cell shows for 0');
	pg_assert_false(strpos(three_paged_lists_where($search('all_products'), 'unlimited'), "'Unlimited'") !== false, 'not in a view without the column');
	pg_assert_contains('search_zone.name', three_paged_lists_where($search('shippable_products'), 'europe'), 'the zones');
	pg_assert_contains("products.selection_type IN ('donation')", three_paged_lists_where($search('all_products'), 'donat'), 'the selection type');
	pg_assert_contains("FORMAT(products.price / 100, 2) LIKE '%12.50%'", three_paged_lists_where($search('all_products'), '$12.50'), 'the price as printed');

	foreach (three_paged_lists_product_views() as $view) {
		pg_assert_contains('products.enabled = 1', three_paged_lists_where($search($view), 'yes'), $view . ': a check mark\'s word');
	}
}

function test_duplicate_product_list_view_it_does_not_know_shows_every_product()
{
	pg_assert_same('low_stock_products', pg_duplicate_product_list_filter('low_stock_products'), 'a view of the Products screen');
	pg_assert_false(isset(pg_duplicate_product_list_views()['low_stock_products']), 'narrows nothing here');

	foreach (array(array('all_products'), null, '', "x' OR 1=1") as $value) {
		pg_assert_same('all_products', pg_duplicate_product_list_filter($value), 'not a view: ' . json_encode($value));
	}
}

function test_duplicate_product_list_copies_only_what_was_picked()
{
	$user = array('id' => 1, 'role' => 2);

	pg_assert_same(array(3, 70, 2427), pg_duplicate_product_list_selected_ids($user, '{"ids":["2427","3","70","3"]}'), 'the ids themselves, each once, lowest first');

	foreach (array('', null, '[]', '{"ids":[]}', '{"ids":["1 OR 1=1",{"a":1},0,-4]}', '{"condition":{"search":""}}', array('ids' => array(1))) as $value) {
		pg_assert_same(array(), pg_duplicate_product_list_selected_ids($user, $value), 'selects nothing: ' . json_encode($value));
	}
}

function test_duplicate_products_posts_the_selection_of_the_list()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/duplicate_products.php');
	$post = (string) strstr($source, 'validate_token_field();');

	pg_assert_contains('<input type="hidden" name="selection">', $source, 'the form carries the selection');
	pg_assert_contains("addEventListener(\\'pg-list-table:selection\\'", $source, 'filled by the list');
	pg_assert_contains("pg_duplicate_product_list_selected_ids(\$user, \$_POST['selection'] ?? '')", $post, 'and read after the token');
	pg_assert_contains('pg_bulk_result_limit_text()', $post, 'more than the limit is refused, not cut');
	pg_assert_contains('pg_catalog_product_binned((int) $product)', $post, 'a product binned meanwhile is left out');
}
