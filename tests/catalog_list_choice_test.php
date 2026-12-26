<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a product's choice on the designed Catalog List, drawn by its
 * attribute's kind (includes/fn/catalog_list_choice.php): the dots of a
 * card, who is left out of them, the member a card shows for a color chosen
 * in the filter, the place of the dots in any card, the filter's options and
 * their twin on the designer's canvas, and the keys and pictures of
 * assets/js/pg_catalog_choice.js.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/catalog_list_choice.php');
require_once(__DIR__ . '/catalog_listing_closed_blocks_test.php');

function catalog_list_choice_run()
{
	static $answer = null;

	if ($answer === null) {
		$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/catalog_list_choice_run.php') . ' 2>&1');
		$answer = json_decode($output, true);
		pg_assert_true(is_array($answer), 'the shop answers: ' . substr($output, 0, 600));
	}

	return $answer;
}

function test_catalog_list_choice_card_draws_five_dots_and_the_rest()
{
	$cards = catalog_list_choice_run()['plain']['cards'];

	pg_assert_same(array(101, 102, 103, 104, 105), $cards['group1']['dots'], 'five in the options\' order');
	pg_assert_same(3, $cards['group1']['more'], 'the rest are a number');
	pg_assert_contains('And 3 more.', $cards['group1']['html'], 'which is said in words too');
	pg_assert_same(0, $cards['group1']['own'], 'a set shows none of them');
	pg_assert_same(array(201, 202, 203), $cards['group2']['dots']);
	pg_assert_same(0, $cards['group2']['more']);
	pg_assert_same(array(), $cards['group3']['dots'], 'one color is no choice');
	pg_assert_same(array(101, 102, 103, 104, 107), $cards['product107']['dots'], 'the card\'s own color is always drawn');
	pg_assert_same(107, $cards['product107']['own']);
	pg_assert_same(202, $cards['product202']['own']);
	pg_assert_contains('role="radiogroup" aria-label="Colour"', $cards['group1']['html']);
	pg_assert_contains('data-pg-picture-of="/p-101.jpg" data-pg-picture-text="Red &quot;mug&quot;"', $cards['group1']['html'], 'the picture brings its alt text');
	pg_assert_contains('data-pg-picture-of="/p-102.jpg">', $cards['group1']['html'], 'one without a text is as it was');
	pg_assert_contains('<img data-pg-card-picture data-pg-bind', $cards['group1']['html']);
}

function test_catalog_list_choice_leaves_out_who_is_off()
{
	$card = catalog_list_choice_run()['off']['cards']['group1'];

	pg_assert_same(array(101, 104, 105, 106, 107), $card['dots']);
	pg_assert_same(1, $card['more'], 'nor counted');
	pg_assert_same(0, preg_match('~p-10[23]\b~', $card['html']), 'nor named');
}

function test_catalog_list_choice_leaves_out_what_the_visitor_may_not_open()
{
	$closed = catalog_list_choice_run()['closed']['cards'];

	pg_assert_same(5, count($closed['group1']['dots']), 'an open set keeps its dots');

	foreach (array('group2', 'product202') as $card) {
		pg_assert_same(array(), $closed[$card]['dots'], $card . ' of a closed set has none');
		pg_assert_false(strpos($closed[$card]['html'], 'p-20'), $card . ' names no member');
	}

	$followed = catalog_list_choice_run()['followed_closed'];
	pg_assert_same(array(1), array_keys($followed['picks']), 'a closed member gives no card its picture, price or link');
	pg_assert_same(array('104', '102'), $followed['kept'], 'and is in no price range');
}

function test_catalog_list_choice_card_follows_the_color_of_the_filter()
{
	$followed = catalog_list_choice_run()['followed'];

	pg_assert_same(array('id' => 102, 'count' => 2, 'image' => '/p-102.jpg', 'url' => '/item/p-102'), $followed['picks'][1], 'the set\'s first member that matches');
	pg_assert_same(102, $followed['cards']['group1']['own']);
	pg_assert_same(203, $followed['picks'][2]['id']);
	pg_assert_same(array(), catalog_list_choice_run()['followed_size']['picks'], 'a button is no picture to follow');
}

function test_catalog_list_choice_reads_a_page_together()
{
	$answer = catalog_list_choice_run();

	pg_assert_same($answer['one']['ran'], $answer['many']['ran'], '48 cards ask what one asks');
	pg_assert_true($answer['many']['ran'] <= 5, 'in ' . $answer['many']['ran'] . ' statements');
	pg_assert_same(null, $answer['none'], 'lists and views alone draw nothing');
}

function test_catalog_list_choice_option_leads_to_the_nearest_member()
{
	$members = array(
		1 => array('options' => array(5 => 51, 6 => 61)),
		2 => array('options' => array(5 => 52, 6 => 61)),
		3 => array('options' => array(5 => 52, 6 => 62)),
		4 => array('options' => array(5 => 51, 6 => 62)),
	);
	$order = array(52 => 0, 51 => 1);

	pg_assert_same(array(52 => 2, 51 => 1), pg_catalog_choice_options($members, array(5), $order)['options'], 'the first of the set');
	pg_assert_same(array(52 => 3, 51 => 4), pg_catalog_choice_options($members, array(5), $order, 4)['options'], 'the one of the same size');
	pg_assert_same(null, pg_catalog_choice_options($members, array(7), $order));
}

