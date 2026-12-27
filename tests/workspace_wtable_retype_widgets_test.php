<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Filter of a Data widget, carried to a Data table column's
 * new type (includes/workspace/wtable_retype_widgets.php): what converts,
 * what refuses, what a person who may not open a page is told, and that the
 * pages are read, asked about and written inside the change's transaction.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_retype_flows.php');

function ws_wtable_retype_widgets_test_column($type, $options = array())
{
	return array('id' => 12, 'name' => 'Rate', 'type' => $type, 'options' => ws_wtable_column_options_check($type, $options)['value']);
}

// A widget's settings as the editor stores them.
function ws_wtable_retype_widgets_test_config($where, $table = 7, $kind = 'data_view')
{
	return '{"regionType":"' . $kind . '","table":' . $table . ',"show":"table","columns":["12"],"where":' . $where . ',"note":{},"title":"Fiyat/ş"}';
}

function ws_wtable_retype_widgets_test_where($json)
{
	return json_decode((string) $json, true)['where'];
}

function test_workspace_wtable_retype_widgets_filter()
{
	$number = ws_wtable_retype_widgets_test_column('number', array('decimals' => 2));
	$money = ws_wtable_retype_widgets_test_column('money');
	$json = ws_wtable_retype_widgets_test_config('[{"column":12,"op":"gte","value":"500"},{"column":13,"op":"eq","value":"500"}]');
	$got = ws_wtable_retype_widget($number, $money, 7, $json, true);

	pg_assert_same(array(), $got['faults']);
	pg_assert_same(ws_wtable_retype_widgets_test_config('[{"column":12,"op":"gte","value":"50000"},{"column":13,"op":"eq","value":"500"}]'), $got['json'], 'the value alone changes, an empty object stays one');
	pg_assert_same($json, ws_wtable_retype_widget($money, $number, 7, $got['json'], true)['json'], 'Money into Number gives the settings back');
	pg_assert_same('500000', ws_wtable_retype_widgets_test_where(ws_wtable_retype_widget($money, ws_wtable_retype_widgets_test_column('money', array('decimals' => 3)), 7, $got['json'], true)['json'])[0]['value'], 'other decimals');

	pg_assert_same(null, ws_wtable_retype_widget($number, $money, 8, $json, true)['json'], 'another table');
	pg_assert_same(null, ws_wtable_retype_widget($number, $money, 7, ws_wtable_retype_widgets_test_config('[]'), true)['json']);
	pg_assert_same(null, ws_wtable_retype_widget($number, $money, 7, 'broken', true)['json']);
	pg_assert_same('50000', ws_wtable_retype_widgets_test_where(ws_wtable_retype_widget($number, $money, 7, str_replace('"table":7', '"table":"7"', $json), true)['json'])[0]['value'], 'the table named as a text');

	$box = ws_wtable_retype_widget(ws_wtable_retype_widgets_test_column('checkbox'), $number, 7, ws_wtable_retype_widgets_test_config('[{"column":12,"op":"eq","value":"0"}]'), true);
	pg_assert_same(array(array('column' => 12, 'op' => 'empty', 'value' => '')), ws_wtable_retype_widgets_test_where($box['json']), 'an unticked box becomes an empty cell');
}

function test_workspace_wtable_retype_widgets_refused()
{
	$number = ws_wtable_retype_widgets_test_column('number', array('decimals' => 3));
	$money = ws_wtable_retype_widgets_test_column('money');
	$json = ws_wtable_retype_widgets_test_config('[{"column":12,"op":"gte","value":"1.234"},{"column":12,"op":"lt","value":"9"}]');

	$got = ws_wtable_retype_widget($number, $money, 7, $json, true);
	pg_assert_same('decimals_lost', $got['faults'][0]['error']);
	pg_assert_contains('1.234', $got['faults'][0]['value']);

	$off = ws_wtable_retype_widget($number, $money, 7, $json, false);
	pg_assert_same(array(), $off['faults'], 'a widget on no page of the site refuses nothing');
	pg_assert_same(array('', '900'), array_column(ws_wtable_retype_widgets_test_where($off['json']), 'value'), 'an amount money cannot keep is emptied, never read as another');

	$sized = ws_wtable_retype_widget($number, ws_wtable_retype_widgets_test_column('text'), 7, ws_wtable_retype_widgets_test_config('[{"column":12,"op":"gte","value":""}]'), true);
	pg_assert_same('operator', $sized['faults'][0]['error'], 'a comparison without its value still needs to exist');

	$braces = ws_wtable_retype_widget(ws_wtable_retype_widgets_test_column('text'), $number, 7, ws_wtable_retype_widgets_test_config('[{"column":12,"op":"eq","value":"{{var.x}}"}]'), true);
	pg_assert_same(1, count($braces['faults']), 'a widget fills no value of a run: its text is taken as it stands');
}

