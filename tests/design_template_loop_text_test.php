<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that no design template prints one sample sentence for every row of
 * a listing: inside a widget's loop (a loop_area, the part repeated for each
 * record or list row) a paragraph, heading, link or span whose own text has
 * six words or more carries a text binding. Short labels ("Add to cart",
 * "Read on Google Maps") pass. The nodes found when the test came in are on
 * a list that may only shrink.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The fewest words that make a node's own text a sentence rather than a
// label. The longest labels inside the shipped loops have four words ("Read
// on Google Maps", "Give to This Campaign"); the shortest sample sentences
// six ("Two adults at the same address").
function _test_dtlt_min_words()
{
	return 6;
}

// The unbound sentences the shipped templates printed in a loop when the
// test came in, as "<template>|<widget>|<first words>" => why it is a
// fault. The list may only shrink: a template leaves it when the text is
// bound or cut to a label; nothing is ever added.
function _test_dtlt_known()
{
	$card = 'one product\'s description printed on every product card';
	// Bike Shop's entries leave with issue #17102.
	$bikeshop = 'one product\'s description printed on every product card (#17102)';
	return array(
		'pinegrap-bikeshop|accessory_catalog|A light, well-ventilated helmet with a'     => $bikeshop,
		'pinegrap-bikeshop|bike_catalog|An aluminium road bike with a'                   => $bikeshop,
		'pinegrap-bikeshop|home_bikes|Frame sizes S M L XL'                              => 'one bike\'s frame sizes printed for every bike (#17102)',
		'pinegrap-bikeshop|part_catalog|A butyl tube with a 48'                          => $bikeshop,
		'pinegrap-bikeshop|voucher_catalog|A full service in the workshop,'              => $bikeshop,
		'pinegrap-museum|gift_catalog|Any amount, typed in the cart'                     => $card,
		'pinegrap-museum|membership_catalog|Two adults at the same address'              => $card,
		'pinegrap-planetarium|membership_catalog|Two adults and their children under'    => $card,
		'pinegrap-skiresort|rental_catalog|Skis, boots and poles, fitted by'             => $card,
		'pinegrap-skiresort|season_pass_catalog|Two adults and their children under'     => $card,
		'pinegrap-theatre|friends_catalog|Two people at the same address'                => $card,
		'pinegrap-theatre|gift_card_catalog|Two seats in the stalls for'                 => $card,
		'pinegrap-theatre|gift_catalog|A gift towards the free and'                      => $card,
		'pinegrap-theatre|ticket_catalog|Every seat on the ground floor'                 => $card,
		'pinegrap-veterinary|care_catalog|A soft finger brush, a long'                   => $card,
		'pinegrap-veterinary|plan_catalog|Two wellness exams, the yearly booster'        => $card,
	);
}

// How many entries the list held when the test came in.
function _test_dtlt_known_start()
{
	return 16;
}

// The words of a node's own text: tags stripped, entities decoded, a piece
// counted only when it holds a letter or a digit (a "·" or "–" is no word).
function _test_dtlt_words($text)
{
	if (!is_string($text)) return array();
	$text = html_entity_decode(strip_tags($text), ENT_QUOTES, 'UTF-8');
	$words = array();
	foreach (preg_split('/\s+/u', trim($text)) as $w) {
		if (preg_match('/[\p{L}\p{N}]/u', $w)) $words[] = $w;
	}
	return $words;
}

