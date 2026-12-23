<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the record and event pages of the design templates: a detail
 * that may be left empty in its form takes its label with it, so no page
 * shows a label with nothing beside it, and no row shows the dot between
 * two details with one of them missing. Each page is drawn once for every
 * such field, with that field empty and the others filled.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/template_threads.php');

// A tree as the record page prints it when the fields in $empty have no
// value and every other field has one (a dot, which is no label).
function _test_tev_html($node, $empty)
{
	$p = $node['props'] ?? array();
	$bound = $p['_bindings'] ?? array();
	$value = function ($field) use ($empty) { return isset($empty[$field]) ? '' : '•'; };
	if (isset($bound['show_if']) && $value($bound['show_if']) === '') return '';
	$class = ' class="' . h($p['cssClass'] ?? '') . '"';
	if (($p['contentType'] ?? '') === 'image') {
		$src = isset($bound['src']) ? $value($bound['src']) : ($p['src'] ?? '');
		return $src === '' ? '' : '<img' . $class . ' src="' . h($src) . '">';
	}
	$inline = array('link' => 'a', 'icon' => 'i');
	$tag = $p['tag'] ?? ($inline[$p['contentType'] ?? ''] ?? 'div');
	$inner = isset($bound['text']) ? $value($bound['text']) : h($p['text'] ?? '');
	foreach ($node['children'] ?? array() as $child) $inner .= _test_tev_html($child, $empty);
	$href = ($tag === 'a') ? ' href="' . (isset($bound['href']) ? $value($bound['href']) : '#') . '"' : '';
	return '<' . $tag . $class . $href . '>' . $inner . '</' . $tag . '>';
}

// The labels of $html with nothing beside them: a text whose next element
// is empty.
function _test_tev_bare($html)
{
	$tags = 'span|dd|p|div|a|time|strong|small';
	$html = preg_replace('#<span class="[^"]*\bd-none\b[^"]*">[^<]*</span>#', '', $html);
	do {
		$html = preg_replace('#(<(?:dd|div|p|span)\b[^>]*>)<(' . $tags . ')\b[^>]*></\2>(?=</)#', '$1', $html, -1, $n);
	} while ($n);
	preg_match_all('#>([^<>]*\w[^<>]*)</(?:span|dt|p|strong|h[2-6])>(?=<(' . $tags . ')\b[^>]*></\2>)#u', $html, $m);
	// A term may hold an icon beside its words.
	preg_match_all('#<dt\b[^>]*>((?:(?!</dt>).)*)</dt>(?=<dd\b[^>]*></dd>)#us', $html, $terms);
	return array_values(array_unique(array_merge($m[1], array_map('strip_tags', $terms[1]))));
}

// The lines of $html that begin or end with the dot between two details, or
// hold two of them in a row.
function _test_tev_lone_dots($html)
{
	$html = preg_replace('#<span class="[^"]*\b(?:d-none|visually-hidden)\b[^"]*">[^<]*</span>#', '', $html);
	// An inline element continues its line; a box in a row is one of its own.
	$html = preg_replace('#<(?:span|a) class="[^"]*\b(?:d-(?:inline-)?(?:flex|block)|badge)\b[^"]*"[^>]*>#', "\n", $html);
	$html = preg_replace('#</?(?:span|a|time|strong|small|em|i|b)\b[^>]*>#', '', $html);
	$lines = array();
	foreach (preg_split('/\s*(?:\n|<[^>]*>)\s*/', $html) as $line) {
		if (preg_match('/^·|·$|·\s*·/u', trim($line))) $lines[] = trim($line);
	}
	return $lines;
}

// The fields a form lets its sender or the office leave empty.
function _test_tev_optional($node, &$out)
{
	$p = $node['props'] ?? array();
	$attrs = array();
	foreach ((array) ($p['_attrs'] ?? array()) as $a) $attrs[$a['name'] ?? ''] = $a['value'] ?? '';
	$name = (string) ($attrs['name'] ?? ($p['name'] ?? ''));
	if ($name !== '' && in_array($p['tag'] ?? '', array('input', 'select', 'textarea'), true) && !isset($attrs['required']) && empty($p['required'])) $out[$name] = true;
	foreach ($node['children'] ?? array() as $child) _test_tev_optional($child, $out);
}

// The fields a tree prints.
function _test_tev_printed($node, &$out)
{
	foreach (array('text', 'href', 'src') as $k) {
		if (isset($node['props']['_bindings'][$k])) $out[$node['props']['_bindings'][$k]] = true;
	}
	foreach ($node['children'] ?? array() as $child) _test_tev_printed($child, $out);
}

