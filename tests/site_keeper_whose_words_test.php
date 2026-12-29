<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for whose words a run of the Site keeper is given
 * (includes/workspace/site_keeper_whose_words.php): of a known other hand the
 * figures and the record's number in a list, and a mark on the run that opens
 * it; what is not known is told.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/outside_words.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_second_facts.php');

function test_site_keeper_whose_words_in_a_report()
{
	$row = array('label' => '/news/a-title', 'url' => '/news/a-title', 'views' => 9, 'page_id' => 4, 'page_name' => 'news', 'item_type' => 'form', 'item_id' => 7, 'title' => 'A title', 'record_id' => 7, 'form_name' => 'News');
	$page = array('label' => '/about', 'url' => '/about', 'views' => 5, 'page_id' => 4, 'page_name' => 'about', 'item_type' => null, 'item_id' => null, 'title' => null, 'record_id' => null, 'form_name' => null);
	$answer = array('report' => 'top_content', 'note' => 'Most viewed first.', 'figures' => array('data' => array($row, $page)));

	pg_assert_same($answer, ws_keeper_words_clean($answer, '', array('form:7', 'page:4')), 'staff\'s words stand');

	$cut = ws_keeper_words_clean($answer, '', array('page:4'));
	pg_assert_same($page, $cut['figures']['data'][1], 'a page of staff');
	pg_assert_same(array('views' => 9, 'page_id' => 4, 'item_type' => 'form', 'item_id' => 7, 'record_id' => 7), $cut['figures']['data'][0], 'a visitor\'s record keeps its figures and number');
	pg_assert_same('Most viewed first.', $cut['note']);
	pg_assert_same(WS_KEEPER_WORDS_LEFT_OUT, $cut['words_left_out']);

	$cut = ws_keeper_words_clean($answer, '', array('form:7'));
	pg_assert_same('A title', $cut['figures']['data'][0]['title']);
	pg_assert_false(isset($cut['figures']['data'][0]['page_name']), 'the page it stands on is of another hand');
	pg_assert_same(5, $cut['figures']['data'][1]['views']);
	pg_assert_false(isset($cut['figures']['data'][1]['label']));
}

function test_site_keeper_whose_words_of_clicks_and_findings()
{
	$clicks = array('figures' => array('from' => '2026-12-01', 'pages' => array(array('page_id' => 4, 'page_name' => 'about', 'views' => 5, 'top' => array('area' => 'main', 'role' => 'link', 'url' => '/x', 'label' => 'Words', 'clicks' => 3)))));
	$cut = ws_keeper_words_clean($clicks, 'page', array('page:4'));
	pg_assert_same(array('area' => 'main', 'role' => 'link', 'clicks' => 3), $cut['figures']['pages'][0]['top'], 'a label is the page as it was drawn');
	pg_assert_same('about', $cut['figures']['pages'][0]['page_name']);
	pg_assert_same('2026-12-01', $cut['figures']['from']);

	$one = array('figures' => array('pages' => array(), 'page' => array('page_id' => 4, 'page_name' => 'about', 'views' => 5, 'elements' => array(array('area' => 'main', 'label' => 'Words', 'clicks' => 3)))));
	$cut = ws_keeper_words_clean($one, 'page', array());
	pg_assert_same(array('page_id' => 4, 'views' => 5, 'elements' => array(array('area' => 'main', 'clicks' => 3))), $cut['figures']['page']);

	$seo = array('figures' => array('data' => array(array('entity_type' => 'product', 'entity_id' => 3, 'name' => 'Lamp', 'code' => 'title_long', 'severity' => 'error', 'detail' => 'Lamp', 'occurrences' => 1))));
	pg_assert_same($seo, ws_keeper_words_clean($seo, '', array('product:3')));
	pg_assert_same(array('entity_type' => 'product', 'entity_id' => 3, 'code' => 'title_long', 'severity' => 'error', 'occurrences' => 1), ws_keeper_words_clean($seo, '', array())['figures']['data'][0]);

	$path = array('figures' => array('rows' => array(array('path' => '/typed', 'page_id' => null, 'record_id' => null, 'visits' => 2)), 'days' => array(array('day' => '2026-12-01', 'views' => 2))));
	$cut = ws_keeper_words_clean($path, '', array());
	pg_assert_same(array('page_id' => null, 'record_id' => null, 'visits' => 2), $cut['figures']['rows'][0], 'an address of no record is what somebody typed');
	pg_assert_same($path['figures']['days'], $cut['figures']['days'], 'figures by day stand');
}

