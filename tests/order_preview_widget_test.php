<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Order Preview system widget
 * (includes/fn/widgets_order_preview.php): the flags drawn from the classic
 * page's values, the page row the settings write, the review markup, the
 * handler's page check and the places the kind is registered in.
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

function test_order_preview_widget_flags()
{
	$d = array(
		'recipients' => array(array('id' => '0')), 'shippable_items' => false, 'show_subtotal' => true,
		'discount_info' => '5,00', 'tax_info' => '', 'shipping_info' => '', 'gift_card_discount_info' => '',
		'show_surcharge' => true, 'surcharge_message' => true, 'total_disclaimer' => false, 'recurring_items' => false,
		'payment' => true, 'gift_card_code' => true, 'number_of_payment_methods' => 2, 'credit_debit_card' => true,
		'paypal_express_checkout' => false, 'pay_with_iyzico' => false, 'offline_payment' => true,
		'card_verification_number_url' => '', 'installment' => false, 'threedsecure' => true, 'threedsecure_required' => '',
		'terms_url' => '/terms', 'purchase_now_button' => true, 'billing_form' => false, 'custom_field_1_label' => 'Note',
		'custom_field_2_label' => '', 'po_number' => '', 'tax_exempt' => false, 'number_of_applied_offers' => 1,
		'number_of_applied_gift_cards' => 0,
	);
	$f = pg_op_flags($d);
	pg_assert_true($f['has_items'] && !$f['cart_empty'], 'items');
	pg_assert_true($f['has_discount'] && !$f['has_tax'] && !$f['has_shipping'], 'figures by their values');
	pg_assert_true($f['has_surcharge'] && $f['surcharge_message'], 'surcharge');
	pg_assert_true($f['many_payment_methods'] && $f['pays_by_card'] && $f['pays_offline'] && !$f['pays_by_paypal'], 'payment methods');
	pg_assert_true($f['has_threedsecure'] && !$f['threedsecure_required'], '3-D Secure offered, not forced');
	pg_assert_true($f['has_terms'] && $f['can_purchase'] && $f['has_applied_offers'], 'terms, button, offers');
	pg_assert_true($f['has_custom_field_1'] && !$f['has_custom_field_2'] && !$f['has_po_number'], 'billing extras by their labels and values');
	$f = pg_op_flags(array());
	pg_assert_true($f['cart_empty'] && !$f['has_items'] && !$f['can_purchase'] && !$f['has_payment'], 'no data, an empty cart');
}

function test_order_preview_widget_page_row_changes()
{
	pg_assert_same(array(), pg_op_page_row_changes(array('next_page_id' => 4), array()), 'untouched settings keep the classic row');
	pg_assert_same(array('terms_page_id' => 7, 'offline_payment_label' => 'Bank transfer'),
		pg_op_page_row_changes(array('terms_page_id' => '0', 'offline_payment_label' => ''), array('terms_page_id' => '7', 'offline_payment_label' => ' Bank transfer ')), 'changed values');
	pg_assert_same(array(), pg_op_page_row_changes(array('next_page_id' => '9', 'offline_payment_always_allowed' => '1'), array('next_page_id' => 9, 'offline_payment_always_allowed' => true)), 'same values, no write');
	pg_assert_same(array('next_page_id' => 3), pg_op_page_row_changes(null, array('next_page_id' => 3, 'nothing' => 1)), 'a new row');
	pg_assert_same(array(), pg_op_page_row_changes(array('next_page_id' => 3), array('next_page_id' => 0)), 'no next page leaves the stored one');
	pg_assert_same(array('order_receipt_email' => 1, 'order_receipt_email_page_id' => 12, 'order_receipt_email_format' => 'html'),
		pg_op_page_row_changes(array('order_receipt_email' => '0', 'order_receipt_email_page_id' => '0', 'order_receipt_email_format' => 'plain_text'),
			array('order_receipt_email_page_id' => 12)), 'a receipt page turns the e-mail on');
	pg_assert_same(array('order_receipt_email' => 0, 'order_receipt_email_page_id' => 0),
		pg_op_page_row_changes(array('order_receipt_email' => '1', 'order_receipt_email_page_id' => '12', 'order_receipt_email_format' => 'html'),
			array('order_receipt_email_page_id' => 0)), 'no receipt page turns it off');
}

