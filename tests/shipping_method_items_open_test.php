<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Shipping Method widget's items as elements: the section
 * recipient_items keeps the markup it always printed
 * (includes/fn/widgets_shipping_method.php), the elements that take its
 * place print the same words, classes and link from the list
 * shipping.items, and the designer's twins (assets/js/style_designer.src.js,
 * run under Node; skipped on a machine without it) build the same elements
 * and draw the same section.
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

foreach (array('VISITOR_CURRENCY_EXCHANGE_RATE' => 1, 'VISITOR_CURRENCY_SYMBOL' => '$', 'VISITOR_CURRENCY_CODE_FOR_OUTPUT' => '') as $name => $value) {
	defined($name) || define($name, $value);
}

function sm_items_test_source()
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
}

// The body of the named function, up to the next function at the same indentation.
function sm_items_test_function($source, $name)
{
	$from = strpos($source, '    function ' . $name . '(');
	pg_assert_true($from !== false, 'the designer has ' . $name . '()');
	$to = strpos($source, "\n    function ", $from + 10);
	pg_assert_true($to !== false, $name . '() has an end');

	return substr($source, $from, $to - $from);
}

// Runs a JavaScript expression over the cut twins; null without Node.
function sm_items_test_run($expr)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	if ($code !== 0) {
		return null;
	}

	$source = sm_items_test_source();
	$script = "function esc(s) { if (!s && s !== 0) return ''; return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/\"/g, '&quot;'); }\n"
		. "function _sdT(s) { return s; }\n"
		. "function _sdAnyParent() { return null; }\n"
		. "function _getSystemWidgetRegionType() { return 'shipping_method'; }\n"
		. "function createNode(type, props, children) { return { type: type, props: props || {}, children: children || [] }; }\n";
	foreach (array('_sdPartEl', '_sdPartWhen', '_sdPartSentence', '_sdShippingMethodPart', '_sdShippingMethodOpens', '_sdShippingMethodSectionToTree', '_sdShippingMethodItemsHtml') as $fn) {
		$script .= sm_items_test_function($source, $fn) . "\n";
	}
	$script .= 'console.log(JSON.stringify(' . $expr . '));';
	$file = tempnam(sys_get_temp_dir(), 'pgsmitems');
	file_put_contents($file, $script);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(0, $code, implode("\n", $out));

	return json_decode(implode("\n", $out), true);
}

// An order line as the widget reads it, whether it may go to the address.
function sm_items_test_line($id, $name, $quantity, $price, $restricted = false, $code = 'SKU')
{
	return array('id' => $id, 'product_id' => 10 + $id, 'product_name' => $code . $id, 'quantity' => $quantity,
		'price' => $price, 'short_description' => $name, 'restricted' => $restricted);
}

function sm_items_test_shown($lines)
{
	return pg_sm_items_shown($lines, 'It cannot be sent <there>.', '/shop/remove_item_from_cart.php', '/ship?ship_to_id=4&x=1', 'tok en');
}

// The lines each shop case draws.
function sm_items_test_cases()
{
	return array(
		'no item'                => array(),
		'one item'               => array(sm_items_test_line(1, 'Linen shirt', 1, 4990)),
		'several items'          => array(sm_items_test_line(1, 'Linen shirt', 2, 4990), sm_items_test_line(2, 'Mug & "cup"', 12, 125), sm_items_test_line(3, 'Té <verde>', 1, 129900)),
		'a restricted item'      => array(sm_items_test_line(1, 'Lithium battery', 3, 1500, true)),
		'one of two restricted'  => array(sm_items_test_line(1, 'Linen shirt', 1, 4990), sm_items_test_line(2, 'Lithium battery', 1, 1500, true)),
		'a product with options' => array(sm_items_test_line(1, 'Linen shirt, L / Blue', 1, 4990), sm_items_test_line(2, 'Linen shirt, M / Red', 1, 4990)),
		'no price'               => array(sm_items_test_line(1, 'Free sample', 1, 0), sm_items_test_line(2, 'Free sample, two', 2, null)),
		'no short description'   => array(sm_items_test_line(7, '', 1, 100)),
	);
}

// The section as the widget has always printed it.
function sm_items_test_before($lines)
{
	if (!$lines) return '';
	$html = '<ul class="list-group pg-sm-items">';
	foreach ($lines as $l) {
		$html .= '<li class="list-group-item d-flex flex-wrap justify-content-between gap-2"><span>'
			. h($l['short_description'] !== '' ? $l['short_description'] : $l['product_name'])
			. ' <span class="text-muted">&times; ' . $l['quantity'] . '</span></span><span class="fw-semibold">'
			. prepare_price_for_output((int) $l['price'] * $l['quantity'], false, '', 'html') . '</span>';
		if ($l['restricted']) {
			$html .= '<span class="w-100 small text-danger">It cannot be sent &lt;there&gt;. <a href="/shop/remove_item_from_cart.php?order_item_id=' . $l['id']
				. '&amp;screen=shipping_method&amp;send_to=%2Fship%3Fship_to_id%3D4%26x%3D1&amp;token=tok+en" class="link-danger">' . h(lang('Remove')) . '</a></span>';
		}
		$html .= '</li>';
	}

	return $html . '</ul>';
}

