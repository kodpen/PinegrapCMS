<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a visitor whose browser gives the site less than it expects still
 * gets: no scripts, a content blocker that keeps the cookie notice's script
 * away, the browser inside an app that refuses the clipboard, and a form sent
 * after its session has ended.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/classic_catalog.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/place_list.php');

// A stylesheet with comments out and white space as the minifier leaves it.
function visitor_without_scripts_css($file)
{
	$css = preg_replace('~/\*.*?\*/~s', '', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));

	return preg_replace(array('/\s+/', '/\s*([{};])\s*/'), array(' ', '$1'), $css);
}

function test_visitor_without_scripts_classic_site()
{
	foreach (array('livesite.src.css', 'livesite.min.css', 'frontend.src.css', 'frontend.min.css') as $file) {
		$css = visitor_without_scripts_css($file);

		pg_assert_contains('@media (scripting: none){ul.software_menu, .software_catalog_detail .slides img{visibility: visible !important;}', $css, "$file: the menu");
		pg_assert_contains('.masonry, .masonryFlyIn .masonry-item{opacity: 1 !important;transform: none !important;}', $css, "$file: products and articles");
		pg_assert_contains('.masonry-item{position: static !important;}', $css, "$file: not all in one place");
		pg_assert_contains('.masonry-loader{display: none !important;}', $css, "$file: no spinner that never ends");
		pg_assert_contains('.background-image-holder > img{display: block !important;', $css, "$file: a section's picture");
		pg_assert_contains('.credit_debit_card{display: block !important;}', $css, "$file: the card fields");
		pg_assert_contains('.mobile-toggle{display: none !important;}', $css, "$file: the phone's menu stands open");
		pg_assert_same(substr_count($css, '{'), substr_count($css, '}'), "$file: every block is closed");
	}
}

function test_visitor_without_scripts_designed_site()
{
	$css = visitor_without_scripts_css('assets/css/themes/base.css');
	$start = strpos($css, '@media (scripting: none){');
	pg_assert_true($start !== false && $start < strpos($css, '@media print'), 'before the print block, which has the last word');
	$block = substr($css, (int) $start, (int) strpos($css, '@media print') - (int) $start);

	foreach (array('.collapse:not(.show){display: block;}', '.tab-content > .tab-pane{display: block;opacity: 1;}', '.offcanvas{position: static;', '.carousel-inner{display: flex;overflow-x: auto;}', '> .dropdown-menu{display: block;') as $rule) {
		pg_assert_contains($rule, $block, $rule);
	}

	// Bootstrap keeps a wide menu bar as a row with !important: a closed one
	// opened with !important would break it.
	pg_assert_false(strpos($block, '!important'), 'nothing beats the wide bar');
	pg_assert_same(substr_count($block, '{') - 1, substr_count($block, ':root:not([data-pg-still]) '), 'a page\'s picture is drawn as the others see it');

	$preview = (string) file_get_contents(PG_FUNCTIONS_DIR . '/design_preview.php');
	pg_assert_contains("'<html data-pg-still'", $preview, 'the picture carries the mark');
	pg_assert_same(2, substr_count($preview, '$pg_design_preview_still(pg_design_preview_strip_scripts('), 'both pictures carry it');
}

function test_visitor_without_scripts_booking()
{
	$html = pg_booking_widget_no_script_html();

	pg_assert_true((bool) preg_match('~^<noscript>.*</noscript>$~s', $html), 'only without scripts');
	pg_assert_contains('role="alert"', $html);
	pg_assert_contains(h(lang('Booking a time here needs JavaScript, which is switched off in your browser. Switch it on and open the page again, or contact us to book.')), $html);

	foreach (array('step_staff', 'step_when', 'step_details', 'step_done') as $part) {
		pg_assert_true(array_key_exists($part, array_flip(array_map(function ($name) {
			return (strpos($name, 'booking_') === 0) ? substr($name, 8) : $name;
		}, pg_booking_widget_parts()))), "$part is a part of the widget");
		pg_assert_contains('[data-pg-booking-part="' . $part . '"]', $html, "$part is left out");
	}

	$tree = json_encode(array('type' => 'root', 'props' => array(), 'children' => array()));
	$service = array('id' => 3, 'name' => 'Cut', 'description' => '', 'length_minutes' => 60, 'price' => 0, 'enabled' => 1);
	$staff = array(array('id' => 1, 'name' => 'Ann', 'service_ids' => '[3]', 'enabled' => 1));
	pg_assert_contains('<noscript>', _render_system_widget_booking($tree, 7, array(), 'preview', array(array($service), $staff)), 'with services');
	pg_assert_same(false, strpos(_render_system_widget_booking($tree, 7, array(), 'preview', array(array(), array())), '<noscript>'), 'nothing to book, nothing to say');
}

