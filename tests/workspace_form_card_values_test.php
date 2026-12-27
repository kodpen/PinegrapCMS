<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the fields a submission's card and {{form_fields}} print
 * (ws_events_form_values()): "(file attached)" and "(signed)" only where a
 * file stands behind the answer, an empty field left out.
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
require_once(__DIR__ . '/helpers/source_reader.php');

/**
 * @param array $rows  [label, field type, data, file_id, stored file id]
 * @param int   $limit
 * @return array|null label => value of submission 7
 */
function workspace_form_card_values_run($rows, $limit = 0)
{
	$items = array();

	foreach ($rows as $index => $row) {
		$items[] = array('form_id' => 7, 'form_field_id' => $index + 1, 'name' => 'f' . $index, 'data' => $row[2], 'file_id' => $row[3], 'stored_file_id' => $row[4],
			'data_type' => 'standard', 'label' => $row[0], 'type' => $row[1], 'wysiwyg' => 0, 'office_use_only' => 0);
	}

	$got = pg_test_php_run("define('PG_FUNCTIONS_DIR', \$pg_dir);\n"
		. 'function lang($text) { return $text; } function db_items($sql) { return ' . var_export($items, true) . "; }\n"
		. preg_replace('/^\s*require_once\(.*$/m', '', pg_test_function_source('ws_events_form_values'))
		. "\necho json_encode(ws_events_form_values(array(7), " . (int) $limit . ')[7] ?? array());');

	return (is_array($got) && !isset($got['error'])) ? array_column($got, 1, 0) : $got;
}

function test_workspace_form_card_values_name_a_file_only_where_one_is()
{
	$got = workspace_form_card_values_run(array(
		array('Cover', 'file upload', '', 0, null),
		array('Photo', 'file upload', '', 12, 12),
		// Its file was deleted in the File Manager.
		array('Deleted', 'file upload', '', 13, null),
		array('Unsigned', 'signature', '', 0, null),
		array('Signed', 'signature', '', 14, 14),
		// The field was deleted, its answer kept.
		array('Old field', null, '', 15, 15),
		array('Name', 'text box', 'Ada', 0, null),
		array('Empty', 'text box', '', 0, null),
	));

	if ($got === null) {
		return;
	}

	pg_assert_same(array('Photo' => '(file attached)', 'Signed' => '(signed)', 'Old field' => '(file attached)', 'Name' => 'Ada'), $got);
}

function test_workspace_form_card_values_empty_file_takes_no_place()
{
	$got = workspace_form_card_values_run(array(array('Cover', 'file upload', '', 0, null), array('Name', 'text box', 'Ada', 0, null)), 1);

	if ($got !== null) {
		pg_assert_same(array('Name' => 'Ada'), $got, 'the first field shown is the first one filled in');
	}
}
