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
	pg_assert_same('', $judged['outside'], 'a list makes no run wait');
	pg_assert_same(array('id' => 3, 'price_minor' => 80), $judged['result']['read']['data'][0], 'known another\'s, in a list');
	pg_assert_same($list['read']['data'][1], $judged['result']['read']['data'][1], 'not known: told');

	$open = array('type' => 'product', 'record' => array('tag' => '<#product:3>', 'name' => 'Lamp'));
	pg_assert_same(array('result' => $open, 'outside' => 'product:3'), ws_keeper_words_judged('read_record', array('type' => 'product', 'id' => 3), $open, $foreign, $texts), 'known another\'s, opened');
	pg_assert_same(array('result' => $open, 'outside' => 'product:3'), ws_keeper_words_judged('read_record', array('type' => 'product_group', 'id' => 6), $open, $foreign, $texts), 'named in an opened one');

	$own = array('record' => array('tag' => '<#product:4>', 'name' => 'Chair'));
	pg_assert_same(array('result' => $own, 'outside' => ''), ws_keeper_words_judged('read_record', array('type' => 'product', 'id' => 4), $own, $foreign, $texts), 'not known, opened');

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

	pg_assert_same(array('outside_words' => 1, 'outside_else' => 1, 'outside_record' => 'product:3'), ws_keeper_words_start($run(3), $text, $foreign), 'known another\'s: waits from its start');
	pg_assert_same(array(), ws_keeper_words_start($run(4), $text, $foreign), 'not known');
	pg_assert_same(array(), ws_keeper_words_start($run(3), 'Look at the product again.', $foreign), 'no value of it in the text');
	pg_assert_same(array(), ws_keeper_words_start($run(3, 'schedule'), $text, $foreign), 'a duty at its time');
}

// The right to edit the record in the panel makes a hand the site's, not the role.
function test_site_keeper_whose_words_of_persons()
{
	$edits = function ($what, $place, $person) {
		return in_array($what, array('folder', 'menu'), true) && ($place === 5) && ($person['id'] === 7);
	};
	$person = function ($role, $shop = false, $id = 7, $gone = false) {
		return array('id' => $id, 'role' => $role, 'rights' => $shop ? array('ecommerce') : array(), 'gone' => $gone);
	};

	pg_assert_true(ws_keeper_words_staff($person(0), 'page', 0, $edits), 'an administrator');
	pg_assert_true(ws_keeper_words_staff($person(3), 'page', 5, $edits), 'a writer who may edit the page\'s folder');
	pg_assert_true(ws_keeper_words_staff($person(3), 'file', 5, $edits));
	pg_assert_false(ws_keeper_words_staff($person(3), 'page', 6, $edits), 'another folder');
	pg_assert_false(ws_keeper_words_staff($person(3, true, 8), 'page', 5, $edits), 'a member');
	pg_assert_false(ws_keeper_words_staff($person(3), 'page', 0, $edits), 'a page that is gone');

	foreach (array('folder', 'menu', 'menu_item', 'form') as $kind) {
		pg_assert_true(ws_keeper_words_staff($person(3), $kind, 5, $edits), 'its own: ' . $kind);
		pg_assert_false(ws_keeper_words_staff($person(3), $kind, 6, $edits), 'another: ' . $kind);
	}

	pg_assert_true(ws_keeper_words_staff(array('rights' => array('calendars')) + $person(3), 'calendar_event', 0, $edits));
	pg_assert_true(ws_keeper_words_staff(array('rights' => array('forms')) + $person(3, false, 8), 'form', 6, $edits));
	pg_assert_false(ws_keeper_words_staff($person(3, true), 'calendar_event', 0, $edits), 'the shop is not the calendar');
	pg_assert_false(ws_keeper_words_staff($person(3, true), 'short_link', 0, $edits), 'none below a manager writes one');

	foreach (array('product', 'product_group', 'offer', 'product_attribute') as $kind) {
		pg_assert_true(ws_keeper_words_staff($person(3, true), $kind, 0, $edits), 'who manages the shop: ' . $kind);
		pg_assert_false(ws_keeper_words_staff($person(3), $kind, 5, $edits), 'who does not: ' . $kind);
	}

	pg_assert_true(ws_keeper_words_staff($person(2, false, 7, true), 'page', 0, $edits), 'a manager deleted since');
	pg_assert_true(ws_keeper_words_staff($person(3, true, 7, true), 'page', 0, $edits), 'one of staff deleted since');
	pg_assert_false(ws_keeper_words_staff($person(3, false, 7, true), 'page', 5, $edits), 'a member deleted since');
	pg_assert_true(ws_keeper_words_staff(null, 'page', 5, $edits), 'nobody known any more: nothing is known');
}