// The opened part as the widget draws it, its list filled from the lines.
function sm_items_test_draw($lines)
{
	static $sid = 170;
	$tree = array('type' => 'root', 'props' => array(), 'children' => pg_sm_part('recipient_items'));
	$scope = pg_sw_finish_open(array('sid' => ++$sid, 'kind' => 'shipping_method', 'email' => false));
	try {
		$html = trim(_render_tree_node($tree, 0, 0));
		pg_assert_same(array('shipping.items'), array_keys((array) pg_sw_list_wanted('shipping')), 'the list it asks for');
		$shown = sm_items_test_shown($lines);
		pg_sw_list_publish('shipping', pg_sm_list_rows($shown));
		$html = _pg_member_apply_tokens($html, pg_sm_items_tokens($shown));
	} finally {
		pg_sw_finish_close();
	}

	return pg_sw_finish_widget_html($html, $scope);
}

// $html as its tags with their class and address, and its words, entities
// read as text. The hook of a bound element, the span that holds one value,
// and the white space beside a tag are left out; a price kept on one line by
// a span of its own reads as one kept so by its class.
function sm_items_test_words($html)
{
	$html = preg_replace('#class="fw-semibold"><span style="white-space: nowrap">([^<]*)</span>#', 'class="fw-semibold text-nowrap">$1', $html);
	$html = preg_replace('/ class=""| data-pg-bind="[^"]*"/', '', $html);
	do {
		$html = preg_replace('#<span>([^<]*)</span>#', '$1', $html, -1, $found);
	} while ($found);
	$html = preg_replace('/<a class="link-danger" href="([^"]*)">/', '<a href="$1" class="link-danger">', $html);

	return trim(html_entity_decode(preg_replace(array('/\s+/u', '/\s*(<[^>]*>)\s*/'), array(' ', '$1'), $html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
}

function test_shipping_items_section_prints_what_it_printed()
{
	foreach (sm_items_test_cases() as $case => $lines) {
		pg_assert_same(sm_items_test_before($lines), pg_sm_items_html(sm_items_test_shown($lines)), $case);
	}
}

function test_shipping_items_opened_part_prints_the_same()
{
	foreach (sm_items_test_cases() as $case => $lines) {
		pg_assert_same(sm_items_test_words(sm_items_test_before($lines)), sm_items_test_words(sm_items_test_draw($lines)), $case);
	}
}

// The words a visitor reads keep their spaces between the elements.
function test_shipping_items_opened_part_keeps_its_spaces()
{
	$text = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(sm_items_test_draw(array(sm_items_test_line(1, 'Lithium battery', 3, 1500, true)))), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
	pg_assert_contains('Lithium battery × 3', $text);
	pg_assert_contains('It cannot be sent <there>. ' . lang('Remove'), $text);
}

// A shop that sells in another currency, one written without a subunit
// among them: the amount is the section's to the letter, its sign a
// character and not an entity.
function test_shipping_items_in_another_currency()
{
	foreach (array(array('symbol' => '&yen;', 'suffix' => ' JPY', 'rate' => 156.4), array('symbol' => '&euro;', 'suffix' => ' EUR', 'rate' => 0.92)) as $money) {
		$had = pg_order_display();
		pg_order_display($money + array('code' => trim($money['suffix'])));
		try {
			$lines = array(sm_items_test_line(1, 'Linen shirt', 2, 4990), sm_items_test_line(2, 'Lithium battery', 1, 1500, true));
			$before = sm_items_test_before($lines);
			$row = pg_sm_list_rows(sm_items_test_shown($lines));
			$drawn = sm_items_test_draw($lines);
		} finally {
			pg_order_display($had === null ? false : $had);
		}
		pg_assert_same(sm_items_test_words($before), sm_items_test_words($drawn), $money['suffix']);
		pg_assert_contains(html_entity_decode($money['symbol'], ENT_QUOTES | ENT_HTML5, 'UTF-8'), $row['shipping.items'][0][0]['__item_total'], 'the sign as a character');
		pg_assert_contains(trim($money['suffix']), $row['shipping.items'][0][0]['__item_total'], 'the code after it');
	}
}

// The list is the widget's own, and every row carries its tokens.
function test_shipping_items_list_source()
{
	pg_assert_same(array('shipping.items'), array_keys(pg_sw_kind_lists('shipping_method')), 'offered in the Shipping Method widget');
	foreach (array('shopping_cart', 'express_order', 'order_preview', 'shipping_address_and_arrival', 'order_view') as $kind) {
		pg_assert_false(isset(pg_sw_kind_lists($kind)['shipping.items']), 'not in ' . $kind);
	}
	$sources = pg_sw_list_sources();
	pg_assert_same('shipping', $sources['shipping.items']['family']);
	$tokens = array_column($sources['shipping.items']['tokens'], 0);
	foreach (pg_sm_list_rows(sm_items_test_shown(sm_items_test_cases()['one of two restricted']))['shipping.items'][0] as $row) {
		pg_assert_same($tokens, array_keys($row));
	}
	pg_assert_same(array('shipping.items' => array(0 => array())), pg_sm_list_rows(array()));
	$rows = pg_sm_list_rows(sm_items_test_shown(sm_items_test_cases()['one of two restricted']))['shipping.items'][0];
	pg_assert_same('', $rows[0]['__item_restriction'], 'an item that may go there has no restriction');
	pg_assert_same('', $rows[0]['__item_remove_url'], 'nor a link that removes it');
	pg_assert_same('It cannot be sent <there>.', $rows[1]['__item_restriction'], 'the raw words: the list escapes them');
	pg_assert_same(array(), pg_sm_part('other'), 'no other section opens');
}

// The classic page's table: every item's remove link, the row's class and the
// values of the whole read, empty when it was not made.
function test_shipping_items_classic_table_values()
{
	$lines = sm_items_test_cases()['one of two restricted'];
	$rows = pg_sm_list_rows(sm_items_test_shown($lines))['shipping.items'][0];
	pg_assert_contains('order_item_id=1&screen=shipping_method', $rows[0]['__item_take_out_url'], 'an item that may go there too');
	pg_assert_same(array('', 'danger'), array($rows[0]['__item_row_class'], $rows[1]['__item_row_class']));
	pg_assert_same(array('', '1', '', ''), array($rows[0]['__item_image'], $rows[0]['__item_no_image'], $rows[0]['__item_price_html'], $rows[0]['__item_description_html']));
	$lines[0] += array('image_url' => '/shirt.jpg', 'full_description' => '<p>Linen</p>', 'price_html' => '$49.90', 'stock_html' => '<p>Late</p>', 'preorder_label' => 'Soon', 'event' => 'Fair', 'event_dates_html' => '1 May');
	$row = pg_sm_list_rows(sm_items_test_shown($lines))['shipping.items'][0][0];
	pg_assert_same(array('/shirt.jpg', '', '<p>Linen</p>', '$49.90', '<p>Late</p>', 'Soon', 'Fair', '1 May'), array($row['__item_image'], $row['__item_no_image'], $row['__item_description_html'],
		$row['__item_price_html'], $row['__item_stock_html'], $row['__item_preorder_label'], $row['__item_event'], $row['__item_event_dates_html']));
	$raw = pg_sw_raw_token_keys();
	foreach (array_keys($row) as $key) {
		pg_assert_same(substr($key, -5) === '_html', isset($raw[$key]), $key . ': markup by its name alone');
	}
}

// The further columns are read for a layout that prints one of them alone.
function test_shipping_items_whole_read()
{
	$new = json_encode(array('children' => pg_sm_part('recipient_items')));
	pg_assert_same(false, pg_sm_items_whole($new), 'a widget placed in the designer reads what it did');
	pg_assert_same(false, pg_sm_items_whole('{"text":"^^__item_short_description^^ ^^__item_total^^ ^^__item_remove_url^^ ^^__recipient_items_count^^"}'));
	pg_assert_same(true, pg_sm_items_whole('{"src":"__item_image"}'));
	pg_assert_same(true, pg_sm_items_whole('{"eo_visible_if":"item_stock_html"}'));
	pg_assert_same(true, pg_sm_items_whole('{"text":"^^__item_price_html^^"}'));
}

// What is left of a product is counted down line by line.
function test_shipping_items_short_of_stock()
{
	$line = function ($product, $quantity, $left, $message = 'Late', $counts = 1) {
		return array('product_id' => $product, 'quantity' => $quantity, 'inventory' => $counts, 'inventory_quantity' => $left, 'out_of_stock_message' => $message);
	};
	pg_assert_same(array(false, true, true), pg_sm_lines_short_of_stock(array($line(1, 2, 3), $line(1, 2, 3), $line(1, 1, 3))), 'the second line takes the rest');
	pg_assert_same(array(false, false, false), pg_sm_lines_short_of_stock(array($line(1, 9, 3, ''), $line(2, 9, 3, 'Late', 0), $line(3, 3, 3))));
	pg_assert_same(array(), pg_sm_lines_short_of_stock(array()));
}

// One read serves the section and the list, for this recipient's own lines.
function test_shipping_items_read_once()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/widgets_shipping_method.php');
	pg_assert_same(1, substr_count($source, 'FROM order_items'), 'one query');
	pg_assert_contains("AND (order_items.ship_to_id = '\" . (int)\$ship_to_id . \"')", $source, 'a gift recipient sees the items sent to them alone');
	pg_assert_contains("pg_sw_list_publish('shipping', pg_sm_list_rows(\$items));", $source, 'the widget files the rows');
}

// The editor builds the part the server does, opens the section with it and
// draws the unopened section in the site's markup.
function test_shipping_items_designer_twins()
{
	$drawn = sm_items_test_run('[_sdShippingMethodPart("recipient_items"), _sdShippingMethodPart("other"),'
		. ' [_sdShippingMethodOpens("shipping_method", "recipient_items"), _sdShippingMethodOpens("shipping_method", ""), _sdShippingMethodOpens("order_preview", "recipient_items")],'
		. ' _sdShippingMethodSectionToTree(createNode("semantic", { tag: "div", cssClass: "mb-4", customName: "Items", _bindings: { section: "recipient_items" } })),'
		. ' _sdShippingMethodSectionToTree(createNode("semantic", { tag: "div", cssClass: "mb-4", _bindings: { section: "recipient_items", eo_visible_if: "has_recipient" } })).props,'
		. ' _sdShippingMethodSectionToTree(createNode("semantic", { tag: "div" })),'
		. ' _sdShippingMethodItemsHtml([{ __item_short_description: "Linen <shirt>", __item_qty: "2", __item_total: "$9.00", __item_restriction: "" },'
		. ' { __item_short_description: "Battery", __item_qty: "1", __item_total: "$4.00", __item_restriction: "It cannot be sent <there>." }])]');
	if ($drawn === null) {
		return;
	}
	$part = json_decode(json_encode(pg_sm_part('recipient_items')), true);
	pg_assert_same($part, $drawn[0], 'the part is the server\'s');
	pg_assert_same(array(), $drawn[1]);
	pg_assert_same(array(true, false, false), $drawn[2], 'what opens, and where');
	pg_assert_same(array('tag' => 'div', 'cssClass' => 'mb-4', 'customName' => 'Items'), $drawn[3]['props'], 'the box stays, the section goes');
	pg_assert_same($part, $drawn[3]['children']);
	pg_assert_same(array('eo_visible_if' => 'has_recipient'), $drawn[4]['_bindings'], 'the box keeps its other bindings');
	pg_assert_same(null, $drawn[5], 'a box without the section does not open');
	$site = pg_sm_items_html(array(
		array('name' => 'Linen <shirt>', 'quantity' => 2, 'total' => '$9.00', 'restriction' => '', 'remove_url' => ''),
		array('name' => 'Battery', 'quantity' => 1, 'total' => '$4.00', 'restriction' => 'It cannot be sent <there>.', 'remove_url' => '#'),
	));
	pg_assert_same($site, $drawn[6], 'the unopened section on the canvas');
}

// A widget placed from the palette starts with the elements, not the section.
function test_shipping_items_new_widget_is_open()
{
	$source = sm_items_test_source();
	$from = strpos($source, "case 'shipping_method': {", (int) strpos($source, 'function _buildStarterTree('));
	pg_assert_true($from !== false, 'the starter layout');
	$case = substr($source, $from, strpos($source, "case 'shipping_address_and_arrival': {", $from) - $from);
	pg_assert_contains("_sdShippingMethodPart('recipient_items')", $case);
	pg_assert_same(false, strpos($case, "section: 'recipient_items'"), 'no closed section in it');
}

// A converted page names the line no method can take, as the classic one does.
function test_shipping_method_names_the_line_without_a_method()
{
	$items = sm_items_test_shown(array(sm_items_test_line(1, 'Linen shirt', 1, 4990), sm_items_test_line(2, 'Mug', 1, 100)));
	pg_assert_same('told', pg_sm_unserved_text(array('code' => 'line_without_method', 'message' => 'told'), $items), 'the lookup found the line');
	pg_assert_contains('Linen shirt', pg_sm_unserved_text(array('code' => 'no_method_enabled', 'message' => 'x'), $items), 'the first line when no method is enabled');
	pg_assert_same('', pg_sm_unserved_text(array('status' => 'error', 'message' => 'refused'), $items), 'a refused product carries its own words');
	pg_assert_same('', pg_sm_unserved_text(array('status' => 'success'), $items));
	pg_assert_same(1, substr_count((string) file_get_contents(PG_FUNCTIONS_DIR . '/shipping.php'), "'code' => 'no_method_enabled'"));
}