// Whether a node is a paragraph, heading, link or span with text of its own.
function _test_dtlt_is_text_node($node)
{
	$props = (isset($node['props']) && is_array($node['props'])) ? $node['props'] : array();
	if (!isset($props['text']) || !is_string($props['text'])) return false;
	$type = isset($node['type']) ? $node['type'] : '';
	if ($type === 'content') {
		return isset($props['contentType']) && in_array($props['contentType'], array('paragraph', 'heading', 'link'), true);
	}
	if ($type === 'semantic') {
		return isset($props['tag']) && in_array($props['tag'], array('p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'a', 'span'), true);
	}
	return false;
}

// A node's name in a path: its label, else its tag or content kind.
function _test_dtlt_name($node)
{
	$props = (isset($node['props']) && is_array($node['props'])) ? $node['props'] : array();
	foreach (array('_label', 'tag', 'contentType') as $k) {
		if (isset($props[$k]) && is_string($props[$k]) && $props[$k] !== '') return $props[$k];
	}
	return isset($node['type']) ? (string) $node['type'] : 'node';
}

// Walk one widget's tree; every unbound sentence inside a loop goes to
// $out as array('path' => ..., 'words' => ...). A shared part placed in
// the tree is read as part of it; another widget is its own record and is
// walked on its own.
function _test_dtlt_walk($node, $tpl, $in_loop, $path, &$out, $depth = 0)
{
	if (!is_array($node) || $depth > 8) return;
	$props = (isset($node['props']) && is_array($node['props'])) ? $node['props'] : array();
	if (isset($props['templateWidget'])) return;
	if (isset($props['templateShared']) && is_string($props['templateShared'])) {
		$key = $props['templateShared'];
		if (isset($tpl['shared'][$key]['tree']) && is_array($tpl['shared'][$key]['tree'])) {
			_test_dtlt_walk($tpl['shared'][$key]['tree'], $tpl, $in_loop, $path, $out, $depth + 1);
		}
		return;
	}
	$path[] = _test_dtlt_name($node);
	if (isset($node['type']) && $node['type'] === 'loop_area') $in_loop = true;
	if ($in_loop && _test_dtlt_is_text_node($node) && empty($props['_bindings']['text'])) {
		$words = _test_dtlt_words($props['text']);
		if (count($words) >= _test_dtlt_min_words()) {
			$out[] = array('path' => implode(' > ', $path), 'words' => $words);
		}
	}
	if (!empty($node['children']) && is_array($node['children'])) {
		foreach ($node['children'] as $child) {
			_test_dtlt_walk($child, $tpl, $in_loop, $path, $out, $depth);
		}
	}
}

// A template's unbound loop sentences, keyed "<widget>|<first words>".
function _test_dtlt_scan($tpl)
{
	$found = array();
	if (empty($tpl['widgets']) || !is_array($tpl['widgets'])) return $found;
	foreach ($tpl['widgets'] as $key => $w) {
		if (!isset($w['tree']) || !is_array($w['tree'])) continue;
		$out = array();
		_test_dtlt_walk($w['tree'], $tpl, false, array(), $out);
		foreach ($out as $f) {
			$found[$key . '|' . implode(' ', array_slice($f['words'], 0, 6))] = $f;
		}
	}
	return $found;
}

// Every shipped template's findings, keyed by id, read one file at a time.
// Read once per run.
function _test_dtlt_templates()
{
	static $all = null;
	if ($all !== null) return $all;
	$all = array();
	$files = glob(PG_FUNCTIONS_DIR . '/includes/design_templates/*.php');
	sort($files);
	foreach ($files as $file) {
		$tpl = _pg_tpl_include($file);
		if (!is_array($tpl) || empty($tpl['pages'])) continue;
		$all[basename($file, '.php')] = _test_dtlt_scan($tpl);
		unset($tpl);
	}
	return $all;
}

// A content node of $kind with $text.
function _test_dtlt_content($kind, $text, $extra = array())
{
	return array('type' => 'content', 'props' => array_merge(array('contentType' => $kind, 'text' => $text), $extra), 'children' => array());
}

// A semantic node of $tag.
function _test_dtlt_el($tag, $children = array(), $props = array())
{
	return array('type' => 'semantic', 'props' => array_merge(array('tag' => $tag), $props), 'children' => $children);
}

// A loop holding $children.
function _test_dtlt_loop($children, $props = array())
{
	return array('type' => 'loop_area', 'props' => $props, 'children' => $children);
}

// The findings' keys of a template with one widget whose tree is $tree.
function _test_dtlt_keys($tree, $shared = array())
{
	return array_keys(_test_dtlt_scan(array('widgets' => array('list' => array('tree' => $tree)), 'shared' => $shared)));
}

function test_design_template_loop_text_words()
{
	pg_assert_same(array('Frame', 'sizes', 'S', 'M', 'L', 'XL'), _test_dtlt_words('Frame sizes S · M · L · XL'), 'a dot between sizes is no word');
	pg_assert_same(4, count(_test_dtlt_words('<strong>Read</strong> on Google&nbsp;Maps')), 'tags stripped, entities decoded');
	pg_assert_same(array(), _test_dtlt_words(''), 'no text');
}

function test_design_template_loop_text_sentence_in_loop_is_refused()
{
	$tree = _test_dtlt_el('div', array(_test_dtlt_loop(array(_test_dtlt_el('article', array(
		_test_dtlt_content('heading', 'Country Sourdough', array('tag' => 'h3')),
		_test_dtlt_content('paragraph', 'A slow loaf with a dark, blistered crust.'),
	))))));
	pg_assert_same(array('list|A slow loaf with a dark,'), _test_dtlt_keys($tree), 'one product\'s description in the row');
	$tree = _test_dtlt_loop(array(_test_dtlt_el('span', array(), array('text' => 'Two adults at the same address'))));
	pg_assert_same(array('list|Two adults at the same address'), _test_dtlt_keys($tree), 'a span of six words');
	$tree = _test_dtlt_loop(array(_test_dtlt_loop(array(_test_dtlt_content('link', 'Open the page of this one value', array('href' => '#'))), array('source' => 'form_record.values'))));
	pg_assert_same(array('list|Open the page of this one'), _test_dtlt_keys($tree), 'a sourced list repeats too');
}

function test_design_template_loop_text_what_passes()
{
	$tree = _test_dtlt_loop(array(
		_test_dtlt_content('paragraph', 'A slow loaf with a dark, blistered crust.', array('_bindings' => array('text' => 'short_description'))),
		_test_dtlt_content('link', 'Read on Google Maps', array('href' => '#')),
		_test_dtlt_el('span', array(), array('text' => 'Add to cart')),
		_test_dtlt_el('div', array(), array('text' => 'A div is no text node of the rule, whatever it says')),
	));
	pg_assert_same(array(), _test_dtlt_keys($tree), 'a bound sentence, short labels and a div');
	$tree = _test_dtlt_el('div', array(
		_test_dtlt_content('paragraph', 'Every product we bake is on this page, sorted by group.'),
		_test_dtlt_loop(array(_test_dtlt_content('heading', 'Name', array('tag' => 'h3', '_bindings' => array('text' => 'name'))))),
	));
	pg_assert_same(array(), _test_dtlt_keys($tree), 'a sentence before the loop is printed once');
}

function test_design_template_loop_text_shared_part_in_loop_is_read()
{
	$shared = array('note' => array('tree' => _test_dtlt_content('paragraph', 'Delivered to your door every Friday morning.')));
	$tree = _test_dtlt_loop(array(array('type' => 'shared_ref', 'props' => array('templateShared' => 'note'), 'children' => array())));
	pg_assert_same(array('list|Delivered to your door every Friday'), _test_dtlt_keys($tree, $shared), 'a shared part placed in the row');
}

function test_design_template_loop_text_no_unbound_sentence()
{
	$known = _test_dtlt_known();
	$found = array();
	foreach (_test_dtlt_templates() as $id => $findings) {
		foreach ($findings as $key => $f) {
			$found[$id . '|' . $key] = true;
			if (isset($known[$id . '|' . $key])) continue;
			pg_test_record(false, $id . ', widget ' . strtok($key, '|') . ': a sample sentence printed for every row',
				'node ' . $f['path'] . ': "' . implode(' ', $f['words']) . '"; bind its text or cut it to a label (docs/memory/designer/design-template-loop-text.md)');
		}
		pg_assert_true(true, $id . ': read');
	}
	foreach (array_keys($known) as $key) {
		pg_assert_true(isset($found[$key]), $key . ' is no longer printed: take it off _test_dtlt_known()');
	}
}

function test_design_template_loop_text_list_only_shrinks()
{
	$known = _test_dtlt_known();
	pg_assert_true(count($known) <= _test_dtlt_known_start(), 'nothing is added to the list');
	foreach ($known as $key => $why) {
		pg_assert_same(3, count(explode('|', $key)), $key . ': template, widget and first words');
		pg_assert_true(is_string($why) && $why !== '', $key . ': has its reason');
	}
}
