<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an e-mail address or phone number as it was pasted or sent in an
 * address (includes/fn/pasted_address.php): the invisible marks around it, the
 * capital İ of a Turkish keyboard, and a + that a query string turned into a
 * space.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_booking.php');

if (!class_exists('liveform', false)) {
	require_once(PG_FUNCTIONS_DIR . '/liveform.class.php');
}

// The value a form keeps of one posted field.
function pasted_address_test_form($field, $value, $method = 'POST')
{
	$saved = array($_REQUEST, $_POST, $_GET, isset($_SESSION) ? $_SESSION : null);
	$_REQUEST = array($field => $value);
	$_POST = ($method === 'POST') ? $_REQUEST : array();
	$_GET = ($method === 'GET') ? $_REQUEST : array();
	$_SESSION = array();

	$form = new liveform('pasted_address_test');
	$form->add_fields_to_session();
	$kept = $form->get_field_value($field);

	list($_REQUEST, $_POST, $_GET, $session) = $saved;

	if ($session === null) {
		unset($_SESSION);
	} else {
		$_SESSION = $session;
	}

	return $kept;
}

function test_pasted_address_form_field_drops_invisible_marks()
{
	foreach (array("\xC2\xA0ali@example.com", "ali@example.com\xE2\x80\x8B", "\xE2\x80\xAAali@example.com\xE2\x80\xAC", "ali@exam\xC2\xADple.com", "\xEF\xBB\xBFali@example.com\r\n") as $typed) {
		pg_assert_same('ali@example.com', pasted_address_test_form('email_address', $typed), bin2hex($typed));
	}

	pg_assert_same('ALI@EXAMPLE.COM', pasted_address_test_form('email_address', 'ALİ@EXAMPLE.COM'), 'the capital İ of a Turkish keyboard');
	pg_assert_same('ali+shop@example.com', pasted_address_test_form('email_address', 'ali+shop@example.com'));
}

function test_pasted_address_other_fields_stay_as_typed()
{
	$text = "Write to\xC2\xA0İnci@example.com";
	pg_assert_same($text, pasted_address_test_form('message', $text), 'a sentence');
	pg_assert_same("\xC2\xA0a@b.co", pasted_address_test_form('new_password', "\xC2\xA0a@b.co"), 'a password is never changed');
	pg_assert_same('İnci', pasted_address_test_form('first_name', 'İnci'));
	pg_assert_same('yıldız@example.com', pasted_address_test_form('email_address', 'yıldız@example.com'), 'a dotless ı is not guessed at');
	pg_assert_same('ali shop@example.com', pasted_address_test_form('email_address', 'ali shop@example.com'), 'a typed space is not guessed at');
}

function test_pasted_address_plus_in_a_link_is_not_a_space()
{
	pg_assert_same('ali+shop@example.com', pasted_address_test_form('email_address', 'ali shop@example.com', 'GET'));
	pg_assert_same('ali ali@example.com', pasted_address_test_form('query', 'ali ali@example.com', 'GET'), 'two words of a search');
}

function test_pasted_address_query_value()
{
	pg_assert_same('ali+shop@example.com', pg_email_address_from_query('ali shop@example.com'));
	pg_assert_same('ali@example.com', pg_email_address_from_query(' ali@example.com '));
	pg_assert_same('ali@example.com', pg_email_address_from_query('ali@example.com'));
	pg_assert_same('nobody', pg_email_address_from_query('nobody'));

	foreach (array('customers', 'orders', 'users', 'contact_groups') as $resource) {
		$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/' . $resource . '.php');
		pg_assert_true(preg_match("/pg_email_address_sql\\('[a-z_.]+email(_address)?', pg_email_address_from_query\\(/", $source) === 1, $resource);
	}
}

function test_pasted_address_booking_details()
{
	$clean = pg_booking_widget_details_clean(array('name' => 'Ada', 'email' => "\xE2\x80\x8Bada@example.com\xC2\xA0", 'phone' => "\xE2\x80\xAA+90 532 111\xE2\x80\x9122\xE2\x80\x9133\xE2\x80\xAC"));
	pg_assert_same(array(), $clean['errors']);
	pg_assert_same('ada@example.com', $clean['values']['email']);
	pg_assert_same('+90 532 111-22-33', $clean['values']['phone']);
}

function test_pasted_address_ad_conversion_keeps_the_country_code()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/ad_conversions.php');

	pg_assert_same('4915112345678', pg_ad_conversion_phone_digits("\xE2\x80\xAA+49 151 12345678\xE2\x80\xAC", 'TR'), 'a pasted + is still seen');
	pg_assert_same('905320000001', pg_ad_conversion_phone_digits('0532 000 00 01', 'TR'));
}

function test_pasted_address_contact_form_and_stock_notice()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/forms/contact_form.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_notify.php');

	$pasted = "\xE2\x80\x8BALİ+x@example.test\xE2\x80\xAC";
	pg_assert_same('ALI+x@example.test', pg_contact_form_email($pasted));
	pg_assert_same('ALI+x@example.test', pg_stock_notify_email($pasted));
	pg_assert_same('ali+x@example.test', pg_contact_form_email("\xE2\x80\x8Bali\xCC\x87+x@example.test\xE2\x80\xAC"), 'the İ a browser script made lower case: i and a combining dot');
	pg_assert_same('ali', pg_contact_form_email(' ali '), 'not an address: left to be refused');
	pg_assert_same('', pg_contact_form_email(array('x')));
}
