<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the payment step of a designed form on the site
 * (includes/fn/form_payment_step.php) and the driver's browser part
 * (pg_payment_box()): which payment choices a form offers, the step's
 * markup for each choice, where the step goes in the form's tree, the
 * order's payment values, and what a driver's answer does to the record.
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
require_once(__DIR__ . '/helpers/php_run.php');

/* ---------------------------------------------------------------------------
   The payment choices
   --------------------------------------------------------------------------- */

function test_form_payment_methods_decide()
{
	pg_assert_same(
		array('Credit/Debit Card', 'PayTR', 'Offline Payment'),
		pg_form_payment_methods_decide(true, array('PayTR'), true, 1),
		'the hosted card, the redirect drivers, then offline payment');

	pg_assert_same(array('PayTR'), pg_form_payment_methods_decide(false, array('PayTR'), true, 0),
		'no hosted card driver: no card; the form does not allow offline payment');

	pg_assert_same(array(), pg_form_payment_methods_decide(false, array(), false, 1),
		'offline payment only when the store takes it too');

	pg_assert_same(array('Credit/Debit Card'), pg_form_payment_methods_decide(true, array('Credit/Debit Card', 'Offline Payment', ''), true, 0),
		'a built-in method among the driver methods is not offered twice');
}

/* ---------------------------------------------------------------------------
   The choices of a store, from its own settings
   --------------------------------------------------------------------------- */