function test_order_preview_widget_review_fields()
{
	$html = pg_op_review_fields_html(array(
		array('type' => 'information', 'label' => 'Intro', 'data_info' => ''),
		array('type' => 'text box', 'label' => 'Gift <note>', 'data_info' => 'Happy &amp; well'),
		array('type' => 'text box', 'label' => 'Empty', 'data_info' => ''),
	));
	pg_assert_contains('<dt class="col-sm-4">Gift &lt;note&gt;</dt>', $html, 'label escaped');
	pg_assert_contains('<dd class="col-sm-8">Happy &amp; well</dd>', $html, 'data kept as prepared');
	pg_assert_false(strpos($html, 'Intro') !== false || strpos($html, 'Empty') !== false, 'information and empty fields left out');
	pg_assert_same('', pg_op_review_fields_html(array()), 'nothing to show');
}

function test_order_preview_widget_registered()
{
	$labels = pg_sw_type_labels();
	pg_assert_true(isset($labels['order_preview']), 'panel label');
	$map = pg_sw_page_type_widgets();
	pg_assert_same('order_preview', $map['order preview'], 'stands in for the classic type');
	$src = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/page_answer.php');
	pg_assert_same(1, preg_match("/'order preview' +=> 'order_preview_pages'/", $src), 'the handler takes a designed page with a row');
	$classic = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_order_preview.php');
	pg_assert_contains("if (\$layout_data_only) {\n            return \$layout_data;", $classic, 'the classic computation hands its values to the widget');
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_contains("{ type: 'order_preview'", $js, 'in SW_TYPES');
	pg_assert_contains("case 'order_preview': {", $js, 'has a starter tree');
}

function test_order_preview_widget_method_classes()
{
	$text = function ($token) {
		return array('type' => 'content', 'props' => array('contentType' => 'span', 'text' => '0', 'cssClass' => '', '_bindings' => array('text' => $token)));
	};
	$row = function ($token, $flag, $css) use ($text) {
		$p = array('tag' => 'div', 'cssClass' => $css);
		if ($flag !== '') $p['_bindings'] = array('eo_visible_if' => $flag);
		return array('type' => 'semantic', 'props' => $p, 'children' => array(
			array('type' => 'content', 'props' => array('contentType' => 'span', 'text' => 'Label', 'cssClass' => '')),
			array('type' => 'semantic', 'props' => array('tag' => 'span', 'cssClass' => 'text-nowrap'), 'children' => array($text($token))),
		));
	};
	$input = function ($name) {
		return array('type' => 'semantic', 'props' => array('tag' => 'input', 'cssClass' => 'form-control',
			'_attrs' => array(array('name' => 'type', 'value' => 'text'), array('name' => 'name', 'value' => $name))));
	};
	$tree = array('type' => 'semantic', 'props' => array('tag' => 'div', 'cssClass' => ''), 'children' => array(
		array('type' => 'semantic', 'props' => array('tag' => 'div', 'cssClass' => 'border-top'), 'children' => array(
			$row('__cart_subtotal', 'shows_subtotal', 'd-flex'),
			$row('__cart_total', '', 'd-flex fw-bold'),
			$row('__cart_surcharge', 'has_surcharge', 'd-flex'),
			$row('__cart_total_with_surcharge', 'has_surcharge', 'd-flex fw-bold'),
		)),
		array('type' => 'semantic', 'props' => array('tag' => 'div', 'cssClass' => 'form-check', '_bindings' => array('eo_visible_if' => 'pays_by_card')),
			'children' => array($input('payment_method'))),
		array('type' => 'semantic', 'props' => array('tag' => 'div', 'cssClass' => 'border rounded', '_bindings' => array('eo_visible_if' => 'pays_by_card')),
			'children' => array(array('type' => 'semantic', 'props' => array('tag' => 'div', 'cssClass' => 'row'), 'children' => array($input('card_number'), $input('expiration'))))),
	));
	$css = function ($t, $path) {
		foreach ($path as $i) $t = $t['children'][$i];
		return $t['props']['cssClass'];
	};

	$many = $tree;
	pg_op_stamp_method_classes($many, array('many_payment_methods' => true, 'has_surcharge' => true));
	pg_assert_same('d-flex', $css($many, array(0, 0)), 'the subtotal row is left alone');
	pg_assert_same('d-flex fw-bold total_row', $css($many, array(0, 1)), 'the total row');
	pg_assert_same('d-flex surcharge_row', $css($many, array(0, 2)), 'the surcharge row');
	pg_assert_same('d-flex fw-bold surcharge_total_row', $css($many, array(0, 3)), 'the total with the surcharge');
	pg_assert_same('', $css($many, array(0, 1, 1, 0)), 'the class goes on the row, not on the figure');
	pg_assert_same('form-check', $css($many, array(1)), 'the card radio row keeps showing');
	pg_assert_same('border rounded credit_debit_card', $css($many, array(2)), 'the card fields follow the method');

	$plain = $tree;
	pg_op_stamp_method_classes($plain, array('many_payment_methods' => true, 'has_surcharge' => false));
	pg_assert_same('d-flex fw-bold', $css($plain, array(0, 1)), 'no surcharge, the total row stays put');
	pg_assert_same('border rounded credit_debit_card', $css($plain, array(2)), 'card fields without a surcharge');

	$one = $tree;
	pg_op_stamp_method_classes($one, array('many_payment_methods' => false, 'has_surcharge' => true));
	pg_assert_same($tree, $one, 'one method, nothing switches');

	$again = $many;
	pg_op_stamp_method_classes($again, array('many_payment_methods' => true, 'has_surcharge' => true));
	pg_assert_same($many, $again, 'a class is stamped once');
}

