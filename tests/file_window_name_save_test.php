<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the name a File Manager file window save stores. A name posted
 * unchanged is kept as stored: a file named before today's name rules (a
 * space, a plus sign) would otherwise be renamed on disk by a save of its
 * description alone, and every link to it would break. A changed name goes
 * through prepare_file_name() as every other way of naming a file does.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_file_save_name_keeps_unchanged_legacy_name()
{
	pg_assert_same('My File.pdf', pg_file_save_name('My File.pdf', 'My File.pdf'), 'legacy name posted as stored');
	pg_assert_same('My File.pdf', pg_file_save_name('  My File.pdf ', 'My File.pdf'), 'legacy name posted with spaces around');
	pg_assert_same('a+b,c.jpg', pg_file_save_name('a+b,c.jpg', 'a+b,c.jpg'), 'plus sign and comma kept');
}

function test_file_save_name_prepares_changed_name()
{
	pg_assert_same(prepare_file_name('New Name.pdf'), pg_file_save_name('New Name.pdf', 'My File.pdf'), 'changed name prepared');
	pg_assert_same(prepare_file_name('My File 2.pdf'), pg_file_save_name(' My File 2.pdf ', 'My File.pdf'), 'changed name trimmed and prepared');
	pg_assert_same('report.pdf', pg_file_save_name('report.pdf', 'report.pdf'), 'clean name unchanged');
}

// The file window's save handler asks the helper, never prepare_file_name()
// on the posted name directly.
function test_file_window_save_uses_save_name()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/explorer/handle_file_window.php');
	pg_assert_true(strpos($source, 'pg_file_save_name($requested_name, $file[\'name\'])') !== false, 'handler keeps an unchanged name');
	pg_assert_true(strpos($source, 'prepare_file_name($requested_name)') === false, 'handler does not prepare an unchanged name');
}