function test_site_keeper_whose_words_of_speed_and_stock()
{
	$speed = array('figures' => array('order' => 'lcp', 'site' => array('views' => 4), 'pages' => array(array('page_id' => 4, 'page_name' => 'about', 'views' => 5, 'lcp' => array('p75' => 900)))));
	pg_assert_same($speed, ws_keeper_words_clean($speed, '', array('page:4')));
	pg_assert_same(array('page_id' => 4, 'views' => 5, 'lcp' => array('p75' => 900)), ws_keeper_words_clean($speed, '', array())['figures']['pages'][0]);

	$stock = array('data' => array(array('id' => 90, 'product_id' => 3, 'name' => 'Lamp', 'quantity' => 2)));
	pg_assert_same($stock, ws_keeper_words_clean($stock, 'product', array('product:3')));
	pg_assert_same(array('id' => 90, 'product_id' => 3, 'quantity' => 2), ws_keeper_words_clean($stock, 'product', array('product:90'))['data'][0], 'the product\'s number counts, not the line\'s');

	foreach (array('read_report' => 'vitals', 'read_site' => 'inventory') as $tool => $kind) {
		pg_assert_true(isset(ws_keeper_words_looked()[$tool][$kind]), $kind);
	}
}

function test_site_keeper_whose_words_of_a_shops_answers()
{
	// The answer of read_site for one product, as the site gives it.
	$one = array('kind' => 'products', 'read' => array('tag' => '<#product:29>', 'id' => 29, 'sku' => '29', 'name' => 'Lamp', 'price' => '$80,00', 'price_minor' => 8000, 'short_description' => 'A lamp',
		'inventory' => array('tracked' => false, 'quantity' => 0), 'updated_at' => '2026-12-28T00:59:01-06:00'));
	pg_assert_same($one, ws_keeper_words_clean($one, 'product', array('product:29')));
	$bare = ws_keeper_words_clean($one, 'product', array());
	pg_assert_same(array('tag' => '<#product:29>', 'id' => 29, 'sku' => '29', 'price' => '$80,00', 'price_minor' => 8000, 'inventory' => array('tracked' => false, 'quantity' => 0), 'updated_at' => '2026-12-28T00:59:01-06:00'), $bare['read']);
	pg_assert_same(WS_KEEPER_WORDS_LEFT_OUT, $bare['words_left_out']);

	// Visits by campaign: the value is what stood in the address.
	$visits = array('report' => 'visitors', 'figures' => array('by' => 'utm_campaign', 'totals' => array('visits' => 1), 'rows' => array(array('value' => 'spring', 'visits' => 1))));
	pg_assert_same(array('unknown:1'), ws_keeper_facts_shown('read_report', array('report' => 'visitors', 'by' => 'utm_campaign'), $visits)['shown']);
	pg_assert_same(array(), ws_keeper_facts_shown('read_report', array('report' => 'visitors', 'by' => 'channel'), $visits)['shown']);
}

