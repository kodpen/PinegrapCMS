<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Data table row a flow added goes with its form submission: which linked
 * row counts, the counts by table, who writes the mark (added_by_flow), that
 * the bin and a restore keep it, and the retention job's Site Log line.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtables.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_rows.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_shares.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_bin.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/steps.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// A function's body without its comments.
function privacy_wtable_form_rows_test_code($function)
{
	return (string) preg_replace('~^\s*(//|\*|/\*\*).*$~m', '', pg_test_function_source($function));
}

// Only a record-link cell of a column the table has now links to a submission.
function test_privacy_wtable_links_form()
{
	$types = array('1' => 'link', '2' => 'text', '3' => 'number');

	pg_assert_true(pg_privacy_wtable_links_form($types, array('1' => array('kind' => 'form', 'id' => 7)), array(5, 7)), 'the link cell');
	pg_assert_true(pg_privacy_wtable_links_form($types, array('1' => array('kind' => 'form', 'id' => '7')), array(7)), 'an id stored as text');

	foreach (array(
		'another submission' => array('1' => array('kind' => 'form', 'id' => 8)),
		'another kind'       => array('1' => array('kind' => 'contact', 'id' => 7)),
		'an emptied cell'    => array('1' => null, '2' => 'Ada'),
		'a deleted column'   => array('9' => array('kind' => 'form', 'id' => 7)),
		'a number'           => array('3' => 7),
		'a text'             => array('2' => '{"kind":"form","id":7}'),
		'no id'              => array('1' => array('kind' => 'form')),
		'no cells'           => array(),
	) as $case => $cells) {
		pg_assert_false(pg_privacy_wtable_links_form($types, $cells, array(7)), $case);
	}
}

// Two numbers a table; a row of the bin counts with its table.
function test_privacy_wtable_form_tables()
{
	$row = function ($store, $table_id, $added) {
		return array('store' => $store, 'id' => 1, 'table_id' => $table_id, 'revision' => 1, 'added' => $added);
	};
	$tables = pg_privacy_wtable_form_tables(array($row('rows', 4, true), $row('bin', 4, true), $row('rows', 4, false), $row('rows', 2, false)), array(4 => 'Leads'));

	pg_assert_same(array(
		2 => array('name' => '#2', 'deleted' => 0, 'kept' => 1),
		4 => array('name' => 'Leads', 'deleted' => 2, 'kept' => 1),
	), $tables);
	pg_assert_same(array(), pg_privacy_wtable_form_tables(array(), array()), 'nothing linked');
}

// Nothing to look for reads nothing.
function test_privacy_wtable_form_scope_without_submissions()
{
	pg_assert_same(array('wtable_added_ids' => array(), 'wtable_bin_added_ids' => array(), 'wtable_form_rows' => array()), pg_privacy_wtable_form_scope(array()));
}

// The erasure and the forms rule both reach the rows, before the submissions
// whose ids find them.
function test_privacy_wtable_added_entries()
{
	$order = array_keys(pg_privacy_erase_tables());
	$labels = pg_privacy_erase_labels();

	foreach (array('ws_wtable_added', 'ws_wtable_bin_added') as $entry) {
		pg_assert_true(array_search($entry, $order, true) < array_search('forms', $order, true), $entry . ' runs before the submissions');
		pg_assert_true(isset($labels[$entry]), $entry . ' has a name');
		pg_assert_true(in_array($entry, pg_privacy_rule_entries('forms'), true), 'the forms rule runs ' . $entry);
		pg_assert_true(in_array($entry, pg_privacy_rule_entries('contacts'), true), 'the contacts rule runs ' . $entry);
		pg_assert_false(in_array($entry, pg_privacy_rule_entries('orders'), true), 'the orders rule does not run ' . $entry);
	}
}

// The mark comes from the flow box alone: as an argument of its own, never
// from the input an API caller fills, and no other caller passes it.
function test_wtable_row_flow_mark_is_written_by_the_flow_box_only()
{
	$store = privacy_wtable_form_rows_test_code('ws_wtable_row_create_store');

	pg_assert_contains('ws_wtable_flow_mark_value($flow_id)', $store);
	pg_assert_false(strpos($store, "input['added_by_flow']"), 'not read from the input');
	pg_assert_contains("ws_wtable_row_create(\$owner, \$table, array('cells' => \$cells), \$flow_id)", privacy_wtable_form_rows_test_code('ws_step_row_do'));

	$passing = array();

	foreach (array_merge(glob(PG_FUNCTIONS_DIR . '/*.php'), glob(PG_FUNCTIONS_DIR . '/includes/workspace/*.php'), glob(PG_FUNCTIONS_DIR . '/includes/fn/*.php')) as $file) {
		foreach (preg_split('/\n/', (string) file_get_contents($file)) as $line) {
			if (preg_match('/(?<!function )ws_wtable_row_create\(.*\$flow_id/', $line)) {
				$passing[] = basename($file);
			}
		}
	}

	pg_assert_same(array('steps.php'), $passing);
	pg_assert_false(strpos(privacy_wtable_form_rows_test_code('ws_wtable_row_update_store'), 'flow_mark'), 'a later edit leaves the mark');
}

