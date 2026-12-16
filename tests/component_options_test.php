<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Options of a shared component (includes/fn/component_overrides.php and
 * its twin assets/js/pg_component_overrides.js): the options a root keeps
 * (a switch or a list of choices, each setting a class or an attribute on
 * a node inside), a place's choices, the tree drawn with them, the place
 * marker, the site drawing and the save's cleaning.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once __DIR__ . '/component_overrides_render_test.php';

// The promo card with three options and some malformed entries.
function component_options_tree()
{
	$tree = component_overrides_render_tree();
	$tree['children'][2]['props']['cssClass'] = 'btn btn-primary';
	$tree['props']['_options'] = array(
		array('id' => 'op_size', 'label' => '  Size ', 'kind' => 'choices', 'node' => 'sd_b', 'set' => 'class', 'choices' => array(
			array('label' => 'Medium', 'value' => ''),
			array('label' => 'Large', 'value' => 'btn-lg'),
			array('label' => 'Small', 'value' => '  btn-sm   bad!class '),
		)),
		array('id' => 'op_dark', 'label' => 'Dark', 'kind' => 'switch', 'node' => 'root', 'set' => 'class', 'attr' => 'title', 'choices' => array(
			array('label' => 'Off', 'value' => ''),
			array('label' => 'On', 'value' => 'text-bg-dark'),
			array('label' => 'Third', 'value' => 'extra'),
		)),
		array('id' => 'op_tab', 'label' => 'Opens in', 'kind' => 'choices', 'node' => 'sd_b', 'set' => 'attr', 'attr' => 'target', 'choices' => array(
			array('label' => 'This tab', 'value' => ''),
			array('label' => 'A new tab', 'value' => '_blank'),
		)),
		array('id' => 'op_size', 'label' => 'Taken', 'kind' => 'switch', 'node' => 'sd_b', 'set' => 'class', 'choices' => array(array('value' => ''), array('value' => 'x'))),
		array('id' => 'op_click', 'label' => 'Script', 'kind' => 'switch', 'node' => 'sd_b', 'set' => 'attr', 'attr' => 'onclick', 'choices' => array(array('value' => ''), array('value' => 'x()'))),
		array('id' => 'op_style', 'label' => 'Style', 'kind' => 'switch', 'node' => 'sd_b', 'set' => 'attr', 'attr' => 'style', 'choices' => array(array('value' => ''), array('value' => 'color:red'))),
		array('id' => 'op_one', 'label' => 'One', 'kind' => 'choices', 'node' => 'sd_b', 'set' => 'class', 'choices' => array(array('label' => 'A', 'value' => 'a'))),
		array('id' => 'Bad id', 'label' => 'Bad', 'kind' => 'switch', 'node' => 'sd_b', 'set' => 'class', 'choices' => array(array('value' => ''), array('value' => 'x'))),
		array('id' => 'op_kind', 'label' => 'Kind', 'kind' => 'slider', 'node' => 'sd_b', 'set' => 'class', 'choices' => array(array('value' => ''), array('value' => 'x'))),
		array('id' => 'op_node', 'label' => 'Node', 'kind' => 'switch', 'node' => '', 'set' => 'class', 'choices' => array(array('value' => ''), array('value' => 'x'))),
		'not an option',
	);
	return $tree;
}