// What the step and the checkout offer in stores set as given, each in a
// process of its own, as the settings are constants.
function _test_form_payment_store_choices($stores)
{
	$answers = array();

	foreach ($stores as $name => $store) {
		$answers[$name] = pg_test_php_run('$store = json_decode(' . var_export(json_encode($store), true) . ', true);
require $pg_dir . "/functions.php";
foreach ($store["config"] as $constant => $value) {
	define($constant, $value);
}
$steps = array();
foreach (array(1, 0) as $form_offline) {
	$steps[] = pg_form_payment_methods($form_offline);
}
echo json_encode(array("checkout" => pg_payment_checkout_methods(), "step" => $steps[0], "step_no_offline" => array_keys($steps[1]), "left_out" => pg_form_payment_left_out()));');
	}

	return $answers;
}

function _test_form_payment_store($config = array(), $without = array())
{
	return array('config' => array_diff_key($config + array(
		'BASE_CURRENCY_CODE' => 'TRY',
		'ECOMMERCE_CREDIT_DEBIT_CARD' => '0',
		'ECOMMERCE_OFFLINE_PAYMENT' => '0',
		'ECOMMERCE_PAYMENT_GATEWAY' => '',
		'ECOMMERCE_PAYPAL_EXPRESS_CHECKOUT' => false,
		'ECOMMERCE_PAY_WITH_IYZICO' => true,
		'ECOMMERCE_IYZIPAY_API_KEY' => 'made-up-key',
		'ECOMMERCE_IYZIPAY_SECRET_KEY' => 'made-up-secret',
	), array_flip($without)));
}

function test_form_payment_methods_of_a_store_with_pay_with_iyzico()
{
	$answers = _test_form_payment_store_choices(array(
		'iyzico alone'   => _test_form_payment_store(),
		'iyzico off'     => _test_form_payment_store(array('ECOMMERCE_PAY_WITH_IYZICO' => false)),
		'no api key'     => _test_form_payment_store(array(), array('ECOMMERCE_IYZIPAY_API_KEY')),
		'empty secret'   => _test_form_payment_store(array('ECOMMERCE_IYZIPAY_SECRET_KEY' => '')),
		'with offline'   => _test_form_payment_store(array('ECOMMERCE_OFFLINE_PAYMENT' => '1')),
		'with Stripe'    => _test_form_payment_store(array('ECOMMERCE_CREDIT_DEBIT_CARD' => '1', 'ECOMMERCE_PAYMENT_GATEWAY' => 'Stripe PaymentIntents')),
		'raw card'       => _test_form_payment_store(array('ECOMMERCE_CREDIT_DEBIT_CARD' => '1', 'ECOMMERCE_PAYMENT_GATEWAY' => 'Iyzipay')),
		'offline alone'  => _test_form_payment_store(array('ECOMMERCE_PAY_WITH_IYZICO' => false, 'ECOMMERCE_OFFLINE_PAYMENT' => '1')),
	));

	if ($answers['iyzico alone'] === null) {
		return;
	}

	$expected = array(
		'iyzico alone'  => array(array('Pay With Iyzico'), array('Pay With Iyzico')),
		'iyzico off'    => array(array(), array()),
		'no api key'    => array(array(), array()),
		'empty secret'  => array(array(), array()),
		'with offline'  => array(array('Pay With Iyzico', 'Offline Payment'), array('Pay With Iyzico')),
		'with Stripe'   => array(array('Credit/Debit Card', 'Pay With Iyzico'), array('Credit/Debit Card', 'Pay With Iyzico')),
		'raw card'      => array(array('Pay With Iyzico'), array('Pay With Iyzico')),
		'offline alone' => array(array('Offline Payment'), array()),
	);

	foreach ($expected as $name => $methods) {
		pg_assert_same($methods, array(array_keys($answers[$name]['step'] ?? array('error')), $answers[$name]['step_no_offline'] ?? $answers[$name]), $name);
	}

	pg_assert_same('Pay with iyzico', $answers['iyzico alone']['step']['Pay With Iyzico'] ?? '', 'its name on the step');
}

// Whatever the checkout offers and the step does not stands in one list with
// its reason.
function test_form_payment_methods_leave_out_only_what_is_listed()
{
	$answers = _test_form_payment_store_choices(array('everything on' => _test_form_payment_store(array(
		'ECOMMERCE_CREDIT_DEBIT_CARD' => '1',
		'ECOMMERCE_PAYMENT_GATEWAY' => 'Iyzipay',
		'ECOMMERCE_OFFLINE_PAYMENT' => '1',
		'ECOMMERCE_PAYPAL_EXPRESS_CHECKOUT' => true,
		'ECOMMERCE_PAYPAL_EXPRESS_CHECKOUT_API_USERNAME' => 'made-up-user',
		'ECOMMERCE_PAYPAL_EXPRESS_CHECKOUT_API_PASSWORD' => 'made-up-password',
		'ECOMMERCE_PAYPAL_EXPRESS_CHECKOUT_API_SIGNATURE' => 'made-up-signature',
	))));
	$answer = $answers['everything on'];

	if ($answer === null) {
		return;
	}

	pg_assert_same(array('Credit/Debit Card', 'PayPal Express Checkout', 'Pay With Iyzico', 'Offline Payment'), $answer['checkout'] ?? $answer, 'the checkout offers all four');
	pg_assert_same(array('Credit/Debit Card', 'PayPal Express Checkout'), array_values(array_diff($answer['checkout'] ?? array(), array_keys($answer['step'] ?? array()))), 'what the step leaves out');
	pg_assert_same(array('Credit/Debit Card', 'PayPal Express Checkout'), array_keys($answer['left_out'] ?? array()), 'the list names them');

	foreach ($answer['left_out'] ?? array() as $method => $reason) {
		pg_assert_true(strlen($reason) > 20, $method . ' has its reason');
	}
}

/* ---------------------------------------------------------------------------
   The step's markup
   --------------------------------------------------------------------------- */

function _test_form_payment_view($extra = array())
{
	return array_merge(array(
		'amount'  => '₺150,00',
		'methods' => array('Credit/Debit Card' => 'Credit/Debit Card'),
		'chosen'  => '',
		'box'     => '<div data-pg-payment-hosted="{}"></div>',
		'error'   => '',
	), $extra);
}

function test_form_payment_step_html_single_card()
{
	$html = pg_form_payment_step_html(_test_form_payment_view());

	pg_assert_contains('data-pg-cf-payment', $html, 'the step is marked');
	pg_assert_contains('₺150,00', $html, 'the amount line');
	pg_assert_contains('<input type="hidden" name="payment_method" value="Credit/Debit Card">', $html, 'one choice is posted as a hidden value');
	pg_assert_false(strpos($html, 'type="radio"') !== false, 'no radio for a single choice');
	pg_assert_contains('data-pg-payment-hosted', $html, 'the card box is printed');
}

function test_form_payment_step_html_several_choices()
{
	$html = pg_form_payment_step_html(_test_form_payment_view(array(
		'methods' => array('Credit/Debit Card' => 'Card', 'PayTR' => 'PayTR <b>', 'Offline Payment' => 'Offline'),
		'chosen'  => 'PayTR',
	)));

	pg_assert_same(3, substr_count($html, 'type="radio" name="payment_method"'), 'one radio per choice');
	pg_assert_contains('value="PayTR" required checked', $html, 'the posted choice stays chosen');
	pg_assert_contains('PayTR &lt;b&gt;', $html, 'labels are escaped');
	pg_assert_contains('data-pg-payment-hosted', $html, 'the card box is printed beside the choices');
}

function test_form_payment_step_html_redirect_and_offline_only()
{
	$html = pg_form_payment_step_html(_test_form_payment_view(array(
		'methods' => array('PayTR' => 'PayTR', 'Offline Payment' => 'Offline'),
		'box'     => '<div data-pg-payment-hosted="{}"></div>',
	)));

	pg_assert_false(strpos($html, 'data-pg-payment-hosted') !== false, 'no card choice: no card box');
	pg_assert_same(2, substr_count($html, 'type="radio"'), 'two choices');
	pg_assert_contains('data-pg-cf-offline', $html, 'offline payment says what follows');
}

function test_form_payment_step_html_none_and_error()
{
	$html = pg_form_payment_step_html(_test_form_payment_view(array('methods' => array(), 'error' => 'Card <declined>')));

	pg_assert_contains('alert-warning', $html, 'no choice: the visitor is told payment is not available');
	pg_assert_false(strpos($html, 'name="payment_method"') !== false, 'nothing to post');
	pg_assert_contains('Card &lt;declined&gt;', $html, 'the driver\'s reason, escaped');
}

/* ---------------------------------------------------------------------------
   Where the step goes
   --------------------------------------------------------------------------- */

function _test_form_payment_submit()
{
	return array('type' => 'semantic', 'children' => array(), 'props' => array(
		'tag' => 'button', 'text' => 'Send', '_attrs' => array(array('name' => 'type', 'value' => 'submit'))));
}

function _test_form_payment_input($name)
{
	return array('type' => 'semantic', 'children' => array(), 'props' => array(
		'tag' => 'input', '_attrs' => array(array('name' => 'name', 'value' => $name))));
}

function _test_form_payment_break($title)
{
	return array('type' => 'semantic', 'children' => array(), 'props' => array(
		'tag' => 'div', 'text' => $title, '_bindings' => array('section' => 'form_step')));
}

function test_form_payment_insert_before_submit()
{
	$captcha = array('type' => 'semantic', 'children' => array(), 'props' => array('tag' => 'div', '_bindings' => array('section' => 'captcha')));
	$tree = array('type' => 'semantic', 'props' => array('tag' => 'div'), 'children' => array(
		_test_form_payment_input('name'), $captcha, _test_form_payment_submit()));

	pg_assert_true(pg_cf_insert_payment_step($tree, '<p>pay</p>', 'Payment'), 'inserted');
	pg_assert_same(4, count($tree['children']), 'one node added, no break in an unstepped form');
	pg_assert_same('<p>pay</p>', $tree['children'][1]['props']['html'], 'before the CAPTCHA that stands before the submit');
}

function test_form_payment_insert_as_last_step()
{
	$row = array('type' => 'semantic', 'props' => array('tag' => 'div', 'cssClass' => 'row'), 'children' => array(_test_form_payment_submit()));
	$tree = array('type' => 'semantic', 'props' => array('tag' => 'div'), 'children' => array(
		_test_form_payment_break('One'), _test_form_payment_input('a'),
		_test_form_payment_break('Two'), _test_form_payment_input('b'), $row));

	pg_cf_insert_payment_step($tree, '<p>pay</p>', 'Payment');
	pg_assert_same(7, count($tree['children']), 'a break and the step added to the stepped container');
	pg_assert_true(pg_cf_is_step_break($tree['children'][4]), 'a step break before the payment');
	pg_assert_same('Payment', $tree['children'][4]['props']['text'], 'titled');
	pg_assert_same('<p>pay</p>', $tree['children'][5]['props']['html'], 'the payment, then the row holding the submit');

	pg_assert_same(3, pg_cf_apply_steps($tree), 'the payment is a step of its own, the last');
}

function test_form_payment_insert_without_submit()
{
	$tree = array('type' => 'semantic', 'props' => array('tag' => 'div'), 'children' => array(_test_form_payment_input('a')));

	pg_assert_true(pg_cf_insert_payment_step($tree, '<p>pay</p>', 'Payment'), 'inserted');
	pg_assert_same('<p>pay</p>', $tree['children'][1]['props']['html'], 'at the end of the form');
}

/* ---------------------------------------------------------------------------
   The order's payment values and the driver's answer
   --------------------------------------------------------------------------- */

function test_form_payment_settle_query()
{
	$query = pg_form_payment_settle_query(12, 'Credit/Debit Card', 'pi_1', 15000);

	pg_assert_contains("WHERE id = ? AND status = 'incomplete'", $query['sql'], 'only an incomplete order');
	pg_assert_same(array('Credit/Debit Card', 'pi_1', '15000', '15000', '12'), $query['params'], 'method, payment id, subtotal and total');
	pg_assert_same(null, pg_form_payment_settle_query(0, 'Offline Payment', '', 100), 'no order: nothing');
}

function test_form_payment_answer_outcome()
{
	$ok = function ($status, $extra = array()) {
		return array_merge(array('success' => true, 'status' => $status, 'error' => '', 'html' => '', 'redirect_url' => ''), $extra);
	};

	pg_assert_same('complete', pg_form_payment_answer_outcome($ok('paid'))['outcome'], 'paid completes the order');
	pg_assert_same('complete', pg_form_payment_answer_outcome($ok('authorized'))['outcome'], 'authorized completes it');
	pg_assert_same('complete', pg_form_payment_answer_outcome($ok('pending'))['outcome'], 'pending completes it, unpaid');
	pg_assert_same('redirect', pg_form_payment_answer_outcome($ok('redirect', array('redirect_url' => 'https://x.test/3ds')))['outcome'], '3-D Secure page');

	$failed = pg_form_payment_answer_outcome(array('success' => false, 'status' => '', 'error' => 'The card was declined.'));
	pg_assert_same('failed', $failed['outcome'], 'a refusal');
	pg_assert_same('The card was declined.', $failed['error'], 'the driver\'s reason');

	$blank = pg_form_payment_answer_outcome(array('success' => false, 'status' => '', 'error' => ''));
	pg_assert_true($blank['error'] !== '', 'a refusal without words still says something');
}

function test_form_payment_resent()
{
	$sent = array('issued' => '1764400000.0123456789abcdef0123456789abcdef', 'reference_code' => 'ABC', 'send_to' => '/form');

	pg_assert_true(pg_form_payment_resent($sent, '1764400000.0123456789abcdef0123456789abcdef'), 'the same drawn form sent again is the submission already saved');
	pg_assert_false(pg_form_payment_resent($sent, '1764400099.0123456789abcdef0123456789abcdef'), 'a form drawn again is a new submission');
	pg_assert_false(pg_form_payment_resent($sent, ''), 'a form without the drawn time is never matched');
	pg_assert_false(pg_form_payment_resent(array('issued' => ''), ''), 'no stamp kept, none posted: no match');
	pg_assert_false(pg_form_payment_resent(null, '1764400000.0123456789abcdef0123456789abcdef'), 'nothing sent from this form yet');
	pg_assert_false(pg_form_payment_resent($sent, array('1764400000.0123456789abcdef0123456789abcdef')), 'a list is no stamp');
}

/* ---------------------------------------------------------------------------
   The driver's browser part
   --------------------------------------------------------------------------- */

function test_payment_box_from_prepare()
{
	$definition = array('csp' => array('script-src' => array('https://js.stripe.com')));
	$prepare = array('success' => true, 'client' => array('script' => 'https://js.stripe.com/v3/', 'publishable_key' => 'pk_test_1'));
	$html = pg_payment_box('stripe', $prepare, $definition);

	pg_assert_contains('data-pg-payment-hosted=', $html, 'the box the script mounts');
	pg_assert_contains('pk_test_1', $html, 'the public values');
	pg_assert_contains('<input type="hidden" name="payment_token" value="">', $html, 'the token input');
	pg_assert_contains('<script src="https://js.stripe.com/v3/"></script>', $html, 'the service\'s script');
	pg_assert_contains('payment_hosted', $html, 'the site\'s script');

	$foreign = pg_payment_box('stripe', array('success' => true, 'client' => array('script' => 'https://evil.test/x.js')), $definition);
	pg_assert_contains('alert-warning', $foreign, 'a script from a host the driver does not list is refused');
	pg_assert_false(strpos($foreign, '<script') !== false, 'and not loaded');

	$failed = pg_payment_box('stripe', array('success' => false, 'client' => array()), $definition);
	pg_assert_contains('alert-warning', $failed, 'a failed prepare: not available');
}

/* ---------------------------------------------------------------------------
   The wiring
   --------------------------------------------------------------------------- */

function test_form_payment_wiring()
{
	$form = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/custom_form.php');
	$return = strpos($form, 'pg_form_payment_return(');
	pg_assert_true(($return !== false) && ($return < strpos($form, 'validate_token_field();')), 'the return is taken before the token check');
	pg_assert_contains('pg_form_payment_retry(', $form, 'the payment alone posts back here');
	pg_assert_contains("'fee_owed'                      => (\$form_fee !== null),", $form, 'no e-mail for a record that owes a fee');
	$failed = strpos($form, '    if (!$quiz_passed) {' . "\n" . '        $quiz_notice = ');
	pg_assert_true($failed !== false, 'a quiz that was not passed goes back to the form');
	pg_assert_true(strpos($form, 'pg_form_payment_start(') < $failed, 'charged before the confirmation');

	$widgets = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php');
	pg_assert_contains("pg_cf_insert_payment_step(\$tree_decoded, pg_form_payment_ruled(\$cf_payment['html'], \$form_page_id, pg_cf_field_map(\$form_page_id)), lang('Payment'))", $widgets, 'the renderer draws the step');
	pg_assert_true(strpos($widgets, 'pg_cf_insert_payment_step(') < strpos($widgets, '$cf_steps = pg_cf_apply_steps('), 'before the steps are cut');

	$step = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/form_payment_step.php');
	$cookie = strpos($step, 'pg_session_cookie_allow_cross_site();');
	pg_assert_true(($cookie !== false) && ($cookie < strpos($step, 'pg_payment_call($key, \'authorize\'')), 'the session cookie is re-issued for a gateway that posts back cross-site before the visitor is sent there');
	$resent = strpos($step, 'if (pg_form_payment_resent(');
	pg_assert_true(($resent !== false) && ($resent < strpos($step, '$fee = pg_form_fee_unasked($settings, $fields, $answers, $hidden)')), 'a form sent twice is caught before anything is stored');
	pg_assert_contains("\$_SESSION['software']['form_payment_sent'][(int) \$page_id] = array(", $step, 'the submission charged is kept for the check');

	$completion = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/order_completion.php');
	pg_assert_contains("\$paid_in_full = ((int) (\$values['paid_at'] ?? 0) > 0) && (\$gift_card_short <= 0);", $completion, 'paid in full: paid_at and nothing the gift cards left unpaid');
	pg_assert_contains("if (pg_order_nothing_owed(\$values, \$gift_card_short)) {\n        pg_form_payment_mark_paid(\$order_id);", $completion, 'an offline completion leaves the record unpaid');
}

// The fee order's billing contact: the contact's business address, or its
// home address when the form filled that one; the phone likewise.
function test_form_payment_contact_address()
{
	$business = pg_form_payment_contact(array('id' => '5', 'first_name' => 'Ada', 'business_address_1' => 'Work St 1', 'business_city' => 'Izmir',
		'business_country' => 'TR', 'home_address_1' => 'Home St 2', 'home_city' => 'Ankara', 'home_country' => 'TR'), 'a@example.com', 3);
	pg_assert_same(array('Work St 1', 'Izmir', 'TR'), array($business['address_1'], $business['city'], $business['country']), 'the business address first');
	pg_assert_same(5, $business['contact_id'], 'the contact');
	pg_assert_same('a@example.com', $business['email_address'], 'the submitter address when the contact has none');

	$home = pg_form_payment_contact(array('id' => 5, 'home_address_1' => 'Home St 2', 'home_address_2' => 'Flat 3', 'home_city' => 'Ankara',
		'home_state' => 'Cankaya', 'home_zip_code' => '06000', 'home_country' => 'TR', 'home_phone' => '555'), '', 0);
	pg_assert_same(array('Home St 2', 'Flat 3', 'Ankara', 'Cankaya', '06000', 'TR', '555'),
		array($home['address_1'], $home['address_2'], $home['city'], $home['state'], $home['zip_code'], $home['country'], $home['phone_number']),
		'a form that filled the home address bills to it');

	$mixed = pg_form_payment_contact(array('business_country' => 'DE', 'home_address_1' => 'Home St 2', 'home_city' => 'Ankara', 'home_country' => 'TR'), '', 0);
	pg_assert_same(array('Home St 2', 'Ankara', 'TR'), array($mixed['address_1'], $mixed['city'], $mixed['country']), 'one address whole, never parts of both');

	$none = pg_form_payment_contact(null, 'b@example.com', 0);
	pg_assert_same(array('', '', ''), array($none['address_1'], $none['city'], $none['country']), 'no contact: no address');
}

// The payment service's return address opened again after the payment: the
// paid form's confirmation, for that service's return alone.
function test_form_payment_paid_return()
{
	$paid = array('mode' => 'paypal_return', 'url' => 'https://shop.test/enrol?12_confirmation=true');
	pg_assert_same($paid['url'], pg_form_payment_paid_url($paid, 'paypal_return'), 'the confirmation again');
	pg_assert_same('', pg_form_payment_paid_url($paid, 'stripe_return'), 'not for another service');
	pg_assert_same('', pg_form_payment_paid_url($paid, ''), 'not without a return mode');
	pg_assert_same('', pg_form_payment_paid_url(null, 'paypal_return'), 'nothing was paid in this visit');
	pg_assert_same('', pg_form_payment_paid_url(array('mode' => '', 'url' => 'https://shop.test/'), ''), 'a payment without a return');

	$step = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/form_payment_step.php');
	$return = substr($step, (int) strpos($step, 'function pg_form_payment_return('), 1600);
	$asked = strpos($return, 'pg_form_payment_paid_url(');
	pg_assert_true(($asked !== false) && ($asked < strpos($return, 'The payment could not be found.')), 'asked before the payment is called unknown');
	pg_assert_contains("\$_SESSION['software']['form_payment_paid'][(int) \$page_id] = array(", $step, 'kept when the open payment is forgotten');
}

/* ---------------------------------------------------------------------------
   What a method needs of the buyer (form_payment_buyer.php)
   --------------------------------------------------------------------------- */

function _test_form_payment_places()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_payment_buyer.php');
	pg_widget_load('shipping_address');

	return array(
		'states'  => array('TR' => array(array('34', 'İstanbul'), array('35', 'İzmir')), 'US' => array(array('NY', 'New York'))),
		'zip'     => array('US'),
		'codes'   => array('TR', 'US', 'AE'),
		'default' => 'TR',
	);
}

