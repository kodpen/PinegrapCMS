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