// A payment section as the starter tree draws it: one radio row per method
// under its pays_by_* flag, then the card fields.
function _test_op_payment_tree()
{
	$method = function ($value, $label, $flag, $token = '') {
		$id = 'op_pm_' . trim(preg_replace('/[^a-z0-9]+/', '_', strtolower($value)), '_');
		$lp = array('tag' => 'label', 'cssClass' => 'form-check-label', 'text' => $label, '_attrs' => array(array('name' => 'for', 'value' => $id)));
		if ($token !== '') $lp['_bindings'] = array('text' => $token);
		return array('type' => 'semantic', 'id' => 'n_' . $id, 'props' => array('tag' => 'div', 'cssClass' => 'form-check mb-2 my-look', '_bindings' => array('eo_visible_if' => $flag)),
			'children' => array(
				array('type' => 'semantic', 'props' => array('tag' => 'input', 'cssClass' => 'form-check-input', 'id' => $id,
					'_attrs' => array(array('name' => 'type', 'value' => 'radio'), array('name' => 'name', 'value' => 'payment_method'),
						array('name' => 'value', 'value' => $value), array('name' => 'required', 'value' => '')))),
				array('type' => 'semantic', 'props' => $lp),
			));
	};
	$input = function ($name) {
		return array('type' => 'semantic', 'props' => array('tag' => 'input', 'cssClass' => 'form-control',
			'_attrs' => array(array('name' => 'type', 'value' => 'text'), array('name' => 'name', 'value' => $name))));
	};
	return array('type' => 'semantic', 'props' => array('tag' => 'div', 'cssClass' => ''), 'children' => array(
		array('type' => 'semantic', 'props' => array('tag' => 'div', 'cssClass' => 'mb-3', '_bindings' => array('eo_visible_if' => 'many_payment_methods')), 'children' => array(
			$method('Credit/Debit Card', 'Credit/Debit Card', 'pays_by_card'),
			$method('PayPal Express Checkout', 'PayPal', 'pays_by_paypal'),
			$method('Pay With Iyzico', 'Pay with iyzico', 'pays_by_iyzico'),
			$method('Offline Payment', 'Offline Payment', 'pays_offline', '__offline_payment_label'),
		)),
		array('type' => 'semantic', 'props' => array('tag' => 'div', 'cssClass' => 'border rounded', '_bindings' => array('eo_visible_if' => 'pays_by_card')),
			'children' => array($input('card_number'), $input('expiration'))),
	));
}

