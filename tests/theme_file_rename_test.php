<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the rename on Edit Theme File (edit_theme_file.php): the file is
 * renamed on the disk before any record changes, and a failed rename stops
 * the save, so the record never names a file that is not there.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

function test_theme_file_rename_before_record_update()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/forms/theme_file_form.php');

	$rename = strpos($source, "!@rename(FILE_DIRECTORY_PATH . '/' . \$original_name, FILE_DIRECTORY_PATH . '/' . \$name)");
	$deactivate = strpos($source, "SET activated_desktop_theme = '0'");
	$update = strpos($source, "UPDATE files \n        SET \n            name = ?");

	pg_assert_same(true, $rename !== false, 'the rename result is read');
	pg_assert_same(true, ($rename !== false) && ($deactivate !== false) && ($rename < $deactivate), 'the disk rename comes before the other themes are deactivated');
	pg_assert_same(true, ($rename !== false) && ($update !== false) && ($rename < $update), 'the disk rename comes before the record update');
	pg_assert_contains("\$liveform->mark_error('name', lang('The file could not be renamed on the file system. Check write permission for the file directory.'));\n\n        return array('ok' => false,", $source, 'a failed rename stops the save with a message');
}
