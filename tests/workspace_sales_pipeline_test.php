<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Sales pipeline: the starter of the Data list's "New table"
 * window (includes/workspace/wtable_starters.php) that links each row to a
 * contact and opens on the Board view, and the customer card's section that
 * lists the table rows linking the customer (includes/workspace/customer.php,
 * assets/js/workspace_customer.js).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtables.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_starters.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/language_map.php');

// The starter's columns by type: a status column of stages, a contact link,
// value, owner and the next step's date.
function test_workspace_sales_pipeline_starter_columns()
{
	$starters = ws_wtable_starters();

	pg_assert_true(isset($starters['sales']), 'a Sales pipeline starter');

	if (!isset($starters['sales'])) {
		return;
	}

	$types = array();

	foreach ($starters['sales']['columns'] as $column) {
		$types[$column['type']] = $column;
	}

	foreach (array('text', 'link', 'status', 'money', 'person', 'date') as $type) {
		pg_assert_true(isset($types[$type]), 'a ' . $type . ' column');
	}

	pg_assert_same(array('contact'), $types['link']['options']['kinds'] ?? null, 'the link takes a contact only');
	pg_assert_same(array('New lead', 'Contacted', 'Proposal sent', 'Won', 'Lost'), array_column($types['status']['options']['choices'] ?? array(), 'label'), 'the stages');

	// No column name another screen gives another sense in Turkish.
	$map = pg_test_language_map('tr');

	foreach ($starters['sales']['columns'] as $column) {
		pg_assert_true(isset($map[$column['name']]), $column['name'] . ' has Turkish');
	}

	pg_assert_same('Satış hattı', $map[$starters['sales']['name']] ?? '', 'the name in Turkish');
	pg_assert_same('Sonraki adım tarihi', $map['Next step date'] ?? '', 'the date column is not "İleri"');
}

// Only the Sales pipeline opens on the Board view.
function test_workspace_sales_pipeline_opens_on_the_board()
{
	pg_assert_same('&view=board', ws_wtable_starter_view_query('sales'));
	pg_assert_same('', ws_wtable_starter_view_query('checklist'));
	pg_assert_same('', ws_wtable_starter_view_query('contacts'));
	pg_assert_same('', ws_wtable_starter_view_query('nope'));

	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/workspace_wtables.php');

	pg_assert_contains("\$back = \$self_url . '?id=' . (int) \$result['table_id'] . ws_wtable_starter_view_query(\$starter);", $screen, 'the New table window goes to the starter\'s view');

}

// A row's stage: the label of its first status column's choice.
function test_workspace_sales_pipeline_row_status_text()
{
	$columns = array(
		'3' => array('type' => 'text', 'options' => array()),
		'4' => array('type' => 'status', 'options' => array('choices' => array(array('key' => 's1', 'label' => 'New lead'), array('key' => 's2', 'label' => 'Won')))),
		'5' => array('type' => 'status', 'options' => array('choices' => array(array('key' => 's1', 'label' => 'Other')))),
	);

	pg_assert_same('Won', ws_wtable_row_status_text($columns, array('3' => 'Deal', '4' => 's2', '5' => 's1')));
	pg_assert_same('Other', ws_wtable_row_status_text($columns, array('3' => 'Deal', '5' => 's1')), 'an empty first status gives way');
	pg_assert_same('', ws_wtable_row_status_text($columns, array('4' => 's9')), 'a removed choice says nothing');
	pg_assert_same('', ws_wtable_row_status_text(array(), array('4' => 's1')));
}

// The card's section: each row with its table, its stage, its day and the
// row form that opens it.
function test_workspace_sales_pipeline_card_rows()
{
	$rows = array(
		array('id' => 41, 'table_id' => 7, 'table' => 'Sales pipeline', 'access' => 'edit', 'title' => 'Website renewal', 'status' => 'Proposal sent', 'updated_at' => mktime(12, 0, 0, 3, 10, 2026)),
		array('id' => 42, 'table_id' => 8, 'table' => 'Checklist', 'access' => 'view', 'title' => 'Row 2', 'updated_at' => 0),
	);

	pg_assert_same(array(
		array('id' => 41, 'title' => 'Website renewal', 'table' => 'Sales pipeline', 'status_text' => 'Proposal sent', 'date_text' => pg_short_time_text(mktime(12, 0, 0, 3, 10, 2026), 'date'), 'url' => '/p/workspace_wtables.php?id=7&row=41#ws-wt-row-form'),
		array('id' => 42, 'title' => 'Row 2', 'table' => 'Checklist', 'status_text' => '', 'date_text' => '', 'url' => '/p/workspace_wtables.php?id=8&row=42#ws-wt-row-form'),
	), ws_customer_card_table_rows($rows, '/p/'));
}

// The card reads the rows through the reader's table access, from the
// record tags of the customer and its ties, and the screen draws them.
function test_workspace_sales_pipeline_card_reads_and_draws()
{
	$card = pg_test_function_source('ws_customer_card');

	pg_assert_contains('ws_customer_card_table_rows(ws_customer_table_rows_read($viewer, $identity, WS_CUSTOMER_SUMMARY_ROWS), $base)', $card, 'the card reads the rows');
	pg_assert_contains("\$card['sections']['table_rows']", $card, 'a section of its own');

	$read = pg_test_function_source('ws_customer_table_rows_read');

	pg_assert_contains("source_type = 'wtable_row'", $read, 'only the rows\' tags');
	pg_assert_contains('ws_ref_rows_open($viewer, $sources[\'wtable_row\']', $read, 'each row through its table\'s access');

	$open = pg_test_function_source('ws_ref_rows_open');

	pg_assert_contains('ws_wtable_row_status_text($columns, $cells)', $open, 'a row carries its stage');

	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_customer.js');

	pg_assert_contains('sections.table_rows', $js, 'the card draws the section');
	pg_assert_true(isset(ws_customer_js_strings()['cust_table_rows']), 'its title is in the strings');
}

// A deal's card and cell name the contact when the reader may see them, and
// keep the kind and number otherwise.
function test_workspace_sales_pipeline_names_the_contact()
{
	$column = array('name' => 'Contact', 'type' => 'link', 'options' => array('kinds' => array('contact')));
	$value = array('kind' => 'contact', 'id' => 12);
	$names = ws_wtable_record_names_known(array(
		'contact:12' => array('label' => 'Selin Aydın', 'known' => true),
		'contact:13' => array('label' => 'Contact', 'known' => false),
	));

	pg_assert_same(array('contact:12' => 'Selin Aydın'), $names, 'only the known ones');
	pg_assert_same('Selin Aydın', ws_wtable_screen_cell_text($column, $value, ws_wtable_people_with_records(array(), $names)), 'the name');
	pg_assert_same('contact #13', ws_wtable_screen_cell_text($column, array('kind' => 'contact', 'id' => 13), ws_wtable_people_with_records(array(), $names)), 'not one the reader may not see');
	pg_assert_same('contact #12', ws_wtable_screen_cell_text($column, $value), 'a download keeps what the import reads');
	pg_assert_same(false, strpos(pg_test_function_source('ws_wtable_export_write'), 'ws_wtable_record_names('), 'and names nobody');
}