// value => array(row flag, input id, label for, label text, label binding,
// row class) for each radio row of the payment section.
function _test_op_method_rows($tree)
{
	$rows = array();
	foreach ($tree['children'][0]['children'] as $row) {
		$attrs = _pg_cf_node_attrs($row['children'][0]);
		$label = $row['children'][1]['props'];
		$rows[$attrs['value']] = array(
			(string)($row['props']['_bindings']['eo_visible_if'] ?? ''), $attrs['id'] ?? '',
			_pg_cf_node_attrs($row['children'][1])['for'] ?? '', (string)($label['text'] ?? ''),
			(string)($label['_bindings']['text'] ?? ''), $row['props']['cssClass'],
		);
	}
	return $rows;
}

function test_order_preview_widget_driver_and_on_account_rows()
{
	$d = array('payment' => true, 'recurring_transaction' => false, 'number_of_payment_methods' => 4,
		'payment_driver_methods' => array('PayTR' => 'PayTR', 'PayPal Checkout' => 'PayPal'), 'system' => '');
	$option = array('value' => 'On Account', 'label' => 'Put it on my account', 'note' => 'Available credit: 1.000,00');
	pg_assert_true(pg_op_offer_on_account($d, $option), 'On Account offered');
	pg_assert_same(5, $d['number_of_payment_methods'], 'and counted');
	$tree = _test_op_payment_tree();
	pg_op_add_method_rows($tree, pg_op_method_rows($d, $option));
	$rows = _test_op_method_rows($tree);
	pg_assert_same(array('Credit/Debit Card', 'PayPal Express Checkout', 'Pay With Iyzico', 'PayTR', 'PayPal Checkout', 'Offline Payment', 'On Account'),
		array_keys($rows), 'one row per method, in the classic order');
	pg_assert_same(array('', 'op_pm_paytr', 'op_pm_paytr', 'PayTR', '', 'form-check mb-2 my-look'), $rows['PayTR'], 'a driver row in the tree\'s own look');
	pg_assert_same(array('', 'op_pm_paypal_checkout', 'op_pm_paypal_checkout', 'PayPal', '', 'form-check mb-2 my-look'), $rows['PayPal Checkout'], 'the driver\'s label');
	pg_assert_same(array('', 'op_pm_on_account', 'op_pm_on_account', 'Put it on my account (Available credit: 1.000,00)', '', 'form-check mb-2 my-look'),
		$rows['On Account'], 'On Account with its note');
	pg_assert_same('pays_offline', $rows['Offline Payment'][0], 'the saved rows keep their flags');

	// The visibility bindings then drop the methods the order is not offered;
	// the added rows stay.
	$flags = pg_op_flags($d + array('credit_debit_card' => true, 'offline_payment' => true));
	_eo_apply_visibility_bindings($tree, $flags);
	pg_assert_same(array('Credit/Debit Card', 'PayTR', 'PayPal Checkout', 'Offline Payment', 'On Account'), array_keys(_test_op_method_rows($tree)), 'after the visibility bindings');
	pg_op_stamp_method_classes($tree, $flags);
	pg_assert_same('border rounded credit_debit_card', $tree['children'][1]['props']['cssClass'], 'the card fields still follow the method');
	foreach ($tree['children'][0]['children'] as $row) {
		pg_assert_false(strpos($row['props']['cssClass'], 'credit_debit_card') !== false, 'no radio row hides with the card fields');
	}

	// Only the rows of the methods offered; none without a method row to copy.
	$tree = _test_op_payment_tree();
	pg_op_add_method_rows($tree, pg_op_method_rows(array('number_of_payment_methods' => 3, 'payment_driver_methods' => array()), null));
	pg_assert_same(_test_op_payment_tree(), $tree, 'nothing to add, the tree is unchanged');
	$bare = array('type' => 'semantic', 'props' => array('tag' => 'div'), 'children' => array());
	pg_op_add_method_rows($bare, pg_op_method_rows($d, $option));
	pg_assert_same(array(), $bare['children'], 'no radio row to copy, nothing added');
}

