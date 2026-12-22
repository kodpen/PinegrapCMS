<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the API's refusal of a permission whose module is switched off
 * (api_scope_module_off(), api_fail_scope()): the shop or Calendars off is
 * said as that, not as a permission the key does not hold.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_ENTRY')) {
	define('PG_API_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');

function test_api_scope_module_off_names_the_module()
{
	pg_assert_same('ecommerce', api_scope_module_off('orders:read', false, true));
	pg_assert_same('', api_scope_module_off('orders:read', true, false));
	pg_assert_same('calendars', api_scope_module_off('calendars:write', true, false));
	pg_assert_same('', api_scope_module_off('calendars:write', false, true));

	foreach (array('forms:read', 'customers:read', 'content_review:read', '', null) as $scope) {
		pg_assert_same('', api_scope_module_off($scope, false, false));
	}
}

// Every permission the owner's list ties to the shop switch, and no other.
function test_api_scope_module_off_follows_the_owner_scopes()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
	$start = strpos($source, 'if ($store_is_on && $manages_commerce) {');
	$block = substr($source, $start, strpos($source, 'if ($manages_contacts)', $start) - $start);
	preg_match_all("/\\\$scopes\[\] = '([a-z_:]+)'/", $block, $found);

	pg_assert_true(count($found[1]) > 10, 'the shop block was read');

	foreach ($found[1] as $scope) {
		pg_assert_same('ecommerce', api_scope_module_off($scope, false, true), $scope);
	}

	foreach (array_diff(api_scopes_all(), $found[1]) as $scope) {
		pg_assert_same('', api_scope_module_off($scope, false, true), $scope . ' does not need the shop');
	}
}

function test_api_fail_scope_says_the_module_first()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/response.php');
	$body = substr($source, strpos($source, 'function api_fail_scope('));
	$body = substr($body, 0, strpos($body, "\n}"));

	pg_assert_true(strpos($body, 'api_scope_module_off(') !== false, 'asks for the module');
	pg_assert_true(strpos($body, 'api_scope_module_off(') < strpos($body, "'insufficient_scope'"), 'before the permission');
}
