<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The SEO audit's rows of a record: what a record deleted for good takes
 * with it (pg_seo_record_delete_sql()), and the paths that delete one.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/seo_record.php');

function seo_record_test_source($name)
{
	$function = new ReflectionFunction($name);
	$lines = pg_test_read_source_lines($function->getFileName());

	return implode('', array_slice($lines, $function->getStartLine() - 1, $function->getEndLine() - $function->getStartLine() + 1));
}

// Scores, findings, the links on the record and the links to it go.
function test_seo_record_delete_sql_takes_every_row_of_the_record()
{
	pg_assert_same(
		array(
			'seo_record'  => "DELETE FROM seo_record WHERE submitted_form_id IN (12,7)",
			'seo_issue'   => "DELETE FROM seo_issue WHERE (entity_type = 'record') AND (entity_id IN (12,7))",
			'seo_link'    => "DELETE FROM seo_link WHERE (from_type = 'record') AND (from_id IN (12,7))",
			'seo_link_to' => "DELETE FROM seo_link WHERE (to_type = 'record') AND (to_id IN (12,7))",
		),
		pg_seo_record_delete_sql(array(12, '7')),
		'four statements, by kind and id'
	);
}

// A page or a product with the same id keeps its rows: every statement on a
// shared table names the kind.
function test_seo_record_delete_sql_names_the_kind()
{
	$sql = pg_seo_record_delete_sql(array(3));

	pg_assert_contains("entity_type = 'record'", $sql['seo_issue']);
	pg_assert_contains("from_type = 'record'", $sql['seo_link']);
	pg_assert_contains("to_type = 'record'", $sql['seo_link_to']);
	pg_assert_false(strpos($sql['seo_issue'], "'page'") !== false, 'never a page row');
}

// Ids are whole numbers once each; nothing is deleted without one.
function test_seo_record_delete_sql_cleans_the_ids()
{
	pg_assert_same(array(), pg_seo_record_delete_sql(array()), 'no ids');
	pg_assert_same(array(), pg_seo_record_delete_sql(array(0, -4, '', 'x')), 'no usable id');

	$sql = pg_seo_record_delete_sql(array('5', 5, '9 OR 1=1', 0));

	pg_assert_same("DELETE FROM seo_record WHERE submitted_form_id IN (5,9)", $sql['seo_record'], 'repeated and unsafe values dropped or cast');
}

// Every path that deletes a record for good clears its SEO rows: the panel's
// and the API's delete, the import's undo and the personal data erasure.
function test_seo_record_delete_is_called_where_a_record_goes()
{
	pg_assert_contains('pg_seo_record_delete(', seo_record_test_source('pg_seo_record_delete'), 'the writer');
	pg_assert_contains("pg_schema_has('seo_record')", seo_record_test_source('pg_seo_record_delete'), 'nothing before the upgrade step');

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_writes.php');
	pg_assert_contains('pg_seo_record_delete(array($form_id));', seo_record_test_source('pg_submitted_form_delete'), 'the delete of a record');

	require_once(PG_FUNCTIONS_DIR . '/includes/import/write_record.php');
	pg_assert_contains('pg_seo_record_delete(array($form_id));', seo_record_test_source('pg_import_unwrite_record'), 'the import undone');

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy.php');
	$tables = pg_privacy_erase_tables();
	pg_assert_same(array('submitted_form_id' => 'form_ids'), $tables['seo_record']['find'], 'the erasure finds the person\'s records');
	pg_assert_same('delete', $tables['seo_record']['action']);
	pg_assert_contains("pg_seo_record_delete(isset(\$scope['form_ids'])", seo_record_test_source('_pg_privacy_erase_apply_seo_record'), 'with their findings and links');
}

// The installer and the restore know the table.
function test_seo_record_is_a_software_table()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/install/index.php');

	pg_assert_contains("\t\t'seo_record',\n", $source, 'listed in get_tables()');
}
