<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the security headers in waf.php: reading which headers a
 * web.config adds itself, so that PHP does not send them a second time.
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

// The <add> rules of <customHeaders>, lower-cased; <remove> and comments are not.
function test_waf_headers_reads_iis_custom_headers()
{
	$xml = '<configuration><system.webServer>
		<!-- <add name="X-Old" value="1" /> -->
		<httpProtocol>
			<customHeaders>
				<remove name="X-Content-Type-Options" />
				<add name="X-Content-Type-Options" value="nosniff" />
				<remove name="Referrer-Policy" />
				<add value="strict-origin-when-cross-origin" name=\'Referrer-Policy\' />
				<remove name="X-Powered-By" />
			</customHeaders>
		</httpProtocol>
	</system.webServer></configuration>';

	pg_assert_same("x-content-type-options\nreferrer-policy", waf_iis_custom_headers($xml));
}

// The repository's own web.config is what IIS sites run with. It adds
// nosniff; Referrer-Policy is PHP's, so that a page's no-referrer is not
// overridden by a server copy appended after it.
function test_waf_headers_shipped_web_config_leaves_referrer_policy_to_php()
{
	$names = explode("\n", waf_iis_custom_headers((string) file_get_contents(dirname(PG_FUNCTIONS_DIR) . '/web.config')));

	pg_assert_true(in_array('x-content-type-options', $names, true), 'nosniff');
	pg_assert_false(in_array('referrer-policy', $names, true), 'referrer policy');
}

// The rules the software writes for a new site or a repair do not set
// Referrer-Policy on any server.
function test_waf_headers_server_rules_leave_referrer_policy_to_php()
{
	$iis = pg_server_config_default('iis');
	$names = explode("\n", waf_iis_custom_headers($iis));

	pg_assert_true(in_array('x-content-type-options', $names, true), 'iis nosniff');
	pg_assert_false(in_array('referrer-policy', $names, true), 'iis referrer policy');
	pg_assert_false((bool) preg_match('/Header\s+(always\s+)?set\s+Referrer-Policy/i', pg_server_config_default('apache')), 'apache');
	pg_assert_false((bool) preg_match('/add_header\s+Referrer-Policy/i', pg_server_config_default('nginx')), 'nginx');
}

function test_waf_headers_nothing_without_custom_headers()
{
	pg_assert_same('', waf_iis_custom_headers(''), 'empty file');
	pg_assert_same('', waf_iis_custom_headers('<configuration><system.webServer /></configuration>'), 'no section');
}

// Not under IIS (the test runner has no server at all), PHP sends its own.
function test_waf_headers_not_added_outside_iis()
{
	pg_assert_false(waf_server_adds_header('X-Content-Type-Options'));
}

// Policy reports are listed most reported first and, at an equal count, most
// recently seen first, so the newest violations are the last to be cut.
function test_waf_csp_report_order()
{
	$entries = array(
		array('d' => 'a', 'n' => 1, 'l' => 100),
		array('d' => 'b', 'n' => 3, 'l' => 50),
		array('d' => 'c', 'n' => 1, 'l' => 300),
		array('d' => 'd', 'n' => 3, 'l' => 70),
	);

	usort($entries, 'waf_csp_report_compare');

	pg_assert_same(array('d', 'b', 'c', 'a'), array_column($entries, 'd'));
}

// LiteSpeed's cache obeys a header of its own before Cache-Control. Only the
// software's page cache keeps pages, so every answer says so to that server.
function test_waf_headers_litespeed_cache_keeps_no_answer()
{
	pg_assert_same('X-LiteSpeed-Cache-Control: no-cache', waf_server_cache_header(array('SERVER_SOFTWARE' => 'LiteSpeed')));
	pg_assert_same('X-LiteSpeed-Cache-Control: no-cache', waf_server_cache_header(array('SERVER_SOFTWARE' => 'Apache/2.4', 'LSWS_EDITION' => 'Openlitespeed 1.9.6')), 'a server that hides its name');

	foreach (array('nginx/1.24.0', 'Apache/2.4.58 (Ubuntu)', 'Microsoft-IIS/10.0', '') as $software) {
		pg_assert_same('', waf_server_cache_header(array('SERVER_SOFTWARE' => $software)), $software);
	}

	pg_assert_same('', waf_server_cache_header(array()));

	// Before the switch of the security headers, and on the installer's screen.
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/waf.php');
	$body = substr($source, (int) strpos($source, "\nfunction waf_send_security_headers()"), 900);
	$sent = strpos($body, 'waf_send_server_cache_header();');

	pg_assert_true(($sent !== false) && ($sent < strpos($body, "waf_setting('security_headers'")), 'whatever the setting');

	foreach (array('install/index.php', 'test_secure_mode.php') as $file) {
		pg_assert_contains('waf_send_server_cache_header();', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}
}
