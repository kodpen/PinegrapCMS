<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for Import ZIP File (import_zip.php) and the helpers it shares in
 * update_imported_items.php: names and folders taken from the archive, the
 * page markup it keeps and the references it rewrites.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/update_imported_items.php');

function import_zip_hunt_source()
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/import_zip.php');
}

// With a tag, images/logo.png and blog/images/logo.png both want
// logo-tag.png. The second must not take the first one's name as an "old
// file" and rename it to a backup: the first one's pages would then show the
// second one's picture.
function test_import_zip_never_backs_up_a_file_of_the_same_import()
{
	$source = import_zip_hunt_source();
	pg_assert_contains('$imported_file_ids = array();', $source, 'the ids this import wrote are kept');
	pg_assert_contains("isset(\$imported_file_ids[(int) \$old_file['id']])", $source, 'a file of this import is never backed up');
	pg_assert_contains('$imported_file_ids[(int) $file_id] = true;', $source, 'each written file is remembered');
}
