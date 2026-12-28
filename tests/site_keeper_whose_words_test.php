<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for whose words a report or a list gives the Site keeper
 * (includes/workspace/site_keeper_whose_words.php): staff's stand, of any
 * other hand the figures and the record's number do.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_whose_words.php');

function test_site_keeper_whose_words_in_a_report()
{
	$row = array('label' => '/news/a-title', 'url' => '/news/a-title', 'views' => 9, 'page_id' => 4, 'page_name' => 'news', 'item_type' => 'form', 'item_id' => 7, 'title' => 'A title', 'record_id' => 7, 'form_name' => 'News');
	$page = array('label' => '/about', 'url' => '/about', 'views' => 5, 'page_id' => 4, 'page_name' => 'about', 'item_type' => null, 'item_id' => null, 'title' => null, 'record_id' => null, 'form_name' => null);
	$answer = array('report' => 'top_content', 'note' => 'Most viewed first.', 'figures' => array('data' => array($row, $page)));

	$cut = ws_keeper_words_clean($answer, '', array('page:4'));
	pg_assert_same(array('views' => 5, 'page_id' => 4, 'item_type' => null, 'item_id' => null, 'title' => null, 'record_id' => null, 'form_name' => null), $cut['figures']['data'][1], 'a page is told by its number');
	pg_assert_same(array('views' => 9, 'page_id' => 4, 'item_type' => 'form', 'item_id' => 7, 'record_id' => 7), $cut['figures']['data'][0], 'a visitor\'s record keeps its figures and number');
	pg_assert_same('Most viewed first.', $cut['note']);
	pg_assert_same(WS_KEEPER_WORDS_LEFT_OUT, $cut['words_left_out']);

	$cut = ws_keeper_words_clean($answer, '', array('form:7'));
	pg_assert_same('A title', $cut['figures']['data'][0]['title']);
	pg_assert_false(isset($cut['figures']['data'][0]['page_name']), 'the page it stands on is told by number');
	pg_assert_same(5, $cut['figures']['data'][1]['views']);
	pg_assert_false(isset($cut['figures']['data'][1]['label']));
}

function test_site_keeper_whose_words_of_clicks_and_findings()
{
	$clicks = array('figures' => array('from' => '2026-12-01', 'pages' => array(array('page_id' => 4, 'page_name' => 'about', 'views' => 5, 'top' => array('area' => 'main', 'role' => 'link', 'url' => '/x', 'label' => 'Words', 'clicks' => 3)))));
	$cut = ws_keeper_words_clean($clicks, 'page', array('page:4'));
	pg_assert_same(array('area' => 'main', 'role' => 'link', 'clicks' => 3), $cut['figures']['pages'][0]['top'], 'a label is the page as it was drawn');
	pg_assert_false(isset($cut['figures']['pages'][0]['page_name']));
	pg_assert_same('2026-12-01', $cut['figures']['from']);

	$one = array('figures' => array('pages' => array(), 'page' => array('page_id' => 4, 'page_name' => 'about', 'views' => 5, 'elements' => array(array('area' => 'main', 'label' => 'Words', 'clicks' => 3)))));
	$cut = ws_keeper_words_clean($one, 'page', array());
	pg_assert_same(array('page_id' => 4, 'views' => 5, 'elements' => array(array('area' => 'main', 'clicks' => 3))), $cut['figures']['page']);

	$seo = array('figures' => array('data' => array(array('entity_type' => 'product', 'entity_id' => 3, 'name' => 'Lamp', 'code' => 'title_long', 'severity' => 'error', 'detail' => 'Lamp', 'occurrences' => 1))));
	pg_assert_same(array('entity_type' => 'product', 'entity_id' => 3, 'code' => 'title_long', 'severity' => 'error', 'occurrences' => 1), ws_keeper_words_clean($seo, '', array())['figures']['data'][0]);

	$path = array('figures' => array('rows' => array(array('path' => '/typed', 'page_id' => null, 'record_id' => null, 'visits' => 2)), 'days' => array(array('day' => '2026-12-01', 'views' => 2))));
	$cut = ws_keeper_words_clean($path, '', array());
	pg_assert_same(array('page_id' => null, 'record_id' => null, 'visits' => 2), $cut['figures']['rows'][0], 'an address of no record is what somebody typed');
	pg_assert_same($path['figures']['days'], $cut['figures']['days'], 'figures by day stand');
}

function test_site_keeper_whose_words_of_speed_and_stock()
{
	$speed = array('figures' => array('order' => 'lcp', 'site' => array('views' => 4), 'pages' => array(array('page_id' => 4, 'page_name' => 'about', 'views' => 5, 'lcp' => array('p75' => 900)))));
	pg_assert_same(array('page_id' => 4, 'views' => 5, 'lcp' => array('p75' => 900)), ws_keeper_words_clean($speed, '', array())['figures']['pages'][0]);

	$stock = array('data' => array(array('id' => 90, 'product_id' => 3, 'name' => 'Lamp', 'quantity' => 2)));
	pg_assert_same(array('id' => 90, 'product_id' => 3, 'quantity' => 2), ws_keeper_words_clean($stock, 'product', array())['data'][0]);
	pg_assert_same('product:3', ws_keeper_words_record($stock['data'][0], 'product'), 'the product\'s number counts, not the line\'s');

	foreach (array('read_report' => 'vitals', 'read_site' => 'inventory') as $tool => $kind) {
		pg_assert_true(isset(ws_keeper_words_looked()[$tool][$kind]), $kind);
	}
}