function _test_form_payment_order($columns = array())
{
	return $columns + array('id' => '7', 'user_id' => '0', 'billing_first_name' => 'Ayşe', 'billing_last_name' => 'Kaya', 'billing_email_address' => 'ayse@example.com',
		'billing_address_1' => 'Moda 1', 'billing_city' => 'Kadıköy', 'billing_country' => 'TR', 'billing_state' => '34', 'billing_zip_code' => '');
}

function test_form_payment_missing_fields_of_an_order()
{
	$places = _test_form_payment_places();
	$missing = function ($columns, $method = 'Pay With Iyzico') use ($places) {
		return pg_form_payment_missing($method, _test_form_payment_order($columns), $places);
	};

	pg_assert_same(array(), $missing(array()), 'a whole address in Turkey, which asks for no zip code');
	pg_assert_same(array('last_name'), $missing(array('billing_last_name' => ' ')), 'a name of one word');
	pg_assert_same(array('state'), $missing(array('billing_state' => '')), 'a country with states');
	pg_assert_same(array(), $missing(array('billing_country' => 'AE', 'billing_state' => '')), 'a country without states or zip codes');
	pg_assert_same(array('zip_code'), $missing(array('billing_country' => 'US')), 'a country that asks for a zip code');
	pg_assert_same(array('address_1', 'city', 'country'), $missing(array('billing_address_1' => '', 'billing_city' => '', 'billing_country' => '', 'billing_state' => '')),
		'a deposit order: the state is known to be needed once a country is picked');
	pg_assert_same(array(), $missing(array('billing_address_1' => ''), 'PayPal Checkout'), 'a method that needs nothing');
	pg_assert_same(array('address_1', 'city', 'country', 'state', 'zip_code'), pg_form_payment_asked('Pay With Iyzico',
		_test_form_payment_order(array('billing_address_1' => '', 'billing_city' => '', 'billing_country' => '', 'billing_state' => '')), $places),
		'the state and the zip code are drawn beside the country');
}

