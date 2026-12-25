<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the My Account area and the address book: where the account's
 * own forms send the member back to without a My Account page, and the
 * country the My Account screen names for an address.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function _test_mah_source($file)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
}

// The site's account page when it has one, else the built-in screen.
function test_my_account_url_page_or_built_in_screen()
{
	pg_assert_same('/my-account', pg_my_account_url('/my-account', '/pinegrap'));
	pg_assert_same('/pinegrap/my_account.php', pg_my_account_url(false, '/pinegrap'));
	pg_assert_same('/pinegrap/my_account.php', pg_my_account_url('', '/pinegrap/'));
	pg_assert_same('/site/pinegrap/my_account.php', pg_my_account_url(null, '/site/pinegrap'));
}

// A save, a removal and a Cancel button go back to My Account through
// pg_my_account_url(): get_page_type_url() alone is false without the page,
// which sent a save to the site root and made Cancel reload the form.
function test_my_account_forms_go_back_through_my_account_url()
{
	foreach (array(
		'update_address_book.php' => 1,
		'remove_recipient.php' => 1,
		'my_account_profile.php' => 1,
		'get_update_address_book.php' => 2,
		'get_my_account_profile.php' => 2) as $file => $uses) {
		$source = _test_mah_source($file);

		pg_assert_same(0, substr_count($source, "go(get_page_type_url('my account'))"), $file . ': no bare page type redirect');
		pg_assert_same(0, preg_match("/escape_javascript\\(get_page_type_url\\('my account'\\)\\)/", $source), $file . ': no bare Cancel address');
		pg_assert_same(0, substr_count($source, "'my_account_url' => get_page_type_url('my account')"), $file . ': no bare layout address');
		pg_assert_same($uses, substr_count($source, "pg_my_account_url(get_page_type_url('my account'), PATH . SOFTWARE_DIRECTORY)"), $file . ': goes back through pg_my_account_url()');
	}
}

// Every other way back to My Account (a redirect after an account action,
// a Back or Cancel link, a plain member's sign-in landing) goes through
// pg_my_account_url() as well, so a site without the page reaches the
// built-in account screen instead of the site root or an empty link.
function test_my_account_ways_back_go_through_my_account_url()
{
	foreach (array(
		'change_password.php' => 1,
		'get_change_password.php' => 1,
		'get_email_preferences.php' => 1,
		'order_history_delete_order.php' => 1,
		'order_history_reorder.php' => 1,
		'order_history_retrieve_order.php' => 2,
		'convert_reward_points.php' => 1,
		'subscription_action.php' => 1,
		'volunteer.php' => 1,
		'get_view_order_screen_content.php' => 2,
		'my_account_link.php' => 1,
		'account_security.php' => 5,
		'includes/fn/content.php' => 1) as $file => $uses) {
		$source = _test_mah_source($file);

		pg_assert_same($uses, substr_count($source, "get_page_type_url('my account')"), $file . ': every page type lookup');
		pg_assert_same($uses, substr_count($source, "pg_my_account_url(get_page_type_url('my account'), PATH . SOFTWARE_DIRECTORY)"), $file . ': goes back through pg_my_account_url()');
	}
}

// The My Account screen names an address's country in the site language,
// as the address book widget does: the stored English name printed
// "Turkey" on a Turkish site.
function test_my_account_names_countries_in_the_site_language()
{
	$source = _test_mah_source('get_my_account.php');

	pg_assert_same(0, substr_count($source, 'countries.name AS country'), 'the address book does not print the stored name');
	pg_assert_same(0, substr_count($source, 'SELECT name FROM countries WHERE code'), 'the profile does not print the stored name');
	pg_assert_contains('$business_country = pg_geo_country_label_site($business_country);', $source, 'the profile country');
	pg_assert_contains("\$recipient['country'] = pg_geo_country_label_site(\$recipient['country']);", $source, 'each recipient country');
}
