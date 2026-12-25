<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The five checkout pages of the starter site have layout files of their own
 * (data/backups/english_default/layouts). Each file's payment part is drawn
 * here with every payment method a store can connect: a method the page is
 * offered and its layout does not draw is one nobody can pay with.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Layout id => the script that hands it its values.
function starter_checkout_methods_test_layouts()
{
	return array(
		256  => 'get_express_order.php',
		476  => 'get_express_order.php',
		497  => 'get_express_order.php',
		101  => 'get_order_preview.php',
		1077 => 'get_order_preview.php',
	);
}

function starter_checkout_methods_test_source($file)
{
	return str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));
}

// Every method a store can switch on: the built-in ones, each redirect
// driver's and the customer's account.
function starter_checkout_methods_test_methods()
{
	return array_merge(pg_payment_method_values(), array('On Account'));
}

// The layout values that offer these methods, as the two scripts set them;
// null for a built-in method this list does not know.
function starter_checkout_methods_test_values($methods)
{
	$values = array(
		'payment' => true, 'gift_card_code' => false, 'store_credit' => array('show' => false, 'checked' => false, 'balance' => 0),
		'credit_debit_card' => false, 'card_verification_number_url' => '', 'surcharge_message' => false, 'surcharge_percentage' => 0,
		'paypal_express_checkout' => false, 'paypal_express_checkout_image_url' => '',
		'pay_with_iyzico' => false, 'pay_with_iyzico_image_url' => '',
		'payment_driver_methods' => array(), 'offline_payment' => false, 'offline_payment_label' => '', 'on_account' => null,
		'installment' => false, 'installment_table' => '', 'threedsecure' => false, 'threedsecure_required' => '', 'card_saved_text' => '',
		'number_of_payment_methods' => count($methods),
	);
	$drivers = pg_payment_driver_methods();

	foreach ($methods as $method) {
		if (isset($drivers[$method])) {
			$values['payment_driver_methods'][$method] = pg_payment_method_label($method);
		} elseif ($method === 'Credit/Debit Card') {
			$values['credit_debit_card'] = true;
		} elseif ($method === 'PayPal Express Checkout') {
			$values['paypal_express_checkout'] = true;
			$values['paypal_express_checkout_image_url'] = '/paypal.png';
		} elseif ($method === 'Pay With Iyzico') {
			$values['pay_with_iyzico'] = true;
			$values['pay_with_iyzico_image_url'] = '/iyzico.png';
		} elseif ($method === 'Offline Payment') {
			$values['offline_payment'] = true;
			$values['offline_payment_label'] = 'Bank transfer';
		} elseif ($method === 'On Account') {
			$values['on_account'] = array('value' => 'On Account', 'label' => 'On my account', 'note' => 'Credit: 5');
		} else {
			return null;
		}
	}

	return $values;
}

// The payment part of a layout, from its "if ($payment)" to the endif that
// closes it, drawn with these values.
function starter_checkout_methods_test_draw($id, $pg_test_values)
{
	$code = starter_checkout_methods_test_source('data/backups/english_default/layouts/' . $id . '.php');
	$start = strpos($code, '<?php if ($payment): ?>');
	$depth = 0;
	$part = '';

	foreach (token_get_all(substr($code, $start)) as $token) {
		$part .= is_array($token) ? $token[1] : $token;

		if (is_array($token) && ($token[0] === T_IF)) {
			$depth++;
		} elseif (is_array($token) && ($token[0] === T_ENDIF) && (--$depth === 0)) {
			break;
		}
	}

	extract($pg_test_values);
	ob_start();
	eval('?>' . $part . ' ?>');

	return ob_get_clean();
}

// The values of the radios in a drawn part.
function starter_checkout_methods_test_radios($html)
{
	preg_match_all('/<input type="radio" name="payment_method" value="([^"]*)">/', $html, $found);

	return array_map('html_entity_decode', $found[1]);
}