function test_component_options_cleaned()
{
	$list = pg_co_options(component_options_tree());

	pg_assert_same(array('op_size', 'op_dark', 'op_tab'), array_column($list, 'id'), 'a taken id, a script or style attribute, one choice, a bad id, kind or node dropped');
	pg_assert_same(array(
		'id' => 'op_size', 'label' => 'Size', 'kind' => 'choices', 'node' => 'sd_b', 'set' => 'class',
		'choices' => array(
			array('label' => 'Medium', 'value' => ''),
			array('label' => 'Large', 'value' => 'btn-lg'),
			array('label' => 'Small', 'value' => 'btn-sm'),
		),
	), $list[0], 'a trimmed label; a class value keeps its valid class names');
	pg_assert_same(array(
		'id' => 'op_dark', 'label' => 'Dark', 'kind' => 'switch', 'node' => 'root', 'set' => 'class',
		'choices' => array(array('label' => 'Off', 'value' => ''), array('label' => 'On', 'value' => 'text-bg-dark')),
	), $list[1], 'a switch keeps two values, off first; a class option keeps no attribute');
	pg_assert_same('target', $list[2]['attr'], 'an attribute option keeps its name');
	pg_assert_same(array(), pg_co_options(component_overrides_render_tree()), 'a component with no option');

	$many = component_overrides_render_tree();
	$many['props']['_options'] = array();
	for ($i = 0; $i < 15; $i++) {
		$many['props']['_options'][] = array('id' => 'op_' . $i, 'label' => 'O', 'kind' => 'switch', 'node' => 'sd_b', 'set' => 'class', 'choices' => array(array('value' => ''), array('value' => 'c' . $i)));
	}
	pg_assert_same(12, count(pg_co_options($many)), 'at most twelve options');

	$wide = component_overrides_render_tree();
	$choices = array();
	for ($i = 0; $i < 14; $i++) $choices[] = array('label' => 'C' . $i, 'value' => 'c' . $i);
	$wide['props']['_options'] = array(array('id' => 'op_w', 'label' => 'W', 'kind' => 'choices', 'node' => 'sd_b', 'set' => 'class', 'choices' => $choices));
	pg_assert_same(12, count(pg_co_options($wide)[0]['choices']), 'at most twelve choices');

	pg_assert_true(pg_co_option_attr_ok('data-size'), 'a data attribute');
	pg_assert_true(pg_co_option_attr_ok('aria-pressed'), 'an aria attribute');
	pg_assert_true(pg_co_option_attr_ok('rel'), 'a listed attribute');
	foreach (array('onclick', 'style', 'href', 'src', 'id', 'class', 'data-pg-node', 'Data-x', 'data-', 'formaction', '') as $name) {
		pg_assert_false(pg_co_option_attr_ok($name), $name . ' is not an option\'s attribute');
	}
	pg_assert_true(pg_co_valid_field_id(pg_co_new_field_id(array(), 'op_')), 'a new option id is a valid id');
	pg_assert_same(0, strpos(pg_co_new_field_id(array(), 'op_'), 'op_'), 'it starts op_');
}

function test_component_options_applied()
{
	$tree = component_options_tree();
	$own = pg_co_apply_options($tree, array());

	pg_assert_same('btn btn-primary', $own['children'][2]['props']['cssClass'], 'no choice: the first value (no size class)');
	pg_assert_false(isset($own['props']['cssClass']), 'a switch off adds nothing to a node with no class');
	pg_assert_false(isset($own['children'][2]['props']['_attrs']), 'no target');

	$placed = pg_co_apply_options($tree, array('op_size' => 1, 'op_dark' => true, 'op_tab' => 1));
	pg_assert_same('btn btn-primary btn-lg', $placed['children'][2]['props']['cssClass'], 'the chosen class is added');
	pg_assert_same('text-bg-dark', $placed['props']['cssClass'], 'a switch on adds its class');
	pg_assert_same(array(array('name' => 'target', 'value' => '_blank')), $placed['children'][2]['props']['_attrs'], 'the chosen attribute is set');
	pg_assert_same('Shop now', $placed['children'][2]['props']['text'], 'the text stays the component\'s');
	pg_assert_same('btn btn-primary', $tree['children'][2]['props']['cssClass'], 'the given tree is not changed');

	$had = $tree;
	$had['children'][2]['props']['cssClass'] = 'btn btn-sm btn-primary';
	$had['children'][2]['props']['_attrs'] = array(array('name' => 'Target', 'value' => '_self'), array('name' => 'data-x', 'value' => '1'));
	$small = pg_co_apply_options($had, array('op_size' => 1, 'op_tab' => 0));
	pg_assert_same('btn btn-primary btn-lg', $small['children'][2]['props']['cssClass'], 'another choice\'s class is taken off');
	pg_assert_same(array(array('name' => 'data-x', 'value' => '1')), $small['children'][2]['props']['_attrs'], 'an empty value takes the attribute off, any case');

	$wrong = pg_co_apply_options($tree, array('op_size' => 9, 'op_dark' => 'yes', 'op_gone' => 1, 'op_tab' => -1));
	pg_assert_same($own, $wrong, 'a choice out of range, of another shape or of no option: the first value');

	$plain = component_overrides_render_tree();
	pg_assert_same($plain, pg_co_apply_options($plain, array('op_size' => 1)), 'no option: the tree as given');

	$nested = $tree;
	$nested['children'][] = array('_id' => 'sd_r', 'type' => 'shared_ref', 'props' => array('sharedId' => 9), 'children' => array(
		array('_id' => 'sd_b', 'type' => 'content', 'props' => array('cssClass' => 'inner'), 'children' => array()),
	));
	$in = pg_co_apply_options($nested, array('op_size' => 1));
	pg_assert_same('inner', $in['children'][4]['children'][0]['props']['cssClass'], 'a placed component inside is not entered');
}

