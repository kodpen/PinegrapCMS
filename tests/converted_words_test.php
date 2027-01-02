<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the words a converted page says in the site's language
 * (includes/fn/converted_words.php): the converter keeps a word's English
 * text beside the shown one, every draw says it with lang() as the classic
 * layout does, and the site's translations do not list it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/translate.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/layouts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/layout_convert.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_parts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/translate/store.php');
require_once(PG_FUNCTIONS_DIR . '/includes/translate/extract.php');
require_once(PG_FUNCTIONS_DIR . '/includes/translate/render.php');

function _test_cw_stock($type)
{
	return pg_layout_strip_template_header((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/templates/' . str_replace(' ', '_', $type) . '.php'));
}

// The texts of a tree, the attributes' too.
function _test_cw_texts($node, &$out)
{
	foreach (array('text', 'html', 'alt') as $name) {
		if (trim((string) ($node['props'][$name] ?? '')) !== '') $out[] = trim((string) $node['props'][$name]);
	}
	foreach ((array) ($node['props']['_attrs'] ?? array()) as $attr) $out[] = (string) $attr['value'];
	foreach ((array) ($node['children'] ?? array()) as $child) _test_cw_texts($child, $out);
}

// The texts the site draws of a tree in $language.
function _test_cw_drawn($tree, $language)
{
	$json = pg_tr_hold_language($language, function () use ($tree) {
		return pg_sw_say_labels(json_encode($tree));
	});
	pg_assert_false(strpos($json, '_words') !== false, 'the stored words are not handed on');
	$out = array();
	_test_cw_texts(json_decode($json, true), $out);
	return $out;
}

function test_converted_words_of_a_stock_shop_page()
{
	$r = pg_layout_convert('catalog', _test_cw_stock('catalog'));
	$shown = array();
	_test_cw_texts($r['tree'], $shown);
	foreach (array('Categories', 'Found ^^__result_count^^ items for: ^^__search_query^^') as $text) {
		pg_assert_true(in_array($text, $shown, true), 'the editor shows: ' . $text);
	}
	foreach (array('tr', 'de') as $language) {
		$drawn = _test_cw_drawn($r['tree'], $language);
		$word = pg_tr_hold_language($language, function () { return lang('Categories'); });
		$found = pg_tr_hold_language($language, function () {
			return lang(array('string' => 'Found {var:1} items for: {var:2}', 'vars' => array('^^__result_count^^', '^^__search_query^^')));
		});
		pg_assert_true($word !== 'Categories' && in_array($word, $drawn, true), $language . ': ' . $word);
		pg_assert_true(strpos($found, 'Found') === false && in_array($found, $drawn, true), $language . ': ' . $found);
		pg_assert_false(in_array('Categories', $drawn, true), $language . ': no English left');
	}
}

// No mark of the converter stays in what it stores, whatever the layout.
function test_converted_words_leave_no_mark()
{
	$left = array();
	$code = array();
	foreach (pg_layout_convert_types() as $type) {
		$file = PG_FUNCTIONS_DIR . '/includes/templates/' . str_replace(' ', '_', $type) . '.php';
		if (is_file($file)) $code[] = array($type, _test_cw_stock($type));
	}
	foreach (array(985, 986, 999, 1002) as $id) {
		$code[] = array(in_array($id, array(985, 999), true) ? 'catalog' : 'catalog detail',
			(string) file_get_contents(PG_FUNCTIONS_DIR . '/data/backups/english_default/layouts/' . $id . '.php'));
	}
	foreach ($code as $c) {
		$r = pg_layout_convert($c[0], $c[1]);
		if (preg_match('/[\x{E0F0}-\x{E0F2}]/u', json_encode($r, JSON_UNESCAPED_UNICODE))) $left[] = $c[0];
	}
	pg_assert_true(count($code) > 8, 'layouts read');
	pg_assert_same(array(), $left);
}

function _test_cw_node($type, $props, $attrs = array())
{
	$nodes = pg_cw_store(array(array('type' => $type, 'props' => $props + ($attrs ? array('_attrs' => $attrs) : array()), 'children' => array())));
	return $nodes[0];
}

function test_converted_words_changed_in_the_editor_stay_as_typed()
{
	$node = _test_cw_node('semantic', array('tag' => 'h2', 'text' => pg_cw_mark('Categories') . ':'), array(array('name' => 'title', 'value' => pg_cw_mark('Search'))));
	pg_assert_same('Categories:', $node['props']['text']);
	$title = pg_tr_hold_language('tr', function () { return lang('Search'); });
	pg_assert_same(array(pg_tr_hold_language('tr', function () { return lang('Categories'); }) . ':', $title), _test_cw_drawn($node, 'tr'));
	$node['props']['text'] = 'Our shelves';
	pg_assert_same(array('Our shelves', $title), _test_cw_drawn($node, 'tr'), 'the other word is still said');
}

function test_converted_words_are_no_text_to_translate()
{
	$read = function ($node) {
		$segments = $refs = array();
		$position = 0;
		pg_tr_walk_tree(array('type' => 'root', 'props' => array(), 'children' => array($node)), $segments, $refs, $position);
		return array_column($segments, 'text');
	};
	pg_assert_same(array(), $read(_test_cw_node('semantic', array('tag' => 'h2', 'text' => pg_cw_mark('Categories')))));
	pg_assert_same(array(), $read(_test_cw_node('semantic', array('tag' => 'a', 'text' => ''), array(array('name' => 'title', 'value' => pg_cw_mark('Search'))))));
	$node = _test_cw_node('semantic', array('tag' => 'h2', 'text' => pg_cw_mark('Categories')));
	$node['props']['text'] = 'Our shelves';
	pg_assert_same(array('Our shelves'), $read($node), 'a changed one is');
	$mixed = _test_cw_node('semantic', array('tag' => 'h2', 'text' => pg_cw_mark('Categories') . ' of our shop'));
	pg_assert_same(array('Categories of our shop'), $read($mixed), 'words of the site beside it: its translation says it whole');
	pg_assert_same(array('Categories of our shop'), _test_cw_drawn($mixed, 'tr'));
}

function test_converted_words_of_a_record_page_buttons()
{
	$tree = pg_classic_record_tree('form item view', array('row' => array()), array());
	$shown = array();
	_test_cw_texts($tree, $shown);
	pg_assert_true(in_array('Edit', $shown, true) && in_array('Back', $shown, true));
	$drawn = _test_cw_drawn($tree, 'tr');
	pg_assert_true(in_array('Düzenle', $drawn, true) && in_array('Geri', $drawn, true), implode(' | ', $drawn));
}

function test_converted_words_keep_quotes_and_markup_safe()
{
	$node = _test_cw_node('content', array('contentType' => 'text', 'text' => pg_cw_mark('{var:1} & <b>', array('^^x^^'))));
	pg_assert_same('^^x^^ &amp; &lt;b&gt;', $node['props']['text']);
	pg_assert_same(array('^^x^^ &amp; &lt;b&gt;'), _test_cw_drawn($node, 'tr'), 'markup of a text block stays escaped');
}
