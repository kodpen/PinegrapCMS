<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The installer's "Site name" field (includes/fn/install_first_day.php):
 * the cleaned value, its refusal, the two config values it writes, and the
 * installer's calls to them.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/install_first_day.php');

function test_install_site_name_clean()
{
	pg_assert_same('Corner Bakery', pg_install_site_name_clean('  Corner   Bakery '));
	pg_assert_same('Corner Bakery', pg_install_site_name_clean("Corner\t\nBakery"), 'a pasted tab or line break is a space');
	pg_assert_same('Köşe Fırın', pg_install_site_name_clean(' Köşe Fırın '));
	pg_assert_same('', pg_install_site_name_clean(null));
	pg_assert_same('', pg_install_site_name_clean(array('x')));
	pg_assert_same('', pg_install_site_name_clean("\xC3\x28"), 'not UTF-8');
}

function test_install_site_name_refusal()
{
	pg_assert_same('', pg_install_site_name_refusal(null, false), 'a request without the field is not refused');
	pg_assert_same('', pg_install_site_name_refusal('', false));
	pg_assert_same('Site name is required.', pg_install_site_name_refusal('   ', true));
	pg_assert_same('Site name is required.', pg_install_site_name_refusal(array(), true));
	pg_assert_same('', pg_install_site_name_refusal('Corner Bakery', true));
	pg_assert_same('', pg_install_site_name_refusal(str_repeat('ş', 100), true), '100 characters, not bytes');
	pg_assert_same('The site name can be at most 100 characters long.', pg_install_site_name_refusal(str_repeat('a', 101), true));
}

function test_install_site_name_values()
{
	pg_assert_same(array('title' => 'Corner Bakery', 'organization_name' => 'Corner Bakery'), pg_install_site_name_values(' Corner  Bakery '));
	pg_assert_same(array(), pg_install_site_name_values(''), 'no name keeps the starter\'s');
	pg_assert_same(array(), pg_install_site_name_values(null));
	pg_assert_same(100, mb_strlen(pg_install_site_name_values(str_repeat('ş', 120))['organization_name'], 'UTF-8'), 'cut to the column');
}

function test_install_site_name_installer_calls()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/install/index.php');

	pg_assert_contains("require_once(dirname(__FILE__) . '/../includes/fn/install_first_day.php');", $source);
	pg_assert_contains("'name' => 'site_name',", $source, 'the field');
	pg_assert_contains("pg_install_site_name_refusal(", $source, 'its check');
	pg_assert_contains("pg_install_site_name_values(", $source, 'its values');
	pg_assert_true(strpos($source, 'pg_install_site_name_values(') > strpos($source, 'pg_schema_cache_clear();'), 'written after the starter is loaded');
}

function test_install_first_sign_in_grant()
{
	$key = str_repeat('ab', 16);
	$grant = pg_install_first_sign_in_grant(7, $key, 1000);

	pg_assert_same(7, $grant['user_id']);
	pg_assert_same(hash('sha256', $key), $grant['key'], 'only the hash is kept');
	pg_assert_same(1000 + pg_install_first_sign_in_seconds(), $grant['until']);
	pg_assert_same(array(), pg_install_first_sign_in_grant(0, $key, 1000), 'no administrator');
	pg_assert_same(array(), pg_install_first_sign_in_grant(7, 'short', 1000), 'no usable key');
	pg_assert_same(array(), pg_install_first_sign_in_grant(7, null, 1000));
}

function test_install_first_sign_in_user()
{
	$key = str_repeat('cd', 16);
	$grant = pg_install_first_sign_in_grant(7, $key, 1000);

	pg_assert_same(7, pg_install_first_sign_in_user($grant, $key, 1001));
	pg_assert_same(7, pg_install_first_sign_in_user($grant, $key, 1000 + pg_install_first_sign_in_seconds()), 'the last second');
	pg_assert_same(0, pg_install_first_sign_in_user($grant, $key, 1001 + pg_install_first_sign_in_seconds()), 'lapsed');
	pg_assert_same(0, pg_install_first_sign_in_user($grant, str_repeat('ef', 16), 1001), 'another key');
	pg_assert_same(0, pg_install_first_sign_in_user($grant, '', 1001));
	pg_assert_same(0, pg_install_first_sign_in_user($grant, array($key), 1001));
	pg_assert_same(0, pg_install_first_sign_in_user(null, $key, 1001), 'another browser, or the grant already used');
	pg_assert_same(0, pg_install_first_sign_in_user(array(), $key, 1001));
}

function test_install_first_sign_in_installer_calls()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/install/index.php');

	pg_assert_contains("VALUES (?, ?, ?, '0', '0', UNIX_TIMESTAMP())", $source, 'the created administrator has no home page');
	pg_assert_true(strpos($source, "'294', UNIX_TIMESTAMP()") === false, 'no staff-home start page');
	pg_assert_contains('pg_dashboard_v2_set_enabled($user_id, true);', $source, 'the new dashboard on');
	pg_assert_true(strpos($source, 'pg_dashboard_v2_set_enabled($user_id, true);') > strpos($source, 'pg_password_store($user_id'), 'after the upgrades made the table');
	pg_assert_contains("pg_install_first_sign_in_grant(\$user_id, \$install_first_sign_in_key, time())", $source);
	pg_assert_true(strpos($source, 'pg_install_first_sign_in_grant(') > strpos($source, "install_cli_finish('ok'"), 'never on the command line');
	pg_assert_same(2, substr_count($source, "' . \$output_install_buttons . '"), 'both last screens');
	pg_assert_contains('name="key" value="\' . h($install_first_sign_in_key) . \'"', $source, 'the key in the form');
	pg_assert_contains("lang('Set up your site')", $source, 'the filled button');
	pg_assert_contains("lang('View site')", $source, 'the quiet one');
	pg_assert_contains("\$_GET['install_action'] === 'first_sign_in'", $source);

	$endpoint = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/install_first_sign_in.php');

	pg_assert_true(strpos($endpoint, "unset(\$_SESSION['software']['install']['first_sign_in']);") < strpos($endpoint, 'pg_install_first_sign_in_user('), 'the grant is taken before it is checked');
	pg_assert_true(strpos($endpoint, "!== 'POST'") < strpos($endpoint, 'unset($_SESSION'), 'a GET leaves the grant');
	pg_assert_contains("((int) \$fsi_user['role'] !== 0)", $endpoint, 'administrators only');
	pg_assert_true(strpos($endpoint, 'pg_mfa_gate(') < strpos($endpoint, 'pg_session_sign_in('), 'the second factor first');
}