// Whether the page is ever offered the method: Pay with iyzico is no method
// of the express order pages, whose script hands no value for it.
function starter_checkout_methods_test_offered($script, $method)
{
	return ($method !== 'Pay With Iyzico')
		|| (strpos(starter_checkout_methods_test_source($script), "'pay_with_iyzico' =>") !== false);
}

function test_starter_checkout_every_layout_draws_every_method()
{
	$methods = starter_checkout_methods_test_methods();

	foreach (array('PayTR', 'PayPal Checkout', 'Pay With Iyzico') as $known) {
		pg_assert_contains($known, $methods);
	}

	foreach (starter_checkout_methods_test_layouts() as $id => $script) {
		$offered = array();

		foreach ($methods as $method) {
			if (!starter_checkout_methods_test_offered($script, $method)) {
				continue;
			}

			$offered[] = $method;
			$values = starter_checkout_methods_test_values(array($method));
			pg_assert_true($values !== null, $method . ': a new built-in method needs its markup in the five layouts and its values in this test');

			// Beside another method it is a radio.
			$values['number_of_payment_methods'] = 2;
			pg_assert_same(array($method), starter_checkout_methods_test_radios(starter_checkout_methods_test_draw($id, $values)), $id . ' beside another: ' . $method);

			// Alone it is a heading; the page posts it in its hidden field.
			$values['number_of_payment_methods'] = 1;
			$alone = starter_checkout_methods_test_draw($id, $values);
			pg_assert_same(array(), starter_checkout_methods_test_radios($alone), $id . ' alone: ' . $method);

			if (isset($values['payment_driver_methods'][$method])) {
				pg_assert_contains(h(pg_payment_method_label($method)), $alone, $id . ' names it: ' . $method);
			} elseif ($method === 'Pay With Iyzico') {
				pg_assert_contains('/iyzico.png', $alone, $id . ' shows its picture');
			}
		}

		// All together: each once, the drivers' before Offline Payment.
		$drawn = starter_checkout_methods_test_radios(starter_checkout_methods_test_draw($id, starter_checkout_methods_test_values($offered)));
		pg_assert_same(array(), array_diff($offered, $drawn), $id . ': all');
		pg_assert_same(count($offered), count($drawn), $id . ': each once');
		pg_assert_true(array_search('PayTR', $drawn, true) < array_search('Offline Payment', $drawn, true), $id . ': the order of the list');
	}
}

function test_starter_checkout_nothing_drawn_without_a_method()
{
	foreach (array_keys(starter_checkout_methods_test_layouts()) as $id) {
		$html = starter_checkout_methods_test_draw($id, starter_checkout_methods_test_values(array('Credit/Debit Card')));

		pg_assert_same(array(), starter_checkout_methods_test_radios($html), $id);
		pg_assert_false(strpos($html, 'iyzico.png'), $id);
		pg_assert_false(strpos($html, 'PayTR'), $id);
	}
}

function test_starter_checkout_row_is_escaped_in_both_looks()
{
	foreach (array(true, false) as $boxed) {
		$row = pg_payment_checkout_row_html('Pay "A"', 'A <b> & C', 2, $boxed);
		pg_assert_contains('value="Pay &quot;A&quot;"', $row);
		pg_assert_contains('A &lt;b&gt; &amp; C', $row);
		pg_assert_same($boxed, strpos($row, 'radio-option') !== false);

		$alone = pg_payment_checkout_row_html('Pay "A"', 'A <b> & C', 1, $boxed);
		pg_assert_contains('A &lt;b&gt; &amp; C', $alone);
		pg_assert_false(strpos($alone, '<input'));
	}
}

function test_starter_checkout_iyzico_names_its_button()
{
	foreach (array(101, 1077) as $id) {
		$code = starter_checkout_methods_test_source('data/backups/english_default/layouts/' . $id . '.php');

		pg_assert_same(substr_count($code, 'data-paypal-label='), substr_count($code, 'data-iyzico-label='), (string) $id);
	}
}
