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

/* Reward points ----------------------------------------------------------- */

function test_points_to_convert_are_read_with_the_sites_separators()
{
	$german = array('decimal' => ',', 'thousands' => '.');
	$english = array('decimal' => '.', 'thousands' => ',');

	pg_assert_same('1250', pg_credit_points_posted(' 1.250 ', $german));
	pg_assert_same('1250', pg_credit_points_posted('1,250', $english));
	pg_assert_same('4294967295', pg_credit_points_posted('4294967295', $english), 'the largest balance the column holds');
	pg_assert_same('0', pg_credit_points_posted('0', $english));

	foreach (array('1,5', '1.5', '1,250', '-3', 'abc', '') as $typed) {
		pg_assert_same('', pg_credit_points_posted($typed, $german), $typed);
		pg_assert_same('points', pg_credit_points_check(pg_credit_points_posted($typed, $german), 5000, 100, 0), $typed . ' is refused');
	}
}

// A refused figure stands in its box again, marked; a page that is only
// opened offers all the points.
function test_refused_points_are_kept_in_their_box()
{
	$convert = array('shown' => true, 'url' => '/x.php', 'token_field' => '', 'send_to' => '/', 'points' => 5000, 'minimum' => 100, 'value_info' => '$50.00') + pg_credit_account_points_box(5000, null);
	$html = pg_credit_account_convert_html($convert);
	pg_assert_contains('<input type="text" inputmode="numeric" autocomplete="off" id="pg_sw_reward_points_convert" name="points" class="form-control" value="5000" required>', $html);

	$refused = new pg_liveform_snapshot(array('points' => array('value' => '1,5"', 'error' => true, 'error_message' => 'x')));
	$html = pg_credit_account_convert_html(pg_credit_account_points_box(5000, $refused) + $convert);
	pg_assert_contains('class="form-control is-invalid" value="1,5&quot;" required aria-invalid="true">', $html);

	pg_assert_same(pg_credit_account_points_box(5000, null), pg_credit_account_points_box(5000, new pg_liveform_snapshot(array())), 'no refusal');

	foreach (array('my_account.php', 'my_account_system.php') as $file) {
		pg_assert_same(1, preg_match('/<input type="text" inputmode="numeric" autocomplete="off" [^\n]*name="points"[^\n]*\[\'box_value\'\][^\n]*aria-invalid/', whole_number_boxes_source('includes/templates/' . $file)), $file);
	}
	pg_assert_contains('pg_credit_points_posted(', whole_number_boxes_source('convert_reward_points.php'));
	pg_assert_contains("mark_error('points'", whole_number_boxes_source('convert_reward_points.php'), 'the box is named');
}

/* Quantity of a return request -------------------------------------------- */

function whole_number_boxes_deliveries()
{
	return array(array('ship_to_id' => 7, 'label' => 'Home', 'deadline' => '', 'lines' => array(
		array('id' => 11, 'name' => 'Shirt', 'quantity' => 2000, 'returnable' => 2000),
		array('id' => 12, 'name' => 'Mug', 'quantity' => 2, 'returnable' => 2),
	)));
}

// The storefront's form is read with the site's separators; the API's own
// figures reach pg_return_check_lines() as they are, where "1.250" is none.
function test_return_quantities_are_read_with_the_sites_separators()
{
	$german = array('decimal' => ',', 'thousands' => '.');
	pg_assert_same(array(11 => 1250, 12 => '1,5', 13 => '', 14 => 'abc'), pg_return_posted_quantities(array('11' => '1.250', '12' => '1,5', '13' => ' ', '14' => 'abc'), $german));
	pg_assert_same('x', pg_return_posted_quantities('x', $german), 'no list is left for the check to refuse');

	$lines = array(11 => array('name' => 'Shirt', 'returnable' => 2000), 12 => array('name' => 'Mug', 'returnable' => 2));
	pg_assert_same(array(11 => 1250), pg_return_check_lines(pg_return_posted_quantities(array('11' => '1.250'), $german), $lines)['lines']);

	foreach (array('1,5', '1.5', '1.250', 1.5) as $value) {
		$checked = pg_return_check_lines(array(11 => 1, 12 => $value), $lines);
		pg_assert_false($checked['ok'], (string) $value);
		pg_assert_same(lang(array('string' => '{var:1}: enter the number of items to return as a whole number.', 'vars' => array('Mug'))), $checked['error'], 'the line is named');
	}

	pg_assert_contains('pg_return_posted_quantities(', whole_number_boxes_source('order_return.php'));
	pg_assert_false(strpos(whole_number_boxes_source('includes/api/resources/orders.php'), 'pg_return_posted_quantities(') !== false, 'the API writes numbers its own way');
}