function test_form_payment_buyer_read_checks_as_the_checkout_does()
{
	$places = _test_form_payment_places();
	$bare = _test_form_payment_order(array('billing_last_name' => '', 'billing_address_1' => '', 'billing_city' => '', 'billing_country' => '', 'billing_state' => ''));
	$typed = array('billing_last_name' => 'Kaya', 'billing_address_1' => ' Moda 1 ', 'billing_city' => 'Kadıköy', 'billing_country' => 'TR', 'billing_state' => '34');
	$read = function ($posted, $order = null) use ($places, $bare) {
		$form = new liveform('payment_buyer_test', 1);
		$form->remove_form();
		$values = pg_form_payment_buyer_read($form, 'Pay With Iyzico', $order ?? $bare, $places, $posted);
		$errors = array_keys($form->field_error_texts());
		$form->remove_form();

		return array($values, $errors);
	};

	pg_assert_same(array(array('billing_last_name' => 'Kaya', 'billing_address_1' => 'Moda 1', 'billing_city' => 'Kadıköy', 'billing_country' => 'TR', 'billing_state' => '34'), array()),
		$read($typed), 'the missing fields, trimmed; the zip code Turkey does not ask for stays out');
	pg_assert_same(array('billing_last_name', 'billing_address_1', 'billing_city', 'billing_country'), $read(array())[1], 'nothing typed');
	pg_assert_same(array('billing_country'), $read(array('billing_country' => 'XX') + $typed)[1], 'a country the site does not list');
	pg_assert_same(array('billing_state', 'billing_zip_code'), $read(array('billing_country' => 'US') + $typed)[1], 'the state of another country, and a zip code');
	pg_assert_same(array(), $read(array('billing_country' => 'AE', 'billing_state' => '') + $typed)[1], 'no state asked');
	pg_assert_same(array('billing_address_1'), $read(array('billing_address_1' => str_repeat('a', 300)) + $typed)[1], 'longer than its column');
	pg_assert_same(array('billing_address_1'), $read(array('billing_address_1' => array('x')) + $typed)[1], 'a list is no text');
	pg_assert_same(array('billing_email_address'), $read(array('billing_email_address' => 'nobody'), _test_form_payment_order(array('billing_email_address' => '')))[1], 'a wrong e-mail address');
	pg_assert_same(array(array('billing_last_name' => 'Kaya'), array()),
		$read(array('billing_first_name' => 'Other', 'billing_email_address' => 'other@example.com') + $typed, _test_form_payment_order(array('billing_last_name' => '')))
		, 'what the order holds is not changed by a posted field');
}