// A classic layout draws the label around the radio; so does the tree its
// conversion makes. The added row keeps a radio to choose.
function test_order_preview_widget_method_row_with_the_radio_in_its_label()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/layout_convert.php');
	$tree = pg_layout_convert('order preview', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/templates/order_preview.php'), array())['tree'];
	pg_op_add_method_rows($tree, pg_op_method_rows(array('number_of_payment_methods' => 3, 'payment_driver_methods' => array('PayTR' => 'PayTR')), null));

	$found = array();
	$walk = function ($node) use (&$walk, &$found) {
		if ((($node['props']['tag'] ?? '') === 'label') && ((_pg_cf_node_attrs($node)['for'] ?? '') === 'op_pm_paytr')) {
			$found[] = $node;
		}
		array_map($walk, $node['children'] ?? array());
	};
	$walk($tree);

	pg_assert_same(1, count($found), 'one row');
	$radio = _pg_cf_node_attrs($found[0]['children'][0] ?? array('props' => array()));
	pg_assert_same(array('payment_method', 'PayTR'), array($radio['name'] ?? '', $radio['value'] ?? ''));
	pg_assert_same(array('op_pm_paytr', ' PayTR', 2), array($radio['id'] ?? '', $found[0]['children'][1]['props']['text'] ?? '', count($found[0]['children'])));
}

function test_order_preview_widget_on_account_offer()
{
	$option = array('value' => 'On Account', 'label' => 'Put it on my account', 'note' => 'Available credit: 10');
	$hidden = '<input type="hidden" name="payment_method">';

	// One method before: the hidden field goes, the radios decide.
	$d = array('payment' => true, 'recurring_transaction' => false, 'number_of_payment_methods' => 1, 'offline_payment' => true,
		'system' => '<input type="hidden" name="x">' . $hidden . '<script>software.init_payment_method()</script>');
	pg_assert_false(pg_op_flags($d)['many_payment_methods'], 'one method alone');
	pg_assert_true(pg_op_offer_on_account($d, $option), 'offered beside the one method');
	pg_assert_true(pg_op_flags($d)['many_payment_methods'], 'two methods now');
	pg_assert_false(strpos($d['system'], $hidden) !== false, 'the single method\'s hidden field is dropped');
	pg_assert_contains('<input type="hidden" name="x">', $d['system'], 'the other system fields stay');

	// A recurring line: never on account (submit_order.php refuses it).
	$d = array('payment' => true, 'recurring_transaction' => true, 'number_of_payment_methods' => 1, 'system' => $hidden);
	pg_assert_false(pg_op_offer_on_account($d, $option), 'not for a recurring order');
	pg_assert_same(1, $d['number_of_payment_methods'], 'not counted');
	pg_assert_same($hidden, $d['system'], 'the hidden field stays');
	pg_assert_same(array(), pg_op_method_rows(array('number_of_payment_methods' => 2, 'payment_driver_methods' => array()), null), 'no On Account row');

	// No member account or no payment due: not offered.
	$d = array('payment' => true, 'recurring_transaction' => false, 'number_of_payment_methods' => 2, 'system' => '');
	pg_assert_false(pg_op_offer_on_account($d, null), 'no open account');
	$d = array('payment' => false, 'recurring_transaction' => false, 'number_of_payment_methods' => 0, 'system' => '');
	pg_assert_false(pg_op_offer_on_account($d, $option), 'nothing to pay');

	// Two or more methods before: the hidden field was never printed.
	$d = array('payment' => true, 'recurring_transaction' => false, 'number_of_payment_methods' => 2, 'system' => '<b></b>');
	pg_assert_true(pg_op_offer_on_account($d, $option), 'a third method');
	pg_assert_same(3, $d['number_of_payment_methods'], 'counted');
	pg_assert_same('<b></b>', $d['system'], 'system untouched');
}

