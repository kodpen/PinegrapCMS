<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for includes/translate/extract.php: the texts a page, a shared
 * component or a system widget draws, as extraction reads them out of the
 * layout tree.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The walked texts of a tree as (field, text) pairs.
function translate_extract_walk($tree)
{
	pg_tr_load();
	$segments = array();
	$refs = array('shared' => array(), 'menu' => array());
	$position = 0;

	pg_tr_walk_tree($tree, $segments, $refs, $position);

	$out = array();

	foreach ($segments as $segment) {
		$out[] = array($segment['field'], $segment['text']);
	}

	return $out;
}

// A value condition comparing with words, as the Bind Data panel writes it.
function translate_extract_cond($value)
{
	return array(
		'_bindings'   => array('show_if' => 'category'),
		'_bindParams' => array('show_if' => array('op' => 'eq', 'value' => $value)),
	);
}

// An element's Title and its Tooltip are drawn as its title attribute
// (_pg_node_title_attrs()): extracted, and read back by the renderer.
function test_translate_extract_title_and_tooltip()
{
	pg_tr_load();

	pg_assert_same(array(array('text', 'Hello'), array('_prop:title', 'Say hello')),
		translate_extract_walk(array('type' => 'content', 'props' => array('contentType' => 'paragraph', 'text' => 'Hello', 'title' => 'Say hello'))), 'a paragraph\'s title');
	pg_assert_same(array(array('_prop:tooltipTitle', 'Opens the shop')),
		translate_extract_walk(array('type' => 'semantic', 'props' => array('tag' => 'div', 'title' => 'Shop', 'tooltipEnabled' => true, 'tooltipTitle' => 'Opens the shop'))), 'the tooltip while it is on');
	pg_assert_same(array(array('_prop:title', 'Shop')),
		translate_extract_walk(array('type' => 'semantic', 'props' => array('tag' => 'div', 'title' => 'Shop', 'tooltipEnabled' => false, 'tooltipTitle' => 'Opens the shop'))), 'the title while the tooltip is off');
	pg_assert_same(array(array('_prop:title', 'Our team')),
		translate_extract_walk(array('type' => 'row', 'props' => array('title' => 'Our team'))), 'a grid node');
	pg_assert_same(array(array('_attrs:title', 'Panel title')),
		translate_extract_walk(array('type' => 'container', 'props' => array('title' => 'Prop title', '_attrs' => array(array('name' => 'title', 'value' => 'Panel title'))))), 'an Attributes panel title wins');
	pg_assert_same(array(array('title', 'Welcome')),
		translate_extract_walk(array('type' => 'component', 'props' => array('componentType' => 'hero', 'title' => 'Welcome'))), 'a component\'s title is its heading');

	$props = array('tag' => 'div', 'title' => 'Shop');
	pg_tr_field_set($props, '_prop:title', 'Laden');
	pg_assert_same('Laden', pg_tr_field_get($props, '_prop:title'), 'read and written as the prop');
	pg_assert_same('Laden', $props['title'], 'the prop itself');
}
