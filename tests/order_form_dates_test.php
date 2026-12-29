<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The date, date and time or time a buyer gave on a product's form, written
 * into the submitted form the product creates or updates
 * (pg_order_complete_line_form_create(), pg_order_complete_line_form_update()):
 * stored as an entry sent through the form stores it, whatever order of day
 * and month the site prints.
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

// Completes a line whose product writes $fields (field type => value as the
// product's screen holds it) on a site of $date_format and $time_format:
// 'created' and 'updated' (list of the stored data, in order), and 'where'
// (the condition for each of $wheres, array(type, value)). Null when PHP
// cannot be started again.
function _order_form_dates_run($date_format, $time_format, array $fields, array $wheres = array())
{
	return pg_test_php_run('$given = ' . var_export(array($fields, $wheres), true) . ';' . "\n"
		. 'define("DATE_FORMAT", ' . var_export($date_format, true) . '); define("TIME_FORMAT", ' . var_export($time_format, true) . ');' . "\n"
		. <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
date_default_timezone_set('UTC');
mb_internal_encoding('UTF-8');
$GLOBALS['written'] = array();
$GLOBALS['asked'] = array();
class db { public static $con; }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function e($text) { return addslashes((string) $text); }
function escape($text) { return addslashes((string) $text); }
function db($sql) { if (preg_match("/INSERT INTO form_data.*VALUES \(\s*'\d+',\s*'\d+',\s*'(.*?)',\s*'f'/s", $sql, $m)) { $GLOBALS['written'][] = $m[1]; } return true; }
function db_value($sql) {
	if (strpos($sql, 'FROM form_fields') !== false) { return $GLOBALS['where_type']; }
	if (preg_match('/FROM forms\s+WHERE(.*)ORDER BY/s', $sql, $m)) { $GLOBALS['asked'][] = $m[1]; return '9'; }
	return '';
}
function db_values($sql) { return array(); }
function db_item($sql) { return array('id' => '4', 'form_name' => 'F', 'submitter_email' => 0, 'administrator_email' => 0, 'administrator_email_bcc_email_address' => '', 'administrator_email_to_email_address' => ''); }
function db_items($sql) { $rows = array(); foreach ($GLOBALS['given'][0] as $i => $f) { $rows[] = array('form_field_id' => $i + 1, 'value' => $f[1], 'name' => 'f', 'type' => $f[0], 'wysiwyg' => 0, 'upload_folder_id' => 0); } return $rows; }
function db_q($sql, $params = array()) { if (strpos($sql, 'INSERT INTO form_data') === 0) { foreach (array_chunk($params, 5) as $row) { $GLOBALS['written'][] = $row[2]; } } return true; }
function pg_form_page_sql($alias) { return '1'; }
function pg_schema_has($table, $column = '') { return true; }
function pg_record_revisions_forget($id) {}
function create_auto_email_campaigns($request) {}
function pg_announce($event, $data = array(), $options = array()) { return 0; }
function pg_event_number($number) { return ((string) $number === '') ? null : (string) $number; }
PHP
		. "\n" . <<<'PHP'
require $pg_dir . '/includes/fn/forms.php';
require $pg_dir . '/includes/fn/order_completion.php';
foreach (array('replace_variables' => 'mail.php', 'pg_time_format_code' => 'core.php') as $name => $file) {
	preg_match('/^function ' . $name . '\(.*?^}/ms', file_get_contents($pg_dir . '/includes/fn/' . $file), $m);
	eval($m[0]);
}
$source = file_get_contents($pg_dir . '/includes/fn/order_completion.php');
preg_match('/^function pg_order_complete_line_form_create\(.*?^}/ms', $source, $m);
$body = str_replace(array('mysqli_insert_id(db::$con)', 'generate_form_reference_code()', 'pg_order_complete_line_form_create('), array('9', "'X'", 'form_create_under_test('), $m[0]);
eval($body);

$product_form = array(
	array('name' => 'pickup', 'data' => '2027-01-08', 'type' => 'date'),
	array('name' => 'at', 'data' => '14:05', 'type' => 'time'),
	array('name' => 'both', 'data' => '2027-01-08 10:00', 'type' => 'date and time'),
	array('name' => 'none', 'data' => '', 'type' => 'date'),
);
$order = array_fill_keys(array('billing_salutation', 'billing_first_name', 'billing_last_name', 'billing_company', 'billing_address_1', 'billing_address_2', 'billing_city', 'billing_state', 'billing_zip_code', 'billing_country', 'billing_phone_number', 'billing_fax_number', 'billing_email_address', 'custom_field_1', 'custom_field_2', 'po_number'), '')
	+ array('total' => 0, 'order_number' => 1, 'order_date' => gmmktime(9, 30, 0, 2, 3, 2027), 'id' => 1, 'user_id' => 0, 'contact_id' => 0);
$variables = pg_order_line_variable_fields($order, 1);
$line = array('product_id' => 1, 'quantity' => 1, 'submit_form_update' => 1, 'submit_form_update_where_field' => '5', 'submit_form_update_where_value' => 'x', 'submit_form_custom_form_page_id' => 4);
$GLOBALS['where_type'] = 'text box';
$out = array();
form_create_under_test($line, $order, $variables, $product_form, array(), false);
$out['created'] = $GLOBALS['written'];
$GLOBALS['written'] = array();
pg_order_complete_line_form_update($line, $variables, $product_form, '0', false);
$out['updated'] = $GLOBALS['written'];
$out['where'] = array();
foreach ($given[1] as $where) {
	$GLOBALS['asked'] = array();
	$GLOBALS['where_type'] = $where[0];
	pg_order_complete_line_form_update(array('submit_form_update_where_value' => $where[1]) + $line, $variables, $product_form, '0', false);
	$sql = trim(preg_replace('/\s+/', ' ', $GLOBALS['asked'][0]));
	preg_match_all("/LIMIT 1\) (=|IN|IS) ?(\(.*?\)|'[^']*'|NULL)/", $sql, $m);
	$out['where'][] = array_map(function ($a, $b) { return $a . ' ' . $b; }, $m[1], $m[2]);
}
echo json_encode($out);
PHP
	);
}

