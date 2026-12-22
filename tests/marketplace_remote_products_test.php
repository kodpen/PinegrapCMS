<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the stored marketplace catalogue
 * (includes/api/outbound/remote_products.php): two marketplace codes that
 * differ only by case or Turkish letters stay two products, in the table, in
 * the SQL that says a row is matched and in the code that compares codes.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/remote_products.php');

// escape() asks the connection class; without a database it falls back to
// addslashes() once the class exists.
function remote_products_test_db_stub()
{
	if (!class_exists('db')) {
		class db
		{
			public static $con;
		}
	}
}

function remote_products_test_source($path)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $path);
}

function test_marketplace_remote_products_table_compares_codes_byte_for_byte()
{
	$migration = remote_products_test_source('includes/migrations/2026.11.0.php');

	pg_assert_contains('upgrade_2026_11_0_marketplace_remote_products(); // 11.0.40', $migration, 'the step is called');
	pg_assert_contains('remote_code          VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin', $migration,
		'"ABC-1" and "abc-1", "ŞAPKA-01" and "SAPKA-01" are two rows, not one row the second overwrites');
	pg_assert_contains('UNIQUE KEY idx_code (account_id, remote_code(191))', $migration);
	pg_assert_contains("'marketplace_remote_products',", remote_products_test_source('install/index.php'),
		'a reinstall drops it with the other tables (get_tables())');
}

function test_marketplace_remote_products_matched_sql_compares_bytes_and_keeps_the_index()
{
	$sql = mp_remote_products_matched_sql();

	pg_assert_contains('(marketplace_product_map.remote_code = marketplace_remote_products.remote_code COLLATE utf8mb4_unicode_ci)', $sql,
		'compared in the map column\'s collation, so its index is used');
	pg_assert_contains('(CAST(marketplace_product_map.remote_code AS BINARY) = CAST(marketplace_remote_products.remote_code AS BINARY))', $sql,
		'and byte for byte, so a twin is not counted as matched');
}

function test_marketplace_remote_products_map_code_sql_is_exact()
{
	remote_products_test_db_stub();

	$sql = mp_remote_products_map_code_sql("ab'c");

	pg_assert_contains("(marketplace_product_map.remote_code = 'ab\\'c')", $sql);
	pg_assert_contains("(CAST(marketplace_product_map.remote_code AS BINARY) = CAST('ab\\'c' AS BINARY))", $sql);
}

function test_marketplace_remote_products_unmatched_rows_keep_a_twin_code()
{
	$rows = array(
		array('id' => 1, 'remote_code' => 'ABC-1'),
		array('id' => 2, 'remote_code' => 'abc-1'),
		array('id' => 3, 'remote_code' => 'ŞAPKA-01'),
		array('id' => 4, 'remote_code' => 'SAPKA-01'),
	);

	$left = mp_remote_products_unmatched_rows($rows, array('ABC-1', 'ŞAPKA-01'));

	pg_assert_same(array(2, 4), array_map(function ($row) { return $row['id']; }, $left),
		'only the exact codes count as matched');
}

function test_marketplace_remote_products_same_code_is_exact()
{
	pg_assert_true(mp_remote_products_same_code('ABC-1', 'ABC-1'));
	pg_assert_false(mp_remote_products_same_code('ABC-1', 'abc-1'));
	pg_assert_false(mp_remote_products_same_code('ŞAPKA-01', 'SAPKA-01'));
}

// A read that reaches the page ceiling used to answer "not done, next 2000";
// the screen asked for page 2000 again at once, the loop ran no page and gave
// the same answer, so the screen kept asking for ever.
function test_marketplace_remote_products_read_stops_at_the_page_ceiling()
{
	pg_assert_true(mp_remote_products_page_allowed(0));
	pg_assert_true(mp_remote_products_page_allowed(1999));
	pg_assert_false(mp_remote_products_page_allowed(2000), 'page 2000 is past the ceiling');
	pg_assert_false(mp_remote_products_page_allowed(2500));

	$source = remote_products_test_source('includes/api/outbound/remote_products.php');

	pg_assert_contains("if (!mp_remote_products_page_allowed(\$page)) {", $source,
		'the read checks the ceiling before every page');
	pg_assert_false(strpos($source, 'while ($page < 2000)') !== false,
		'the ceiling no longer ends the stretch as "not done", which the screen asks again for ever');
}

// Remove match left the row's suggestion "sure": it went back to Suggested
// with its sure tag and the next "Accept all sure" matched again the very
// pair the operator had just taken apart.
function test_marketplace_remote_products_unmatch_drops_the_sure_flag()
{
	$source = remote_products_test_source('includes/api/outbound/remote_products.php');

	$start = strpos($source, 'function mp_remote_products_unmatch(');
	$body = substr($source, $start, strpos($source, 'function mp_remote_products_dismiss(') - $start);

	pg_assert_contains("UPDATE marketplace_remote_products SET suggestion_sure = '0'", $body,
		'the row is no longer accepted by "Accept all sure"');
	pg_assert_contains("WHERE (id = '\" . e((int) \$row['id']) . \"')", $body, 'only this row');
}