function test_site_keeper_whose_words_of_files_and_a_search()
{
	$list = array('has_more' => false, 'data' => array(
		array('id' => 8, 'name' => 'boat.jpg', 'type' => 'jpg', 'size' => 90, 'description' => 'The boat'),
		array('id' => 9, 'name' => 'sent.jpg', 'type' => 'jpg', 'size' => 80, 'description' => 'Sent in'),
	));
	$cut = ws_keeper_words_clean($list, 'file', array('file:8'));
	pg_assert_same($list['data'][0], $cut['data'][0]);
	pg_assert_same(array('id' => 9, 'type' => 'jpg', 'size' => 80), $cut['data'][1], 'a visitor\'s file');

	$found = array('results' => array(array('tag' => '<#product:3>', 'title' => 'Lamp'), array('tag' => '<#product:4>', 'title' => 'Chair')), 'matched' => 'la');
	$cut = ws_keeper_words_clean($found, 'product', array('product:3'));
	pg_assert_same($found['results'][0], $cut['results'][0]);
	pg_assert_same(array('tag' => '<#product:4>'), $cut['results'][1], 'a search names records as a list does');
	pg_assert_same('la', $cut['matched']);
}

function test_site_keeper_whose_words_one_rule_for_lists_and_opened_ones()
{
	// Product 3 is known to be another's; of the others nothing is known.
	$foreign = function ($kind, $ids) {
		return ($kind === 'product') ? array_values(array_intersect($ids, array(3))) : array();
	};
	$texts = function ($ids) {
		return array_values(array_intersect($ids, array(7)));
	};
	$list = array('read' => array('data' => array(array('id' => 3, 'name' => 'Lamp', 'price_minor' => 80), array('id' => 4, 'name' => 'Chair', 'price_minor' => 90))));

	$judged = ws_keeper_words_judged('read_site', array('kind' => 'products'), $list, $foreign, $texts);
	pg_assert_false($judged['outside'], 'a list makes no run wait');
	pg_assert_same(array('id' => 3, 'price_minor' => 80), $judged['result']['read']['data'][0], 'known another\'s, in a list');
	pg_assert_same($list['read']['data'][1], $judged['result']['read']['data'][1], 'not known: told');

	$open = array('type' => 'product', 'record' => array('tag' => '<#product:3>', 'name' => 'Lamp'));
	pg_assert_same(array('result' => $open, 'outside' => true), ws_keeper_words_judged('read_record', array('type' => 'product', 'id' => 3), $open, $foreign, $texts), 'known another\'s, opened');
	pg_assert_same(array('result' => $open, 'outside' => true), ws_keeper_words_judged('read_record', array('type' => 'product_group', 'id' => 6), $open, $foreign, $texts), 'named in an opened one');

	$own = array('record' => array('tag' => '<#product:4>', 'name' => 'Chair'));
	pg_assert_same(array('result' => $own, 'outside' => false), ws_keeper_words_judged('read_record', array('type' => 'product', 'id' => 4), $own, $foreign, $texts), 'not known, opened');

	$top = array('data' => array(array('item_type' => 'form', 'item_id' => 7, 'title' => 'One'), array('item_type' => 'form', 'item_id' => 8, 'title' => 'Two'), array('item_type' => 'elsewhere', 'item_id' => 9, 'title' => 'Three')));
	pg_assert_same(array('One', '', ''), array_map(function ($row) {
		return $row['title'] ?? '';
	}, ws_keeper_words_judged('read_report', array('report' => 'top_content'), $top, $foreign, $texts)['result']['data']), 'a form\'s record keeps its own rule, another kind its number');
}

function test_site_keeper_whose_words_an_opened_record_is_judged()
{
	$page = array('type' => 'page', 'record' => array('tag' => '<#page:4>', 'name' => 'about'), 'text' => 'See <#product:3> and <#order:5>');
	pg_assert_same(array('page' => array(4), 'product' => array(3)), ws_keeper_words_opened('read_record', array('type' => 'page', 'id' => 4), $page), 'itself and those it names');
	pg_assert_same(array('page' => array(4)), ws_keeper_words_opened('read_page', array('page_id' => 4), array()), 'a page read for its design');
	pg_assert_same(array('page' => array(4)), ws_keeper_words_opened('read_record', array('type' => ' Page_text ', 'id' => '4'), array()));
	pg_assert_same(array('product_group' => array(6)), ws_keeper_words_opened('read_record', array('type' => 'variant_set', 'id' => 6), array()));

	foreach (array(array('read_record', array('type' => 'form', 'id' => 4)), array('read_record', array('type' => 'page')), array('read_record', array('type' => array('page'), 'id' => 4)), array('read_site', array('kind' => 'pages', 'id' => 4))) as $call) {
		pg_assert_same(array(), ws_keeper_words_opened($call[0], $call[1], $page));
	}
}

