<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for which files a record (a submitted form or collection item)
 * owns (includes/fn/record_files.php): only an upload (files.attachment = 1)
 * that nothing else names goes with the record; a library picture chosen in
 * the Preview stays. Every door that lets a record's file go asks the same
 * question, and the uploads only removed revisions name go with them.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The source of one function, read from its file.
function pg_test_record_files_function_source($name)
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_writes.php');

	if (!function_exists($name)) {
		return '';
	}

	$function = new ReflectionFunction($name);
	$lines = file($function->getFileName());

	return implode('', array_slice($lines, $function->getStartLine() - 1, $function->getEndLine() - $function->getStartLine() + 1));
}

// A file is deleted only after the ownership question, never straight from what form_data names.
function pg_test_record_files_door($label, $source)
{
	pg_assert_true($source !== '', $label . ': source read');

	$asked = strpos($source, 'pg_record_files_owned(');
	$deleted = strpos($source, 'DELETE FROM files');

	pg_assert_true($asked !== false, $label . ': asks pg_record_files_owned()');
	pg_assert_true(($deleted === false) || (($asked !== false) && ($asked < $deleted)), $label . ': asks before it deletes a files row');
}

// Only an upload nothing else names is the record's; a library picture (attachment 0) never is.
function test_record_file_ownership_owned_ids()
{
	$files = array(
		array('id' => '5', 'attachment' => '1'),
		array('id' => '6', 'attachment' => '0'),
		array('id' => '7', 'attachment' => '1'),
		array('id' => '8', 'attachment' => '1'),
	);

	pg_assert_same(array(5, 8), pg_record_file_owned_ids($files, array('7')), 'the library picture and the shared upload stay');
	pg_assert_same(array(), pg_record_file_owned_ids(array(array('id' => '6', 'attachment' => '0')), array()), 'a library picture named by nothing else still stays');
	pg_assert_same(array(), pg_record_file_owned_ids(array(), array()));
	pg_assert_same(array(), pg_record_file_owned_ids(array(array('id' => '0', 'attachment' => '1')), array()), 'no id, no file');
}

// The file ids a revision's values_json holds: {"file_id": n} values only.
function test_record_file_ownership_revision_file_ids()
{
	$rows = array(
		'{"3":["Ali"],"4":[{"file_id":12}],"9":[{"file_id":7},{"file_id":12}]}',
		'{"4":[{"file_id":13}]}',
		'not json',
		'{"4":{"file_id":14}}',
		'{"5":["{\"file_id\":99}"]}',
	);

	pg_assert_same(array(7, 12, 13, 14), pg_record_revision_file_ids($rows));
}

// The pattern a revision names a file by is exact: 1 never matches 12.
function test_record_file_ownership_revision_pattern()
{
	pg_assert_same('%{"file_id":12}%', pg_record_revision_file_pattern(12));
	pg_assert_same(json_encode(array('4' => array(array('file_id' => 12)))), '{"4":[{"file_id":12}]}', 'values_json writes a file as the pattern reads it');
}

// Every door that lets a record's file go asks the one question first.
function test_record_file_ownership_doors()
{
	pg_test_record_files_door('pg_submitted_form_remove_upload()', pg_test_record_files_function_source('pg_submitted_form_remove_upload'));
	pg_test_record_files_door('pg_submitted_form_delete()', pg_test_record_files_function_source('pg_submitted_form_delete'));
	pg_assert_contains("array('form_signatures' => \"form_id = '\" . \$form_id . \"'\")", pg_test_record_files_function_source('pg_submitted_form_delete'), 'the record\'s own signature row does not keep its drawing');

	foreach (array('delete_fields.php', 'edit_field.php') as $file) {
		pg_test_record_files_door($file, (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));
	}

	// The erasure scope keeps only the form uploads the record owns.
	$scope = pg_test_record_files_function_source('pg_privacy_erase_form_file_ids');
	pg_assert_contains('pg_record_files_owned(', $scope, 'erasure scope asks for form_data files');
	pg_assert_contains('pg_record_revision_files_unnamed(', $scope, 'erasure scope takes the uploads only erased revisions name');
}

// Removed revisions take the uploads only they named: record delete, trim, the sweep's orphans.
function test_record_file_ownership_revisions_release()
{
	pg_assert_contains('pg_record_revisions_forget(', pg_test_record_files_function_source('pg_submitted_form_delete'), 'a deleted record forgets its History');

	foreach (array('pg_record_revisions_forget', 'pg_record_revisions_trim', 'pg_record_revisions_sweep') as $name) {
		$source = pg_test_record_files_function_source($name);
		pg_assert_true(strpos($source, 'DELETE FROM record_revisions') === false, $name . ': deletes rows only through pg_record_revisions_delete_where()');
		pg_assert_contains('pg_record_revisions_delete_where(', $source, $name);
	}

	pg_assert_contains('pg_record_revision_files_unnamed(', pg_test_record_files_function_source('pg_record_revisions_delete_where'));
}

// The question checks the other places a file is held by id, the record's History included.
function test_record_file_ownership_other_uses()
{
	$uses = pg_record_file_id_uses();

	foreach (array('form_signatures', 'comments', 'contacts', 'chat_messages', 'volunteer_documents') as $table) {
		pg_assert_true(isset($uses[$table]), $table . ' is a use');
	}

	pg_assert_false(isset($uses['form_data']), 'form_data is asked on its own, with the rows that go');
	pg_assert_false(isset($uses['file_versions']), 'a file\'s own versions are not a use');
}