function test_visitor_without_scripts_product_options()
{
	$products = array(
		70 => array(4 => array(10), 5 => array(20)),
		71 => array(4 => array(11), 5 => array(20)),
		72 => array(4 => array(11), 5 => array(21)),
		73 => array(4 => array(12)),
	);
	$pick = function ($id, $no_value = 0) {
		return array('id' => $id, 'no_value' => $no_value);
	};

	pg_assert_same(72, pg_catalog_chosen_product_id($products, array(4 => $pick(11), 5 => $pick(21))), 'the one with both options');
	pg_assert_same(0, pg_catalog_chosen_product_id($products, array(4 => $pick(11))), 'two fit: nothing is guessed');
	pg_assert_same(0, pg_catalog_chosen_product_id($products, array(4 => $pick(10), 5 => $pick(21))), 'none fits');
	pg_assert_same(0, pg_catalog_chosen_product_id($products, array()), 'nothing chosen');
	pg_assert_same(73, pg_catalog_chosen_product_id($products, array(4 => $pick(12), 5 => $pick(29, 1))), 'No Thanks picks the product without the attribute');
	pg_assert_same(0, pg_catalog_chosen_product_id($products, array(4 => $pick(12), 5 => $pick(20))), 'an attribute the product lacks');

	// Refused before a table is read.
	pg_assert_same(0, pg_catalog_posted_options_product_id(array('attribute_4' => ''), '/shop-product/Office_Chair'), 'a list left empty');
	pg_assert_same(0, pg_catalog_posted_options_product_id(array('attribute_4' => array('11')), '/shop-product/Office_Chair'), 'an array');
	pg_assert_same(0, pg_catalog_posted_options_product_id(array('attribute_4' => '11 OR 1=1'), '/shop-product/Office_Chair'), 'not a number');
	pg_assert_same(0, pg_catalog_posted_options_product_id(array('attribute_4' => '11'), ''), 'no page');
	pg_assert_same(0, pg_catalog_posted_options_product_id(array('quantity' => '1'), '/shop-product/Office_Chair'), 'no options');

	$page = (string) file_get_contents(PG_FUNCTIONS_DIR . '/catalog_detail.php');
	$fill = strpos($page, 'pg_catalog_posted_options_product_id($_POST');
	pg_assert_true($fill !== false && $fill < strpos($page, 'FROM products'), 'asked before the product is read, so every check of the sale still follows');
	pg_assert_contains("if ((string) \$liveform->get_field_value('product_id') === '') {", $page, 'a product the page posted is kept');
}

function test_visitor_with_an_ended_session_goes_back_to_what_was_typed()
{
	$link = array('type' => 'link', 'props' => array('_bindings' => array('href' => '__back_url')));
	$own = array('type' => 'link', 'props' => array('_bindings' => array('href' => '__back_url'), '_attrs' => array(array('name' => 'onClick', 'value' => 'mine()'))));
	$home = array('type' => 'link', 'props' => array('_bindings' => array('href' => '__home_url')));
	$tree = array('type' => 'root', 'children' => array(array('type' => 'div', 'children' => array($link, $own, $home))));

	pg_sw_error_back_links($tree);
	$links = $tree['children'][0]['children'];

	pg_assert_same(array(array('name' => 'onclick', 'value' => 'if(window.history.length>1){window.history.back();return false}')), $links[0]['props']['_attrs'], 'the browser\'s own way back; a new window follows the address');
	pg_assert_same($own, $links[1], 'a link with an onclick of its own');
	pg_assert_same($home, $links[2], 'another link');
}

