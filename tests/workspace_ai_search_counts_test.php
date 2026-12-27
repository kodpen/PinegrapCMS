<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the number a search tells the model
 * (includes/workspace/ai_search_counts.php): never the length of a cut page.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/search_ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_search_counts.php');

function test_ws_search_count_told_is_never_the_page()
{
	pg_assert_same(array('count' => 3), ws_search_count_told(3, true));
	pg_assert_same(array('count' => 0), ws_search_count_told(0, true));

	$told = ws_search_count_told(10, false, 130);
	pg_assert_same(array(130, 10), array($told['count'], $told['shown']));
	pg_assert_contains('10 of the 130', $told['more']);
	pg_assert_same(array('count' => 10), ws_search_count_told(10, false, 10));

	foreach (array(null, 4) as $total) {
		$told = ws_search_count_told(10, false, $total);
		pg_assert_true(!isset($told['count']), 'an unknown whole is not called a count');
		pg_assert_same(10, $told['shown']);
	}
}

function test_ws_search_count_records_only_where_the_rights_are_in_the_query()
{
	foreach (array('task', 'channel', 'calendar_event', 'plan', 'user', 'dept', 'all', 'invoice') as $type) {
		pg_assert_same(null, ws_search_count_records(array('role' => 3), $type, ''), $type);
	}

	foreach (ws_ref_search_scoped_kinds() as $type) {
		pg_assert_true(isset(ws_record_kinds()[$type]['search']['from']), $type);
	}
}

function test_ws_search_shop_count_keeps_the_filters()
{
	$total = 'o.total';
	$list = ws_search_ai_order_sql('', array('from' => 100), 60, 0, $total);
	$count = ws_search_ai_order_sql('', array('from' => 100), 0, 0, $total);
	pg_assert_contains('SELECT COUNT(*) FROM orders o WHERE ', $count);
	pg_assert_true(strpos($count, 'LIMIT') === false);
	pg_assert_contains(substr($count, strpos($count, 'WHERE ')), $list, 'the same conditions');

	$list = ws_search_ai_product_sql('', array('enabled' => 1), 60, 0, ' AND recycled = 0');
	$count = ws_search_ai_product_sql('', array('enabled' => 1), 0, 0, ' AND recycled = 0');
	pg_assert_contains("products.enabled = '1'", $count);
	pg_assert_contains(substr($count, strpos($count, 'WHERE ')), $list, 'the same conditions');
}

function test_ws_search_lists_take_their_number_from_one_place()
{
	foreach (array('ai.php', 'search_ai.php', 'record_ai.php', 'record_ai_site.php', 'ai_content_kinds.php', 'ai_store_kinds.php', 'mail_ai.php', 'runs_ai.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file);
		pg_assert_contains('ws_search_count_told(', $source, $file);
		pg_assert_same(0, preg_match("/'(results|runs|conversations)'\s*=> \\$\w+,\s*'count'\s*=> count\(/", $source), $file . ' calls a page a count');
	}
}
