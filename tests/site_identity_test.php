<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the site's identity pictures and names beyond the site icon's
 * own drawing (site_icon_test.php): the manifest's validator, the visitor
 * notification icon, the installed panel's name and icon addresses, and the
 * settings that follow a picture renamed in the File Manager.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A picture renamed in the File Manager keeps the settings that name it.
function test_file_rename_setting_changes()
{
	$values = array('og_default_image' => 'logo.png', 'organization_logo' => 'logo.png', 'app_icon' => 'app.png', 'site_icon' => 'logo.png');

	pg_assert_same(array('og_default_image' => 'brand.png', 'organization_logo' => 'brand.png', 'site_icon' => 'brand.png'),
		pg_file_rename_setting_changes($values, 'logo.png', 'brand.png'));
	pg_assert_same(array(), pg_file_rename_setting_changes($values, 'other.png', 'brand.png'), 'a name no setting holds');
	pg_assert_same(array(), pg_file_rename_setting_changes($values, 'logo.png', 'logo.png'), 'no change');
	pg_assert_same(array(), pg_file_rename_setting_changes($values, '', 'brand.png'));
	pg_assert_same(array(), pg_file_rename_setting_changes($values, 'logo.png', ''));
	pg_assert_same(array('og_default_image', 'organization_logo', 'app_icon'), pg_file_rename_setting_columns());

	foreach (array('includes/explorer/handle_items.php', 'includes/explorer/handle_file_window.php', 'edit_file.php') as $door) {
		pg_assert_contains('pg_file_rename_follow_settings(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $door), $door . ' keeps the settings');
	}
}