function test_form_payment_buyer_is_asked_before_the_service()
{
	foreach (array('pg_form_payment_charge', 'pg_booking_pay_charge') as $function) {
		$source = pg_test_function_source($function);
		$ask = strpos($source, 'pg_form_payment_buyer_ask($method, $order)');

		pg_assert_true(($ask !== false) && ($ask < strpos($source, "'authorize'")) && ($ask > strpos($source, 'pg_form_payment_earlier(')),
			$function . '(): after the payment made before is asked about, before the new one starts');
	}
}

function test_form_payment_buyer_fields_drawn()
{
	$places = _test_form_payment_places();
	$draw = function ($methods, $columns) use ($places) {
		return pg_form_payment_buyer_html(array_combine($methods, $methods), _test_form_payment_order($columns), 'pay-form', $places)['html'];
	};
	$iyzico = 'Pay With Iyzico';

	pg_assert_same('', $draw(array($iyzico), array()), 'nothing is missing');
	pg_assert_same('', $draw(array('PayPal Checkout', 'Offline Payment'), array('billing_last_name' => '')), 'no method that needs it');

	$alone = $draw(array($iyzico), array('billing_last_name' => ''));
	pg_assert_contains('name="billing_last_name"', $alone);
	pg_assert_contains(' required', $alone, 'the only way to pay');
	pg_assert_same(1, substr_count($alone, 'class="form-label'), 'the missing field alone');
	pg_assert_false(strpos($alone, '<script') !== false);

	$beside = $draw(array($iyzico, 'Offline Payment'), array('billing_last_name' => ''));
	pg_assert_false(strpos(substr($beside, 0, (int) strpos($beside, '<script')), ' required') !== false, 'without scripts another method can still be sent');
	pg_assert_contains('[data-pg-pay-must]', $beside);
}

