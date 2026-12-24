<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the pages of records with a date of going out in the shipped
 * design templates (a story, an episode): what a public list keeps back
 * until its date, the record's own page keeps back too, and with it the
 * record's uploads, which open only while a public view shows the record.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/functions.php');
require_once(PG_FUNCTIONS_DIR . '/includes/record_files.php');

// Every shipped template by its id.
function _test_tplgoout_templates()
{
	static $templates = null;
	if ($templates !== null) return $templates;
	$templates = array();
	foreach (glob(PG_FUNCTIONS_DIR . '/includes/design_templates/*.php') as $file) {
		$load = function ($path) { return include $path; };
		$tpl = $load($file);
		if (is_array($tpl) && !empty($tpl['widgets'])) $templates[basename($file, '.php')] = $tpl;
	}
	return $templates;
}

// The filters of a widget that keep a record back until its date comes, each
// as "field operator value".
function _test_tplgoout_filters($widget)
{
	$found = array();
	$filters = isset($widget['config']['filters']) ? (array)$widget['config']['filters'] : array();
	foreach ($filters as $f) {
		$dynamic  = isset($f['dynamic_value']) ? $f['dynamic_value'] : '';
		$operator = isset($f['operator']) ? $f['operator'] : '';
		if (!in_array($dynamic, array('current date', 'current date and time'), true)) continue;
		if ($operator !== 'is less than or equal to') continue;
		$found[] = $f['field'] . ' ' . $operator . ' ' . $dynamic;
	}
	return $found;
}

// The forms of a set of widgets whose public lists keep a record back, with
// the filters they do it by, and the public record views that lack one.
function _test_tplgoout_scan($widgets)
{
	$out = array('forms' => array(), 'views' => array(), 'faults' => array());
	foreach ($widgets as $w) {
		$c = isset($w['config']) ? $w['config'] : array();
		if (!isset($c['regionType']) || $c['regionType'] !== 'form_list_view' || !pg_record_file_widget_public($c)) continue;
		foreach (_test_tplgoout_filters($w) as $filter) $out['forms'][$c['custom_form_page_id']][$filter] = $filter;
	}
	foreach ($widgets as $key => $w) {
		$c = isset($w['config']) ? $w['config'] : array();
		if (!isset($c['regionType']) || $c['regionType'] !== 'form_item_view' || !pg_record_file_widget_public($c)) continue;
		if (!isset($out['forms'][$c['custom_form_page_id']])) continue;
		$out['views'][] = $key;
		$missing = array_values(array_diff($out['forms'][$c['custom_form_page_id']], _test_tplgoout_filters($w)));
		if ($missing) $out['faults'][$key] = $missing;
	}
	return $out;
}

function test_design_template_going_out_date_finds_a_page_without_it()
{
	$until = array('field' => 'day', 'operator' => 'is less than or equal to', 'value' => '', 'dynamic_value' => 'current date');
	$list  = array('regionType' => 'form_list_view', 'custom_form_page_id' => 'f', 'filters' => array($until));
	$view  = array('regionType' => 'form_item_view', 'custom_form_page_id' => 'f', 'access_control' => 'public');
	$found = _test_tplgoout_scan(array(
		'list'  => array('config' => $list),
		'open'  => array('config' => $view),
		'kept'  => array('config' => $view + array('filters' => array($until))),
		'other' => array('config' => array_merge($view, array('custom_form_page_id' => 'g'))),
		'desk'  => array('config' => array_merge($view, array('access_control' => 'submitter_only'))),
	));
	pg_assert_same(array('open', 'kept'), $found['views']);
	pg_assert_same(array('open' => array('day is less than or equal to current date')), $found['faults']);
}

function test_design_template_going_out_date_holds_on_the_record_page()
{
	$templates = _test_tplgoout_templates();
	pg_assert_true(count($templates) > 50, 'the templates are found');
	$faults = array();
	$walked = array();
	foreach ($templates as $id => $tpl) {
		$found = _test_tplgoout_scan($tpl['widgets']);
		if ($found['views']) $walked[] = $id;
		if ($found['faults']) $faults[$id] = $found['faults'];
	}
	foreach (array('pinegrap-magazine', 'pinegrap-news', 'pinegrap-podcast') as $id) {
		pg_assert_true(in_array($id, $walked, true), "$id has a date of going out");
	}
	pg_assert_same(array(), $faults, 'no record page shows what its list keeps back');
}

// The episode's sound file follows the page: the widget prints the field, so
// the file opens with the record and stays closed while the filter holds it.
function test_design_template_going_out_date_closes_the_sound_file()
{
	$templates = _test_tplgoout_templates();
	$widget = $templates['pinegrap-podcast']['widgets']['episode_detail'];
	$cfg = array_merge($widget['config'], array('custom_form_page_id' => 7));
	$facts = array(
		'cfg'            => $cfg,
		'tree'           => $widget['tree'],
		'form_page_id'   => 7,
		'form_page_name' => 'new-episode',
		'identifiers'    => pg_record_file_field_identifiers('audio', 'Recording'),
		'listed'         => true,
		'media'          => false,
		'pages'          => array(array('binned' => false, 'draft' => false, 'viewable' => true)),
	);
	pg_assert_true(pg_record_file_view_grants($facts + array('filters' => 'pass')), 'an episode already out plays');
	pg_assert_false(pg_record_file_view_grants($facts + array('filters' => 'fail')), 'an episode kept back does not');

	// The file's reading of the filter: a condition on the date, never left
	// out and never unreadable.
	$fields = array('aired' => array('id' => 31, 'name' => 'aired', 'type' => 'date', 'multiple' => 0));
	$sql = pg_record_file_filter_sql(isset($cfg['filters']) ? $cfg['filters'] : array(), $fields, true);
	pg_assert_false($sql['closed'], 'the filter can be read');
	pg_assert_contains("form_field_id = '31'", $sql['where']);
	pg_assert_true((bool)preg_match('/\b\d{4}-\d{2}-\d{2}\b/', $sql['where']), 'the day is in the condition');
}
