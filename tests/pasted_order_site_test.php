<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of the Order Form widget's box for a pasted list
 * (includes/fn/pasted_order_site.php): what the visitor may not order, what
 * stays in the box, what the box prints and that it is off by default.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/pasted_order_site.php');

function _pasted_site_product(array $more = array())
{
	return $more + array('id' => '4', 'name' => 'AB-1200', 'short_description' => 'Seal <b>', 'selection_type' => 'quantity', 'shippable' => '0', 'gift_card' => '0',
		'form' => '0', 'form_quantity_type' => '', 'maximum_quantity' => '0', 'inventory' => '0', 'inventory_quantity' => '0', 'backorder' => '0');
}

function _pasted_site_state(array $more = array())
{
	return $more + array('problem' => '', 'products' => array(4 => _pasted_site_product()), 'items' => array(4 => 3), 'typed' => array(4 => array("AB-1200\t2", 'ab1200 1')), 'left' => array(), 'heading' => '', 'key' => 'k1');
}

function test_pasted_site_refusals_are_those_of_a_product_added_by_hand()
{
	pg_assert_same('', pg_pasted_site_refusal(_pasted_site_product(), 5000));
	pg_assert_same('', pg_pasted_site_refusal(_pasted_site_product(array('selection_type' => 'checkbox')), 3), 'as on its own page');
	pg_assert_contains(lang('This is a donation: its amount is given on its own page.'), pg_pasted_site_refusal(_pasted_site_product(array('selection_type' => 'donation')), 1));

	$stocked = array('inventory' => '1', 'inventory_quantity' => '4');
	pg_assert_same('', pg_pasted_site_refusal(_pasted_site_product($stocked), 4));
	pg_assert_contains('4', pg_pasted_site_refusal(_pasted_site_product($stocked), 5));
	pg_assert_same('', pg_pasted_site_refusal(_pasted_site_product($stocked + array('backorder' => '1')), 5), 'a back order');
	pg_assert_contains('Seal <b>', pg_pasted_site_refusal(_pasted_site_product(array('inventory_quantity' => '0') + $stocked), 1), 'plain text, escaped where it is printed');
	pg_assert_same(pg_gift_card_line_quantity_error(), pg_pasted_site_refusal(_pasted_site_product(array('gift_card' => '1')), 5000));
	pg_assert_true(pg_pasted_site_refusal(_pasted_site_product(array('form' => '1', 'form_quantity_type' => 'One Form per Quantity')), 5000) !== '', 'more pieces than forms');
}

function test_pasted_site_wrong_lines_stay_as_typed()
{
	$state = _pasted_site_state(array('left' => array(array('text' => "XX\t1", 'product' => 0, 'reason' => 'r'), array('text' => 'YY 2', 'product' => 0, 'reason' => 'r'))));
	pg_assert_same("XX\t1\nYY 2", pg_pasted_list_rest($state, array()));
	pg_assert_same("XX\t1\nYY 2\nAB-1200\t2\nab1200 1", pg_pasted_list_rest($state, array(4 => 'refused by the cart')));
}

// What add_order_item() refuses is told beside its line, not above the box.
function test_pasted_site_the_carts_refusal_stands_beside_the_line()
{
	$read = pg_test_function_source('pg_pasted_site_read');
	pg_assert_contains("\$by_cart[\$id] ?? pg_pasted_site_refusal(", $read);
	pg_assert_contains("pg_event_ticket_only(array_keys(\$read['items']))", $read, 'an event\'s tickets, asked once for the list');
	pg_assert_contains("pg_line_quantity_refusal_html(\$line['reason'])", pg_test_function_source('pg_pasted_site_box_html'), 'with the link to the event');
	pg_assert_contains('pg_line_quantity_refusal_take()', pg_test_function_source('pg_pasted_site_add'));
	pg_assert_contains("\$kept['refused'] = \$by_cart + \$done['refused'];", pg_test_function_source('pg_pasted_site_post'));
	pg_assert_contains("\$kept['refused'] ?? array()", pg_test_function_source('pg_pasted_site_box'));
}

