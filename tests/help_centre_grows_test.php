<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a help centre whose articles and categories are renamed, moved,
 * taken off the site and brought back: the search without the records that
 * are gone (includes/fn/site_search.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_search.php');

function test_help_centre_grows_search_item_record()
{
	pg_assert_same(array('code' => 'ABC123'), pg_search_item_record('help-article?r=ABC123', 'help-article'));
	pg_assert_same(array('name' => 'iade'), pg_search_item_record('help-article/iade', 'help-article'));
	pg_assert_same(array('name' => 'iade'), pg_search_item_record('help-article/Iade', 'help-article'), 'an address reads in any case');
	pg_assert_same(null, pg_search_item_record('help-article', 'help-article'), 'the page itself');
	pg_assert_same(null, pg_search_item_record('calendar-event?id=5', 'calendar-event'), 'an event');
	pg_assert_same(null, pg_search_item_record('help-articles/iade', 'help-article'), 'another page');
	pg_assert_same(null, pg_search_item_record('files/iade.pdf', ''), 'a file');
}

function test_help_centre_grows_search_leaves_gone_records_out()
{
	$items = array(
		array('url' => 'help-article/iade', 'page_id' => 4),
		array('url' => 'help-article/silinen', 'page_id' => 4),
		array('url' => 'help-article?r=GONE', 'page_id' => '4'),
		array('url' => 'help-article?r=LIVE', 'page_id' => 4),
		array('url' => 'blog/silinen', 'page_id' => 9),
		array('url' => 'help-article', 'page_id' => 4),
		array('url' => 'guide.pdf', 'page_id' => 0),
	);
	$kept = pg_search_items_keep_open($items, array(4 => 'help-article'), array(4 => array('codes' => array('LIVE' => true), 'names' => array('iade' => true))));
	pg_assert_same(array('help-article/iade', 'help-article?r=LIVE', 'blog/silinen', 'help-article', 'guide.pdf'), array_column($kept, 'url'));
	pg_assert_same(count($items), count(pg_search_items_keep_open($items, array(), array())), 'no page read, nothing left out');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/site_search.php');
	pg_assert_contains('return pg_search_items_open($items);', $source, 'every index search asks');
	$legacy = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_search_results.php');
	pg_assert_same(2, preg_match_all('/SELECT\s+(?:id,\s+)?page_id,\s+url,/', $legacy), 'the classic page reads the page of each row');
}
