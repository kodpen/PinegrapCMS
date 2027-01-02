<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the RSS icon of a page (includes/fn/page_feed_icon.php): the
 * address of a page type's feed, the elements a converted page keeps the
 * icon as, and the page fact __page_feed that shows them and gives the link
 * its address.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_feed_icon.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/legacy_to_designer_plan.php');

// What a visitor gets of the converted page's elements when the page's own
// feed is at $address.
function _pfi_seen($address)
{
	$tree = array('type' => 'root', 'props' => array(), 'children' => pg_page_feed_icon_nodes('order form'));
	$prev = pg_page_record_begin();
	$html = pg_page_record_mark(_render_tree_node($tree, 0, 0));
	$html = pg_page_facts_apply($html, true, array('__page_feed' => $address));
	pg_page_record_end($prev);
	return $html;
}

function test_page_feed_path_by_type()
{
	pg_assert_same('events?rss=true', pg_page_type_feed_path('calendar view', 'events'));
	pg_assert_same('order-exam?rss=true', pg_page_type_feed_path('order form', 'order-exam'));
	pg_assert_same('blog?rss=true', pg_page_type_feed_path('form list view', 'blog', array('fields' => true)));
	pg_assert_same('', pg_page_type_feed_path('form list view', 'blog', array('fields' => false)), 'a form with no RSS field');
	pg_assert_same('shop?rss=true', pg_page_type_feed_path('catalog', 'shop'));
	pg_assert_same('shop/Office%20Chairs?rss=true', pg_page_type_feed_path('catalog', 'shop', array('segment' => 'Office Chairs')), 'the group the address opens');
	pg_assert_same('', pg_page_type_feed_path('catalog', 'shop', array('searched' => true)), 'search results');
	pg_assert_same('item/chairs?rss=true', pg_page_type_feed_path('catalog detail', 'item', array('segment' => 'chairs', 'group' => 'chairs')));
	pg_assert_same('', pg_page_type_feed_path('catalog detail', 'item', array('segment' => 'chair')), 'one product has no feed');
	foreach (array('standard', 'form item view', 'calendar event view', 'custom form', '') as $type) {
		pg_assert_same('', pg_page_type_feed_path($type, 'page'), $type);
	}
}

// A converted catalog page shows search results only where its widget
// searches; else the address's query= changes nothing and the icon stays.
function test_page_feed_searched_as_the_widget_reads_it()
{
	$on = array('widget_id' => 3, 'cfg' => array('search_enabled' => true));
	pg_assert_true(pg_page_list_searched($on, 'chair'));
	pg_assert_false(pg_page_list_searched($on, ' '));
	pg_assert_false(pg_page_list_searched($on, array('chair')), 'a list is no search');
	pg_assert_false(pg_page_list_searched($on, null));
	pg_assert_false(pg_page_list_searched(array('cfg' => array('search_enabled' => false)), 'chair'));
	pg_assert_false(pg_page_list_searched(null, 'chair'));
}

// Who may not see the page, a shop switched off and an item that is gone
// are decided before anything is read.
function test_page_feed_gate()
{
	pg_assert_true(pg_page_feed_allowed('catalog', 'public', false, true));
	pg_assert_false(pg_page_feed_allowed('catalog', 'public', false, false), 'the shop is off');
	pg_assert_true(pg_page_feed_allowed('calendar view', 'public', false, false), 'a calendar does not depend on the shop');
	pg_assert_false(pg_page_feed_allowed('catalog', 'public', true, true), 'the product group is gone');
	pg_assert_false(pg_page_feed_allowed('order form', 'private', false, true), 'a page with restricted access');
	pg_assert_false(pg_page_feed_allowed('standard', 'public', false, true), 'a page type with no feed');
}

function test_page_feed_icon_is_drawn_as_the_classic_one()
{
	$html = _pfi_seen('/order-exam?rss=true');
	pg_assert_same(1, preg_match('~<div class="software_rss_link" style="margin-top: ?\.5em; margin-bottom: ?\.5em;?">\s*<a href="/order-exam\?rss=true"[^>]*>\s*<img src="[^"]*/assets/images/icon_rss\.png"[^>]*>\s*</a>\s*</div>~', $html), $html);
	foreach (array('alt="RSS"', 'width="27"', 'height="20"') as $part) pg_assert_contains($part, $html);
	pg_assert_same(false, strpos($html, 'pg-pf'), 'no marker is left');
	pg_assert_same(false, strpos($html, '{pg-'), 'no placeholder is left');
}

