<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A design template gives a field's id as the node's id prop: an id in
 * _attrs is never printed on the site (_render_extra_attrs()), so a label's
 * "for" pointing at it names nothing and a radio behind a label never checks.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Collects the id props, the "for" values and the ids given in _attrs of a
// template part, at any depth.
function _test_tpl_field_ids_walk($node, &$ids, &$for, &$attr_ids)
{
	if (!is_array($node)) {
		return;
	}
	if (isset($node['props']) && is_array($node['props'])) {
		$p = $node['props'];
		if (isset($p['id']) && is_scalar($p['id']) && (string) $p['id'] !== '') {
			$ids[] = (string) $p['id'];
		}
		foreach (isset($p['_attrs']) && is_array($p['_attrs']) ? $p['_attrs'] : array() as $a) {
			if (!is_array($a) || !isset($a['name'])) {
				continue;
			}
			$name = strtolower((string) $a['name']);
			$value = isset($a['value']) ? (string) $a['value'] : '';
			if ($name === 'for') {
				$for[] = $value;
			} elseif ($name === 'id') {
				$attr_ids[] = $value;
			}
		}
	}
	foreach ($node as $child) {
		if (is_array($child)) {
			_test_tpl_field_ids_walk($child, $ids, $for, $attr_ids);
		}
	}
}

// No template node gives its id in _attrs, and every label on a page names
// an id printed on that page (or in the template's shared parts).
function test_design_template_field_ids_printed_and_named()
{
	$files = glob(PG_FUNCTIONS_DIR . '/includes/design_templates/*.php');
	pg_assert_true(count($files) > 0, 'the design templates are found');

	$labels = 0;
	foreach ($files as $file) {
		$name = basename($file, '.php');
		// Campsite and Car Rental check their labels in their assembly tests.
		if (in_array($name, array('pinegrap-campsite', 'pinegrap-carrental'), true)) {
			continue;
		}
		$tpl = _pg_tpl_include($file);
		if (!is_array($tpl)) {
			continue;
		}
		$pages = isset($tpl['pages']) && is_array($tpl['pages']) ? $tpl['pages'] : array();
		$shared = $tpl;
		unset($shared['pages']);
		$shared_ids = $shared_for = $shared_attr_ids = array();
		_test_tpl_field_ids_walk($shared, $shared_ids, $shared_for, $shared_attr_ids);
		pg_assert_same(array(), $shared_attr_ids, "$name: no id in _attrs outside the pages");
		foreach ($shared_for as $f) {
			$labels++;
			pg_assert_true(in_array($f, $shared_ids, true), "$name: the label for \"$f\" names a printed id");
		}
		foreach ($pages as $i => $page) {
			$key = isset($page['key']) ? (string) $page['key'] : (string) $i;
			$ids = $for = $attr_ids = array();
			_test_tpl_field_ids_walk($page, $ids, $for, $attr_ids);
			pg_assert_same(array(), $attr_ids, "$name/$key: no id in _attrs");
			foreach ($for as $f) {
				$labels++;
				pg_assert_true(in_array($f, $ids, true) || in_array($f, $shared_ids, true), "$name/$key: the label for \"$f\" names a printed id");
			}
		}
	}
	pg_assert_true($labels > 0, 'the templates have labels');
}
