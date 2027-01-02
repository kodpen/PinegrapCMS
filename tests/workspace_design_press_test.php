<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the page change box of a channel's answer (designNode() of
 * assets/js/workspace.js) run in node: what a refused "Apply to the page"
 * leaves on the screen.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_workspace_design_press_refused_is_pressed_again()
{
	$out = array();
	$code = 1;
	@exec('node ' . escapeshellarg(__DIR__ . '/helpers/workspace_design_press.js') . ' ' . escapeshellarg(dirname(__DIR__) . '/pinegrap/assets/js') . ' 2>&1', $out, $code);

	if ($code === 127) {
		return;
	}

	$seen = (array) json_decode(implode("\n", $out), true);
	pg_assert_same(array('design_changes_one', 'design_changes:3'), $seen['counted'] ?? null, 'one change is not said in the plural');
	unset($seen['counted']);

	pg_assert_same(array('sent' => 1, 'told' => 1, 'synced' => 1, 'buttons' => 2, 'on_again' => true, 'focus_back' => true), $seen, 'a refusal that leaves the proposal as it was leaves its buttons to be pressed: ' . implode(' ', $out));
}
