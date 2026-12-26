<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a product's views on the shop (includes/fn/product_view_shop.php
 * and assets/js/pg_product_view.js): when a list draws the control, the
 * pictures its cards carry, a product page's control, the attribute names of
 * the list's root and the page's body, and which picture wins.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_view_shop.php');

function product_view_shop_run()
{
	static $answer = null;

	if ($answer === null) {
		$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/product_view_shop_run.php') . ' 2>&1');
		$answer = json_decode($output, true);
		pg_assert_true(is_array($answer), 'the shop answers: ' . substr($output, 0, 600));
	}

	return $answer;
}

function test_product_view_shop_without_a_view_prints_and_asks_nothing()
{
	$run = product_view_shop_run();

	pg_assert_same(array('open' => false, 'ran' => 0), $run['none']);
	pg_assert_same(array('html' => '<img class="image" src="/p1.jpg">', 'canvas' => array(), 'ran' => 0), $run['none_page']);

	// The pages load the file only where the shop has a view.
	foreach (array('includes/fn/widgets_catalog.php', 'get_catalog_detail.php') as $file) {
		$source = file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_same(2, substr_count($source, '/includes/fn/product_view_shop.php'), $file);
		pg_assert_same(2, preg_match_all('~if \([^\n]*pg_product_attribute_role_ids\(PG_ATTRIBUTE_ROLE_VIEW\)\) \{\s*require_once\(PG_FUNCTIONS_DIR \. \'/includes/fn/product_view_shop\.php\'\);~', $source), $file);
	}
}

function test_product_view_shop_switch_stands_in_the_tools_row()
{
	$list = product_view_shop_run()['half'];

	pg_assert_contains('<div class="pg-sw-toolbar d-flex"><div class="pg-view" data-pg-view-control="1" data-pg-view-name="light" hidden>', $list['body'], 'two of four are half');
	pg_assert_contains('role="radiogroup" aria-label="Işık"', $list['body']);
	pg_assert_true(strpos($list['body'], '>Off<') < strpos($list['body'], '>On<'), 'in the options\' order');
	pg_assert_same(1, substr_count($list['body'], 'aria-checked="true" tabindex="0" data-pg-view-option="11"'));
	pg_assert_same(1, substr_count($list['body'], 'pg-view-switch'), 'two options are a switch');
	pg_assert_same(' data-pg-view-list data-pg-view-light="11"', $list['attributes']);
	pg_assert_true($list['used']);
}

function test_product_view_shop_cards_carry_their_pictures()
{
	$body = product_view_shop_run()['half']['body'];

	pg_assert_contains('<img data-pg-view-pictures="{&quot;1&quot;:{&quot;12&quot;:&quot;/p1-on.jpg?v=1&quot;}}" data-pg-bind="src:image_url" src="/p1-off.jpg?v=1">', $body, 'the first option\'s picture opens the page');
	pg_assert_contains('{&quot;12&quot;:&quot;/p2-on.jpg?v=1&quot;}}" data-pg-view-texts="{&quot;/p2-on.jpg?v=1&quot;:&quot;Lamp, lit&quot;}" data-pg-bind="src:image_url" src="/p2.jpg?v=1"', $body, 'without one the card keeps its own');
	pg_assert_contains('<img data-pg-bind="src:image_url" src="/p3.jpg?v=1">', $body, 'a product without a view is as it was');
	pg_assert_contains('<img data-pg-bind="src:image_url" src="/p4.jpg?v=1">', $body, 'and one whose file is gone');
	pg_assert_false(strpos($body, 'gone.jpg'));
	pg_assert_false(strpos($body, 'data-pg-view-card'), 'the mark of the drawing is taken off');
}

function test_product_view_shop_fewer_than_half_draw_none()
{
	$list = product_view_shop_run()['less'];

	pg_assert_same('', $list['attributes']);
	pg_assert_false($list['used']);
	pg_assert_false(strpos($list['body'], 'pg-view'));
}

function test_product_view_shop_a_set_follows_its_member()
{
	$run = product_view_shop_run();

	pg_assert_contains('p2-on.jpg', $run['set']['body'], 'the member whose picture the set has');
	pg_assert_contains('p1-on.jpg', $run['set_picked']['body'], 'the member the filter chose');
	pg_assert_contains('src="/p1-off.jpg?v=1"', $run['set_picked']['body']);
	pg_assert_false(strpos($run['set_closed']['body'], 'p2-on.jpg'), 'a closed set gives no member away');
}

function test_product_view_shop_hover_and_off()
{
	$run = product_view_shop_run();

	pg_assert_same('', $run['hover']['attributes'], 'no control');
	pg_assert_false(strpos($run['hover']['body'], 'radiogroup'));
	pg_assert_contains('<div data-pg-view-box class="card">', $run['hover']['body']);
	pg_assert_contains('data-pg-view-hover="/p1-on.jpg?v=1"', $run['hover']['body']);
	pg_assert_true($run['hover']['used']);
	pg_assert_same('<img class="image" src="/p1.jpg">', $run['hover_page'], 'not on the page when it is off there');
	pg_assert_same(array('open' => false, 'ran' => 0), $run['off']);
}

function test_product_view_shop_more_options_are_a_row_of_buttons()
{
	$list = product_view_shop_run()['two'];

	pg_assert_same(5, substr_count($list['body'], 'role="radio"'));
	pg_assert_same(1, substr_count($list['body'], 'pg-view-switch'));
	pg_assert_contains('data-pg-view-light="11"', $list['attributes']);
	pg_assert_contains('data-pg-view-angle="21"', $list['attributes']);
}