function test_page_feed_icon_goes_with_its_box_without_a_feed()
{
	pg_assert_same('', trim(_pfi_seen('')));

	// A drawing that is not told the page's feed draws no icon either.
	$tree = array('type' => 'root', 'props' => array(), 'children' => pg_page_feed_icon_nodes('catalog'));
	pg_assert_same('', trim(pg_page_facts_apply(_render_tree_node($tree, 0, 0), true)));
}

function test_page_feed_address_is_escaped_once()
{
	pg_assert_contains('href="/a%26b/c?x=1&amp;rss=true"', _pfi_seen('/a%26b/c?x=1&rss=true'));
	pg_assert_contains('href=""', _pfi_seen('javascript:alert(1)'), 'not an address of the site');
}

// Only a page that holds the elements asks for the address, and the words a
// visitor wrote are never filled.
function test_page_feed_asked_by_the_elements_alone()
{
	$tree = array('type' => 'root', 'props' => array(), 'children' => pg_page_feed_icon_nodes('catalog'));
	pg_assert_true(pg_page_fact_named(_render_tree_node($tree, 0, 0), '__page_feed'));
	pg_assert_false(pg_page_fact_named('<p>a page of the designer</p>', '__page_feed'));
	$prev = pg_page_record_begin();
	$said = '<p>{pg-ru:__page_feed}</p>';
	pg_assert_same($said, pg_page_facts_apply($said, true, array('__page_feed' => '/shop?rss=true')));
	pg_page_record_end($prev);
}

function test_page_feed_icon_only_for_types_with_a_feed()
{
	foreach (array('form list view', 'calendar view', 'order form', 'catalog', 'catalog detail') as $type) {
		pg_assert_same(1, count(pg_page_feed_icon_nodes($type)), $type);
	}
	foreach (array('form item view', 'photo gallery', 'login', '') as $type) pg_assert_same(array(), pg_page_feed_icon_nodes($type), $type);
}

// The types step puts the icon right after the widget; the editor's tree
// check takes it, and a page with no such element is not touched.
function test_page_feed_icon_follows_the_widget()
{
	$own = array('_id' => 'n7', 'type' => 'region', 'props' => array('regionType' => 'system', 'regionName' => ''), 'children' => array());
	$after = array('type' => 'region', 'props' => array('regionType' => 'page'), 'children' => array());
	$ref = array('type' => 'shared_ref', 'props' => array('sharedId' => 12), 'children' => array());
	$count = 0;
	$out = pg_ltd_type_splice(array('type' => 'root', 'props' => array(), 'children' => array($own, $after)), $ref, $count, pg_page_feed_icon_nodes('order form'));
	pg_assert_same(array('shared_ref', 'semantic', 'region'), array_map(function ($n) { return $n['type']; }, $out['children']));
	pg_assert_same('software_rss_link', $out['children'][1]['props']['cssClass']);

	$run = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/legacy_to_designer_run.php');
	pg_assert_contains('pg_ltd_type_splice($trees[$page_id], pg_page_type_box($type, $ref), $count, $around[\'after\'], $around[\'before\']);', $run);
}

// A theme spaces the icon by the classic box before it.
function test_page_feed_icon_stands_after_the_classic_box()
{
	$ref = array('type' => 'shared_ref', 'props' => array('sharedId' => 12), 'children' => array());
	foreach (array('form list view' => 'software_form_list_view', 'calendar view' => 'software_calendar_view', 'order form' => 'software_order_form') as $type => $class) {
		$box = pg_page_type_box($type, $ref);
		pg_assert_same(array('semantic', $class, array($ref)), array($box['type'], $box['props']['cssClass'], $box['children']), $type);
	}
	pg_assert_same($ref, pg_page_type_box('catalog', $ref));
}

// The classic icon and the converted page's ask one function.
function test_page_feed_address_has_one_reader()
{
	$content = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_page_content.php');
	pg_assert_contains('$output_rss_url = h(pg_page_type_feed_address($system_region_properties, get_layout_type(', $content);
	pg_assert_contains("pg_page_own_feed_address(", $content);
	pg_assert_contains("\$pg_own_feed !== ''", $content, 'the head announces it');
}