function test_order_form_dates_are_stored_as_dates()
{
	$fields = array(
		array('date', '^^pickup^^'),
		array('time', '^^at^^'),
		array('date and time', '^^both^^'),
		array('date', '^^none^^'),
		// A format written for the reader is not how a date is stored.
		array('date', '^^pickup^^%%d.m.Y%%'),
		array('date', '^^pickup^^%%l%%'),
		// The date of a date with a time, and midnight of a date alone.
		array('date', '^^order_date_and_time^^'),
		array('date and time', '^^pickup^^'),
		array('date', '2027-03-04'),
	);
	$expected = array('2027-01-08', '14:05', '2027-01-08 10:00', '', '2027-01-08', '2027-01-08', '2027-02-03', '2027-01-08 00:00', '2027-03-04');

	foreach (array(array('day_month', ''), array('month_day', ''), array('day_month', 'twenty_four_hours'), array('month_day', 'twenty_four_hours')) as $site) {
		$run = _order_form_dates_run($site[0], $site[1], $fields);
		if ($run === null) {
			return;
		}
		pg_assert_same($expected, $run['created'] ?? $run, 'created, ' . implode(' ', $site));
		pg_assert_same($expected, $run['updated'] ?? $run, 'updated, ' . implode(' ', $site));
	}
}

function test_order_form_dates_leave_other_text()
{
	$run = _order_form_dates_run('month_day', '', array(
		array('date', 'on request'),
		array('date', '^^pickup^^ or later'),
		array('time', 'from ^^at^^ on'),
		array('date', '31/31/2027'),
		array('text box', '^^pickup^^'),
		array('text box', '^^pickup^^%%d.m.Y%%'),
		array('text area', '2027-01-08'),
		array('date', ''),
	));
	if ($run === null) {
		return;
	}
	$expected = array('on request', '1/8/2027 or later', 'from 2:05 PM on', '31/31/2027', '1/8/2027', '08.01.2027', '2027-01-08', '');
	pg_assert_same($expected, $run['created'] ?? $run, 'created');
	pg_assert_same($expected, $run['updated'] ?? $run, 'updated');
}

// The entry is found by the date it holds; one written before the dates were
// stored as dates holds the printed text and is found by it still.
function test_order_form_dates_find_the_entry_to_update()
{
	$run = _order_form_dates_run('day_month', '', array(), array(
		array('date', '^^pickup^^'),
		array('time', '^^at^^'),
		array('date', '2027-01-08'),
		array('date', '^^none^^'),
		array('text box', '^^pickup^^'),
		array('date', 'on request'),
	));
	if ($run === null) {
		return;
	}
	pg_assert_same(array(
		array("IN ('2027-01-08', '8/1/2027')"),
		array("IN ('14:05', '2:05 PM')"),
		array("= '2027-01-08'"),
		array("= ''", 'IS NULL'),
		array("= '8/1/2027'"),
		array("= 'on request'"),
	), $run['where'] ?? $run);
}
