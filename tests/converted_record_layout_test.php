<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a converted record page's own record layout: the layout a site
 * wrote for a form list view or form item view page becomes the widget's row
 * (pg_classic_layout_nodes()), draws what the site wrote, and is filled the
 * way the classic page fills it (pg_classic_row_conditions(),
 * pg_classic_row_values()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/layouts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/layout_convert.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/classic_record_layout.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/classic_record_row.php');

function _test_crl_nodes($nodes)
{
	$out = array();
	foreach ($nodes as $n) {
		$out[] = $n;
		$out = array_merge($out, _test_crl_nodes($n['children']));
	}
	return $out;
}

// What the site wrote as HTML blocks, in order.
function _test_crl_blocks($nodes)
{
	$out = array();
	foreach (_test_crl_nodes($nodes) as $n) {
		if (($n['props']['contentType'] ?? '') === 'custom_html') $out[] = $n['props']['html'];
	}
	return $out;
}

function _test_crl_fields()
{
	return array('photo' => 'file upload', 'name' => 'text box', 'price' => 'text box', 'agree' => 'check box', 'day' => 'date');
}

function test_crl_a_picture_or_its_stand_in_becomes_two_elements()
{
	$nodes = pg_classic_layout_nodes('<div class="col-md-3"><a href="^^form_item_view^^">[[<img src="{path}^^photo^^" alt="^^name^^" />||<img src="{path}none.png" alt="" />]]</a><h6>^^name^^</h6></div>', array_keys(_test_crl_fields()), true);
	pg_assert_same(array(), _test_crl_blocks($nodes), 'nothing stays as HTML');
	$shown = array();
	foreach (_test_crl_nodes($nodes) as $n) {
		if (($n['props']['contentType'] ?? '') === 'image') $shown[$n['props']['src']] = array($n['props']['_bindings']['show_if'], $n['props']['_bindParams']['show_if']['op']);
	}
	pg_assert_same(array('{path}^^photo^^' => array('photo', 'not_empty'), '{path}none.png' => array('photo', 'empty')), $shown);
}

function test_crl_the_records_link_decides_no_condition_of_a_list()
{
	$layout = '<div>[[<p><a href="^^form_item_view^^">^^photo^^</a></p>||<p>None</p>]]</div>';
	$nodes = _test_crl_nodes(pg_classic_layout_nodes($layout, array_keys(_test_crl_fields()), true));
	$names = array();
	foreach ($nodes as $n) if (isset($n['props']['_bindings']['show_if'])) $names[] = $n['props']['_bindings']['show_if'];
	pg_assert_same(array('photo', 'photo'), $names);
}

function test_crl_what_has_no_element_stays_as_written()
{
	// Two elements with nothing between them, one of them conditional: each
	// would be written on a line of its own, a space the site did not write.
	$nodes = pg_classic_layout_nodes('<ul><li>[[<b>^^name^^</b>]]<b>now</b></li></ul>', array_keys(_test_crl_fields()));
	pg_assert_same(array('[[<b>^^name^^</b>||]]<b>now</b>'), _test_crl_blocks($nodes));
	pg_assert_same('ul', $nodes[0]['props']['tag'], 'the list around them is an element');

	// A condition that ends an element opened before it, and "{if}".
	foreach (array('<div>[[^^name^^</div>||x</div>]]', '<p>{if ^^price^^ > \'5\'}a{else}b{endif}</p>') as $layout) {
		$nodes = pg_classic_layout_nodes($layout, array_keys(_test_crl_fields()));
		pg_assert_same(array($layout), _test_crl_blocks($nodes), 'whole, as written');
		pg_assert_same(1, count($nodes));
	}
	pg_assert_same(array(), pg_classic_layout_nodes(" \n", array()));
}

function test_crl_a_layout_of_elements_draws_what_was_written()
{
	$words = function ($s) { return preg_replace('/[\s|\[\]]+/', '', html_entity_decode(strip_tags((string)$s), ENT_QUOTES, 'UTF-8')); };
	foreach (array('<h3>^^name^^</h3><p>^^price^^</p>', '<div class="row"><div>^^day^^%%M d%%</div><hr /></div>') as $layout) {
		$drawn = '';
		foreach (pg_classic_layout_nodes($layout, array_keys(_test_crl_fields())) as $n) $drawn .= _render_tree_node($n, 0, 0);
		pg_assert_same($words($layout), $words($drawn));
		pg_assert_same(_pg_crl_canon($layout), _pg_crl_canon($drawn), 'the same markup');
	}
}

function test_crl_php_in_a_layout_keeps_the_page_classic()
{
	pg_assert_same(array('record_layout'), pg_layout_widget_held('form list view', array('layout' => '<p><?= 1 ?></p>', 'show_results_by_default' => '1')));
	pg_assert_same(array(), pg_layout_widget_held('form item view', array('layout' => '<p>^^name^^</p>')));
	pg_assert_same('PHP in the record layout', pg_layout_held_label('record_layout'));
}

function test_crl_the_row_goes_into_the_lists_own_layout()
{
	$row = pg_classic_layout_nodes('<p>^^name^^</p>', array('name'), true);
	$tree = pg_classic_record_tree('form list view', array('row' => $row, 'header' => '<div class="row">', 'footer' => '</div>'), array());
	$json = json_encode($tree);
	pg_assert_contains('"cssClass":"row"', $json, 'the page\'s header is the box around the records');
	pg_assert_contains('^^name^^', $json);
	pg_assert_contains('no_records', $json, 'its words for an empty list');
	pg_assert_same($tree, pg_layout_widget_tree_apply(array('type' => 'root', 'children' => array()), array('layout' => $tree)), 'in place of the starter');

	$tree = pg_classic_record_tree('form item view', array('row' => $row, 'header' => '', 'footer' => ''), array());
	pg_assert_same('software_form_item_view', $tree['children'][0]['props']['cssClass']);
	pg_assert_same('loop_area', $tree['children'][0]['children'][0]['type']);
	$buttons = json_encode($tree['children'][0]['children'][1]);
	pg_assert_true((strpos($buttons, 'has_back_button') > 0) && (strpos($buttons, '__back_url') < strpos($buttons, '__edit_url')), 'Back, then Edit, under the record');
}

function test_crl_the_settings_a_converted_list_carries()
{
	$cfg = pg_layout_widget_seed('form list view', array('custom_form_page_id' => '9', 'order_by_1_form_field_id' => '4', 'order_by_1_type' => 'descending_numercial'), array(4 => 'price'));
	pg_assert_true($cfg['classic_row']);
	pg_assert_true($cfg['order_by_numeric'], 'numbers are ordered as numbers');
	pg_assert_same('DESC', $cfg['order_by_direction']);

	$cfg = pg_layout_widget_seed('form list view', array('custom_form_page_id' => '9'));
	pg_assert_same(array('submitted_form_id', 'ASC'), array($cfg['order_by_field'], $cfg['order_by_direction']), 'no order of its own: the oldest first');
	pg_assert_true(!isset($cfg['order_by_numeric']));
	pg_assert_true(pg_layout_widget_seed('form item view', array())['classic_row']);
}

function test_crl_values_are_read_as_they_are_stored()
{
	$rows = array(
		array('form_id' => '5', 'field_name' => 'Photo', 'data' => '', 'file_name' => 'a b.jpg', 'field_wysiwyg' => '0', 'data_file_id' => '7'),
		array('form_id' => '5', 'field_name' => 'agree', 'data' => 'One'),
		array('form_id' => '5', 'field_name' => 'agree', 'data' => 'Two'),
		array('form_id' => '5', 'field_name' => 'gone', 'data' => 'x'),
	);
	$v = pg_classic_row_values($rows, _test_crl_fields());
	pg_assert_same('a b.jpg', $v[5]['photo']['data'], 'a file by its name: the layout writes {path}');
	pg_assert_same('One, Two', $v[5]['agree']['data']);
	pg_assert_same(array('photo', 'agree'), array_keys($v[5]));
}

function test_crl_conditions_ask_the_stored_value()
{
	$values = array('name' => array('data' => 'Ada'), 'price' => array('data' => '0'));
	$say = function ($t, $row = array()) use ($values) { return pg_classic_row_conditions($t, $row, $values, _test_crl_fields()); };
	pg_assert_same('yes ^^name^^', $say('[[yes ^^name^^||no]]'));
	pg_assert_same('no', $say('[[yes ^^photo^^||no]]'));
	pg_assert_same('', $say('[[yes ^^photo^^]]'));
	pg_assert_same('a ^^price^^', $say('[[a ^^price^^||b]]'), 'a 0 is a value');
	pg_assert_same('b', $say('[[^^reference_code^^ ^^photo^^||b]]', array('reference_code' => 'X')), 'the reference code never decides alone');
	pg_assert_same('[[Dear ^^nobody^^||you]]', $say('[[Dear ^^nobody^^||you]]'), 'a name the form has not is left for the e-mail campaign');
	pg_assert_same('none', $say('[[^^number_of_views^^||none]]', array('number_of_views' => null)), 'no count yet is no value');

	// The same for an element shown with or without a value.
	$n = pg_sw_marker_nonce();
	$mark = function ($token, $op) use ($n) { return '<!--pg-if:' . $n . ':3:' . $op . ':--><b></b><!--pg-cv:' . $n . ':3-->^^' . $token . '^^<!--/pg-cv:' . $n . ':3--><!--/pg-if:' . $n . ':3-->'; };
	pg_assert_contains('3-->1<!--/pg-cv', $say($mark('price', 'not_empty')));
	pg_assert_contains('3--><!--/pg-cv', $say($mark('number_of_views', 'empty'), array('number_of_views' => null)));
	pg_assert_contains('^^price^^', $say($mark('price', 'eq')), 'another comparison reads what is shown');
}

// What a widget prints of a layout's nodes with ^^name^^ filled: drawn with
// the conditions in place, then answered by the finish pass.
function _test_crl_printed($nodes, $value)
{
	pg_sw_finish_open(array('sid' => 1, 'kind' => 'form_item_view'));
	$html = '';
	foreach ($nodes as $n) $html .= _render_tree_node($n, 0, 0);
	pg_sw_finish_close();
	$nonce = pg_sw_marker_nonce();
	$cut = false;
	$html = pg_sw_finish_strip_carriers(pg_sw_finish_resolve(str_replace('^^name^^', $value, $html), $nonce, $cut), $nonce);
	return trim(str_replace(pg_sw_finish_cut_mark($nonce), '', $html));
}

// What the classic page prints of it.
function _test_crl_classic($layout, $value)
{
	return str_replace('^^name^^', $value, preg_replace('/\[\[(.*?)(?:\|\|(.*?))?\]\]/s', ($value === '') ? '$2' : '$1', $layout));
}

function test_crl_a_conditional_text_is_printed_without_added_space()
{
	// The third value: whether the layout is wholly elements.
	foreach (array(
		array('<div>[[No.<b>^^name^^</b>]]</div>', '<div>No.<b>X</b></div>', true),
		array('<div>[[By <b>^^name^^</b>, ok]]</div>', '<div>By <b>X</b>, ok</div>', true),
		array('<div>By [[<b>^^name^^</b>]], ok</div>', '<div>By <b>X</b>, ok</div>', true),
		array('<div>[[No.<b>^^name^^</b>||None<i>yet</i>]]</div>', '<div>No.<b>X</b></div>', true),
		array('<div>a[[<img src="a.png" alt="^^name^^">]]b</div>', null, null),
		array('<div><i>a</i>[[b<u>^^name^^</u>]]<i>c</i></div>', null, null),
		array('<p><em>x[[y<b>^^name^^</b>]]</em>z</p>', null, null),
		array('<p><em>x[[<b>^^name^^</b>]]</em>z</p>', null, null),
		array('<div>[[(<b>^^name^^</b>)]]<a href="/x">go</a>.</div>', null, null),
		array('<div>[[<b>(</b>^^name^^]]<b>x</b></div>', null, null),
		array('<div>[[<b>^^name^^</b>]]<b>x</b></div>', null, null),
		array('<div> [[No.<b>^^name^^</b>]] <p>x</p></div>', null, null),
		array('<ul><li>By ^^name^^ <b>now</b></li></ul>', null, true),
	) as $case) {
		list($layout, $exact, $elements) = $case;
		$nodes = pg_classic_layout_nodes($layout, array('name'));
		$blocks = _test_crl_blocks($nodes);
		if ($elements !== null) pg_assert_same($elements, !$blocks, $layout);
		// A condition inside an HTML block is filled by the row's own pass.
		foreach (array('X', '') as $value) {
			$printed = _test_crl_classic(_test_crl_printed($nodes, $value), $value);
			pg_assert_same(_pg_crl_canon(_test_crl_classic($layout, $value)), _pg_crl_canon($printed), $layout . ' with "' . $value . '"');
			if ($exact !== null && $value === 'X') pg_assert_same($exact, preg_replace('/\n\s*(?=<\/?div)|(?<=<div>)\n\s*/', '', $printed), 'to the letter');
		}
	}
}

function test_crl_a_condition_beside_text_in_an_element_written_without_spaces()
{
	$layout = '<div><span>No.</span><b>^^name^^</b>, ok</div>';
	$nodes = pg_classic_layout_nodes($layout, array('name'));
	pg_assert_same(3, $nodes[0]['props']['_tight']);
	pg_assert_same('<div><span>No.</span><b>X</b>, ok</div>', _test_crl_printed($nodes, 'X'));
	// The same with "Show only when" chosen in the editor for one part.
	foreach (array(1 => '<div><span>No.</span>, ok</div>', 2 => '<div><span>No.</span><b></b></div>') as $i => $without) {
		$some = $nodes;
		$some[0]['children'][$i] = _pg_crl_when(array($some[0]['children'][$i]), 'name', 'not_empty')[0];
		pg_assert_same('<div><span>No.</span><b>X</b>, ok</div>', _test_crl_printed($some, 'X'));
		pg_assert_same($without, _test_crl_printed($some, ''));
	}
}
