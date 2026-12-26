<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests the places that print a product's maximum for one customer
 * (includes/fn/customer_quantity_screens.php): the product page and its
 * attribute script, the cart, the checkout, the order review, the widgets and
 * what the converter makes of the classic layouts, and staff's own screens.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/legacy_to_designer_run.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_order_preview.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/customer_quantity_screens.php');

function customer_quantity_screens_test_source($file)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
}

function test_customer_quantity_screens_note()
{
	pg_assert_same('', pg_customer_quantity_note_html(''));
	pg_assert_same('<div class="customer_quantity_label"></div>', pg_customer_quantity_note_html('', true), 'the place the attribute script fills');
	pg_assert_same('<div class="customer_quantity_label">At most 3 &lt;mugs&gt;</div>', pg_customer_quantity_note_html('At most 3 <mugs>'));
}

function test_customer_quantity_screens_rows()
{
	$rows = pg_customer_quantity_label_rows(array('a' => array('id' => '7'), 'b' => array('id' => '8')), array(7 => 'Note'));

	pg_assert_same('Note', $rows['a']['customer_quantity_label']);
	pg_assert_same('', $rows['b']['customer_quantity_label'], 'a product with today\'s rule says nothing');
	pg_assert_same(array(), pg_customer_quantity_label_rows(array(), array(7 => 'Note')));
}

function test_customer_quantity_screens_figure_follows_the_answer()
{
	$source = customer_quantity_screens_test_source('includes/fn/customer_quantity_screens.php');

	pg_assert_same(2, substr_count($source, 'pg_customer_quantity_may_tell()'), 'the product page and the lines ask whether the figure may be told');
	pg_assert_false(strpos($source, "['left']") !== false, 'no screen reads the figure beside the sentence');
}

function test_customer_quantity_screens_classic_pages()
{
	foreach (array('shopping_cart', 'express_order', 'order_preview') as $type) {
		$template = customer_quantity_screens_test_source('includes/templates/' . $type . '.php');
		pg_assert_same(2, substr_count($template, "<div class=\"customer_quantity_label\"><?=h(\$item['customer_quantity_label'])?></div>"), $type);

		$page = customer_quantity_screens_test_source('get_' . $type . '.php');
		pg_assert_contains("\$item['customer_quantity_label'] = \$customer_quantity_labels[(int) \$item['id']] ?? '';", $page, $type);
		pg_assert_contains("pg_customer_quantity_note_html(\$customer_quantity_labels[(int) \$order_item['id']] ?? '')", $page, $type . ' without a layout');
	}

	pg_assert_contains('<div class="customer_quantity_label"><?=h($customer_quantity_label)?></div>', customer_quantity_screens_test_source('includes/templates/catalog_detail.php'));
	pg_assert_same(2, substr_count(customer_quantity_screens_test_source('get_catalog_detail.php'), "\$product_for_js['customer_quantity_label']"), 'both lists the attribute script reads');

	foreach (array('frontend.src.js', 'frontend.min.js') as $file) {
		pg_assert_contains('.software_catalog_detail .customer_quantity_label:first', customer_quantity_screens_test_source($file), $file);
	}
}

// The sample site's own layouts of the same pages.
function test_customer_quantity_screens_sample_site()
{
	foreach (array(101 => 2, 1077 => 2, 248 => 2, 256 => 2, 476 => 2, 497 => 2, 986 => 1, 998 => 1, 1002 => 1) as $id => $times) {
		$layout = customer_quantity_screens_test_source('data/backups/english_default/layouts/' . $id . '.php');
		pg_assert_same($times, substr_count($layout, 'class="customer_quantity_label"'), (string) $id);
	}
}

function test_customer_quantity_screens_converted()
{
	foreach (array('catalog detail' => array('catalog_detail', '__customer_quantity_label'), 'shopping cart' => array('shopping_cart', '__item_customer_quantity_label'), 'express order' => array('express_order', '__item_customer_quantity_label')) as $type => $case) {
		$template = pg_layout_strip_template_header(customer_quantity_screens_test_source('includes/templates/' . $case[0] . '.php'));
		$result = pg_layout_convert($type, $template, array('state' => pg_layout_convert_state($type, array())));
		pg_assert_contains('"' . $case[1] . '"', (string) json_encode($result['tree']), $type);
	}
}

function test_customer_quantity_screens_widgets()
{
	pg_assert_same('At most 3 &lt;mugs&gt;', pg_eo_item_layout_values(array('customer_quantity_label' => 'At most 3 <mugs>'))['^^__item_customer_quantity_label^^']);
	pg_assert_same('', pg_eo_item_layout_values(array())['^^__item_customer_quantity_label^^']);

	$cart = customer_quantity_screens_test_source('includes/fn/widgets_cart.php');
	pg_assert_contains("\$row_values['__item_customer_quantity_label'] = h(", $cart);
	pg_assert_same(2, substr_count($cart, 'pg_customer_quantity_line_labels($order_id)'), 'the cart and the express order');

	$catalog = customer_quantity_screens_test_source('includes/fn/widgets_catalog.php');
	pg_assert_contains("'customer_quantity_label' => (string) (\$_civ_customer_quantity[\$_pid] ?? '')", $catalog, 'a chosen variant brings its own');

	$starters = customer_quantity_screens_test_source('includes/fn/widgets_starters.php');
	pg_assert_contains("'__customer_quantity_label')", $starters);
	pg_assert_contains("'__item_customer_quantity_label', true)", $starters);
}

function test_customer_quantity_screens_order_review()
{
	$item = array('id' => 1, 'name' => 'SKU', 'short_description' => 'Mug', 'quantity' => 1, 'amount_info' => '$4.00');
	$html = function ($item) {
		return pg_op_recipients_html(pg_op_recipient_rows(array('product_description_type' => 'short_description', 'recipients' => array(array('id' => 0, 'items' => array($item))))));
	};

	pg_assert_contains('<div class="small">At most 3 &lt;mugs&gt;</div>', $html($item + array('customer_quantity_label' => 'At most 3 <mugs>')));
	pg_assert_same($html($item), $html($item + array('customer_quantity_label' => '')), 'a line without the limit is drawn as before');
}

function test_customer_quantity_screens_staff()
{
	$sale = customer_quantity_screens_test_source('includes/fn/order_completion.php');
	pg_assert_contains('pg_customer_quantity_paid_notify(', $sale, 'a paid order that goes past it is taken and told');
	pg_assert_contains('pg_customer_quantity_counts((int) $row[\'product_id\'])', customer_quantity_screens_test_source('view_subscriptions.php'));
	pg_assert_same(false, pg_customer_quantity_counts(0));
	pg_assert_same(false, pg_customer_quantity_passed_log(5, '100', ''), 'an order inside the maximum writes nothing');
}
