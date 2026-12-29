<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A form list's size filter on a collection's number field whose value comes
 * from the page address (pg_sw_form_list_filter_sql()): the value is read
 * with the site's number marks before it is compared.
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

// "price is greater than or equal to ?min" on a site whose decimal mark is
// $decimal: value asked => what the price is compared with, "none" when the
// filter matches nothing. Null when PHP cannot be started again.
function _list_filter_number_run($decimal)
{
	return pg_test_php_run('$decimal = ' . var_export($decimal, true) . ';' . "\n" . <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function e($text) { return addslashes($text); }
function escape_like($text) { return addcslashes($text, '\\%_'); }
function pg_site_datetime_sql($column) { return $column; }
function pg_schema_has($table, $column = null) { return true; }
function pg_number_separators() { return array('decimal' => $GLOBALS['decimal'], 'thousands' => ($GLOBALS['decimal'] === ',') ? '.' : ','); }
function db_value($sql) { return ''; }
function db_items($sql) {
	$row = array('label' => '', 'type' => 'text box', 'multiple' => '0', 'reference_page_id' => '0');
	return array(
		$row + array('id' => '1', 'name' => 'price', 'collection_kind' => 'number'),
		$row + array('id' => '2', 'name' => 'title', 'collection_kind' => ''),
	);
}
require $pg_dir . '/includes/fn/forms.php';
require $pg_dir . '/includes/fn/collections.php';
require $pg_dir . '/includes/fn/content.php';
require $pg_dir . '/includes/fn/widgets.php';
$ask = function ($field, $operator, $value, $fixed = '') {
	$sql = pg_sw_form_list_filter_sql(12, array(array('field' => $field, 'operator' => $operator, 'value' => $fixed, 'dynamic_value' => 'url parameter', 'dynamic_value_attribute' => 'min')), array('min' => $value));
	$where = ($sql['where'] === ' AND (TRUE = FALSE)') ? 'none' : preg_replace('/^.*(?:>=|<=|!=|=) (.*)\)$/s', '$1', $sql['where']);
	return array($where, $sql['params']);
};
$out = array('compared' => array(), 'asked' => true);
foreach (array('100000', '100.000', '100,000', '100 000', '1.250.000', '1.250,50', '1,250.50', '99,5', '99.5', '-5', '.5', 'abc', '1e400', '1.2.3', '1234567890123456') as $value) {
	list($where, $params) = $ask('price', 'is greater than or equal to', $value);
	$out['compared'][$value] = $where;
	$out['asked'] = $out['asked'] && ($params === array('min' => $value));
}
$out['equal'] = $ask('price', 'is equal to', '100.000');
$out['text'] = $ask('title', 'is less than or equal to', '100.000');
$out['fixed'] = $ask('price', 'is less than or equal to', '7', '100.000');
require $pg_dir . '/includes/record_files.php';
$fields = array('price' => array('id' => 1, 'name' => 'price', 'type' => 'text box', 'multiple' => 0, 'collection_kind' => 'number', 'reference_page_id' => 0),
	'title' => array('id' => 2, 'name' => 'title', 'type' => 'text box', 'multiple' => 0, 'collection_kind' => '', 'reference_page_id' => 0));
function escape($text) { return addslashes($text); }
foreach (array('price:is less than or equal to:200000', 'price:is greater than:-1', 'price:is equal to:200000', 'price:is less than or equal to:', 'title:is less than:200000') as $row) {
	list($field, $operator, $value) = explode(':', $row);
	$filters = array(array('field' => $field, 'operator' => $operator, 'value' => $value));
	$out['where'][$row] = pg_sw_form_list_filter_sql(12, $filters)['where'];
	$out['files'][$row] = pg_record_file_filter_sql($filters, $fields)['where'];
}
$out['address'] = pg_sw_form_list_filter_sql(12, array(array('field' => 'price', 'operator' => 'is less than', 'value' => '', 'dynamic_value' => 'url parameter', 'dynamic_value_attribute' => 'max')), array('max' => '200000'))['where'];
echo json_encode($out);
PHP
	);
}

function test_list_filter_number_reads_the_marks_of_a_comma_site()
{
	$run = _list_filter_number_run(',');
	if ($run === null) {
		return;
	}

	pg_assert_same(array(
		'100000' => '100000', '100.000' => '100000', '100,000' => '100.000', '100 000' => '100000',
		'1.250.000' => '1250000', '1.250,50' => '1250.50', '1,250.50' => '1250.50', '99,5' => '99.5', '99.5' => '99.5',
		'-5' => '-5', '.5' => '0.5', 'abc' => 'none', '1e400' => 'none', '1.2.3' => 'none', '1234567890123456' => 'none',
	), $run['compared'] ?? $run);
	pg_assert_true($run['asked'], 'the canonical keeps every value as it was asked');
}

function test_list_filter_number_reads_the_marks_of_a_point_site()
{
	$run = _list_filter_number_run('.');
	if ($run === null) {
		return;
	}

	pg_assert_same('100000', $run['compared']['100,000'] ?? $run, 'a comma groups thousands');
	pg_assert_same('100.000', $run['compared']['100.000'], 'a point is the decimal mark');
	pg_assert_same('99.5', $run['compared']['99,5']);
}

// The stored text is what "is equal to" compares and prints, a fixed value
// is the designer's own, and another field's text is no number.
function test_list_filter_number_leaves_other_filters()
{
	$run = _list_filter_number_run(',');
	if ($run === null) {
		return;
	}

	pg_assert_same(array("'100.000'", array('min' => '100.000')), $run['equal'], 'is equal to');
	pg_assert_same(array('100.000', array('min' => '100.000')), $run['text'], 'a plain text box');
	pg_assert_same(array('100.000', array()), $run['fixed'], 'a fixed value');
}

// "Price up to 200,000" listed the records with no price at all: an empty text
// compares as 0. The files of the records follow the list.
function test_list_filter_number_leaves_out_records_without_one()
{
	$run = _list_filter_number_run('.');
	if ($run === null) {
		return;
	}

	$price = "(SELECT form_data.data FROM form_data WHERE (form_data.form_id = forms.id) AND (form_data.form_field_id = '1') LIMIT 1)";
	$given = "IFNULL(" . $price . ", '') != '' AND ";

	pg_assert_same(' AND (' . $given . "IFNULL(" . $price . ", '') <= 200000)", $run['where']['price:is less than or equal to:200000'] ?? $run);
	pg_assert_same(' AND (' . $given . "IFNULL(" . $price . ", '') < 200000)", $run['address'], 'asked in the address');
	pg_assert_contains($given, $run['where']['price:is greater than:-1'], 'nor above one');
	pg_assert_true(strpos($run['where']['price:is equal to:200000'], "!= ''") === false, 'only a size asks for a number');
	pg_assert_true(strpos($run['where']['price:is less than or equal to:'], "!= ''") === false, 'no number to compare with');
	pg_assert_true(strpos($run['where']['title:is less than:200000'], "!= ''") === false, 'a plain text box as before');
	pg_assert_same($run['where'], $run['files'], 'the files of the records the list shows');
}