function test_site_keeper_whose_words_of_a_shops_answers()
{
	// The answer of read_site for one product, as the site gives it.
	$one = array('kind' => 'products', 'read' => array('tag' => '<#product:29>', 'id' => 29, 'sku' => '29', 'name' => 'Lamp', 'price' => '$80,00', 'price_minor' => 8000, 'short_description' => 'A lamp',
		'inventory' => array('tracked' => false, 'quantity' => 0), 'updated_at' => '2026-12-28T00:59:01-06:00'));
	$bare = ws_keeper_words_clean($one, 'product', array());
	pg_assert_same(array('tag' => '<#product:29>', 'id' => 29, 'sku' => '29', 'price' => '$80,00', 'price_minor' => 8000, 'inventory' => array('tracked' => false, 'quantity' => 0), 'updated_at' => '2026-12-28T00:59:01-06:00'), $bare['read']);
	pg_assert_same(WS_KEEPER_WORDS_LEFT_OUT, $bare['words_left_out']);

	// Visits by campaign: the value is what stood in the address.
	$visits = array('report' => 'visitors', 'figures' => array('by' => 'utm_campaign', 'totals' => array('visits' => 1), 'rows' => array(array('value' => 'spring', 'visits' => 1))));
	pg_assert_same(array('unknown:1'), ws_keeper_facts_shown('read_report', array('report' => 'visitors', 'by' => 'utm_campaign'), $visits)['shown']);
	pg_assert_same(array(), ws_keeper_facts_shown('read_report', array('report' => 'visitors', 'by' => 'channel'), $visits)['shown']);
}

function test_site_keeper_whose_words_pages_and_products_are_told_by_number()
{
	$row = array('id' => 3, 'name' => 'Words', 'title' => 'Words', 'short_description' => 'Words', 'description' => 'Words', 'views' => 2);

	foreach (array('page', 'product', 'product_group') as $kind) {
		$cut = ws_keeper_words_clean(array('data' => array($row)), $kind, array($kind . ':3', 'form:3', 'file:3', 'words:3'));
		pg_assert_same(array('id' => 3, 'views' => 2), $cut['data'][0], $kind . ': whatever is said of it');
	}
}

function test_site_keeper_whose_words_of_files()
{
	$list = array('has_more' => false, 'data' => array(
		array('id' => 8, 'name' => 'boat.jpg', 'type' => 'jpg', 'size' => 90, 'description' => 'The boat'),
		array('id' => 9, 'name' => 'sent.jpg', 'type' => 'jpg', 'size' => 80, 'description' => 'Sent in'),
	));
	pg_assert_same($list, ws_keeper_words_clean($list, 'file', array('file:8', 'words:8', 'file:9', 'words:9')));
	$cut = ws_keeper_words_clean($list, 'file', array('file:8'));
	pg_assert_same(array('id' => 8, 'name' => 'boat.jpg', 'type' => 'jpg', 'size' => 90), $cut['data'][0], 'its description is not proved, the picture may be used');
	pg_assert_same(array('id' => 9, 'type' => 'jpg', 'size' => 80), $cut['data'][1], 'a visitor\'s file');
	pg_assert_same(array('id' => 9, 'type' => 'jpg', 'size' => 80), array_slice(ws_keeper_words_clean($list['data'][1], 'file', array()), 1), 'one file opened');
}

function test_site_keeper_whose_words_a_files_words_are_proved()
{
	$line = function ($after, $more = array(), $before = '') {
		return $more + array('action' => 'update', 'source' => 'panel', 'staff' => true, 'before' => array('description' => $before), 'after' => ($after === null) ? array('size' => 3) : array('description' => $after));
	};
	$holds = function ($now, $lines) {
		return ws_keeper_file_words_hold($now, 'description', $lines);
	};
	pg_assert_true($holds('The boat', array($line('The boat'))));
	pg_assert_true($holds('The boat', array($line('Old', array('source' => 'api')), $line('The boat', array(), 'Old'), $line(null))), 'staff wrote it anew');
	pg_assert_true($holds('The boat', array($line('The boat'), $line('The boat', array('source' => 'api'), 'The boat'))), 'a change of something else');
	pg_assert_true(ws_keeper_file_words_hold('boat.jpg', 'name', array(array('before' => array('name' => 'x.jpg'), 'after' => array('name' => 'boat.jpg')) + $line(null))), 'a name given');

	pg_assert_false($holds('The boat', array()), 'nothing tells who wrote it');
	pg_assert_false($holds('The boat', array($line('The boat', array('action' => 'create')))), 'a new file may be a copy');
	pg_assert_false($holds('The boat', array($line('The boat'), $line('Other', array('source' => 'api'), 'The boat'))), 'changed since');
	pg_assert_false($holds('A service\'s words', array($line('The boat'))), 'stored without a line');
	pg_assert_false($holds('The boat', array($line('The boat', array('staff' => false)))), 'a member');
	pg_assert_false($holds('The boat', array($line(array('truncated' => true, 'start' => 'The boat')))), 'kept in part');

	foreach (array('api', 'job', 'site') as $source) {
		pg_assert_false($holds('The boat', array($line('The boat', array('source' => $source)))), $source);
	}
}
