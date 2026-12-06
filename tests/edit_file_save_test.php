<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Edit File screen's save (edit_file.php): what it refuses
 * before it writes, which folder it stores, the order of its copies and
 * checks, and what its activity lines name.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The POST branch of the screen: everything after its token check.
function edit_file_save_source()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/edit_file.php');
	$start = strpos($source, "} else {\n    validate_token_field();");

	pg_assert_true($start !== false, 'the POST branch is found');

	return substr($source, $start);
}

// A file in the Recycle Bin is refused before any write other than Delete:
// the folder list leaves the bin out, so a Save moved the file out of the
// bin to the list's first folder without its restore record.
function test_edit_file_refuses_a_binned_file_after_delete_and_before_any_write()
{
	$source = edit_file_save_source();
	$check = strpos($source, "pg_recycle_is_inside((int) \$row['folder'])");

	pg_assert_true($check !== false, 'the stored folder is asked about the bin');
	pg_assert_true($check > strpos($source, 'db_q("DELETE FROM files'), 'Delete still runs for a binned file');
	pg_assert_true($check < strpos($source, '// ROTATE IMAGE'), 'asked before the rotate');
	pg_assert_true($check < strpos($source, '// WEBP COPY'), 'asked before the WebP copy');
	pg_assert_true($check < strpos($source, '// DUPLICATE'), 'asked before the duplicate');
	pg_assert_contains('pg_recycle_binned_message(', $source, 'answered with the bin\'s own sentence');
}

// The folder a save, a WebP copy or a raster copy stores is checked once:
// never the bin, never 0, the stored folder when none is posted.
function test_edit_file_destination_folder_is_checked_and_stored_as_checked()
{
	$source = edit_file_save_source();

	pg_assert_contains("\$folder_id = isset(\$_POST['folder']) ? (int) \$_POST['folder'] : (int) \$row['folder'];", $source, 'one folder id');
	pg_assert_contains('pg_recycle_is_inside($folder_id)', $source, 'the bin is no destination');
	pg_assert_contains('($folder_id <= 0)', $source, 'no file without a folder');
	pg_assert_same(2, substr_count($source, "\$_POST['folder']"), 'the posted folder is read only there');
}

// Replacing an SVG with its PNG, JPEG or WebP goes on through the save: the
// name, folder, description and design flag typed beside it are stored, and
// the site settings that named the SVG (logo, icon) follow the new name. The
// replace used to write its own row and leave, dropping all of that.
function test_edit_file_svg_replace_goes_on_through_the_save()
{
	$source = edit_file_save_source();
	$start = strpos($source, '// SVG → RASTER CONVERSION');
	$replace = strpos($source, '// Overwrite: replace SVG');
	$save = strpos($source, '// SAVE / SAVE & RETURN');

	pg_assert_true(($start !== false) && ($replace > $start) && ($save > $replace), 'the conversion block is found');

	$block = substr($source, $start, $replace - $start);
	$branch = substr($source, $replace, $save - $replace);

	pg_assert_contains("\$stored_file_extension === 'svg'", $block, 'only an SVG is converted');
	pg_assert_contains('$save_pressed', $block, 'only on Save and Save & Return, as the screen sends it');
	pg_assert_true(strpos($branch, 'UPDATE files') === false, 'no row of its own');
	pg_assert_true(strpos($branch, 'exit();') === false, 'no redirect of its own');
	pg_assert_contains('$sql_size = ', $branch, 'the save stores the new size');
	pg_assert_contains('$file_extension = $target_ext;', $branch, 'and the new type');
}

// A save the screen refuses (a name in use, the signing key renamed) is
// refused before the WebP copy is written: the copy used to be made first,
// and every retry of the refused save added one more.
function test_edit_file_save_refusals_come_before_the_webp_copy()
{
	$source = edit_file_save_source();
	$pressed = strpos($source, '$save_pressed = ');
	$taken = strpos($source, "check_name_availability(array('name' => \$name,");
	$withheld = strpos($source, "pg_file_withheld(\$row['name'])");
	$copy = strpos($source, '// WEBP COPY');

	pg_assert_true(($pressed !== false) && ($pressed < $taken), 'the pressed button is known first');
	pg_assert_true(($taken !== false) && ($taken < $copy), 'a name in use is refused before the copy');
	pg_assert_true(($withheld !== false) && ($withheld < $copy), 'the signing key is refused before the copy');
	pg_assert_same(1, substr_count($source, "check_name_availability(array('name' => \$name,"), 'asked once');
}
