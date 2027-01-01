<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The import's mapping step says at the field when a formatted text goes to
 * a plain one: which fields are plain, which rows carry a formatted text in
 * every source that brings posts, and the screen's note.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/importers.php');

foreach (array('wordpress', 'squarespace', 'webflow', 'wix') as $_plain_field_kind) {
	pg_import_reader_load($_plain_field_kind);
}

function _import_plain_formatted($rows)
{
	return array_keys(array_filter($rows, function ($row) {
		return !empty($row['formatted']);
	}));
}

function _import_plain_file($text)
{
	$file = tempnam(sys_get_temp_dir(), 'pgplain');
	file_put_contents($file, $text);

	return $file;
}

function test_import_plain_field()
{
	pg_assert_true(pg_import_field_plain('text area', '0'), 'a text area without the editor');
	pg_assert_true(pg_import_field_plain('text box', '1'), 'a text box is never rich');
	pg_assert_false(pg_import_field_plain('text area', '1'), 'a rich text area');
	pg_assert_false(pg_import_field_plain('date', '0'), 'a date holds no text');
}

function test_import_formatted_rows_of_posts()
{
	pg_assert_same(array('body'), _import_plain_formatted(pg_import_wordpress_mapping()), 'WordPress, and Squarespace\'s site content');
}

function test_import_formatted_columns_of_a_collection()
{
	$file = _import_plain_file("Name,Slug,Collection ID,Item ID,Post Body,Post Summary\n"
		. "First,first,c1,i1,,Short words\n"
		. "Second,second,c1,i2,\"<h2>Head</h2><p>Text, more</p>\",5 < 6 words\n");
	$rows = pg_import_webflow_mapping($file);
	$wix = pg_import_collection_mapping($file, 'wix');
	unlink($file);

	pg_assert_same(array('col_4'), _import_plain_formatted($rows), 'the column whose cells hold HTML, a later row counts');
	pg_assert_same(array('col_4'), _import_plain_formatted($wix), 'Wix');
	pg_assert_same(array(), _import_plain_formatted(pg_import_collection_mapping('', 'webflow')), 'no file');
}

function test_import_screen_says_it_at_the_field()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/import.php');

	pg_assert_contains("pg_import_field_plain(\$row['type'], \$row['wysiwyg'])", $source, 'each offered field says whether it is plain');
	pg_assert_contains("!empty(\$row['formatted'])", $source, 'only a formatted row carries the note');
	pg_assert_contains('document.addEventListener("change", warn);', $source, 'said as soon as a field is chosen');
}
