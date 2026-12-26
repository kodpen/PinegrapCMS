<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * PayPal Express Checkout and Pay with iyzico are offered at the checkout
 * only with their keys stored (includes/fn/payments.php): the rule itself,
 * the doors that ask it, what Site Settings says of a method that is on
 * without its keys, and the script that names the chosen one on the purchase
 * buttons of the designed checkout forms.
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

// The config with every method switched on and made-up keys, less those named.
function payment_builtin_keys_test_config($without = array())
{
	return array_diff_key(array(
		'ECOMMERCE_CREDIT_DEBIT_CARD' => '1',
		'ECOMMERCE_OFFLINE_PAYMENT' => '1',
		'ECOMMERCE_PAYPAL_EXPRESS_CHECKOUT' => true,
		'ECOMMERCE_PAYPAL_EXPRESS_CHECKOUT_API_USERNAME' => 'made-up-user',
		'ECOMMERCE_PAYPAL_EXPRESS_CHECKOUT_API_PASSWORD' => 'made-up-password',
		'ECOMMERCE_PAYPAL_EXPRESS_CHECKOUT_API_SIGNATURE' => 'made-up-signature',
		'ECOMMERCE_PAY_WITH_IYZICO' => true,
		'ECOMMERCE_IYZIPAY_API_KEY' => 'made-up-key',
		'ECOMMERCE_IYZIPAY_SECRET_KEY' => 'made-up-secret',
	), array_flip($without));
}

function test_payment_builtin_method_is_offered_with_all_its_keys()
{
	foreach (pg_payment_builtin_methods() as $method) {
		pg_assert_true(pg_payment_builtin_offered($method, payment_builtin_keys_test_config()), $method);
		pg_assert_false(pg_payment_builtin_offered($method, array()), $method . ', nothing stored');
	}

	pg_assert_false(pg_payment_builtin_offered('PayTR', payment_builtin_keys_test_config()), 'no built-in method');
}

function test_payment_builtin_method_is_not_offered_when_a_key_is_missing()
{
	foreach (array('PayPal Express Checkout', 'Pay With Iyzico') as $method) {
		pg_assert_true(count(pg_payment_builtin_key_constants($method)) > 1, $method . ' names its keys');

		foreach (pg_payment_builtin_key_constants($method) as $constant) {
			$config = payment_builtin_keys_test_config(array($constant));
			pg_assert_false(pg_payment_builtin_offered($method, $config), $method . ' without ' . $constant);
			pg_assert_false(pg_payment_builtin_offered($method, array($constant => ' ') + $config), $method . ', a blank ' . $constant);
			pg_assert_true(pg_payment_builtin_offered($method, $config, false), $method . ', the switch alone');
		}
	}
}

// The iyzico card gateway is judged elsewhere.
function test_payment_builtin_card_and_offline_need_no_key()
{
	$config = array('ECOMMERCE_CREDIT_DEBIT_CARD' => '1', 'ECOMMERCE_OFFLINE_PAYMENT' => '1');

	pg_assert_true(pg_payment_builtin_offered('Credit/Debit Card', $config));
	pg_assert_true(pg_payment_builtin_offered('Offline Payment', $config));
}

// The names are the constants the code that pays with them reads.
function test_payment_builtin_keys_are_those_the_payment_uses()
{
	$submit = pg_test_read_source(PG_FUNCTIONS_DIR . '/submit_order.php');
	preg_match_all('/urlencode\((ECOMMERCE_PAYPAL_EXPRESS_CHECKOUT_API_\w+)\)/', $submit, $used);
	pg_assert_same(array_values(array_unique($used[1])), pg_payment_builtin_key_constants('PayPal Express Checkout'));

	preg_match_all('/ECOMMERCE_IYZIPAY_\w*KEY/', pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/payments/iyzico.php'), $used);
	pg_assert_same(array_values(array_unique($used[0])), pg_payment_builtin_key_constants('Pay With Iyzico'));
}

function test_payment_preview_opens_for_iyzico_only_beside_a_paypal_switched_on()
{
	$paypal_keys = pg_payment_builtin_key_constants('PayPal Express Checkout');
	$iyzico_keys = pg_payment_builtin_key_constants('Pay With Iyzico');

	pg_assert_true(pg_payment_preview_redirect_open(false, payment_builtin_keys_test_config()));
	pg_assert_false(pg_payment_preview_redirect_open(true, payment_builtin_keys_test_config()), 'a recurring order');
	pg_assert_true(pg_payment_preview_redirect_open(false, payment_builtin_keys_test_config($paypal_keys)), 'iyzico can pay, PayPal cannot');
	pg_assert_false(pg_payment_preview_redirect_open(false, payment_builtin_keys_test_config(array_merge($paypal_keys, $iyzico_keys))), 'neither can pay');
	pg_assert_false(pg_payment_preview_redirect_open(false, payment_builtin_keys_test_config(array('ECOMMERCE_PAYPAL_EXPRESS_CHECKOUT'))), 'iyzico alone');
}

function test_payment_doors_ask_for_the_keys_too()
{
	foreach (array('get_order_preview.php', 'get_express_order.php') as $file) {
		$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_same(0, preg_match('/\bECOMMERCE_(PAYPAL_EXPRESS_CHECKOUT|PAY_WITH_IYZICO)\b/', $source), $file . ' reads no switch alone');
		pg_assert_contains("pg_payment_builtin_offered('PayPal Express Checkout')", $source, $file);
	}

	foreach (pg_payment_builtin_switches() as $method => $on) {
		pg_assert_same(pg_payment_builtin_offered($method), $on, $method);
	}
}

// A process with both switches on and no key stored, then with the keys.
function test_payment_lists_leave_out_a_method_without_its_keys()
{
	foreach (array('without' => array(), 'with' => array('PayPal Express Checkout', 'Pay With Iyzico')) as $keys => $expected) {
		$constants = payment_builtin_keys_test_config($keys === 'without' ? array_merge(pg_payment_builtin_key_constants('PayPal Express Checkout'), pg_payment_builtin_key_constants('Pay With Iyzico')) : array());
		$constants = array('ECOMMERCE_CREDIT_DEBIT_CARD' => false, 'ECOMMERCE_OFFLINE_PAYMENT' => false) + $constants;
		$code = 'foreach (' . var_export($constants, true) . ' as $name => $value) { define($name, $value); }'
			. 'require ' . var_export(PG_FUNCTIONS_DIR . '/functions.php', true) . ';'
			. 'echo "@@", json_encode(array(array_keys(array_filter(pg_payment_builtin_switches())), array_keys(array_filter(pg_payment_builtin_switches(false, false)))));';
		$out = array();
		exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code) . ' 2>&1', $out);
		$answer = json_decode((string) substr(strstr(implode("\n", $out), '@@'), 2), true);
		pg_assert_same(array($expected, array('PayPal Express Checkout', 'Pay With Iyzico')), $answer, $keys . ' keys: ' . implode("\n", $out));
	}
}

