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
	$row = array('type' => 'text box', 'multiple' => '0', 'reference_page_id' => '0');
	return array(
		$row + array('id' => '1', 'name' => 'price', 'collection_kind' => 'number'),
		$row + array('id' => '2', 'name' => 'title', 'collection_kind' => ''),
	);
}
require $pg_dir . '/includes/fn/forms.php';
require $pg_dir . '/includes/fn/collections.php';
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