function test_record_pages_show_no_label_without_a_value()
{
	$checked = array();
	foreach (glob(PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-*.php') as $file) {
		$id = basename($file, '.php');
		$tpl = _tpl_threads_tpl($id);
		$forms = array();
		foreach ($tpl['widgets'] as $w) {
			if (($w['config']['regionType'] ?? '') !== 'custom_form' || !is_array($w['tree']) || !isset($w['page'])) continue;
			$forms[$w['page']] = $forms[$w['page']] ?? array();
			_test_tev_optional($w['tree'], $forms[$w['page']]);
		}
		foreach ($tpl['widgets'] as $key => $w) {
			if (($w['config']['regionType'] ?? '') !== 'form_item_view' || !is_array($w['tree']) || strpos($key, 'email_') === 0) continue;
			if (!preg_match('/tab:([\w-]+)/', (string) ($w['config']['custom_form_page_id'] ?? ''), $m)) continue;
			$printed = array();
			_test_tev_printed($w['tree'], $printed);
			foreach ($forms[$m[1]] ?? array() as $field => $on) {
				if (!isset($printed[$field])) continue;
				// A file's address and its name are empty together.
				$html = pg_sw_hide_empty_fields(_test_tev_html($w['tree'], array($field => true, $field . '__file_name' => true)));
				$checked["$id $key"][$field] = true;
				pg_assert_same(array(), _test_tev_bare($html), "$id, $key: no label for an empty $field");
			}
		}
	}
	pg_assert_true(isset($checked['pinegrap-library item_detail']['shelf']), 'the shelf mark of a library title is checked');
	pg_assert_true(isset($checked['pinegrap-events event_detail']['price']), 'the price of an event is checked');
	pg_assert_true(count($checked) > 100, 'the record pages of every template are checked: ' . count($checked));
}

function test_record_pages_and_lists_show_no_dot_without_both_details()
{
	$checked = array();
	$faults = array();
	foreach (glob(PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-*.php') as $file) {
		$id = basename($file, '.php');
		$tpl = _tpl_threads_tpl($id);
		$forms = array();
		foreach ($tpl['widgets'] as $w) {
			if (($w['config']['regionType'] ?? '') !== 'custom_form' || !is_array($w['tree']) || !isset($w['page'])) continue;
			$forms[$w['page']] = $forms[$w['page']] ?? array();
			_test_tev_optional($w['tree'], $forms[$w['page']]);
		}
		foreach ($tpl['widgets'] as $key => $w) {
			// Every e-mail about a record is a record page too.
			if (!in_array($w['config']['regionType'] ?? '', array('form_item_view', 'form_list_view'), true) || !is_array($w['tree'])) continue;
			if (!preg_match('/tab:([\w-]+)/', (string) ($w['config']['custom_form_page_id'] ?? ''), $m)) continue;
			$printed = array();
			_test_tev_printed($w['tree'], $printed);
			// A list that asks for a date from a day on holds no empty one.
			$filled = array();
			foreach ($w['config']['filters'] ?? array() as $f) {
				if (($f['operator'] ?? '') === 'is greater than or equal to') $filled[$f['field']] = true;
			}
			foreach ($forms[$m[1]] ?? array() as $field => $on) {
				if (!isset($printed[$field]) || isset($filled[$field])) continue;
				$checked["$id $key"][$field] = true;
				foreach (_test_tev_lone_dots(pg_sw_hide_empty_fields(_test_tev_html($w['tree'], array($field => true)))) as $line) $faults[] = "$id $key: $field: $line";
			}
		}
	}
	pg_assert_same(array(), $faults, 'the dot leaves with the detail beside it');
	pg_assert_true(isset($checked['pinegrap-gallery email_viewing_admin']['time_of_day']), 'the time of a viewing is checked');
	pg_assert_true(count($checked) > 100, 'the record pages, lists and e-mails are checked: ' . count($checked));
}

function test_lone_dot_check_reads_the_line_a_dot_stands_on()
{
	pg_assert_same(array('• ·'), _test_tev_lone_dots('<dd class=""><span class="">•</span><span class=""> · </span><span class=""></span></dd>'));
	pg_assert_same(array('· •'), _test_tev_lone_dots('<p class=""><a class="" href="#"></a><span class="mx-1">·</span> <span class="">•</span></p>'));
	pg_assert_same(array('• ·'), _test_tev_lone_dots('<span class="d-inline-flex">• · </span><span class="d-inline-flex">•</span>'));
	pg_assert_same(array(), _test_tev_lone_dots('<p class=""><span class="">•</span><span class=""> · </span><span class="">•</span></p>'));
}

function test_gallery_artist_without_studio_photographs_has_no_heading_for_them()
{
	$tpl = _tpl_threads_tpl('pinegrap-gallery');
	$tree = $tpl['widgets']['artist_detail']['tree'];
	$heading = h(lang('In the artist\'s studio'));
	$html = pg_sw_hide_empty_fields(_test_tev_html($tree, array('photo_1' => true, 'photo_2' => true, 'photo_3' => true)));
	pg_assert_false(strpos($html, $heading) !== false, 'no heading over no photographs');
	$html = pg_sw_hide_empty_fields(_test_tev_html($tree, array('photo_1' => true, 'photo_3' => true)));
	pg_assert_true(strpos($html, $heading) !== false, 'one photograph keeps the heading');
}