function test_payment_settings_say_a_method_on_without_keys_is_not_offered()
{
	$on = array('ecommerce_paypal_express_checkout' => '1');
	$keys = array('ecommerce_paypal_express_checkout_api_username' => 'a', 'ecommerce_paypal_express_checkout_api_password' => 'b', 'ecommerce_paypal_express_checkout_api_signature' => 'c');

	pg_assert_contains('the checkout does not offer it', pg_payment_method_connection_html('paypal_express', $on));
	pg_assert_contains('the checkout does not offer it', pg_payment_method_connection_html('paypal_express', $on + $keys, false), 'keys that cannot be read');
	pg_assert_contains('cannot be switched on', pg_payment_method_connection_html('paypal_express', array()));
	pg_assert_contains('The keys are kept', pg_payment_method_connection_html('paypal_express', $on + $keys));

	$keys = array('ecommerce_iyzipay_api_key' => 'a', 'ecommerce_iyzipay_secret_key' => 'b');
	pg_assert_contains('the checkout does not offer it', pg_payment_pay_with_iyzico_connection_html(array(), true));
	pg_assert_contains('service=iyzico', pg_payment_pay_with_iyzico_connection_html(array(), true));
	pg_assert_contains('before you switch this payment method on', pg_payment_pay_with_iyzico_connection_html(array(), false));
	pg_assert_contains('The keys are kept', pg_payment_pay_with_iyzico_connection_html($keys, true));

	// The columns the card is drawn from hold the switch too.
	pg_assert_contains("'ecommerce_paypal_express_checkout' => \$ecommerce_paypal_express_checkout", pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/settings/commerce.php'));
}

// The script on a stand-in form: two buttons with words of their own.
function test_payment_button_script_names_the_service_and_gives_the_words_back()
{
	pg_assert_same('', pg_payment_button_script(array('Credit/Debit Card', 'PayTR'), 'f'), 'no method with a label');

	$script = pg_payment_button_script(array('Pay With Iyzico', 'PayPal Express Checkout'), 'pg-form');
	pg_assert_contains('Continue to iyzico', $script);
	pg_assert_true(strpos(pg_payment_button_script(array('PayPal Express Checkout'), 'f'), 'iyzico') === false, 'only what is offered');

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgbtn');
	file_put_contents($file, 'var picked = null, change = null, states = [];
function button(html) { return { tagName: "BUTTON", innerHTML: html, set textContent(t) { this.innerHTML = t; } }; }
var input = { tagName: "INPUT", value: "Pay" };
var buttons = [button("<i></i> Complete"), button("Order"), input];
var form = { querySelector: function () { return picked; }, querySelectorAll: function () { return buttons; }, addEventListener: function (n, f) { change = f; } };
var document = { getElementById: function (id) { return id === "pg-form" ? form : null; } }, window = { addEventListener: function () {} };
function state() { states.push(buttons.map(function (b) { return b.tagName === "INPUT" ? b.value : b.innerHTML; })); }
' . preg_replace('#</?script>#', '', $script) . '
state();
["Pay With Iyzico", "PayPal Express Checkout", "Offline Payment"].forEach(function (m) { picked = { value: m }; change({ target: { name: "payment_method" } }); state(); });
process.stdout.write(JSON.stringify(states));');
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out);
	unlink($file);

	$own = array('<i></i> Complete', 'Order', 'Pay');
	pg_assert_same(array($own, array_fill(0, 3, 'Continue to iyzico'), array_fill(0, 3, 'Continue to PayPal'), $own), json_decode(implode('', $out), true), implode("\n", $out));
}

function test_payment_designed_forms_print_the_button_script()
{
	foreach (array('widgets_cart.php', 'widgets_order_preview.php') as $file) {
		pg_assert_contains('pg_payment_button_script(', pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/' . $file), $file);
	}
}