// A typed e-mail address never brings a customer's address with it.
function test_form_payment_buyer_starts_with_the_signed_in_customer_alone()
{
	_test_form_payment_places();
	$form = new liveform('payment_buyer_test', 2);
	$form->remove_form();
	pg_assert_same(array(), pg_form_payment_buyer_start($form, _test_form_payment_order(array('user_id' => '75'))), 'a visitor who is not signed in');

	$source = pg_test_function_source('pg_form_payment_buyer_start');
	pg_assert_contains("(int) (\$order['user_id'] ?? 0) !== \$user_id", $source, "the order is the customer's own");
	pg_assert_false(strpos($source, 'email_address =') !== false);
}

// PayTR is told the payer's name, address and phone number in one request;
// it takes no zip code.
function test_form_payment_paytr_asks_for_its_own_fields()
{
	$places = _test_form_payment_places();
	$order = function ($columns = array()) {
		return _test_form_payment_order($columns + array('billing_phone_number' => '0216 000 00 00'));
	};
	$nowhere = array('billing_address_1' => '', 'billing_city' => '', 'billing_country' => '', 'billing_state' => '');

	pg_assert_same(array(), pg_form_payment_missing('PayTR', $order(), $places), 'a whole order');
	pg_assert_same(array('phone_number'), pg_form_payment_missing('PayTR', $order(array('billing_phone_number' => '')), $places));
	pg_assert_same(array(), pg_form_payment_missing('PayTR', $order(array('billing_country' => 'US', 'billing_state' => 'NY')), $places), 'no zip code');
	pg_assert_same(array('address_1', 'city', 'country', 'state'), pg_form_payment_asked('PayTR', $order($nowhere), $places));

	$draw = function ($methods, $columns) use ($places, $order) {
		return pg_form_payment_buyer_html(array_combine($methods, $methods), $order($columns), 'pay-form', $places)['html'];
	};
	pg_assert_contains('name="billing_phone_number"', $draw(array('PayTR'), array('billing_phone_number' => '')));
	pg_assert_false(strpos($draw(array('PayTR', 'Offline Payment'), array('billing_phone_number' => '')), 'data-pg-pay-for="') !== false, 'one method: every field is its own');

	// Beside iyzico each is asked for its own fields alone.
	$both = $draw(array('Pay With Iyzico', 'PayTR'), array('billing_phone_number' => '', 'billing_last_name' => ''));
	pg_assert_same(1, substr_count($both, ' data-pg-pay-for="PayTR"'), 'the phone number is PayTR\'s');
	pg_assert_same(1, substr_count($both, 'data-pg-pay-for="'), 'the last name is both\'s');

	// A way with nothing left to ask stands under no heading.
	$one = $draw(array('Pay With Iyzico', 'PayTR'), array('billing_country' => 'US', 'billing_state' => 'NY'));
	pg_assert_contains('var m=["Pay With Iyzico"];', $one);
	pg_assert_false(strpos($one, 'PayTR') !== false, 'the zip code is iyzico\'s alone');
	pg_assert_false(strpos($one, 'data-pg-addr-label') !== false, 'no country box: the label follows nothing');
	$british = array('zip' => array('GB')) + $places;
	pg_assert_contains('>Postcode ', pg_form_payment_buyer_html(array('Pay With Iyzico' => 'Pay With Iyzico'),
		$order(array('billing_country' => 'GB', 'billing_state' => '')), 'pay-form', $british)['html'], 'a British order');
}

