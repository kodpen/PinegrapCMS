<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for find and replace and "Place a component" as Assistant
 * operations (includes/fn/designer_ai_place.php): replace_text_many with
 * its hits and regular expressions, place_component with a shared
 * component, a palette block and a My library entry, the palette's block
 * list, find_components and the card's lines.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');

// A page with a heading, a paragraph with a link and a section to place in.
function _designer_ai_place_tree()
{
	return pg_design_ai_tree(array(
		'type'     => 'root',
		'_id'      => 'sd_1',
		'props'    => array(),
		'children' => array(
			array(
				'type'     => 'semantic',
				'_id'      => 'sd_2',
				'props'    => array('tag' => 'section', 'cssClass' => 'hero'),
				'children' => array(
					array('type' => 'semantic', '_id' => 'sd_3', 'props' => array('tag' => 'h1', 'text' => 'Write us an email'), 'children' => array()),
					array('type' => 'content', '_id' => 'sd_4', 'props' => array('contentType' => 'paragraph', 'text' => 'Send an email to <a href="/email">our email desk</a>: 12 items, 3 items.'), 'children' => array()),
				),
			),
			array('type' => 'semantic', '_id' => 'sd_5', 'props' => array('tag' => 'footer', 'text' => 'Email us'), 'children' => array()),
		),
	));
}

function _designer_ai_place_text($tree, $id)
{
	$node = pg_design_ai_node($tree, $id);

	return (string) $node['props']['text'];
}

// A shared component's tree with a variant and two open fields.
function _designer_ai_place_component()
{
	return array(
		'type'     => 'root',
		'_id'      => 'c1',
		'props'    => array('_variants' => array(array('name' => 'Dark', 'nodes' => array('c2' => array('cssClass' => 'card text-bg-dark'))))),
		'children' => array(
			array('type' => 'semantic', '_id' => 'c2', 'props' => array('tag' => 'div', 'cssClass' => 'card'), 'children' => array(
				array('type' => 'content', '_id' => 'c3', 'props' => array('contentType' => 'heading', 'text' => 'Plan', '_open' => array(array('id' => 'of_title01', 'kind' => 'text', 'label' => 'Title'))), 'children' => array()),
				array('type' => 'semantic', '_id' => 'c4', 'props' => array('tag' => 'p', 'text' => 'Note', '_open' => array(array('id' => 'of_note0001', 'kind' => 'shown', 'label' => 'Note'))), 'children' => array()),
			)),
		),
	);
}

function test_designer_ai_replace_many_is_an_operation_and_a_tool()
{
	pg_assert_true(in_array('replace_text_many', pg_design_ai_op_names(), true), 'operation listed');
	pg_assert_true(in_array('place_component', pg_design_ai_op_names(), true), 'operation listed');
	pg_assert_same(array_values(array_diff(pg_design_ai_op_names(), array())), array_values(array_diff(array_keys(pg_design_ai_ops_guide()), array('html'))), 'the guide follows the operations');

	foreach (array('replace_text_many', 'find_components', 'place_component') as $name) {
		pg_assert_true(in_array($name, pg_design_ai_tool_names(), true), $name . ' is a tool');
	}

	$names = array_map(function ($t) { return $t['function']['name']; }, pg_design_ai_tools());
	pg_assert_same(array(), array_values(array_diff(pg_design_ai_tool_names(), $names)), 'every tool is offered');
}

function test_designer_ai_replace_many_counts_each_pair()
{
	$result = pg_design_ai_apply_ops(_designer_ai_place_tree(), array(array('op' => 'replace_text_many', 'pairs' => array(
		array('find' => 'email', 'replace' => 'e-mail'),
		array('find' => 'Write us', 'replace' => 'Send us'),
	))));

	pg_assert_same(true, $result['ok'], 'ok: ' . $result['error']);
	pg_assert_same('Send us an e-mail', _designer_ai_place_text($result['tree'], 'sd_3'), 'both pairs');
	pg_assert_same('Send an e-mail to <a href="/email">our e-mail desk</a>: 12 items, 3 items.', _designer_ai_place_text($result['tree'], 'sd_4'), 'address kept');
	pg_assert_same('e-mail us', _designer_ai_place_text($result['tree'], 'sd_5'), 'any case, as the Find and Replace window starts');
	pg_assert_same(array(
		array('find' => 'email', 'replace' => 'e-mail', 'count' => 4, 'texts' => 3),
		array('find' => 'Write us', 'replace' => 'Send us', 'count' => 1, 'texts' => 1),
	), $result['hits'], 'the hits of each pair');
	pg_assert_contains('replace_text_many:', $result['lines'][0], 'its step');

	$case = pg_design_ai_apply_ops(_designer_ai_place_tree(), array(array('op' => 'replace_text_many', 'match_case' => true, 'pairs' => array(array('find' => 'email', 'replace' => 'mail')))));
	pg_assert_same('Email us', _designer_ai_place_text($case['tree'], 'sd_5'), 'match case');
}

