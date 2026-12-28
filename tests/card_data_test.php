<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the card data an order keeps when no payment gateway takes the
 * card (includes/fn/ecommerce.php): the security code is never stored, the
 * number is masked once the order is processed, and it is never kept in clear.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A row needs clearing while it holds a number not yet masked or any security code.
function test_card_data_needs_clearing()
{
	pg_assert_same(false, pg_card_data_needs_clearing('', ''), 'nothing stored');
	pg_assert_same(false, pg_card_data_needs_clearing('************1111', ''), 'masked number');
	pg_assert_same(true, pg_card_data_needs_clearing('4111111111111111', ''), 'plain number');
	pg_assert_same(true, pg_card_data_needs_clearing('pgc1:abc', ''), 'encrypted number');
	pg_assert_same(true, pg_card_data_needs_clearing('', '123'), 'security code');
	pg_assert_same(true, pg_card_data_needs_clearing('************1111', '***'), 'masked security code is still a stored code');
	pg_assert_same(false, pg_card_data_needs_clearing(null, null), 'NULL columns');
}

// The number kept after clearing: the last four digits behind asterisks, '' when it cannot be read.
function test_card_number_cleared_masks_or_empties()
{
	pg_assert_same('', pg_card_number_cleared('', 'key'), 'empty');
	pg_assert_same('************1111', pg_card_number_cleared('************1111', 'key'), 'already masked');
	pg_assert_same('************1111', pg_card_number_cleared('4111111111111111', 'key'), 'plain 16 digits');
	pg_assert_same('***************1111', pg_card_number_cleared('4111111111111111111', ''), 'plain 19 digits, no key');
	pg_assert_same('', pg_card_number_cleared('pgc1:not-base64!', 'key'), 'unreadable cipher');
	pg_assert_same('', pg_card_number_cleared('pgc1:abc', ''), 'cipher without a key');
}

// An encrypted number is decrypted with the key and masked; a wrong key leaves ''.
function test_card_number_cleared_decrypts()
{
	if (!function_exists('openssl_encrypt')) {
		return;
	}

	$stored = encrypt_credit_card_number('5555555555554444', 'test-key');

	pg_assert_same('************4444', pg_card_number_cleared($stored, 'test-key'), 'right key');
	pg_assert_same('', pg_card_number_cleared($stored, 'other-key'), 'wrong key');
}

// Processed orders (out of complete) lose the number; every stored security code goes.
function test_card_data_sweep_where()
{
	$where = pg_order_card_data_sweep_where();

	pg_assert_true(strpos($where, "card_verification_number <> ''") !== false, 'any security code');
	pg_assert_true(strpos($where, "status NOT IN ('incomplete', 'complete')") !== false, 'processed orders only for the number');
	pg_assert_true(strpos($where, "card_number NOT LIKE '*%'") !== false, 'masked numbers left alone');
}

// No security code value reaches an INSERT or UPDATE: the checkout writes '' and
// no screen writes the posted or stored code back.
function test_no_security_code_is_written()
{
	$submit = (string) file_get_contents(PG_FUNCTIONS_DIR . '/submit_order.php');

	pg_assert_true(preg_match('/\$card_values = array\((.*?)\);/s', $submit, $match) === 1, 'card values block found');
	pg_assert_true(strpos($match[1], "'card_verification_number' => ''") !== false, 'checkout stores an empty code');
	pg_assert_true(strpos($submit, 'protect_card_verification_number(') === false, 'no masked code stored either');

	foreach (glob(PG_FUNCTIONS_DIR . '/{*.php,includes/*.php,includes/*/*.php,includes/*/*/*.php}', GLOB_BRACE) as $path) {
		$source = (string) file_get_contents($path);

		if (strpos($source, 'card_verification_number') === false) {
			continue;
		}

		$name = substr($path, strlen(PG_FUNCTIONS_DIR) + 1);

		// A SQL write naming the column may only set it to ''.
		pg_assert_same(0, preg_match("/(?<![\$\w])card_verification_number\s*=\s*(?!'')(?!\s*\?)['\"]?\s*[\.\$]/", $source), $name . ': code written from a value');
		pg_assert_same(0, preg_match('/(?<![\$\w])card_verification_number\s*=\s*\?/', $source), $name . ': code written through a placeholder');
	}

	$edit = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_orders.php');
	pg_assert_true(strpos($edit, 'pg_order_card_data_clear(') !== false, 'Remove Card Data goes through the helper');
}