function test_product_view_shop_page_control_stands_over_the_gallery()
{
	$run = product_view_shop_run();
	$html = $run['page']['html'];

	pg_assert_true(strpos($html, 'class="pg-views"') < strpos($html, 'class="pg-carousel-wrapper"'));
	pg_assert_true(preg_match('/data-pg-view-page="([^"]*)"/', $html, $m) === 1);
	$data = json_decode(html_entity_decode($m[1], ENT_QUOTES, 'UTF-8'), true);
	pg_assert_same(1, $data['now']);
	pg_assert_same('/p2-on.jpg?v=1', $data['of'][2][1][12]);
	pg_assert_same(1, substr_count($html, 'pg_product_view.js'));
	pg_assert_false(strpos($run['page_none'], 'pg-view'), 'no picture by the attribute, no control');

	pg_assert_true(preg_match('/data-pg-view-page="([^"]*)"/', $run['page_set'], $m) === 1);
	$data = json_decode(html_entity_decode($m[1], ENT_QUOTES, 'UTF-8'), true);
	pg_assert_same(array(0, 2), array($data['now'], $data['first']), 'a set shows its own picture until a view is chosen');
	pg_assert_true(strpos($run['page_set'], 'pg-views') < strpos($run['page_set'], '<p>'), 'out of the paragraph and the link');
	pg_assert_contains('<img data-pg-view-picture', $run['page_set']);
}

function test_product_view_shop_reads_a_page_together()
{
	$run = product_view_shop_run();

	pg_assert_same($run['one'], $run['many'], 'one card and 24 take the same statements');
	pg_assert_true($run['many'] <= 3, 'which are ' . $run['many']);
}

function test_product_view_shop_canvas_draws_the_same_control()
{
	$canvas = product_view_shop_run()['canvas'];
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');

	pg_assert_contains('data-pg-view-control="1"', $canvas['list']);
	pg_assert_contains('data-pg-view-control="1"', $canvas['page']);
	pg_assert_false(strpos($canvas['list'], ' hidden'), 'shown without the script');
	$groups = $canvas['groups'];
	sort($groups);
	pg_assert_same(array(50, 51), $groups, 'the group of such a product and the one above it');
	pg_assert_contains('siteWords.product_view', $source);
	pg_assert_contains("'product_view' =>", file_get_contents(PG_FUNCTIONS_DIR . '/includes/designer_screen.php'));
}

function test_product_view_shop_names_are_safe_for_an_attribute()
{
	$slugs = pg_product_view_slugs(array(1 => 'Light', 2 => 'light', 3 => '光', 4 => 'Işık "x" onload=1'));

	pg_assert_same('light', $slugs[1]);
	pg_assert_same(4, count(array_unique($slugs)), 'no two are the same');

	foreach ($slugs as $slug) {
		pg_assert_true(preg_match('/^[a-z0-9-]+$/', $slug) === 1, $slug);
	}
}

function test_product_view_shop_root_takes_the_attributes()
{
	pg_assert_same('<div a="1" class="x"><p>1</p></div>', pg_product_view_root('<div class="x"><p>1</p></div>', ' a="1"'));
	pg_assert_same('<div a="1" style="display:contents"><i></i><b></b></div>', pg_product_view_root('<i></i><b></b>', ' a="1"'));
	pg_assert_same('<div a="1" style="display:contents">x<b></b></div>', pg_product_view_root('x<b></b>', ' a="1"'));
}

function test_product_view_shop_place_of_a_very_long_tag()
{
	$html = '<div data-x="' . str_repeat('a', 300000) . '"' . str_repeat(' b', 100000) . '><img data-pg-bind="alt:name;src:image_url"></div>';

	pg_assert_true(is_array(pg_product_view_image($html, PG_PRODUCT_VIEW_BOUND)));
}

function test_product_view_shop_script()
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return;
	}

	$file = PG_FUNCTIONS_DIR . '/assets/js/pg_product_view.js';
	$out = array();
	exec('node -e ' . escapeshellarg('var m = require(' . json_encode($file) . ');'
		. 'var p = {1: {11: "off", 12: "on"}, 2: {22: "side"}}, now = {1: "12", 2: "22"}, first = {1: "11", 2: "21"};'
		. 'console.log(JSON.stringify(['
		. 'm.read("[[1,12],[0,3],\"x\"]"), m.read("{"), m.read(null),'
		. 'm.chosen([["1", "12"], ["2", "22"]], 1, 11),'
		. 'm.pick(p, [["1", "12"], ["2", "22"]], now, first, false), m.pick(p, [["2", "22"], ["1", "12"]], now, first, false),'
		. 'm.pick({1: p[1]}, [["1", "12"], ["2", "22"]], now, first, false), m.pick(p, [], {1: "11"}, first, false), m.pick(p, [], {1: "11"}, first, true),'
		. 'm.mapped("/a.jpg?w=480&v=1 480w, /a.jpg?v=1 600w", "/b.jpg?v=2"),'
		. 'm.same("http://h/a%20b.jpg?w=4", "/a b.jpg"), m.same("", ""), m.same("/a.jpg", "/b.jpg"),'
		. 'm.moved("ArrowRight", 1, 2, false), m.moved("ArrowRight", 0, 3, true), m.moved("End", 0, 3, false), m.moved("a", 0, 3, false)]));') . ' 2>&1', $out);

	pg_assert_same(array(
		array(array('1', '12')), array(), array(),
		array(array('2', '22'), array('1', '11')),
		'side', 'on',
		'on', '', 'off',
		'/b.jpg?v=2&w=480 480w, /b.jpg?v=2 600w',
		true, false, false,
		0, 2, 2, -1,
	), json_decode(implode("\n", $out), true), 'the view chosen last wins: ' . implode("\n", $out));
}