function test_workspace_wtable_retype_widgets_shown()
{
	$entry = array('value' => 'is at least 1.234', 'error' => 'decimals_lost');
	$page = array('page_id' => 5, 'page_name' => 'secret-prices', 'binned' => false);
	$open = ws_wtable_retype_page_shown($page, true, $entry);
	$closed = ws_wtable_retype_page_shown($page, false, $entry);

	pg_assert_same(array(5, 'secret-prices', 'is at least 1.234'), array($open['page_id'], $open['page'], $open['value']));
	pg_assert_same(array('page_id' => 0, 'page' => '', 'widget' => '', 'binned' => false, 'value' => '', 'error' => ''), $closed, 'nothing of a page the person may not open');

	$carried = ws_wtable_retype_page_lines(array($open, $closed, $closed));
	pg_assert_same(2, count($carried));
	pg_assert_contains('secret-prices', $carried[0]);
	pg_assert_contains('2', $carried[1], 'the others are counted');
	pg_assert_same(2, ws_wtable_retype_pages_closed(array($open, $closed, $closed)));

	$refused = ws_wtable_retype_page_lines(array($open, $closed, $closed), true);
	pg_assert_same(2, count($refused));
	pg_assert_same(lang('A page you cannot open: somebody who edits the site\'s pages has to look at it.'), $refused[1], 'a refusal says whom to ask, without a name');
	pg_assert_false(strpos(implode(' ', ws_wtable_retype_page_lines(array($closed), true)), 'secret') !== false);

	$html = ws_wtable_retype_flows_html(ws_wtable_retype_flows_state(array('error' => 'filters_carried', 'pages' => array($open)), array('wt_action' => 'column_retype', 'to' => 'money')), ws_wtable_retype_widgets_test_column('number'), '/x');
	pg_assert_contains('secret-prices', $html);
	pg_assert_contains('name="flows_seen" value="1"', $html, 'the same Go on');
	$html = ws_wtable_retype_flows_html(ws_wtable_retype_flows_state(array('error' => 'filters_not_converted', 'page_faults' => array($open)), array('to' => 'money')), ws_wtable_retype_widgets_test_column('number'), '/x');
	pg_assert_contains('theme-danger', $html);
	pg_assert_false(strpos($html, '<form') !== false, 'nothing to go on with');
}

function test_workspace_wtable_retype_widgets_stop()
{
	$none = array('faults' => array(), 'pages' => array());

	pg_assert_same('filters_not_converted', ws_wtable_retype_widgets_stop(array('faults' => array(1), 'pages' => array(1)), array('run_values' => true), ''), 'a yes converts nothing');
	pg_assert_same('filters_not_converted', ws_wtable_retype_widgets_stop(array('faults' => array(1), 'pages' => array()), array(), 'run_values_left'), 'before a question');
	pg_assert_same('flows_not_converted', ws_wtable_retype_widgets_stop(array('faults' => array(1), 'pages' => array()), array(), 'flows_not_converted'));
	pg_assert_same('filters_carried', ws_wtable_retype_widgets_stop(array('faults' => array(), 'pages' => array(1)), array('ask_flows' => true), ''), 'the panel names them first');
	pg_assert_same('', ws_wtable_retype_widgets_stop(array('faults' => array(), 'pages' => array(1)), array(), ''), 'the API needs no yes');
	pg_assert_same('', ws_wtable_retype_widgets_stop($none, array('ask_flows' => true), ''));

	foreach (array('filters_not_converted', 'filters_carried') as $code) {
		pg_assert_true(ws_wtable_screen_error_text($code) !== ws_wtable_screen_error_text('no_such_code'), $code . ' has its own sentence');
	}
}

function test_workspace_wtable_retype_widgets_in_the_api()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_wtables.php');

	$page = array('page_id' => 5, 'page_name' => 'prices', 'binned' => false);
	$open = ws_wtable_retype_page_shown($page, true);
	$got = ws_api_wtable_retype_flows(array('flows' => array(), 'flow_run' => array(), 'pages' => array($open, $open, ws_wtable_retype_page_shown($page, false))));

	pg_assert_same(array(array('id' => 5, 'name' => 'prices')), $got['pages'], 'a page once');
	pg_assert_same(1, $got['pages_closed']);
}

// The widgets are read, checked and written inside the change's transaction,
// and a design open in the editor does not drop a condition it finds new.
function test_workspace_wtable_retype_widgets_in_the_transaction()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_retype.php');
	$store = substr($source, strpos($source, 'function ws_wtable_column_retype('));

	pg_assert_contains('ws_wtable_retype_widgets_plan(', $source);
	pg_assert_true(strpos($store, 'ws_wtable_retype_widgets_write(') < strpos($store, 'db("COMMIT")'));
	pg_assert_true(strpos($store, 'ws_wtable_retype_widgets_written(') > strpos($store, 'db("COMMIT")'), 'no line for a change rolled back');
}