// Without encryption the checkout refuses the card instead of storing the number in clear.
function test_checkout_refuses_card_without_encryption()
{
	$submit = (string) file_get_contents(PG_FUNCTIONS_DIR . '/submit_order.php');

	pg_assert_true(strpos($submit, '$processed_card_number = $card_number;') === false, 'no plain number stored');
	pg_assert_true(preg_match("/ECOMMERCE_PAYMENT_GATEWAY == ''\)\s*&&\s*!credit_card_encryption_is_available\(\)/", $submit) === 1, 'refusal at validation');
}

// With a payment gateway chosen the order keeps the last four digits, whether
// or not anything was charged; without one, the sealed number staff run by hand.
function test_card_number_an_order_keeps()
{
	pg_assert_same('************1111', pg_card_number_kept('4111111111111111', true), 'a gateway is chosen');
	pg_assert_same('***********0005', pg_card_number_kept('378282246310005', true), 'fifteen digits');
	pg_assert_same('', pg_card_number_kept('', true), 'no number typed');
	pg_assert_same('', pg_card_number_kept(null, false), 'nothing is not sealed as a number');

	if (credit_card_encryption_is_available()) {
		$sealed = pg_card_number_kept('4111111111111111', false);
		pg_assert_true(pg_sealed_value_is_sealed($sealed), 'no gateway: sealed');
		pg_assert_same('4111111111111111', decrypt_credit_card_number($sealed, ENCRYPTION_KEY));
	} else {
		pg_assert_same('', pg_card_number_kept('4111111111111111', false), 'never in clear');
	}
}

// The checkout asks that rule by the Payment Gateway setting, not by the payment.
function test_checkout_keeps_the_card_by_the_gateway_setting()
{
	$submit = str_replace("\r", '', (string) file_get_contents(PG_FUNCTIONS_DIR . '/submit_order.php'));

	pg_assert_contains("'card_number' => pg_card_number_kept(\$card_number ?? '', ((string) ECOMMERCE_PAYMENT_GATEWAY !== '') || (\$payment_driver !== '') || (\$transaction_id != '')),", $submit);
	pg_assert_same(false, strpos($submit, 'encrypt_credit_card_number('), 'no second rule');
}

// A panel user sees the number masked when role 3 lacks view_card_data; other users and masked numbers pass through.
function test_card_number_for_user()
{
	$no_right = array('role' => 3, 'view_card_data' => 0);
	pg_assert_same('************1111', pg_card_number_for_user('4111111111111111', $no_right), 'role 3 without the right');
	pg_assert_same('************1111', pg_card_number_for_user('************1111', $no_right), 'already masked stays');
	pg_assert_same('', pg_card_number_for_user('', $no_right), 'empty');
	pg_assert_same('4111111111111111', pg_card_number_for_user('4111111111111111', array('role' => 3, 'view_card_data' => 1)), 'role 3 with the right');
	pg_assert_same('4111111111111111', pg_card_number_for_user('4111111111111111', array('role' => 2, 'view_card_data' => 0)), 'manager');
}

// View Order masks both the decrypted and the plain stored number through the helper (#15107).
function test_view_order_masks_plain_card_number()
{
	$src = file_get_contents(PG_FUNCTIONS_DIR . '/view_order.php');
	pg_assert_same(2, substr_count($src, 'pg_card_number_for_user($card_number, $user)'), 'decrypted and plain branches');
}

// The security code as each kind of user reads it; an order without one (NULL or empty) reads '' and logs nothing.
function test_card_verification_number_for_user()
{
	$no_right = array('role' => 3, 'view_card_data' => 0);
	$readers = array('role 3 with the right' => array('role' => 3, 'view_card_data' => 1), 'manager' => array('role' => 2, 'view_card_data' => 0), 'administrator' => array('role' => 0, 'view_card_data' => 0));
	$logged = array();
	$reporting = error_reporting(E_ALL);
	set_error_handler(function ($errno, $errstr) use (&$logged) {
		$logged[] = $errstr;
		return true;
	});

	try {
		pg_assert_same('***', pg_card_verification_number_for_user('123', $no_right), 'role 3 without the right');
		pg_assert_same('****', pg_card_verification_number_for_user('1234', $no_right), 'four digits');
		pg_assert_same('***', pg_card_verification_number_for_user('***', $no_right), 'already masked stays');
		pg_assert_same('', pg_card_verification_number_for_user('', $no_right), 'empty, without the right');
		pg_assert_same('', pg_card_verification_number_for_user(null, $no_right), 'NULL, without the right');

		foreach ($readers as $who => $user) {
			pg_assert_same('123', pg_card_verification_number_for_user('123', $user), $who);
			pg_assert_same('***', pg_card_verification_number_for_user('***', $user), $who . ', masked');
			pg_assert_same('', pg_card_verification_number_for_user('', $user), $who . ', empty');
			pg_assert_same('', pg_card_verification_number_for_user(null, $user), $who . ', NULL');
		}
	} finally {
		restore_error_handler();
		error_reporting($reporting);
	}

	pg_assert_same(array(), $logged, 'no warning');
}