function test_component_options_place_choices()
{
	pg_assert_same(array('op_a' => 1, 'op_b' => 0, 'op_c' => 11), pg_co_clean_choices(array(
		'op_a' => true, 'op_b' => false, 'op_c' => 11, 'op_d' => 12, 'op_e' => -1, 'op_f' => '1', 'Bad' => 1, 'op_g' => 1.5,
	)), 'a switch as 0 or 1, an index 0 to 11; anything else dropped');
	pg_assert_same(array(), pg_co_clean_choices('x'), 'not a list');

	$tree = component_options_tree();
	pg_assert_same(array('op_size' => 2, 'op_dark' => 1), pg_co_choices_kept($tree, array('op_size' => 2, 'op_dark' => true, 'op_gone' => 1, 'op_tab' => 5)),
		'a deleted option\'s choice and one past its choices are dropped');

	$ref = array('type' => 'shared_ref', 'props' => array('sharedId' => 7, '_choices' => array('op_size' => 1)));
	pg_assert_same(array('op_size' => 1), pg_co_place_choices($ref), 'a place\'s choices');
	pg_assert_same(array(), pg_co_place_choices(array('props' => array())), 'none');
}

function test_component_options_in_the_place_marker()
{
	$node = array('_id' => 'sd_r', 'type' => 'shared_ref', 'props' => array('sharedId' => 7, 'sharedName' => 'Promo card'), 'children' => array());
	$before = _render_tree_node($node, 0);

	foreach (array(array(), 'x', array('Bad' => 1, 'op_a' => 20)) as $i => $none) {
		$node['props']['_choices'] = $none;
		pg_assert_same($before, _render_tree_node($node, 0), 'no usable choice writes no marker, case ' . $i);
	}

	$node['props']['_choices'] = array('op_size' => 1, 'op_dark' => true);
	$node['props']['_variant'] = 'Dark';
	$node['props']['_place'] = array('of_title' => 'Autumn');
	$body = _render_tree_node($node, 0);
	pg_assert_true(preg_match('/^<!--pg-place:([A-Za-z0-9_-]+)--><!--pg-shared-ref:7-->/', $body, $m) === 1, 'a marker before the reference');
	pg_assert_same(array('_variant' => 'Dark', '_choices' => array('op_size' => 1, 'op_dark' => 1), 'of_title' => 'Autumn'), pg_co_place_decode($m[1]), 'it carries the choices');
}

function test_component_options_drawn_on_the_site()
{
	$tree = component_options_tree();
	$own = array(7 => component_overrides_render_html(pg_co_apply_options($tree, array())));
	$trees = array(7 => $tree);
	$calls = 0;
	$render = function ($sid, $t) use (&$calls) {
		$calls++;
		return component_overrides_render_html($t);
	};

	$m = pg_co_place_marker(array(), '', array('op_size' => 1, 'op_tab' => 1));
	$out = _pg_shared_refs_replace($m . '<!--pg-shared-ref:7-->', $own, $trees, $render);
	pg_assert_contains('btn-lg', $out, 'the place draws its choice');
	pg_assert_contains('target="_blank"', $out, 'and its attribute');

	$both = pg_co_place_marker(array('of_title' => 'Autumn'), '', array('op_size' => 2));
	$out = _pg_shared_refs_replace($both . '<!--pg-shared-ref:7-->', $own, $trees, $render);
	pg_assert_contains('Autumn', $out, 'with the place\'s own text');
	pg_assert_contains('btn btn-primary btn-sm', $out, 'and its choice');

	$calls = 0;
	$first = pg_co_place_marker(array(), '', array('op_size' => 0, 'op_gone' => 3));
	pg_assert_same($own[7], _pg_shared_refs_replace($first . '<!--pg-shared-ref:7-->', $own, $trees, $render), 'the first values: the component\'s own, byte for byte');
	pg_assert_same($own[7], _pg_shared_refs_replace('<!--pg-shared-ref:7-->', $own, $trees, $render), 'no marker: the component\'s own');
	pg_assert_same(0, $calls, 'and not drawn again');

	$escaped = $tree;
	$escaped['props']['_options'][2]['choices'][1]['value'] = '"><script>alert(1)</script>';
	$m = pg_co_place_marker(array(), '', array('op_tab' => 1));
	$out = _pg_shared_refs_replace($m . '<!--pg-shared-ref:7-->', array(7 => component_overrides_render_html($escaped)), array(7 => $escaped), $render);
	pg_assert_false(strpos($out, '<script>') !== false, 'an attribute value is escaped');
}

