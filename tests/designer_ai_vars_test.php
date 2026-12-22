<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for "Move values to variables" as an Assistant operation
 * (includes/fn/designer_ai_vars.php): the repeated colours, sizes and fonts
 * of a page's inline styles, move_to_variables checked against them, what
 * the Studio is handed, its refusals, the card's lines with their
 * checkboxes, the tool, and that only the Studio applies it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Erdal Güral. All rights reserved.
 * @license     Proprietary, see license-editors.txt
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');

// Three headings and two texts with inline styles, one already bound, and a
// shared component whose own styles are not the page's.
function _designer_ai_vars_tree()
{
	$el = function ($id, $style, $type = 'content') {
		$props = ($type === 'content') ? array('contentType' => 'heading', 'text' => 'Title') : array('tag' => 'p', 'text' => 'Words');
		$props['_attrs'] = array(array('name' => 'style', 'value' => $style));

		return array('type' => $type, '_id' => $id, 'props' => $props, 'children' => array());
	};

	return pg_design_ai_tree(array(
		'type' => 'root', '_id' => 'sd_1', 'props' => array(), 'children' => array(
			$el('sd_2', 'color: #1A73E8; font-size: 18px; font-family: Inter, sans-serif'),
			$el('sd_3', 'color:#1a73e8;font-size:18px'),
			$el('sd_4', 'border-color: #1a73e8; color: var(--pg-var-brand); font-family: Inter, sans-serif', 'semantic'),
			$el('sd_5', 'background-color: #ff0000; font-size: 1.25rem', 'semantic'),
			array('type' => 'shared_ref', '_id' => 'sd_6', 'props' => array('sharedId' => 4), 'children' => array(
				$el('sd_7', 'background-color: #ff0000'),
			)),
		),
	));
}

function _designer_ai_vars_run($values)
{
	$tree = _designer_ai_vars_tree();

	return pg_design_ai_vars_op($tree, pg_design_ai_index($tree), array('op' => 'move_to_variables', 'values' => $values));
}

function test_designer_ai_vars_finds_the_repeated_values()
{
	$found = pg_design_ai_repeated_values(_designer_ai_vars_tree());

	pg_assert_same(array(
		array('kind' => 'color', 'value' => '#1a73e8', 'count' => 3),
		array('kind' => 'size', 'value' => '18px', 'count' => 2),
		array('kind' => 'font', 'value' => 'Inter, sans-serif', 'count' => 2),
	), array_map(function ($v) { return array('kind' => $v['kind'], 'value' => $v['value'], 'count' => $v['count']); }, $found), 'repeated only, the most used first; a shared component\'s are not the page\'s');

	pg_assert_same(array(
		array('node' => 'sd_2', 'prop' => 'color', 'was' => '#1A73E8'),
		array('node' => 'sd_3', 'prop' => 'color', 'was' => '#1a73e8'),
		array('node' => 'sd_4', 'prop' => 'border-color', 'was' => '#1a73e8'),
	), $found[0]['places'], 'each place with the value as it is written');
}

function test_designer_ai_vars_hands_the_studio_the_variables()
{
	$tree = _designer_ai_vars_tree();
	$r = _designer_ai_vars_run(array(
		array('value' => '#1A73E8', 'variable' => 'brand'),
		array('value' => '18px', 'name' => 'Card text'),
		array('value' => 'Inter, sans-serif', 'variable' => 'font_body'),
	));

	pg_assert_true($r['ok'], $r['error']);
	pg_assert_same(pg_design_ai_hash($tree), pg_design_ai_hash($r['tree']), 'the tree is left as it is');
	pg_assert_same('variables', $r['place']['kind']);
	pg_assert_same(3, count($r['place']['values']));
	pg_assert_same(array('kind' => 'color', 'value' => '#1a73e8', 'variable' => 'brand', 'name' => 'Brand', 'custom' => false), array_diff_key($r['place']['values'][0], array('places' => 1)));
	pg_assert_same(3, count($r['place']['values'][0]['places']));
	pg_assert_same(array('kind' => 'size', 'value' => '18px', 'variable' => 'card-text', 'name' => 'Card text', 'custom' => true), array_diff_key($r['place']['values'][1], array('places' => 1)));
	pg_assert_same(array('value' => '#1a73e8', 'kind' => 'color', 'count' => 3, 'name' => 'Brand', 'custom' => false), $r['moved'][0]);
	pg_assert_contains('move_to_variables: 3 values, 7 places', $r['line']);
}

