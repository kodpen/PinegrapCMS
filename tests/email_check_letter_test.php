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
	pg_assert_same('ç', pg_email_address_refused_letters('info@çanta.example'), 'after the @ too');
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
	pg_assert_same('', pg_email_address_letters_text('ali@example.com'));
	pg_assert_contains('ı', pg_email_address_letters_text('yıldız@example.com'));

	$text = pg_email_address_letters_text('<b>ı</b>@example.com');
	pg_assert_false(strpos($text, '<') !== false, 'only the letter is printed: ' . $text);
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
	pg_assert_same($plain . '. ' . pg_email_address_letters_text('yıldız@example.com'), $named);
	pg_assert_same(null, pg_product_form_value_error($field, 'ali@example.com', array()));
}