// View Order and Print Order read the code through the helper, with no masking of their own.
function test_order_screens_read_the_code_through_the_helper()
{
	foreach (array('view_order.php', 'print_order.php') as $file) {
		$src = file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_same(1, substr_count($src, "pg_card_verification_number_for_user(\$row['card_verification_number'], \$user)"), $file);
		pg_assert_same(false, strpos($src, 'protect_card_verification_number('), $file . ': no masking of its own');
	}
}

// Order Report's Card Number level masks both the decrypted and the plain stored number through the helper (#15150).
function test_order_report_masks_plain_card_number()
{
	$src = file_get_contents(PG_FUNCTIONS_DIR . '/view_order_report.php');
	pg_assert_same(1, substr_count($src, '$summarize_by_name = pg_order_card_number_shown($summarize_by_name, $user);'), 'the name of a group');
	pg_assert_same(false, strpos($src, 'protect_credit_card_number('), 'no masking of its own');
}

// Runs $callback with an empty session and request and puts both back.
function _test_card_data_liveform($callback)
{
	if (!class_exists('liveform', false)) {
		require_once(PG_FUNCTIONS_DIR . '/liveform.class.php');
	}

	$saved_session = isset($_SESSION) ? $_SESSION : null;
	$saved_request = $_REQUEST;
	$_SESSION = array();

	try {
		$callback();
	} finally {
		if (method_exists('liveform', 'forget_request_values')) {
			liveform::forget_request_values();
		}
		$_REQUEST = $saved_request;
		if ($saved_session === null) {
			unset($_SESSION);
		} else {
			$_SESSION = $saved_session;
		}
	}
}

// A refused submit keeps no security code in the form's session data; the
// submitting request still reads it, and every other field comes back.
function test_liveform_security_code_not_in_session()
{
	_test_card_data_liveform(function () {
		$_REQUEST = array(
			'cardholder'               => 'Ada Buyer',
			'card_verification_number' => ' 9371 ',
		);

		$form = new liveform('express_order');
		$form->add_fields_to_session();

		pg_assert_same('9371', $form->get_field_value('card_verification_number'), 'the submitting request reads the code');
		pg_assert_same('9371', $form->get('card_verification_number'), 'get() reads it too');
		pg_assert_true($form->field_in_session('card_verification_number'), 'the field counts as posted');
		pg_assert_same(false, strpos(serialize($_SESSION), '9371'), 'no code in the session');
		pg_assert_same('Ada Buyer', $_SESSION['software']['liveforms']['express_order'][0]['cardholder']['value'], 'other fields kept');

		$form->validate_required_field('card_verification_number', 'Security Code is required.');
		pg_assert_false($form->check_field_error('card_verification_number'), 'a typed code passes the required check');

		$form->assign_field_value('card_verification_number', '4826');
		$form->set('card_verification_number', '4826');
		pg_assert_same(false, strpos(serialize($_SESSION), '4826'), 'assign_field_value() and set() keep it out too');
		pg_assert_same('4826', $form->get_field_value('card_verification_number'), 'and the request still reads it');
	});
}

// After a refused submit the security code field is drawn empty, in the same
// request and in the next one; the cardholder is drawn back.
function test_liveform_security_code_drawn_empty()
{
	_test_card_data_liveform(function () {
		$_REQUEST = array(
			'cardholder'               => 'Ada Buyer',
			'card_verification_number' => '9371',
		);

		$form = new liveform('order_form');
		$form->add_fields_to_session();

		$same = $form->output_field(array('type' => 'text', 'name' => 'card_verification_number', 'id' => 'card_verification_number'));
		pg_assert_same(false, strpos($same, '9371'), 'same request draws no code');

		// The next request (the page drawn after the redirect).
		liveform::forget_request_values();
		$_REQUEST = array();
		$form = new liveform('order_form');

		$html = $form->output_field(array('type' => 'text', 'name' => 'card_verification_number', 'id' => 'card_verification_number'));
		pg_assert_contains('value=""', $html, 'field drawn empty');
		pg_assert_same(false, strpos($html, '9371'), 'no code drawn');
		pg_assert_same('', (string) $form->get_field_value('card_verification_number'), 'no code read back');

		$prepared = $form->prepare('<input type="text" name="card_verification_number" value=""><input type="text" name="cardholder" value="">');
		pg_assert_same(false, strpos($prepared, '9371'), 'prepare() draws no code');
		pg_assert_contains('value="Ada Buyer"', $prepared, 'cardholder drawn back');
	});
}
