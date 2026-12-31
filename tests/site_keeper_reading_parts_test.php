<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what the Site keeper's checks of a template page, pictures, names,
 * whose words, article fields, the closed list and repeated acts answer of a
 * text a pattern could not read to its end: never that it is clean, nor that
 * there was none.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

foreach (array('page', 'pictures', 'second_names', 'whose_words', 'article_fields', 'alone_list', 'guards') as $keeper_file) {
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_' . $keeper_file . '.php');
}

require_once(__DIR__ . '/helpers/function_text.php');
require_once(__DIR__ . '/helpers/stopped_patterns.php');

/**
 * What $do answers at each limit that stops a pattern at another place, each
 * answer once. A test asks for whole answers before the first stopped one: a
 * pattern is kept as it was compiled.
 */
function _site_keeper_reading_parts_answers($do, $most = 60)
{
	$out = array();

	for ($steps = 0; $steps <= $most; $steps++) {
		$answer = pg_test_patterns_stopped($do, $steps);

		if (!in_array($answer, $out, true)) {
			$out[] = $answer;
		}
	}

	return $out;
}

function test_site_keeper_reading_parts_a_page_not_read_is_no_template()
{
	$search = '<form role="search" action="/search"><input type="search" name="q"></form>';

	foreach (array('<b>Two</b> words', $search, $search . '<script type="application/ld+json">{"a":1}</script>') as $clean) {
		pg_assert_same('', ws_keeper_page_markup_why($clean), $clean);
		pg_assert_same('code', pg_test_patterns_stopped(function () use ($clean) {
			return ws_keeper_page_markup_why($clean);
		}), 'not read: ' . $clean);
	}

	foreach (array('<script>go()</script>', '<form method="post"><input type="search"></form>', $search . '<select></select>', str_replace('</form>', '<input type="password"></form>', $search)) as $held) {
		pg_assert_false(in_array('', _site_keeper_reading_parts_answers(function () use ($held) {
			return ws_keeper_page_markup_why($held);
		}, 300), true), 'wherever it stops: ' . $held);
	}

	foreach (array('Checkout', 'Privacy policy', 'Sepetim', 'terms-2') as $name) {
		pg_assert_false(in_array('', _site_keeper_reading_parts_answers(function () use ($name) {
			return ws_keeper_page_name_why($name);
		}, 100), true), 'wherever it stops: ' . $name);
	}

	pg_assert_same('', ws_keeper_page_name_why('Roses in spring'));
	pg_assert_same('legal', ws_keeper_page_name_why("Roses \xC3 in spring"), 'a broken letter');
	pg_assert_same('legal', pg_test_patterns_stopped(function () {
		return ws_keeper_page_name_why('Roses in spring');
	}));
}

/** ws_keeper_page_parts() with one shared component of these texts. */
function _site_keeper_reading_parts_of($tree, $component, $config)
{
	if (!function_exists('PgKeeperPartsTest\ws_keeper_page_parts')) {
		eval('namespace PgKeeperPartsTest; class S { public static $rows; } function db_items($sql) { return S::$rows; }' . pg_test_function_text('includes/workspace/site_keeper_page.php', 'ws_keeper_page_parts')
			. pg_test_function_text('includes/workspace/site_keeper_guards.php', 'ws_keeper_did_before'));
	}

	\PgKeeperPartsTest\S::$rows = array(array('id' => 4, 'tree_json' => $component, 'system_region_config' => $config));

	return \PgKeeperPartsTest\ws_keeper_page_parts($tree);
}

function test_site_keeper_reading_parts_a_design_not_read_is_lost()
{
	$tree = '{"type":"root","children":[{"sharedId":4}]}';
	$lost = function ($tree, $component, $config) {
		return _site_keeper_reading_parts_of($tree, $component, $config)['lost'];
	};

	foreach (array(array('{"type":"content"}', ''), array('', '{"regionType":"menu_region"}'), array('null', 'null')) as $whole) {
		pg_assert_same(false, $lost($tree, $whole[0], $whole[1]), json_encode($whole));
	}

	pg_assert_same(false, $lost('{"type":"root"}', '', ''));
	pg_assert_same(true, $lost('{"type":"root', '', ''), 'cut off');
	pg_assert_same(true, $lost("{\"type\":\"\xC3\"}", '', ''), 'a broken letter');
	pg_assert_same(true, $lost($tree, '{"type":', ''));
	pg_assert_same(true, $lost($tree, '', '{"regionType":'));
	pg_assert_same(true, pg_test_patterns_stopped(function () use ($lost, $tree) {
		return $lost($tree, '', '');
	}), 'whose components were not looked up');
}

