<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the External API files resource (includes/api/resources/files.php):
 * the list and the single read name only files the site serves to anyone. A
 * file uploaded with a submitted form or a comment (files.attachment = 1) sits
 * in the field's upload folder, which may be public, yet get_file.php opens it
 * only to people who may see its record; the API must not list it either.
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
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/files.php');

// The shared condition keeps the public-folder rule and leaves attachments out.
function test_api_files_public_clause_leaves_out_attachments()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/resources/files.php');
	$clause = pg_files_public_sql_for(array(2));

	pg_assert_contains('return pg_files_public_sql();', $source, 'the resolved public folders');
	pg_assert_contains('(files.folder IN (2))', $clause, 'public folders only');
	pg_assert_contains("files.attachment = '0'", $clause, 'form and comment uploads left out');
}

// The list, its count and the single read all go through that condition.
function test_api_files_reads_use_the_public_clause()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/resources/files.php');

	foreach (array('api_files_list', 'api_files_get') as $function) {
		$start = strpos($source, 'function ' . $function . '(');
		pg_assert_true($start !== false, $function . ' exists');

		$end = strpos($source, "\nfunction ", $start + 10);
		$body = substr($source, $start, ($end === false ? strlen($source) : $end) - $start);

		pg_assert_contains('api_files_public_clause()', $body, $function . ' uses the public clause');
	}
}

// An upload's answer says whether the picture was made smaller; a read does
// not know it and says null.
function test_api_file_says_shrunk_after_an_upload()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/resources/files.php');

	pg_assert_contains('function api_file_present($row, $shrunk = null)', $source, 'a read does not know it');
	pg_assert_contains("'shrunk'      => (\$shrunk === null) ? null : (bool)\$shrunk,", $source, 'told by an upload');
	pg_assert_contains("\$shrunk = !empty(\$report['resized']);", $source, 'the product profile');
	pg_assert_contains('api_ok(api_file_present($row, $shrunk), 201);', $source, 'the upload answers it');
	pg_assert_same('boolean?', api_file_schema()['shrunk'], 'declared');
}