// The mark is not handed out with a row.
function test_wtable_row_flow_mark_stays_inside()
{
	$record = array('id' => 1, 'position' => 1, 'revision' => 1, 'cells' => '{}', 'created_by' => 1, 'created_at' => 1, 'updated_by' => 1, 'updated_at' => 1, 'added_by_flow' => 6);
	$row = ws_wtable_row_out($record, array());

	pg_assert_false(array_key_exists('added_by_flow', $row));
	pg_assert_false(array_key_exists('added_by_flow', ws_wtable_row_present($row)));
}

// The bin's copy, the restored row and the entry put back all carry it.
function test_wtable_row_flow_mark_survives_the_bin()
{
	pg_assert_contains("ws_wtable_flow_mark_value((int) (\$row['added_by_flow'] ?? 0))", privacy_wtable_form_rows_test_code('ws_wtable_row_bin_put'));
	pg_assert_same(2, substr_count(privacy_wtable_form_rows_test_code('ws_wtable_row_restore_write'), "ws_wtable_flow_mark_value((int) (\$bin['added_by_flow'] ?? 0))"));
}

// A row that goes with its submission leaves no copy behind and starts no
// flow, whose event would keep its cells.
function test_privacy_wtable_added_row_leaves_no_copy()
{
	$code = privacy_wtable_form_rows_test_code('_pg_privacy_erase_apply_ws_wtable_added');

	pg_assert_contains('$events, false)', $code, 'no copy in the bin');
	pg_assert_contains("array('webhooks', 'notifications')", $code);
	pg_assert_false(strpos($code, "'flows'"), 'no flow event');
	pg_assert_contains('$to_bin && ws_wtable_bin_ready()', privacy_wtable_form_rows_test_code('ws_wtable_row_delete_store'));
}

// The Site Log line: each table's name and count over the submissions of the
// run; a table that lost no row is not named.
function test_privacy_rule_wtables_line()
{
	$deleted = pg_privacy_rule_wtables_add(array(), array(4 => array('name' => 'Leads', 'deleted' => 1, 'kept' => 3), 5 => array('name' => 'Team', 'deleted' => 0, 'kept' => 2)));
	$deleted = pg_privacy_rule_wtables_add($deleted, array(4 => array('name' => 'Leads', 'deleted' => 2, 'kept' => 0)));

	pg_assert_same(array(4 => array('name' => 'Leads', 'rows' => 3)), $deleted);
	pg_assert_contains('Leads: 3', pg_privacy_rule_wtables_line($deleted));
	pg_assert_same('', pg_privacy_rule_wtables_line(array()), 'nothing deleted writes no line');
}

// The erasure screen's card: both numbers by table, names escaped.
function test_privacy_erase_wtables_card()
{
	pg_assert_same('', pg_privacy_erase_wtables_card(array(), false), 'no card without a linked row');

	$card = pg_privacy_erase_wtables_card(array(4 => array('name' => 'Leads <b>', 'deleted' => 2, 'kept' => 1)), false);

	pg_assert_contains('Leads &lt;b&gt;', $card);
	pg_assert_true(preg_match('~>2</td>\s*<td class="text-end">1</td>~', $card) === 1, 'deleted, then kept');
}

// One step of its own for both tables, called once under its label.
function test_wtable_row_flow_step()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');

	pg_assert_same(1, preg_match_all('~\tupgrade_2026_11_0_wtable_row_flow\(\);\s+// 11\.0\.350\n~', $source));
	pg_assert_true(preg_match('/^function upgrade_2026_11_0_wtable_row_flow\(\) \{\n(.*?)\n\}\n/ms', $source, $match) === 1);
	pg_assert_contains("array('ws_wtable_rows', 'ws_wtable_row_bin')", $match[1]);
	pg_assert_contains("install_add_column(\$table, 'added_by_flow', \"INT UNSIGNED NOT NULL DEFAULT 0\")", $match[1]);
}

// The export: a count a table, no cell of a row, in the JSON and the summary.
function test_privacy_export_wtable_form_rows()
{
	$rows = pg_privacy_export_wtable_form_rows(array(4 => array('name' => 'Leads & co', 'deleted' => 2, 'kept' => 1)));

	pg_assert_same(array(array('record' => 'table_rows', 'table_id' => 4, 'table' => 'Leads & co', 'goes_with_submission' => 2, 'linked_but_kept' => 1)), $rows);

	$html = pg_privacy_export_wtable_form_html(array_merge(array(array('record' => 'channel', 'name' => 'General')), $rows));

	pg_assert_contains('<td>Leads &amp; co</td><td class="num">2</td><td class="num">1</td>', $html);
	pg_assert_same(1, substr_count($html, '<td>'), 'other records of the section are not listed');
	pg_assert_same('', pg_privacy_export_wtable_form_html(array(array('record' => 'channel'))), 'no table without a linked row');
}
