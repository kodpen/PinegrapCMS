<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of a shared component's per-place values where a design leaves the
 * site it was made on: a template made from a design and a My library item
 * keep the component's variants and options (the nodes they name keep their
 * ids) and a placed component's own values, variant and choices.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/designer_library.php');

// A component whose root keeps a variant naming its heading and an option
// setting a class on its button.
function _co_hunt_component()
{
	return array('_id' => 'sd_10', 'type' => 'section', '_expanded' => true,
		'props' => array(
			'cssClass' => 'card',
			'_variants' => array(array('name' => 'Dark', 'nodes' => array('sd_11' => array('cssClass' => 'text-white')))),
			'_options' => array(array('id' => 'op_size0001', 'label' => 'Size', 'kind' => 'switch', 'node' => 'sd_12', 'set' => 'class',
				'choices' => array(array('label' => 'Off', 'value' => ''), array('label' => 'On', 'value' => 'btn-lg')))),
		),
		'children' => array(
			array('_id' => 'sd_11', 'type' => 'semantic', 'props' => array('tag' => 'h2', 'text' => 'Title',
				'_open' => array(array('id' => 'of_title001', 'kind' => 'text', 'label' => 'Title')))),
			array('_id' => 'sd_12', 'type' => 'semantic', 'props' => array('tag' => 'a', 'cssClass' => 'btn', 'text' => 'Go')),
			array('_id' => 'sd_13', 'type' => 'semantic', 'props' => array('tag' => 'p', 'text' => 'Plain')),
		));
}

function test_co_hunt_named_node_ids()
{
	pg_assert_same(array('sd_11' => true, 'sd_12' => true), pg_co_named_node_ids(_co_hunt_component()));
	pg_assert_same(array(), pg_co_named_node_ids(array('type' => 'div', 'props' => array())), 'none');
	pg_assert_same(array(), pg_co_named_node_ids(null), 'not a tree');
}

// A template made from a design dropped every editor id, so the variant
// and the option named nodes the template's copy no longer had: "Dark" and
// "Size" drew nothing on a design made from it.
function test_co_hunt_template_keeps_variant_and_option_nodes()
{
	$ctx = array('widgets_by_sid' => array(), 'shared_by_sid' => array(), 'page_ids' => array(), 'site_name' => 'Acme',
		'hosts' => array(), 'emails' => array(), 'phones' => array());
	$out = pg_dtc_tokenize_tree(_co_hunt_component(), $ctx);
	pg_assert_false(isset($out['_id']), 'the root\'s id goes');
	pg_assert_false(isset($out['_expanded']));
	pg_assert_same('sd_11', isset($out['children'][0]['_id']) ? $out['children'][0]['_id'] : null, 'the variant\'s node keeps its id');
	pg_assert_same('sd_12', isset($out['children'][1]['_id']) ? $out['children'][1]['_id'] : null, 'the option\'s node keeps its id');
	pg_assert_false(isset($out['children'][2]['_id']), 'another node\'s id goes');

	$dark = pg_co_apply_variant($out, 'Dark');
	pg_assert_same('text-white', $dark['children'][0]['props']['cssClass'], 'the variant draws on the copy');
	$on = pg_co_apply_options($out, array('op_size0001' => 1));
	pg_assert_same('btn btn-lg', $on['children'][1]['props']['cssClass'], 'the option draws on the copy');
}

// The same for a My library item: the component it carries keeps the ids
// its variants and options name.
function test_co_hunt_library_keeps_variant_and_option_nodes()
{
	$item = pg_library_item_from_subtree(
		array('_id' => 'sd_1', 'type' => 'section', 'children' => array(
			array('_id' => 'sd_2', 'type' => 'shared_ref', 'props' => array('sharedId' => 4, 'sharedName' => 'Card'), 'children' => array()),
		)),
		array('name' => 'Cards'), array(),
		array('rows' => array(4 => array('name' => 'Card', 'tree' => _co_hunt_component()))));
	$tree = $item['shared']['s4']['tree'];
	pg_assert_false(isset($tree['_id']));
	pg_assert_same('sd_11', isset($tree['children'][0]['_id']) ? $tree['children'][0]['_id'] : null);
	pg_assert_same('sd_12', isset($tree['children'][1]['_id']) ? $tree['children'][1]['_id'] : null);
	pg_assert_false(isset($tree['children'][2]['_id']));
	pg_assert_false(isset($item['tree']['_id']), 'the section\'s ids go as before');
	$dark = pg_co_apply_variant($tree, 'Dark');
	pg_assert_same('text-white', $dark['children'][0]['props']['cssClass']);
}

// A My library item kept only the component's name on a place: its own
// words ("Can change per place"), its variant and its option choices were
// lost, so the inserted copy drew the component's own.
function test_co_hunt_library_keeps_place_values()
{
	$item = pg_library_item_from_subtree(
		array('type' => 'section', 'children' => array(
			array('type' => 'shared_ref', 'props' => array('sharedId' => 4, 'sharedName' => 'Card',
				'_place' => array('of_title001' => 'Our offer'), '_variant' => 'Dark', '_choices' => array('op_size0001' => 1),
				'_notes' => 'x'), 'children' => array()),
		)),
		array('name' => 'Cards'), array(),
		array('rows' => array(4 => array('name' => 'Card', 'tree' => _co_hunt_component()))));
	$props = $item['tree']['children'][0]['props'];
	pg_assert_same('s4', $props['libraryShared']);
	pg_assert_same(array('of_title001' => 'Our offer'), isset($props['_place']) ? $props['_place'] : null, 'the place\'s words');
	pg_assert_same('Dark', isset($props['_variant']) ? $props['_variant'] : null, 'its variant');
	pg_assert_same(array('op_size0001' => 1), isset($props['_choices']) ? $props['_choices'] : null, 'its choices');
	pg_assert_false(isset($props['_notes']), 'nothing else of the place');

	// Inserted on the site that has the component, the place keeps them.
	$out = pg_library_item_into_design($item, array(), array('shared' => array(4 => 'Card')));
	$ref = $out['tree']['children'][0];
	pg_assert_same(4, $ref['props']['sharedId']);
	pg_assert_same(array('of_title001' => 'Our offer'), $ref['props']['_place']);
	pg_assert_same('Dark', $ref['props']['_variant']);
}