function test_site_keeper_whose_words_of_an_applications_line()
{
	$none = function ($side) {
		return preg_match('/' . WS_KEEPER_WORDS_NONE . '/', $side) === 1;
	};

	foreach (array('{"inventory_quantity":4}', '{"price":"8000","enabled":true,"sale":null}', '{"start":"2026-12-28 10:00:00","weight":"1.5"}', '{"title":""}') as $side) {
		pg_assert_true($none($side), 'figures alone bring no words: ' . $side);
	}

	foreach (array('', '{}', '[]', '{"title":"Lamp"}', '{"price":"8000","short_description":"A \\"red\\" lamp"}', '{"full_description":{"truncated":true,"length":9000,"start":"A lamp"}}',
		'{"truncated":true,"fields":["price"]}', '{"code":"***"}', '{"a":1,"b":[1,2]}') as $side) {
		pg_assert_false($none($side), 'words, or a line that does not tell: ' . $side);
	}
}

function test_site_keeper_whose_words_of_what_woke_the_run()
{
	$foreign = function ($kind, $ids) {
		return ($kind === 'product') ? array_values(array_intersect($ids, array(3))) : array();
	};
	$run = function ($id, $trigger = 'event') {
		return array('context' => json_encode(array('trigger' => $trigger, 'event' => 'product.updated', 'event_payload' => array('product_id' => $id))));
	};
	$text = 'Look at {{trigger.name}} again.';

	pg_assert_same(array('outside_words' => 1, 'outside_else' => 1), ws_keeper_words_start($run(3), $text, $foreign), 'known another\'s: waits from its start');
	pg_assert_same(array(), ws_keeper_words_start($run(4), $text, $foreign), 'not known');
	pg_assert_same(array(), ws_keeper_words_start($run(3), 'Look at the product again.', $foreign), 'no value of it in the text');
	pg_assert_same(array(), ws_keeper_words_start($run(3, 'schedule'), $text, $foreign), 'a duty at its time');
}

