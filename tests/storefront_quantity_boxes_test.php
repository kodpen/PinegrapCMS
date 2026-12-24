<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The quantity boxes a buyer types into: text boxes, since a number box drops
 * the comma of "1,5" in a browser whose language writes a point and 15 were
 * sold; and what the server holds in place of the browser's min and max.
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

function storefront_quantity_boxes_source($file)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
}

// The files that draw a page a buyer orders on.
function storefront_quantity_boxes_files()
{
	$files = array('get_shopping_cart.php', 'get_express_order.php', 'get_order_form.php', 'get_catalog_detail.php',
		'includes/templates/shopping_cart.php', 'includes/templates/express_order.php', 'includes/templates/order_form.php', 'includes/templates/catalog_detail.php',
		'includes/fn/widgets_catalog.php', 'includes/fn/widgets_express_order.php', 'includes/fn/widgets_cart.php', 'includes/fn/widgets_order_form.php', 'includes/fn/cart_held.php');

	foreach (glob(PG_FUNCTIONS_DIR . '/data/backups/*/layouts/*.php') as $path) {
		$files[] = substr($path, strlen(PG_FUNCTIONS_DIR) + 1);
	}

	return $files;
}

function test_no_quantity_box_of_a_buyers_page_is_a_number_box()
{
	$name = '(?:quantity|quantities|quick_add_quantity|product_)(?=["\'\[<\' ])';
	$boxes = 0;

	foreach (storefront_quantity_boxes_files() as $file) {
		$source = storefront_quantity_boxes_source($file);

		// Markup, and an attribute list given to output_field().
		preg_match_all('/<input\b[^\n]*?\bname="' . $name . '[^\n]*|array\((?=[^\n]*\'name\'=>\'' . $name . ')[^\n]*/', $source, $found);

		foreach ($found[0] as $box) {
			if (preg_match('/type(?:="|\'=>\')(?:hidden|checkbox|radio)/', $box)) {
				continue;
			}

			$boxes++;
			pg_assert_same(0, preg_match('/type(?:="|\'=>\')number/', $box), $file . ' keeps the comma: ' . trim(substr($box, 0, 120)));
			pg_assert_same(1, preg_match('/inputmode(?:="|\'=>\')numeric/', $box), $file . ' opens the digit keyboard: ' . trim(substr($box, 0, 120)));
		}
	}

	pg_assert_true($boxes >= 50, $boxes . ' boxes were found');
}

function test_starting_designs_bring_text_quantity_boxes()
{
	$source = storefront_quantity_boxes_source('assets/js/style_designer.src.js');
	$at = strpos($source, "{ name: 'name',  value: 'quantity[^^__item_id^^]' }");
	pg_assert_true($at !== false, 'the express order row is found');
	pg_assert_contains("{ name: 'type',  value: 'text' }", substr($source, $at - 400, 400));
	pg_assert_false(strpos($source, "{ name: 'type', value: 'number' }, { name: 'name', value: 'product' }") !== false, 'the order form row');

	$tree = json_encode(_eo_default_designer_tree());
	$at = strpos($tree, 'quantity[^^__item_id^^]');
	pg_assert_true($at !== false, 'the ready-made express order row is found');
	pg_assert_contains('"value":"text"', substr($tree, $at - 260, 260));
}

// A designed product page saved with a number box draws a text box.
function test_designed_product_page_quantity_box_is_a_text_box()
{
	$node = array('type' => 'semantic', 'children' => array(), 'props' => array('tag' => 'input', '_bindings' => array('value' => 'quantity'),
		'_attrs' => array(array('name' => 'type', 'value' => 'number'), array('name' => 'step', 'value' => '1'), array('name' => 'inputmode', 'value' => 'decimal'), array('name' => 'class', 'value' => 'mine'))));
	_apply_catalog_item_view_bindings($node, array('min_quantity' => 2, 'default_quantity' => 3, 'max_quantity' => 8));

	$names = array_column($node['props']['_attrs'], 'name');
	pg_assert_same(count($names), count(array_unique($names)), 'no attribute twice');
	$attrs = array_column($node['props']['_attrs'], 'value', 'name');
	ksort($attrs);
	pg_assert_same(array('autocomplete' => 'off', 'class' => 'mine', 'inputmode' => 'numeric', 'max' => '8', 'min' => '2', 'name' => 'quantity', 'type' => 'text', 'value' => '3'), $attrs);
}

