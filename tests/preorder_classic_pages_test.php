<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the pre-order note on the classic shop pages: the notes of a
 * list's products and of an order's lines (includes/fn/preorder.php), the
 * pages that print them, the starter layouts and what the converter makes of
 * their note, and the widgets a converted page uses.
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

function preorder_classic_test_label($date)
{
	return (string) lang(array('string' => 'Pre-order, ships from {var:1}', 'vars' => array(pg_preorder_date_text($date))));
}

function preorder_classic_test_template($type)
{
	return pg_layout_strip_template_header((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/templates/' . $type . '.php'));
}

// Only a running pre-order has a note: a date to come and no stock in hand.
function test_preorder_classic_labels_of_a_list()
{
	$labels = pg_preorder_labels_of(array(
		array('id' => '1', 'preorder_ships' => '1', 'preorder' => '1', 'preorder_date' => '2027-03-01', 'inventory' => '1', 'inventory_quantity' => '0'),
		array('id' => '2', 'preorder_ships' => '1', 'preorder' => '1', 'preorder_date' => '2026-12-01', 'inventory' => '0', 'inventory_quantity' => '0'),
		array('id' => '3', 'preorder_ships' => '1', 'preorder' => '1', 'preorder_date' => '2027-03-01', 'inventory' => '1', 'inventory_quantity' => '4'),
		array('id' => '4', 'preorder' => '0', 'preorder_date' => null, 'inventory' => '1', 'inventory_quantity' => '0'),
		array('id' => '5', 'preorder_ships' => '1', 'preorder' => '0', 'preorder_date' => null, 'preorder_parts_date' => '2027-04-02', 'inventory' => '0', 'inventory_quantity' => '0'),
	), '2026-12-24');

	pg_assert_same(array(1 => preorder_classic_test_label('2027-03-01'), 5 => preorder_classic_test_label('2027-04-02')), $labels, 'the day passed, stock in hand and no pre-order say nothing; a bundle waits for its product');
	pg_assert_contains('products.id IN (3, 9)', pg_preorder_labels_sql(array('3', 9), true));
	pg_assert_contains('products.bundle = 1', pg_preorder_labels_sql(array(3), true));
	pg_assert_true(strpos(pg_preorder_labels_sql(array(3), false), 'bundle') === false, 'a site without bundles');
}

// A product group and a product can have the same id.
function test_preorder_classic_rows_labelled()
{
	$rows = pg_preorder_rows_labelled(array(
		'a' => array('type' => 'product group', 'id' => 7),
		'b' => array('type' => 'product', 'id' => 7),
		'c' => array('id' => 8),
	), 'id', array(7 => 'Note'));

	pg_assert_same(array('a' => '', 'b' => 'Note', 'c' => ''), array_map(function ($row) { return $row['preorder_label']; }, $rows));

	$lines = pg_preorder_rows_labelled(array(array('id' => 7, 'product_id' => 9), array('id' => 9, 'product_id' => 7)), 'product_id', array(7 => 'Note'));

	pg_assert_same(array('', 'Note'), array_column($lines, 'preorder_label'), 'an order line by its product, not by its own id');
}

function test_preorder_classic_note_markup()
{
	pg_assert_same('', pg_preorder_note_html(''), 'nothing for a product that ships now');
	pg_assert_same('<div class="preorder_label" style="font-weight: bold"></div>', pg_preorder_note_html('', true), 'the place the attribute script fills');
	pg_assert_contains('>A &lt;b&gt;</div>', pg_preorder_note_html('A <b>'));
	pg_assert_same('', pg_preorder_list_text(''));
	pg_assert_same(' - Note', pg_preorder_list_text('Note'));
}

// Both ways a classic page is drawn: by its own code and by a layout file.
function test_preorder_classic_pages_ask_for_the_note()
{
	$expected = array(
		// file => array(notes drawn by the page's own code, labels handed to its layout)
		'get_catalog.php'                   => array(4, '$items = pg_preorder_label_rows($items);'),
		'get_catalog_detail.php'            => array(1, "'preorder_label' => \$preorder_label,"),
		'get_order_form.php'                => array(1, '$products = pg_preorder_label_rows($products);'),
		'get_shopping_cart.php'             => array(1, "\$recipient['items'] = pg_preorder_label_rows(\$recipient['items'], 'product_id');"),
		'get_express_order.php'             => array(1, "\$recipient['items'] = pg_preorder_label_rows(\$recipient['items'], 'product_id');"),
		'get_order_preview.php'             => array(1, "\$recipient['items'] = pg_preorder_label_rows(\$recipient['items'], 'product_id');"),
		'get_order_receipt.php'             => array(1, "\$item['preorder_label'] = \$preorder_labels[\$item['id']] ?? '';"),
		'get_view_order_screen_content.php' => array(1, "\$item['preorder_label'] = \$preorder_labels[\$item['id']] ?? '';"),
		'get_shipping_method.php'           => array(1, "\$items = pg_preorder_label_rows(\$items, 'product_id');"),
		'get_search_results.php'            => array(2, '$catalog_items = pg_preorder_label_rows($catalog_items);'),
	);

	foreach ($expected as $file => $what) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);

		pg_assert_same($what[0], substr_count($source, 'pg_preorder_note_html('), $file . ' prints the note');
		pg_assert_contains($what[1], $source, $file . ' hands it to the layout');
	}

	// A placed order keeps the day each line was sold with.
	foreach (array('get_order_receipt.php', 'get_view_order_screen_content.php') as $file) {
		pg_assert_contains('pg_preorder_order_labels(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));
	}

	pg_assert_contains('pg_preorder_order_line_label($row', pg_test_function_source('pg_preorder_order_labels'));

	// The attribute script has the note of every variant and a place for it.
	pg_assert_same(2, substr_count((string) file_get_contents(PG_FUNCTIONS_DIR . '/get_catalog_detail.php'), "\$product_for_js['preorder_label']"));

	foreach (array('frontend.src.js', 'frontend.min.js') as $file) {
		pg_assert_contains('.software_catalog_detail .preorder_label:first', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}
}

function test_preorder_classic_starter_layouts()
{
	foreach (array('catalog' => 1, 'catalog_detail' => 1, 'order_form' => 1, 'shopping_cart' => 2, 'express_order' => 2, 'order_preview' => 2, 'order_receipt' => 2, 'view_order' => 2, 'shipping_method' => 1, 'search_results' => 1) as $type => $times) {
		pg_assert_same($times, substr_count(preorder_classic_test_template($type), '<div class="preorder_label" style="font-weight: bold"><?=h('), $type);
	}
}

// The note of a starter layout becomes the widget's own value, and nothing
// of it is reported as left out.
function test_preorder_classic_converted()
{
	$tokens = array(
		'catalog' => '__preorder_label', 'catalog detail' => '__preorder_label', 'order form' => '__preorder_label',
		'shopping cart' => '__item_preorder_label', 'express order' => '__item_preorder_label', 'view order' => '__item_preorder_label',
	);

	foreach ($tokens as $type => $token) {
		$converted = pg_layout_convert($type, preorder_classic_test_template(str_replace(' ', '_', $type)), array('state' => pg_layout_convert_state($type, array())));

		pg_assert_contains($token, json_encode($converted['tree']), $type);

		foreach ($converted['dropped'] as $dropped) {
			pg_assert_true(strpos($dropped['piece'], 'preorder') === false, $type . ' leaves out ' . $dropped['piece']);
		}
	}

	// The order preview's recipients are the widget's own section.
	$converted = pg_layout_convert('order preview', preorder_classic_test_template('order_preview'), array());

	pg_assert_same(array(), array_filter($converted['dropped'], function ($dropped) { return strpos($dropped['piece'], 'preorder') !== false; }));
}

function test_preorder_classic_widget_values()
{
	pg_assert_same('Ships &lt;soon&gt;', pg_eo_item_layout_values(array('preorder_label' => 'Ships <soon>'))['^^__item_preorder_label^^']);
	pg_assert_same('', pg_eo_item_layout_values(array())['^^__item_preorder_label^^']);
	pg_assert_same('Shirt ($4.00) - Ships &lt;soon&gt;', pg_civ_product_line('Shirt', '$4.00', '', 'Ships <soon>'));

	$item = array('id' => 1, 'name' => 'SKU', 'short_description' => 'Shirt', 'quantity' => 1, 'amount_info' => '$4.00');
	$html = function ($item) {
		return pg_op_recipients_html(pg_op_recipient_rows(array('product_description_type' => 'short_description', 'recipients' => array(array('id' => 0, 'items' => array($item))))));
	};

	pg_assert_contains('<div class="small fw-semibold">Ships &lt;soon&gt;</div>', $html($item + array('preorder_label' => 'Ships <soon>')));
	pg_assert_same($html($item), $html($item + array('preorder_label' => '')), 'a line that ships now is drawn as before');
}

// The editor's default layouts place the note, so a new page says it.
function test_preorder_classic_default_layouts()
{
	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');

	pg_assert_same(3, preg_match_all("/createNode\('content', \{ contentType: 'paragraph', text: _sdT\('Pre-order'\), cssClass: '[^']*',\s*_bindings: \{ text: '__(item_)?preorder_label' \} \}\)/", $js) - 1, 'order form, cart, order page; and the product page');
	pg_assert_contains("_sdT('Pre-order'), { bindings: { text: '__item_preorder_label' } })", $js, 'express order');
	pg_assert_contains("lang('Pre-order'), array('bindings' => array('text' => '__item_preorder_label'))", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_express_order.php'), 'and its twin');
}

// The sample site's own layout files say it on every page that lists products.
function test_preorder_classic_sample_site()
{
	$files = glob(PG_FUNCTIONS_DIR . '/data/backups/english_default/layouts/*.php');
	$asked = 0;

	foreach ($files as $file) {
		$source = (string) file_get_contents($file);
		$lists = substr_count($source, "\$item['show_out_of_stock_message']): ?>") ?: preg_match('/foreach ?\(\$products as \$product\)/', $source);

		if ($lists) {
			$asked++;
			pg_assert_same($lists, substr_count($source, 'class="preorder_label'), basename($file));
		}
	}

	pg_assert_true($asked >= 15, 'the files are read (' . $asked . ')');
}
