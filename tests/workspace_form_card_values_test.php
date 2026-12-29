<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the fields a submission's card and {{form_fields}} print
 * (ws_events_form_values()): "(file attached)" and "(signed)" only where a
 * file stands behind the answer, an empty field left out, a day and an hour
 * as the site writes them.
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

	$got = pg_test_php_run("define('PG_FUNCTIONS_DIR', \$pg_dir); define('DATE_FORMAT', 'day_month'); define('TIME_FORMAT', 'twenty_four_hours');\n"
		. 'function lang($text) { return $text; } function db_items($sql) { return ' . var_export($items, true) . "; }\n"
		. preg_replace('/^\s*require_once\(.*$/m', '', pg_test_function_source('ws_events_form_values'))
		. pg_test_function_source('ws_events_form_moment') . pg_test_function_source('pg_short_time_text')
		. pg_test_function_source('pg_short_time_pattern') . pg_test_function_source('pg_time_format_code')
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

function test_workspace_form_card_values_write_a_day_and_an_hour_as_the_site_does()
{
	$got = workspace_form_card_values_run(array(
		array('Day', 'date', '2026-12-28', 0, null),
		array('Visit', 'date and time', '2026-12-28 23:50:00', 0, null),
		array('Hour', 'time', '07:05:00', 0, null),
		array('No day', 'date', '0000-00-00', 0, null),
		// Typed before the field became a date.
		array('Words', 'date', 'next Monday', 0, null),
		array('Code', 'text box', '2026-12-28', 0, null),
	));

	if ($got !== null) {
		pg_assert_same(array('Day' => '28.12.2026', 'Visit' => '28.12.2026 23:50', 'Hour' => '07:05', 'Words' => 'next Monday', 'Code' => '2026-12-28'), $got);
	}
}
