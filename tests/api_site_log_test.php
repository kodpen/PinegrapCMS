<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the external API's site log (includes/api/resources/site_log.php):
 * an entry of a visitor or of the site's own jobs names no account.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/site_log.php');

// The time helper lives in includes/api/response.php, which loads only behind
// the API's own entry. A stand-in of the same shape.
if (!function_exists('api_time')) {
	function api_time($unix)
	{
		return ((int) $unix > 0) ? gmdate('Y-m-d\\TH:i:s\\Z', (int) $unix) : null;
	}
}

function api_site_log_test_row($user, $ip = '')
{
	return array('log_id' => '7', 'log_description' => 'A line', 'log_user' => $user, 'log_ip' => $ip, 'log_timestamp' => '1795676520');
}

function test_api_site_log_present()
{
	$out = api_site_log_present(api_site_log_test_row('ayse', '203.0.113.9'));

	pg_assert_same(array_keys(api_site_log_schema()), array_keys($out), 'declared as built');
	pg_assert_same('ayse', $out['user']);
	pg_assert_same('203.0.113.9', $out['ip']);
	pg_assert_same('2026-11-26T07:02:00Z', $out['created_at']);
}

// Writers without an account store UNKNOWN (a refused sign-in, a scheduled
// job) or SYSTEM (backups, alerts): neither is somebody's username.
function test_api_site_log_names_no_account_for_visitors_and_jobs()
{
	foreach (array('', null, 'UNKNOWN', 'SYSTEM') as $stored) {
		$out = api_site_log_present(api_site_log_test_row($stored));
		pg_assert_same(null, $out['user'], 'stored as ' . var_export($stored, true));
	}

	pg_assert_same('unknown', api_site_log_present(api_site_log_test_row('unknown'))['user'], 'an account of that name');
}