// The step's order has a currency of its own, whatever the visitor's cart is in.
function test_form_payment_methods_follow_the_currency_of_their_own_order()
{
	$answer = pg_test_php_run('require $pg_dir . "/functions.php";
foreach (array("BASE_CURRENCY_CODE" => "TRY", "ECOMMERCE_PAY_WITH_IYZICO" => true, "ECOMMERCE_IYZIPAY_API_KEY" => "made-up", "ECOMMERCE_IYZIPAY_SECRET_KEY" => "made-up") as $constant => $value) {
	define($constant, $value);
}
$iyzico = array("Pay With Iyzico");
echo json_encode(array(
	"a cart in SEK" => pg_payment_order_currency_methods($iyzico, array("charged_currency" => "SEK")),
	"a deposit" => pg_payment_order_currency_methods($iyzico, array("charged_currency" => "")),
	"no cart" => pg_payment_order_currency_methods($iyzico),
));');

	if ($answer !== null) {
		pg_assert_same(array('a cart in SEK' => array(), 'a deposit' => array('Pay With Iyzico'), 'no cart' => array('Pay With Iyzico')), $answer);
	}

	pg_assert_contains("pg_payment_checkout_methods(array('order' => \$order))", pg_test_function_source('pg_form_payment_methods'), 'the step names its order');
	pg_assert_contains("\$order['order'] ?? null", pg_test_function_source('pg_payment_checkout_methods'), 'the checkout goes on with the cart');

	foreach (array('pg_form_payment_retry_html', 'pg_form_payment_charge', 'pg_booking_pay_html', 'pg_booking_pay_charge') as $function) {
		pg_assert_same(1, preg_match('/pg_form_payment_methods\(\$order\[\'offline_payment_allowed\'\](?: \?\? 0)?, \$order\)/', pg_test_function_source($function)), $function . '()');
	}
}

// A service whose own message completes the order leads the visitor back to
// the form or the booking, not to the shop's pages.
function test_form_payment_way_back_of_a_service_that_finishes_nothing()
{
	_test_form_payment_places();
	pg_assert_same('', pg_form_payment_back_mode(''), 'offline payment');
	pg_assert_same('pay_with_iyzico_return', pg_form_payment_back_mode('pay_with_iyzico'));
	pg_assert_same('payment_back', pg_form_payment_back_mode('paytr'));
	pg_assert_false(pg_payment_is_return_mode('payment_back'), 'no return of the checkout');

	pg_assert_true(pg_payment_load('paytr'));
	$page = 'https://shop.example.com/pinegrap/custom_form.php?mode=payment_back&page_id=5';
	pg_assert_same(array('ok_url' => $page, 'fail_url' => $page), pg_payment_paytr_return_urls(array('basket_id' => 'booking-12', 'return_url' => $page)));

	foreach (array('pg_form_payment_return', 'pg_booking_pay_return') as $function) {
		$source = pg_test_function_source($function);
		$stop = strpos($source, "pg_payment_can(\$key, 'complete')");
		pg_assert_true(($stop !== false) && ($stop < strpos($source, "'complete', array(\$order")), $function . '(): nothing to complete');
	}

	foreach (array('booking_slots.php', 'custom_form.php') as $file) {
		pg_assert_contains("\$_GET['mode'] === 'payment_back'", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}
}

// "If you have just paid" stands over a payment nobody has the result of, not
// beside the service's own refusal of it.
function test_form_payment_may_be_paid_note()
{
	$order = array('transaction_id' => 'pi_1');
	$refused = pg_payment_answer('complete', array('success' => false, 'error' => 'Your card could not be verified.'));
	$unanswered = pg_payment_answer('complete', array('success' => false, 'unclear' => true, 'error' => 'No answer', 'state' => array('payment_intent' => 'pi_1')));
	$waiting = pg_payment_answer('complete', array('success' => false, 'error' => 'Session could not be verified.', 'state' => array('a' => 1)));

	pg_assert_true(pg_form_payment_may_be_paid($order, array()), 'sent away, no result');
	pg_assert_false(pg_form_payment_may_be_paid(array('transaction_id' => ''), array()), 'never sent away');
	pg_assert_same('pi_1', pg_form_payment_refused_id($order, $refused));
	pg_assert_false(pg_form_payment_may_be_paid($order, array('refused' => pg_form_payment_refused_id($order, $refused))), 'refused');
	pg_assert_true(pg_form_payment_may_be_paid($order, array('refused' => pg_form_payment_refused_id($order, $unanswered))), 'no answer');
	pg_assert_true(pg_form_payment_may_be_paid($order, array('refused' => pg_form_payment_refused_id($order, $waiting))), 'the wait goes on');
	pg_assert_true(pg_form_payment_may_be_paid(array('transaction_id' => 'pi_2'), array('refused' => 'pi_1')), 'another payment since');

	// The form's fee and the booking's deposit both ask.
	foreach (array('form_payment_step.php', 'booking_deposit_pay.php') as $file) {
		$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $file);
		pg_assert_contains("\$pending['refused'] = pg_form_payment_refused_id(\$order, \$answer);", $source, $file);
		pg_assert_contains('if (pg_form_payment_may_be_paid($order, $pending)) {', $source, $file);
	}
}