function test_site_keeper_reading_parts_a_picture_not_read_waits()
{
	pg_assert_same(array(array('src' => '/a.jpg')), ws_keeper_pictures_written('<p>A</p><img alt="b" src="/a.jpg">'));

	foreach (array('<img src="/a.jpg">', '<iframe src="/f"></iframe>', '<p style="background:url(/a.jpg)">A</p>', '<img src="/a&amp;b.jpg">') as $text) {
		$whole = ws_keeper_pictures_written($text);

		foreach (_site_keeper_reading_parts_answers(function () use ($text) {
			return ws_keeper_pictures_written($text);
		}, 200) as $answer) {
			pg_assert_true(($answer === $whole) || in_array(null, $answer, true), 'wherever it stops: ' . $text);
		}
	}

	pg_assert_same(array(null), pg_test_patterns_stopped(function () {
		return ws_keeper_pictures_written('<p>A</p>');
	}), 'nor is a text without one clean before it is read');
	pg_assert_same(null, pg_test_patterns_stopped(function () {
		return ws_keeper_picture_tag_src('<img src="/a.jpg">');
	}));
}

function test_site_keeper_reading_parts_a_drawing_not_read_waits()
{
	$icon = ws_canvas_tabler_layer('coffee', array(), 100, 100);
	pg_assert_false(ws_keeper_picture_unread(array('layers' => array($icon))));
	pg_assert_false(ws_keeper_picture_brings('fill:purple'));
	pg_assert_true(pg_test_patterns_stopped(function () {
		return ws_keeper_picture_brings('fill:purple');
	}));

	pg_assert_true(pg_test_patterns_stopped(function () use ($icon) {
		return ws_keeper_picture_unread(array('layers' => array($icon)));
	}));
}

// What needs no pattern reads as the pattern did.
function test_site_keeper_reading_parts_a_pictures_number_and_credit()
{
	foreach (array('12' => array(12), '0123456789' => array(123456789), '12345678901' => array(null), "12\n" => array(null), ' 12' => array(null), '1.2' => array(null)) as $given => $put) {
		pg_assert_same($put, ws_keeper_picture_form((string) $given), json_encode($given));
	}

	foreach (array('Photo by A on UNSPLASH' => true, 'via OpenVerse' => true, 'A open verse' => false) as $said => $is) {
		pg_assert_same($is, ws_keeper_picture_credited($said), $said);
	}
}

function test_site_keeper_reading_parts_a_name_not_read_is_given_all_the_same()
{
	$names = function ($row) {
		return ws_keeper_names_in('read_site', array('kind' => 'files'), array('items' => array($row)));
	};
	pg_assert_same(array('Our tables ? come from one workshop'), $names(array('title' => "Our tables \xC3 come\nfrom one workshop")), 'a broken letter');
	pg_assert_same(array(), $names(array('title' => 'Home', 'text' => 'One two three four five')));
	pg_assert_same(array('One two three four five'), pg_test_patterns_stopped(function () use ($names) {
		return $names(array('title' => 'One two three four five'));
	}));
	pg_assert_same(array('Home'), pg_test_patterns_stopped(function () use ($names) {
		return $names(array('title' => 'Home', 'alt' => ' '));
	}), 'nobody counted its words');
}

function test_site_keeper_reading_parts_words_not_read_are_another_hands()
{
	$none = function () { return array(); };
	$judged = function ($name, $args, $result, $foreign) use ($none) {
		return ws_keeper_words_judged($name, $args, $result, $foreign, $none);
	};
	$page = array('type' => 'page', 'id' => 4);
	$body = array('body' => 'See <#product:3>.');

	pg_assert_same('', $judged('read_record', $page, $body, $none)['outside']);
	pg_assert_same('', $judged('read_module', array('kind' => 'form_fields', 'of_id' => 6), array('fields' => array()), $none)['outside']);
	pg_assert_same('page:4', pg_test_patterns_stopped(function () use ($judged, $page, $body, $none) {
		return $judged('read_record', $page, $body, $none)['outside'];
	}), 'whom it names is not known');

	// A broken letter beside a tag hides it from nobody.
	$product = function ($kind, $ids) { return ($kind === 'product') ? $ids : array(); };
	pg_assert_true($judged('read_record', $page, array('body' => "\xC3 <#product:3>."), $product)['outside'] !== '');

	$run = array('context' => json_encode(array('trigger' => 'event', 'event' => 'product.updated', 'event_payload' => array('product_id' => 3))));
	$start = function ($foreign) use ($run) {
		return ws_keeper_words_start($run, 'Look at {{trigger.name}} again.', $foreign);
	};
	pg_assert_same('product:3', pg_test_patterns_stopped(function () use ($start, $product) {
		return $start($product)['outside_record'] ?? '';
	}));
	pg_assert_same(array(), pg_test_patterns_stopped(function () use ($start, $none) {
		return $start($none);
	}), 'a record of the site\'s own holds nothing up');

	$row = array('tag' => '<#file:5>', 'page_id' => 7);
	pg_assert_same('file:5', ws_keeper_words_record($row, ''));
	pg_assert_same('', pg_test_patterns_stopped(function () use ($row) {
		return ws_keeper_words_record($row, '');
	}), 'nor is it the page the row leads to');
}

