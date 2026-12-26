<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that every shipped design template with the booking widget lists the
 * times a visitor booked online in its own My Account page: the section
 * `bookings` under a heading, both drawn only for a visitor who has a
 * booking, and the heading is not the title of one of the template's pages,
 * so it is not taken for a list of the template's own requests.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The sections `bookings` and the headings drawn only while has_bookings
// holds, by the node itself or one it stands in.
function _test_dtab_walk($node, $shown, &$out)
{
	if (!is_array($node)) {
		return;
	}

	$bindings = $node['props']['_bindings'] ?? ($node['_bindings'] ?? array());
	$shown = $shown || (($bindings['eo_visible_if'] ?? '') === 'has_bookings');

	if (($bindings['section'] ?? '') === 'bookings') {
		$out['sections'][] = $shown;
	}

	if ($shown && preg_match('/^h[1-6]$/', (string) ($node['props']['tag'] ?? ''))) {
		$out['headings'][] = (string) ($node['props']['text'] ?? '');
	}

	foreach (($node['children'] ?? array()) as $child) {
		_test_dtab_walk($child, $shown, $out);
	}
}

function test_design_template_account_lists_the_online_bookings()
{
	$checked = 0;

	foreach (glob(PG_FUNCTIONS_DIR . '/includes/design_templates/*.php') as $file) {
		$tpl = _pg_tpl_include($file);

		if (!is_array($tpl)) {
			continue;
		}

		$id = basename($file, '.php');

		// The Veterinary template lists them from 1.4.10 on.
		if (($id === 'pinegrap-veterinary') && version_compare($tpl['version'], '1.4.10', '<')) {
			continue;
		}

		$accounts = array();
		$books = false;

		foreach (($tpl['widgets'] ?? array()) as $widget) {
			$type = $widget['config']['regionType'] ?? '';
			$books = $books || ($type === 'booking');

			// The palette's own layout ('starter') has the section.
			if (($type === 'my_account') && is_array($widget['tree'] ?? null)) {
				$accounts[] = $widget['tree'];
			}
		}

		if (!$books || !$accounts) {
			continue;
		}

		$out = array('sections' => array(), 'headings' => array());

		foreach ($accounts as $tree) {
			_test_dtab_walk($tree, false, $out);
		}

		pg_assert_same(array(true), $out['sections'], $id . ': My Account lists the online bookings once, only for who has any');
		pg_assert_same(1, count($out['headings']), $id . ': the list has one heading, drawn with it');

		pg_assert_same(array(), array_values(array_intersect(array_column($tpl['pages'] ?? array(), 'title'), $out['headings'])), $id . ': the heading is not the title of a page of the template');

		$checked++;
	}

	pg_assert_true($checked >= 25, 'the templates with online booking are read');
}