// Where the dots land: "@" in the card.
function catalog_list_choice_test_place($card)
{
	$place = pg_catalog_choice_place($card, '/p.jpg');

	return ($place === null) ? null : substr($card, 0, $place[1]) . '@' . substr($card, $place[1]);
}

function test_catalog_list_choice_place_in_a_card()
{
	$image = '<img src="/p.jpg" alt="a > b">';
	$name = '<span data-pg-bind="text:name">N</span>';

	foreach (array(
		'after the name' => '<div>' . $image . '<div><h5 data-pg-bind="text:short_description">N</h5>@<p>1</p></div></div>',
		'out of the heading' => '<div>' . $image . '<h3>' . $name . '</h3>@</div>',
		'out of a link over the card' => '<div><a href="#">' . $image . '<div>' . $name . '</div></a>@</div>',
		'out of a row with the price' => '<div>' . $image . '<div class="d-flex">' . $name . '<b>1</b></div>@</div>',
		'in a card laid out as a row' => '<div class="d-flex">' . $image . '<div><h5 data-pg-bind="text:name">N</h5>@</div></div>',
		'after the picture\'s frame' => '<div><div class="ratio ratio-4x3"><a href="#">' . $image . '</a></div>@<p>1</p></div>',
		'past a comment and a script' => '<div><!-- </div> --><script>"</div>"</script>' . $image . '<h5>' . $name . '</h5>@</div>',
	) as $label => $card) {
		pg_assert_same($card, catalog_list_choice_test_place(str_replace('@', '', $card)), $label);
	}

	foreach (array(
		'without a picture' => '<div><h5 data-pg-bind="text:name">N</h5></div>',
		'with another picture' => '<div><img src="/logo.png">' . $name . '</div>',
		'in a table row' => '<tr><td data-pg-bind="text:name">N</td><td>' . $image . '</td></tr>',
		'a link alone' => '<a href="#">' . $image . $name . '</a>',
	) as $label => $card) {
		pg_assert_same(null, catalog_list_choice_test_place($card), $label);
	}
}

function catalog_list_choice_test_attrs()
{
	return array(
		1 => array('attr_label' => 'Colour', 'options' => array(array('option_id' => 11, 'option_label' => 'Red & "wine"'), array('option_id' => 12, 'option_label' => 'Natural'))),
		2 => array('attr_label' => 'Size:', 'options' => array(array('option_id' => 21, 'option_label' => 'S $1'), array('option_id' => 22, 'option_label' => 'M'))),
		3 => array('attr_label' => 'Finish', 'options' => array(array('option_id' => 31, 'option_label' => 'Matt'))),
	);
}

function test_catalog_list_choice_filter_draws_by_kind_as_the_canvas()
{
	$looks = array(1 => array('kind' => 'color', 'options' => array(11 => array('color' => 'dc3545', 'color2' => ''), 12 => array('color' => '', 'color2' => ''))), 2 => array('kind' => 'button', 'options' => array()));
	$html = pg_catalog_attribute_filters_html(catalog_list_choice_test_attrs(), array(1 => 11), 'checkboxes', 'catalog_listing_blocks_test_query', 7, $looks);

	pg_assert_contains('role="radiogroup" aria-label="Colour"', $html);
	pg_assert_contains('<a class="pg-attr-option pg-attr-color" role="radio" aria-checked="true" href="?pg_attr_1=11" title="Red &amp; &quot;wine&quot;">', $html);
	pg_assert_contains('<a class="pg-attr-option pg-attr-button" role="radio" aria-checked="false" href="?pg_attr_1=12">', $html, 'an option without its color is a button');
	pg_assert_contains('<a class="pg-attr-option pg-attr-button" role="radio" aria-checked="true" href="?">', $html, '"All" of the size');
	pg_assert_contains('type="checkbox"', $html, 'a list stays as it was');

	$js = catalog_listing_blocks_test_run('[_sdCatalogAttrFiltersHtml(' . json_encode(catalog_list_choice_test_attrs()) . ', { 1: 11 }, "checkboxes", query, 7, ' . json_encode($looks) . ')]');

	if ($js !== null) {
		pg_assert_same($html, $js[0], 'the canvas draws the same');
	}
}

function test_catalog_list_choice_script()
{
	$out = array();
	$file = PG_FUNCTIONS_DIR . '/assets/js/pg_catalog_choice.js';
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return;
	}

	$out = array();
	exec('node -e ' . escapeshellarg('var m = require(' . json_encode($file) . '); console.log(JSON.stringify(['
		. 'm.sized("/b.jpg?v=2", "/a.jpg?v=1&w=480&f=webp"), m.sized("/b.jpg", "/a.jpg?w=480"), m.sized("/b.jpg?v=2", "/a.jpg?v=1"), m.sized("https://x.test/b.jpg", "/a.jpg?w=480"), m.sized("/b.jpg", "//x.test/a.jpg?w=480"),'
		. 'm.moved("ArrowRight", 2, 3, false), m.moved("ArrowRight", 0, 3, true), m.moved("ArrowUp", 0, 3, false), m.moved("Home", 2, 3), m.moved("End", 0, 3), m.moved("a", 0, 3)]))') . ' 2>&1', $out);
	pg_assert_same(array('/b.jpg?v=2&w=480&f=webp', '/b.jpg?w=480', '/b.jpg?v=2', 'https://x.test/b.jpg', '/b.jpg', 0, 2, 2, 0, 2, -1), json_decode(implode('', $out), true), implode("\n", $out));
}
