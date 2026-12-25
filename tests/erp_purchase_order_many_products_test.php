<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a purchase order made from hundreds of ticked products. The
 * minimum stock screen put every ticked id into the address, which a server
 * refuses past about 8 KB; the order kept the first ERP_MANUAL_MAX_LINES
 * products and said nothing of the others; and saving it lost every line
 * past PHP's max_input_vars, some thirteen fields a line.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_ERP_ENTRY')) {
	define('PG_ERP_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_manual.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/purchase_orders.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_form.php');

// The ids come as one field, or as the list an address carries; what is no
// id is left out and none is dropped for its place in the list.
function test_erp_purchase_order_many_products_ids()
{
	pg_assert_same(array(3, 5, 9), erp_purchase_order_product_ids('3,5,9'));
	pg_assert_same(array(3, 5), erp_purchase_order_product_ids(' 3, 5,3,0,-4,x,'));
	pg_assert_same(array(3, 5), erp_purchase_order_product_ids(array('3', array('1'), '5', 'x')));
	pg_assert_same(array(), erp_purchase_order_product_ids(null));
	pg_assert_same(array(), erp_purchase_order_product_ids(''));
	pg_assert_same(range(1, 5000), erp_purchase_order_product_ids(implode(',', range(1, 5000))));
}

// One order holds ERP_MANUAL_MAX_LINES products; the others are handed on,
// so opening order after order reaches every product once.
function test_erp_purchase_order_many_products_split()
{
	$split = erp_purchase_order_product_split(range(1, ERP_MANUAL_MAX_LINES));
	pg_assert_same(range(1, ERP_MANUAL_MAX_LINES), $split['lines']);
	pg_assert_same(array(), $split['rest'], 'a full order leaves nothing');

	$rest = range(1, 2 * ERP_MANUAL_MAX_LINES + 50);
	$reached = array();
	$orders = 0;
	while (!empty($rest) && ($orders < 10)) {
		$split = erp_purchase_order_product_split($rest);
		$reached = array_merge($reached, $split['lines']);
		$rest = $split['rest'];
		$orders++;
	}
	pg_assert_same(3, $orders);
	pg_assert_same(range(1, 2 * ERP_MANUAL_MAX_LINES + 50), $reached, 'every product is on one of the orders');
}

// The lines in one field are read back as the list the form posts.
function test_erp_purchase_order_many_products_lines_unpacked()
{
	$lines = array();
	for ($i = 0; $i < ERP_MANUAL_MAX_LINES; $i++) {
		$lines[$i] = array('product_id' => (string) ($i + 1), 'description' => 'Çay "' . $i . '" <b>', 'quantity' => '2');
	}

	pg_assert_same($lines, erp_invoice_form_lines_unpack(json_encode($lines)));
	pg_assert_same(null, erp_invoice_form_lines_unpack(''), 'nothing packed');
	pg_assert_same(null, erp_invoice_form_lines_unpack(null));
	pg_assert_same(null, erp_invoice_form_lines_unpack(array('x')));
	pg_assert_same(null, erp_invoice_form_lines_unpack('not json'));
	pg_assert_same(null, erp_invoice_form_lines_unpack('5'));
}

// A form sent without the script names every line field, and PHP cuts it at
// max_input_vars; the mark after the lines is then missing.
function test_erp_purchase_order_many_products_cut_form()
{
	$lines = array(array('product_id' => '1'));

	pg_assert_same(true, erp_invoice_form_cut(array('token' => 'x', 'lines' => $lines)));
	pg_assert_same(false, erp_invoice_form_cut(array('token' => 'x', 'lines' => $lines, 'lines_end' => '1')));
	pg_assert_same(false, erp_invoice_form_cut(array('token' => 'x', 'lines_packed' => '[]', 'lines_end' => '1')));
	pg_assert_same(true, erp_invoice_form_cut(array('lines_packed' => 'not json', 'lines_end' => '1')), 'lines that cannot be read are not saved as none');
	pg_assert_same(false, erp_invoice_form_cut(array('token' => 'x')), 'a post without lines is another form');
}

// The screens: the ticked ids are posted in one field, the order's form
// carries the packed field and the mark behind its lines.
function test_erp_purchase_order_many_products_screens()
{
	$list = (string) file_get_contents(PG_FUNCTIONS_DIR . '/erp_stock_minimums.php');
	pg_assert_same(true, strpos($list, '<form method="post" action="add_erp_purchase_order.php" id="erp_order_form"') !== false);
	pg_assert_same(false, strpos($list, 'products[]'), 'no field per product');

	$form = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/invoice_form.php');
	$rows = strpos($form, '<tbody data-erp-lines>');
	pg_assert_same(true, ($rows !== false) && (strpos($form, 'name="lines_packed"') > $rows));
	pg_assert_same(true, ($rows !== false) && (strpos($form, 'name="lines_end"') > $rows));

	$script = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/erp_invoice_editor.js');
	pg_assert_same(true, strpos($script, "addEventListener('formdata'") !== false);
}
