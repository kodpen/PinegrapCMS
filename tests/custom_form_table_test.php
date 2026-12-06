<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the "Table question" form field (form_fields.rules `kind` =
 * table, includes/fn/custom_form_kind.php): the kind with its table id and
 * row statement, each row a field of its own named after the row and
 * listed as "Table · Row", the columns as every row's options through
 * adding, renaming and removing a row or a column, the stylesheet shared
 * with the designer's canvas, and that a radio group without it is
 * unchanged.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!function_exists('pg_cf_field_kind')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/custom_form_kind.php');
}

function test_custom_form_table_kind_clean()
{
	pg_assert_same(array('is' => 'table', 'table' => 't1ab', 'row' => 'Service speed'),
		pg_cf_kind_clean(array('is' => 'table', 'table' => 't1ab', 'row' => "  Service <b>speed</b>\n", 'x' => 1), 'radio button'),
		'id kept, statement plain, unknown keys dropped');
	pg_assert_same(null, pg_cf_kind_clean(array('is' => 'table', 'row' => 'A')), 'no table id is no kind');
	pg_assert_same(null, pg_cf_kind_clean(array('is' => 'table', 'table' => 'a b')), 'an id of letters, digits, _ and - only');
	pg_assert_same(null, pg_cf_kind_clean(array('is' => 'table', 'table' => 't1'), 'check box'), 'a row is a radio group only');
	pg_assert_same('', pg_cf_kind_clean(array('is' => 'table', 'table' => 't1'))['row'], 'a row without a statement');
}

function test_custom_form_table_clean_helpers()
{
	pg_assert_same('t_9-A', pg_cf_table_id_clean('t_9-A'), 'a plain id');
	pg_assert_same('', pg_cf_table_id_clean(str_repeat('a', 41)), 'at most 40');
	pg_assert_same('', pg_cf_table_id_clean(7), 'not a text');
	pg_assert_same(200, mb_strlen(pg_cf_table_row_clean(str_repeat('ğ', 300)), 'UTF-8'), 'a statement of at most 200 characters');
	pg_assert_same('', pg_cf_table_row_clean(array('x')), 'not a text');
}

function test_custom_form_table_row_label()
{
	$rules = '{"kind":{"is":"table","table":"t1","row":"Service speed"}}';
	pg_assert_same('Our service · Service speed', pg_cf_table_row_label(' Our  service ', $rules), '"Table · Row"');
	pg_assert_same('Service speed', pg_cf_table_row_label('', $rules), 'the statement alone without a title');
	pg_assert_same('', pg_cf_table_row_label('Our service', array()), 'not a table row');
	pg_assert_same('', pg_cf_table_row_label('Our service', array('kind' => array('is' => 'table', 'table' => 't1'))), 'no statement');
}

// A table question as the designer draws it: a fieldset titled $legend, the
// head the columns, each row a statement and one radio a cell named
// $names[i], the kind on each row's first radio ($kind false leaves it out).
function _test_cf_table_tree($rows, $cols, $names, $kind = true, $legend = 'Our service')
{
	$node = function ($tag, $props, $children = array()) {
		return array('type' => 'semantic', 'props' => array_merge(array('tag' => $tag), $props), 'children' => $children);
	};
	$head = array($node('td', array()));
	foreach ($cols as $c) $head[] = $node('th', array('text' => $c, '_attrs' => array(array('name' => 'scope', 'value' => 'col'))));
	$body = array();
	foreach ($rows as $r => $text) {
		$cells = array($node('th', array('text' => $text, '_attrs' => array(array('name' => 'scope', 'value' => 'row')))));
		foreach ($cols as $c => $col) {
			$id = 'r' . $r . '_' . $c;
			$props = array('cssClass' => 'form-check-input', 'id' => $id, '_attrs' => array(
				array('name' => 'type', 'value' => 'radio'),
				array('name' => 'name', 'value' => $names[$r]),
				array('name' => 'value', 'value' => $col),
			));
			if ($c === 0 && $kind) $props['_cf'] = array('rules' => array('kind' => array('is' => 'table', 'table' => 'tq1', 'row' => $text)));
			$cells[] = $node('td', array(), array(
				$node('input', $props),
				$node('label', array('text' => $col, '_attrs' => array(array('name' => 'for', 'value' => $id)))),
			));
		}
		$body[] = $node('tr', array(), $cells);
	}
	return $node('fieldset', array(), array(
		$node('legend', array('text' => $legend)),
		$node('table', array('cssClass' => 'table pg-table', '_attrs' => array(array('name' => 'data-pg-table', 'value' => 'tq1'))), array(
			$node('thead', array(), array($node('tr', array(), $head))),
			$node('tbody', array(), $body),
		)),
	));
}