function test_site_keeper_reading_parts_a_page_tools_text_is_not_told_as_empty()
{
	$tool = function ($result) {
		return ws_keeper_words_page_tool('read_page', $result, false);
	};
	$left = array('words_left_out' => WS_KEEPER_WORDS_LEFT_OUT);
	pg_assert_same(array('html' => '<p>A</p>'), $tool(array('html' => '<p>A</p>')));
	pg_assert_same($left + array('html' => WS_KEEPER_WORDS_NOT_READ), $tool(array('html' => "<p>A \xC3</p>")));
	pg_assert_same($left + array('error' => WS_KEEPER_WORDS_NOT_READ), pg_test_patterns_stopped(function () use ($tool) {
		return $tool(array('error' => 'fields: no open field Lamp'));
	}), 'an error stays one');
}

function test_site_keeper_reading_parts_a_category_not_read_is_left()
{
	pg_assert_same(array('kept' => 'Ferry', 'left' => array()), ws_keeper_article_categories('ferry', array('Harbour, Ferry')));
	pg_assert_same(array('kept' => '', 'left' => array("ferry, \xC3")), ws_keeper_article_categories("ferry, \xC3", array('Harbour, Ferry')), 'none of it is taken, and it is said');
	pg_assert_same(array('kept' => '', 'left' => array('ferry')), ws_keeper_article_categories('ferry', array("Ferry, \xC3")));
	pg_assert_same(array('kept' => '', 'left' => array('ferry')), pg_test_patterns_stopped(function () {
		return ws_keeper_article_categories('ferry', array('Ferry'));
	}));
}

function test_site_keeper_reading_parts_a_fields_name_not_read_is_no_pictures()
{
	$fields = array(array('id' => 1, 'name' => 'cover', 'type' => 'file upload'));
	pg_assert_same(array('cover' => 'picture'), ws_keeper_article_roles($fields, 0)['writes']);
	pg_assert_same(array(), pg_test_patterns_stopped(function () use ($fields) {
		return ws_keeper_article_roles($fields, 0)['writes'];
	}));
}

function test_site_keeper_reading_parts_the_closed_list_reaches_nothing()
{
	pg_assert_same(array(5.0, 1250.5), ws_keeper_alone_stated('Between 5 and 1,250.50.'));
	pg_assert_same(array(), ws_keeper_alone_stated("Between 5 and 10 \xC3"), 'not in part either');

	foreach (array(
		array(array(), function () { return ws_keeper_alone_stated('Between 5 and 10'); }),
		array('none:0', function () { return ws_keeper_alone_about(array('started' => '', 'keeper_run' => array('wake' => 'at:5:1'))); }),
	) as $at => $case) {
		pg_assert_same($case[0], pg_test_patterns_stopped($case[1]), 'case ' . $at);
	}
}

function test_site_keeper_reading_parts_an_act_not_read_counts_as_done()
{
	_site_keeper_reading_parts_of('', '', '');
	$fields = function ($title) {
		return json_encode(array(array('name' => 'title', 'from' => '', 'to' => $title)));
	};
	$did = function ($type, $title, $before) use ($fields) {
		\PgKeeperPartsTest\S::$rows = $before ? array(array('record_id' => 0, 'fields' => $fields($before))) : array();

		return \PgKeeperPartsTest\ws_keeper_did_before(array('flow_id' => 8, 'node_id' => 'd_a'), array('id' => 9, 'record_type' => $type, 'action' => 'create', 'record_id' => 0, 'fields' => $fields($title)), 1000);
	};
	pg_assert_same(array(true, false, false), array($did('record_new', 'Spring', ' spring'), $did('record_new', 'Spring', 'Summer'), $did('record_new', 'Spring', '')));
	pg_assert_same(array(true, true, false), pg_test_patterns_stopped(function () use ($did) {
		return array($did('record_new', 'Spring', 'Summer'), $did('record_new', 'Spring', ''), $did('task', 'Spring', ''));
	}), 'a task is asked for anew each day');

	// The one before it, a longer name, stops where its own does not.
	$long = str_repeat('a b ', 400);
	pg_assert_true(in_array(true, _site_keeper_reading_parts_answers(function () use ($did, $long) {
		return $did('record_new', 'Spring', $long);
	}, 3), true));
}