function test_designer_ai_vars_refusals()
{
	$cases = array(
		'none'         => array(array(), 'repeated: #1a73e8 (colour, 3 times), 18px (size, 2 times), Inter, sans-serif (font, 2 times)'),
		'once'         => array(array(array('value' => '1.25rem', 'name' => 'Big')), '1.25rem is used once'),
		'shared'       => array(array(array('value' => '#ff0000', 'name' => 'Red')), '#ff0000 is used once'),
		'not a value'  => array(array(array('value' => 'red;x', 'name' => 'Red')), 'is no colour, size or font'),
		'no target'    => array(array(array('value' => '18px')), 'give variable or name'),
		'both'         => array(array(array('value' => '18px', 'variable' => 'size_base', 'name' => 'X')), 'give variable or name'),
		'unknown'      => array(array(array('value' => '#1a73e8', 'variable' => 'primary')), 'variable: primary is no colour variable'),
		'wrong kind'   => array(array(array('value' => '#1a73e8', 'variable' => 'radius')), 'variable: radius is no colour variable'),
		'twice'        => array(array(array('value' => '18px', 'variable' => 'size_base'), array('value' => '#1a73e8', 'variable' => 'brand'), array('value' => '18PX', 'name' => 'Again')), 'values[2]: 18px is given twice'),
		'font own'     => array(array(array('value' => 'Inter, sans-serif', 'name' => 'Body')), 'a font becomes font_heading or font_body'),
		'same target'  => array(array(array('value' => '#1a73e8', 'name' => 'Card'), array('value' => '18px', 'name' => 'card')), 'values[1]: the variable card is given twice'),
	);

	foreach ($cases as $name => $case) {
		$r = _designer_ai_vars_run($case[0]);

		pg_assert_false($r['ok'], $name . ' is refused');
		pg_assert_contains($case[1], $r['error'], $name);
	}
}

function test_designer_ai_vars_runs_as_an_operation_and_only_in_the_studio()
{
	$ops = array(array('op' => 'move_to_variables', 'values' => array(array('value' => '#1a73e8', 'variable' => 'brand'))));
	// A page as the operations read it: the shared component is read from
	// the database, so it is left out here.
	$tree = _designer_ai_vars_tree();
	array_pop($tree['children']);
	$result = pg_design_ai_apply_ops($tree, $ops);

	pg_assert_true($result['ok'], $result['error']);
	pg_assert_same(1, count($result['place']), 'the Studio applies it');
	pg_assert_same('variables', $result['place'][0]['kind']);
	pg_assert_same('#1a73e8', $result['moved'][0][0]['value'], 'one list per operation');
	pg_assert_true(pg_design_ai_place_in_studio($ops), 'applied in the Studio only');
	pg_assert_true(pg_design_ai_moves_any($ops));
	pg_assert_false(pg_design_ai_moves_any(array(array('op' => 'remove', 'node' => 'sd_3'))));
	pg_assert_true(in_array('move_to_variables', pg_design_ai_op_names(), true), 'operation listed');
	pg_assert_true(isset(pg_design_ai_ops_guide()['move_to_variables']), 'the guide has its line');
	pg_assert_true(in_array('move_to_variables', pg_design_ai_tool_names(), true), 'a tool');

	$names = array_map(function ($t) { return $t['function']['name']; }, pg_design_ai_tools());
	pg_assert_true(in_array('move_to_variables', $names, true), 'offered');

	$op = pg_design_ai_tool_op('move_to_variables', array('page_id' => 3, 'values' => array(array('value' => '18px', 'name' => 'Card text'))));
	pg_assert_same(array('op' => 'move_to_variables', 'values' => array(array('value' => '18px', 'name' => 'Card text'))), $op, 'the tool maps to the operation');
}

function test_designer_ai_vars_card_lines()
{
	$r = _designer_ai_vars_run(array(
		array('value' => '#1a73e8', 'variable' => 'brand'),
		array('value' => '18px', 'name' => 'Card text'),
		array('value' => 'Inter, sans-serif', 'variable' => 'font_body'),
	));
	$lines = pg_design_ai_vars_present(array($r['moved']));

	pg_assert_same(3, count($lines));
	pg_assert_same('Colour #1a73e8, used 3 times', $lines[0]['line']);
	pg_assert_same(array(array('label' => 'Becomes', 'value' => 'Brand')), $lines[0]['values']);
	pg_assert_same(0, $lines[0]['pick'], 'a checkbox per line');
	pg_assert_same('Size 18px, used 2 times', $lines[1]['line']);
	pg_assert_same(array(array('label' => 'Becomes', 'value' => 'A new variable “Card text”')), $lines[1]['values']);
	pg_assert_same(1, $lines[1]['pick']);
	pg_assert_same('Font Inter, sans-serif, used 2 times', $lines[2]['line']);
}

// The Studio's replacement of a moved value in an element's style
// (_sdVarsMoveStyle() in style_designer.src.js): only the property that
// still holds the value as it was handed over takes the variable.
function test_designer_ai_vars_studio_style()
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return;
	}

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$from = strpos($source, "\n    function _sdVarsMoveStyle(");
	pg_assert_true($from !== false, 'the designer has _sdVarsMoveStyle()');
	$to = strpos($source, "\n    }\n", $from + 1);
	$script = substr($source, $from, $to + 7 - $from)
		. 'console.log(JSON.stringify([_sdVarsMoveStyle("color: #1A73E8; font-size: 18px", "color", "#1A73E8", "--pg-var-brand"),'
		. '_sdVarsMoveStyle("color:#000;font-size:18px", "color", "#1a73e8", "--pg-var-brand"),'
		. '_sdVarsMoveStyle("border-color: #1a73e8", "border-color", "#1a73e8", "--pg-var-c-card")]));';
	$file = tempnam(sys_get_temp_dir(), 'pgvars');
	file_put_contents($file, $script);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);

	pg_assert_same(0, $code, implode("\n", $out));
	pg_assert_same(array('color: var(--pg-var-brand); font-size: 18px', null, 'border-color: var(--pg-var-c-card)'), json_decode(implode("\n", $out), true));
}