function test_site_keeper_whose_words_of_forms_offers_and_sold_products()
{
	$foreign = function ($kind, $ids) {
		return array_intersect($ids, array('page' => array(4), 'offer' => array(11), 'product' => array(3))[$kind] ?? array());
	};
	$given = function ($name, $args, $result) use ($foreign) {
		return ws_keeper_words_judged($name, $args, $result, $foreign, function () { return array(); });
	};

	$forms = array('data' => array(array('id' => 4, 'name' => 'apply', 'title' => 'A title', 'field_count' => 2), array('id' => 5, 'name' => 'contact', 'title' => 'Contact', 'field_count' => 3)));
	$answer = $given('read_module', array('kind' => 'forms'), $forms);
	pg_assert_same(array('id' => 4, 'field_count' => 2), $answer['result']['data'][0], 'a form is a page');
	pg_assert_same($forms['data'][1], $answer['result']['data'][1]);
	pg_assert_false($answer['outside']);
	pg_assert_true($given('read_module', array('kind' => 'form_fields', 'of_id' => 4), array('data' => array(array('id' => 9, 'label' => 'Name'))))['outside'], 'the fields of another hand\'s form');
	pg_assert_false($given('read_module', array('kind' => 'form_fields', 'of_id' => 5), array('data' => array(array('id' => 9, 'label' => 'Name'))))['outside']);

	$offers = array('data' => array(array('id' => 11, 'code' => 'TEN', 'description' => 'Ten off', 'start_date' => '2026-12-01', 'enabled' => true), array('id' => 12, 'code' => 'FIVE', 'description' => 'Five off')));
	$answer = $given('read_site', array('kind' => 'offers'), $offers)['result']['data'];
	pg_assert_same(array('id' => 11, 'start_date' => '2026-12-01', 'enabled' => true), $answer[0]);
	pg_assert_same($offers['data'][1], $answer[1]);
	pg_assert_same(array('tag' => '<#offer:11>'), $given('search_records', array('type' => 'offer'), array('records' => array(array('tag' => '<#offer:11>', 'title' => 'Ten off'))))['result']['records'][0]);
	pg_assert_true($given('read_record', array('type' => 'offer', 'id' => 11), array('fields' => array('description' => 'Ten off')))['outside']);
	pg_assert_false($given('read_record', array('type' => 'offer', 'id' => 12), array('fields' => array('description' => 'Five off')))['outside']);

	$sold = array('figures' => array('products' => array(array('product_id' => 3, 'name' => 'Lamp', 'units' => 4), array('product_id' => 2, 'name' => 'Cup', 'units' => 1))));
	$answer = $given('read_report', array('report' => 'products_sold'), $sold)['result']['figures']['products'];
	pg_assert_same(array(array('product_id' => 3, 'units' => 4), $sold['figures']['products'][1]), $answer);

	$moves = array('data' => array(array('id' => 8, 'product_id' => 2, 'product_name' => 'Cup', 'delta' => 1, 'quantity_after' => 5, 'reason' => 'count', 'ref' => 'R', 'note' => 'N')));
	pg_assert_same(array('id' => 8, 'product_id' => 2, 'product_name' => 'Cup', 'delta' => 1, 'quantity_after' => 5, 'reason' => 'count'),
		$given('read_site', array('kind' => 'inventory_moves'), $moves)['result']['data'][0], 'who wrote the note of a move is not known from its product');
}

// A kind whose answer does not mark a run is looked up, or waits as a source
// the check could not be given, or has its reason here.
function test_site_keeper_whose_words_every_inside_kind_has_its_rule()
{
	$reasons = array(
		'read_module languages'            => 'the software\'s names',
		'read_module translation_progress' => 'counts',
		'read_module glossary'             => 'the team\'s words',
		'read_module form_fields'          => 'looked up as it is opened',
		'read_site folders'                => 'counts as the site\'s own',
		'read_site menus'                  => 'counts as the site\'s own',
		'read_site short_links'            => 'counts as the site\'s own',
		'read_site product_attributes'     => 'counts as the site\'s own',
		'search_records page_text'         => 'looked up as it is opened',
		'search_records variant_set'       => 'looked up as it is opened',
		'search_records folder'            => 'counts as the site\'s own',
		'search_records setting'           => 'the site\'s settings',
		'search_records translation'       => 'the languages of the site\'s own texts',
	);
	$inside = ws_outside_words_inside();
	$ways = ws_keeper_facts_ways();
	$without = array();
	$walked = array();

	foreach (array_diff_key($inside['kinds'], array('read_watch' => true)) + array('search_records' => $inside['records']) as $tool => $kinds) {
		foreach ($kinds as $kind) {
			$walked[] = $tool . ' ' . $kind;
			$way = is_array($ways[$tool] ?? null) ? ($ways[$tool][$kind] ?? '') : '';

			if (!isset(ws_keeper_words_looked()[$tool][$kind]) && !in_array($way, array('typed', 'closed'), true) && !isset($reasons[$tool . ' ' . $kind])) {
				$without[] = $tool . ' ' . $kind;
			}
		}
	}

	pg_assert_same(array(), $without, 'look it up in ws_keeper_words_looked(), or write its reason');
	pg_assert_same(array(), array_values(array_diff(array_keys($reasons), $walked)), 'a reason of a kind that is gone');
	pg_assert_same(array('page' => array(7)), array_intersect_key(ws_keeper_words_opened('read_record', array('type' => 'page_text', 'id' => 7), array()), array('page' => true)));
}