function test_site_keeper_whose_words_the_record_is_named()
{
	$job = function ($config) {
		return array('config' => json_encode($config));
	};

	pg_assert_same('Product #3', ws_keeper_words_named('product:3'));
	pg_assert_same('Form record #8', ws_keeper_words_named('form:8'));
	pg_assert_same('', ws_keeper_words_named(''));
	pg_assert_same('', ws_keeper_words_named('elsewhere:3'));
	pg_assert_same(' They stand in this record: Page #7.', ws_keeper_words_held_by($job(array('outside_words' => 1, 'outside_record' => 'page:7')), 'words'));
	pg_assert_same('', ws_keeper_words_held_by($job(array('outside_words' => 1)), 'words'), 'words of no record');
	pg_assert_same('', ws_keeper_words_held_by($job(array('outside_record' => 'page:7')), 'day'), 'held by something else');

	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_record.php');
	$line = ws_assist_record_sentence(array('kind' => 'outside_read', 'values' => array('record_type' => 'offer', 'record_id' => 4)), array('title' => function () { return 'A title'; }, 'place' => function () { return ''; }));
	pg_assert_same(array('Offer #4'), $line['detail'], 'the kind and the number, no words of it');
}

function test_site_keeper_whose_words_of_a_copy()
{
	pg_assert_same(1, preg_match('/' . WS_KEEPER_WORDS_NONE . '/', pg_audit_json(array('copied_from' => 7))), 'the line of a copy brings no words itself');

	foreach (array('includes/fn/ecommerce.php', 'duplicate_products.php', 'duplicate_page_f.php', 'duplicate_style.php', 'includes/fn/page_copy_parts.php') as $file) {
		pg_assert_contains('pg_audit_copied(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}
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
	pg_assert_same('', $answer['outside']);
	pg_assert_same('page:4', $given('read_module', array('kind' => 'form_fields', 'of_id' => 4), array('data' => array(array('id' => 9, 'label' => 'Name'))))['outside'], 'the fields of another hand\'s form');
	pg_assert_same('', $given('read_module', array('kind' => 'form_fields', 'of_id' => 5), array('data' => array(array('id' => 9, 'label' => 'Name'))))['outside']);

	$offers = array('data' => array(array('id' => 11, 'code' => 'TEN', 'description' => 'Ten off', 'start_date' => '2026-12-01', 'enabled' => true), array('id' => 12, 'code' => 'FIVE', 'description' => 'Five off')));
	$answer = $given('read_site', array('kind' => 'offers'), $offers)['result']['data'];
	pg_assert_same(array('id' => 11, 'start_date' => '2026-12-01', 'enabled' => true), $answer[0]);
	pg_assert_same($offers['data'][1], $answer[1]);
	pg_assert_same(array('tag' => '<#offer:11>'), $given('search_records', array('type' => 'offer'), array('records' => array(array('tag' => '<#offer:11>', 'title' => 'Ten off'))))['result']['records'][0]);
	pg_assert_same('offer:11', $given('read_record', array('type' => 'offer', 'id' => 11), array('fields' => array('description' => 'Ten off')))['outside']);
	pg_assert_same('', $given('read_record', array('type' => 'offer', 'id' => 12), array('fields' => array('description' => 'Five off')))['outside']);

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
		'read_module glossary'             => 'makes the run wait as it is read',
		'read_module form_fields'          => 'looked up as it is opened',
		'search_records page_text'         => 'looked up as it is opened',
		'search_records variant_set'       => 'looked up as it is opened',
		'search_records setting'           => 'the site\'s settings',
		'search_records translation'       => 'finds nothing by itself; an opened one makes the run wait',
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

// Of a menu each line has a hand of its own; a link's page or file too.
function test_site_keeper_whose_words_of_menus_and_links()
{
	$foreign = function ($kind, $ids) {
		return array_intersect($ids, array('menu_item' => array(2), 'file' => array(8), 'folder' => array(6), 'product_attribute' => array(9))[$kind] ?? array());
	};
	$given = function ($name, $args, $result) use ($foreign) {
		return ws_keeper_words_judged($name, $args, $result, $foreign, function () { return array(); });
	};

	$menu = array('id' => 1, 'name' => 'Main', 'items' => array(array('id' => 2, 'menu_id' => 1, 'name' => 'Words', 'url' => '/x', 'page_id' => 0), array('id' => 3, 'menu_id' => 1, 'name' => 'About', 'url' => '/about', 'page_id' => 4)));
	$cut = $given('read_site', array('kind' => 'menus', 'id' => 1), $menu)['result'];
	pg_assert_same('Main', $cut['name']);
	pg_assert_same(array(array('id' => 2, 'menu_id' => 1, 'page_id' => 0), $menu['items'][1]), $cut['items']);

	$links = array('data' => array(array('id' => 5, 'name' => 'list', 'file_id' => 8, 'file_name' => 'words.pdf', 'target' => '/words.pdf'), array('id' => 6, 'name' => 'about', 'page_id' => 4, 'page_name' => 'about', 'target' => '/about')));
	$cut = $given('read_site', array('kind' => 'short_links'), $links)['result']['data'];
	pg_assert_same(array('id' => 5, 'name' => 'list', 'file_id' => 8), $cut[0], 'the file it leads to is of another hand');
	pg_assert_same($links['data'][1], $cut[1], 'a link is judged by its own number, not its page\'s');

	pg_assert_same(array('id' => 6), $given('read_site', array('kind' => 'folders'), array('data' => array(array('id' => 6, 'name' => 'Words'))))['result']['data'][0]);
	pg_assert_same(array('id' => 9, 'options' => array(array('id' => 1))), $given('read_site', array('kind' => 'product_attributes'), array('data' => array(array('id' => 9, 'name' => 'Colour', 'options' => array(array('id' => 1, 'label' => 'Red'))))))['result']['data'][0]);
	pg_assert_same('folder:6', $given('read_record', array('type' => 'folder', 'id' => 6), array('fields' => array('name' => 'Words')))['outside']);
	pg_assert_same('Calendar event #4', ws_keeper_words_named('calendar_event:4'));
}

// Of an event nobody of the site is known to have written, the name, the
// place and the times are told, not what it says.
function test_site_keeper_whose_words_of_events()
{
	$event = function ($id) {
		return array('id' => $id, 'name' => 'Concert', 'short_description' => 'Short', 'location' => 'Hall', 'start' => '2027-01-04 19:00:00', 'end' => '2027-01-04 21:00:00', 'description' => 'Long');
	};
	$written = function ($kind, $column, $ids) {
		return array_values(array_intersect($ids, ($column === 'full_description') ? array(1, 2) : array(1)));
	};
	$answer = ws_keeper_words_judged('read_module', array('kind' => 'calendar_events'), array('data' => array($event(1), $event(2), $event(3), $event(4))), function ($kind, $ids) {
		return ($kind === 'calendar_event') ? array_values(array_intersect($ids, array(4))) : array();
	}, function () { return array(); }, $written);
	$rows = $answer['result']['data'];

	pg_assert_same('', $answer['outside'], 'the run goes on');
	pg_assert_same($event(1), $rows[0]);
	pg_assert_same(array_diff_key($event(2), array('short_description' => 1)), $rows[1]);
	pg_assert_same(array_diff_key($event(3), array('short_description' => 1, 'description' => 1)), $rows[2]);
	pg_assert_same(array('id' => 4, 'start' => '2027-01-04 19:00:00', 'end' => '2027-01-04 21:00:00'), $rows[3], 'a known other hand\'s');
	pg_assert_same(WS_KEEPER_WORDS_UNSIGNED, $answer['result']['descriptions_left_out']);
	pg_assert_same(WS_KEEPER_WORDS_LEFT_OUT, $answer['result']['words_left_out']);
}

// An opened article is named too, and the first record that made it wait stays.
function test_site_keeper_whose_words_an_opened_article_is_named()
{
	$ran = pg_test_php_run('
		function ws_assist_config_change($id, $change) { $GLOBALS["config"] = $change($GLOBALS["config"] ?? array()); }
		define("PG_FUNCTIONS_DIR", $pg_dir);
		require $pg_dir . "/includes/workspace/outside_words.php";
		$told = array();
		foreach (array("list" => array(false, "form:8"), "opened" => array(true, "form:8"), "another" => array(true, "form:9")) as $step => $of) {
			ws_outside_words_mark(array("id" => 1, "config" => json_encode($GLOBALS["config"] ?? array())), $of[0], false, $of[0] ? $of[1] : "");
			$told[$step] = $GLOBALS["config"]["outside_record"] ?? "";
		}
		echo json_encode($told);
	');
	pg_assert_same(array('list' => '', 'opened' => 'form:8', 'another' => 'form:8'), $ran);
	pg_assert_contains("'form:' . (int) (\$args['id']", pg_test_function_source('ws_assist_tool_run'));
}

// Nobody can say who wrote a translation or a term of the glossary last.
function test_site_keeper_whose_words_of_translations()
{
	$nobody = function () {
		return array();
	};
	$given = function ($name, $args, $result, $foreign = null) use ($nobody) {
		return ws_keeper_words_judged($name, $args, $result, $foreign ?: $nobody, $nobody);
	};
	$rows = function ($row) {
		return array('kind' => 'x', 'read' => array('has_more' => false, 'data' => $row ? array($row) : array()));
	};

	foreach (array('translation_strings', 'glossary') as $kind) {
		pg_assert_same($kind . ':0', $given('read_module', array('kind' => $kind), $rows(array('id' => 1, 'text' => 'Words')))['outside'], $kind);
		pg_assert_same('', $given('read_module', array('kind' => $kind), $rows(null))['outside'], $kind . ' with nothing in it');
	}

	pg_assert_same('translation_strings:0', $given('read_module', array('kind' => ' Translation_Strings '), $rows(array('id' => 1)))['outside']);
	pg_assert_same('translation:5', $given('read_record', array('type' => 'translation', 'id' => 5), array('tag' => '<#page:5>', 'fields' => array('de' => array(3 => 'Words'))))['outside']);
	pg_assert_same('', $given('read_record', array('type' => 'page', 'id' => 5), array('tag' => '<#page:5>'))['outside'], 'a page is asked by its own hand');
	pg_assert_same('', $given('read_module', array('kind' => 'languages'), $rows(array('id' => 1, 'name' => 'German')))['outside']);

	$page = array('kind' => 'translation_progress', 'read' => array('id' => 5, 'name' => 'words', 'title' => 'Words', 'url' => '/words', 'languages' => array(array('code' => 'de', 'url' => '/de/words', 'total' => 9, 'coverage' => 40, 'complete' => false))));
	pg_assert_same($page, $given('read_module', array('kind' => 'translation_progress', 'id' => 5), $page)['result']);
	$cut = $given('read_module', array('kind' => 'translation_progress', 'id' => 5), $page, function ($kind, $ids) {
		return ($kind === 'page') ? array_intersect($ids, array(5)) : array();
	});
	pg_assert_same(array('id' => 5, 'languages' => array(array('code' => 'de', 'total' => 9, 'coverage' => 40, 'complete' => false))), $cut['result']['read'], 'a page of another hand: its number and figures');
	pg_assert_same('', $cut['outside']);

	pg_assert_same('Translations', ws_keeper_words_named('translation_strings:0'));
	pg_assert_same('Translations #5', ws_keeper_words_named('translation:5'));
	pg_assert_same('Glossary', ws_keeper_words_named('glossary:0'));
}

// People's jobs read them as before: the shared list stands.
function test_site_keeper_whose_words_of_translations_for_the_keeper_alone()
{
	pg_assert_false(ws_outside_words_tool('read_module', array('kind' => 'translation_strings')));
	pg_assert_false(ws_outside_words_tool('read_module', array('kind' => 'glossary')));
	pg_assert_false(ws_outside_words_tool('read_record', array('type' => 'translation')));
	pg_assert_false(ws_outside_words_tool('find_components', array()));
}

// Whoever drew a component or named a menu is not asked: its words are left out.
function test_site_keeper_whose_words_of_components()
{
	$foreign = function ($kind, $ids) {
		return ($kind === 'menu') ? array_intersect($ids, array(8)) : array();
	};
	$given = function ($name, $args, $result) use ($foreign) {
		return ws_keeper_words_judged($name, $args, $result, $foreign, function () { return array(); })['result'];
	};
	$header = array(array('shared_component' => 'Words of a header', 'drawn_on_pages' => 4, 'link_texts' => array('Words of a link')));
	$list = array('kind' => 'menus', 'read' => array('menus_note' => 'No page draws this menu: Words of a menu. Name the component.', 'seen_header' => $header,
		'data' => array(array('id' => 7, 'name' => 'Main'), array('id' => 8, 'name' => 'Words of a menu', 'menu_drawn' => 'on no page'))));
	$cut = $given('read_site', array('kind' => 'menus'), $list);
	pg_assert_false(strpos(json_encode($cut), 'Words of'));
	pg_assert_same('on no page', $cut['read']['data'][1]['menu_drawn'], 'the site\'s own finding stands');
	pg_assert_same('Main', $cut['read']['data'][0]['name']);
	pg_assert_contains('menu_drawn', $cut['read']['menus_note'], 'what it means is told without a name');
	pg_assert_same(WS_KEEPER_WORDS_LEFT_OUT, $cut['words_left_out']);

	$one = $given('read_site', array('kind' => 'menus', 'id' => 7), array('kind' => 'menus', 'read' => array('menus_note' => 'No page draws this menu: Main.', 'seen_header' => $header, 'id' => 7, 'name' => 'Main', 'menu_drawn' => 'on no page', 'items' => array())));
	pg_assert_false(strpos(json_encode($one), 'Words of'));
	pg_assert_same('Main', $one['read']['name']);

	$found = $given('read_site', array('kind' => 'menus', 'search' => 'x'), array('kind' => 'menus', 'read' => array('menus_note' => 'No menu item holds these words.', 'seen_header' => $header, 'data' => array())));
	pg_assert_same(array('data' => array()), $found['read'], 'no menu is told as drawn nowhere');

	$drawn = array('kind' => 'menus', 'read' => array('data' => array(array('id' => 7, 'name' => 'Main'))));
	pg_assert_same($drawn, $given('read_site', array('kind' => 'menus'), $drawn));

	$parts = array('blocks' => array(array('block' => 'hero', 'name' => 'Hero')), 'components' => array(array('component' => 3, 'name' => 'Words', 'variants' => array('Words'), 'fields' => array('Words (text)'))),
		'library' => array(array('library' => 9, 'name' => 'Words')), 'more_library' => 2, 'note' => 'Place one.');
	$cut = $given('find_components', array('words' => ''), $parts);
	pg_assert_same(array(array('component' => 3)), $cut['components']);
	pg_assert_same(array(array('library' => 9)), $cut['library']);
	pg_assert_same(array($parts['blocks'], 2, 'Place one.'), array($cut['blocks'], $cut['more_library'], $cut['note']), 'the software\'s own parts keep their names');
	pg_assert_same(WS_KEEPER_WORDS_LEFT_OUT, $cut['words_left_out']);
	$none = array('blocks' => $parts['blocks'], 'components' => array(), 'library' => array(), 'note' => 'Place one.');
	pg_assert_same($none, $given('find_components', array(), $none));
}

// The page tools name what they place: the names are left out of the answer and of the error alike.
function test_site_keeper_whose_words_of_what_a_page_tool_places()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');
	// Another test's pages leave the highest id handed out; this one names its ids.
	_pg_dai_id_floor(-1);
	$tree = pg_design_ai_tree(array('type' => 'root', '_id' => 'sd_1', 'props' => array(), 'children' => array(
		array('type' => 'semantic', '_id' => 'sd_2', 'props' => array('tag' => 'p', 'text' => 'Own text'), 'children' => array()))));
	$text = array('type' => 'semantic', '_id' => 'sd_9', 'props' => array('tag' => 'h2', 'text' => 'A', '_open' => array(array('id' => 'of_title01', 'kind' => 'shown', 'label' => 'Words of a field'))), 'children' => array());
	$found = array('name' => "Words \" in sd_1 at 3, of a\ncomponent; nothing", 'tree' => array('type' => 'root', '_id' => 'sd_8', 'props' => array('_variants' => array(array('name' => 'Words of a variant', 'set' => array()))), 'children' => array($text)));
	$given = function ($name, $args, $result) {
		return ws_keeper_words_judged($name, $args, $result, function () { return array(); }, function () { return array(); })['result'];
	};
	$place = function ($op, $found) use ($tree) {
		return pg_design_ai_place_op($tree, pg_design_ai_index($tree), $op + array('op' => 'place_component', 'after' => 'sd_2'), $found);
	};
	$step = $place(array('component' => '7'), $found);
	$told = $given('place_component', array('component' => 7), array('ok' => true, 'done' => $step['line'], 'removes' => array('shared_ref Words', 'region menu')));
	pg_assert_same('place_component: component 7 in sd_1 at 1 as sd_3', $told['done']);
	pg_assert_same(array('shared_ref', 'region menu'), $told['removes']);
	pg_assert_same(WS_KEEPER_WORDS_LEFT_OUT, $told['words_left_out']);
	$entry = $place(array('library' => '9'), $found);
	pg_assert_same('place_component: library 9 in sd_1 at 1 (built in the Studio when applied)', $given('place_component', array(), array('done' => $entry['line']))['done']);
	$block = array('done' => $place(array('block' => 'hero'), array('name' => 'Hero', 'tree' => null))['line']);
	pg_assert_same($block, $given('place_component', array(), $block), 'the software\'s own part keeps its name');

	// Its page tree read with the part on it, and the errors that name it.
	$view = pg_design_ai_view($step['tree'], '', array());
	pg_assert_contains('Words', $view['html']);
	$read = $given('read_page', array('page_id' => 4), array('page_id' => 4, 'page_name' => 'Own', 'html' => $view['html'], 'outline' => pg_design_ai_outline_text($view['outline'])));
	pg_assert_false(strpos(json_encode($read), 'Words '));
	pg_assert_contains('kind="shared_ref"', $read['html']);
	pg_assert_contains('Own text', $read['html']);
	pg_assert_contains('pg-keep sd_3 [shared_ref]', $read['outline']);
	$errors = array(
		pg_design_ai_apply_ops($step['tree'], array(array('op' => 'update', 'node' => 'sd_3', 'text' => 'x'))),
		$place(array('component' => '7', 'variant' => 'none'), $found),
		$place(array('component' => '7', 'fields' => array('none' => 'x')), $found),
		$place(array('component' => '7', 'fields' => array('of_title01' => array())), $found),
	);

	foreach ($errors as $error) {
		pg_assert_contains('Words', $error['error']);
		$error = $given('place_component', array(), array('error' => $error['error'], 'nothing_changed' => true));
		pg_assert_false(strpos($error['error'], 'Words'), $error['error']);
		pg_assert_true($error['nothing_changed'] && ($error['error'] !== ''));
	}

	$other = array('error' => 'node: no node sd_77 on the page.');
	pg_assert_same($other, $given('place_component', array(), $other));
	pg_assert_same($other, $given('read_page', array('page_id' => 4), $other));
}

// A collection is the page its form stands on: that page's last hand is asked.
function test_site_keeper_whose_words_of_collections()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');
	$catalog = array('standard' => array('submitted_date_and_time' => 'Date'), 'collections' => array());

	foreach (array(12 => 'Own', 15 => 'Words') as $id => $word) {
		$catalog['collections'][] = array('page_id' => $id, 'name' => $word . ' "posts', 'items' => 4, 'fields' => array(array('name' => $word . '_title', 'label' => $word . ' title', 'kind' => 'text box')));
	}

	$given = function ($name, $args, $result) {
		$judged = ws_keeper_words_judged($name, $args, $result, function ($kind, $ids) {
			return ($kind === 'page') ? array_values(array_intersect($ids, array(15))) : array();
		}, function () { return array(); });
		pg_assert_same('', $judged['outside']);

		return $judged['result'];
	};
	$found = pg_design_ai_find_collections_in('', $catalog);
	$cut = $given('find_collections', array(), $found);
	pg_assert_same($found['collections'][0], $cut['collections'][0]);
	pg_assert_same(array('collection' => 15, 'records' => 4, 'fields' => array()), $cut['collections'][1]);
	pg_assert_same(array($found['note'], $found['own_fields']), array($cut['note'], $cut['own_fields']));

	$tree = pg_design_ai_tree(array('type' => 'root', '_id' => 'sd_1', 'props' => array(), 'children' => array(array('type' => 'row', '_id' => 'sd_2', 'props' => array(), 'children' => array(
		array('type' => 'semantic', '_id' => 'sd_3', 'props' => array('tag' => 'p', 'text' => 'One'), 'children' => array()))))));
	$bind = function ($op) use ($tree, $catalog, $given) {
		$step = pg_design_ai_bind_list_op($tree, pg_design_ai_index($tree), $op + array('op' => 'bind_list', 'node' => 'sd_2'), $catalog);

		return array($step['ok'] ? $step['line'] : $step['error'], $step['ok'] ? $given('bind_list', $op, array('done' => $step['line']))['done'] : $given('bind_list', $op, array('error' => $step['error']))['error']);
	};
	$own = $bind(array('collection' => 12, 'fields' => array('sd_3' => 'Own_title')));
	pg_assert_same($own[0], $own[1]);
	$own = $bind(array('collection' => 12, 'fields' => array('sd_3' => 'x')));
	pg_assert_same($own[0], $own[1]);
	$other = array('collection' => 15, 'fields' => array('sd_3' => 'submitted_date_and_time'));
	pg_assert_same('bind_list: sd_2, 1 element bound (built in the Studio when applied)', $bind($other)[1]);

	foreach (array(array('collection' => 99), array('collection' => 15), array('fields' => array('sd_3' => 'x')) + $other, array('filters' => array(array('field' => 'x'))) + $other, array('order' => 'x') + $other,
		array('order' => 'number_of_views') + $other, array('collection' => 'words "posts')) as $op) {
		$error = $bind($op);
		pg_assert_contains('Words', $error[0]);
		pg_assert_false(strpos($error[1], 'Words'), $error[1]);
		pg_assert_true($error[1] !== '');
	}

	$kept = $bind(array('filters' => array(array('field' => 'submitted_date_and_time', 'operator' => 'like', 'value' => 'x'))) + $other);
	pg_assert_same($kept[0], $kept[1], 'the software\'s own words stand');
}
