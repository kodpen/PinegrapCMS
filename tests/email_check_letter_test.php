<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the letters a refused e-mail address is refused for
 * (includes/fn/forms.php): the dotless ı of a Turkish keyboard and every
 * other letter outside the ones an address is written with.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_email_check_letter_is_named()
{
	pg_assert_same('ı', pg_email_address_refused_letters('yıldız@example.com'), 'once, however often it stands there');
	pg_assert_same('ş, ı', pg_email_address_refused_letters('ayşe.ışık@example.com'), 'each one, in the order typed');
	// Letters in the domain are written its other way where intl is there.
	pg_assert_same(pg_email_idn_ready() ? '' : 'ç', pg_email_address_refused_letters('info@çanta.example'), 'after the @');
	pg_assert_same(pg_email_idn_ready() ? 'ı' : 'ı, ç', pg_email_address_refused_letters('ılgın@çanta.example'), 'before the @');
	pg_assert_same("i\xCC\x87", pg_email_address_refused_letters("i\xCC\x87rem@example.com"), 'a letter with its mark');
}

// Nothing is named where a letter is not what is wrong.
function test_email_check_letter_other_faults()
{
	foreach (array('ali@example.com', '', 'ali@firma', 'a li@example.com', 'yıldız', 'Yıldız Ş <y@example.com>', 'a@b@ı.com', "\xFF@example.com", null, array('ı@example.com')) as $value) {
		pg_assert_same('', pg_email_address_refused_letters($value), json_encode($value, JSON_PARTIAL_OUTPUT_ON_ERROR));
	}
}

function test_email_check_letter_sentence()
{
	pg_assert_same('Email is invalid.', pg_email_address_error_text('Email is invalid.', 'ali@firma'), 'another fault');
	pg_assert_same('', pg_email_address_error_text('', 'yıldız@example.com'), 'no message stays none');

	$named = pg_email_address_error_text('Email is invalid.', '<b>yıldız</b>@example.com');
	pg_assert_same(1, preg_match('/^Email is invalid\. \S.*ı$/u', $named), $named);
	pg_assert_false(strpos($named, '<') !== false, 'only the letter is printed');
	pg_assert_same($named, pg_email_address_error_text($named, 'yıldız@example.com'), 'named once');
	pg_assert_same(str_replace('Email is invalid.', 'Not valid.', $named), pg_email_address_error_text('Not valid', 'yıldız@example.com'), 'a stop between the two sentences');
}

// The message a form keeps for a field that was posted with $value.
function email_check_letter_test_mark($field, $value, $message)
{
	if (!class_exists('liveform', false)) {
		require_once(PG_FUNCTIONS_DIR . '/liveform.class.php');
	}

	$saved = array($_REQUEST, $_POST, isset($_SESSION) ? $_SESSION : null);
	$_REQUEST = $_POST = array($field => $value);
	$_SESSION = array();
	$form = new liveform('email_check_letter_test');
	$form->add_fields_to_session();
	$kept = $form->get_field_value($field);
	$form->mark_error($field, $message);
	$text = $_SESSION['software']['liveforms']['email_check_letter_test'][0][$field]['error_message'];
	list($_REQUEST, $_POST, $_SESSION) = $saved;

	return array($text, $kept);
}

function test_email_check_letter_every_form()
{
	$named = pg_email_address_error_text('Email is invalid.', 'yıldız@example.com');

	pg_assert_same(array($named, 'yıldız@example.com'), email_check_letter_test_mark('email', 'yıldız@example.com', 'Email is invalid.'), 'named, the address kept as typed');
	pg_assert_same($named, email_check_letter_test_mark('12', '  yıldız@example.com ', 'Email is invalid.')[0], 'spaces around it');
	pg_assert_same($named, email_check_letter_test_mark('email', 'yıldız@example.com', $named)[0], 'named once');
	pg_assert_same('', email_check_letter_test_mark('email', 'yıldız@example.com', '')[0], 'no message');
	pg_assert_same('Already in use.', email_check_letter_test_mark('email', 'ali@example.com', 'Already in use.')[0], 'a valid address');
	pg_assert_same('Choose one.', email_check_letter_test_mark('12', array('ı@example.com', 'b'), 'Choose one.')[0], 'several choices');
	pg_assert_same('Wrong.', email_check_letter_test_mark('new_password', 'gizlı@parola', 'Wrong.')[0], 'nothing of a password is printed');
	pg_assert_contains('&lt;?', email_check_letter_test_mark('email', 'yıldız@example.com', '<?php x')[0], 'the whole message is still defused');
}

// A form reads the capital İ as I before the check, so it is not named.
function test_email_check_letter_capital_dotted_i()
{
	pg_assert_same(array('Already in use.', 'IREM@example.com'), email_check_letter_test_mark('email', 'İREM@example.com', 'Already in use.'));
}

// The address is refused as before, never changed.
function test_email_check_letter_still_refused()
{
	pg_assert_false(validate_email_address('yıldız@example.com'));
	pg_assert_true(validate_email_address('yildiz@example.com'));
}

function test_email_check_letter_product_form()
{
	$field = array('type' => 'email address', 'label' => 'E-mail');
	$plain = pg_product_form_value_error($field, 'no address', array());
	$named = pg_product_form_value_error($field, 'yıldız@example.com', array());

	pg_assert_false(strpos($plain, 'ı') !== false, 'the general sentence alone');
	pg_assert_same(pg_email_address_error_text($plain, 'yıldız@example.com'), $named);
	pg_assert_same(null, pg_product_form_value_error($field, 'ali@example.com', array()));
}