function test_designer_ai_replace_many_refuses_a_pair_that_finds_nothing()
{
	$result = pg_design_ai_apply_ops(_designer_ai_place_tree(), array(array('op' => 'replace_text_many', 'pairs' => array(
		array('find' => 'email', 'replace' => 'mail'),
		array('find' => 'fax', 'replace' => 'phone'),
	))));

	pg_assert_same(false, $result['ok'], 'all or nothing');
	pg_assert_contains('pairs[1]', $result['error'], 'names the pair');

	$empty = pg_design_ai_apply_ops(_designer_ai_place_tree(), array(array('op' => 'replace_text_many', 'pairs' => array())));
	pg_assert_same(false, $empty['ok'], 'no pairs');
}

function test_designer_ai_replace_many_regular_expression()
{
	$result = pg_design_ai_apply_ops(_designer_ai_place_tree(), array(array('op' => 'replace_text_many', 'regex' => true, 'pairs' => array(
		array('find' => '(\d+) items', 'replace' => '$1 pieces'),
	))));

	pg_assert_same(true, $result['ok'], 'ok: ' . $result['error']);
	pg_assert_same('Send an email to <a href="/email">our email desk</a>: 12 pieces, 3 pieces.', _designer_ai_place_text($result['tree'], 'sd_4'), 'groups in markup');
	pg_assert_same('$1 pieces', $result['hits'][0]['replace'], 'the replacement as written');

	$plain = pg_design_ai_apply_ops(_designer_ai_place_tree(), array(array('op' => 'replace_text_many', 'regex' => true, 'pairs' => array(
		array('find' => '^(\w+) us$', 'replace' => '$1 $$ $& $<x>'),
	))));
	pg_assert_same('Email $ Email us ', _designer_ai_place_text($plain['tree'], 'sd_5'), 'a plain text, $$ $& and a missing name');

	foreach (array('(', 'x*') as $bad) {
		$refused = pg_design_ai_apply_ops(_designer_ai_place_tree(), array(array('op' => 'replace_text_many', 'regex' => true, 'pairs' => array(array('find' => $bad, 'replace' => 'y')))));
		pg_assert_same(false, $refused['ok'], $bad . ' refused');
		pg_assert_contains('regular expression', $refused['error'], $bad . ' said why');
	}
}

function test_designer_ai_regex_expand()
{
	pg_assert_same('b-a', pg_design_ai_regex_expand('$2-$1', array('ab', 'a', 'b')));
	pg_assert_same('a2', pg_design_ai_regex_expand('$12', array('ab', 'a')), '$12 with one group');
	pg_assert_same('$9', pg_design_ai_regex_expand('$9', array('ab', 'a')), 'no such group');
	pg_assert_same('x', pg_design_ai_regex_expand('$<n>', array('x', 'x', 'n' => 'x')));
}

function test_designer_ai_place_a_shared_component()
{
	$tree = _designer_ai_place_tree();
	$found = array('name' => 'Price card', 'tree' => _designer_ai_place_component());
	$op = array('op' => 'place_component', 'component' => '7', 'after' => 'sd_3', 'variant' => 'dark', 'fields' => array('title' => 'Gold', 'of_note0001' => false));
	$step = pg_design_ai_place_op($tree, pg_design_ai_index($tree), $op, $found);

	pg_assert_same(true, $step['ok'], 'ok: ' . $step['error']);

	$hero = pg_design_ai_node($step['tree'], 'sd_2');
	$ref = $hero['children'][1];

	pg_assert_same('shared_ref', $ref['type'], 'placed after the heading');
	pg_assert_same(7, $ref['props']['sharedId']);
	pg_assert_same('Price card', $ref['props']['sharedName']);
	pg_assert_same('Dark', $ref['props']['_variant'], 'the variant as it is named');
	pg_assert_same(array('of_title01' => 'Gold', 'of_note0001' => false), $ref['props']['_place'], 'fields by label or id');
	pg_assert_same(array(), $ref['children'], 'children stay empty');
	pg_assert_true(!empty($ref['_id']), 'a new id');
	pg_assert_same(array('kind' => 'component', 'id' => '7', 'name' => 'Price card'), $step['placed']);
	pg_assert_true(!isset($step['place']), 'nothing left for the Studio');
}