function test_order_preview_widget_on_account_alone()
{
	$option = array('value' => 'On Account', 'label' => 'Put it on my account', 'note' => 'Available credit: 10');
	$hidden = '<input type="hidden" name="payment_method">';

	// Gift cards on: the classic values open the payment section with no method.
	$d = array('payment' => true, 'nonrecurring_transaction' => true, 'recurring_transaction' => false, 'number_of_payment_methods' => 0,
		'purchase_now_button' => true, 'system' => '<script>software.init_payment_method()</script>');
	pg_assert_true(pg_op_offer_on_account($d, $option), 'offered as the one method');
	pg_assert_same(1, $d['number_of_payment_methods'], 'counted');
	pg_assert_same($hidden . '<script>software.init_payment_method()</script>', $d['system'], 'a hidden field posts it, before the script that reads it');

	// Gift cards off: they close the section and leave the button out.
	$d = array('payment' => false, 'nonrecurring_transaction' => true, 'recurring_transaction' => false, 'number_of_payment_methods' => 0,
		'purchase_now_button' => false, 'system' => '<input type="hidden" name="total">');
	pg_assert_true(pg_op_offer_on_account($d, $option), 'offered with the section closed');
	$flags = pg_op_flags($d);
	pg_assert_true($flags['has_payment'] && $flags['can_purchase'] && $flags['one_payment_method'], 'the section and the button open');
	pg_assert_same(1, substr_count($d['system'], $hidden), 'one hidden field');
	pg_assert_contains('<input type="hidden" name="total">', $d['system'], 'the total is still posted back');

	// Nothing changes where it is not offered.
	foreach (array('no open account' => array(null, true, false), 'nothing to pay' => array($option, false, false), 'a recurring line' => array($option, true, true)) as $why => $case) {
		$closed = $d = array('payment' => false, 'nonrecurring_transaction' => $case[1], 'recurring_transaction' => $case[2],
			'number_of_payment_methods' => 0, 'purchase_now_button' => false, 'system' => '');
		pg_assert_false(pg_op_offer_on_account($d, $case[0]), $why);
		pg_assert_same($closed, $d, $why . ', the values are left alone');
	}

	// The surcharge of the card beside it is not certain any more.
	$d = array('payment' => true, 'nonrecurring_transaction' => true, 'recurring_transaction' => false, 'number_of_payment_methods' => 1,
		'show_surcharge' => true, 'surcharge_message' => false, 'system' => $hidden);
	pg_op_offer_on_account($d, $option);
	pg_assert_true($d['surcharge_message'], 'the surcharge note beside the card');
}

function test_order_preview_widget_on_account_alone_is_named()
{
	$option = array('value' => 'On Account', 'label' => 'Put it on my account', 'note' => 'Available credit: 10');
	$tree = _test_op_payment_tree();
	pg_assert_true(pg_op_add_single_method($tree, $option), 'the radios were found');
	_eo_apply_visibility_bindings($tree, pg_op_flags(array('payment' => true, 'number_of_payment_methods' => 1)));
	pg_assert_same(1, count($tree['children']), 'the radio rows and the card fields go');
	$node = $tree['children'][0];
	pg_assert_same('mb-3', $node['props']['cssClass'], 'in the look of the radios\' box');
	pg_assert_same('Put it on my account', $node['children'][0]['props']['text'], 'its name');
	pg_assert_same('Available credit: 10', $node['children'][1]['props']['text'], 'the available credit');
	pg_assert_false(strpos(json_encode($tree), 'payment_method') !== false, 'no control: the hidden field posts it');

	// Radio rows with no box of their own.
	$bare = _test_op_payment_tree()['children'][0];
	unset($bare['props']['_bindings']);
	pg_assert_true(pg_op_add_single_method($bare, $option), 'rows without a box');
	pg_assert_same('Put it on my account', $bare['children'][0]['children'][0]['props']['text'], 'stands before the first row');

	$none = array('type' => 'semantic', 'props' => array('tag' => 'div'), 'children' => array());
	pg_assert_false(pg_op_add_single_method($none, $option), 'no payment part, nothing added');
	pg_assert_same(array(), $none['children'], 'the tree is unchanged');
}

