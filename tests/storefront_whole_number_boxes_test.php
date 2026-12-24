<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The whole-number boxes a buyer types into beside the quantities: the number
 * of payments of a recurring product, the reward points to convert and the
 * quantity of a return request. "1,5" is refused with what was typed kept,
 * and a figure grouped the site's way is read as one number.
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

function whole_number_boxes_source($file)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
}

/* Number of Payments ------------------------------------------------------ */

function test_number_of_payments_is_read_with_the_sites_separators()
{
	$error = lang('Number of Payments must be a whole number.');
	$german = array('decimal' => ',', 'thousands' => '.');
	$english = array('decimal' => '.', 'thousands' => ',');

	pg_assert_same(array(1250, ''), pg_of_payments_check('1.250', false, '', $german));
	pg_assert_same(array(1250, ''), pg_of_payments_check('1,250', false, '', $english));

	foreach (array('1,5', '1.5', '1,250') as $typed) {
		pg_assert_same(array(0, $error), pg_of_payments_check($typed, false, '', $german), $typed);
	}

	pg_assert_same(array(1000, lang('Number of Payments requires a value from 2-999.')), pg_of_payments_check('1,000', true, 'ClearCommerce', $english), 'the gateway\'s range is held on what was read');
}

// The classic pages and the designed cart ask the one reader, and a refused
// number never reaches the line.
function test_every_cart_page_reads_the_number_of_payments_with_the_one_reader()
{
	foreach (array('shopping_cart.php', 'express_order.php', 'cart_action.php', 'order_form.php') as $file) {
		$source = whole_number_boxes_source($file);
		pg_assert_contains('pg_of_payments_check(', $source, $file);
		pg_assert_same(0, preg_match('/\$recurring_number_of_payments = \$liveform->get_field_value\(/', $source), $file . ' stores what was read');
	}

	foreach (array('shopping_cart.php', 'express_order.php') as $file) {
		pg_assert_contains("(\$payments_check[1] === '') ? \$payments_check[0] : \$order_item['recurring_number_of_payments']", whole_number_boxes_source($file), $file . ' keeps the line\'s own number on a refusal');
	}

	// On PHP 7 "0,5" == 0 emptied the box that was refused.
	foreach (array('get_shopping_cart.php', 'get_express_order.php', 'get_order_form.php') as $file) {
		pg_assert_same(0, preg_match("/'recurring_number_of_payments_' \. [^)]*\) == 0/", whole_number_boxes_source($file)), $file . ' keeps what was typed');
	}
}

function test_no_number_of_payments_box_is_a_number_box()
{
	$files = array('includes/templates/shopping_cart.php', 'includes/templates/express_order.php', 'includes/templates/order_form.php',
		'get_shopping_cart.php', 'get_express_order.php', 'get_order_form.php', 'includes/fn/widgets_order_form.php');
	foreach (glob(PG_FUNCTIONS_DIR . '/data/backups/*/layouts/*.php') as $path) {
		$files[] = substr($path, strlen(PG_FUNCTIONS_DIR) + 1);
	}

	$boxes = 0;
	foreach ($files as $file) {
		preg_match_all('/<input\b[^\n]*?\bname="recurring_number_of_payments_[^\n]*|array\((?=[^\n]*\'name\'=>\'recurring_number_of_payments_)[^\n]*/', whole_number_boxes_source($file), $found);
		foreach ($found[0] as $box) {
			$boxes++;
			pg_assert_same(1, preg_match('/type(?:="|\'=>\')text/', $box), $file . ' keeps the comma: ' . trim(substr($box, 0, 120)));
			pg_assert_same(1, preg_match('/inputmode(?:="|\'=>\')numeric/', $box), $file . ' opens the digit keyboard');
		}
	}
	pg_assert_true($boxes >= 27, $boxes . ' boxes were found');
}

// The designed cart's control, the one a design saved before keeps too.
function test_designed_schedule_draws_a_text_box_for_the_payments()
{
	$node = array('type' => 'semantic', 'children' => array(), 'props' => array('tag' => 'input', 'cssClass' => 'form-control',
		'_attrs' => array(array('name' => 'type', 'value' => 'number'), array('name' => 'step', 'value' => '1'), array('name' => 'inputmode', 'value' => 'decimal')),
		'_bindings' => array('value' => 'schedule_payments')));
	pg_sw_cart_schedule_control($node, 'cart_form_1', pg_cart_schedule_rules(true, 'First Data Global Gateway'));
	$attrs = array_column($node['props']['_attrs'], 'value', 'name');
	pg_assert_same(count($attrs), count($node['props']['_attrs']), 'no attribute twice');
	pg_assert_same('text', $attrs['type']);
	pg_assert_same('numeric', $attrs['inputmode']);
	pg_assert_false(isset($attrs['step']), 'no step on a text box');

	$html = _pg_render_cart_item_recurring_schedule(array('item_id' => 7, 'recurring_payment_period' => 'Monthly', 'recurring_number_of_payments' => 12, 'recurring_start_date' => '2030-01-02'), null, '');
	pg_assert_same(1, preg_match('/<input type="text" inputmode="numeric" autocomplete="off"[^>]*name="recurring_number_of_payments_7"[^>]*value="12"/', $html), 'the block of a layout without the part');
}
