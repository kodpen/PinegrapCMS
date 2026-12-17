<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that the firewall names the running script in one case: on a server
 * whose file system ignores case (IIS on Windows, macOS) /Reset_Password.php
 * runs reset_password.php, and the script lists the rate limits go by
 * (waf_sensitive_scripts(), the api.php allowance, the beacons) are lower
 * case, so a request spelt in another case must be counted the same way.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/waf.php');

// The script name the sensitive allowance and the ceiling on open requests
// go by is lower case whatever case the address was written in.
function test_waf_script_name_ignores_case()
{
	$software = dirname(PG_FUNCTIONS_DIR) . '/pinegrap';

	pg_assert_same('reset_password.php', waf_script_name_from('/pinegrap/Reset_Password.php', $software . '/Reset_Password.php', $software), 'mixed case');
	pg_assert_same('custom_form.php', waf_script_name_from('/pinegrap/CUSTOM_FORM.PHP', '', $software), 'upper case');
	pg_assert_same('index.php', waf_script_name_from('/pinegrap/Index.php', $software . '/Index.php', $software), 'the panel sign-in in another case');
	pg_assert_same('router.php', waf_script_name_from('/INDEX.PHP', dirname($software) . '/INDEX.PHP', $software), 'the web root in another case');

	// A GET of a sensitive script spelt in another case is still counted.
	pg_assert_true(waf_sensitive_request_counts('GET', waf_script_name_from('/pinegrap/Reset_Password.php', '', $software), '', ''), 'reset_password.php GET');
}

// The api.php allowance and the credential endpoints name the script the
// same way, in the resolved script and in the IIS rewrite's path.
function test_waf_names_script_in_ignores_case()
{
	$api = array('integration.php', 'api.php');

	pg_assert_true(waf_names_script_in('/pinegrap/API.php', '/pinegrap/API.php?action=x', $api), 'resolved script in upper case');
	pg_assert_true(waf_names_script_in('/pinegrap/router.php', '/pinegrap/Integration.PHP/products/138', $api), 'the IIS rewrite in another case');
	pg_assert_false(waf_names_script_in('/pinegrap/router.php', '/pinegrap/Index.PHP/integration.php/x', $api), 'router, another script first in another case');
}
