<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A classic page's content made into designer nodes is printed with what was
 * written and nothing else: no <div> around a region's content, no <span>
 * around a text run, no line break where none stood, the space at the edge
 * of an inline element kept. A node given a setting in the editor is drawn
 * with its element again; other imports are printed as before.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Erdal Güral. All rights reserved.
 * @license     Proprietary, see license-editors.txt
 */

require_once(PG_FUNCTIONS_DIR . '/includes/designer_region_import.php');

function _ccn_tree($content)
{
	return pg_di_common_region_tree($content, array('page_content' => true))['tree'];
}

function _ccn_print($content)
{
	return trim(_render_tree_node(_ccn_tree($content), 0, 0));
}

function test_classic_content_has_no_box_of_its_own()
{
	pg_assert_same("<h1>Soon</h1>\n<p>Wait</p>", _ccn_print('<h1>Soon</h1><p>Wait</p>'));
	$box = _ccn_tree('<p>Wait</p>')['children'][0];
	pg_assert_same(1, $box['props']['_editable'], 'the editor still has the block people edit');
	$box['props']['cssClass'] = 'lead';
	pg_assert_contains('<div class="lead">', _render_tree_node($box), 'a class given to it draws it');
	unset($box['props']['cssClass'], $box['props']['_bare']);
	pg_assert_contains('<div>', _render_tree_node($box), 'a block saved before is drawn as it was');
}

function test_classic_text_stands_as_it_was_written()
{
	foreach (array(
		'<li>Call <b>us</b> now</li>',
		'<div>a<b>b</b>c</div>',
		'<div><strong>Price: </strong>19</div>',
		'<div><img src="a.png" alt=""> Text<br>more</div>',
		'<div><a href="/x">One </a>two</div>',
		'<div class="title"><span>Tips</span></div>',
	) as $html) {
		pg_assert_same($html, preg_replace('/<img[^>]*>/', '<img src="a.png" alt="">', _ccn_print($html)), $html);
	}
}

function test_classic_text_run_with_a_setting_is_a_span()
{
	$run = _ccn_tree('<li>Call <b>us</b></li>')['children'][0]['children'][0]['children'][0];
	pg_assert_same('Call ', $run['props']['text']);
	pg_assert_same('Call ', rtrim(_render_tree_node($run), "\n"));
	foreach (array('cssClass' => 'red', 'inlineStyle' => 'color: red', 'id' => 'call') as $name => $value) {
		$set = $run;
		$set['props'][$name] = $value;
		pg_assert_contains('<span', _render_tree_node($set), $name);
	}
	$run['props']['_notes'] = 'check this';
	pg_assert_false(strpos(_render_tree_node($run), '<span'), 'a note is not a setting');
}

function test_classic_element_changed_in_the_editor_keeps_its_line_breaks()
{
	$title = _ccn_tree('<div><span>One</span><span>two</span></div>')['children'][0]['children'][0];
	pg_assert_same('<div><span>One</span><span>two</span></div>', trim(_render_tree_node($title)));
	$title['children'][] = pg_di_mk('semantic', array('tag' => 'span', 'cssClass' => '', 'text' => 'three'));
	pg_assert_same(1, preg_match('~two</span>\s+<span>three~', _render_tree_node($title)), 'an added word is not glued on');
}

function test_other_imports_are_printed_as_before()
{
	$ctx = (object) array('fragment' => true, 'svg_raw' => array(), 'warnings' => array(), 'files' => array(), 'base_dir' => '');
	$doc = new DOMDocument();
	$doc->loadHTML('<div><strong>Price: </strong>19<i></i></div>');
	$node = pg_di_node($doc->getElementsByTagName('div')->item(0), $ctx);
	pg_assert_false(strpos(json_encode($node), '_bare'));
	pg_assert_false(strpos(json_encode($node), '_tight'));
	pg_assert_same('Price:', $node['children'][0]['props']['text']);
	pg_assert_contains('<span>19</span>', _render_tree_node($node));
}

// A part shown to some visitors only, chosen in the editor: what stands
// beside it in the text gains no space.
function test_classic_text_with_a_condition_gains_no_space()
{
	$shown = array('_bindings' => array('show_if' => '__visit_signed_in'), '_bindParams' => array('show_if' => array('op' => 'not_empty')));
	foreach (array(
		'<li>No.<b>7</b>, <i>ok</i></li>' => array('<li><b>7</b>, <i>ok</i></li>', '<li>No., <i>ok</i></li>', '<li>No.<b>7</b><i>ok</i></li>', '<li>No.<b>7</b>,</li>'),
		'<li>a<img src="a.png" alt="">b</li>' => array('<li><img>b</li>', '<li>ab</li>', '<li>a<img></li>'),
		'<li><u>x</u>-<u>y</u> z</li>' => array('<li>-<u>y</u> z</li>', '<li><u>x</u><u>y</u> z</li>', '<li><u>x</u>- z</li>', '<li><u>x</u>-<u>y</u></li>'),
	) as $html => $without) {
		foreach ($without as $i => $rest) {
			$tree = _ccn_tree($html);
			$tree['children'][0]['children'][0]['children'][$i]['props'] += $shown;
			$drawn = _render_tree_node($tree, 0, 0);
			foreach (array('1' => $html, '' => $rest) as $in => $want) {
				$seen = trim(pg_page_facts_resolve($drawn, array('__visit_signed_in' => (string) $in)));
				pg_assert_same(preg_replace('/<img[^>]*>/', '<img>', $want), preg_replace(array('/<img[^>]*>/', '~\s+(?=</li>)|(?<=<li>)\s+~'), array('<img>', ''), $seen), $html . ' part ' . $i . ', "' . $in . '"');
			}
		}
	}
}