// The hidden field posts the one method: the page still says which it is.
function test_order_preview_widget_the_only_method_is_named()
{
	$tree = _test_op_payment_tree();
	$one = array('number_of_payment_methods' => 1);

	pg_assert_same(array('label' => pg_payment_method_label('Pay With Iyzico')), pg_op_single_method($tree, $one + array('pay_with_iyzico' => true)));
	pg_assert_same(array('label' => pg_payment_method_label('PayPal Express Checkout')), pg_op_single_method($tree, $one + array('paypal_express_checkout' => true)));
	pg_assert_same(array('label' => 'Bank transfer'), pg_op_single_method($tree, $one + array('offline_payment' => true, 'offline_payment_label' => 'Bank transfer')));
	pg_assert_same(array('label' => 'PayTR'), pg_op_single_method($tree, $one + array('payment_driver_methods' => array('PayTR' => 'PayTR'))));

	pg_assert_same(null, pg_op_single_method($tree, $one + array('credit_debit_card' => true)), 'the card fields say it');
	pg_assert_same(null, pg_op_single_method($tree, array('number_of_payment_methods' => 2, 'pay_with_iyzico' => true)), 'radios say it');
	pg_assert_same(null, pg_op_single_method($tree, array('number_of_payment_methods' => 0)));

	$own = $tree;
	$own['children'][] = array('type' => 'semantic', 'props' => array('_bindings' => array('eo_visible_if' => 'one_payment_method')), 'children' => array());
	pg_assert_same(null, pg_op_single_method($own, $one + array('pay_with_iyzico' => true)), 'a heading of its own');

	pg_assert_true(pg_op_add_single_method($tree, array('label' => 'Pay with iyzico')));
	pg_assert_same(1, count($tree['children'][0]['children']), 'a name alone, no empty line under it');
	pg_assert_same('Pay with iyzico', $tree['children'][0]['children'][0]['props']['text']);
}

function test_order_preview_widget_on_account_form()
{
	$had = $_SESSION['software']['liveforms'] ?? null;
	$option = array('value' => 'On Account', 'label' => 'Put it on my account', 'note' => 'Available credit: 10');
	$no_method = 'Sorry, there is no method.';

	// First visit, the account alone: chosen, the message that there is no method goes.
	unset($_SESSION['software']['liveforms']['order_preview']);
	$form = new liveform('order_preview');
	$before = pg_op_posted_method($form);
	$form->mark_error('payment_method', $no_method);
	pg_op_choose_on_account($form, $option, $before, 0);
	pg_assert_same('On Account', $form->get('payment_method'), 'chosen');
	pg_assert_false($form->check_field_error('payment_method'), 'no error left');

	// Sent back over the credit limit: the reason stays, not the message.
	$form->set('payment_method', 'On Account');
	$form->mark_error('payment_method', 'Over the limit.');
	$before = pg_op_posted_method($form);
	$form->mark_error('payment_method', $no_method);
	pg_op_choose_on_account($form, $option, $before, 0);
	pg_assert_same(array('Over the limit.'), array_values($form->field_error_texts()), 'the reason of the refusal');

	// Beside a card, which the classic computation selects by default.
	foreach (array('On Account' => 'On Account', '' => 'Credit/Debit Card') as $posted => $want) {
		$form->remove();
		if ($posted !== '') $form->set('payment_method', $posted);
		$before = pg_op_posted_method($form);
		$form->set('payment_method', 'Credit/Debit Card');
		pg_op_choose_on_account($form, $option, $before, 1);
		pg_assert_same($want, $form->get('payment_method'), 'posted before: ' . $posted);
	}

	$form->remove();
	if ($had === null) unset($_SESSION['software']['liveforms']);
	else $_SESSION['software']['liveforms'] = $had;
}

function test_order_preview_widget_single_method_no_rows()
{
	// One method: the branch's hidden field posts it, no radio is drawn.
	$d = array('number_of_payment_methods' => 1, 'payment_driver_methods' => array('PayTR' => 'PayTR'));
	pg_assert_same(array(), pg_op_method_rows($d, null), 'a single driver method gets no row');
	$tree = _test_op_payment_tree();
	pg_op_add_method_rows($tree, pg_op_method_rows($d, null));
	pg_assert_same(_test_op_payment_tree(), $tree, 'the tree is unchanged');
	$d['number_of_payment_methods'] = 2;
	pg_assert_same(array(array('value' => 'PayTR', 'label' => 'PayTR', 'before_offline' => true)), pg_op_method_rows($d, null), 'beside another method it gets one');
}

// The kinds of node a saved order preview tree holds around the billing details.
function order_preview_billing_node($tag, $props = array(), $children = array())
{
	return array('type' => 'semantic', 'props' => array('tag' => $tag) + $props, 'children' => $children);
}