function test_pasted_site_box()
{
	$extra = array('ship_to' => '', 'add_name' => '', 'options' => array(), 'cart' => '');
	$html = pg_pasted_site_box_html(9, 7, '', null, '', '', $extra);
	pg_assert_contains('name="submit_list_read"', $html);
	pg_assert_same(false, strpos($html, 'submit_list_add'), 'nothing to add before the list is read');
	pg_assert_contains('method="post"', $html);
	pg_assert_contains('name="pg_widget_id" value="7"', $html);
	pg_assert_contains('<label class="form-label" for="pg-order-list-7-text">', $html);
	pg_assert_contains('aria-describedby="pg-order-list-7-help"', $html);

	$left = array(array('text' => '<i>x</i>', 'product' => 0, 'reason' => 'a & b'));
	$html = pg_pasted_site_box_html(9, 7, '</textarea><script>', _pasted_site_state(array('left' => $left, 'heading' => '<u>')), 'e<', 'n<', $extra);
	pg_assert_contains('name="order_list_key" value="k1"', $html);
	pg_assert_contains('Seal &lt;b&gt;', $html);

	foreach (array('<script>', '<i>x', '<u>', 'e<<', 'Seal <b>') as $raw) {
		pg_assert_same(false, strpos($html, $raw), 'escaped: ' . $raw);
	}

	$html = pg_pasted_site_box_html(9, 7, 'x', _pasted_site_state(array('items' => array(), 'left' => $left)), '', '', $extra);
	pg_assert_same(false, strpos($html, 'submit_list_add'), 'nothing that can go in');

	$html = pg_pasted_site_box_html(9, 7, 'x', _pasted_site_state(), '', '', array('options' => array('Ayşe' => 'Ayşe'), 'ship_to' => 'Ayşe') + $extra);
	pg_assert_contains('<option value="Ayşe" selected>', $html);
}

// The box follows the widget, outside its container: without one of its own it
// ran from one edge of the window to the other.
function test_pasted_site_box_keeps_the_page_width()
{
	$html = pg_pasted_site_box_html(9, 7, '', null, '', '', array('ship_to' => '', 'add_name' => '', 'options' => array(), 'cart' => ''));
	pg_assert_contains('class="pg-order-list container mt-4"', $html);
}

// Off for every page that exists, read from a post alone, and asked again by
// the handler.
function test_pasted_site_is_off_unless_switched_on()
{
	$widget = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_order_form.php');
	pg_assert_contains("if (!empty(\$cfg['order_list'])) {", $widget);
	$handler = (string) file_get_contents(PG_FUNCTIONS_DIR . '/order_form.php');
	$at = strpos($handler, "if (isset(\$_POST['order_list'])) {");
	pg_assert_true($at > strpos($handler, 'pg_page_view_access($liveform->get_field_value(\'page_id\'), $folder_id)'), 'after the page\'s own access check');
	pg_assert_true($at > strpos($handler, 'validate_token_field();'), 'and the token');

	$post = pg_test_function_source('pg_pasted_site_post');
	pg_assert_contains("empty(\$cfg['order_list'])", $post);
	pg_assert_contains("pg_sw_widget_cfg(\$widget_id, 'order_form')", $post, 'also for a form inside another component');
	pg_assert_same(false, strpos($post, '$_GET') || strpos($post, '$_REQUEST'));
	pg_assert_true(strpos($post, 'pg_visitor_write_throttled(') < strpos($post, 'pg_pasted_site_read('), 'counted before it is read');
}

// The visitor's rules stand in the one query: a product he may not see is
// never fetched, or dropped before anything is said about it.
function test_pasted_site_unseen_products_are_unknown()
{
	$source = pg_test_function_source('pg_pasted_site_products');
	pg_assert_contains("products.enabled = '1'", $source);
	pg_assert_contains("product_groups.enabled = '1'", $source);
	pg_assert_contains('array_diff_key($rows, pg_catalog_closed_products(array_keys($rows)))', $source);
	pg_assert_same(1, substr_count($source, 'db_items('));
}

function test_pasted_site_readings_are_limited()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/visitor_write_limit.php');
	$limits = pg_visitor_write_limits();
	pg_assert_same(array('scope' => 'ord_list', 'limit' => 40, 'window' => 600), $limits['order_list']);
}
