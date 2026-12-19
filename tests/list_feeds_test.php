<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the feeds of a page that carries several lists
 * (includes/fn/widgets.php): which lists get a feed
 * (pg_sw_list_feed_candidates()), the <link rel="alternate"> entries the
 * page announces (pg_sw_list_feed_links()) and the list a ?list= address
 * names (pg_sw_list_feed_pick()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function _list_feeds_test_first()
{
	return array('id' => 11, 'sort' => 0, 'output_title' => 'example.com - Home', 'output_url' => '/home?rss=true');
}

function _list_feeds_test_list($id, $name, $path = '/home', $query = '')
{
	return array('id' => $id, 'kind' => 'form', 'name' => $name, 'path' => $path, 'query' => $query);
}

function test_list_feed_candidates_in_page_order()
{
	$widgets = array(
		array('id' => 30, 'cfg' => array('regionType' => 'catalog_listing', 'product_group_id' => 4)),
		array('id' => 11, 'cfg' => array('regionType' => 'form_list_view')),
		array('id' => 12, 'cfg' => array('regionType' => 'blog_list', 'access_control' => 'public')),
		array('id' => 13, 'cfg' => array('regionType' => 'form_item_view')),
		array('id' => 14, 'cfg' => array('regionType' => 'menu')),
	);
	pg_assert_same(array(30, 11, 12), array_column(pg_sw_list_feed_candidates($widgets, array('ecommerce' => true)), 'id'), 'lists only, in page order');
	pg_assert_same(array('catalog', 'form', 'form'), array_column(pg_sw_list_feed_candidates($widgets, array('ecommerce' => true)), 'kind'), 'their kinds');
}

function test_list_feed_candidates_skip_a_list_that_is_not_public()
{
	$widgets = array(
		array('id' => 11, 'cfg' => array('regionType' => 'form_list_view', 'access_control' => 'members')),
		array('id' => 12, 'cfg' => array('regionType' => 'form_list_view', 'viewer_filter' => 1)),
		array('id' => 13, 'cfg' => array('regionType' => 'form_list_view')),
	);
	pg_assert_same(array(13), array_column(pg_sw_list_feed_candidates($widgets), 'id'), 'a private or viewer filtered list gets no feed');
	pg_assert_same(array(), pg_sw_list_feed_candidates('x'), 'no widgets');
}

function test_list_feed_links_two_lists()
{
	$lists = array(_list_feeds_test_list(11, 'Rooms'), _list_feeds_test_list(12, 'Journal & news'));
	pg_assert_same(array(
		array('sort' => 0, 'output_title' => 'example.com - Rooms', 'output_url' => '/home?rss=true'),
		array('sort' => 0.001, 'output_title' => 'example.com - Journal &amp; news', 'output_url' => '/home?list=12&amp;rss=true'),
	), pg_sw_list_feed_links($lists, _list_feeds_test_first(), 'example.com'), 'the first keeps ?rss=true, each is named after its list');
}

function test_list_feed_links_first_first_others_in_page_order()
{
	$lists = array(
		_list_feeds_test_list(30, 'Office', '/home/office'),
		_list_feeds_test_list(11, 'Rooms'),
		_list_feeds_test_list(12, '', '/home', 'tag=a b'),
	);
	$links = pg_sw_list_feed_links($lists, _list_feeds_test_first(), 'example.com');
	pg_assert_same(array('/home?rss=true', '/home/office?list=30&amp;rss=true', '/home?tag=a b&amp;list=12&amp;rss=true'), array_column($links, 'output_url'), 'drill segment and filter query stay');
	pg_assert_same('example.com - Home', $links[2]['output_title'], 'a list without a name keeps the page title');
	$sorted = $links;
	sort($sorted);
	pg_assert_same($links, $sorted, 'sort() keeps the order');
}

function test_list_feed_links_one_list_unchanged()
{
	$first = _list_feeds_test_first();
	$same = array(array('sort' => 0, 'output_title' => 'example.com - Home', 'output_url' => '/home?rss=true'));
	pg_assert_same($same, pg_sw_list_feed_links(array(_list_feeds_test_list(11, 'Rooms')), $first, 'example.com'), 'one list announces what it announced');
	pg_assert_same($same, pg_sw_list_feed_links(array(), $first, 'example.com'), 'no list');
	pg_assert_same($same, pg_sw_list_feed_links(array(_list_feeds_test_list(12, 'A'), _list_feeds_test_list(13, 'B')), $first, 'example.com'), 'the first not among them');
}

function test_list_feed_pick_unknown_id()
{
	$lists = array(_list_feeds_test_list(11, 'Rooms'), _list_feeds_test_list(12, 'Journal'));
	pg_assert_same(12, pg_sw_list_feed_pick($lists, '12')['id'], 'a list of the page');
	pg_assert_same(null, pg_sw_list_feed_pick($lists, '99'), 'an id the page does not carry');
	pg_assert_same(null, pg_sw_list_feed_pick($lists, '12abc'), 'not a plain number');
	pg_assert_same(null, pg_sw_list_feed_pick($lists, '012'), 'a leading zero');
	pg_assert_same(null, pg_sw_list_feed_pick($lists, array('12')), 'an array');
	pg_assert_same(null, pg_sw_list_feed_pick($lists, ''), 'empty');
}

// A record page announces the list page's feed of its own records: the page's
// ?rss=true only when that answers from the list linking here.
function test_record_list_feed_query()
{
	$news   = array('id' => 21, 'cfg' => array('regionType' => 'form_list_view', 'detail_page_id' => 7));
	$events = array('id' => 22, 'cfg' => array('regionType' => 'blog_list', 'detail_page_id' => 8));
	$widgets = array($news, $events);
	$feeds = array(
		array('id' => 21, 'kind' => 'form', 'feed' => array('widget' => $news)),
		array('id' => 22, 'kind' => 'form', 'feed' => array('widget' => $events)),
	);
	pg_assert_same('', pg_sw_record_list_feed_query($widgets, $feeds, 21, 7), 'the first list: ?rss=true');
	pg_assert_same('list=22', pg_sw_record_list_feed_query($widgets, $feeds, 21, 8), 'a further list: its own feed');
	pg_assert_same('list=21', pg_sw_record_list_feed_query($widgets, $feeds, 0, 7), 'the page feeds a record view first');
	pg_assert_same(null, pg_sw_record_list_feed_query($widgets, array($feeds[0]), 21, 8), 'a list linking here that is not fed');
	pg_assert_same('', pg_sw_record_list_feed_query(array(), array(), 0, 8), 'a classic list page');
}

// A page whose ?rss=true answers none of its lists (its first form list is
// for members only) announced nothing, while its public list's feed answered
// at ?list=<id>&rss=true: each public list is announced there.
function test_list_feed_links_without_a_page_feed()
{
	$first = array('id' => 0, 'sort' => 0, 'output_title' => 'example.com - Home', 'output_url' => '');
	$links = pg_sw_list_feed_links(array(_list_feeds_test_list(12, 'Journal'), _list_feeds_test_list(13, '')), $first, 'example.com');
	pg_assert_same(array('/home?list=12&amp;rss=true', '/home?list=13&amp;rss=true'), array_column($links, 'output_url'), 'each list at its list= address');
	pg_assert_same(array('example.com - Journal', 'example.com - Home'), array_column($links, 'output_title'), 'named after its list, else the page');
	pg_assert_same(array(), pg_sw_list_feed_links(array(), $first, 'example.com'), 'no list, no link');

	$source = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/get_page_content.php');
	pg_assert_true(strpos($source, '$_pg_sw_no_page_feed') !== false, 'get_page_content.php announces the lists of a page without a feed');
}