// The tree in short: each node's tag or part with what it holds.
function order_preview_billing_short($node)
{
	$props = $node['props'];
	$text = (string) ($props['_bindings']['text'] ?? ($props['html'] ?? ($props['text'] ?? '')));
	$kids = implode(' ', array_map('order_preview_billing_short', $node['children'] ?? array()));

	return ($props['tag'] ?? 'part') . '(' . trim($text . ' ' . $kids) . ')';
}

function test_order_preview_widget_billing_fields_take_the_details_place()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_preview_billing.php');

	$node = 'order_preview_billing_node';
	$bound = function ($token, $flag = '') use ($node) {
		return $node('p', array('_bindings' => array('text' => $token) + (($flag === '') ? array() : array('eo_visible_if' => $flag))));
	};
	$heading = $node('h5', array('text' => 'Bill to'));
	$total = $bound('__cart_total');
	$pay = $node('div', array('_bindings' => array('eo_visible_if' => 'has_payment')), array($node('h4', array('text' => 'Pay', 'cssClass' => 'x'))));
	$place = 'part(' . PG_ORDER_PREVIEW_BILLING_PLACE . ')';
	$put = function ($children) use ($node) {
		$tree = $node('div', array(), $children);
		pg_op_place_billing_fields($tree);

		return order_preview_billing_short($tree);
	};

	// The starter's box: its heading stays, the link and the details go, a line of the order's own stays.
	$box = $node('div', array('_bindings' => array('eo_visible_if' => 'billing_has_name')), array(
		$node('div', array(), array($heading, $node('a', array('text' => 'Change', '_bindings' => array('href' => '__billing_update_url'))))),
		$bound('__billing_name'), $bound('__billing_email'), $bound('__po_number', 'has_po_number'),
	));
	pg_assert_same('div(p(__cart_total) div(div(h5(Bill to)) ' . $place . ' p(__po_number)) div(h4(Pay)))', $put(array($total, $box, $pay)));

	$tree = $node('div', array(), array($box));
	pg_op_place_billing_fields($tree);
	pg_assert_same(array(), $tree['children'][0]['props']['_bindings'], 'the box no longer waits for a name');

	// The heading beside the box, as the numbered starter draws it.
	pg_assert_same('div(div(h5(Bill to)) div(' . $place . '))', $put(array($node('div', array(), array($heading)), $node('div', array(), array($bound('__billing_name'), $bound('__billing_phone'))))));

	// Lines among the rest of the page, one of them a sentence.
	$sentence = $node('p', array('text' => 'Mail {var:1}', '_sentence' => true), array($node('span', array('_bindings' => array('text' => '__billing_email')))));
	pg_assert_same('div(h5(Bill to) ' . $place . ' p(__cart_total))', $put(array($heading, $bound('__billing_name'), $sentence, $total)));

	// No heading: the block brings one. No details drawn: in front of the payment, in the payment heading's rank.
	pg_assert_contains('(' . lang('Billing Information') . ') ' . $place, $put(array($total, $bound('__billing_name'))));
	pg_assert_same('div(p(__cart_total) div(h4(' . lang('Billing Information') . ') ' . $place . ') div(h4(Pay)))', $put(array($total, $pay)));
	pg_assert_same('div(p(__cart_total))', $put(array($total)), 'neither: left to the purchase button');
}

function test_order_preview_widget_starters_take_the_billing_fields()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_preview_billing.php');
	pg_widget_load('starters');

	foreach (_pg_st_order_preview() as $starter) {
		$tree = order_preview_billing_node('div', array(), $starter['body']);
		pg_op_place_billing_fields($tree);
		$json = (string) json_encode($tree);

		pg_assert_same(1, substr_count($json, PG_ORDER_PREVIEW_BILLING_PLACE), $starter['key'] . ': one place');
		pg_assert_false((bool) preg_match('/__billing_/', $json), $starter['key'] . ': no detail is read out beside the fields');
	}
}

// The widget draws the block of order_preview_billing.php, after the values
// are filled in, so that nothing typed is read as a value name.
function test_order_preview_widget_draws_the_shared_billing_block()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_order_preview.php');

	pg_assert_contains("pg_order_preview_billing_into_layout(\$form->prepare(\$rendered), pg_order_preview_billing_html(\$d['billing_asked'], \$form, 'widget'))", $source);
	pg_assert_false((bool) preg_match('/name="billing_/', $source), 'no field of its own');
}
