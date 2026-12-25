<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the steps of 2026.11.0 that add comments.announced_timestamp,
 * orders.erp_invoiced_outside, orders.payment_driver, orders.notes, the
 * table form_old_file and the columns for damaged stock, and turn the levels of Order Reports and the
 * standard fields of a form list view into plain text: each is called once under a label of its own and goes
 * through the guarded helpers, a column's step pauses before a copy, and the
 * installation baseline carries the same columns and table.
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

function columns_ahead_oc_test_source($path)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $path);
}

// A step function's body, '' when it is not there.
function columns_ahead_oc_test_step($name)
{
	preg_match('/^function upgrade_2026_11_0_' . $name . '\(\) \{\n(.*?)\n\}\n/ms', columns_ahead_oc_test_source('includes/migrations/2026.11.0.php'), $step);

	return isset($step[1]) ? $step[1] : '';
}

function test_columns_ahead_oc_each_step_is_called_once_under_a_label_of_its_own()
{
	$source = columns_ahead_oc_test_source('includes/migrations/2026.11.0.php');

	foreach (array('comment_announced', 'order_invoiced_outside', 'order_payment_driver', 'order_notes', 'form_old_file', 'order_report_levels', 'damaged_stock', 'form_list_view_fields') as $name) {
		pg_assert_same(1, preg_match_all('/^\tupgrade_2026_11_0_' . $name . '\(\); +\/\/ (11\.0\.\d+)$/m', $source, $call), $name . ' is called once under a label');

		$label = isset($call[1][0]) ? $call[1][0] : 'none';

		pg_assert_same(1, preg_match_all('/^\tupgrade_2026_11_0_\w+\(\); *\/\/ ' . preg_quote($label, '/') . '$/m', $source), $name . ' has a label of its own');
		pg_assert_same(1, preg_match_all('/^\/\/ ' . preg_quote($label, '/') . ' - /m', $source), $name . ' is described under the same label');
	}
}

function test_columns_ahead_oc_each_column_goes_through_the_guarded_helpers()
{
	$steps = array(
		'comment_announced' => array('comments', "'announced_timestamp' => \"INT UNSIGNED NOT NULL DEFAULT 0\","),
		'order_invoiced_outside' => array('orders', "'erp_invoiced_outside' => \"TINYINT(3) UNSIGNED NOT NULL DEFAULT 0\","),
		'order_payment_driver' => array('orders', "'payment_driver' => \"VARCHAR(32) NOT NULL DEFAULT ''\","),
		'order_notes' => array('orders', "'notes' => \"TEXT NULL\","),
	);

	foreach ($steps as $name => $expected) {
		list($table, $column) = $expected;
		$step = columns_ahead_oc_test_step($name);

		pg_assert_contains($column, $step, $name);

		$instant = strpos($step, "if (!install_add_columns_instant('" . $table . "', \$columns)) {");
		$guard = strpos($step, "if (install_pass_spent() && !install_column_exists('" . $table . "', \$column)) {");
		$copy = strpos($step, "install_add_column('" . $table . "', \$column, \$definition);");

		pg_assert_true(($instant !== false) && ($guard !== false) && ($copy !== false), $name . ': in place, else the copy behind the pause');
		pg_assert_true(($instant < $guard) && ($guard < $copy), $name . ': in that order');
		pg_assert_true(stripos($step, 'ALTER TABLE') === false, $name . ' writes no ALTER of its own');
		pg_assert_true(preg_match("/install_note\(lang\('[^']+'\)\);\s*\$/", $step) === 1, $name . ' ends with a note for the operator');
	}
}

function test_columns_ahead_oc_the_fill_stamps_only_published_comments_without_a_stamp()
{
	$fill = preg_replace('/\s+/', ' ', columns_ahead_oc_test_step('comment_announced_fill'));

	pg_assert_contains('upgrade_2026_11_0_comment_announced_fill();', columns_ahead_oc_test_step('comment_announced'), 'the step fills the stamp');
	pg_assert_contains('SET announced_timestamp = GREATEST(created_timestamp, 1)', $fill, 'the time it was written, never 0');
	pg_assert_contains("AND (published = '1') AND (announced_timestamp = 0)", $fill, 'only a published comment, and never over a stamp');
	pg_assert_contains('ORDER BY id LIMIT 4999, 1', $fill, 'slices of 5,000 rows by primary key');
	pg_assert_contains('if (($written > 0) && (install_pass_seconds() >= install_pause_budget())) {', $fill, 'a pass that wrote nothing goes on');
}

