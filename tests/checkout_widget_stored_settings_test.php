<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the settings panel of a checkout widget (Shipping Address, Billing
 * Information, Order Preview, Order Form) shows for a choice nobody made in
 * the panel yet: the open page's own row, which goes on acting, and not
 * "None" or "off". The JavaScript half runs in Node; skipped where Node
 * cannot run.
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

if (!defined('PG_PANEL_ACTIONS')) {
	define('PG_PANEL_ACTIONS', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/panel/shared_component.php');

function test_checkout_widget_stored_settings_of_a_row()
{
	pg_assert_same(
		array('address_type' => true, 'address_type_page_id' => 12),
		_sc_checkout_row_settings('shipping_address_and_arrival', array('page_id' => '5', 'address_type' => '1', 'address_type_page_id' => '12')),
		'the address type question a classic page asks');

	pg_assert_same(
		array('custom_field_1_label' => 'Tax office', 'custom_field_1_required' => true, 'custom_field_2_label' => '', 'custom_field_2_required' => false, 'po_number' => true),
		_sc_checkout_row_settings('billing_information', array('custom_field_1_label' => 'Tax office', 'custom_field_1_required' => '1', 'custom_field_2_label' => null, 'custom_field_2_required' => '0', 'po_number' => '1')),
		'the custom fields and the PO number');

	pg_assert_same(
		array('product_layout' => 'drop-down selection', 'add_button_label' => 'Add', 'skip_button_label' => 'No, thanks'),
		_sc_checkout_row_settings('order_form', array('product_layout' => 'drop-down selection', 'add_button_label' => 'Add', 'skip_button_label' => 'No, thanks')),
		'the layout and the button labels');

	pg_assert_same(array(), _sc_checkout_row_settings('order_view', array('page_id' => '5')), 'a widget with no such row');
}

// The receipt mail is three columns: whether one goes out, whether it is a
// page or plain text, and the page.
function test_checkout_widget_stored_settings_of_the_receipt()
{
	$row = array('terms_page_id' => '98', 'card_verification_number_page_id' => '0', 'offline_payment_always_allowed' => '1', 'offline_payment_label' => 'Bank transfer',
		'order_receipt_email' => '1', 'order_receipt_email_format' => 'html', 'order_receipt_email_page_id' => '533');

	pg_assert_same(
		array('terms_page_id' => 98, 'card_verification_number_page_id' => 0, 'offline_payment_label' => 'Bank transfer', 'offline_payment_always_allowed' => true,
			'order_receipt_email_page_id' => 533, 'receipt_plain_text' => false),
		_sc_checkout_row_settings('order_preview', $row), 'a page is sent');

	$receipt = function ($changes) use ($row) {
		$got = _sc_checkout_row_settings('order_preview', array_merge($row, $changes));
		return array($got['order_receipt_email_page_id'], $got['receipt_plain_text']);
	};
	pg_assert_same(array(0, false), $receipt(array('order_receipt_email' => '0')), 'no mail goes out, though a page is kept');
	pg_assert_same(array(0, true), $receipt(array('order_receipt_email_format' => 'plain_text')), 'a plain text mail goes out');
	pg_assert_same(array(0, true), $receipt(array('order_receipt_email_page_id' => '0')), 'without a page the mail is plain text');
}

// Runs the panel's own function on the page list.
function test_checkout_widget_stored_settings_under_the_widgets()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$start = strpos($source, 'function _swStoredCfg(');
	pg_assert_true($start !== false, 'the panel overlays the page\'s row');

	if (($start === false) || !function_exists('exec')) {
		return;
	}

	$status = 1;
	$out = array();
	@exec('node --version 2>&1', $out, $status);

	if ($status !== 0) {
		return;
	}

	$function = substr($source, $start, strpos($source, "\n    }\n", $start) + 6 - $start);
	$script = 'var _allPagesCache = null, _pgActivePage = function () { return { page_id: "7" }; };' . "\n" . $function . "\n"
		. 'var out = [_swStoredCfg("order_preview", { terms_page_id: 0 })];'
		. '_allPagesCache = [{ page_id: "6", stored: { order_preview: { terms_page_id: 1, offline_payment_always_allowed: true } } },'
		. ' { page_id: "7", stored: { order_preview: { terms_page_id: 98, card_verification_number_page_id: 4 }, order_form: { skip_button_label: "Skip" } } }];'
		. 'var cfg = { terms_page_id: 0 };'
		. 'out.push(_swStoredCfg("order_preview", cfg), cfg, _swStoredCfg("order_form", null), _swStoredCfg("billing_information", { po_number: true }));'
		. 'console.log(JSON.stringify(out));';
	$tmp = tempnam(sys_get_temp_dir(), 'pgcw');
	file_put_contents($tmp, $script);
	$out = array();
	@exec('node ' . escapeshellarg($tmp) . ' 2>&1', $out, $status);
	@unlink($tmp);

	pg_assert_same(0, $status, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));
	pg_assert_same(
		array(
			array('terms_page_id' => 0),
			array('terms_page_id' => 0, 'card_verification_number_page_id' => 4),
			array('terms_page_id' => 0),
			array('skip_button_label' => 'Skip'),
			array('po_number' => true),
		),
		json_decode(implode("\n", $out), true),
		'the open page\'s row fills only what the widget does not hold');
}

function test_checkout_widget_stored_settings_drawn_by_each_panel()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');

	foreach (array('shipping_address_and_arrival', 'billing_information', 'order_preview', 'order_form') as $kind) {
		pg_assert_contains("_swStoredCfg('" . $kind . "', _cfg)", $source, $kind);
	}
	pg_assert_true(strpos($source, 'otherwise only an order that allows it') === false, 'the offline switch of Order Preview tells what the box in Site Settings does too');
}