// Boxes a saved design holds as they are are changed on the finished output.
function test_saved_number_boxes_are_drawn_as_text()
{
	$re = '/^quantity\[\d+\]$/';
	pg_assert_same('<p>ğ</p><input type="text" inputmode="numeric" autocomplete="off" min="0" name="quantity[7]" value="2">',
		pg_sw_quantity_boxes_as_text('<p>ğ</p><input type="number" min="0" step="1" name="quantity[7]" value="2">', $re));
	pg_assert_same('<input type="text" inputmode="numeric" autocomplete="off" name="quantity[7]" data-type="number">',
		pg_sw_quantity_boxes_as_text("<input name=\"quantity[7]\" type='number' data-type=\"number\">", $re), 'single quotes, another attribute');

	foreach (array('', '<input type="number" name="points">', '<input type="text" name="quantity[7]">', '<input type="hidden" name="quantity[7]" value="number">',
		'<script>var a = \'<input type="number" name="quantity[7]">\';</script>', '<!-- <input type="number" name="quantity[7]"> -->') as $kept) {
		pg_assert_same($kept, pg_sw_quantity_boxes_as_text($kept, $re), $kept);
	}

	$designer = storefront_quantity_boxes_source('includes/fn/designer.php');
	pg_assert_same(2, substr_count($designer, 'pg_sw_quantity_boxes_as_text('), 'the product page and the express order');
	pg_assert_same(2, substr_count(storefront_quantity_boxes_source('includes/fn/widgets_order_form.php'), 'pg_sw_quantity_boxes_as_text('), 'the order form\'s rows and its single box');
}

// The least and the most a designed product page is set to, which the number
// box held in the browser.
function test_designed_product_page_limits_are_held_on_the_server()
{
	$cfg = array('quantity_min' => 2, 'quantity_max' => 5);
	pg_assert_same('', pg_civ_quantity_refusal('2', $cfg));
	pg_assert_same('', pg_civ_quantity_refusal(5, $cfg));
	pg_assert_contains('2', pg_civ_quantity_refusal(1, $cfg));
	pg_assert_contains('5', pg_civ_quantity_refusal(6, $cfg));
	pg_assert_same('', pg_civ_quantity_refusal(999999999, array()), 'none set');
	pg_assert_same('', pg_civ_quantity_refusal(4, array('quantity_min' => 4, 'quantity_max' => 2)), 'a most under the least is the least, as the page draws it');

	pg_assert_contains('name="pg_widget_id"', storefront_quantity_boxes_source('includes/fn/widgets_catalog.php'), 'the form names its widget');
	$post = storefront_quantity_boxes_source('catalog_detail.php');
	pg_assert_true(strpos($post, 'pg_civ_quantity_refusal(') !== false && strpos($post, 'pg_civ_quantity_refusal(') < strpos($post, "\nadd_order_item("), 'asked before the line is written');
}

// What is no quantity never reaches add_order_item(): "1,5" fell back to a
// donation's default quantity, a tenth digit passed the product page's check.
function test_unreadable_quantity_is_refused_before_anything_is_added()
{
	foreach (array('1,5', '1.5', '9999999999', '-1') as $typed) {
		pg_assert_same(null, pg_cart_posted_quantity($typed, array('decimal' => '.', 'thousands' => ',')), $typed);
	}

	foreach (array('catalog_detail.php', 'order_form.php') as $file) {
		$source = storefront_quantity_boxes_source($file);
		$read = strpos($source, "pg_cart_posted_quantity(\$liveform->get_field_value('quantity'))");
		$refused = strpos($source, "} elseif (trim((string) \$liveform->get_field_value('quantity')) !== '') {", (int) $read);
		pg_assert_true($read !== false && $refused !== false, $file . ' refuses what is typed and not read');
		pg_assert_true($refused < strpos($source, "selection_type", $read), $file . ': for a donation too');
	}

	pg_assert_contains('if ($posted_quantity > 0) {', storefront_quantity_boxes_source('order_form.php'), 'the list takes what was read');
}

// The error icon hid the number in the narrow box of the designed express order.
function test_refused_express_order_box_keeps_room_for_its_number()
{
	$form = new pg_liveform_snapshot(array('quantity[7]' => array('error' => true, 'error_message' => 'x')));
	$html = _eo_refused_qty_box('<input class="form-control" name="quantity[7]" value="250" style="min-width:4em">', 'quantity[7]', $form);
	pg_assert_same('<input class="form-control is-invalid" name="quantity[7]" value="250" style="min-width:4em;background-image:none;padding-right:.5rem" aria-invalid="true">', $html);
	pg_assert_contains('<input style="background-image:none;padding-right:.5rem"', _eo_refused_qty_box('<input class="a" name="quantity[7]" value="250">', 'quantity[7]', $form), 'a box without a style');
	pg_assert_same('<input name="quantity[8]">', _eo_refused_qty_box('<input name="quantity[8]">', 'quantity[8]', $form), 'the other rows are left');
}