// The catalogue view's search box: remote_code is utf8mb4_bin, so a plain
// LIKE on it told case apart and "abc" did not find "ABC-1", while the title,
// the barcode and the shop view's search ignore case.
function test_marketplace_remote_products_search_ignores_case_in_the_code()
{
	remote_products_test_db_stub();

	pg_assert_same('', mp_remote_products_search_sql('  '), 'an empty box adds nothing');

	$sql = mp_remote_products_search_sql(' abc_1 ');

	pg_assert_contains("(remote_code COLLATE utf8mb4_unicode_ci LIKE '%abc\\\\_1%')", $sql,
		'the code is searched case-blind, an underscore taken literally');
	pg_assert_contains("(title LIKE '%abc\\\\_1%')", $sql);
	pg_assert_contains("(barcode LIKE '%abc\\\\_1%')", $sql);
}

// A suggestion whose shop product was deleted or put in the Recycle Bin since
// the read stayed under Suggested and in the sure count: the row offered a
// product the shop no longer lists (Accept refused it) and "Accept all sure"
// answered with refusals. Such a row is drawn and counted as unmatched.
function test_marketplace_remote_products_suggestion_of_a_product_gone_is_not_offered()
{
	$live = mp_remote_products_suggestion_live_sql();

	pg_assert_contains('EXISTS (SELECT 1 FROM products WHERE (products.id = marketplace_remote_products.suggested_product_id)', $live);

	pg_assert_contains(" AND " . $live, mp_remote_products_filter_sql('suggested'), 'Suggested holds live products only');
	pg_assert_contains(" AND NOT " . $live, mp_remote_products_filter_sql('unmatched'), 'a gone product leaves the row unmatched');
	pg_assert_false(strpos(mp_remote_products_filter_sql('unmatched'), "(suggested_product_id = '0')") !== false,
		'the stored id alone no longer decides');

	$source = remote_products_test_source('includes/api/outbound/remote_products.php');

	pg_assert_contains('function mp_remote_products_shop_rows($ids, $live = false)', $source);
	pg_assert_contains("mp_remote_products_shop_rows(\$suggested_ids, true)", $source,
		'the list draws a suggestion only with a live product');
	pg_assert_contains("mp_remote_products_shop_rows(array((int) \$row['suggested_product_id']), true)",
		remote_products_test_source('marketplace_products.php'), 'and so does a row drawn again');
}

// "Continue reading" from page N with a run the server does not take (a day
// old, or from the future) went on from page N under a new run: the rows of
// pages 0 to N-1 kept the old stamp, and the end of the read deleted them as
// "no longer on the marketplace", with their dismissals.
function test_marketplace_remote_products_read_start_restarts_with_a_new_run()
{
	$now = 1800000000;

	pg_assert_same(array(0, $now), mp_remote_products_read_start(0, $now - 60, $now), 'page 0 starts a new read');
	pg_assert_same(array(7, $now - 60), mp_remote_products_read_start(7, $now - 60, $now), 'a read goes on under its run');
	pg_assert_same(array(0, $now), mp_remote_products_read_start(7, $now - 86401, $now),
		'a run past a day starts again from the first page');
	pg_assert_same(array(0, $now), mp_remote_products_read_start(7, $now + 5, $now), 'so does one from the future');
	pg_assert_same(array(0, $now), mp_remote_products_read_start(7, 0, $now), 'and none at all');
	pg_assert_same(array(0, $now), mp_remote_products_read_start(-3, $now - 60, $now));

	pg_assert_contains('list($page, $run) = mp_remote_products_read_start(',
		remote_products_test_source('marketplace_products.php'), 'the screen\'s read takes it');
}

function test_remote_products_shop_name_keeps_a_less_than_sign()
{
	pg_assert_same('Cable <5 m, red', mp_remote_products_shop_name(array('short_description' => 'Cable <5 m, red', 'title' => 'x', 'name' => 'C5')), 'a measure is part of the name');
	pg_assert_same('Mocha & Chair', mp_remote_products_shop_name(array('short_description' => '<p>Mocha &amp; <b>Chair</b></p>')), 'an editor\'s markup goes, entities are read');
	pg_assert_same('Page title', mp_remote_products_shop_name(array('short_description' => '<br>', 'title' => 'Page title', 'name' => 'C5')), 'an empty name falls to the title');
	pg_assert_same('C5', mp_remote_products_shop_name(array('short_description' => '', 'title' => '', 'name' => 'C5')), 'then to the code');
	pg_assert_same('', mp_remote_products_shop_name(array('name' => 'C5'), false));
}
