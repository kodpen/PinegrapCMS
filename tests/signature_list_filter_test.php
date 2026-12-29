<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a widget's filter on a signature field
 * (pg_sw_form_list_filter_sql() of includes/fn/widgets.php): the field is
 * compared by the name of its file, as a file upload field is, so the filter
 * asks whether the record is signed. The held copy of the rule is tested in
 * record_files_test.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/php_run.php');

// Every operator over a form with a signature, a file upload and a text box:
// field => list of the WHERE parts, the field's id written as N. Null when
// PHP cannot be started again.
function _signature_list_filter_run()
{
	static $answer = false;
	if ($answer !== false) {
		return $answer;
	}
	return $answer = pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function e($text) { return addslashes($text); }
function escape_like($text) { return addcslashes($text, '\\%_'); }
function pg_coll_ready() { return true; }
function pg_schema_has($table, $column = null) { return true; }
function pg_site_datetime_sql($column) { return $column; }
function pg_coll_field_kind($kind, $type) { return $kind; }
function db_items($sql) {
	$rows = array();
	foreach (array('sign' => 'signature', 'cover' => 'file upload', 'title' => 'text box') as $name => $type) {
		$rows[] = array('id' => (string) (count($rows) + 1), 'name' => $name, 'label' => '', 'type' => $type, 'multiple' => '0', 'collection_kind' => '', 'reference_page_id' => '0');
	}
	return $rows;
}
require $pg_dir . '/includes/fn/forms.php';
require $pg_dir . '/includes/fn/duration_field.php';
require $pg_dir . '/includes/fn/content.php';
require $pg_dir . '/includes/fn/widgets.php';
$out = array();
foreach (array('sign', 'cover', 'title') as $field) {
	foreach (array(
		array('is not equal to', '', ''), array('is equal to', '', ''), array('contains', 'sig', ''), array('does not contain', 'sig', ''),
		array('is less than', '2026-01-01', ''), array('is less than or equal to', '5', ''),
		array('is greater than', '2026-01-01', ''), array('is greater than or equal to', '', 'current date'),
	) as $asked) {
		$sql = pg_sw_form_list_filter_sql(12, array(array('field' => $field, 'operator' => $asked[0], 'value' => $asked[1], 'dynamic_value' => $asked[2], 'dynamic_value_attribute' => '')));
		$out[$field][] = $sql['missing'] + $sql['invalid'] > 0 ? 'closed' : preg_replace("/form_field_id = '\d+'/", "form_field_id = 'N'", $sql['where']);
	}
}
echo json_encode($out);
PHP
	);
}

function test_signature_list_filter_asks_whether_it_is_signed()
{
	$run = _signature_list_filter_run();
	if ($run === null) {
		return;
	}
	$name = "(SELECT files.name FROM form_data LEFT JOIN files ON form_data.file_id = files.id WHERE (form_data.form_id = forms.id) AND (form_data.form_field_id = 'N') LIMIT 1)";

	pg_assert_false(isset($run['error']), isset($run['error']) ? $run['error'] : '');
	pg_assert_same(" AND (IFNULL($name, '') != '')", $run['sign'][0], 'signed');
	pg_assert_same(" AND (IFNULL($name, '') = '')", $run['sign'][1], 'not signed, or its file deleted');
}

function test_signature_list_filter_answers_as_a_file_upload()
{
	$run = _signature_list_filter_run();
	if ($run === null) {
		return;
	}

	pg_assert_same($run['cover'], $run['sign'], 'every operator');
	pg_assert_contains('(SELECT form_data.data FROM', $run['title'][0], 'a text box keeps its own value');
}
