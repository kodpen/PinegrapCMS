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

// The words a value condition compares with are read in the page's language
// on every node (pg_tr_condition_props()), a custom HTML block, a placed
// component and a region included.
function test_translate_extract_condition_on_every_node()
{
	pg_tr_load();
	$html = array('type' => 'content', '_id' => 'h1', 'props' => array_merge(translate_extract_cond('Kültür'), array('contentType' => 'custom_html', 'html' => '<p>Merhaba dünya</p>', '_attrs' => array(array('name' => 'title', 'value' => 'Not drawn')))));
	pg_assert_same(array(array('html', 'Merhaba dünya'), array('_cond:show_if', 'Kültür')), translate_extract_walk($html), 'a custom HTML block');
	pg_assert_same(array(array('html', 'Merhaba dünya', 'text'), array('_cond:show_if', 'Kültür', 'text')),
		array_map(function ($s) { return array($s['field'], $s['text'], $s['format']); }, pg_tr_node_segments($html)), 'the editor\'s Translate section');

	pg_assert_same(array(array('_cond:show_if', 'Sanat')),
		translate_extract_walk(array('type' => 'region', 'props' => array_merge(translate_extract_cond('Sanat'), array('regionType' => 'common', 'regionName' => 'Footer')))), 'a region');
	pg_assert_same(array(array('_cond:show_if', 'Spor')),
		translate_extract_walk(array('type' => 'shared_ref', 'props' => array_merge(translate_extract_cond('Spor'), array('sharedId' => 0)))), 'a placed component');
}

// A place's text with a tag that carries a worded attribute: the attribute
// is drawn by the finished-page pass, so it is a text of the place too.
function test_translate_extract_place_text_attributes()
{
	pg_tr_load();
	$tree = array('_id' => 'r', 'type' => 'root', 'props' => array(), 'children' => array(
		array('_id' => 't', 'type' => 'content', 'props' => array('contentType' => 'paragraph', 'text' => 'Default', '_open' => array(array('id' => 'of_t', 'kind' => 'text', 'label' => 'Text')), '_attrs' => array(array('name' => 'title', 'value' => 'The component\'s own'))), 'children' => array()),
	));
	$position = 0;
	$rows = array();

	foreach (pg_tr_place_segments($tree, array('of_t' => 'Read <a href="/x" aria-label="Read the story">more</a>'), 'p1', $position) as $segment) {
		$rows[] = array($segment['node_id'], $segment['field'], $segment['text']);
	}

	pg_assert_same(array(
		array('p1.of_t', 'text', 'Read <a href="/x" aria-label="Read the story">more</a>'),
		array('p1.of_t', 'text@aria-label#0', 'Read the story'),
	), $rows, 'the place\'s text and its attribute, not the component\'s own');
}

// A place's own picture description is drawn as the picture's alt, so it is
// a text of the place; a picture whose place keeps the component's alt, and
// the component's own alt, are not.
function test_translate_extract_place_picture_alt()
{
	pg_tr_load();
	$tree = array('_id' => 'r', 'type' => 'root', 'props' => array(), 'children' => array(
		array('_id' => 'i', 'type' => 'content', 'props' => array('contentType' => 'image', 'src' => '/a.jpg', 'alt' => 'The component\'s own', '_open' => array(array('id' => 'of_p', 'kind' => 'picture', 'label' => 'Picture'))), 'children' => array()),
		array('_id' => 'j', 'type' => 'content', 'props' => array('contentType' => 'image', 'src' => '/b.jpg', 'alt' => 'Kept', '_open' => array(array('id' => 'of_q', 'kind' => 'picture', 'label' => 'Second'))), 'children' => array()),
	));
	$position = 0;
	$rows = array();

	foreach (pg_tr_place_segments($tree, array('of_p' => array('src' => '/boots.jpg', 'alt' => 'Autumn boots'), 'of_q' => '/c.jpg'), 'p1', $position) as $segment) {
		$rows[] = array($segment['node_id'], $segment['field'], $segment['text']);
	}

	pg_assert_same(array(array('p1.of_p', 'alt', 'Autumn boots')), $rows, 'the place\'s alt under the place and the field');
	pg_assert_same(array(), pg_tr_place_segments($tree, array('of_p' => array('src' => 'javascript:x', 'alt' => 'Unsafe')), 'p1', $position), 'a picture not drawn gives no text');
}
