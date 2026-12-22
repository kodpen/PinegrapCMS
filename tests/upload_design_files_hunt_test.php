<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Upload Design Files (add_design_file.php): the free name a file is stored
 * under when a file of that name sits on the disk with no record, a record
 * that cannot be written, a description posted as a list, and where the
 * fallback form lands.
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

function upload_design_files_hunt_source()
{
	return pg_test_read_source(PG_FUNCTIONS_DIR . '/add_design_file.php');
}

// The suffix get_unique_name() gives a taken file name, as a pure step.
function test_file_unique_suffix_name_counts_up_before_the_extension()
{
	pg_assert_same('logo[1].png', pg_file_unique_suffix_name('logo.png'));
	pg_assert_same('logo[2].png', pg_file_unique_suffix_name('logo[1].png'));
	pg_assert_same('README[1]', pg_file_unique_suffix_name('README'));
	pg_assert_same('archive.backup[1]', pg_file_unique_suffix_name('archive.backup'), 'a long extension takes the suffix at the end');

	$long = str_repeat('a', 96) . '.css';
	$next = pg_file_unique_suffix_name($long);
	pg_assert_same(100, mb_strlen($next), 'the name stays inside the 100-character column');
	pg_assert_same('[1].css', mb_substr($next, -7));
}

// A file on the disk with no record (a failed insert of an older version, a
// file copied there by hand) was written over: get_unique_name() reads the
// records and the web root, never the files directory.
function test_file_name_free_of_skips_names_held_on_the_disk()
{
	$held = array('logo.png' => true, 'logo[1].png' => true);
	$taken = function ($name) use ($held) {
		return isset($held[$name]);
	};

	pg_assert_same('logo[2].png', pg_file_name_free_of('logo.png', $taken));
	pg_assert_same('icon.png', pg_file_name_free_of('icon.png', $taken), 'a free name is kept');
}

function test_file_name_free_of_gives_up_after_its_limit()
{
	$always = function ($name) {
		return true;
	};

	pg_assert_same('', pg_file_name_free_of('logo.png', $always, 5), 'no endless loop when every name is held');
}

function test_add_design_file_asks_the_disk_for_the_name()
{
	$source = upload_design_files_hunt_source();

	pg_assert_contains('pg_file_name_free_of(', $source, 'the stored name is checked against the disk too');
	pg_assert_contains("file_exists(FILE_DIRECTORY_PATH . '/' . \$candidate)", $source, 'the files directory is read');
}

// A record that could not be written ended the whole batch in "Query
// failed." with status 200, which Dropzone counted as success, and left the
// copied file on the disk with no record.
function test_add_design_file_failed_insert_removes_the_file_and_goes_on()
{
	$source = upload_design_files_hunt_source();
	$insert = strpos($source, 'INSERT INTO files');
	$after = substr($source, $insert, 2500);

	pg_assert_true(strpos($source, "db(\n            \"INSERT INTO files") === false, 'the insert does not go through db(), which stops the request');
	pg_assert_contains('db_q(', substr($source, $insert - 200, 300), 'the insert answers false instead');
	pg_assert_contains("@unlink(FILE_DIRECTORY_PATH . '/' . \$file_name);", $after, 'the copied file is taken back out');
	pg_assert_contains('$failed_files[] = array(', $after, 'the file is named among the failed ones');
}

// A description posted as a list reached escape() and threw on PHP 8.
function test_add_design_file_description_read_as_text()
{
	$source = upload_design_files_hunt_source();

	pg_assert_false(strpos($source, "escape(\$_POST['description'] ?? '')") !== false, 'the raw description is not escaped as is');
	pg_assert_contains("is_string(\$_POST['description'] ?? null)", $source);
}

// The fallback form (no Dropzone) went to the bare list and dropped send_to,
// while the Dropzone path and the back arrow keep it.
function test_add_design_file_fallback_keeps_send_to()
{
	$source = upload_design_files_hunt_source();
	$fallback = substr($source, strpos($source, "if ((\$_POST['fallback'] ?? '') == 'true') {"));

	pg_assert_contains('pg_safe_redirect_path(pg_send_to_url(', $fallback, 'the fallback lands where send_to says, checked');
}