function test_visitor_without_scripts_way_back_of_an_error()
{
	$line = pg_error_no_script_back_html('Use <Back>');
	pg_assert_same(' <noscript>Use &lt;Back&gt;</noscript>', $line);

	$message = 'Your session expired. <a href="javascript:history.go(-1)">Go back</a>.' . $line;
	pg_assert_same('Your session expired. Go back. <noscript>Use &lt;Back&gt;</noscript>', pg_sw_error_message_html($message), 'a designed error page keeps the line for a browser without scripts only');
	pg_assert_same('Gone.', pg_sw_error_message_html('Gone.'), 'a message without it');
}

function test_visitor_blocker_map_says_why_it_stays_away()
{
	$text = 'The map cannot be shown: something in your browser, an ad blocker for example, stops the cookie settings from opening.';
	pg_assert_true(array_key_exists($text, pg_place_list_labels()), 'the page hands the script the words');

	@exec('node --version 2>&1', $out, $code);
	if ($code !== 0) {
		return;
	}

	$file = tempnam(sys_get_temp_dir(), 'pg_map') . '.js';
	file_put_contents($file, 'var m = require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_map.js') . ");\n"
		. "var doc = function (box) { return { getElementById: function (id) { return id === 'pg-cc' ? box : null; } }; };\n"
		. "var box = function (ready) { return { getAttribute: function (name) { return name === 'data-ready' ? ready : null; } }; };\n"
		. "console.log([m.noticeRuns(doc(box('1'))), m.noticeRuns(doc(box(null))), m.noticeRuns(doc(null))].join(','));\n");
	exec('node ' . escapeshellarg($file) . ' 2>&1', $lines);
	unlink($file);
	pg_assert_same('true,false,false', implode("\n", $lines), 'the button is offered only where it opens something');
}

// A blocker can also let the notice's script run and hide the notice: the
// button then opened a box nobody sees.
function test_visitor_blocker_map_button_says_when_the_notice_stays_hidden()
{
	@exec('node --version 2>&1', $out, $code);
	if ($code !== 0) {
		return;
	}

	$file = tempnam(sys_get_temp_dir(), 'pg_map') . '.js';
	file_put_contents($file, 'var m = require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_map.js') . ");\n"
		. "var doc = function (card) { return { getElementById: function (id) { return id === 'pg-cc-card' ? card : null; } }; };\n"
		. "var card = function (hidden, boxes) { return { hidden: hidden, getClientRects: function () { return boxes; } }; };\n"
		. "console.log([m.noticeShown(doc(card(false, [1]))), m.noticeShown(doc(card(false, []))), m.noticeShown(doc(card(true, []))), m.noticeShown(doc(null))].join(','));\n");
	exec('node ' . escapeshellarg($file) . ' 2>&1', $lines);
	unlink($file);
	pg_assert_same('true,false,false,false', implode("\n", array_slice($lines, 0, 1)), 'seen only with a box');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_map.js');
	pg_assert_true((bool) preg_match('/notice\.click\(\);\s*if \(!noticeShown\(root\.document\)\) \{/', $source), 'the press looks whether the notice came up');
}

function test_visitor_in_an_app_copy_says_copied_only_when_it_was()
{
	$html = html_entity_decode(pg_referral_account_link_html('https://shop.example/?a=R7'), ENT_QUOTES, 'UTF-8');
	pg_assert_contains('navigator.clipboard.writeText(i.value).then(d,o);', $html, 'the answer is awaited, a refusal copies the old way');
	pg_assert_contains("if(document.execCommand('copy')){d();}", $html, 'and that one may fail too');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/frontend.src.js');
	pg_assert_true((bool) preg_match('/navigator\.share\(\{title: document\.title, url: url\}\)\[\'catch\'\]\(function\(error\) \{\s*if \(!error \|\| error\.name !== \'AbortError\'\) \{\s*copy\(\);/', $source), 'a refused share sheet copies the comment\'s link');
	pg_assert_contains('["catch"](function(e){e&&"AbortError"===e.name||n()})', (string) file_get_contents(PG_FUNCTIONS_DIR . '/frontend.min.js'), 'the twin');
}
