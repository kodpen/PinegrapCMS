<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that a mail built in the buyer's language links to the page in that
 * language's directory: the order button of the paid, sent again and fewer
 * tickets mails, "buy it again" of an access that ends, and the mail of a
 * pre-order that opened.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_paid_mail.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/access_ending_mails.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/preorder_access.php');

/**
 * Runs a function of the product beside stand-ins for what it reads.
 *
 * @param string $function
 * @param string $language the language held, '' for the site's own
 * @param string $call     PHP printing the answer
 * @return string|null null where PHP cannot be started again
 */
function mail_page_link_language_run($function, $language, $call)
{
	$source = str_replace("require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_mail_button.php');", '', pg_test_function_source($function));

	return pg_test_php_run('
define("PG_FUNCTIONS_DIR", $pg_dir);
define("PATH", "/shop/"); define("SOFTWARE_DIRECTORY", "pinegrap");
define("URL_SCHEME", "https://"); define("HOSTNAME", "www.example.com"); define("HOSTNAME_SETTING", "www.example.com");
define("PG_TEST_LANGUAGE", ' . var_export($language, true) . ');
function pg_tr_active() { return PG_TEST_LANGUAGE !== ""; }
function pg_tr_load() {}
function pg_tr_language() { return PG_TEST_LANGUAGE; }
function pg_tr_prefix($code) { return $code; }
function pg_tr_rewrite_url($path, $prefix, $pages) { return "/shop/" . $prefix . substr($path, strlen("/shop")); }
function pg_order_mail_button_drawn($id) { return true; }
function get_page_type_url($type) { return "/shop/my-order"; }
function pg_customer_rhythm_product_available($sale) { return false; }
function pg_order_access_last_order($user_id, $where) { return array("", "/shop/course/spring"); }
' . $source . "\n" . 'echo json_encode(' . $call . ');');
}

function test_order_mail_button_opens_the_page_in_the_language_of_the_mail()
{
	$call = 'pg_order_paid_mail_url(array("id" => 7))';
	$french = mail_page_link_language_run('pg_order_paid_mail_url', 'fr', $call);

	if ($french === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_same('https://www.example.com/shop/fr/my-order?id=7', $french);
	pg_assert_same('https://www.example.com/shop/my-order?id=7', mail_page_link_language_run('pg_order_paid_mail_url', '', $call), 'the site\'s own language has no directory');
}

function test_access_ending_mail_buys_again_in_the_language_of_the_mail()
{
	$call = 'pg_access_ending_buy_url(array("product_id" => 3), 5, 9)';
	$french = mail_page_link_language_run('pg_access_ending_buy_url', 'fr', $call);

	if ($french === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_same('https://www.example.com/shop/fr/course/spring', $french);
	pg_assert_same('https://www.example.com/shop/course/spring', mail_page_link_language_run('pg_access_ending_buy_url', '', $call));
}

// Its links are made inside the builder, where the buyer's language is held.
function test_preorder_open_mail_makes_its_links_in_the_language_held()
{
	$code = pg_test_function_source('pg_preorder_open_mail');
	$held = (string) strstr($code, 'pg_order_mail_lang($order');

	pg_assert_contains("HOSTNAME_SETTING . pg_confirm_address_path(\$page) . '?id='", $held, 'the order page');
	pg_assert_contains('HOSTNAME_SETTING . pg_confirm_address_path(PATH . encode_url_path($page_name))', $held, 'the page of what was bought');
}

function test_receipt_sends_a_member_to_the_page_in_the_language_of_the_receipt()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_receipt_notes.php');

	$found = array();

	foreach (array('fr' => '/shop/join', '' => '/shop/join', 'de' => '/shop/pinegrap/membership_entrance.php') as $language => $path) {
		$found[$language] = pg_test_php_run('
define("PG_FUNCTIONS_DIR", $pg_dir);
define("PATH", "/shop/"); define("SOFTWARE_DIRECTORY", "pinegrap");
define("PG_TEST_LANGUAGE", ' . var_export((string) $language, true) . ');
function pg_membership_entrance_url() { return ' . var_export($path, true) . '; }
function pg_tr_active() { return PG_TEST_LANGUAGE !== ""; }
function pg_tr_load() {}
function pg_tr_language() { return PG_TEST_LANGUAGE; }
function pg_tr_prefix($code) { return $code; }
function pg_tr_rewrite_url($path, $prefix, $pages) { return (strpos($path, "/pinegrap/") !== false) ? $path : "/shop/" . $prefix . substr($path, strlen("/shop")); }
function pg_tr_redirect_script_url($url, $language) { return (strpos($url, ".php") !== false) ? $url . "?pg_lang=" . $language : $url; }
' . pg_test_function_source('pg_order_receipt_member_path') . "\n" . 'echo json_encode(pg_order_receipt_member_path());');
	}

	if ($found['fr'] === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_same('/shop/fr/join', $found['fr'], 'the page in the second language');
	pg_assert_same('/shop/join', $found[''], 'the site\'s own language');
	pg_assert_same('/shop/pinegrap/membership_entrance.php?pg_lang=de', $found['de'], 'the built-in screen is told the language');
	pg_assert_contains('HOSTNAME_SETTING . pg_order_receipt_member_path()', pg_test_function_source('pg_order_receipt_notes'));
}

function test_confirmed_membership_mail_leads_to_the_site_in_its_language()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/membership_activation.php');

	pg_assert_contains('pg_email_confirmation_page_url(PATH)', pg_test_function_source('pg_membership_activation_confirmed_mail'));
}
