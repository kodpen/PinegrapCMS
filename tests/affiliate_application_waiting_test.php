<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of the affiliate sign-up form for an applicant whose application
 * waits for approval.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_affiliate_sign_up.php');

// A stored application of an applicant in Canada.
function _affiliate_waiting_contact(array $with = array())
{
	return $with + array('first_name' => 'Ada', 'last_name' => 'Byron', 'business_address_1' => '12 High Street', 'business_address_2' => '',
		'business_city' => 'Ottawa', 'business_state' => 'ON', 'business_zip_code' => 'K1A 0B1', 'business_country' => 'CA',
		'business_phone' => '613 555 0100', 'business_fax' => null, 'email_address' => 'ada@example.com', 'affiliate_name' => 'Ada Blog',
		'company' => 'Ada Ltd', 'website' => '', 'affiliate_code' => 'ADA01', 'affiliate_approved' => '0');
}

function test_affiliate_application_is_waiting()
{
	pg_assert_true(pg_aff_is_waiting(_affiliate_waiting_contact()));
	pg_assert_false(pg_aff_is_waiting(null), 'no contact');
	pg_assert_false(pg_aff_is_waiting(_affiliate_waiting_contact(array('affiliate_code' => ' '))), 'nothing sent yet');
	pg_assert_false(pg_aff_is_waiting(_affiliate_waiting_contact(array('affiliate_name' => ''))), 'a code alone is no application');
	pg_assert_false(pg_aff_is_waiting(_affiliate_waiting_contact(array('affiliate_approved' => '1'))), 'approved');
	pg_assert_false(pg_aff_is_waiting(_affiliate_waiting_contact(array('affiliate_earned' => true))), 'switched off after it earned');
}

// The box opens with the stored code, and a send with the box empty keeps
// it; another code may still be chosen.
function test_affiliate_waiting_code_is_not_lost()
{
	$values = pg_aff_prefill(_affiliate_waiting_contact());
	pg_assert_same('ADA01', $values['affiliate_code']);
	pg_assert_same('ADA01', pg_aff_kept_code('', 'ADA01', '0'));
	pg_assert_same('ADA01', pg_aff_kept_code('  ', ' ADA01 ', 0));
	pg_assert_same('NEW99', pg_aff_kept_code('NEW99', 'ADA01', 0));
	pg_assert_same('', pg_aff_kept_code('', null, null), 'a new applicant must type one');
}

// A second send with nothing changed asks nobody again.
function test_affiliate_waiting_unchanged_application()
{
	$contact = _affiliate_waiting_contact();
	$posted = pg_aff_prefill($contact);

	pg_assert_true(pg_aff_same_application($contact, $posted));
	pg_assert_true(pg_aff_same_application($contact, array('affiliate_website' => 'http://', 'city' => ' Ottawa ') + $posted), 'a bare scheme is no website');

	foreach (array_keys($posted) as $name) {
		pg_assert_false(pg_aff_same_application($contact, array($name => 'x' . $posted[$name]) + $posted), $name . ' changed');
	}

	pg_assert_false(pg_aff_same_application(null, $posted));
}

// The handler compares before it writes, and neither the applicant's
// confirmation nor the staff's request is mailed for an unchanged send.
function test_affiliate_waiting_handler_mails_nobody_for_an_unchanged_send()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/affiliate_sign_up_form.php');
	$asked = strpos($source, '$application_unchanged = ');
	$guard = strpos($source, 'if (!$application_unchanged) {');

	pg_assert_true($asked !== false && $asked < strpos($source, 'UPDATE contacts'));
	pg_assert_true($guard !== false && $guard < strpos($source, "'subject' => lang('Affiliate Sign Up Confirmation')"));
	pg_assert_contains("\$second_mail = \$application_unchanged ? '' : pg_aff_sign_up_mail(", $source);
}

// Both screens say it: the line above the form and the button's label.
function test_affiliate_waiting_is_said_on_both_screens()
{
	foreach (array('get_affiliate_sign_up_form_screen_content.php', 'includes/fn/widgets_affiliate_sign_up.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);

		pg_assert_true(preg_match('/\$waiting = pg_aff_is_waiting\(/', $source) === 1, $file);
		pg_assert_contains('add_notice(pg_aff_waiting_notice())', $source, $file);
		pg_assert_contains("lang('Update application')", $source, $file);
	}
}

// The classic screen's website box opens empty like the widget's: the
// browser refuses to send a URL box that holds a bare scheme.
function test_affiliate_classic_website_box_opens_empty()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_affiliate_sign_up_form_screen_content.php');

	pg_assert_same(false, strpos($source, "'http://'"));
	pg_assert_contains("pg_aff_website_box(\$row['website'])", $source);
}
