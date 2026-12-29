<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the site forms a visitor sends: a list sent for one value.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function _site_forms_sent_source($file)
{
	return str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));
}

// A field sent as a list was stored as the word "Array" (privacy requests) or
// emptied the stored value (the profile), and both said it went through.
function test_site_forms_sent_lists_are_refused_before_a_field_is_read()
{
	foreach (array('privacy_request.php' => '$pr_form', 'my_account_profile.php' => '$liveform') as $file => $form) {
		$source = _site_forms_sent_source($file);
		$taken = strpos($source, 'pg_request_take_fields(' . $form . ');');

		pg_assert_true($taken !== false, $file . ' takes the fields');
		pg_assert_same(false, strpos($source, $form . '->add_fields_to_session();'), $file . ' takes them once');
		pg_assert_true(($taken !== false) && ($taken > strpos($source, 'validate_token_field();')), $file . ' after the token');
	}

	pg_assert_same(0, preg_match('/\(string\) \$_POST\[.passwordless.\]/', _site_forms_sent_source('passkey.php')), 'a list is no passwordless sign-in');
	pg_assert_same(0, preg_match('/\? \(string\) \$_POST\[.action.\]/', _site_forms_sent_source('order_return.php')), 'nor a move on a return');
}