function test_designer_ai_place_refusals()
{
	$tree = _designer_ai_place_tree();
	$index = pg_design_ai_index($tree);
	$found = array('name' => 'Price card', 'tree' => _designer_ai_place_component());
	$cases = array(
		array(array('op' => 'place_component', 'after' => 'sd_3'), $found, 'Name one of'),
		array(array('op' => 'place_component', 'block' => 'x', 'component' => '7', 'after' => 'sd_3'), $found, 'Name one of'),
		array(array('op' => 'place_component', 'component' => '9', 'after' => 'sd_3'), null, 'no shared component 9'),
		array(array('op' => 'place_component', 'component' => '7', 'after' => 'sd_99'), $found, 'no node sd_99'),
		array(array('op' => 'place_component', 'component' => '7', 'after' => 'sd_3', 'variant' => 'Light'), $found, 'one of Dark'),
		array(array('op' => 'place_component', 'component' => '7', 'after' => 'sd_3', 'fields' => array('Price' => '9')), $found, 'Title (text)'),
		array(array('op' => 'place_component', 'component' => '7', 'after' => 'sd_3', 'fields' => array('Note' => 'yes')), $found, 'true or false'),
		array(array('op' => 'place_component', 'block' => 'hero-split', 'after' => 'sd_3', 'variant' => 'Dark'), array('name' => 'Hero: Split', 'tree' => null), 'only a shared component'),
	);

	foreach ($cases as $i => $case) {
		$step = pg_design_ai_place_op($tree, $index, $case[0], $case[1]);
		pg_assert_same(false, $step['ok'], 'case ' . $i);
		pg_assert_contains($case[2], $step['error'], 'case ' . $i);
	}
}

function test_designer_ai_place_a_block_or_library_entry_in_the_studio()
{
	$tree = _designer_ai_place_tree();
	$index = pg_design_ai_index($tree);
	$block = pg_design_ai_place_op($tree, $index, array('op' => 'place_component', 'block' => 'features-grid', 'before' => 'sd_5'), array('name' => 'Features: Grid', 'tree' => null));

	pg_assert_same(true, $block['ok'], 'ok: ' . $block['error']);
	pg_assert_same($tree, $block['tree'], 'the tree left as it is');
	pg_assert_same(array('kind' => 'block', 'id' => 'features-grid', 'name' => 'Features: Grid', 'parent' => 'sd_1', 'before' => 'sd_5'), $block['place']);

	$last = pg_design_ai_place_op($tree, $index, array('op' => 'place_component', 'library' => '12', 'parent' => 'sd_2', 'index' => 100000), array('name' => 'Team row', 'tree' => null));
	pg_assert_same(array('kind' => 'library', 'id' => '12', 'name' => 'Team row', 'parent' => 'sd_2', 'before' => ''), $last['place'], 'last inside');

	pg_assert_true(pg_design_ai_place_in_studio(array(array('op' => 'place_component', 'library' => 12))), 'built in the Studio');
	pg_assert_true(!pg_design_ai_place_in_studio(array(array('op' => 'place_component', 'component' => 12))), 'a component is not');
	pg_assert_true(pg_design_ai_places_any(array(array('op' => 'place_component', 'component' => 12))));
}

function test_designer_ai_block_items_read_from_a_source()
{
	$js = "items: [\n" .
		"  { label: _sdT('Hero: Split'),  type: 'component', icon: 'bi-x', extra: { componentType: 'hero-split' } },\n" .
		"  { label: _sdT('Team\\'s Grid'), type: 'component', extra: { componentType: 'team-grid' },\n" .
		"  { label: _sdT('Again'), extra: { componentType: 'hero-split' } },\n" .
		"  { label: _sdT('Text'), type: 'content' },\n" .
		"  { componentType: 'loose' }\n]";

	pg_assert_same(array('hero-split' => 'Hero: Split', 'team-grid' => 'Team\'s Grid'), pg_design_ai_block_items($js));

	$all = pg_design_ai_block_catalog();
	pg_assert_true(isset($all['features-grid']) && isset($all['library-hero']), 'the core and a family file are read');
}

function test_designer_ai_find_components_in()
{
	$blocks = array('hero-split' => 'Hero: Split', 'pricing-tiers' => 'Pricing: Tiers');
	$components = array(array('id' => 3, 'name' => 'Price card', 'variants' => array('Dark'), 'fields' => array('Title (text)')), array('id' => 4, 'name' => 'Header', 'variants' => array(), 'fields' => array()));
	$library = array(array('id' => 9, 'name' => 'Our prices', 'group' => 'Shop'));
	$out = pg_design_ai_find_components_in('PRIC', $blocks, $components, $library);

	pg_assert_same(array(array('block' => 'pricing-tiers', 'name' => 'Pricing: Tiers')), $out['blocks']);
	pg_assert_same(array(array('component' => 3, 'name' => 'Price card', 'variants' => array('Dark'), 'fields' => array('Title (text)'))), $out['components']);
	pg_assert_same(array(array('library' => 9, 'name' => 'Our prices')), $out['library']);

	$all = pg_design_ai_find_components_in('', $blocks, $components, $library);
	pg_assert_same(2, count($all['components']), 'no words: all');
}

