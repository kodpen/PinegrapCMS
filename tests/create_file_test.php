<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the File Manager's Create File screen (create_file.php): the
 * posted type, the name a typed name and a type give, and the request
 * guards the screen runs before it writes a file.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Only the types the screen offers are taken; capitals and spaces are the
// same type, anything else (another extension, a list, nothing) is none.
function test_create_file_type()
{
	pg_assert_same('txt', pg_create_file_type('txt'), 'plain text');
	pg_assert_same('css', pg_create_file_type(' CSS '), 'capitals and spaces');
	pg_assert_same('svg', pg_create_file_type('svg'), 'svg');
	pg_assert_same('', pg_create_file_type('html'), 'a type the screen does not offer');
	pg_assert_same('', pg_create_file_type('php'), 'a refused extension');
	pg_assert_same('', pg_create_file_type('t x'), 'a space inside');
	pg_assert_same('', pg_create_file_type(''), 'empty');
	pg_assert_same('', pg_create_file_type(array('js')), 'a list');
	pg_assert_same('', pg_create_file_type(null), 'not given');
}

// The type gives the extension: a typed copy of it at the end is not
// doubled, another extension typed stays part of the name.
function test_create_file_typed_name()
{
	pg_assert_same('notes.txt', pg_create_file_typed_name('notes', 'txt'), 'name and type');
	pg_assert_same('style.css', pg_create_file_typed_name('style.css', 'css'), 'typed extension not doubled');
	pg_assert_same('style.css', pg_create_file_typed_name(' style.CSS ', 'css'), 'typed extension in capitals');
	pg_assert_same('jquery.min.js', pg_create_file_typed_name('jquery.min', 'js'), 'a dot inside the name');
	pg_assert_same('data.json.txt', pg_create_file_typed_name('data.json', 'txt'), 'another extension stays');
	pg_assert_same('.css', pg_create_file_typed_name('.css', 'css'), 'only the extension is left for prepare_file_name()');
	pg_assert_same('Özet.txt', pg_create_file_typed_name('Özet', 'txt'), 'multibyte name');
	pg_assert_same('.txt', pg_create_file_typed_name(array('x'), 'txt'), 'a list is no name');
}

// A body over post_max_size is refused instead of the empty form drawn
// again, and a field sent as a list counts as not given, before anything
// reads them.
function test_create_file_request_guards()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/create_file.php');
	$init = strpos($source, "include('init.php');");
	$refuse = strpos($source, 'pg_upload_refuse_discarded_body();');
	$single = strpos($source, "pg_request_single_values(array('name', 'type', 'folder', 'description', 'code', 'design'));");
	$read = strpos($source, "\$_POST['type']");

	pg_assert_true($init !== false && $refuse !== false && $refuse > $init, 'discarded body refused after init.php');
	pg_assert_true($single !== false && $read !== false && $single < $read, 'list values dropped before the fields are read');
	pg_assert_true(strpos($source, 'pg_create_file_type(') !== false, 'the posted type is checked');
	pg_assert_true(strpos($source, 'FROM folder WHERE folder_id') !== false, 'the folder must exist');
}