function test_custom_form_table_rows_are_fields()
{
	$cols = array('Disagree', 'Neutral', 'Agree');
	$fields = _pg_cf_controls(_test_cf_table_tree(array('Speed', 'Price'), $cols, array('speed', 'price')), 0);
	pg_assert_same(array('speed', 'price'), array_keys($fields), 'one field a row, named after the row');
	pg_assert_same('Our service · Speed', $fields['speed']['label'], 'listed as "Table · Row"');
	pg_assert_same('Our service · Price', $fields['price']['label']);
	pg_assert_same('radio button', $fields['price']['type']);
	pg_assert_same($cols, array_column($fields['speed']['options'], 'value'), 'the columns are the answers');
	pg_assert_same($cols, array_column($fields['price']['options'], 'label'), 'labelled by the column text');
	pg_assert_same(array('is' => 'table', 'table' => 'tq1', 'row' => 'Price'), pg_cf_field_kind($fields['price']), 'the derived kind');
	pg_assert_same('{"kind":{"is":"table","table":"tq1","row":"Price"}}',
		pg_cf_rules_json($fields['price']['rules'], 'radio button'), 'the stored JSON');
	pg_assert_same('Neutral', pg_cf_kind_answer_text($fields['price'], 'Neutral'), 'the answer is the column text');

	// Parity: the same markup without a kind is labelled by its legend.
	$plain = _pg_cf_controls(_test_cf_table_tree(array('Speed'), $cols, array('speed'), false), 0);
	pg_assert_same('Our service', $plain['speed']['label'], 'a plain radio group');
	pg_assert_same(array(), $plain['speed']['rules'], 'no rules');
}

function test_custom_form_table_rows_added_renamed_removed()
{
	$cols = array('No', 'Yes');
	// A row added: a new field, every row with the same answers.
	$three = _pg_cf_controls(_test_cf_table_tree(array('A', 'B', 'C'), $cols, array('a', 'b', 'c')), 0);
	pg_assert_same(array('a', 'b', 'c'), array_keys($three));
	foreach ($three as $f) pg_assert_same($cols, array_column($f['options'], 'value'), 'same answers on ' . $f['name']);
	// A row renamed: its label and kind follow, its name stays.
	$renamed = _pg_cf_controls(_test_cf_table_tree(array('A', 'Bee', 'C'), $cols, array('a', 'b', 'c')), 0);
	pg_assert_same('Our service · Bee', $renamed['b']['label']);
	pg_assert_same('Bee', pg_cf_field_kind($renamed['b'])['row']);
	// A row removed: its field leaves the form.
	$two = _pg_cf_controls(_test_cf_table_tree(array('A', 'C'), $cols, array('a', 'c')), 0);
	pg_assert_same(array('a', 'c'), array_keys($two), 'the removed row is no field');
}

function test_custom_form_table_columns_added_renamed_removed()
{
	$names = array('a', 'b');
	$added = _pg_cf_controls(_test_cf_table_tree(array('A', 'B'), array('No', 'Maybe', 'Yes'), $names), 0);
	$renamed = _pg_cf_controls(_test_cf_table_tree(array('A', 'B'), array('No', 'Perhaps', 'Yes'), $names), 0);
	$removed = _pg_cf_controls(_test_cf_table_tree(array('A', 'B'), array('No', 'Yes'), $names), 0);
	foreach ($names as $n) {
		pg_assert_same(array('No', 'Maybe', 'Yes'), array_column($added[$n]['options'], 'value'), 'a column added to row ' . $n);
		pg_assert_same(array('No', 'Perhaps', 'Yes'), array_column($renamed[$n]['options'], 'value'), 'a column renamed in row ' . $n);
		pg_assert_same(array('No', 'Yes'), array_column($removed[$n]['options'], 'value'), 'a column removed from row ' . $n);
	}
}

function test_custom_form_table_assets_once()
{
	pg_assert_same('<style>' . pg_cf_table_css() . '</style>', pg_cf_table_assets(), 'the stylesheet, no script');
	pg_assert_same('', pg_cf_table_assets(), 'once per page');
	pg_assert_true(strpos(pg_cf_table_css(), '@media (max-width:575.98px)') !== false, 'cards under 576 px');
}

// The canvas draws a table question with the site's stylesheet text; the
// palette item, its rows' grouping and the site's asset hook are in place.
function test_custom_form_table_wiring_sources()
{
	$js = (string)file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_true(strpos($js, "'" . pg_cf_table_css() . "',") !== false, 'IFRAME_CSS carries pg_cf_table_css()');
	pg_assert_true(strpos($js, "table:      { label: _sdT('Table question')") !== false, 'the palette item');
	pg_assert_true(strpos($js, "'rating', 'scale', 'table', 'toggle',") !== false, 'in the palette order');
	pg_assert_true(strpos($js, "if (table && tag === 'tr') fieldset = n;") !== false, 'each row a group of its own in the designer');
	$widgets = (string)file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php');
	pg_assert_true(strpos($widgets, "strpos(\$rendered, 'data-pg-table') !== false ? pg_cf_table_assets()") !== false, 'assets only with a table');
}