function test_component_options_cleaned_on_save()
{
	$page = array('type' => 'root', 'props' => array(), 'children' => array(
		array('type' => 'shared_ref', 'props' => array('sharedId' => 7, '_choices' => array('op_a' => true, 'Bad' => 1)), 'children' => array()),
		array('type' => 'shared_ref', 'props' => array('sharedId' => 7, '_choices' => array('op_a' => 'x')), 'children' => array()),
	));
	pg_co_clean_tree_places($page);

	pg_assert_same(array('op_a' => 1), $page['children'][0]['props']['_choices'], 'valid choices kept');
	pg_assert_false(array_key_exists('_choices', $page['children'][1]['props']), 'none left: dropped');
	pg_assert_true(in_array('_choices', pg_dtc_place_prop_keys(), true), 'a template keeps the choices with the place');
}

function test_component_options_canvas_draws_them()
{
	$src = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$start = strpos($src, 'function _sdPlaceDraw(');
	$body = substr($src, $start, 2000);
	pg_assert_contains('C.applyOptions(', $body, 'the canvas draws a place with its choices');
	$detach = substr($src, strpos($src, 'function _sdDetachPlace('), 1200);
	pg_assert_contains('C.applyOptions(', $detach, 'a detached place keeps its choices');
}

function test_component_options_browser_twin_answers_the_same()
{
	$tree = component_options_tree();
	$had = $tree;
	$had['children'][2]['props']['cssClass'] = 'btn btn-sm btn-primary';
	$had['children'][2]['props']['_attrs'] = array(array('name' => 'Target', 'value' => '_self'), array('name' => 'data-x', 'value' => '1'));
	$plain = component_overrides_render_tree();
	$raw = array('op_a' => true, 'op_b' => false, 'op_c' => 11, 'op_d' => 12, 'op_e' => -1, 'op_f' => '1', 'Bad' => 1, 'op_g' => 1.5);

	$js = component_overrides_test_node('var tree = ' . json_encode($tree, JSON_UNESCAPED_UNICODE) . ', had = ' . json_encode($had) . ', plain = ' . json_encode($plain) . ', raw = ' . json_encode($raw) . ';'
		. ' out = {list: C.options(tree), own: C.applyOptions(tree, {}), placed: C.applyOptions(tree, {op_size: 1, op_dark: true, op_tab: 1}),'
		. ' small: C.applyOptions(had, {op_size: 1, op_tab: 0}), same: C.applyOptions(plain, {op_size: 1}) === plain,'
		. ' clean: C.cleanChoices(raw), kept: C.choicesKept(tree, {op_size: 2, op_dark: true, op_gone: 1, op_tab: 5}),'
		. ' place: [C.placeChoices({props: {_choices: {op_size: 1}}}), C.placeChoices({props: {}})],'
		. ' attr: ["data-size", "aria-pressed", "rel", "onclick", "style", "href", "data-pg-node", "Data-x", "data-"].map(C.optionAttrOk),'
		. ' id: /^op_[a-z0-9]{8}$/.test(C.newFieldId([], "op_"))};');

	if ($js === null) {
		return;
	}

	pg_assert_same(pg_co_options($tree), $js['list'], 'the same options');
	pg_assert_same(pg_co_apply_options($tree, array()), $js['own'], 'the same tree with no choice');
	pg_assert_same(pg_co_apply_options($tree, array('op_size' => 1, 'op_dark' => true, 'op_tab' => 1)), $js['placed'], 'the same tree with choices');
	pg_assert_same(pg_co_apply_options($had, array('op_size' => 1, 'op_tab' => 0)), $js['small'], 'the same classes and attributes taken off');
	pg_assert_true($js['same'], 'no option answers the same object');
	pg_assert_same(pg_co_clean_choices($raw), $js['clean'], 'the same cleaning');
	pg_assert_same(array('op_size' => 2, 'op_dark' => 1), $js['kept'], 'the same kept choices');
	pg_assert_same(array(array('op_size' => 1), array()), $js['place'], 'the same place choices');
	pg_assert_same(array(true, true, true, false, false, false, false, false, false), $js['attr'], 'the same attribute rule');
	pg_assert_true($js['id'], 'a new option id');
}