function test_columns_ahead_oc_the_baseline_has_the_columns()
{
	$baseline = columns_ahead_oc_test_source('includes/install/baseline.sql');

	foreach (array(
		'comments' => array('`announced_timestamp` int(10) unsigned NOT NULL DEFAULT 0,'),
		'orders' => array('`erp_invoiced_outside` tinyint(3) unsigned NOT NULL DEFAULT 0,', "`payment_driver` varchar(32) NOT NULL DEFAULT '',", '`notes` text DEFAULT NULL,'),
		'order_reports' => array("`summarize_by_1` varchar(32) NOT NULL DEFAULT '',", "`summarize_by_2` varchar(32) NOT NULL DEFAULT '',", "`summarize_by_3` varchar(32) NOT NULL DEFAULT '',"),
		'form_list_view_pages' => array("`order_by_1_standard_field` varchar(40) NOT NULL DEFAULT '',", "`order_by_2_standard_field` varchar(40) NOT NULL DEFAULT '',", "`order_by_3_standard_field` varchar(40) NOT NULL DEFAULT '',"),
		'form_list_view_filters' => array("`standard_field` varchar(40) NOT NULL DEFAULT '',"),
		'stock_locations' => array('`closed_to_sale` tinyint(3) unsigned NOT NULL DEFAULT 0,'),
		'order_return_items' => array('`fit_quantity` int(10) unsigned DEFAULT NULL,', '`fit_location_id` int(10) unsigned NOT NULL DEFAULT 0,'),
		'order_report_filters' => array("`field` varchar(32) NOT NULL DEFAULT '',"),
	) as $table => $columns) {
		preg_match('/^CREATE TABLE `' . $table . '` \(\n(.*?)\n\) ENGINE=/ms', $baseline, $create);

		foreach ($columns as $column) {
			pg_assert_contains('  ' . $column . "\n", isset($create[1]) ? $create[1] : '', $table . ': a new site starts with it');
		}
	}
}

function test_columns_ahead_oc_the_table_of_earlier_file_names()
{
	$step = preg_replace('/ +/', ' ', columns_ahead_oc_test_step('form_old_file'));

	pg_assert_contains("install_create_table('form_old_file', \"CREATE TABLE form_old_file (", $step, 'the table, guarded');
	pg_assert_contains('KEY idx_name (file_name),', $step, 'found by its old name');
	pg_assert_contains('KEY idx_form (form_id)', $step, "a record's names");
	pg_assert_contains(') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci', $step, 'InnoDB, the site character set');
	pg_assert_true(preg_match("/install_note\(lang\('[^']+'\)\);\s*\$/", $step) === 1, 'ends with a note for the operator');

	pg_assert_contains("\t\t'form_old_file',", columns_ahead_oc_test_source('install/index.php'), 'get_tables() names the table');
	pg_assert_contains("CREATE TABLE `form_old_file` (\n", columns_ahead_oc_test_source('includes/install/baseline.sql'), 'a new site starts with it');
}

function test_columns_ahead_oc_the_fixed_lists_become_plain_text_once()
{
	foreach (array(
		'order_report_levels' => array('VARCHAR(32)', "'order_reports', 'summarize_by_1'", "'order_reports', 'summarize_by_2'", "'order_reports', 'summarize_by_3'", "'order_report_filters', 'field'"),
		'form_list_view_fields' => array('VARCHAR(40)', "'form_list_view_pages', 'order_by_1_standard_field'", "'form_list_view_pages', 'order_by_2_standard_field'", "'form_list_view_pages', 'order_by_3_standard_field'", "'form_list_view_filters', 'standard_field'"),
	) as $name => $columns) {
		$step = columns_ahead_oc_test_step($name);
		$type = array_shift($columns);

		foreach ($columns as $column) {
			pg_assert_contains('array(' . $column . '),', $step, $column);
		}

		$read = strpos($step, '$info = install_column_info($table, $column);');
		$guard = strpos($step, "stripos(trim((string) \$info['Type']), 'enum(') !== 0");
		$modify = strpos($step, "install_modify_column(\$table, \$column, \"" . $type . " NOT NULL DEFAULT ''\");");

		pg_assert_true(($read !== false) && ($guard !== false) && ($modify !== false) && ($read < $guard) && ($guard < $modify), $name . ': the type is read, and only an ENUM is changed');
	}
}

function test_columns_ahead_oc_the_columns_for_damaged_stock()
{
	$step = columns_ahead_oc_test_step('damaged_stock');

	pg_assert_contains("install_add_column('stock_locations', 'closed_to_sale', \"TINYINT(3) UNSIGNED NOT NULL DEFAULT 0\");", $step, 'every location stays for sale');
	pg_assert_contains("install_add_column('order_return_items', 'fit_quantity', \"INT(10) UNSIGNED NULL DEFAULT NULL\");", $step, 'NULL while nobody has said');
	pg_assert_contains("install_add_column('order_return_items', 'fit_location_id', \"INT(10) UNSIGNED NOT NULL DEFAULT 0\");", $step, 'no location');
	pg_assert_same(3, substr_count($step, 'install_add_column('), 'three columns, no other');
	pg_assert_true((stripos($step, 'ALTER TABLE') === false) && (strpos($step, 'db(') === false), 'no statement of its own');
	pg_assert_true(preg_match("/install_note\(lang\('[^']+'\)\);\s*\$/", $step) === 1, 'ends with a note for the operator');
}

// A rerun, a cut run and a new site from the baseline meet the older step
// with the columns already plain text: it must not write an ENUM back.
function test_columns_ahead_oc_the_older_step_leaves_plain_text_alone()
{
	$step = columns_ahead_oc_test_step('form_list_view_address');
	$guard = strpos($step, "if (stripos(trim((string) \$info['Type']), 'enum(') !== 0) {");
	$modify = strpos($step, 'install_modify_column(');

	pg_assert_true(($guard !== false) && ($modify !== false) && ($guard < $modify), 'only an ENUM is widened');
}
