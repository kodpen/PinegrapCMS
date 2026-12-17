<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Source test for the look's tick box (.pg-checkbox in backend.src.css): an
 * empty box keeps its edge while it holds the focus. The Workspace's focus
 * rules ([id^="ws-"] *:focus:not(:focus-visible), body.workspace … and
 * their keyboard twins) set box-shadow: none, so an edge drawn by an inset
 * shadow vanished from a box just cleared by a tap or a click (the Share
 * window's Site access tab, #ws-wt-shares). The edge is a border, which
 * those rules leave alone.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The declarations of every rule whose selector list holds $selector
// exactly, comments taken out.
function pg_checkbox_focus_rules($css, $selector)
{
	$css = (string) preg_replace('~/\*.*?\*/~s', '', (string) $css);
	$out = array();

	if (preg_match_all('~([^{}]+)\{([^{}]*)\}~', $css, $matches, PREG_SET_ORDER)) {
		foreach ($matches as $match) {
			$selectors = array_map('trim', explode(',', $match[1]));

			if (in_array($selector, $selectors, true)) {
				$out[] = $match[2];
			}
		}
	}

	return $out;
}

function test_pg_checkbox_empty_box_edge_survives_the_workspace_focus_rules()
{
	$css = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/css/backend.src.css');

	// What the Workspace's focus rules take away.
	$cleared = array();

	foreach (array('[id^="ws-"] *:focus:not(:focus-visible)', 'body.workspace *:focus:not(:focus-visible)', '[id^="ws-"] *:focus-visible', 'body.workspace *:focus-visible') as $selector) {
		$rules = pg_checkbox_focus_rules($css, $selector);
		pg_assert_true(!empty($rules), 'the focus rule ' . $selector);

		foreach ($rules as $body) {
			if (preg_match_all('~(?:^|;)\s*([a-z-]+)\s*:~', $body, $props)) {
				$cleared = array_merge($cleared, $props[1]);
			}
		}
	}

	pg_assert_true(in_array('box-shadow', $cleared, true), 'the focus rules clear box-shadow');

	$boxes = pg_checkbox_focus_rules($css, '.pg-checkbox');
	$edge = '';

	foreach ($boxes as $body) {
		if (preg_match('~(?:^|;)\s*border\s*:\s*([^;]+)~', $body, $match)) {
			$edge = trim($match[1]);
		}

		pg_assert_true(!preg_match('~box-shadow\s*:\s*inset~', $body), 'the empty box is not drawn by an inset shadow');
	}

	pg_assert_true(($edge !== '') && (strpos($edge, 'solid') !== false), 'the empty box has a solid border');

	foreach ($cleared as $property) {
		pg_assert_true(strpos($property, 'border') !== 0, 'no focus rule touches the border (' . $property . ')');
	}

	// A ticked box hides the edge under its ground, never by dropping it.
	$ticked = implode(';', pg_checkbox_focus_rules($css, '.pg-checkbox:checked'));
	pg_assert_true((bool) preg_match('~border-color\s*:\s*transparent~', $ticked), 'a ticked box keeps its size');
}