function test_refused_return_quantity_is_kept_in_its_box()
{
	$sent = pg_return_form_sent(array('order_id' => 5, 'ship_to_id' => 7, 'qty' => array(11 => '1,5"', 12 => '3'), 'reason' => 'other', 'note' => ''), 5);
	pg_assert_same(array(11 => '1,5"', 12 => '3'), $sent['qty']);

	$form = array('action' => '/x.php', 'send_to' => '/o', 'token' => '', 'order_id' => 5);
	$html = pg_return_form_html(whole_number_boxes_deliveries(), $form + array('sent' => $sent));
	pg_assert_same(2, preg_match_all('/<input type="text" inputmode="numeric" autocomplete="off" class="form-control form-control-sm text-end is-invalid"/', $html), 'both are marked: one unreadable, one over what is left');
	pg_assert_contains('value="1,5&quot;" aria-invalid="true" aria-label=', $html);
	$html = pg_return_classic_view_html(array('enabled' => true, 'can_request' => true, 'deliveries' => whole_number_boxes_deliveries()), $form + array('sent' => $sent));
	pg_assert_contains('value="1,5&quot;" aria-invalid="true" style="border: red 1px solid"', $html, 'the classic page draws the mark itself');
	$html = pg_return_form_html(whole_number_boxes_deliveries(), $form + array('sent' => $sent));

	$html = pg_return_form_html(whole_number_boxes_deliveries(), $form);
	pg_assert_false(strpos($html, 'is-invalid') !== false, 'nothing refused');
	pg_assert_false(strpos($html, 'type="number"') !== false);

	$rows = pg_sw_list_order_return_form_rows(whole_number_boxes_deliveries(), $sent);
	pg_assert_same(array('1,5"', '3'), array_column($rows['order.return_delivery_lines'][7], '__return_item_qty'));
	pg_assert_same(array('is-invalid', 'is-invalid'), array_column($rows['order.return_delivery_lines'][7], '__return_item_qty_invalid'));
	$rows = pg_sw_list_order_return_form_rows(whole_number_boxes_deliveries());
	pg_assert_same(array('', ''), array_column($rows['order.return_delivery_lines'][7], '__return_item_qty_invalid'));
	$sources = pg_sw_list_sources();
	pg_assert_same(array_column($sources['order.return_delivery_lines']['tokens'], 0), array_keys($rows['order.return_delivery_lines'][7][0]), 'the source tokens');
}

// A design saved with a number box posts a text box too.
function test_designed_return_quantity_is_a_text_box()
{
	$tree = array('type' => 'root', 'props' => array(), 'children' => pg_sw_part_order_return_form());
	pg_sw_order_return_form_wire($tree, array('action' => '/x.php', 'token' => '', 'order_id' => 9, 'send_to' => '/o'));
	$json = json_encode($tree);
	pg_assert_contains('{"name":"type","value":"text"},{"name":"name","value":"qty[^^__return_item_id^^]"}', $json);
	pg_assert_false(strpos($json, '"value":"number"') !== false);
	pg_assert_contains('form-control form-control-sm text-end ^^__return_item_qty_invalid^^', $json);
}
