<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the date and the order search_records tells of what it finds
 * (includes/workspace/ai_search_dates.php): a file, an order or an invoice
 * is not opened only to learn when it is from.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_search_dates.php');

function test_a_hit_says_its_date_in_the_sites_zone()
{
	$zone = date_default_timezone_get();
	date_default_timezone_set('Europe/Istanbul');

	$columns = ws_ai_search_date_columns();
	$found = array(array('tag' => '<#file:7>', 'name' => 'a.png'), array('tag' => '<#file:9>', 'name' => 'b.png'), array('tag' => '<#file:8>', 'name' => 'c.png'));
	// 24 December 22:22 UTC is the next day in Istanbul; SQLite and an older mysqli give the time as text.
	$dated = ws_ai_search_dates_put($found, $columns['file'], array(7 => 1798150920, 8 => '1798150920', 9 => 0));
	pg_assert_same(pg_short_time_text(1798150920, 'date_and_time'), $dated[0]['at']);
	pg_assert_same(pg_short_time_text(1798150920, 'date_and_time'), $dated[2]['at']);
	pg_assert_contains('01:22', $dated[0]['at']);
	pg_assert_contains('25', $dated[0]['at']);
	pg_assert_same($found[1], $dated[1], 'a record that keeps none');

	$hit = array(array('tag' => '<#invoice:7>', 'name' => 'Invoice'));
	pg_assert_same('2026-12-24', ws_ai_search_dates_put($hit, $columns['invoice'], array(7 => '2026-12-24'))[0]['issued']);
	pg_assert_same($hit, ws_ai_search_dates_put($hit, $columns['invoice'], array(7 => '0000-00-00')));
	pg_assert_same($hit, ws_ai_search_dated('page', $hit), 'a kind without one reads nothing');

	date_default_timezone_set($zone);
}

function test_the_answer_says_the_order_the_search_gives()
{
	pg_assert_same('newest first; at: when it was added or last changed', ws_ai_search_order('file', ''));
	pg_assert_same(ws_ai_search_order('file', ''), ws_ai_search_order('file', 'logo'), 'a word narrows files, it does not sort them');
	pg_assert_same('newest first', ws_ai_search_order('order', ''));
	pg_assert_same('', ws_ai_search_order('order', '1042'), 'the order of that number first');
	pg_assert_same('by name', ws_ai_search_order('page', ''));
	pg_assert_same('', ws_ai_search_order('all', 'logo'));

	// A sort changed in the registry is changed in the words too, and a kind
	// that puts better matches first says no order for a word.
	foreach (ws_record_kinds() as $kind => $info) {
		$search = $info['search'] ?? null;

		if (!$search) {
			continue;
		}

		$said = ws_ai_search_order($kind, '');
		$newest = (bool) preg_match('/\.id DESC$|timestamp DESC$/', $search['sort']);
		pg_assert_same($newest, strpos($said, 'newest') !== false, $kind . ': ' . $search['sort']);

		if ($search['people'] || $search['number'] || isset($search['rank'])) {
			pg_assert_same('', ws_ai_search_order($kind, 'word'), $kind);
		}
	}

	$run = pg_test_function_source('ws_ai_tool_run');
	pg_assert_contains("\$found = (\$order !== '') ? ws_ai_search_dated(\$type, \$found) : \$found;", $run);
	pg_assert_contains("array('order' => \$order)", $run);
}