// İ, I, ı and i are one letter in the search, on both sides.
function test_designer_ai_find_components_in_turkish_letters()
{
	$components = array(
		array('id' => 3, 'name' => 'İletişim Kartı'),
		array('id' => 4, 'name' => 'ÇALIŞMA SAATLERİ'),
		array('id' => 5, 'name' => 'Price List'),
	);
	$blocks = array('info-card' => 'BİLGİ KARTI');
	$library = array(array('id' => 9, 'name' => 'Fiyat Listesi', 'group' => 'IŞIKLI'));
	$ids = function ($words) use ($blocks, $components, $library) {
		return array_column(pg_design_ai_find_components_in($words, $blocks, $components, $library)['components'], 'component');
	};

	pg_assert_same(array(3), $ids('iletişim'), 'a name with İ');
	pg_assert_same(array(3), $ids('İLETİŞİM KARTI'), 'words in capitals');
	pg_assert_same(array(4), $ids('çalışma saatleri'), 'a name in capitals');
	pg_assert_same(array(5), $ids('price list'), 'an English name');
	pg_assert_same(array(5), $ids('PRICE LIST'), 'an English name, words in capitals');
	pg_assert_same(array(), $ids('takvim'), 'another word finds nothing');

	$out = pg_design_ai_find_components_in('bilgi kartı', $blocks, $components, $library);
	pg_assert_same('info-card', $out['blocks'][0]['block'], 'a palette block');
	$out = pg_design_ai_find_components_in('ışıklı', $blocks, $components, $library);
	pg_assert_same(9, $out['library'][0]['library'], 'a My library entry by its group');
}

// An open field is named by its label in any case, Turkish letters too; the
// label written exactly wins over one that only folds to the same word.
function test_designer_ai_place_fields_turkish_labels()
{
	$open = function ($id, $label) {
		return array('type' => 'semantic', '_id' => 'n_' . $id, 'props' => array('tag' => 'p', 'text' => 'x', '_open' => array(array('id' => $id, 'kind' => 'text', 'label' => $label))), 'children' => array());
	};
	$component = array('type' => 'root', '_id' => 'r', 'props' => array(), 'children' => array($open('fa', 'BAŞLIK'), $open('fb', 'İletişim'), $open('fc', 'Acı'), $open('fd', 'Aci')));

	pg_assert_same(4, count(pg_co_open_fields($component)), 'the four fields are open');
	$out = pg_design_ai_place_fields($component, array('başlık' => 'A', 'iletişim' => 'B', 'Aci' => 'C'));
	pg_assert_same('', $out['error']);
	pg_assert_same(array('fa' => 'A', 'fb' => 'B', 'fd' => 'C'), $out['values']);
}

function test_designer_ai_place_lines_and_tool_ops()
{
	$lines = pg_design_ai_place_present(array(array('kind' => 'block', 'id' => 'features-grid', 'name' => 'Feature cards')),
		array(array('find' => 'email', 'replace' => 'e-mail', 'count' => 4, 'texts' => 3)));

	pg_assert_same(2, count($lines));
	pg_assert_contains('Feature cards', $lines[0]['line']);
	pg_assert_contains('e-mail', $lines[1]['line']);

	pg_assert_same(array('op' => 'place_component', 'after' => 'sd_3', 'component' => 7, 'variant' => 'Dark'),
		pg_design_ai_tool_op('place_component', array('node' => 'sd_3', 'where' => 'after', 'component' => 7, 'variant' => 'Dark', 'block' => '')));
	pg_assert_same(array('op' => 'place_component', 'parent' => 'sd_2', 'index' => 0, 'block' => 'hero-split'),
		pg_design_ai_tool_op('place_component', array('node' => 'sd_2', 'where' => 'first_inside', 'block' => 'hero-split')));
	pg_assert_same(array('op' => 'replace_text_many', 'pairs' => array(array('find' => 'a', 'replace' => 'b')), 'regex' => true),
		pg_design_ai_tool_op('replace_text_many', array('page_id' => 4, 'pairs' => array(array('find' => 'a', 'replace' => 'b')), 'regex' => true, 'node' => '')));

	pg_assert_true(pg_design_ai_ops_words_only(array(array('op' => 'replace_text_many', 'pairs' => array()))), 'words only');
}
